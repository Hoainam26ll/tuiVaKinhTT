<?php
// admin/xuat_donvivanchuyen_pdf.php
// BÁO CÁO ĐƠN VỊ VẬN CHUYỂN — header công ty + logo + lọc + tổng hợp + chữ ký + đánh số trang
declare(strict_types=1);

require_once __DIR__ . '/auth.php';    // có $pdo, session, batloisql
require_staff_or_admin($pdo);

// Bật handler lỗi SQL (nếu có)
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page('quanlydonvivanchuyen.php', 15);
}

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

/* ===== Helpers ===== */
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Lấy thông tin người xuất từ session / nhanvien */
function fetchIssuer_dvvc(PDO $pdo): array {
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

/** Đọc logo -> data URI cho Dompdf */
function logo_data_uri_dvvc(array $paths): string {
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

        if ($mime === 'image/webp') continue; // Dompdf hạn chế webp
        $bin = @file_get_contents($p);
        if ($bin !== false) {
            return "data:{$mime};base64," . base64_encode($bin);
        }
    }
    return '';
}

/** Label trạng thái ĐVVC */
function dvvc_status_label(string $s): string {
    return match ($s) {
        'HoatDong'       => 'Hoạt động',
        'TamDung'        => 'Tạm dừng',
        'NgungHoatDong'  => 'Ngừng hoạt động',
        default          => $s,
    };
}

