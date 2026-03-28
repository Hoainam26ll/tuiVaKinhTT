<?php declare(strict_types=1);
/* admin/xuat_nhacungcap_xlsx.php
 * LOGIC: Lọc theo Từ khóa, Trạng thái, Địa chỉ.
 * Tính toán số lượng sản phẩm đang cung cấp.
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

/* ===== 2. INPUTS & QUERY ===== */
$keyword = trim($_GET['keyword'] ?? '');
$status  = trim($_GET['status']  ?? '');
$address = trim($_GET['address'] ?? '');

function status_label_ncc(string $s): string {
    return match($s) {
        'HoatDong'    => 'Hoạt động',
        'NgungHopTac' => 'Ngừng hợp tác',
        default       => $s
    };
}

/* WHERE CLAUSE */
$where = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (ncc.TenNhaCungCap LIKE ? OR ncc.Email LIKE ? OR ncc.SDT LIKE ?)";
    $kw = "%{$keyword}%"; 
    array_push($params, $kw, $kw, $kw);
}
if ($status !== '') { 
    $where .= " AND ncc.TrangThai = ?"; 
    $params[] = $status; 
}
if ($address !== '') { 
    $where .= " AND ncc.DiaChi LIKE ?"; 
    $params[] = "%{$address}%"; 
}

/* QUERY: Join với bảng SanPham để đếm số lượng */
$sql = "
SELECT 
    ncc.MaNhaCungCap, 
    ncc.TenNhaCungCap, 
    ncc.Email, 
    ncc.SDT, 
    ncc.DiaChi,
    ncc.TrangThai, 
    ncc.MoTa,
    COALESCE(spc.total_sp, 0) AS TongSP,
    COALESCE(spc.conhang_sp, 0) AS SPConHang
FROM nhacungcap ncc
LEFT JOIN (
  SELECT MaNhaCungCap, COUNT(*) total_sp,
         SUM(CASE WHEN TrangThai='ConHang' THEN 1 ELSE 0 END) conhang_sp
  FROM sanpham GROUP BY MaNhaCungCap
) spc ON spc.MaNhaCungCap = ncc.MaNhaCungCap
{$where}
ORDER BY ncc.MaNhaCungCap DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    die("Lỗi truy vấn: " . $e->getMessage());
}

/* ===== 3. TÍNH TOÁN THỐNG KÊ ===== */
$stats = [
    'total'       => count($rows),
    'HoatDong'    => 0,
    'NgungHopTac' => 0,
    'TongSP'      => 0 // Tổng tất cả sản phẩm hệ thống nhập từ các NCC này
];

foreach ($rows as $r) {
    $stats['TongSP'] += (int)$r['TongSP'];

    if ($r['TrangThai'] === 'HoatDong') {
        $stats['HoatDong']++;
    } else {
        $stats['NgungHopTac']++;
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
$sheet->setTitle('NhaCungCap');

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

// Thông tin báo cáo (Góc phải - Merge đến cột G)
$sheet->mergeCells('F1:G1'); 
$sheet->setCellValue('F1', "Hải Phòng, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('F1')->getFont()->setBold(true);

$sheet->mergeCells('F2:G2'); 
$sheet->setCellValue('F2', 'MÃ BÁO CÁO: NCC-' . date('dmY-His'));
$sheet->getStyle('F2')->getFont()->setBold(true);

$sheet->mergeCells('F3:G3'); 
$sheet->setCellValue('F3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('F4:G4'); 
$sheet->setCellValue('F4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('F1:G4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:G7');
$sheet->setCellValue('A7', 'DANH SÁCH NHÀ CUNG CẤP');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
// Cột: A->G (7 cột)
$headers = ['STT', 'Tên Nhà Cung Cấp', 'SĐT', 'Email', 'Địa Chỉ', 'Sản Phẩm (Tổng/Còn)', 'Trạng Thái'];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

// Style Header
$sheet->getStyle("A{$headerRow}:G{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:G{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:G{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $r) {
    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    $sheet->setCellValue('B'.$currentRow, (string)$r['TenNhaCungCap']);
    
    // SĐT dạng text
    $sheet->setCellValueExplicit('C'.$currentRow, (string)$r['SDT'], DataType::TYPE_STRING);
    
    $sheet->setCellValue('D'.$currentRow, (string)$r['Email']);
    $sheet->setCellValue('E'.$currentRow, (string)$r['DiaChi']);
    
    // Format số lượng SP: Tổng / Còn
    $spInfo = (int)$r['TongSP'] . ' / ' . (int)$r['SPConHang'];
    $sheet->setCellValue('F'.$currentRow, $spInfo);
    
    $sheet->setCellValue('G'.$currentRow, status_label_ncc((string)$r['TrangThai']));

    // Style Borders
    $sheet->getStyle("A{$currentRow}:G{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Căn chỉnh
    $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("F{$currentRow}:G{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    // Wrap text cho Địa chỉ và Tên nếu dài
    $sheet->getStyle("B{$currentRow}")->getAlignment()->setWrapText(true);
    $sheet->getStyle("E{$currentRow}")->getAlignment()->setWrapText(true);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:D{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP NHÀ CUNG CẤP');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

// Tiêu đề
$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng số NCC');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Hoạt động');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Ngừng hợp tác');
$sheet->setCellValue("D".($sumHeaderRow+1), 'Tổng đầu SP cung cấp');

// Giá trị
$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['HoatDong']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['NgungHopTac']);
$sheet->setCellValue("D".($sumValueRow+1), $stats['TongSP']);

// Style bảng tổng
$rangeSum = "A".($sumHeaderRow+1).":D".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('F'.$sigRow, 'Giám đốc duyệt');

$sheet->getStyle("B{$sigRow}:F{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:F{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('F'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":F".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":F".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

// In lại tên người xuất
$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','G') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}
// Set lại cột Địa chỉ (E) rộng tối đa 40 để đẹp hơn
$sheet->getColumnDimension('E')->setAutoSize(false);
$sheet->getColumnDimension('E')->setWidth(40);

/* Output */
$filename = 'NhaCungCap_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;