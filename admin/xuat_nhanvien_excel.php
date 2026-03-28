<?php declare(strict_types=1);
/* admin/xuat_nhanvien_xlsx.php
 * FIX: Đã thêm logic truy vấn lại Họ Tên người xuất từ bảng nhanvien
 * (Vì bảng taikhoan không có cột HoVaTen)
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
$keyword = trim($_GET['tukhoa'] ?? $_GET['keyword'] ?? '');

function role_label_nv(string $r): string {
    return match($r) {
        'QuanTriVien'     => 'Quản trị viên',
        'NhanVienBanHang' => 'NV Bán hàng',
        'NhanVienKho'     => 'NV Kho',
        'NhanVienCSKH'    => 'NV CSKH',
        'KeToan'          => 'Kế toán',
        default           => $r
    };
}

// SQL Logic
$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (
        nv.HoVaTen LIKE ? OR 
        nv.Email LIKE ? OR 
        nv.SDT LIKE ? OR 
        tk.TenDangNhap LIKE ? OR 
        nv.ChucVu LIKE ?
    )";
    $kw = "%{$keyword}%";
    $params = [$kw, $kw, $kw, $kw, $kw];
}

$sql = "
    SELECT 
        nv.MaNhanVien,
        nv.HoVaTen,
        nv.Email,
        nv.SDT,
        nv.ChucVu,
        nv.Luong,
        nv.TrangThai AS TrangThaiNV,
        tk.TenDangNhap,
        tk.TrangThai AS TrangThaiTK
    FROM nhanvien nv
    JOIN taikhoan tk ON nv.MaTaiKhoan = tk.MaTaiKhoan
    {$where}
    ORDER BY nv.MaNhanVien DESC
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
    'total'       => count($rows),
    'DangLamViec' => 0,
    'DaNghiViec'  => 0,
    'TongLuong'   => 0.0
];

foreach ($rows as $r) {
    $stats['TongLuong'] += (float)$r['Luong'];
    if ($r['TrangThaiNV'] === 'Đang làm việc') {
        $stats['DangLamViec']++;
    } else {
        $stats['DaNghiViec']++;
    }
}

/* ===== 4. LOGIC LẤY TÊN NGƯỜI XUẤT (QUAN TRỌNG) ===== */
// Logic: Nếu session không có HoVaTen (do login chỉ select bảng taikhoan), thì query bảng nhanvien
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
// Fallback nếu vẫn không tìm thấy
if ($issuerName === '') {
    $issuerName = 'Quản trị viên';
}

/* ===== 5. TẠO EXCEL ===== */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('DanhSachNhanVien');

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

// Thông tin báo cáo
$sheet->mergeCells('G1:H1'); 
$sheet->setCellValue('G1', "Hải Phòng, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('G1')->getFont()->setBold(true);

$sheet->mergeCells('G2:H2'); 
$sheet->setCellValue('G2', 'MÃ BÁO CÁO: NV-' . date('dmY-His'));
$sheet->getStyle('G2')->getFont()->setBold(true);

$sheet->mergeCells('G3:H3'); 
$sheet->setCellValue('G3', 'Xuất lúc: ' . date('d/m/Y H:i'));

// In tên người xuất (HoVaTen) ra đây
$sheet->mergeCells('G4:H4'); 
$sheet->setCellValue('G4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('G1:H4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:H7');
$sheet->setCellValue('A7', 'DANH SÁCH NHÂN SỰ');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
$headers = ['STT', 'Họ và Tên', 'Tài Khoản', 'SĐT', 'Email', 'Chức Vụ', 'Lương CB', 'Trạng Thái'];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

$sheet->getStyle("A{$headerRow}:H{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:H{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:H{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $r) {
    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    $sheet->setCellValue('B'.$currentRow, (string)$r['HoVaTen']); // <--- Cột Họ và Tên đây
    $sheet->setCellValue('C'.$currentRow, (string)$r['TenDangNhap']);
    $sheet->setCellValueExplicit('D'.$currentRow, (string)$r['SDT'], DataType::TYPE_STRING);
    $sheet->setCellValue('E'.$currentRow, (string)$r['Email']);
    $sheet->setCellValue('F'.$currentRow, role_label_nv((string)$r['ChucVu']));
    
    $sheet->setCellValueExplicit('G'.$currentRow, (float)$r['Luong'], DataType::TYPE_NUMERIC);
    $sheet->getStyle('G'.$currentRow)->getNumberFormat()->setFormatCode('#,##0');

    $sheet->setCellValue('H'.$currentRow, (string)$r['TrangThaiNV']);

    $sheet->getStyle("A{$currentRow}:H{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:D{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP NHÂN SỰ');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng số NV');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Đang làm việc');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Đã nghỉ việc');
$sheet->setCellValue("D".($sumHeaderRow+1), 'Tổng quỹ lương');

$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['DangLamViec']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['DaNghiViec']);
$sheet->setCellValue("D".($sumValueRow+1), $stats['TongLuong']);
$sheet->getStyle("D".($sumValueRow+1))->getNumberFormat()->setFormatCode('#,##0 "VNĐ"');

$rangeSum = "A".($sumHeaderRow+1).":D".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('G'.$sigRow, 'Giám đốc duyệt');

$sheet->getStyle("B{$sigRow}:G{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:G{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('G'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":G".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":G".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

// In lại tên người xuất ở phần chữ ký
$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','H') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}

/* Output */
$filename = 'NhanVien_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;