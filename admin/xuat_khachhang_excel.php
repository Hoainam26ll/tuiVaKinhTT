<?php declare(strict_types=1);
/* admin/xuat_khachhang_xlsx.php
 * LOGIC: Lọc theo Từ khóa (Tên, Email, SĐT, ĐC, User) và Giới tính.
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
$keyword = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$gender  = isset($_GET['gender'])  ? trim((string)$_GET['gender'])  : '';

// Helper hiển thị trạng thái
function status_label_kh(string $s): string {
    return match($s) {
        'HoatDong' => 'Hoạt động',
        'BiKhoa'   => 'Bị khóa',
        default    => $s
    };
}

/* WHERE CLAUSE */
$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (
        kh.HoVaTen      LIKE ?
        OR kh.Email     LIKE ?
        OR kh.SDT       LIKE ?
        OR kh.DiaChi    LIKE ?
        OR tk.TenDangNhap LIKE ?
    ) ";
    $kw = '%' . $keyword . '%';
    // 5 dấu ? tương ứng 5 lần biến $kw
    array_push($params, $kw, $kw, $kw, $kw, $kw);
}

if ($gender !== '') {
    $where .= " AND kh.GioiTinh = ? ";
    $params[] = $gender;
}

/* QUERY */
$sql = "
    SELECT 
        kh.*, 
        tk.TenDangNhap,
        tk.Email AS EmailTK,
        tk.TrangThai AS TrangThaiTK,
        tk.PhanQuyen
    FROM khachhang kh
    JOIN taikhoan tk ON kh.MaTaiKhoan = tk.MaTaiKhoan
    {$where}
    ORDER BY kh.MaKhachHang DESC
";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    die("Lỗi truy vấn: " . $e->getMessage());
}

/* ===== 3. TÍNH TOÁN THỐNG KÊ ===== */
$stats = [
    'total'    => count($rows),
    'Nam'      => 0,
    'Nu'       => 0,
    'Khac'     => 0,
    'HoatDong' => 0,
    'BiKhoa'   => 0
];

foreach ($rows as $r) {
    // Thống kê giới tính
    $g = ucfirst(strtolower($r['GioiTinh'])); // Nam/Nu/Khac
    if (isset($stats[$g])) {
        $stats[$g]++;
    } else {
        $stats['Khac']++;
    }

    // Thống kê trạng thái TK
    $stt = $r['TrangThaiTK'];
    if ($stt === 'HoatDong') {
        $stats['HoatDong']++;
    } else {
        $stats['BiKhoa']++;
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
$sheet->setTitle('DanhSachKhachHang');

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

// Thông tin báo cáo (Góc phải - Merge đến cột I)
$sheet->mergeCells('H1:I1'); 
$sheet->setCellValue('H1', "Hải Phòng, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('H1')->getFont()->setBold(true);

$sheet->mergeCells('H2:I2'); 
$sheet->setCellValue('H2', 'MÃ BÁO CÁO: KH-' . date('dmY-His'));
$sheet->getStyle('H2')->getFont()->setBold(true);

$sheet->mergeCells('H3:I3'); 
$sheet->setCellValue('H3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('H4:I4'); 
$sheet->setCellValue('H4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('H1:I4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:I7');
$sheet->setCellValue('A7', 'DANH SÁCH KHÁCH HÀNG THÀNH VIÊN');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
// Cột: A->I (9 cột)
$headers = ['STT', 'Họ và Tên', 'Username', 'Email', 'SĐT', 'Giới Tính', 'Ngày Sinh', 'Địa Chỉ', 'Trạng Thái'];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

// Style Header
$sheet->getStyle("A{$headerRow}:I{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:I{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:I{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $r) {
    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    $sheet->setCellValue('B'.$currentRow, (string)$r['HoVaTen']);
    $sheet->setCellValue('C'.$currentRow, (string)$r['TenDangNhap']);
    $sheet->setCellValue('D'.$currentRow, (string)$r['Email']);
    
    // SĐT dạng text
    $sheet->setCellValueExplicit('E'.$currentRow, (string)$r['SDT'], DataType::TYPE_STRING);
    
    $sheet->setCellValue('F'.$currentRow, (string)$r['GioiTinh']);
    
    // Ngày sinh
    $dob = !empty($r['NgaySinh']) ? date('d/m/Y', strtotime($r['NgaySinh'])) : '';
    $sheet->setCellValue('G'.$currentRow, $dob);
    
    $sheet->setCellValue('H'.$currentRow, (string)$r['DiaChi']);
    $sheet->setCellValue('I'.$currentRow, status_label_kh((string)$r['TrangThaiTK']));

    // Style Borders
    $sheet->getStyle("A{$currentRow}:I{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Căn chỉnh
    $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("F{$currentRow}:G{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("I{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    // Wrap Text Địa chỉ
    $sheet->getStyle("H{$currentRow}")->getAlignment()->setWrapText(true);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:E{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP KHÁCH HÀNG');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

// Header thống kê
$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng số');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Nam');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Nữ');
$sheet->setCellValue("D".($sumHeaderRow+1), 'Hoạt động');
$sheet->setCellValue("E".($sumHeaderRow+1), 'Bị khóa');

// Value thống kê
$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['Nam']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['Nu']);
$sheet->setCellValue("D".($sumValueRow+1), $stats['HoatDong']);
$sheet->setCellValue("E".($sumValueRow+1), $stats['BiKhoa']);

// Style bảng tổng
$rangeSum = "A".($sumHeaderRow+1).":E".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":E".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":E".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('H'.$sigRow, 'Người duyệt');

$sheet->getStyle("B{$sigRow}:H{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:H{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('H'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":H".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":H".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

// In lại tên người xuất
$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','I') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}
// Giới hạn chiều rộng cột Địa chỉ
$sheet->getColumnDimension('H')->setAutoSize(false);
$sheet->getColumnDimension('H')->setWidth(35);

/* Output */
$filename = 'BaocaoKhachHang_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;