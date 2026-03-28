<?php
/* admin/xuat_khachhang_pdf.php
 * BÁO CÁO KHÁCH HÀNG — header công ty + logo + lọc + tổng hợp + chữ ký + đánh số trang
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';   // đã include connect.php + batloisql + session
require_staff_or_admin($pdo);         // Chỉ Admin / Nhân viên

if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page('quanlykhachhang.php', 15);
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

function fetchIssuer_kh(PDO $pdo): array {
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

function logo_data_uri_kh(array $paths): string {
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

function gender_label(string $g): string {
    return match ($g) {
        'Nam'   => 'Nam',
        'Nu', 'Nữ' => 'Nữ',
        'Khac', 'Khác' => 'Khác',
        default => $g === '' ? 'Chưa rõ' : $g,
    };
}

function status_label_kh(string $s): string {
    return match ($s) {
        'HoatDong' => 'Hoạt động',
        'BiKhoa'   => 'Bị khóa',
        default    => $s,
    };
}

/* ===== Issuer + Logo ===== */
$issuer   = fetchIssuer_kh($pdo);
$logoData = logo_data_uri_kh([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== FILTER (giống trang list) ===== */
$keyword = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$gender  = isset($_GET['gender'])  ? trim((string)$_GET['gender'])  : '';

$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (
        kh.HoVaTen       LIKE :kw
        OR kh.Email      LIKE :kw
        OR kh.SDT        LIKE :kw
        OR kh.DiaChi     LIKE :kw
        OR tk.TenDangNhap LIKE :kw
    )";
    $params[':kw'] = '%' . $keyword . '%';
}
if ($gender !== '') {
    $where .= " AND kh.GioiTinh = :gt";
    $params[':gt'] = $gender;
}

/* ===== DATA ===== */
$sql = "SELECT kh.*,
               tk.TenDangNhap,
               tk.Email     AS EmailTK,
               tk.TrangThai AS TrangThaiTK,
               tk.PhanQuyen
        FROM khachhang kh
        JOIN taikhoan tk ON kh.MaTaiKhoan = tk.MaTaiKhoan
        {$where}
        ORDER BY kh.MaKhachHang DESC";

$st = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($st, $params, 'Xuất PDF khách hàng', 'quanlykhachhang.php');
} else {
    $st->execute($params);
}
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== SUMMARY STATS ===== */
$stats = [
    'total'  => count($rows),
    'gender' => [
        'Nam'   => 0,
        'Nu'    => 0,
        'Khac'  => 0,
        'Other' => 0,
    ],
    'status' => [
        'HoatDong' => 0,
        'BiKhoa'   => 0,
        'Other'    => 0,
    ],
];

foreach ($rows as $r) {
    $g = trim((string)($r['GioiTinh'] ?? ''));
    if (in_array($g, ['Nam'], true)) {
        $stats['gender']['Nam']++;
    } elseif (in_array($g, ['Nu', 'Nữ'], true)) {
        $stats['gender']['Nu']++;
    } elseif (in_array($g, ['Khac', 'Khác'], true)) {
        $stats['gender']['Khac']++;
    } else {
        $stats['gender']['Other']++;
    }

    $stt = trim((string)($r['TrangThaiTK'] ?? ''));
    if (isset($stats['status'][$stt])) {
        $stats['status'][$stt]++;
    } else {
        $stats['status']['Other']++;
    }
}

/* ===== FILTER TEXT ===== */
$filterInfo = [];
if ($keyword !== '') {
    $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
}
if ($gender !== '') {
    $filterInfo[] = 'Giới tính: ' . e(gender_label($gender));
}
$filterText = $filterInfo ? implode(' • ', $filterInfo) : 'Toàn bộ khách hàng trong hệ thống tại thời điểm xuất báo cáo.';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Báo cáo khách hàng</title>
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
      <div class="line"><b>MÃ BÁO CÁO:</b> KH-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
      <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng:</b> <?= $stats['total'] ?> khách hàng</div>
    </td>
  </tr>
