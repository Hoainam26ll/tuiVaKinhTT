<?php
/* admin/xuat_nhacungcap_pdf.php
 * BÁO CÁO NHÀ CUNG CẤP
 * - Lọc giống trang danh sách
 * - Cột SP chỉ hiển thị tổng số SP
 * - Trạng thái thuần Việt
 * - Có khối TỔNG HỢP + TÓM TẮT + CHỮ KÝ trong 1 block (report-footer)
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page('quanlynhacungcap.php', 15);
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

/* Lấy thông tin người xuất báo cáo */
function fetchIssuer_ncc(PDO $pdo): array {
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

/* Logo -> data URI */
function data_uri_from_candidates_ncc(array $paths): string {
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

/* Trạng thái NCC thuần Việt */
function ncc_status_label(string $t): string {
    return match ($t) {
        'HoatDong'    => 'Hoạt động',
        'TamNgung'    => 'Tạm ngưng',
        'NgungHopTac' => 'Ngừng hợp tác',
        'Moi'         => 'Mới',
        default       => ($t === '' ? 'Chưa xác định' : $t),
    };
}

/* ===== Issuer + Logo ===== */
$issuer   = fetchIssuer_ncc($pdo);
$logoData = data_uri_from_candidates_ncc([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== Input bộ lọc (giống trang danh sách) ===== */
$keyword = trim($_GET['keyword'] ?? '');
$status  = trim($_GET['status']  ?? '');
$address = trim($_GET['address'] ?? '');

/* ===== Điều kiện WHERE ===== */
$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (ncc.TenNhaCungCap LIKE ? OR ncc.Email LIKE ? OR ncc.SDT LIKE ?)";
    $kw = "%{$keyword}%";
    $params[] = $kw;
    $params[] = $kw;
    $params[] = $kw;
}
if ($status !== '') {
    $where   .= " AND ncc.TrangThai = ?";
    $params[] = $status;
}
if ($address !== '') {
    $where   .= " AND ncc.DiaChi = ?";
    $params[] = $address;
}

/* ===== Lấy dữ liệu NCC + thống kê sản phẩm ===== */
$sql = "
SELECT ncc.MaNhaCungCap, ncc.TenNhaCungCap, ncc.Email, ncc.SDT, ncc.DiaChi,
       ncc.TrangThai, ncc.MoTa,
       COALESCE(spc.total_sp,0)   AS TongSP,
       COALESCE(spc.conhang_sp,0) AS SPConHang
FROM nhacungcap ncc
LEFT JOIN (
    SELECT MaNhaCungCap,
           COUNT(*) AS total_sp,
           SUM(CASE WHEN TrangThai='ConHang' THEN 1 ELSE 0 END) AS conhang_sp
    FROM sanpham
    GROUP BY MaNhaCungCap
) spc ON spc.MaNhaCungCap = ncc.MaNhaCungCap
{$where}
ORDER BY ncc.MaNhaCungCap DESC
";
$st = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($st, $params, 'Xuất PDF nhà cung cấp', 'quanlynhacungcap.php');
} else {
    $st->execute($params);
}
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== Tổng hợp số liệu ===== */
$tongNCC      = count($rows);
$tongSP       = 0;
$tongSPCon    = 0;
$statusCounts = [];

foreach ($rows as $r) {
    $tongSP    += (int)($r['TongSP'] ?? 0);
    $tongSPCon += (int)($r['SPConHang'] ?? 0);
    $stKey      = trim((string)($r['TrangThai'] ?? ''));
    if ($stKey === '') $stKey = '';
    $statusCounts[$stKey] = ($statusCounts[$stKey] ?? 0) + 1;
}

/* Chuỗi mô tả trạng thái cho phần tóm tắt */
$statusSummary = 'Không có dữ liệu về trạng thái.';
if ($statusCounts) {
    $parts = [];
    ksort($statusCounts);
    foreach ($statusCounts as $raw => $count) {
        $label   = ncc_status_label($raw);
        $parts[] = e($label) . ': ' . (int)$count . ' NCC';
    }
    $statusSummary = implode(' • ', $parts);
}

/* ===== Chuỗi mô tả bộ lọc ===== */
$filterInfo = [];
if ($keyword !== '') {
    $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
}
if ($status !== '') {
    $filterInfo[] = 'Trạng thái: ' . e(ncc_status_label($status));
}
if ($address !== '') {
    $filterInfo[] = 'Địa chỉ: ' . e($address);
}

$filterText = $filterInfo
    ? implode(' • ', $filterInfo)
    : 'Toàn bộ nhà cung cấp trong hệ thống tại thời điểm xuất báo cáo.';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <title>Báo cáo nhà cung cấp</title>
    <link rel="stylesheet" href="../css/xuat_pdf.css">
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
      <div class="line"><b>MÃ BÁO CÁO:</b> NCC-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
      <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng:</b> <?= (int)$tongNCC ?> nhà cung cấp</div>
    </td>
  </tr>
</table>

<!-- TIÊU ĐỀ + LỌC -->
<div class="title">BÁO CÁO DANH SÁCH NHÀ CUNG CẤP</div>
<div class="filter-info">
  <b>Phạm vi dữ liệu:</b> <?= $filterText ?>
</div>

<!-- BẢNG DỮ LIỆU -->
<table class="data">
  <thead>
    <tr>
      <th class="center nowrap" style="width:40px;">STT</th>
      <th style="width:160px;">Tên nhà cung cấp</th>
      <th style="width:150px;">Liên hệ</th>
      <th>Địa chỉ</th>
      <th class="center nowrap" style="width:80px;">Số SP</th>
      <th class="center nowrap" style="width:110px;">Trạng thái</th>
      <th>Ghi chú</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php $i = 1; foreach ($rows as $r): ?>
      <tr>
        <td class="center nowrap"><?= $i++ ?></td>
        <td><b><?= e($r['TenNhaCungCap']) ?></b></td>
        <td>
          <div class="small contact-line">Email: <?= e($r['Email'] ?: '—') ?></div>
          <div class="small contact-line">SĐT: <?= e($r['SDT'] ?: '—') ?></div>
        </td>
        <td><?= e($r['DiaChi'] ?: '—') ?></td>
        <td class="center nowrap"><b><?= (int)($r['TongSP'] ?? 0) ?></b></td>
        <td class="center nowrap"><?= e(ncc_status_label((string)($r['TrangThai'] ?? ''))) ?></td>
        <td class="small"><?= nl2br(e((string)($r['MoTa'] ?? ''))) ?></td>
      </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="7" class="center">Không có dữ liệu phù hợp với bộ lọc hiện tại.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- TỔNG HỢP + TÓM TẮT + CHỮ KÝ (gom trong report-footer) -->
<div class="report-footer">
  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:30%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số nhà cung cấp:</span><br>
            <span class="sum-val" style="font-size:18px; color:#c00;"><?= (int)$tongNCC ?></span>
          </div>
          <div class="sum-group">
            <span class="sum-label">Tổng số sản phẩm:</span><br>
            <span class="sum-val"><?= (int)$tongSP ?></span>
          </div>
          <div class="sum-group">
            <span class="sum-label">Sản phẩm còn hàng:</span><br>
            <span class="sum-val"><?= (int)$tongSPCon ?></span>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái NCC:</div>
          <div class="sum-group">
            <?php
              if ($statusCounts) {
                  ksort($statusCounts);
                  foreach ($statusCounts as $raw => $count) {
                      $label = ncc_status_label($raw);
                      echo '<div>- ' . e($label) . ': <b>' . (int)$count . '</b> NCC</div>';
                  }
              } else {
                  echo '<div>(Không có dữ liệu trạng thái)</div>';
              }
            ?>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Tóm tắt báo cáo:</div>
          <div class="sum-group small">
            Báo cáo ghi nhận <b><?= (int)$tongNCC ?></b> nhà cung cấp,
            với tổng cộng khoảng <b><?= (int)$tongSP ?></b> sản phẩm,
            trong đó có khoảng <b><?= (int)$tongSPCon ?></b> sản phẩm còn hàng.
          </div>
          <div class="sum-group small">
            Cơ cấu trạng thái hiện tại: <b><?= $statusSummary ?></b>.
          </div>
        </td>
      </tr>
    </table>
  </div>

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

/* ===== Render & Download ===== */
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

$filename = 'BaoCaoNhaCungCap_' . date('dmY-His') . '.pdf';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
if (ob_get_length()) {
    @ob_end_clean();
}

$dompdf->stream($filename, ['Attachment' => 1]);
exit;
