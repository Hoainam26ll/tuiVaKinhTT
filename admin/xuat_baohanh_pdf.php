<?php
// admin/export_baohanh_pdf.php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

date_default_timezone_set('Asia/Ho_Chi_Minh');

/* ===== Helpers ===== */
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
function fetchIssuer_bh(PDO $pdo): array {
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

/* ===== Logo -> data URI ===== */
function logo_data_uri_bh(array $paths): string {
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

/* ===== Label trạng thái bảo hành ===== */
function bh_status_label(string $t): string {
    return match ($t) {
        'Con Bao Hanh' => 'Còn bảo hành',
        'Het Bao Hanh' => 'Hết bảo hành',
        default        => $t,
    };
}

/* ===== Issuer + Logo ===== */
$issuer   = fetchIssuer_bh($pdo);
$logoData = logo_data_uri_bh([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== LẤY FILTER (giống quanlybaohanh.php) ===== */
$keyword   = trim($_GET['tukhoa']    ?? '');
$trangThai = trim($_GET['trangthai'] ?? '');

$conditions = [];
$params     = [];

if ($keyword !== '') {
    $conditions[] = "(sp.TenSanPham LIKE ? OR kh.HoVaTen LIKE ? OR kh.SDT LIKE ? OR bh.MaDonHang LIKE ?)";
    $like = "%{$keyword}%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($trangThai !== '') {
    $conditions[] = "bh.TrangThai = ?";
    $params[] = $trangThai;
}

$sql = "SELECT bh.*, sp.TenSanPham, kh.HoVaTen, kh.SDT 
        FROM baohanh bh
        JOIN sanpham sp ON bh.MaSanPham = sp.MaSanPham
        LEFT JOIN khachhang kh ON bh.MaKhachHang = kh.MaKhachHang";

if ($conditions) {
    $sql .= " WHERE " . implode(' AND ', $conditions);
}
$sql .= " ORDER BY bh.NgayKetThuc ASC";

$stmt = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stmt, $params, 'Xuất PDF bảo hành', 'quanlybaohanh.php');
} else {
    $stmt->execute($params);
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== TÍNH TOÁN TỔNG HỢP ===== */
$totalBH         = count($rows);
$countStatus     = ['Con Bao Hanh' => 0, 'Het Bao Hanh' => 0];
$countTimeActive = 0; // còn hiệu lực theo ngày
$countTimeOver   = 0; // đã quá NgàyKetThuc theo ngày

$now = strtotime(date('Y-m-d')); // so sánh theo ngày

foreach ($rows as $r) {
    $st = (string)($r['TrangThai'] ?? '');
    if (isset($countStatus[$st])) {
        $countStatus[$st]++;
    } else {
        $countStatus[$st] = ($countStatus[$st] ?? 0) + 1;
    }

    $end = isset($r['NgayKetThuc']) ? strtotime((string)$r['NgayKetThuc']) : false;
    if ($end !== false) {
        // so sánh theo ngày, bỏ phần giờ
        $endDateStr = date('Y-m-d', $end);
        $endDateTs  = strtotime($endDateStr);
        if ($endDateTs < $now) {
            $countTimeOver++;
        } else {
            $countTimeActive++;
        }
    }
}

/* ===== Chuỗi mô tả bộ lọc ===== */
$filterInfo = [];
if ($keyword !== '') {
    $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
}
if ($trangThai !== '') {
    $filterInfo[] = 'Trạng thái: ' . e(bh_status_label($trangThai));
}
$filterText = $filterInfo ? implode(' • ', $filterInfo) : 'Toàn bộ phiếu bảo hành hiện có trong hệ thống';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Báo cáo bảo hành sản phẩm</title>
<link rel="stylesheet" href="../css/xuat_pdf.css">
<style>
  .small       { font-size: 11px; }
  .text-center { text-align: center; }
  .text-right  { text-align: right; }
  .nowrap      { white-space: nowrap; }
  .badge-active  { color:#0a7c2f; font-weight:bold; }
  .badge-expired { color:#a00;   font-weight:bold; }
  .no-break { page-break-inside: avoid; }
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
      <div class="line"><b>MÃ BÁO CÁO:</b> BH-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
      <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng:</b> <?= (int)$totalBH ?> phiếu bảo hành</div>
    </td>
  </tr>
</table>

<!-- TIÊU ĐỀ + FILTER -->
<div class="title">BÁO CÁO DANH SÁCH BẢO HÀNH SẢN PHẨM</div>
<div class="subtitle"><?= e($filterText) ?></div>

<!-- BẢNG DỮ LIỆU -->
<table class="data">
  <colgroup>
    <col style="width:5%">
    <col style="width:9%">
    <col style="width:9%">
    <col style="width:26%">
    <col style="width:22%">
    <col style="width:18%">
    <col style="width:11%">
  </colgroup>
  <thead>
    <tr>
      <th class="text-center">STT</th>
      <th>Mã BH</th>
      <th>Mã đơn</th>
      <th>Sản phẩm</th>
      <th>Khách hàng</th>
      <th>Thời gian bảo hành</th>
      <th>Trạng thái</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php foreach ($rows as $i => $r):
        $start = $r['NgayBatDau'] ?? null;
        $end   = $r['NgayKetThuc'] ?? null;
        $startText = $start ? date('d/m/Y', strtotime((string)$start)) : '—';
        $endText   = $end   ? date('d/m/Y', strtotime((string)$end))   : '—';

        $endTs     = $end ? strtotime((string)$end) : false;
        $endDateTs = $endTs ? strtotime(date('Y-m-d', $endTs)) : false;
        $isExpired = $endDateTs !== false && $endDateTs < $now;

        $statusLabel = bh_status_label((string)($r['TrangThai'] ?? ''));
    ?>
    <tr>
      <td class="text-center"><?= $i + 1 ?></td>
      <td class="nowrap">#<?= (int)$r['MaBaoHanh'] ?></td>
      <td class="nowrap">#<?= (int)$r['MaDonHang'] ?></td>
      <td>
        <b><?= e($r['TenSanPham']) ?></b>
        <?php if (!empty($r['MaSanPham'])): ?>
          <div class="small">Mã SP: <?= (int)$r['MaSanPham'] ?></div>
        <?php endif; ?>
      </td>
      <td>
        <?= e($r['HoVaTen'] ?: 'Khách lẻ / Không rõ') ?><br>
        <span class="small">SĐT: <?= e($r['SDT'] ?: '—') ?></span>
      </td>
      <td>
        <div class="small">Bắt đầu: <b><?= $startText ?></b></div>
        <div class="small">Kết thúc: <b><?= $endText ?></b></div>
      </td>
      <td class="text-center">
        <div class="<?= $isExpired ? 'badge-expired' : 'badge-active' ?>">
          <?= e($statusLabel) ?>
        </div>
        <div class="small">
          <?= $isExpired ? 'Đã hết hạn theo ngày' : 'Còn hiệu lực theo ngày' ?>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr>
      <td colspan="7" class="text-center">Không có dữ liệu phù hợp với bộ lọc hiện tại.</td>
    </tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- KHỐI TÓM TẮT + CHỮ KÝ (NO-BREAK) -->
<div class="no-break">
  <div class="summary-section">
    <div class="summary-title">TÓM TẮT BÁO CÁO BẢO HÀNH</div>
    <div class="sum-group">
      Hệ thống hiện ghi nhận <b><?= (int)$totalBH ?></b> phiếu bảo hành sản phẩm.
      Trong đó có khoảng <b><?= (int)($countStatus['Con Bao Hanh'] ?? 0) ?></b> phiếu
      đang ở trạng thái <b>Còn bảo hành</b> và 
      <b><?= (int)($countStatus['Het Bao Hanh'] ?? 0) ?></b> phiếu
      đã được đánh dấu là <b>Hết bảo hành</b> trên hệ thống.
    </div>
    <div class="sum-group">
      Nếu xét theo <b>thời gian thực tế</b> (so với ngày xuất báo cáo), hiện có
      <b><?= (int)$countTimeActive ?></b> phiếu vẫn còn hiệu lực theo ngày
      và <b><?= (int)$countTimeOver ?></b> phiếu đã quá thời hạn bảo hành.
      Các chênh lệch (nếu có) giữa trạng thái hệ thống và ngày hết hạn thực tế cần được
      rà soát để tránh khiếu nại từ phía khách hàng.
    </div>
    <div class="sum-group small">
      Báo cáo này hỗ trợ bộ phận chăm sóc khách hàng và bảo hành theo dõi các trường hợp
      sắp hết hạn, chủ động nhắc nhở và xử lý yêu cầu bảo hành kịp thời.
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

/* ===== RENDER PDF ===== */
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
$dompdf->setPaper('A4', 'landscape'); // nhiều cột nên để ngang
$dompdf->render();

/* ===== ĐÁNH SỐ TRANG ===== */
$canvas  = $dompdf->getCanvas();
$metrics = $dompdf->getFontMetrics();
$font    = $metrics->get_font('DejaVu Sans', 'normal');

$w = $canvas->get_width();
$h = $canvas->get_height();

$canvas->page_text(
    $w - 120,
    $h - 20,
    "Trang {PAGE_NUM} / {PAGE_COUNT}",
    $font,
    9,
    [0, 0, 0]
);

/* ===== STREAM ===== */
$filename = 'baohanh_' . date('Ymd_His') . '.pdf';

while (ob_get_level() > 0) { ob_end_clean(); }
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');

$dompdf->stream($filename, ['Attachment' => true]);
exit;
