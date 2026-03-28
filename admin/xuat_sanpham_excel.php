<?php
/* admin/xuat_sanpham_xlsx.php
 * LOGIC: Dựa trên code gốc bạn cung cấp (Lọc đa điều kiện, Sort, Join bảng).
 * GIAO DIỆN: Chuẩn hóa theo template báo cáo (Logo, Header xanh, Chữ ký).
 */
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/* ===== 1. AUTH & INPUTS (Logic gốc của bạn) ===== */
if (!isset($_SESSION['user'])) { header("Location: ../dangnhap.php"); exit(); }
// Chỉ chặn khách hàng, giữ quyền Admin/NhanVien
if (($_SESSION['user']['PhanQuyen'] ?? '') === 'KhachHang') { header("Location: ../index.php"); exit(); }

$keyword  = trim($_GET['keyword'] ?? '');
$category = trim($_GET['category'] ?? '');
$status   = trim($_GET['status'] ?? '');
$supplier = trim($_GET['supplier'] ?? '');
$gender   = trim($_GET['gender'] ?? '');
$color    = trim($_GET['color'] ?? '');
$hasPromo = trim($_GET['haspromo'] ?? '');
$minPrice = ($_GET['min_price'] ?? '') !== '' ? (float)$_GET['min_price'] : null;
$maxPrice = ($_GET['max_price'] ?? '') !== '' ? (float)$_GET['max_price'] : null;
$sort     = trim($_GET['sort'] ?? 'newest');

/* ===== WHERE CLAUSE (Logic gốc) ===== */
$where = []; $params = [];
if ($keyword !== '') { $where[] = "sp.TenSanPham LIKE ?"; $params[] = "%$keyword%"; }
if ($category !== '') { $where[] = "sp.MaDanhMucSanPham=?"; $params[] = (int)$category; }
if ($status   !== '') { $where[] = "sp.TrangThai=?"; $params[] = $status; }
if ($supplier !== '') { $where[] = "sp.MaNhaCungCap=?"; $params[] = (int)$supplier; }
if ($gender   !== '') { $where[] = "sp.GioiTinh=?"; $params[] = $gender; }
if ($color    !== '') { $where[] = "sp.MauSac=?"; $params[] = $color; }
if ($hasPromo === '1') $where[] = "sp.MaKhuyenMai IS NOT NULL";
elseif ($hasPromo === '0') $where[] = "sp.MaKhuyenMai IS NULL";
if (!is_null($minPrice)) { $where[] = "sp.Gia>=?"; $params[] = $minPrice; }
if (!is_null($maxPrice)) { $where[] = "sp.Gia<=?"; $params[] = $maxPrice; }
$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

/* ===== SORT (Logic gốc) ===== */
$sortSql = "sp.MaSanPham DESC";
switch ($sort) {
  case 'price_asc':  $sortSql = "sp.Gia ASC"; break;
  case 'price_desc': $sortSql = "sp.Gia DESC"; break;
  case 'qty_asc':    $sortSql = "sp.SoLuong ASC"; break;
  case 'qty_desc':   $sortSql = "sp.SoLuong DESC"; break;
  case 'name_asc':   $sortSql = "sp.TenSanPham ASC"; break;
  case 'name_desc':  $sortSql = "sp.TenSanPham DESC"; break;
}

/* ===== QUERY (Logic gốc) ===== */
$sql = "
SELECT sp.MaSanPham, sp.TenSanPham, sp.Gia, sp.SoLuong, sp.TrangThai,
       sp.MauSac, sp.GioiTinh, sp.ThoiGianBaoHanh,
       dm.TenDanhMucSanPham, ncc.TenNhaCungCap, km.TenKhuyenMai
FROM sanpham sp
JOIN danhmucsanpham dm ON sp.MaDanhMucSanPham = dm.MaDanhMucSanPham
LEFT JOIN nhacungcap ncc ON sp.MaNhaCungCap = ncc.MaNhaCungCap
LEFT JOIN khuyenmai km ON sp.MaKhuyenMai = km.MaKhuyenMai
$whereSql
ORDER BY $sortSql";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===== TÍNH TOÁN THỐNG KÊ (Cho bảng tổng hợp cuối trang) ===== */
$stats = [
    'total_qty'  => count($rows),
    'total_val'  => 0,
    'ConHang'    => 0,
    'HetHang'    => 0,
    'NgungBan'   => 0
];

foreach ($rows as $r) {
    // Tính tổng giá trị kho (Giá * Số lượng)
    $stats['total_val'] += ($r['Gia'] * $r['SoLuong']);
    
    // Đếm trạng thái
    $sttKey = $r['TrangThai'];
    if (isset($stats[$sttKey])) {
        $stats[$sttKey]++;
    } else {
        // Fallback nếu trạng thái lạ
        if ($sttKey == 'ConHang') $stats['ConHang']++;
        elseif ($sttKey == 'HetHang') $stats['HetHang']++;
        elseif ($sttKey == 'NgungBan') $stats['NgungBan']++;
    }
}

/* ===== 2. EXCEL SETUP (Giao diện chuẩn Template) ===== */
$issuerName = trim($_SESSION['user']['HoVaTen'] ?? 'Quản trị viên');

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('BaoCaoSanPham');

// Page Setup: Ngang A4
$sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
$sheet->getPageSetup()->setFitToWidth(1); 
$sheet->getPageSetup()->setFitToHeight(0);