/* ===== Issuer + Logo ===== */
$issuer   = fetchIssuer_dvvc($pdo);
$logoData = logo_data_uri_dvvc([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== LỌC giống trang chính ===== */
$keyword   = trim((string)($_GET['tukhoa']    ?? ''));
$trangThai = trim((string)($_GET['trangthai'] ?? ''));

$conditions = [];
$params     = [];

if ($keyword !== '') {
    $conditions[] = "(TenDonVi LIKE ? OR SDT LIKE ? OR Email LIKE ? OR DiaChi LIKE ?)";
    $like = "%{$keyword}%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($trangThai !== '' && in_array($trangThai, ['HoatDong','TamDung','NgungHoatDong'], true)) {
    $conditions[] = "TrangThai = ?";
    $params[]     = $trangThai;
}

$sql = "SELECT * FROM donvivanchuyen";
if ($conditions) {
    $sql .= " WHERE " . implode(' AND ', $conditions);
}
$sql .= " ORDER BY MaDonVi DESC";

$stmt = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stmt, $params, 'Xuất PDF ĐVVC', 'quanlydonvivanchuyen.php');
} else {
    $stmt->execute($params);
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== TỔNG HỢP SỐ LIỆU ===== */
$stats = [
    'total'  => count($rows),
    'status' => [
        'HoatDong'      => 0,
        'TamDung'       => 0,
        'NgungHoatDong' => 0,
        'Other'         => 0,
    ],
];

foreach ($rows as $r) {
    $st = (string)($r['TrangThai'] ?? '');
    if (isset($stats['status'][$st])) {
        $stats['status'][$st]++;
    } else {
        $stats['status']['Other']++;
    }
}

/* ===== FILTER TEXT ===== */
$filterInfo = [];
if ($keyword !== '') {
    $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
}
if ($trangThai !== '') {
    $filterInfo[] = 'Trạng thái: ' . e(dvvc_status_label($trangThai));
}

$filterText = $filterInfo
    ? implode(' • ', $filterInfo)
    : 'Toàn bộ đơn vị vận chuyển trong hệ thống tại thời điểm xuất báo cáo.';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo Đơn vị vận chuyển</title>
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
      <div class="line"><b>MÃ BÁO CÁO:</b> DVVC-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
        <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
        <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng:</b> <?= $stats['total'] ?> đơn vị vận chuyển</div>
    </td>
  </tr>
</table>

<!-- TITLE + FILTER -->
<div class="title">BÁO CÁO ĐƠN VỊ VẬN CHUYỂN</div>
<div class="filter-info"><b>Phạm vi dữ liệu:</b> <?= $filterText ?></div>

<!-- TABLE -->
<table class="data">
  <thead>
    <tr>
      <th class="center nowrap" style="width:35px;">STT</th>
      <th style="width:160px;">Tên đơn vị</th>
      <th class="center" style="width:120px;">Liên hệ</th>
      <th>Địa chỉ</th>
      <th style="width:120px;">Website</th>
      <th class="center nowrap" style="width:90px;">Trạng thái</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php foreach ($rows as $i => $r): ?>
      <tr>
        <td class="center nowrap"><?= $i + 1 ?></td>
        <td><b><?= e($r['TenDonVi'] ?? '') ?></b></td>
        <td>
          <div class="small contact-line">SĐT: <?= e($r['SDT']   ?? '—') ?></div>
          <div class="small contact-line">Email: <?= e($r['Email'] ?? '—') ?></div>
        </td>
        <td class="addr"><?= e($r['DiaChi'] ?? '—') ?></td>
        <td><?= e($r['Website'] ?? '—') ?></td>
        <td class="center nowrap"><?= e(dvvc_status_label((string)($r['TrangThai'] ?? ''))) ?></td>
      </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="6" class="center">Không có dữ liệu phù hợp.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- TỔNG HỢP + CHỮ KÝ (gộp 1 block để hạn chế bị xé trang) -->
<div class="report-footer">

  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:35%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số đơn vị vận chuyển:</span><br>
            <span class="sum-val" style="font-size:18px; color:#c00;"><?= $stats['total'] ?></span>
          </div>
        </td>
        <td style="width:30%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái:</div>
          <div class="sum-group">
            - Hoạt động:
            <b style="color:green;"><?= $stats['status']['HoatDong'] ?></b>
          </div>
          <div class="sum-group">
            - Tạm dừng:
            <b style="color:#d28b00;"><?= $stats['status']['TamDung'] ?></b>
          </div>
          <div class="sum-group">
            - Ngừng hoạt động:
            <b style="color:red;"><?= $stats['status']['NgungHoatDong'] ?></b>
          </div>
          <?php if ($stats['status']['Other'] > 0): ?>
          <div class="sum-group">
            - Khác:
            <b><?= $stats['status']['Other'] ?></b>
          </div>
          <?php endif; ?>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Ghi chú:</div>
          <div class="sum-group small">
            Báo cáo này hỗ trợ theo dõi danh sách các đối tác vận chuyển, giúp đánh giá
            tình trạng hợp tác, rà soát những đơn vị đang tạm dừng hoặc đã ngừng hoạt động
            để có kế hoạch điều chỉnh phương án giao hàng phù hợp.
          </div>
        </td>
      </tr>
    </table>
  </div>

  <table class="sig">
    <tr>
      <td style="width:50%;">
        <div class="sig-title">Người lập / xuất báo cáo</div>
        <div class="sig-box"><span class="small muted">(Ký, ghi rõ họ tên)</span></div>
        <br><br><br>
        <div class="sig-note"><b><?= e($issuer['name']) ?></b></div>
      </td>
      <td style="width:50%;">
        <div class="sig-title">Người duyệt (nếu có)</div>
        <div class="sig-box"><span class="small muted">(Ký, ghi rõ họ tên)</span></div>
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

/* ===== PDF RENDER ===== */
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');
$options->setChroot(realpath(__DIR__ . '/..'));

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape');   // bảng ngang cho dễ đọc
$dompdf->render();

/* ===== ĐÁNH SỐ TRANG ===== */
$canvas      = $dompdf->getCanvas();
$metrics     = $dompdf->getFontMetrics();
$font        = $metrics->get_font('DejaVu Sans', 'normal');

$w = $canvas->get_width();
$h = $canvas->get_height();

$canvas->page_text(
    $w - 120,          // lệch phải
    $h - 20,           // sát mép dưới
    "Trang {PAGE_NUM} / {PAGE_COUNT}",
    $font,
    9,
    [0, 0, 0]
);

$filename = 'donvivanchuyen_' . date('Ymd_His') . '.pdf';
if (ob_get_length()) @ob_end_clean();
$dompdf->stream($filename, ['Attachment' => 1]); // 1 = tải xuống
exit;
