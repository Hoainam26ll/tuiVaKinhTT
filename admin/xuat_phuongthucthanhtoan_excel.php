<?php declare(strict_types=1);
/* admin/xuat_phuongthucthanhtoan_xlsx.php
 * CẬP NHẬT: Bỏ cột Mã Phương Thức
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

// Kiểm tra quyền
if (!isset($_SESSION['user'])) { header("Location: ../dangnhap.php"); exit(); }
if (($_SESSION['user']['PhanQuyen'] ?? '') === 'KhachHang') { header("Location: ../index.php"); exit(); }

/* ===== 1. INPUTS & QUERY ===== */
$keyword = trim($_GET['tukhoa'] ?? ''); 
$tt      = trim($_GET['trangthai'] ?? '');

function status_label_pt(string $s): string {
    return match($s) {
        'HoatDong'      => 'Hoạt động',
        'TamDung'       => 'Tạm dừng',
        'NgungHoatDong' => 'Ngừng hoạt động',
        default         => $s
    };
}

/* WHERE CLAUSE */
$conds = [];
$params = [];

if ($keyword !== '') {
    $conds[] = "TenPhuongThuc LIKE ?";
    $params[] = "%{$keyword}%";
}
if ($tt !== '' && in_array($tt, ['HoatDong','TamDung','NgungHoatDong'], true)) {
    $conds[] = "TrangThai = ?";
    $params[] = $tt;
}

$sql = "SELECT TenPhuongThuc, MoTa, TrangThai FROM phuongthucthanhtoan";
if ($conds) $sql .= " WHERE ".implode(' AND ', $conds);
$sql .= " ORDER BY MaPhuongThuc DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    die("Lỗi truy vấn: " . $e->getMessage());
}

/* ===== 2. TÍNH TOÁN THỐNG KÊ ===== */
$stats = [
    'total'         => count($rows),
    'HoatDong'      => 0,
    'TamDung'       => 0,
    'NgungHoatDong' => 0
];

foreach ($rows as $r) {
    $sttKey = $r['TrangThai'];
    if (isset($stats[$sttKey])) {
        $stats[$sttKey]++;
    }
}

/* ===== 3. LOGIC LẤY TÊN NGƯỜI XUẤT ===== */
$issuerName = trim($_SESSION['user']['HoVaTen'] ?? 'Quản trị viên');

/* ===== 4. TẠO EXCEL ===== */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('PTThanhToan');

// Setup trang in (Ngang)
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

// Thông tin báo cáo (Góc phải - Merge đến D vì bảng còn 4 cột)
$sheet->mergeCells('C1:D1'); 
$sheet->setCellValue('C1', "Hải Phòng, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('C1')->getFont()->setBold(true);

$sheet->mergeCells('C2:D2'); 
$sheet->setCellValue('C2', 'MÃ BÁO CÁO: PTTT-' . date('dmY-His'));
$sheet->getStyle('C2')->getFont()->setBold(true);

$sheet->mergeCells('C3:D3'); 
$sheet->setCellValue('C3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('C4:D4'); 
$sheet->setCellValue('C4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('C1:D4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:D7');
$sheet->setCellValue('A7', 'DANH SÁCH PHƯƠNG THỨC THANH TOÁN');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
// Cột: A, B, C, D (Đã bỏ Mã PT)
$headers = ['STT', 'Tên Phương Thức', 'Trạng Thái', 'Mô Tả'];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

// Style Header
$sheet->getStyle("A{$headerRow}:D{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:D{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:D{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $r) {
    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    $sheet->setCellValue('B'.$currentRow, (string)$r['TenPhuongThuc']);
    $sheet->setCellValue('C'.$currentRow, status_label_pt((string)$r['TrangThai']));
    $sheet->setCellValue('D'.$currentRow, (string)$r['MoTa']);

    // Kẻ bảng
    $sheet->getStyle("A{$currentRow}:D{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Căn giữa STT, Trạng thái
    $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("C{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    // Cột Mô tả cho phép xuống dòng
    $sheet->getStyle("D{$currentRow}")->getAlignment()->setWrapText(true);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:D{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP TRẠNG THÁI');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng cộng');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Hoạt động');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Tạm dừng');
$sheet->setCellValue("D".($sumHeaderRow+1), 'Ngừng hoạt động');

$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['HoatDong']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['TamDung']);
$sheet->setCellValue("D".($sumValueRow+1), $stats['NgungHoatDong']);

$rangeSum = "A".($sumHeaderRow+1).":D".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('C'.$sigRow, 'Người duyệt'); // Đẩy sang C cho cân đối hơn vì bảng hẹp

$sheet->getStyle("B{$sigRow}:C{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:C{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('C'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":C".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":C".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','C') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}
// Cột mô tả (D) set rộng cố định
$sheet->getColumnDimension('D')->setWidth(40);

/* Output */
$filename = 'PTThanhToan_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;