<?php declare(strict_types=1);
/* admin/xuat_baohanh_xlsx.php
 * CẬP NHẬT: Bỏ cột Mã Bảo Hành, giữ Mã Đơn.
 * LOGIC: Lọc theo Từ khóa, Trạng thái.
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
require_staff_or_admin($pdo);

/* ===== 2. INPUTS & QUERY ===== */
$keyword   = trim($_GET['tukhoa'] ?? '');
$trangThai = trim($_GET['trangthai'] ?? '');

// Helper hiển thị trạng thái
function status_label_bh(string $s): string {
    return match($s) {
        'Con Bao Hanh' => 'Còn bảo hành',
        'Het Bao Hanh' => 'Hết hạn',
        default        => $s
    };
}

/* WHERE CLAUSE */
$conditions = [];
$params     = [];

if ($keyword !== '') {
    $conditions[] = "(sp.TenSanPham LIKE ? OR kh.HoVaTen LIKE ? OR kh.SDT LIKE ? OR bh.MaDonHang LIKE ?)";
    $like = "%{$keyword}%";
    array_push($params, $like, $like, $like, $like);
}
if ($trangThai !== '') {
    $conditions[] = "bh.TrangThai = ?";
    $params[] = $trangThai;
}

$sql = "
    SELECT 
        bh.*, 
        sp.TenSanPham, 
        kh.HoVaTen, 
        kh.SDT 
    FROM baohanh bh
    JOIN sanpham sp ON bh.MaSanPham = sp.MaSanPham
    LEFT JOIN khachhang kh ON bh.MaKhachHang = kh.MaKhachHang
";

if ($conditions) {
    $sql .= " WHERE " . implode(' AND ', $conditions);
}
$sql .= " ORDER BY bh.NgayKetThuc ASC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    die("Lỗi truy vấn: " . $e->getMessage());
}

/* ===== 3. TÍNH TOÁN THỐNG KÊ ===== */
$stats = [
    'total'      => count($rows),
    'ConBaoHanh' => 0,
    'HetBaoHanh' => 0
];

foreach ($rows as $r) {
    if ($r['TrangThai'] === 'Con Bao Hanh') {
        $stats['ConBaoHanh']++;
    } else {
        $stats['HetBaoHanh']++;
    }
}

/* ===== 4. LOGIC LẤY TÊN NGƯỜI XUẤT ===== */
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

/* ===== 5. TẠO EXCEL ===== */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('BaoHanh');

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

// Thông tin báo cáo (Góc phải - Merge đến cột H)
$sheet->mergeCells('G1:H1'); 
$sheet->setCellValue('G1', "Hải Phòng, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('G1')->getFont()->setBold(true);

$sheet->mergeCells('G2:H2'); 
$sheet->setCellValue('G2', 'MÃ BÁO CÁO: BH-' . date('dmY-His'));
$sheet->getStyle('G2')->getFont()->setBold(true);

$sheet->mergeCells('G3:H3'); 
$sheet->setCellValue('G3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('G4:H4'); 
$sheet->setCellValue('G4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('G1:H4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:H7');
$sheet->setCellValue('A7', 'DANH SÁCH BẢO HÀNH SẢN PHẨM');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
// Cột: A->H (8 cột - Đã bỏ Mã BH)
$headers = ['STT', 'Mã Đơn', 'Sản Phẩm', 'Khách Hàng', 'SĐT', 'Ngày BĐ', 'Ngày KT', 'Trạng Thái'];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

// Style Header
$sheet->getStyle("A{$headerRow}:H{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:H{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:H{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $r) {
    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    
    // Mã Đơn
    $sheet->setCellValueExplicit('B'.$currentRow, (string)$r['MaDonHang'], DataType::TYPE_STRING);
    
    // Sản Phẩm (Cột C)
    $sheet->setCellValue('C'.$currentRow, (string)$r['TenSanPham']);
    
    $sheet->setCellValue('D'.$currentRow, (string)$r['HoVaTen']);
    $sheet->setCellValueExplicit('E'.$currentRow, (string)$r['SDT'], DataType::TYPE_STRING);
    
    // Ngày tháng
    $bd = !empty($r['NgayBatDau']) ? date('d/m/Y', strtotime($r['NgayBatDau'])) : '';
    $kt = !empty($r['NgayKetThuc']) ? date('d/m/Y', strtotime($r['NgayKetThuc'])) : '';
    
    $sheet->setCellValue('F'.$currentRow, $bd);
    $sheet->setCellValue('G'.$currentRow, $kt);
    
    $sheet->setCellValue('H'.$currentRow, status_label_bh((string)$r['TrangThai']));

    // Style Borders
    $sheet->getStyle("A{$currentRow}:H{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Căn chỉnh
    $sheet->getStyle("A{$currentRow}:B{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER); // STT, Mã Đơn
    $sheet->getStyle("F{$currentRow}:H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER); // Ngày, TT
    
    // Wrap Text Sản phẩm (C) vì tên dài
    $sheet->getStyle("C{$currentRow}")->getAlignment()->setWrapText(true);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:C{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP BẢO HÀNH');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

// Header
$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng hồ sơ');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Còn bảo hành');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Hết hạn');

// Value
$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['ConBaoHanh']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['HetBaoHanh']);

// Style bảng tổng
$rangeSum = "A".($sumHeaderRow+1).":C".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":C".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":C".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('G'.$sigRow, 'Người duyệt'); // Cột G cho cân (tổng có A-H)

$sheet->getStyle("B{$sigRow}:G{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:G{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('G'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":G".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":G".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

// Tên người xuất
$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','H') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}
// Set độ rộng cố định cho Sản phẩm (C)
$sheet->getColumnDimension('C')->setAutoSize(false);
$sheet->getColumnDimension('C')->setWidth(40);

/* Output */
$filename = 'BaoHanh_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;