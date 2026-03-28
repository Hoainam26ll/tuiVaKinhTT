<?php declare(strict_types=1);
/* admin/xuat_khuyenmai_xlsx.php
 * LOGIC: Lọc theo Từ khóa, Trạng thái, Kiểu, Loại.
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
$kieu    = trim($_GET['kieu']    ?? '');
$loai    = trim($_GET['loai']    ?? '');

// Helper Functions hiển thị đẹp
function kieu_label(string $k): string {
    return match($k) {
        'TOAN_SHOP'   => 'Toàn Shop',
        'PHAM_VI'     => 'Phạm vi SP',
        'MA_GIAM_GIA' => 'Mã giảm giá',
        default       => $k
    };
}

function loai_label(string $l): string {
    return match($l) {
        'Phan_Tram'        => 'Phần trăm',
        'SoTien'           => 'Số tiền',
        'MienPhiVanChuyen' => 'Freeship',
        default            => $l
    };
}

/* WHERE CLAUSE */
$where = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (km.TenKhuyenMai LIKE ? OR km.MaVoucher LIKE ? OR COALESCE(km.MoTa,'') LIKE ?)";
    $kw = "%{$keyword}%"; 
    array_push($params, $kw, $kw, $kw);
}
if ($status !== '') { 
    $where .= " AND km.TrangThai = ?"; 
    $params[] = $status; 
}
if ($kieu !== '') { 
    $where .= " AND km.KieuApDung = ?"; 
    $params[] = $kieu; 
}
if ($loai !== '') { 
    $where .= " AND km.Loai = ?"; 
    $params[] = $loai; 
}

/* QUERY: Join bảng SanPham để đếm số SP áp dụng */
$sql = "
SELECT 
    km.*, 
    COALESCE(spc.so_sp, 0) AS SoSP
FROM khuyenmai km
LEFT JOIN (
  SELECT MaKhuyenMai, COUNT(*) so_sp 
  FROM sanpham 
  WHERE MaKhuyenMai IS NOT NULL 
  GROUP BY MaKhuyenMai
) spc ON spc.MaKhuyenMai = km.MaKhuyenMai
{$where}
ORDER BY km.MaKhuyenMai DESC";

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
    'HoatDong' => 0,
    'HetHan'   => 0 // Hoặc trạng thái khác
];

foreach ($rows as $r) {
    if ($r['TrangThai'] === 'HoatDong') {
        $stats['HoatDong']++;
    } else {
        $stats['HetHan']++;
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
$sheet->setTitle('KhuyenMai');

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

// Thông tin báo cáo (Góc phải - Merge đến cột K)
$sheet->mergeCells('I1:K1'); 
$sheet->setCellValue('I1', "Hải Phòng, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('I1')->getFont()->setBold(true);

$sheet->mergeCells('I2:K2'); 
$sheet->setCellValue('I2', 'MÃ BÁO CÁO: KM-' . date('dmY-His'));
$sheet->getStyle('I2')->getFont()->setBold(true);

$sheet->mergeCells('I3:K3'); 
$sheet->setCellValue('I3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('I4:K4'); 
$sheet->setCellValue('I4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('I1:K4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:K7');
$sheet->setCellValue('A7', 'DANH SÁCH CHƯƠNG TRÌNH KHUYẾN MÃI');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
// Cột: A->K (11 cột)
$headers = ['STT', 'Tên KM', 'Mã Voucher', 'Kiểu', 'Loại', 'Giá Trị', 'Ngày BĐ', 'Ngày KT', 'Số SP Áp Dụng', 'Trạng Thái', 'Mô Tả'];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

// Style Header
$sheet->getStyle("A{$headerRow}:K{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:K{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:K{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $r) {
    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    $sheet->setCellValue('B'.$currentRow, (string)$r['TenKhuyenMai']);
    $sheet->setCellValue('C'.$currentRow, (string)($r['MaVoucher'] ?? ''));
    $sheet->setCellValue('D'.$currentRow, kieu_label((string)$r['KieuApDung']));
    $sheet->setCellValue('E'.$currentRow, loai_label((string)$r['Loai']));
    
    // Xử lý giá trị (Thêm % hoặc VNĐ)
    $val = (float)$r['GiaTri'];
    if ($r['Loai'] == 'Phan_Tram') {
        $sheet->setCellValue('F'.$currentRow, $val . '%');
    } else {
        $sheet->setCellValueExplicit('F'.$currentRow, $val, DataType::TYPE_NUMERIC);
        $sheet->getStyle('F'.$currentRow)->getNumberFormat()->setFormatCode('#,##0');
    }

    // Format ngày
    $bd = !empty($r['NgayBatDau']) ? date('d/m/Y', strtotime($r['NgayBatDau'])) : '';
    $kt = !empty($r['NgayKetThuc']) ? date('d/m/Y', strtotime($r['NgayKetThuc'])) : '';
    
    $sheet->setCellValue('G'.$currentRow, $bd);
    $sheet->setCellValue('H'.$currentRow, $kt);
    
    // Số SP
    $sheet->setCellValueExplicit('I'.$currentRow, (int)$r['SoSP'], DataType::TYPE_NUMERIC);
    
    $sheet->setCellValue('J'.$currentRow, (string)$r['TrangThai']);
    $sheet->setCellValue('K'.$currentRow, (string)$r['MoTa']);

    // Style Borders
    $sheet->getStyle("A{$currentRow}:K{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Căn chỉnh
    $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("G{$currentRow}:J{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    // Wrap Text
    $sheet->getStyle("B{$currentRow}")->getAlignment()->setWrapText(true);
    $sheet->getStyle("K{$currentRow}")->getAlignment()->setWrapText(true);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:C{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP KHUYẾN MÃI');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng chương trình');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Đang hoạt động');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Ngừng/Hết hạn');

$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['HoatDong']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['HetHan']);

// Style bảng tổng
$rangeSum = "A".($sumHeaderRow+1).":C".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":C".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":C".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('I'.$sigRow, 'Giám đốc duyệt');

$sheet->getStyle("B{$sigRow}:I{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:I{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('I'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":I".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":I".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

// Tên người xuất
$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','K') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}
// Set độ rộng cố định cho Mô tả (K)
$sheet->getColumnDimension('K')->setAutoSize(false);
$sheet->getColumnDimension('K')->setWidth(40);

/* Output */
$filename = 'KhuyenMai_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;