<?php
/* admin/export_donhang_pdf.php
 * BÁO CÁO ĐƠN HÀNG — header công ty + logo + lọc + tổng hợp + chữ ký + đánh số trang
 * Filters: status, ship, carrier, q, from, to (YYYY-MM-DD)
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';       // đã có $pdo, session, batloisql
require_staff_or_admin($pdo);             // chặn Khách hàng

if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page('quanlydonhang.php', 15);
}

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

date_default_timezone_set('Asia/Ho_Chi_Minh');

/* ===== Thông tin công ty ===== */
$COMPANY = [
    'name'   => 'DreamBag Co., Ltd.',
    'tax'    => 'MST: 0312 345 678',
    'addr'   => '1/115 Đường Máng Nước, An Dương, Hải Phòng',
    'phone'  => 'Hotline: 0989.567.499 / 02253.593.816',
    'email'  => 'Email: support@dreambag.vn',
    'web'    => 'Website: www.dreambag.vn',
];

/* ===== Helpers ===== */
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Lấy thông tin người xuất từ session / nhanvien */
function fetchIssuer_donhang(PDO $pdo): array {
    $issuer = [
        'name'  => trim($_SESSION['user']['HoVaTen'] ?? ''),
        'role'  => $_SESSION['user']['PhanQuyen'] ?? '',
        'phone' => trim($_SESSION['user']['SDT'] ?? ''),
    ];
    $uid = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);
    if ($issuer['name'] === '' && $uid > 0) {
        $s = $pdo->prepare("SELECT HoVaTen, SDT FROM nhanvien WHERE MaTaiKhoan=? LIMIT 1");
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

/** Logo -> data URI (bỏ webp) */
function logo_data_uri_donhang(array $paths): string {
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

/** Format tiền VND */
function money_vn(float|int|string $n): string {
    return number_format((float)$n, 0, ',', '.') . ' ₫';
}

/** Format thời gian */
function fmt_dt(?string $dt): string {
    if (!$dt) return '—';
    $ts = strtotime((string)$dt);
    return $ts ? date('d/m/Y H:i', $ts) : '—';
}

/** Label trạng thái đơn */
function tt_don_label(string $t): string {
    return match ($t) {
        'ChoXacNhan' => 'Chờ xác nhận',
        'DaXacNhan'  => 'Đã xác nhận',
        'DaHuy'      => 'Đã hủy',
        'HoanTien'   => 'Hoàn tiền',
        default      => $t === '' ? '(Không có)' : $t,
    };
}

/** Label trạng thái giao */
function tt_ship_label(string $t): string {
    return match ($t) {
        'ChoLayHang' => 'Chờ lấy hàng',
        'DangGiao'   => 'Đang giao',
        'DaGiao'     => 'Đã giao',
        'TraHang'    => 'Trả hàng',
        default      => $t === '' ? '(Không có)' : $t,
    };
}

/* ===== Issuer + Logo ===== */
$issuer   = fetchIssuer_donhang($pdo);
$logoData = logo_data_uri_donhang([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== Filters ===== */
$statusFilter = trim((string)($_GET['status']  ?? 'All'));
$shipFilter   = trim((string)($_GET['ship']    ?? 'All'));
$carrierId    = (int)($_GET['carrier'] ?? 0);
$q            = trim((string)($_GET['q']       ?? ''));
$dateFrom     = trim((string)($_GET['from']    ?? ''));
$dateTo       = trim((string)($_GET['to']      ?? ''));

$where  = ["1=1"];
$params = [];

if ($statusFilter !== 'All' && $statusFilter !== '') {
    $where[]   = "dh.TrangThai = ?";
    $params[]  = $statusFilter;
}
if ($shipFilter !== 'All' && $shipFilter !== '') {
    $where[]   = "dh.TrangThaiGiaoHang = ?";
    $params[]  = $shipFilter;
}
if ($carrierId > 0) {
    $where[]   = "dh.MaDonVi = ?";
    $params[]  = $carrierId;
}
if ($q !== '') {
    $where[] = "(dh.MaDonHang = ? OR kh.HoVaTen LIKE ? OR kh.SDT LIKE ? OR COALESCE(kh.DiaChi,'') LIKE ?)";
    $params[] = ctype_digit($q) ? (int)$q : -999999;
    $like = "%{$q}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[]   = "DATE(dh.NgayMuaHang) >= ?";
    $params[]  = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[]   = "DATE(dh.NgayMuaHang) <= ?";
    $params[]  = $dateTo;
}

/* ===== Data ===== */
$sql = "
SELECT 
    dh.MaDonHang,
    dh.NgayMuaHang,
    dh.TongTien,
    dh.TrangThai,
    dh.TrangThaiGiaoHang,
    kh.HoVaTen,
    kh.SDT,
    dv.TenDonVi,
    COUNT(DISTINCT cthd.MaChiTietHoaDon) AS SoDongSP
FROM donhang dh
LEFT JOIN khachhang      kh   ON kh.MaKhachHang = dh.MaKhachHang
LEFT JOIN donvivanchuyen dv   ON dv.MaDonVi     = dh.MaDonVi
LEFT JOIN chitiethoadon  cthd ON cthd.MaDonHang = dh.MaDonHang
WHERE " . implode(' AND ', $where) . "
GROUP BY dh.MaDonHang
ORDER BY dh.NgayMuaHang DESC
";

$st = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($st, $params, 'Xuất PDF đơn hàng', 'quanlydonhang.php');
} else {
    $st->execute($params);
}
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== Tổng hợp cho phần TỔNG HỢP ===== */
$totalOrders = count($rows);
$totalAmount = 0.0;
$totalLines  = 0;
$statusCount = []; // theo TrangThai
$shipCount   = []; // theo TrangThaiGiaoHang

foreach ($rows as $r) {
    $totalAmount += (float)($r['TongTien'] ?? 0);
    $totalLines  += (int)($r['SoDongSP'] ?? 0);

    $stKey = trim((string)($r['TrangThai'] ?? ''));
    $statusCount[$stKey] = ($statusCount[$stKey] ?? 0) + 1;

    $shKey = trim((string)($r['TrangThaiGiaoHang'] ?? ''));
    $shipCount[$shKey] = ($shipCount[$shKey] ?? 0) + 1;
}
$avgOrderValue = $totalOrders > 0 ? ($totalAmount / $totalOrders) : 0;

/* ===== Filters text ===== */
$parts = [];
if ($statusFilter !== 'All' && $statusFilter !== '') {
    $parts[] = 'TT đơn: ' . e(tt_don_label($statusFilter));
}
if ($shipFilter !== 'All' && $shipFilter !== '') {
    $parts[] = 'TT giao: ' . e(tt_ship_label($shipFilter));
}
if ($carrierId > 0) {
    $parts[] = 'ĐVVC ID: ' . (int)$carrierId;
}
if ($q !== '') {
    $parts[] = 'Từ khóa: "' . e($q) . '"';
}
if ($dateFrom !== '') {
    $parts[] = 'Từ ngày: ' . e($dateFrom);
}
if ($dateTo !== '') {
    $parts[] = 'Đến ngày: ' . e($dateTo);
}
$filterText = $parts ? implode(' • ', $parts) : 'Tất cả đơn hàng trong hệ thống tại thời điểm xuất báo cáo.';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo đơn hàng</title>
<link rel="stylesheet" href="../css/xuat_pdf.css">
<style>
  /* block tổng hợp + ký không bị xé trang */
  .no-break { page-break-inside: avoid; }
  .totals-grid { width:100%; border-collapse:collapse; margin-top:5px; }
  .totals-grid th, .totals-grid td {
      border:1px solid #ddd;
      padding:6px 8px;
      vertical-align:top;
      font-size:11px;
  }
  .totals-grid th { background:#f2f2f2; text-align:left; }
  .text-right { text-align:right; }
  .text-center { text-align:center; }
  .mt-8 { margin-top:8px; }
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
      <div class="line"><b>MÃ BÁO CÁO:</b> DH-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
      <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng:</b> <?= (int)$totalOrders ?> đơn hàng</div>
    </td>
  </tr>
</table>

<!-- TIÊU ĐỀ + BỘ LỌC -->
<div class="title">BÁO CÁO ĐƠN HÀNG</div>
<div class="filter-info"><b>Phạm vi dữ liệu:</b> <?= e($filterText) ?></div>

<!-- BẢNG DỮ LIỆU -->
<table class="data">
  <colgroup>
    <col style="width:5%"><!-- STT -->
    <col style="width:15%"><!-- Đơn hàng -->
    <col style="width:13%"><!-- Ngày -->
    <col style="width:18%"><!-- Khách hàng -->
    <col style="width:10%"><!-- SDT -->
    <col style="width:14%"><!-- ĐVVC -->
    <col style="width:10%"><!-- TT đơn -->
    <col style="width:10%"><!-- TT giao -->
    <col style="width:10%"><!-- Giá trị -->
  </colgroup>
  <thead>
    <tr>
      <th class="text-center">STT</th>
      <th>Đơn hàng</th>
      <th>Ngày mua</th>
      <th>Khách hàng</th>
      <th>SDT</th>
      <th>Đơn vị VC</th>
      <th class="text-center">TT đơn</th>
      <th class="text-center">TT giao</th>
      <th class="text-right">Giá trị</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php $i = 1; foreach ($rows as $r): 
        $hoten = trim((string)($r['HoVaTen'] ?? ''));
        if ($hoten === '') $hoten = 'Khách vãng lai';
    ?>
    <tr>
      <td class="text-center"><?= $i++ ?></td>
      <td>
        <b>#<?= (int)$r['MaDonHang'] ?></b>
        <div class="small">Số dòng SP: <?= (int)($r['SoDongSP'] ?? 0) ?></div>
      </td>
      <td><?= e(fmt_dt($r['NgayMuaHang'] ?? null)) ?></td>
      <td><b><?= e($hoten) ?></b></td>
      <td><?= e($r['SDT'] ?? '—') ?></td>
      <td><?= e($r['TenDonVi'] ?? '—') ?></td>
      <td class="text-center"><?= e(tt_don_label((string)($r['TrangThai'] ?? ''))) ?></td>
      <td class="text-center"><?= e(tt_ship_label((string)($r['TrangThaiGiaoHang'] ?? ''))) ?></td>
      <td class="text-right"><?= money_vn($r['TongTien'] ?? 0) ?></td>
    </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="9" class="text-center">Không có dữ liệu phù hợp.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- TỔNG HỢP + CHỮ KÝ (1 block để hạn chế xé trang) -->
<div class="no-break">

  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:30%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số đơn hàng:</span><br>
            <span class="sum-val" style="font-size:16px; color:#c00;"><?= (int)$totalOrders ?></span>
          </div>
          <div class="sum-group">
            <span class="sum-label">Tổng số dòng sản phẩm:</span><br>
            <span class="sum-val"><?= (int)$totalLines ?></span>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái đơn hàng:</div>
          <div class="sum-group">
            <?php
              if ($statusCount) {
                  ksort($statusCount);
                  foreach ($statusCount as $k => $v) {
                      $label = tt_don_label($k);
                      echo '<div>- ' . e($label) . ': <b>' . (int)$v . '</b> đơn</div>';
                  }
              } else {
                  echo '<div>(Không có)</div>';
              }
            ?>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái giao hàng:</div>
          <div class="sum-group">
            <?php
              if ($shipCount) {
                  ksort($shipCount);
                  foreach ($shipCount as $k => $v) {
                      $label = tt_ship_label($k);
                      echo '<div>- ' . e($label) . ': <b>' . (int)$v . '</b> đơn</div>';
                  }
              } else {
                  echo '<div>(Không có)</div>';
              }
            ?>
          </div>
        </td>
      </tr>
      <tr>
        <td>
          <div class="sum-label">Tổng doanh thu (theo bảng):</div>
          <div class="sum-val"><?= money_vn($totalAmount) ?></div>
        </td>
        <td>
          <div class="sum-label">Giá trị trung bình / đơn (AOV):</div>
          <div class="sum-val"><?= money_vn($avgOrderValue) ?></div>
        </td>
        <td>
          <div class="sum-label">Ghi chú:</div>
          <div class="sum-group small">
            Các số liệu trên được tính trên các đơn hàng thỏa điều kiện lọc. AOV = Tổng doanh thu / Tổng số đơn.
          </div>
        </td>
      </tr>
    </table>
  </div>

  <!-- CHỮ KÝ -->
  <table class="sig mt-8">
    <tr>
      <td style="width:50%;">
        <div class="sig-title">Người xuất báo cáo</div>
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

</div> <!-- /no-break -->

</body>
</html>
<?php
$html = ob_get_clean();

/* ===== Render & Stream ===== */
$opt = new Options();
$opt->set('isHtml5ParserEnabled', true);
$opt->set('isRemoteEnabled', true);
$opt->set('defaultFont', 'DejaVu Sans');
$root = realpath(__DIR__ . '/..');
if ($root !== false) {
    $opt->setChroot($root);
}

$dompdf = new Dompdf($opt);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

/* ===== ĐÁNH SỐ TRANG ===== */
$canvas  = $dompdf->getCanvas();
$metrics = $dompdf->getFontMetrics();
$font    = $metrics->get_font('DejaVu Sans', 'normal');

$w = $canvas->get_width();
$h = $canvas->get_height();

$canvas->page_text(
    $w - 120,               // lệch sang phải
    $h - 20,                // sát đáy
    "Trang {PAGE_NUM} / {PAGE_COUNT}",
    $font,
    9,
    [0, 0, 0]
);

/* ===== Gửi file ===== */
$filename = 'donhang_' . date('Ymd_His') . '.pdf';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
while (ob_get_level() > 0) { ob_end_clean(); }

$dompdf->stream($filename, ['Attachment' => 1]);
exit;
