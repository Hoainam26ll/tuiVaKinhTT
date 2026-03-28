<?php
// admin/xuat_nhanvien_pdf.php — BÁO CÁO NHÂN VIÊN (chuẩn layout báo cáo + tổng hợp + đánh số trang)
declare(strict_types=1);

require_once __DIR__ . '/auth.php';   // có $pdo, session, CSRF, connect, batloisql
require_staff_or_admin($pdo);

// Bật handler lỗi SQL (nếu có)
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page('quanlynhanvien.php', 15);
}

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/* ===== COMPANY INFO (giống các báo cáo khác) ===== */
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
function fetchIssuer_nv(PDO $pdo): array {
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
function data_uri_from_candidates_nv(array $paths): string {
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

/** Label trạng thái tài khoản */
function status_label_nv(string $s): string {
    return [
        'HoatDong' => 'Hoạt động',
        'BiKhoa'   => 'Bị khóa',
    ][$s] ?? $s;
}

/* ===== Issuer + Logo ===== */
$issuer   = fetchIssuer_nv($pdo);
$logoData = data_uri_from_candidates_nv([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== FILTER (từ khoá: tukhoa / keyword) ===== */
$tu_khoa = trim((string)($_GET['tukhoa'] ?? $_GET['keyword'] ?? ''));

/* ===== QUERY ===== */
$where  = " WHERE 1=1 ";
$params = [];

if ($tu_khoa !== '') {
    $where .= " AND (
        nv.HoVaTen       LIKE ?
        OR nv.Email      LIKE ?
        OR nv.SDT        LIKE ?
        OR tk.TenDangNhap LIKE ?
        OR nv.ChucVu     LIKE ?
    )";
    $kw     = "%{$tu_khoa}%";
    $params = [$kw, $kw, $kw, $kw, $kw];
}

$sql = "
    SELECT nv.*, tk.TenDangNhap, tk.TrangThai
      FROM nhanvien nv
      JOIN taikhoan tk ON nv.MaTaiKhoan = tk.MaTaiKhoan
    {$where}
     ORDER BY nv.MaNhanVien DESC
";

$st = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($st, $params, 'Xuất PDF nhân viên', 'quanlynhanvien.php');
} else {
    $st->execute($params);
}
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== THỐNG KÊ ===== */
$stats = [
    'total'       => count($rows),
    'status'      => [
        'HoatDong' => 0,
        'BiKhoa'   => 0,
    ],
    'salary_sum'  => 0.0,
    'salary_count'=> 0,
];

foreach ($rows as $r) {
    $sttTk = (string)($r['TrangThai'] ?? '');
    if (isset($stats['status'][$sttTk])) {
        $stats['status'][$sttTk]++;
    } else {
        $stats['status'][$sttTk] = ($stats['status'][$sttTk] ?? 0) + 1;
    }

    $luong = (float)($r['Luong'] ?? 0);
    if ($luong > 0) {
        $stats['salary_sum']   += $luong;
        $stats['salary_count'] += 1;
    }
}

$avgSalary = ($stats['salary_count'] > 0)
    ? $stats['salary_sum'] / $stats['salary_count']
    : 0.0;

/* ===== FILTER TEXT ===== */
$filterText = $tu_khoa !== ''
    ? 'Từ khóa: "' . e($tu_khoa) . '"'
    : 'Tất cả';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Báo cáo nhân viên</title>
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
    <td class="header-left" style="width:60%;">
      <div class="company">
        <div class="name"><?= e($COMPANY['name']) ?></div>
        <div class="line"><?= e($COMPANY['addr']) ?></div>
        <div class="line"><?= e($COMPANY['phone']) ?></div>
        <div class="line"><?= e($COMPANY['email']) ?></div>
        <div class="line"><?= e($COMPANY['web']) ?></div>
        <div class="line"><?= e($COMPANY['tax']) ?></div>
      </div>
    </td>
    <td class="header-right" style="width:40%; text-align:right;">
      <div class="line">
        <b>TP.HCM</b>, ngày <b><?= date('d') ?></b>
        tháng <b><?= date('m') ?></b>
        năm <b><?= date('Y') ?></b>
      </div>
      <div class="line"><b>MÃ BÁO CÁO:</b> NV-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
      <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng:</b> <?= $stats['total'] ?> nhân viên</div>
    </td>
  </tr>
</table>

<!-- TITLE -->
<div class="title">BÁO CÁO NHÂN VIÊN</div>

<!-- FILTER -->
<div class="filter-info"><b>Bộ lọc:</b> <?= e($filterText) ?></div>

<!-- TABLE -->
<table class="data">
  <thead>
    <tr>
      <th class="center nowrap" style="width:35px;">STT</th>
      <th style="width:140px;">Họ và tên</th>
      <th style="width:160px;">Email</th>
      <th style="width:90px;"  class="center nowrap">SĐT</th>
      <th style="width:120px;">Tài khoản</th>
      <th style="width:120px;">Chức vụ</th>
      <th style="width:90px;"  class="center nowrap">Lương</th>
      <th style="width:100px;" class="center nowrap">Trạng thái TK</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php $i = 1; foreach ($rows as $r): ?>
      <tr>
        <td class="center nowrap"><?= $i++ ?></td>
        <td><?= e($r['HoVaTen'] ?? '') ?></td>
        <td><?= e($r['Email'] ?? '') ?></td>
        <td class="center"><?= e($r['SDT'] ?? '') ?></td>
        <td><?= e($r['TenDangNhap'] ?? '') ?></td>
        <td><?= e($r['ChucVu'] ?? '') ?></td>
        <td class="center">
          <?php
            $luong = (float)($r['Luong'] ?? 0);
            echo $luong > 0 ? number_format($luong, 0, ',', '.') . ' đ' : '—';
          ?>
        </td>
        <td class="center nowrap">
          <?php
            $sttTk = (string)($r['TrangThai'] ?? '');
            $labelTk = status_label_nv($sttTk);
            if ($sttTk === 'HoatDong') {
                echo '<span style="color:green;">' . e($labelTk) . '</span>';
            } elseif ($sttTk === 'BiKhoa') {
                echo '<span style="color:red;">' . e($labelTk) . '</span>';
            } else {
                echo e($labelTk);
            }
          ?>
        </td>
      </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="8" class="center">Không có dữ liệu</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- TỔNG HỢP + CHỮ KÝ: gom 1 khối -->
<div class="report-footer">
  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:30%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số nhân viên:</span><br>
            <span class="sum-val" style="font-size:18px; color:#c00;"><?= $stats['total'] ?></span>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái tài khoản:</div>
          <div class="sum-group">
            - Hoạt động: <b style="color:green;"><?= $stats['status']['HoatDong'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Bị khóa: <b style="color:red;"><?= $stats['status']['BiKhoa'] ?? 0 ?></b>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Thông tin lương (tham khảo):</div>
          <div class="sum-group">
            - Tổng lương khai báo:
              <b><?= $stats['salary_sum'] > 0 ? number_format($stats['salary_sum'], 0, ',', '.') . ' đ' : '—' ?></b>
          </div>
          <div class="sum-group">
            - Lương trung bình:
              <b><?= $avgSalary > 0 ? number_format($avgSalary, 0, ',', '.') . ' đ' : '—' ?></b>
          </div>
        </td>
      </tr>
    </table>
  </div>

  <table class="sig">
    <tr>
      <td style="width:50%;">
        <div class="sig-title">Người xuất báo cáo</div>
        <div class="sig-box"><span class="small muted">Ký, ghi rõ họ tên</span></div>
        <br><br><br>
        <div class="sig-note"><h3><?= e($issuer['name']) ?></h3></div>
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

/* ===== PDF RENDER ===== */
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');
$options->setChroot(realpath(__DIR__ . '/..'));

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape'); // nhiều cột nên để ngang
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

$filename = 'BaoCaoNhanVien_' . date('dmY-His') . '.pdf';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
if (ob_get_length()) {
    @ob_end_clean();
}

$dompdf->stream($filename, ['Attachment' => 1]);
exit;
