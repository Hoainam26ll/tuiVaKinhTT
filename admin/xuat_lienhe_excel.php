<?php
/* admin/xuat_lienhe_xlsx.php
 * BÁO CÁO EXCEL LIÊN HỆ - Chuẩn Template
 */
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/batloisql.php'; // Nếu có sử dụng hàm pdo_execute_or_errorpage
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

require_staff_or_admin($pdo);

/* ===== 1. INPUTS & QUERY ===== */
$keyword = trim((string)($_GET['q'] ?? ''));
$status  = trim((string)($_GET['status'] ?? ''));

/* WHERE CLAUSE */
$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (HoTen LIKE ? OR Email LIKE ? OR SoDienThoai LIKE ?)";
    $kw = "%{$keyword}%";
    array_push($params, $kw, $kw, $kw);
}
if ($status !== '') {
    $where .= " AND TrangThai = ?";
    $params[] = $status;
}

/* QUERY */
$sql = "SELECT * FROM lienhe {$where} ORDER BY NgayGui DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== 2. THỐNG KÊ ===== */
$stats = [
    'total' => count($rows),
    'Chưa xử lý'  => 0,
    'Đã phản hồi' => 0
];

foreach ($rows as $r) {
    $st = $r['TrangThai'];
    if (isset($stats[$st])) $stats[$st]++;
}

/* ===== 3. ISSUER INFO ===== */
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
if ($issuerName === '') $issuerName = 'Nhân viên';

/* ===== 4. CREATE EXCEL ===== */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('DS_LienHe');

// Page Setup
$sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
$sheet->getPageSetup()->setFitToWidth(1);
$sheet->getPageSetup()->setFitToHeight(0);

// --- HEADER ---
$COMPANY = [
    'name'    => 'CÔNG TY TNHH DREAMBAG',
    'addr'    => '1/115 Đường Máng Nước, An Dương, Hải Phòng',
    'contact' => 'Hotline: 0989.567.499',
];

// Logo
$logoPaths = [__DIR__.'/../assets/logo.png', __DIR__.'/../images/logo.png'];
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

// Company Info
$sheet->setCellValue('B1', $COMPANY['name']);
$sheet->getStyle('B1')->getFont()->setBold(true)->setSize(11);
$sheet->setCellValue('B2', 'ĐC: ' . $COMPANY['addr']);
$sheet->setCellValue('B3', $COMPANY['contact']);

// Report Meta
$sheet->mergeCells('F1:H1'); 
$sheet->setCellValue('F1', "TP.HCM, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('F1')->getFont()->setBold(true);

$sheet->mergeCells('F2:H2'); 
$sheet->setCellValue('F2', 'MÃ BC: LH-' . date('dmY-His'));
$sheet->getStyle('F2')->getFont()->setBold(true);

$sheet->mergeCells('F3:H3'); 
$sheet->setCellValue('F3', 'Người xuất: ' . $issuerName);

$sheet->getStyle('F1:H3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Main Title
$sheet->mergeCells('A6:H6');
$sheet->setCellValue('A6', 'DANH SÁCH LIÊN HỆ KHÁCH HÀNG');
$sheet->getStyle('A6')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// --- DATA TABLE ---
$headerRow = 8;
$headers = ['STT', 'Họ Tên', 'Email', 'SĐT', 'Chủ Đề', 'Nội Dung', 'Ngày Gửi', 'Trạng Thái'];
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
    $sheet->setCellValue('B'.$currentRow, $r['HoTen']);
    $sheet->setCellValue('C'.$currentRow, $r['Email']);
    $sheet->setCellValueExplicit('D'.$currentRow, $r['SoDienThoai'], DataType::TYPE_STRING);
    $sheet->setCellValue('E'.$currentRow, $r['ChuDe']);
    $sheet->setCellValue('F'.$currentRow, $r['NoiDung']);
    $sheet->setCellValue('G'.$currentRow, date('d/m/Y H:i', strtotime($r['NgayGui'])));
    $sheet->setCellValue('H'.$currentRow, $r['TrangThai']);

    // Style Borders
    $sheet->getStyle("A{$currentRow}:H{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Alignments
    $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("G{$currentRow}:H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("A{$currentRow}:H{$currentRow}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);

    // Color Status
    if ($r['TrangThai'] == 'Chưa xử lý') {
        $sheet->getStyle('H'.$currentRow)->getFont()->getColor()->setRGB('FF0000');
    } else {
        $sheet->getStyle('H'.$currentRow)->getFont()->getColor()->setRGB('008000');
    }

    $currentRow++; 
    $stt++;
}

// Wrap Text for Content column (F)
$sheet->getColumnDimension('F')->setWidth(50);
$sheet->getStyle("F".($headerRow+1).":F".($currentRow-1))->getAlignment()->setWrapText(true);

// --- SUMMARY TABLE ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:C{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP SỐ LIỆU');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng số');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Chưa xử lý');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Đã phản hồi');

$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['Chưa xử lý']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['Đã phản hồi']);

// Style Summary
$rangeSum = "A".($sumHeaderRow+1).":C".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":C".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":C".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');

// --- SIGNATURES ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('G'.$sigRow, 'Người duyệt');

$sheet->getStyle("B{$sigRow}:G{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:G{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('G'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":G".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":G".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// AutoSize Columns
foreach (range('A','H') as $col) { 
    if($col != 'F') $sheet->getColumnDimension($col)->setAutoSize(true); 
}

/* OUTPUT */
$filename = 'BaoCaoLienHe_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>