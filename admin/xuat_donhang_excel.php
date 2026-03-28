<?php declare(strict_types=1);
/* admin/xuat_donhang_xlsx.php
 * LOGIC: 
 * - Lọc: Trạng thái đơn, TT Giao hàng, ĐVVC, Từ khóa, Ngày tháng.
 * - Xử lý: Check cột MaDonVi, Group Concat NCC, Count SP.
 * - Data: "Khách vãng lai" nếu tên trống, "Không có" nếu dữ liệu trống.
 * GIAO DIỆN: Chuẩn Template báo cáo (A4 Ngang).
 */

session_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

// 1. Kiểm tra quyền hạn
if (!isset($_SESSION['user'])) { header("Location: ../dangnhap.php"); exit(); }
if (($_SESSION['user']['PhanQuyen'] ?? '') === 'KhachHang') { header("Location: ../index.php"); exit(); }

/* ===== 2. HELPER & INPUTS ===== */

// Helper: Kiểm tra cột tồn tại trong bảng (để tránh lỗi nếu chưa có MaDonVi)
function hasColumn(PDO $pdo, string $table, string $col): bool {
    static $cache = [];
    $key = $table.'|'.$col;
    if (isset($cache[$key])) return $cache[$key];
    
    $st = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $st->execute([$table, $col]);
    return $cache[$key] = ((int)$st->fetchColumn() > 0);
}

// Inputs
$statusFilter = trim($_GET['status']  ?? 'All');
$shipFilter   = trim($_GET['ship']    ?? 'All');
$carrierId    = (int)($_GET['carrier'] ?? 0);
$q            = trim($_GET['q']       ?? ''); // Từ khóa
$dateFrom     = trim($_GET['from']    ?? '');
$dateTo       = trim($_GET['to']      ?? '');

/* ===== 3. QUERY LOGIC ===== */
$where  = ["1=1"];
$params = [];

// Xây dựng điều kiện lọc
if ($statusFilter !== 'All' && $statusFilter !== '') {
    $where[] = "dh.TrangThai = ?"; 
    $params[] = $statusFilter;
}
if ($shipFilter !== 'All' && $shipFilter !== '') {
    $where[] = "dh.TrangThaiGiaoHang = ?"; 
    $params[] = $shipFilter;
}

$has_MaDV = hasColumn($pdo, 'donhang', 'MaDonVi');
if ($carrierId > 0 && $has_MaDV) {
    $where[] = "dh.MaDonVi = ?"; 
    $params[] = $carrierId;
}

if ($q !== '') {
    $where[] = "(dh.MaDonHang = ? OR kh.HoVaTen LIKE ? OR kh.SDT LIKE ? OR kh.DiaChi LIKE ?)";
    $params[] = ctype_digit($q) ? (int)$q : -999999;
    $like = "%{$q}%"; 
    array_push($params, $like, $like, $like);
}

if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = "DATE(dh.NgayMuaHang) >= ?"; 
    $params[] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = "DATE(dh.NgayMuaHang) <= ?"; 
    $params[] = $dateTo;
}

// Xây dựng câu SQL
$selectTenDonVi = $has_MaDV ? "dv.TenDonVi" : "NULL AS TenDonVi";
$joinDonVi      = $has_MaDV ? "LEFT JOIN donvivanchuyen dv ON dv.MaDonVi = dh.MaDonVi" : "";

$sql = "
SELECT 
    dh.MaDonHang, 
    dh.NgayMuaHang, 
    dh.TongTien, 
    dh.TrangThai, 
    dh.TrangThaiGiaoHang,
    kh.HoVaTen, 
    kh.SDT, 
    kh.DiaChi, 
    {$selectTenDonVi},
    COUNT(DISTINCT cthd.MaChiTietHoaDon) AS SoDongSP,
    GROUP_CONCAT(DISTINCT ncc.TenNhaCungCap SEPARATOR ', ') AS NhaCungCap
FROM donhang dh
LEFT JOIN khachhang kh ON kh.MaKhachHang = dh.MaKhachHang
{$joinDonVi}
LEFT JOIN chitiethoadon cthd ON cthd.MaDonHang = dh.MaDonHang
LEFT JOIN sanpham sp ON sp.MaSanPham = cthd.MaSanPham
LEFT JOIN nhacungcap ncc ON ncc.MaNhaCungCap = sp.MaNhaCungCap
WHERE ".implode(' AND ', $where)."
GROUP BY dh.MaDonHang
ORDER BY dh.NgayMuaHang DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    die("Lỗi truy vấn: " . $e->getMessage());
}

