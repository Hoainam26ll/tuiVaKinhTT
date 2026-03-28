<?php
/* admin/xuat_phuongthucthanhtoan_pdf.php
 * BÁO CÁO PHƯƠNG THỨC THANH TOÁN — có TỔNG HỢP + CHỮ KÝ + ĐÁNH SỐ TRANG
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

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

function data_uri_from_candidates(array $paths): string {
    foreach ($paths as $p) {
        if (!is_file($p)) continue;
        $ext  = strtolower(pathinfo($p, PATHINFO_EXTENSION));
        $mime = [
            'jpg'  => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'png'  => 'image/png',  'gif'  => 'image/gif',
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

function status_label_pttt(string $s): string {
    return match ($s) {
        'HoatDong'       => 'Hoạt động',
        'TamDung'        => 'Tạm dừng',
        'NgungHoatDong'  => 'Ngừng hoạt động',
        default          => $s,
    };
}

/* ===== ISSUER + LOGO ===== */
$issuer   = fetchIssuer($pdo);
$logoData = data_uri_from_candidates([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== INPUT FILTER ===== */
$keyword = trim($_GET['tukhoa'] ?? '');
$ttRaw   = trim($_GET['trangthai'] ?? '');

$allowedStatus = ['HoatDong','TamDung','NgungHoatDong'];
$statusFilter  = in_array($ttRaw, $allowedStatus, true) ? $ttRaw : '';

/* ===== BUILD WHERE ===== */
$conds  = [];
$params = [];

if ($keyword !== '') {
    $conds[]  = "TenPhuongThuc LIKE ?";
    $params[] = "%{$keyword}%";
}
if ($statusFilter !== '') {
    $conds[]  = "TrangThai = ?";
    $params[] = $statusFilter;
}

$sql = "SELECT * FROM phuongthucthanhtoan";
if ($conds) {
    $sql .= " WHERE " . implode(' AND ', $conds);
}
$sql .= " ORDER BY MaPhuongThuc DESC";

$st = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($st, $params, 'Xuất PDF PT thanh toán', 'quanlyphuongthucthanhtoan.php');
} else {
    $st->execute($params);
}
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== THỐNG KÊ ===== */
$stats = [
    'total'  => count($rows),
    'status' => [
        'HoatDong'       => 0,
        'TamDung'        => 0,
        'NgungHoatDong'  => 0,
    ],
];

foreach ($rows as $r) {
    $s = $r['TrangThai'] ?? '';
    if (isset($stats['status'][$s])) {
        $stats['status'][$s]++;
    } else {
        $stats['status'][$s] = ($stats['status'][$s] ?? 0) + 1;
    }
}

/* ===== FILTER TEXT ===== */
$filterInfo = [];
if ($keyword !== '') {
    $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
}
if ($statusFilter !== '') {
    $filterInfo[] = 'Trạng thái: ' . e(status_label_pttt($statusFilter));
}
$filterText = $filterInfo ? implode(' • ', $filterInfo) : 'Tất cả';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo phương thức thanh toán</title>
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
      <div class="line"><b>MÃ BÁO CÁO:</b> PTTT-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <div class="line"><b>Tổng số:</b> <?= $stats['total'] ?> phương thức</div>
    </td>
  </tr>
</table>

<div class="title" style="margin-bottom: 10px;">BÁO CÁO PHƯƠNG THỨC THANH TOÁN</div>

<div class="filter-info" style="margin-bottom:5px;">
  <i>(Điều kiện lọc: <?= e($filterText) ?>)</i>
</div>

<table class="data">
  <thead>
    <tr>
      <th class="center nowrap" style="width:40px;">STT</th>
      <th class="center nowrap" style="width:60px;">Mã</th>
      <th>Tên phương thức</th>
      <th class="center nowrap" style="width:120px;">Trạng thái</th>
      <th>Mô tả</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php $stt = 1; foreach ($rows as $r): ?>
      <?php
        $tt = $r['TrangThai'] ?? '';
        $ttTxt = status_label_pttt($tt);
      ?>
      <tr>
        <td class="center nowrap"><?= $stt++ ?></td>
        <td class="center nowrap"><?= (int)$r['MaPhuongThuc'] ?></td>
        <td><?= e($r['TenPhuongThuc'] ?? '') ?></td>
        <td class="center nowrap">
          <?php if ($tt === 'HoatDong'): ?>
            <span style="color:green;"><?= e($ttTxt) ?></span>
          <?php elseif ($tt === 'TamDung'): ?>
            <span style="color:#cc7a00;"><?= e($ttTxt) ?></span>
          <?php elseif ($tt === 'NgungHoatDong'): ?>
            <span style="color:red;"><?= e($ttTxt) ?></span>
          <?php else: ?>
            <?= e($ttTxt) ?>
          <?php endif; ?>
        </td>
        <td><?= e($r['MoTa'] ?? '') ?></td>
      </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="5" class="center">Không tìm thấy dữ liệu phù hợp.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- TỔNG HỢP + CHỮ KÝ GOM TRONG 1 KHỐI -->
<div class="report-footer">
  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:30%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số phương thức:</span><br>
            <span class="sum-val" style="font-size:18px; color:#c00;"><?= $stats['total'] ?></span>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái:</div>
          <div class="sum-group">
            - Hoạt động: <b style="color:green;"><?= $stats['status']['HoatDong'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Tạm dừng: <b style="color:#cc7a00;"><?= $stats['status']['TamDung'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Ngừng hoạt động: <b style="color:red;"><?= $stats['status']['NgungHoatDong'] ?? 0 ?></b>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Ghi chú:</div>
          <div class="sum-group">
            - Nên thường xuyên rà soát các phương thức <b>Tạm dừng / Ngừng hoạt động</b>.
          </div>
          <div class="sum-group">
            - Số lượng phương thức hoạt động hiện tại: <b><?= $stats['status']['HoatDong'] ?? 0 ?></b>.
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
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

/* ===== ĐÁNH SỐ TRANG ===== */
$canvas      = $dompdf->getCanvas();
$fontMetrics = $dompdf->getFontMetrics();
$font        = $fontMetrics->get_font('DejaVu Sans', 'normal');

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
$filename = 'BaoCaoPhuongThucThanhToan_' . date('dmY-His') . '.pdf';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
if (ob_get_length()) {
    @ob_end_clean();
}
$dompdf->stream($filename, ['Attachment' => 1]); // 1 = tải xuống
exit;
