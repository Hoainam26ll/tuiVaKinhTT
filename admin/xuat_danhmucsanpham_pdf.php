<?php
/* admin/export_danhmuc_pdf.php
 * BÁO CÁO DANH MỤC SẢN PHẨM — header công ty + logo + lọc + tổng hợp + chữ ký + đánh số trang
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';        // có $pdo, session, batloisql
require_staff_or_admin($pdo);              // chỉ Admin / Nhân viên

if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page('quanlydanhmuc.php', 15);
}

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

/* ===== Helpers ===== */
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Lấy thông tin người xuất từ session / nhanvien */
function fetchIssuer_danhmuc(PDO $pdo): array {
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

/** Logo -> data URI (bỏ webp) */
function logo_data_uri_danhmuc(array $paths): string {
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

/** Label trạng thái danh mục */
function trangthai_label_dm(?string $t): string {
    return match ($t) {
        'HoatDong'                      => 'Hoạt động',
        'NgungHoatDong', 'Ngung'       => 'Ngừng hoạt động',
        default                         => ($t === null || $t === '') ? 'Chưa xác định' : $t,
    };
}

/* ===== Issuer + Logo ===== */
$issuer   = fetchIssuer_danhmuc($pdo);
$logoData = logo_data_uri_danhmuc([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== INPUT FILTERS (giống list) ===== */
$keyword = trim((string)($_GET['keyword'] ?? ''));
$status  = trim((string)($_GET['status']  ?? '')); // HoatDong / NgungHoatDong

/* ===== WHERE ===== */
$where  = ["1=1"];
$params = [];

if ($keyword !== '') {
    $where[] = "(TenDanhMucSanPham LIKE ? OR COALESCE(MoTa,'') LIKE ?)";
    $kw      = "%{$keyword}%";
    $params[] = $kw;
    $params[] = $kw;
}
if ($status !== '') {
    $where[]  = "TrangThai = ?";
    $params[] = $status;
}
$whereSql = implode(' AND ', $where);

/* ===== QUERY DATA ===== */
$sql = "
    SELECT MaDanhMucSanPham, TenDanhMucSanPham, MoTa, TrangThai
    FROM danhmucsanpham
    WHERE {$whereSql}
    ORDER BY MaDanhMucSanPham DESC
";

$stmt = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stmt, $params, 'Xuất PDF danh mục', 'quanlydanhmuc.php');
} else {
    $stmt->execute($params);
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== THỐNG KÊ TỔNG HỢP ===== */
$totalDM      = count($rows);
$statusCounts = [];

foreach ($rows as $r) {
    $stKey = trim((string)($r['TrangThai'] ?? ''));
    $statusCounts[$stKey] = ($statusCounts[$stKey] ?? 0) + 1;
}

/* ===== FILTER TEXT ===== */
$filterInfo = [];
if ($keyword !== '') {
    $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
}
if ($status !== '') {
    $filterInfo[] = 'Trạng thái: ' . e(trangthai_label_dm($status));
}
$filterText = $filterInfo ? implode(' • ', $filterInfo)
                          : 'Toàn bộ danh mục sản phẩm trong hệ thống tại thời điểm xuất báo cáo.';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo danh mục sản phẩm</title>
<link rel="stylesheet" href="../css/xuat_pdf.css">
<style>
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
      <div class="line"><b>MÃ BÁO CÁO:</b> DM-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
      <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng:</b> <?= (int)$totalDM ?> danh mục</div>
    </td>
  </tr>
</table>

<!-- TIÊU ĐỀ + BỘ LỌC -->
<div class="title">BÁO CÁO DANH MỤC SẢN PHẨM</div>
<div class="subtitle"><?= e($filterText) ?></div>

<!-- BẢNG DỮ LIỆU -->
<table class="data">
  <colgroup>
    <col style="width:8%">
    <col style="width:28%">
    <col style="width:44%">
    <col style="width:20%">
  </colgroup>
  <thead>
    <tr>
      <th class="center nowrap">STT</th>
      <th>Tên danh mục</th>
      <th>Mô tả</th>
      <th class="center nowrap">Trạng thái</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php $i = 1; foreach ($rows as $r): ?>
      <tr>
        <td class="center nowrap"><?= $i++ ?></td>
        <td><b><?= e((string)$r['TenDanhMucSanPham']) ?></b></td>
        <td class="small"><?= nl2br(e((string)($r['MoTa'] ?? ''))) ?></td>
        <td class="center nowrap">
          <span class="pill">
            <?= e(trangthai_label_dm($r['TrangThai'] ?? '')) ?>
          </span>
        </td>
      </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="4" class="center">Không có dữ liệu phù hợp.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- TỔNG HỢP + CHỮ KÝ (1 BLOCK, HẠN CHẾ XÉ TRANG) -->
<div class="no-break">
  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu danh mục</div>
    <table class="summary-table">
      <tr>
        <td style="width:30%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số danh mục:</span><br>
            <span class="sum-val" style="font-size:16px; color:#c00;"><?= (int)$totalDM ?></span>
          </div>
        </td>
        <td style="width:70%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái hoạt động:</div>
          <div class="sum-group">
            <?php
              if ($statusCounts) {
                  ksort($statusCounts);
                  foreach ($statusCounts as $raw => $count) {
                      $label = trangthai_label_dm($raw);
                      echo '<div>- ' . e($label) . ': <b>' . (int)$count . '</b> danh mục</div>';
                  }
              } else {
                  echo '<div>(Không có dữ liệu trạng thái)</div>';
              }
            ?>
          </div>
        </td>
      </tr>
    </table>
  </div>

  <!-- CHỮ KÝ -->
  <table class="sig">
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
</div>

</body>
</html>
<?php
$html = ob_get_clean();

/* ===== RENDER & PAGE NUMBERING ===== */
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
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

/* ĐÁNH SỐ TRANG */
$canvas  = $dompdf->getCanvas();
$metrics = $dompdf->getFontMetrics();
$font    = $metrics->get_font('DejaVu Sans', 'normal');

$w = $canvas->get_width();
$h = $canvas->get_height();

$canvas->page_text(
    $w - 120,              // lệch phải
    $h - 20,               // sát đáy
    "Trang {PAGE_NUM} / {PAGE_COUNT}",
    $font,
    9,
    [0, 0, 0]
);

/* ===== STREAM FILE ===== */
$filename = 'danhmuc_' . date('Ymd_His') . '.pdf';

while (ob_get_level() > 0) { ob_end_clean(); }
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');

$dompdf->stream($filename, ['Attachment' => 1]);
exit;
