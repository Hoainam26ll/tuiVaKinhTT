<?php
/* admin/export_sanpham_pdf.php
 * BÁO CÁO SẢN PHẨM — có TỔNG HỢP SỐ LIỆU + CHỮ KÝ + ĐÁNH SỐ TRANG
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php'; // session + $pdo + batloisql + csrf
require_staff_or_admin($pdo);       // cho phép Nhân viên & Quản trị viên

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/* ===== COMPANY INFO ===== */
$COMPANY = [
    'name'   => 'DreamBag Co., Ltd.',
    'tax'    => 'MST: 0312 345 678',
    'addr'   => '1/115 Đường Máng Nước, An Dương, Hải Phòng',
    'phone'  => 'Hotline: 0989.567.499 / 02253.593.816',
    'email'  => 'Email: support@dreambag.vn',
    'web'    => 'Website: www.dreambag.vn',
];

/* ===== HELPERS ===== */
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function vnd(float|int $n): string {
    return number_format((float)$n, 0, ',', '.') . '₫';
}

function role_label(string $r): string {
    return [
        'KhachHang'   => 'Khách hàng',
        'NhanVien'    => 'Nhân viên',
        'QuanTriVien' => 'Quản trị viên',
    ][$r] ?? $r;
}

/**
 * Lấy thông tin người xuất báo cáo (giống báo cáo tài khoản)
 */
function fetchIssuer(PDO $pdo): array {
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
            $issuer['name'] = $r['HoVaTen'] ?: 'Nhân viên';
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

/**
 * Đọc logo thành data URI cho Dompdf
 */
function data_uri_from_candidates(array $paths): string {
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

        if ($mime === 'image/webp') continue; // dompdf không chơi webp

        $bin = @file_get_contents($p);
        if ($bin !== false) {
            return "data:{$mime};base64," . base64_encode($bin);
        }
    }
    return '';
}