/* ===== 4. TÍNH TOÁN THỐNG KÊ ===== */
$stats = [
    'total'       => count($rows),
    'HoanThanh'   => 0,
    'Huy'         => 0,
    'TongDoanhThu'=> 0.0
];

foreach ($rows as $r) {
    $stats['TongDoanhThu'] += (float)$r['TongTien'];
    
    if ($r['TrangThai'] === 'Hoan Thanh') {
        $stats['HoanThanh']++;
    } elseif ($r['TrangThai'] === 'Huy') {
        $stats['Huy']++;
    }
}

/* ===== 5. LOGIC LẤY TÊN NGƯỜI XUẤT ===== */
$issuerName = trim($_SESSION['user']['HoVaTen'] ?? '');
$currentUid = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);

if ($issuerName === '' && $currentUid > 0) {
    $stmtIssuer = $pdo->prepare("SELECT HoVaTen FROM nhanvien WHERE MaTaiKhoan = ? LIMIT 1");
    $stmtIssuer->execute([$currentUid]);
    $resIssuer = $stmtIssuer->fetch(PDO::FETCH_ASSOC);
    if ($resIssuer && !empty($resIssuer['HoVaTen'])) {
        $issuerName = $resIssuer['HoVaTen'];
    }
}
if ($issuerName === '') {
    $issuerName = 'Quản trị viên';
}

/* ===== 6. TẠO EXCEL ===== */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('DonHang');

// Setup trang in (Ngang A4)
$sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
$sheet->getPageSetup()->setFitToWidth(1); 
$sheet->getPageSetup()->setFitToHeight(0); 

// --- A. HEADER (LOGO + INFO) ---
$COMPANY = [
    'name'    => 'CÔNG TY TNHH DREAMBAG',
    'addr'    => '1/115 Đường Máng Nước, An Dương, Hải Phòng',
    'contact' => 'Hotline: 0989.567.499',
];

// Logo
$logoPaths = [
    __DIR__.'/../assets/logo.png', __DIR__.'/../images/logo.png',
    __DIR__.'/../assets/logo.jpg', __DIR__.'/../images/logo_ToanPhuong.jpg'
];
foreach ($logoPaths as $lp) {
    if (is_file($lp)) {
        $drawing = new Drawing();
        $drawing->setName('Logo');
        $drawing->setPath($lp);
        $drawing->setHeight(55);
        $drawing->setCoordinates('A1');
        $drawing->setOffsetX(5);
        $drawing->setWorksheet($sheet);
        break;
    }
}

// Thông tin công ty
$sheet->setCellValue('B1', $COMPANY['name']);
$sheet->getStyle('B1')->getFont()->setBold(true)->setSize(11);
$sheet->setCellValue('B2', 'ĐC: ' . $COMPANY['addr']);
$sheet->setCellValue('B3', $COMPANY['contact']);

