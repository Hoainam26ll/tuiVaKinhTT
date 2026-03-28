<?php
/* admin/xuat_lienhe_pdf.php
 * BÁO CÁO LIÊN HỆ - Chuẩn Form Công Ty (theo giao diện xuat_taikhoan_pdf)
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

date_default_timezone_set('Asia/Ho_Chi_Minh');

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
    if ($issuer['name'] === '') $issuer['name'] = 'Nhân viên';
    return $issuer;
}

function logo_data_uri(array $paths): string {
    foreach ($paths as $p) {
        if (!is_file($p)) continue;
        $ext  = strtolower(pathinfo($p, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg','jpeg' => 'image/jpeg',
            'png'        => 'image/png',
            'gif'        => 'image/gif',
            'svg'        => 'image/svg+xml',
            default      => 'image/png',
        };
        if ($mime === 'image/webp') continue;
        $bin = @file_get_contents($p);
        if ($bin !== false) {
            return "data:{$mime};base64," . base64_encode($bin);
        }
    }
    return '';
}

function status_label_lh(string $s): string {
    return match ($s) {
        'Chưa xử lý'  => 'Chưa xử lý',
        'Đã phản hồi' => 'Đã phản hồi',
        default       => $s,
    };
}

/* ===== SETUP DATA ===== */
$issuer   = fetchIssuer($pdo);
$logoData = logo_data_uri([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo_ToanPhuong.png',
]);

/* ===== FILTERS ===== */
$keyword = trim((string)($_GET['q'] ?? ''));
$status  = trim((string)($_GET['status'] ?? ''));

$where  = ["1=1"];
$params = [];

if ($keyword !== '') {
    $where[] = "(HoTen LIKE ? OR Email LIKE ? OR SoDienThoai LIKE ?)";
    $kw = "%{$keyword}%";
    array_push($params, $kw, $kw, $kw);
}
if ($status !== '') {
    $where[] = "TrangThai = ?";
    $params[] = $status;
}

/* ===== QUERY ===== */
$sql = "SELECT * FROM lienhe WHERE " . implode(' AND ', $where) . " ORDER BY NgayGui DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== STATISTICS ===== */
$stats = [
    'total'  => count($rows),
    'status' => [
        'Chưa xử lý'  => 0,
        'Đã phản hồi' => 0,
    ],
];

foreach ($rows as $r) {
    $s = $r['TrangThai'];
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
if ($status !== '') {
    $filterInfo[] = 'Trạng thái: ' . e(status_label_lh($status));
}
$filterText = $filterInfo ? implode(' • ', $filterInfo) : 'Tất cả liên hệ';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo Liên hệ</title>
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
      <div class="line"><b>MÃ BÁO CÁO:</b> LH-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <div class="line"><b>Tổng số:</b> <?= $stats['total'] ?> yêu cầu</div>
    </td>
  </tr>
</table>

<div class="title" style="margin-bottom: 10px;">BÁO CÁO DANH SÁCH LIÊN HỆ & HỖ TRỢ</div>

<div class="filter-info" style="margin-bottom:5px;">
  <i>(Điều kiện lọc: <?= e($filterText) ?>)</i>
</div>

<table class="data">
  <thead>
    <tr>
      <th class="center nowrap" style="width:40px;">STT</th>
      <th style="width:160px;">Khách hàng</th>
      <th>Nội dung yêu cầu</th>
      <th class="center nowrap" style="width:110px;">Ngày gửi</th>
      <th class="center nowrap" style="width:90px;">Trạng thái</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php $i = 1; foreach ($rows as $r): ?>
    <tr>
      <td class="center nowrap"><?= $i++ ?></td>
      <td>
        <div style="font-weight:bold;"><?= e($r['HoTen']) ?></div>
        <div class="small" style="color:#555;">✉ <?= e($r['Email']) ?></div>
        <div class="small" style="color:#555;"><?= e($r['SoDienThoai']) ?></div>
      </td>
      <td>
        <div style="font-weight:bold; color:#0056b3;"><?= e($r['ChuDe']) ?></div>
        <div class="small"><?= nl2br(e($r['NoiDung'])) ?></div>
      </td>
      <td class="center nowrap">
        <?= date('d/m/Y H:i', strtotime($r['NgayGui'])) ?>
      </td>
      <td class="center nowrap">
        <?php if ($r['TrangThai'] === 'Chưa xử lý'): ?>
          <span style="color:red; font-weight:bold;">Chưa xử lý</span>
        <?php else: ?>
          <span style="color:green; font-weight:bold;">Đã phản hồi</span>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="5" class="center">Không có dữ liệu.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- GOM TỔNG HỢP + CHỮ KÝ VÀO 1 KHỐI ĐỂ HẠN CHẾ GÃY TRANG -->
<div class="report-footer">
  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:35%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số yêu cầu:</span><br>
            <span class="sum-val" style="font-size:18px; color:#c00;"><?= $stats['total'] ?></span>
          </div>
        </td>
        <td style="width:65%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái:</div>
          <div class="sum-group">
            - Chưa xử lý:
            <b style="color:red;"><?= $stats['status']['Chưa xử lý'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Đã phản hồi:
            <b style="color:green;"><?= $stats['status']['Đã phản hồi'] ?? 0 ?></b>
          </div>
        </td>
      </tr>
    </table>
  </div>

  <table class="sig">
    <tr>
      <td style="width:50%;">
        <div class="sig-title">Người lập biểu</div>
        <div class="sig-box"><span class="small muted">(Ký, ghi rõ họ tên)</span></div>
        <br><br><br>
        <div class="sig-note"><h3><?= e($issuer['name']) ?></h3></div>
      </td>
      <td style="width:50%;">
        <div class="sig-title">Phụ trách bộ phận</div>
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
$opt->set('defaultFont', 'DejaVu Sans'); // Font hỗ trợ tiếng Việt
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

$filename = "BaoCaoLienHe_" . date('dmY-His') . ".pdf";

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
if (ob_get_length()) {
    @ob_end_clean();
}
$dompdf->stream($filename, ['Attachment' => 1]);
exit;