/* ===== ISSUER + LOGO ===== */
$issuer   = fetchIssuer($pdo);
$logoData = data_uri_from_candidates([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== INPUT FILTERS (giống trang danh sách sản phẩm) ===== */
$keyword   = trim($_GET['keyword']   ?? '');
$category  = trim($_GET['category']  ?? '');
$status    = trim($_GET['status']    ?? '');
$supplier  = trim($_GET['supplier']  ?? '');
$gender    = trim($_GET['gender']    ?? '');
$color     = trim($_GET['color']     ?? '');
$hasPromo  = trim($_GET['haspromo']  ?? '');
$minPrice  = ($_GET['min_price'] ?? '') !== '' ? (float)$_GET['min_price'] : null;
$maxPrice  = ($_GET['max_price'] ?? '') !== '' ? (float)$_GET['max_price'] : null;
$sort      = trim($_GET['sort'] ?? 'newest');

/* ===== WHERE ===== */
$where  = [];
$params = [];

if ($keyword !== '') {
    $where[]  = "sp.TenSanPham LIKE ?";
    $params[] = "%{$keyword}%";
}
if ($category !== '') {
    $where[]  = "sp.MaDanhMucSanPham = ?";
    $params[] = (int)$category;
}
if ($status !== '') {
    $where[]  = "sp.TrangThai = ?";
    $params[] = $status;
}
if ($supplier !== '') {
    $where[]  = "sp.MaNhaCungCap = ?";
    $params[] = (int)$supplier;
}
if ($gender !== '') {
    $where[]  = "sp.GioiTinh = ?";
    $params[] = $gender;
}
if ($color !== '') {
    $where[]  = "sp.MauSac = ?";
    $params[] = $color;
}
if ($hasPromo === '1') {
    $where[] = "sp.MaKhuyenMai IS NOT NULL";
} elseif ($hasPromo === '0') {
    $where[] = "sp.MaKhuyenMai IS NULL";
}
if (!is_null($minPrice)) {
    $where[]  = "sp.Gia >= ?";
    $params[] = $minPrice;
}
if (!is_null($maxPrice)) {
    $where[]  = "sp.Gia <= ?";
    $params[] = $maxPrice;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

/* ===== SORT ===== */
$sortSql = "sp.MaSanPham DESC";
switch ($sort) {
    case 'price_asc':  $sortSql = "sp.Gia ASC"; break;
    case 'price_desc': $sortSql = "sp.Gia DESC"; break;
    case 'qty_asc':    $sortSql = "sp.SoLuong ASC"; break;
    case 'qty_desc':   $sortSql = "sp.SoLuong DESC"; break;
    case 'name_asc':   $sortSql = "sp.TenSanPham ASC"; break;
    case 'name_desc':  $sortSql = "sp.TenSanPham DESC"; break;
    default:           $sortSql = "sp.MaSanPham DESC"; // newest
}

/* ===== QUERY DATA ===== */
$sql = "
SELECT 
    sp.MaSanPham,
    sp.TenSanPham,
    sp.Gia,
    sp.SoLuong,
    sp.TrangThai,
    sp.MauSac,
    sp.GioiTinh,
    sp.ThoiGianBaoHanh,
    dm.TenDanhMucSanPham,
    ncc.TenNhaCungCap,
    km.TenKhuyenMai
FROM sanpham sp
JOIN danhmucsanpham dm ON sp.MaDanhMucSanPham = dm.MaDanhMucSanPham
LEFT JOIN nhacungcap ncc ON sp.MaNhaCungCap = ncc.MaNhaCungCap
LEFT JOIN khuyenmai km ON sp.MaKhuyenMai = km.MaKhuyenMai
{$whereSql}
ORDER BY {$sortSql}";
$stmt = $pdo->prepare($sql);

if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stmt, $params, 'Xuất PDF sản phẩm', 'danhsachsanpham.php');
} else {
    $stmt->execute($params);
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== STATS: TỔNG HỢP SỐ LIỆU ===== */
$stats = [
    'total'          => count($rows),
    'status'         => [
        'ConHang'  => 0,
        'HetHang'  => 0,
        'NgungBan' => 0,
    ],
    'qty_total'      => 0,
    'qty_available'  => 0,
    'stock_value'    => 0.0,
];

foreach ($rows as $r) {
    $qty = (int)($r['SoLuong'] ?? 0);
    $gia = (float)($r['Gia'] ?? 0);

    $stats['qty_total'] += $qty;

    $st = $r['TrangThai'] ?? '';
    if (isset($stats['status'][$st])) {
        $stats['status'][$st]++;
    } else {
        $stats['status'][$st] = ($stats['status'][$st] ?? 0) + 1;
    }

    if ($st === 'ConHang') {
        $stats['qty_available'] += $qty;
        $stats['stock_value']   += $gia * $qty;
    }
}

/* ===== FILTER TEXT ===== */
$filterInfo = [];

if ($keyword !== '') {
    $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
}
if ($category !== '') {
    $filterInfo[] = 'Danh mục ID: ' . e($category);
}
if ($status !== '') {
    $statusLabel = [
        'ConHang'  => 'Còn hàng',
        'HetHang'  => 'Hết hàng',
        'NgungBan' => 'Ngừng bán',
    ][$status] ?? $status;
    $filterInfo[] = 'Trạng thái: ' . e($statusLabel);
}
if ($supplier !== '') {
    $filterInfo[] = 'Nhà cung cấp ID: ' . e($supplier);
}
if ($gender !== '') {
    $filterInfo[] = 'Giới tính: ' . e($gender);
}
if ($color !== '') {
    $filterInfo[] = 'Màu sắc: ' . e($color);
}
if ($hasPromo !== '') {
    $filterInfo[] = $hasPromo === '1' ? 'Có khuyến mãi' : 'Không có khuyến mãi';
}
if (!is_null($minPrice)) {
    $filterInfo[] = 'Giá từ: ' . e(vnd($minPrice));
}
if (!is_null($maxPrice)) {
    $filterInfo[] = 'Giá đến: ' . e(vnd($maxPrice));
}

$filterText = $filterInfo ? implode(' • ', $filterInfo) : 'Tất cả';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo sản phẩm</title>
<link rel="stylesheet" href="../css/xuat_pdf.css">
</head>
<body>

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
      <div class="line"><b>MÃ BÁO CÁO:</b> SP-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <div class="line"><b>Vai trò:</b> <?= e(role_label((string)$issuer['role'])) ?></div>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng số:</b> <?= $stats['total'] ?> sản phẩm</div>
    </td>
  </tr>
</table>

<div class="title">BÁO CÁO SẢN PHẨM</div>

<div class="filter-info">
  <i>(Điều kiện lọc: <?= e($filterText) ?>)</i>
</div>

<table class="data">
  <colgroup>
    <col style="width:5%">
    <col style="width:22%">
    <col style="width:14%">
    <col style="width:14%">
    <col style="width:9%">
    <col style="width:6%">
    <col style="width:8%">
    <col style="width:7%">
    <col style="width:9%">
    <col style="width:6%">
    <col style="width:10%">
  </colgroup>
  <thead>
    <tr>
      <th class="center nowrap">STT</th>
      <th>Tên sản phẩm</th>
      <th>Danh mục</th>
      <th>Nhà cung cấp</th>
      <th class="right nowrap">Giá</th>
      <th class="center nowrap">Tồn</th>
      <th class="center nowrap">Màu</th>
      <th class="center nowrap">Giới tính</th>
      <th class="center nowrap">KM</th>
      <th class="center nowrap">BH</th>
      <th class="center nowrap">Trạng thái</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php foreach ($rows as $i => $r):
        $stt = $i + 1;
        $bh  = is_null($r['ThoiGianBaoHanh']) ? '—' : ((int)$r['ThoiGianBaoHanh'] . 'm');
        $km  = $r['TenKhuyenMai'] ?? '';
        $km  = $km !== '' ? $km : '—';

        $ttMap = [
            'ConHang'  => 'Còn hàng',
            'HetHang'  => 'Hết hàng',
            'NgungBan' => 'Ngừng bán',
        ];
        $tt = $ttMap[$r['TrangThai']] ?? $r['TrangThai'];
    ?>
    <tr>
      <td class="center nowrap"><?= $stt ?></td>
      <td>
        <div style="font-weight:bold; color:#0056b3;"><?= e((string)$r['TenSanPham']) ?></div>
      </td>
      <td><?= e((string)$r['TenDanhMucSanPham']) ?></td>
      <td><?= e($r['TenNhaCungCap'] ?? '—') ?></td>
      <td class="right nowrap"><?= vnd((float)$r['Gia']) ?></td>
      <td class="center nowrap"><?= (int)$r['SoLuong'] ?></td>
      <td class="center nowrap"><?= e($r['MauSac'] ?? '—') ?></td>
      <td class="center nowrap"><?= e($r['GioiTinh'] ?? '—') ?></td>
      <td class="center nowrap"><?= e($km) ?></td>
      <td class="center nowrap"><?= e($bh) ?></td>
      <td class="center nowrap"><?= e($tt) ?></td>
    </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="11" class="center">Không có dữ liệu phù hợp.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- TỔNG HỢP + CHỮ KÝ: đặt ngay sau bảng, gom trong 1 khối để hạn chế gãy trang -->
<div class="report-footer">
  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:30%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số sản phẩm:</span><br>
            <span class="sum-val" style="color:#c00; font-size:18px;"><?= $stats['total'] ?></span>
          </div>
          <div class="sum-group">
            <span class="sum-label">Tổng số lượng (mọi trạng thái):</span><br>
            <span class="sum-val"><?= $stats['qty_total'] ?></span>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái:</div>
          <div class="sum-group">
            - Còn hàng: <b style="color:green;"><?= $stats['status']['ConHang'] ?? 0 ?></b> SP
          </div>
          <div class="sum-group">
            - Hết hàng: <b style="color:#cc7a00;"><?= $stats['status']['HetHang'] ?? 0 ?></b> SP
          </div>
          <div class="sum-group">
            - Ngừng bán: <b style="color:#666;"><?= $stats['status']['NgungBan'] ?? 0 ?></b> SP
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Tồn kho thực tế (Còn hàng):</div>
          <div class="sum-group">
            - Tổng số lượng còn hàng: <b><?= $stats['qty_available'] ?></b>
          </div>
          <div class="sum-group">
            - Giá trị tồn kho ước tính: <b><?= vnd($stats['stock_value']) ?></b>
          </div>
        </td>
      </tr>
    </table>
  </div>

  <table class="sig">
    <tr>
      <td style="width:50%;">
        <div class="sig-title">Người xuất báo cáo</div>
        <div class="sig-box"><span class="small muted">(Ký, ghi rõ họ tên)</span></div>
        <br><br><br>
        <div class="sig-note"><h3><?= e($issuer['name']) ?></h3></div>
      </td>
      <td style="width:50%;">
        <div class="sig-title">Người phê duyệt</div>
        <div class="sig-box"><span class="small muted">(Ký, đóng dấu)</span></div>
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

/* ===== RENDER PDF ===== */
$opt = new Options();
$opt->set('isHtml5ParserEnabled', true);
$opt->set('isRemoteEnabled', true);
$opt->set('defaultFont', 'DejaVu Sans');
$opt->setChroot(realpath(__DIR__ . '/..'));

$dompdf = new Dompdf($opt);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

/* ===== ĐÁNH SỐ TRANG: "Trang X / Y" ở góc phải dưới ===== */
$canvas      = $dompdf->getCanvas();
$fontMetrics = $dompdf->getFontMetrics();
$font        = $fontMetrics->get_font('DejaVu Sans', 'normal');

$w = $canvas->get_width();
$h = $canvas->get_height();

/* cách lề phải ~70px, lề dưới ~20px (tuỳ bạn chỉnh) */
$canvas->page_text(
    $w - 120,
    $h - 20,
    "Trang {PAGE_NUM} / {PAGE_COUNT}",
    $font,
    9,
    [0, 0, 0]
);

/* ===== STREAM ===== */
$filename = 'BaoCaoSanPham_' . date('dmY-His') . '.pdf';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
if (ob_get_length()) {
    @ob_end_clean();
}
$dompdf->stream($filename, ['Attachment' => 1]);
exit;
