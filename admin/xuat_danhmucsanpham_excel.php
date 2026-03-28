<?php declare(strict_types=1);
/* admin/xuat_danhmuc_xlsx.php
 * LOGIC: 
 * - Lọc theo Từ khóa, Trạng thái.
 * - Đếm số lượng sản phẩm (Tổng/Còn hàng) thuộc danh mục.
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

// Helper hiển thị trạng thái
function status_label_dm(string $s): string {
    return match($s) {
        'HoatDong'      => 'Hoạt động',
        'NgungHoatDong' => 'Ngừng hoạt động',
        default         => $s
    };
}

/* WHERE CLAUSE */
$where = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (dms.TenDanhMucSanPham LIKE ? OR dms.MoTa LIKE ?)";
    $kw = "%{$keyword}%"; 
    array_push($params, $kw, $kw);
}
if ($status !== '') {
    $where .= " AND dms.TrangThai = ?";
    $params[] = $status;
}

/* QUERY: Join bảng SanPham để đếm số lượng */
$sql = "
SELECT 
  dms.MaDanhMucSanPham,
  dms.TenDanhMucSanPham,
  dms.MoTa,
  dms.TrangThai,
  COALESCE(spc.total_sp, 0)   AS TongSP,
  COALESCE(spc.conhang_sp, 0) AS SPConHang
FROM danhmucsanpham dms
LEFT JOIN (
  SELECT MaDanhMucSanPham,
         COUNT(*) AS total_sp,
         SUM(CASE WHEN TrangThai='ConHang' THEN 1 ELSE 0 END) AS conhang_sp
  FROM sanpham
  GROUP BY MaDanhMucSanPham
) spc ON spc.MaDanhMucSanPham = dms.MaDanhMucSanPham
{$where}
ORDER BY dms.MaDanhMucSanPham DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    die("Lỗi truy vấn: " . $e->getMessage());
}

/* ===== 3. TÍNH TOÁN THỐNG KÊ ===== */
$stats = [
    'total'         => count($rows),
    'HoatDong'      => 0,
    'NgungHoatDong' => 0,
    'TongSPHeThong' => 0 // Tổng tất cả sản phẩm thuộc các danh mục này
];

