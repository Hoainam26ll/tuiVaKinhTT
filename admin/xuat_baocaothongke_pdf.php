<?php
// admin/xuat_baocaothongke_pdf.php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/* ===== Helpers ===== */
if (!function_exists('vnd')) {
    function vnd(float|int $n): string {
        return number_format((float)$n, 0, ',', '.') . '₫';
    }
}

function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ===== COMPANY INFO ===== */
$COMPANY = [
    'name'   => 'DreamBag Co., Ltd.',
    'tax'    => 'MST: 0312 345 678',
    'addr'   => '1/115 Đường Máng Nước, An Dương, Hải Phòng',
    'phone'  => 'Hotline: 0989.567.499 / 02253.593.816',
    'email'  => 'Email: support@dreambag.vn',
    'web'    => 'Website: www.dreambag.vn',
];

/* ===== Issuer (người xuất báo cáo) ===== */
function fetchIssuer_baocao(PDO $pdo): array {
    $issuer = [
        'name'  => trim($_SESSION['user']['HoVaTen'] ?? ''),
        'role'  => $_SESSION['user']['PhanQuyen'] ?? '',
        'phone' => trim($_SESSION['user']['SDT'] ?? ''),
    ];
    $uid = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);

    if ($issuer['name'] === '' && $uid > 0) {
        $s = $pdo->prepare("SELECT HoVaTen, SDT FROM nhanvien WHERE MaTaiKhoan = ? LIMIT 1");
        $s->execute([$uid]);
        if ($r = $s->fetch(PDO::FETCH_ASSOC)) {
            $issuer['name'] = ($r['HoVaTen'] ?? '') !== '' ? $r['HoVaTen'] : 'Nhân viên';
            if (!$issuer['phone'] && !empty($r['SDT'])) {
                $issuer['phone'] = $r['SDT'];
            }
        }
    }

    if ($issuer['name'] === '') {
        $issuer['name'] = 'Nhân viên';
    }
    return $issuer;
}

/* ===== Logo -> data URI (bỏ webp) ===== */
function logo_data_uri_baocao(array $paths): string {
    foreach ($paths as $p) {
        if (!is_file($p)) continue;
        $ext  = strtolower(pathinfo($p, PATHINFO_EXTENSION));
        $mime = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'svg'  => 'image/svg+xml',
        ][$ext] ?? 'image/png';
        if ($mime === 'image/webp') continue;
        $bin = @file_get_contents($p);
        if ($bin !== false) {
            return "data:{$mime};base64," . base64_encode($bin);
        }
    }
    return '';
}

$issuer   = fetchIssuer_baocao($pdo);
$logoData = logo_data_uri_baocao([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

date_default_timezone_set('Asia/Ho_Chi_Minh');

/* ==== LẤY BỘ LỌC TỪ QUERY ==== */
$today = date('Y-m-d');
$range = $_GET['range'] ?? 'month';
$from  = trim($_GET['from'] ?? '');
$to    = trim($_GET['to'] ?? '');

if ($from !== '' && $to !== '') {
    $range = 'custom';
} else {
    switch ($range) {
        case 'today':
            $from = $to = $today;
            break;
        case 'week':
            $from  = date('Y-m-d', strtotime('monday this week'));
            $to    = date('Y-m-d', strtotime('sunday this week'));
            break;
        case 'month':
        default:
            $firstDay = date('Y-m-01');
            $lastDay  = date('Y-m-t');
            $from  = $firstDay;
            $to    = $lastDay;
            $range = 'month';
            break;
        case 'quarter':
            $month      = (int)date('n');
            $year       = (int)date('Y');
            $quarter    = (int)ceil($month / 3);
            $startMonth = ($quarter - 1) * 3 + 1;
            $endMonth   = $startMonth + 2;
            $from       = sprintf('%04d-%02d-01', $year, $startMonth);
            $to         = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $endMonth)));
            break;
        case 'year':
            $year = date('Y');
            $from = $year . '-01-01';
            $to   = $year . '-12-31';
            break;
        case 'all':
            $from = '';
            $to   = '';
            break;
    }
}