</table>

<!-- TITLE -->
<div class="title">BÁO CÁO KHÁCH HÀNG</div>

<!-- FILTER -->
<div class="filter-info"><b>Phạm vi dữ liệu:</b> <?= $filterText ?></div>

<!-- TABLE -->
<table class="data">
  <thead>
    <tr>
      <th class="center nowrap" style="width:35px;">STT</th>
      <th style="width:140px;">Họ và tên</th>
      <th style="width:120px;">Tên đăng nhập</th>
      <th style="width:130px;">Email</th>
      <th style="width:90px;"  class="center nowrap">SĐT</th>
      <th style="width:70px;"  class="center nowrap">Giới tính</th>
      <th style="width:80px;"  class="center nowrap">Ngày sinh</th>
      <th>Địa chỉ</th>
      <th class="center nowrap" style="width:80px;">Quyền</th>
      <th class="center nowrap" style="width:90px;">Trạng thái TK</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php foreach ($rows as $i => $row): ?>
      <tr>
        <td class="center nowrap"><?= $i + 1 ?></td>
        <td><?= e($row['HoVaTen'] ?? '') ?></td>
        <td>@<?= e($row['TenDangNhap'] ?? '') ?></td>
        <td><?= e($row['Email'] ?? '') ?></td>
        <td class="center"><?= e($row['SDT'] ?? '') ?></td>
        <td class="center"><?= e(gender_label((string)($row['GioiTinh'] ?? ''))) ?></td>
        <td class="center"><?= e($row['NgaySinh'] ?? '') ?></td>
        <td class="addr"><?= e($row['DiaChi'] ?? '') ?></td>
        <td class="center nowrap"><?= e($row['PhanQuyen'] ?? '') ?></td>
        <td class="center nowrap"><?= e(status_label_kh((string)($row['TrangThaiTK'] ?? ''))) ?></td>
      </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="10" class="center">Không có dữ liệu.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- SUMMARY + SIGN -->
<div class="report-footer">

  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:35%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số khách hàng:</span><br>
            <span class="sum-val" style="font-size:18px; color:#c00;"><?= $stats['total'] ?></span>
          </div>
        </td>
        <td style="width:30%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo giới tính:</div>
          <div class="sum-group">- Nam: <b><?= $stats['gender']['Nam'] ?></b></div>
          <div class="sum-group">- Nữ: <b><?= $stats['gender']['Nu'] ?></b></div>
          <div class="sum-group">- Khác: <b><?= $stats['gender']['Khac'] ?></b></div>
          <div class="sum-group">- Chưa rõ: <b><?= $stats['gender']['Other'] ?></b></div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái tài khoản:</div>
          <div class="sum-group">- Hoạt động:
            <b style="color:green;"><?= $stats['status']['HoatDong'] ?></b>
          </div>
          <div class="sum-group">- Bị khóa:
            <b style="color:red;"><?= $stats['status']['BiKhoa'] ?></b>
          </div>
          <div class="sum-group">- Khác:
            <b><?= $stats['status']['Other'] ?></b>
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
$dompdf->setPaper('A4', 'landscape');   // nhiều cột nên để ngang
$dompdf->render();

/* ===== ĐÁNH SỐ TRANG ===== */
$canvas      = $dompdf->getCanvas();
$metrics     = $dompdf->getFontMetrics();
$font        = $metrics->get_font('DejaVu Sans', 'normal');
$w           = $canvas->get_width();
$h           = $canvas->get_height();

$canvas->page_text(
    $w - 120,
    $h - 20,
    "Trang {PAGE_NUM} / {PAGE_COUNT}",
    $font,
    9,
    [0, 0, 0]
);

$filename = 'Baocaokhachhang_' . date('dmY-His') . '.pdf';
if (ob_get_length()) @ob_end_clean();
$dompdf->stream($filename, ['Attachment' => true]);
exit;