foreach ($rows as $r) {
    $stats['TongSPHeThong'] += (int)$r['TongSP'];

    if ($r['TrangThai'] === 'HoatDong') {
        $stats['HoatDong']++;
    } else {
        $stats['NgungHoatDong']++;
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
$sheet->setTitle('DanhMucSP');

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

// Thông tin báo cáo (Góc phải - Merge đến cột F)
$sheet->mergeCells('E1:F1'); 
$sheet->setCellValue('E1', "Hải Phòng, ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
$sheet->getStyle('E1')->getFont()->setBold(true);

$sheet->mergeCells('E2:F2'); 
$sheet->setCellValue('E2', 'MÃ BÁO CÁO: DM-' . date('dmY-His'));
$sheet->getStyle('E2')->getFont()->setBold(true);

$sheet->mergeCells('E3:F3'); 
$sheet->setCellValue('E3', 'Xuất lúc: ' . date('d/m/Y H:i'));

$sheet->mergeCells('E4:F4'); 
$sheet->setCellValue('E4', 'Người xuất: ' . $issuerName);

$sheet->getStyle('E1:F4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

// Tiêu đề lớn
$sheet->mergeCells('A7:F7');
$sheet->setCellValue('A7', 'DANH SÁCH DANH MỤC SẢN PHẨM');
$sheet->getStyle('A7')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('000080');
$sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


// --- B. BẢNG DỮ LIỆU ---
$headerRow = 9;
// Cột: A->F (6 cột)
$headers = ['STT', 'Mã DM', 'Tên Danh Mục', 'Mô Tả', 'Sản Phẩm (Tổng/Còn)', 'Trạng Thái'];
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
    $sheet->setCellValueExplicit('A'.$currentRow, $stt, DataType::TYPE_NUMERIC);
    $sheet->setCellValueExplicit('B'.$currentRow, (string)$r['MaDanhMucSanPham'], DataType::TYPE_NUMERIC);
    $sheet->setCellValue('C'.$currentRow, (string)$r['TenDanhMucSanPham']);
    $sheet->setCellValue('D'.$currentRow, (string)$r['MoTa']);
    
    // Số lượng SP
    $spText = (int)$r['TongSP'] . ' / ' . (int)$r['SPConHang'];
    $sheet->setCellValue('E'.$currentRow, $spText);
    
    $sheet->setCellValue('F'.$currentRow, status_label_dm((string)$r['TrangThai']));

    // Style Borders
    $sheet->getStyle("A{$currentRow}:F{$currentRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Căn chỉnh
    $sheet->getStyle("A{$currentRow}:B{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("E{$currentRow}:F{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    // Wrap text cho Mô tả
    $sheet->getStyle("D{$currentRow}")->getAlignment()->setWrapText(true);
    // Căn trên cùng
    $sheet->getStyle("A{$currentRow}:F{$currentRow}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
    
    $currentRow++; 
    $stt++;
}


// --- C. BẢNG TỔNG HỢP ---
$sumHeaderRow = $currentRow + 2; 
$sumValueRow  = $sumHeaderRow + 1;

$sheet->mergeCells("A{$sumHeaderRow}:D{$sumHeaderRow}"); 
$sheet->setCellValue("A{$sumHeaderRow}", 'TỔNG HỢP DANH MỤC');
$sheet->getStyle("A{$sumHeaderRow}")->getFont()->setBold(true)->getColor()->setRGB('C00000'); 

// Header thống kê
$sheet->setCellValue("A".($sumHeaderRow+1), 'Tổng danh mục');
$sheet->setCellValue("B".($sumHeaderRow+1), 'Đang hoạt động');
$sheet->setCellValue("C".($sumHeaderRow+1), 'Ngừng hoạt động');
$sheet->setCellValue("D".($sumHeaderRow+1), 'Tổng SP liên kết');

// Value thống kê
$sheet->setCellValue("A".($sumValueRow+1), $stats['total']);
$sheet->setCellValue("B".($sumValueRow+1), $stats['HoatDong']);
$sheet->setCellValue("C".($sumValueRow+1), $stats['NgungHoatDong']);
$sheet->setCellValue("D".($sumValueRow+1), $stats['TongSPHeThong']);

// Style bảng tổng
$rangeSum = "A".($sumHeaderRow+1).":D".($sumValueRow+1);
$sheet->getStyle($rangeSum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle($rangeSum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFont()->setBold(true);
$sheet->getStyle("A".($sumHeaderRow+1).":D".($sumHeaderRow+1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6E6E6');


// --- D. CHỮ KÝ ---
$sigRow = $sumValueRow + 4; 

$sheet->setCellValue('B'.$sigRow, 'Người lập biểu');
$sheet->setCellValue('E'.$sigRow, 'Giám đốc duyệt');

$sheet->getStyle("B{$sigRow}:E{$sigRow}")->getFont()->setBold(true);
$sheet->getStyle("B{$sigRow}:E{$sigRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('B'.($sigRow+1), '(Ký và ghi rõ họ tên)');
$sheet->setCellValue('E'.($sigRow+1), '(Ký và đóng dấu)');

$sheet->getStyle("B".($sigRow+1).":E".($sigRow+1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B".($sigRow+1).":E".($sigRow+1))->getFont()->setItalic(true)->setSize(10);

// Tên người xuất
$sheet->setCellValue('B'.($sigRow+4), $issuerName);
$sheet->getStyle('B'.($sigRow+4))->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('B'.($sigRow+4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);


/* Final Polish */
foreach (range('A','F') as $col) { 
    $sheet->getColumnDimension($col)->setAutoSize(true); 
}
// Set độ rộng cố định cho Mô tả (D)
$sheet->getColumnDimension('D')->setAutoSize(false);
$sheet->getColumnDimension('D')->setWidth(40);

/* Output */
$filename = 'DanhMucSanPham_'.date('dmY-His').'.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;