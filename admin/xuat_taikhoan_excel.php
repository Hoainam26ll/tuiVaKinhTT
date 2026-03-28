<?php
/* admin/xuat_taikhoan_xlsx.php
 * HOÀN CHỈNH:
 * 1. Lấy tên người xuất từ DB.
 * 2. Lấy tên chủ tài khoản (Nhân viên/Khách hàng).
 * 3. Có bảng tổng hợp, logo, chữ ký.
 * 4. Đã sửa lỗi cú pháp getAlignment/getFont.
 */
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/batloisql.php';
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

require_admin($pdo);

/* ===== 1. INPUTS & QUERY ===== */
$keyword    = trim((string)($_GET['keyword'] ?? ''));
$roleRaw    = trim((string)($_GET['role']    ?? ''));
$statusRaw  = trim((string)($_GET['status']  ?? ''));

$allowedRoles   = ['KhachHang','NhanVien','QuanTriVien'];
$roleFilter     = in_array($roleRaw, $allowedRoles, true) ? $roleRaw : '';
$allowedStatus  = ['HoatDong','BiKhoa'];
$statusFilter   = in_array($statusRaw, $allowedStatus, true) ? $statusRaw : '';

function role_label(string $r): string {
    return ['KhachHang'=>'Khách Hàng','NhanVien'=>'Nhân viên','QuanTriVien'=>'Quản trị viên'][$r] ?? $r;
}
function status_label(string $s): string {
    return ['HoatDong'=>'Hoạt động','BiKhoa'=>'Bị khóa'][$s] ?? $s;
}

/* WHERE */
$where  = " WHERE 1=1 ";
$params = [];
if ($keyword !== '') { 
    $where .= " AND (tk.TenDangNhap LIKE ? OR tk.Email LIKE ?)"; 
    $kw="%{$keyword}%"; 
    $params[]=$kw; $params[]=$kw; 
}
if ($roleFilter   !== '') { $where .= " AND tk.PhanQuyen = ?"; $params[]=$roleFilter; }
if ($statusFilter !== '') { $where .= " AND tk.TrangThai = ?"; $params[]=$statusFilter; }

/* QUERY CHÍNH */
$sql = "
SELECT
  tk.MaTaiKhoan,
  tk.TenDangNhap,
  tk.Email,
  tk.PhanQuyen,
  tk.TrangThai,
  nv.HoVaTen   AS TenNhanVien,
  kh.HoVaTen   AS TenKhachHang
FROM taikhoan tk
LEFT JOIN nhanvien  nv ON nv.MaTaiKhoan = tk.MaTaiKhoan
LEFT JOIN khachhang kh ON kh.MaTaiKhoan = tk.MaTaiKhoan
{$where}
ORDER BY tk.MaTaiKhoan DESC";

$stmt = $pdo->prepare($sql);
pdo_execute_or_errorpage($stmt, $params, 'Xuất XLSX: nạp dữ liệu', 'quanlytaikhoan.php');
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== 2. TÍNH TOÁN THỐNG KÊ ===== */
$stats = [
    'total'       => count($rows),
    'QuanTriVien' => 0,
    'NhanVien'    => 0,
    'KhachHang'   => 0,
    'HoatDong'    => 0,
    'BiKhoa'      => 0
];

foreach ($rows as $r) {
    $role = $r['PhanQuyen'];
    if (isset($stats[$role])) $stats[$role]++;
    
    $stt = $r['TrangThai'];
    if (isset($stats[$stt])) $stats[$stt]++;
}

/* ===== 3. LOGIC LẤY TÊN NGƯỜI XUẤT (ISSUER) ===== */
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

/* ===== 4. TẠO EXCEL ===== */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('DanhSachTaiKhoan');

// Setup trang in
$sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
$sheet->getPageSetup()->setFitToWidth(1); 
$sheet->getPageSetup()->setFitToHeight(0); 

// --- A. HEADER (LOGO + INFO) ---
$COMPANY = [
    'name'   => 'CÔNG TY TNHH DREAMBAG',
    'addr'   => '1/115 Đường Máng Nước, An Dương, Hải Phòng',
    'contact'=> 'Hotline: 0989.567.499',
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

// Thông tin báo cáo (Góc phải)
$sheet->mergeCells('E1:F1'); 
$sheet->setCellValue('E1', "TP.HCM, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('E1')->getFont()->setBold(true);

$sheet->mergeCells('E2:F2'); 
$sheet->setCellValue('E2', 'MÃ BÁO CÁO: TK-' . date('dmY-His'));
$sheet->getStyle('E2')->getFont()->setBold(true);

$sheet->mergeCells('E3:F3'); 
$sheet->setCellValue('E3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('E4:F4'); 
$sheet->setCellValue('E4', 'Người xuất: ' . $issuerName);

$sheet->mergeCells('E5:F5'); 
$sheet->setCellValue('E5', 'Tổng số: ' . $stats['total'] . ' bản ghi');
$sheet->getStyle('E5')->getFont()->setBold(true);

$sheet->getStyle('E1:F5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:F7');
$sheet->setCellValue('A7', 'DANH SÁCH TÀI KHOẢN HỆ THỐNG');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
$headers = ['STT', 'Tên đăng nhập', 'Email', 'Họ tên', 'Quyền', 'Trạng thái'];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

// Style Header
$sheet->getStyle("A{$headerRow}:F{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:F{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:F{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $r) {
    // Logic lấy tên
    $fullName = $r['TenNhanVien']; 
    if (empty($fullName)) $fullName = $r['TenKhachHang'];
    if (empty($fullName)) $fullName = '';

    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    $sheet->setCellValue('B'.$currentRow, (string)$r['TenDangNhap']);
    $sheet->setCellValue('C'.$currentRow, (string)$r['Email']);
    $sheet->setCellValue('D'.$currentRow, $fullName);
    $sheet->setCellValue('E'.$currentRow, role_label((string)$r['PhanQuyen']));
    $sheet->setCellValue('F'.$currentRow, status_label((string)$r['TrangThai']));

    $sheet->getStyle("A{$currentRow}:F{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:F{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP SỐ LIỆU');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng số');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Quản trị viên');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Nhân viên');
$sheet->setCellValue("D".($sumHeaderRow+1), 'Khách hàng');
$sheet->setCellValue("E".($sumHeaderRow+1), 'Hoạt động');
$sheet->setCellValue("F".($sumHeaderRow+1), 'Bị khóa');

$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['QuanTriVien']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['NhanVien']);
$sheet->setCellValue("D".($sumValueRow+1), $stats['KhachHang']);
$sheet->setCellValue("E".($sumValueRow+1), $stats['HoatDong']);
$sheet->setCellValue("F".($sumValueRow+1), $stats['BiKhoa']);

$rangeSum = "A".($sumHeaderRow+1).":F".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":F".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":F".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ (PHẦN SỬA LỖI CÚ PHÁP) ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('E'.$sigRow, 'Người duyệt');

// SỬA LỖI: Tách setBold và setHorizontal ra 2 dòng riêng biệt
$sheet->getStyle("B{$sigRow}:E{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:E{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('E'.($sigRow+1), '(Ký và đóng dấu)');

// SỬA LỖI: Tách setHorizontal và setItalic/setSize ra
$sheet->getStyle("B".($sigRow+1).":E".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":E".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

// Thêm tên người xuất vào bên dưới
$sheet->setCellValue('B'.($sigRow+4), $issuerName);

// SỬA LỖI: Tách setBold/setSize và setHorizontal ra
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','F') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}

/* Output */
$filename = 'BaoCaoTaiKhoan_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;