// --- A. HEADER (LOGO + INFO) ---
$COMPANY = [
    'name'    => 'CÔNG TY TNHH DREAMBAG', // Tên công ty từ template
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

// Thông tin công ty (Góc trái)
$sheet->setCellValue('B1', $COMPANY['name']);
$sheet->getStyle('B1')->getFont()->setBold(true)->setSize(11);
$sheet->setCellValue('B2', 'ĐC: ' . $COMPANY['addr']);
$sheet->setCellValue('B3', $COMPANY['contact']);

// Thông tin báo cáo (Góc phải - Merge đến cột K vì bảng này rộng)
$sheet->mergeCells('I1:K1'); 
$sheet->setCellValue('I1', "TP.HCM, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('I1')->getFont()->setBold(true);

$sheet->mergeCells('I2:K2'); 
$sheet->setCellValue('I2', 'MÃ BÁO CÁO: SP-' . date('dmY-His'));
$sheet->getStyle('I2')->getFont()->setBold(true);

$sheet->mergeCells('I3:K3'); 
$sheet->setCellValue('I3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('I4:K4'); 
$sheet->setCellValue('I4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('I1:K4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:K7');
$sheet->setCellValue('A7', 'DANH SÁCH SẢN PHẨM HỆ THỐNG');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080'); // Xanh đậm chuẩn
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
// Các cột dựa trên Query của bạn: 11 cột (A->K)
$headers = [
  'STT','Tên sản phẩm','Danh mục','Nhà cung cấp',
  'Giá','Tồn kho','Màu','Giới tính','Khuyến mãi','Bảo hành','Trạng thái'
];
$col = 'A';
foreach($headers as $h) {
    $sheet->setCellValue($col.$headerRow, $h);
    $col++;
}

// Style Header (Xanh dương nền, chữ trắng)
$sheet->getStyle("A{$headerRow}:K{$headerRow}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sheet->getStyle("A{$headerRow}:K{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F81BD');
$sheet->getStyle("A{$headerRow}:K{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension($headerRow)->setRowHeight(25);

// Loop Data
$currentRow = $headerRow + 1;
$stt = 1;
foreach ($rows as $row) {
    // Xử lý hiển thị
    $bh = is_null($row['ThoiGianBaoHanh']) ? '—' : ((int)$row['ThoiGianBaoHanh'].' tháng');
    $km = $row['TenKhuyenMai'] ?: '—';
    $tt = match($row['TrangThai']) {
        'ConHang' => 'Còn hàng',
        'HetHang' => 'Hết hàng',
        'NgungBan' => 'Ngừng bán',
        default => $row['TrangThai']
    };

    $sheet->setCellValueExplicit('A'.$currentRow, $stt++, DataType::TYPE_NUMERIC);
    $sheet->setCellValue('B'.$currentRow, (string)$row['TenSanPham']);
    $sheet->setCellValue('C'.$currentRow, (string)$row['TenDanhMucSanPham']);
    $sheet->setCellValue('D'.$currentRow, (string)$row['TenNhaCungCap']);
    
    $sheet->setCellValueExplicit('E'.$currentRow, (float)$row['Gia'], DataType::TYPE_NUMERIC);
    $sheet->getStyle('E'.$currentRow)->getNumberFormat()->setFormatCode('#,##0'); // Format tiền
    
    $sheet->setCellValueExplicit('F'.$currentRow, (int)$row['SoLuong'], DataType::TYPE_NUMERIC);
    
    $sheet->setCellValue('G'.$currentRow, (string)$row['MauSac']);
    $sheet->setCellValue('H'.$currentRow, (string)$row['GioiTinh']);
    $sheet->setCellValue('I'.$currentRow, $km);
    $sheet->setCellValue('J'.$currentRow, $bh);
    $sheet->setCellValue('K'.$currentRow, $tt);

    // Kẻ bảng
    $sheet->getStyle("A{$currentRow}:K{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Căn chỉnh
    $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER); // STT
    $sheet->getStyle("F{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER); // SL
    $sheet->getStyle("J{$currentRow}:K{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER); // BH, TT
    
    $currentRow++; 
}

// --- C. BẢNG TỔNG HỢP (Style chuẩn: Tiêu đề đỏ, nền xám) ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:E{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP SỐ LIỆU KHO');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

// Tiêu đề cột thống kê
$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng sản phẩm');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Còn hàng');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Hết hàng');
$sheet->setCellValue("D".($sumHeaderRow+1), 'Ngừng bán');
$sheet->setCellValue("E".($sumHeaderRow+1), 'Tổng giá trị kho');

// Giá trị thống kê
$sheet->setCellValue("A".($sumValueRow+1), $stats['total_qty']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['ConHang']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['HetHang']);
$sheet->setCellValue("D".($sumValueRow+1), $stats['NgungBan']);
$sheet->setCellValue("E".($sumValueRow+1), $stats['total_val']);
$sheet->getStyle("E".($sumValueRow+1))->getNumberFormat()->setFormatCode('#,##0 "VNĐ"');

// Style bảng tổng hợp
$rangeSum = "A".($sumHeaderRow+1).":E".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":E".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":E".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ (Style chuẩn) ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('I'.$sigRow, 'Người duyệt'); // Đẩy sang phải cho cân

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

/* Output */
$filename = 'BaoCaoSanPham_'.date('dmY-His').'.xlsx';
if (ob_get_length()) @ob_end_clean();
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;