$whereDon  = '';
$paramsDon = [];
if ($from !== '' && $to !== '') {
    $whereDon  = "WHERE DATE(d.NgayMuaHang) BETWEEN :from AND :to";
    $paramsDon = [':from' => $from, ':to' => $to];
}

/* ==== LẤY DỮ LIỆU TỪ CSDL (GIỐNG TRANG BÁO CÁO) ==== */
function fetchRow(PDO $pdo, string $sql, array $params = []): array {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: [];
}
function fetchAllAssoc(PDO $pdo, string $sql, array $params = []): array {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

$currentRole = $_SESSION['user']['PhanQuyen'] ?? 'KhachHang';
$isAdmin     = ($currentRole === 'QuanTriVien');

/* --- Tổng hợp đơn hàng --- */
$summarySql = "
    SELECT
        COUNT(*) AS so_don,
        SUM(CASE WHEN d.TrangThai <> 'Huy' THEN d.TongTien ELSE 0 END) AS doanh_thu,
        SUM(CASE WHEN d.TrangThai = 'Hoan Thanh' THEN d.TongTien ELSE 0 END) AS doanh_thu_hoan_thanh,
        SUM(CASE WHEN d.TrangThai = 'Huy' THEN d.TongTien ELSE 0 END) AS gia_tri_huy
    FROM donhang d
    $whereDon
";
$summary = fetchRow($pdo, $summarySql, $paramsDon);

$soDon        = (int)($summary['so_don'] ?? 0);
$doanhThu     = (float)($summary['doanh_thu'] ?? 0);
$doanhThuHT   = (float)($summary['doanh_thu_hoan_thanh'] ?? 0);
$giaTriDonHuy = (float)($summary['gia_tri_huy'] ?? 0);

/* --- Thống kê theo ngày (tối đa 31 ngày) --- */
$perDaySql = "
    SELECT
        DATE(d.NgayMuaHang) AS Ngay,
        COUNT(*) AS SoDon,
        SUM(CASE WHEN d.TrangThai <> 'Huy' THEN d.TongTien ELSE 0 END) AS DoanhThu
    FROM donhang d
    " . ($whereDon ?: '') . "
    GROUP BY DATE(d.NgayMuaHang)
    ORDER BY Ngay
    LIMIT 31
";
$perDay = fetchAllAssoc($pdo, $perDaySql, $paramsDon);

/* --- Tồn kho --- */
$invTotalProducts = fetchRow($pdo, "SELECT COUNT(*) AS c FROM sanpham");
$invOutOfStock    = fetchRow($pdo, "SELECT COUNT(*) AS c FROM sanpham WHERE SoLuong = 0 OR TrangThai = 'HetHang'");
$invTotalQty      = fetchRow($pdo, "SELECT SUM(SoLuong) AS s FROM sanpham");

$totalProducts   = (int)($invTotalProducts['c'] ?? 0);
$outOfStockCount = (int)($invOutOfStock['c'] ?? 0);
$totalQty        = (int)($invTotalQty['s'] ?? 0);

/* --- Top tồn kho --- */
$topInvHigh = fetchAllAssoc(
    $pdo,
    "SELECT TenSanPham, SoLuong FROM sanpham ORDER BY SoLuong DESC LIMIT 5"
);
$topInvLow = fetchAllAssoc(
    $pdo,
    "SELECT TenSanPham, SoLuong FROM sanpham ORDER BY SoLuong ASC LIMIT 5"
);

/* --- Top bán chạy --- */
$topBestSellerSql = "
    SELECT 
        sp.TenSanPham,
        SUM(ct.SoLuong) AS SoLuongBan,
        SUM(ct.ThanhTien) AS DoanhThu
    FROM chitiethoadon ct
    JOIN sanpham sp ON sp.MaSanPham = ct.MaSanPham
    JOIN donhang d ON d.MaDonHang = ct.MaDonHang
    " . ($whereDon ? $whereDon . " AND d.TrangThai <> 'Huy'" : "WHERE d.TrangThai <> 'Huy'") . "
    GROUP BY sp.TenSanPham
    ORDER BY SoLuongBan DESC
    LIMIT 5
";
$topBestSeller = fetchAllAssoc($pdo, $topBestSellerSql, $paramsDon);

/* --- Top khách hàng (chỉ admin) --- */
$topCustomers = [];
if ($isAdmin) {
    $topCustomersSql = "
        SELECT 
            k.HoVaTen,
            COUNT(d.MaDonHang) AS SoDon,
            SUM(CASE WHEN d.TrangThai <> 'Huy' THEN d.TongTien ELSE 0 END) AS TongChiTieu
        FROM khachhang k
        JOIN donhang d ON d.MaKhachHang = k.MaKhachHang
        " . ($whereDon ?: '') . "
        GROUP BY k.HoVaTen
        ORDER BY TongChiTieu DESC
        LIMIT 5
    ";
    $topCustomers = fetchAllAssoc($pdo, $topCustomersSql, $paramsDon);
}

/* ==== TEXT THỜI GIAN LỌC ==== */
$thoiGianText = ($from && $to)
    ? sprintf('%s - %s', date('d/m/Y', strtotime($from)), date('d/m/Y', strtotime($to)))
    : 'Toàn bộ dữ liệu';

/* ==== TẠO HTML CHO PDF ==== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Báo cáo thống kê tổng hợp</title>
<link rel="stylesheet" href="../css/xuat_pdf.css">
<style>
  .section-title { margin-top: 10px; margin-bottom: 4px; font-size: 13px; font-weight: bold; }
  .small         { font-size: 10px; }
  .text-right    { text-align:right; }
  .text-center   { text-align:center; }
  .no-break      { page-break-inside: avoid; }
</style>
</head>
<body>

<!-- HEADER -->
<table class="header-wrap">
  <tr>
    <td colspan="2" style="text-align:left; padding-bottom:8px;">
      <?php if ($logoData !== ''): ?>
        <img src="<?= $logoData ?>" alt="Logo" style="max-height:60px; max-width:200px; object-fit:contain;">
      <?php else: ?>
        <div style="font-size:24px; font-weight:700; color:#111; margin:8px 0;">DREAMBAG</div>
      <?php endif; ?>
    </td>
  </tr>
  <tr>
    <td style="width:60%;">
      <div class="company">
        <div class="name"><?= e($COMPANY['name']) ?></div>
        <div class="line"><?= e($COMPANY['addr']) ?></div>
        <div class="line"><?= e($COMPANY['phone']) ?></div>
        <div class="line"><?= e($COMPANY['email']) ?></div>
        <div class="line"><?= e($COMPANY['web']) ?></div>
        <div class="line"><?= e($COMPANY['tax']) ?></div>
      </div>
    </td>
    <td style="width:40%; text-align:right;">
      <div class="line">
        <b>TP.HCM</b>, ngày <b><?= date('d') ?></b>
        tháng <b><?= date('m') ?></b>
        năm <b><?= date('Y') ?></b>
      </div>
      <div class="line"><b>MÃ BÁO CÁO:</b> TK-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
      <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
    </td>
  </tr>
</table>

<!-- TIÊU ĐỀ + THỜI GIAN -->
<div class="title">BÁO CÁO THỐNG KÊ TỔNG HỢP</div>
<div class="subtitle">
  Khoảng thời gian: <?= e($thoiGianText) ?>
</div>

<!-- 1. TỔNG QUAN ĐƠN HÀNG -->
<div class="section-title">1. Tổng quan đơn hàng</div>
<table class="data">
  <colgroup>
    <col style="width:60%">
    <col style="width:40%">
  </colgroup>
  <thead>
    <tr>
      <th>Chỉ tiêu</th>
      <th class="text-right">Giá trị</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>Số đơn hàng</td>
      <td class="text-right"><?= number_format($soDon) ?></td>
    </tr>
    <tr>
      <td>Doanh thu (trừ đơn hủy)</td>
      <td class="text-right"><?= vnd($doanhThu) ?></td>
    </tr>
    <tr>
      <td>Giá trị đơn hoàn thành</td>
      <td class="text-right"><?= vnd($doanhThuHT) ?></td>
    </tr>
    <tr>
      <td>Giá trị đơn bị hủy</td>
      <td class="text-right"><?= vnd($giaTriDonHuy) ?></td>
    </tr>
  </tbody>
</table>

<!-- 2. THỐNG KÊ ĐƠN HÀNG THEO NGÀY -->
<div class="section-title">2. Thống kê đơn hàng theo ngày</div>
<table class="data">
  <colgroup>
    <col style="width:30%">
    <col style="width:20%">
    <col style="width:50%">
  </colgroup>
  <thead>
    <tr>
      <th>Ngày</th>
      <th class="text-right">Số đơn</th>
      <th class="text-right">Doanh thu</th>
    </tr>
  </thead>
  <tbody>
    <?php if ($perDay): ?>
      <?php foreach ($perDay as $row): ?>
        <tr>
          <td><?= e(date('d/m/Y', strtotime($row['Ngay']))) ?></td>
          <td class="text-right"><?= number_format((int)$row['SoDon']) ?></td>
          <td class="text-right"><?= vnd((float)$row['DoanhThu']) ?></td>
        </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr>
        <td colspan="3" class="text-center small">Không có đơn hàng trong khoảng này</td>
      </tr>
    <?php endif; ?>
  </tbody>
</table>

<!-- 3. TÌNH HÌNH TỒN KHO -->
<div class="section-title">3. Tình hình tồn kho sản phẩm</div>
<table class="data">
  <colgroup>
    <col style="width:60%">
    <col style="width:40%">
  </colgroup>
  <thead>
    <tr>
      <th>Chỉ tiêu</th>
      <th class="text-right">Giá trị</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>Số mặt hàng đang kinh doanh</td>
      <td class="text-right"><?= number_format($totalProducts) ?></td>
    </tr>
    <tr>
      <td>Tổng số lượng tồn kho</td>
      <td class="text-right"><?= number_format($totalQty) ?></td>
    </tr>
    <tr>
      <td>Sản phẩm đã hết hàng</td>
      <td class="text-right"><?= number_format($outOfStockCount) ?></td>
    </tr>
  </tbody>
</table>

<table class="data">
  <thead>
    <tr>
      <th colspan="2">Top 5 tồn kho nhiều nhất</th>
      <th colspan="2">Top 5 tồn kho ít nhất</th>
    </tr>
    <tr>
      <th>Sản phẩm</th><th class="text-right">SL</th>
      <th>Sản phẩm</th><th class="text-right">SL</th>
    </tr>
  </thead>
  <tbody>
    <?php for ($i = 0; $i < 5; $i++):
        $hi = $topInvHigh[$i] ?? null;
        $lo = $topInvLow[$i] ?? null;
    ?>
      <tr>
        <td><?= $hi ? e($hi['TenSanPham']) : '' ?></td>
        <td class="text-right"><?= $hi ? number_format((int)$hi['SoLuong']) : '' ?></td>
        <td><?= $lo ? e($lo['TenSanPham']) : '' ?></td>
        <td class="text-right"><?= $lo ? number_format((int)$lo['SoLuong']) : '' ?></td>
      </tr>
    <?php endfor; ?>
  </tbody>
</table>

<!-- 4. TOP SẢN PHẨM BÁN CHẠY -->
<div class="section-title">4. Top 5 sản phẩm bán chạy (theo số lượng)</div>
<table class="data">
  <thead>
    <tr>
      <th>Sản phẩm</th>
      <th class="text-right">Số lượng bán</th>
      <th class="text-right">Doanh thu</th>
    </tr>
  </thead>
  <tbody>
    <?php if ($topBestSeller): ?>
      <?php foreach ($topBestSeller as $p): ?>
        <tr>
          <td><?= e($p['TenSanPham']) ?></td>
          <td class="text-right"><?= number_format((int)$p['SoLuongBan']) ?></td>
          <td class="text-right"><?= vnd((float)$p['DoanhThu']) ?></td>
        </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr><td colspan="3" class="text-center small">Chưa có dữ liệu trong khoảng này</td></tr>
    <?php endif; ?>
  </tbody>
</table>

<!-- 5. TOP KHÁCH HÀNG (CHỈ ADMIN) -->
<?php if ($isAdmin): ?>
  <div class="section-title">5. Top 5 khách hàng chi tiêu nhiều nhất (chỉ Quản trị viên)</div>
  <table class="data">
    <thead>
      <tr>
        <th>Khách hàng</th>
        <th class="text-right">Số đơn</th>
        <th class="text-right">Tổng chi tiêu</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($topCustomers): ?>
        <?php foreach ($topCustomers as $kh): ?>
          <tr>
            <td><?= e($kh['HoVaTen']) ?></td>
            <td class="text-right"><?= number_format((int)$kh['SoDon']) ?></td>
            <td class="text-right"><?= vnd((float)$kh['TongChiTieu']) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr><td colspan="3" class="text-center small">Không có dữ liệu</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
<?php endif; ?>

<!-- TÓM TẮT + CHỮ KÝ (1 BLOCK) -->
<div class="no-break">
  <div class="summary-section">
    <div class="summary-title">TÓM TẮT BÁO CÁO</div>
    <div class="sum-group">
      Trong khoảng thời gian <b><?= e($thoiGianText) ?></b>, hệ thống ghi nhận
      <b><?= number_format($soDon) ?></b> đơn hàng với tổng doanh thu (trừ đơn hủy) khoảng
      <b><?= vnd($doanhThu) ?></b>. Tổng giá trị các đơn hoàn thành là
      <b><?= vnd($doanhThuHT) ?></b>, trong khi giá trị đơn bị hủy là
      <b><?= vnd($giaTriDonHuy) ?></b>.
    </div>
    <div class="sum-group">
      Tồn kho hiện có <b><?= number_format($totalProducts) ?></b> mặt hàng, với tổng số lượng khoảng
      <b><?= number_format($totalQty) ?></b> đơn vị, trong đó có
      <b><?= number_format($outOfStockCount) ?></b> sản phẩm đã hết hàng. 
      Các bảng Top sản phẩm và Top khách hàng (nếu có) giúp gợi ý những nhóm mặt hàng/nhóm khách chính
      cần ưu tiên chăm sóc, nhập hàng, và triển khai khuyến mãi trong giai đoạn tiếp theo.
    </div>
    <div class="sum-group small">
      Báo cáo được sinh tự động từ hệ thống DreamBag vào lúc <?= date('H:i d/m/Y') ?>.
    </div>
  </div>

  <!-- CHỮ KÝ -->
  <table class="sig">
    <tr>
      <td style="width:50%;">
        <div class="sig-title">Người lập báo cáo</div>
        <div class="sig-box"><span class="small muted">Ký, ghi rõ họ tên</span></div>
        <br><br><br>
        <div class="sig-note"><b><?= e($issuer['name']) ?></b></div>
      </td>
      <td style="width:50%;">
        <div class="sig-title">Người duyệt (nếu có)</div>
        <div class="sig-box"><span class="small muted">Ký, ghi rõ họ tên</span></div>
        <br><br><br>
        <div class="sig-note">……………………………………</div>
      </td>
    </tr>
  </table>
</div>

</body>
</html>
<?php
$html = ob_get_clean();

/* ==== KHAI BÁO DOMPDF & XUẤT ==== */
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$root = realpath(__DIR__ . '/..');
if ($root !== false) {
    $options->setChroot($root);
}

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

/* ĐÁNH SỐ TRANG */
$canvas  = $dompdf->getCanvas();
$metrics = $dompdf->getFontMetrics();
$font    = $metrics->get_font('DejaVu Sans', 'normal');

$w = $canvas->get_width();
$h = $canvas->get_height();

$canvas->page_text(
    $w - 120,          // lệch phải
    $h - 20,           // sát đáy
    "Trang {PAGE_NUM} / {PAGE_COUNT}",
    $font,
    9,
    [0, 0, 0]
);

/* STREAM PDF */
$filename = 'baocao_thongke_' . date('Ymd_His') . '.pdf';

while (ob_get_level() > 0) { ob_end_clean(); }
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');

$dompdf->stream($filename, ['Attachment' => true]);
exit;