// Thông tin báo cáo (Góc phải - Merge đến cột L)
$sheet->mergeCells('J1:L1'); 
$sheet->setCellValue('J1', "Hải Phòng, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('J1')->getFont()->setBold(true);

$sheet->mergeCells('J2:L2'); 
$sheet->setCellValue('J2', 'MÃ BÁO CÁO: DH-' . date('dmY-His'));
$sheet->getStyle('J2')->getFont()->setBold(true);

$sheet->mergeCells('J3:L3'); 
$sheet->setCellValue('J3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('J4:L4'); 
$sheet->setCellValue('J4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('J1:L4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:L7');
$sheet->setCellValue('A7', 'DANH SÁCH ĐƠN HÀNG HỆ THỐNG');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Hiển thị bộ lọc (Dòng 8)
$filters = [];
if ($statusFilter !== 'All' && $statusFilter !== '') $filters[] = 'Trạng thái: '.$statusFilter;
if ($shipFilter !== 'All' && $shipFilter !== '')     $filters[] = 'Giao hàng: '.$shipFilter;
if ($dateFrom !== '') $filters[] = 'Từ: '.$dateFrom;
if ($dateTo !== '')   $filters[] = 'Đến: '.$dateTo;
$filterText = !empty($filters) ? implode(' | ', $filters) : 'Tất cả đơn hàng';

$sheet->mergeCells('A8:L8');
$sheet->setCellValue('A8', 'Bộ lọc áp dụng: ' . $filterText);
$sheet->getStyle('A8')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle('A8')->getFont()->setItalic(true);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 10;
// Cột: A->L (12 cột)
$headers = [
    'STT', 'Mã Đơn', 'Ngày Đặt', 'Khách Hàng', 'SĐT', 'Địa Chỉ',
    'ĐV Vận Chuyển', 'Số Loại SP', 'Nhà Cung Cấp', 'Trạng Thái', 'Giao Hàng', 'Tổng Tiền'
];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

// Style Header
$sheet->getStyle("A{$headerRow}:L{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:L{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:L{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Helper xử lý text "Không có"
function coalesce_str(?string $v, string $fallback = 'Không có'): string {
    $v = trim((string)$v);
    return $v === '' ? $fallback : $v;
}

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $r) {
    // Xử lý logic hiển thị
    $hoTen = trim((string)($r['HoVaTen'] ?? ''));
    if ($hoTen === '') $hoTen = 'Khách vãng lai';

    $sdt      = coalesce_str($r['SDT'] ?? null);
    $diaChi   = coalesce_str($r['DiaChi'] ?? null);
    $tenDonVi = coalesce_str($r['TenDonVi'] ?? null);
    $ncc      = coalesce_str($r['NhaCungCap'] ?? null);
    $ttDon    = coalesce_str($r['TrangThai'] ?? null);
    $ttGiao   = coalesce_str($r['TrangThaiGiaoHang'] ?? null);
    $soDongSP = (int)($r['SoDongSP'] ?? 0);
    $tongTien = (float)($r['TongTien'] ?? 0);

    // Gán dữ liệu
    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    $sheet->setCellValueExplicit('B'.$currentRow, (string)$r['MaDonHang'], DataType::TYPE_STRING);
    
    // Ngày tháng
    $ngayDat = !empty($r['NgayMuaHang']) ? date('d/m/Y H:i', strtotime($r['NgayMuaHang'])) : '';
    $sheet->setCellValue('C'.$currentRow, $ngayDat);
    
    $sheet->setCellValue('D'.$currentRow, $hoTen);
    $sheet->setCellValueExplicit('E'.$currentRow, $sdt, DataType::TYPE_STRING);
    $sheet->setCellValue('F'.$currentRow, $diaChi);
    $sheet->setCellValue('G'.$currentRow, $tenDonVi);
    $sheet->setCellValueExplicit('H'.$currentRow, $soDongSP, DataType::TYPE_NUMERIC);
    $sheet->setCellValue('I'.$currentRow, $ncc);
    $sheet->setCellValue('J'.$currentRow, $ttDon);
    $sheet->setCellValue('K'.$currentRow, $ttGiao);
    
    // Tổng tiền
    $sheet->setCellValueExplicit('L'.$currentRow, $tongTien, DataType::TYPE_NUMERIC);
    $sheet->getStyle('L'.$currentRow)->getNumberFormat()->setFormatCode('#,##0');

    // Style Borders
    $sheet->getStyle("A{$currentRow}:L{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Căn chỉnh
    $sheet->getStyle("A{$currentRow}:B{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    // Wrap text cho Địa chỉ, NCC
    $sheet->getStyle("F{$currentRow}")->getAlignment()->setWrapText(true);
    $sheet->getStyle("I{$currentRow}")->getAlignment()->setWrapText(true);
    
    // Căn trên cùng
    $sheet->getStyle("A{$currentRow}:L{$currentRow}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:D{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP ĐƠN HÀNG');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

// Header thống kê
$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng số đơn');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Hoàn thành');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Đã hủy');
$sheet->setCellValue("D".($sumHeaderRow+1), 'Tổng doanh thu');

// Value thống kê
$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['HoanThanh']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['Huy']);
$sheet->setCellValue("D".($sumValueRow+1), $stats['TongDoanhThu']);
$sheet->getStyle("D".($sumValueRow+1))->getNumberFormat()->setFormatCode('#,##0 "VNĐ"');

// Style bảng tổng
$rangeSum = "A".($sumHeaderRow+1).":D".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('J'.$sigRow, 'Giám đốc duyệt');

$sheet->getStyle("B{$sigRow}:J{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:J{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('J'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":J".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":J".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

// In lại tên người xuất
$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','L') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}
// Giới hạn chiều rộng cột Địa chỉ (F) và NCC (I)
$sheet->getColumnDimension('F')->setAutoSize(false);
$sheet->getColumnDimension('F')->setWidth(35);
$sheet->getColumnDimension('I')->setAutoSize(false);
$sheet->getColumnDimension('I')->setWidth(25);

/* Output */
$filename = 'DonHang_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;