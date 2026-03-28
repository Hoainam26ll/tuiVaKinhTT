<?php
/* admin/xuat_taikhoan_pdf.php
 * BÁO CÁO TÀI KHOẢN — có TỔNG HỢP SỐ LIỆU + CHỮ KÝ + ĐÁNH SỐ TRANG
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';    // đã: session_start, connect.php, batloisql, CSRF
require_admin($pdo);                   // chỉ Quản trị viên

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
            $issuer['name']  = $r['HoVaTen'] ?: 'Nhân viên';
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

function role_label(string $r): string {
    return [
        'KhachHang'   => 'Khách hàng',
        'NhanVien'    => 'Nhân viên',
        'QuanTriVien' => 'Quản trị viên',
    ][$r] ?? $r;
}

function status_label(string $s): string {
    return [
        'HoatDong' => 'Hoạt động',
        'BiKhoa'   => 'Bị khóa',
    ][$s] ?? $s;
}

/* ===== Issuer + Logo ===== */
$issuer   = fetchIssuer($pdo);
$logoData = data_uri_from_candidates([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== INPUT FILTERS ===== */
$keyword    = trim((string)($_GET['keyword'] ?? ''));
$roleRaw    = trim((string)($_GET['role']    ?? ''));
$statusRaw  = trim((string)($_GET['status']  ?? ''));

$allowedRoles  = ['KhachHang','NhanVien','QuanTriVien'];
$roleFilter    = in_array($roleRaw, $allowedRoles, true) ? $roleRaw : '';

$allowedStatus = ['HoatDong','BiKhoa'];
$statusFilter  = in_array($statusRaw, $allowedStatus, true) ? $statusRaw : '';

/* ===== WHERE ===== */
$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (tk.TenDangNhap LIKE ? OR tk.Email LIKE ?)";
    $kw = "%{$keyword}%";
    $params[] = $kw;
    $params[] = $kw;
}
if ($roleFilter !== '') {
    $where .= " AND tk.PhanQuyen = ?";
    $params[] = $roleFilter;
}
if ($statusFilter !== '') {
    $where .= " AND tk.TrangThai = ?";
    $params[] = $statusFilter;
}

/* ===== QUERY ===== */
$sql = "
SELECT
    tk.MaTaiKhoan,
    tk.TenDangNhap,
    tk.Email,
    tk.PhanQuyen,
    tk.TrangThai,
    nv.HoVaTen AS TenNhanVien,
    kh.HoVaTen AS TenKhachHang
FROM taikhoan tk
LEFT JOIN nhanvien  nv ON nv.MaTaiKhoan = tk.MaTaiKhoan
LEFT JOIN khachhang kh ON kh.MaTaiKhoan = tk.MaTaiKhoan
{$where}
ORDER BY tk.MaTaiKhoan DESC
";

$stmt = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stmt, $params, 'Xuất PDF tài khoản', 'quanlytaikhoan.php');
} else {
    $stmt->execute($params);
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ========================================================
   TÍNH TOÁN THỐNG KÊ
   ======================================================== */
$stats = [
    'total'  => count($rows),
    'roles'  => [
        'QuanTriVien' => 0,
        'NhanVien'    => 0,
        'KhachHang'   => 0,
    ],
    'status' => [
        'HoatDong' => 0,
        'BiKhoa'   => 0,
    ],
];

foreach ($rows as $row) {
    $r = $row['PhanQuyen'];
    if (isset($stats['roles'][$r])) {
        $stats['roles'][$r]++;
    } else {
        $stats['roles'][$r] = ($stats['roles'][$r] ?? 0) + 1;
    }

    $s = $row['TrangThai'];
    if (isset($stats['status'][$s])) {
        $stats['status'][$s]++;
    } else {
        $stats['status'][$s] = ($stats['status'][$s] ?? 0) + 1;
    }
}

/* ===== SUMMARY FILTER TEXT ===== */
$filterInfo = [];
if ($keyword !== '') {
    $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
}
if ($roleFilter !== '') {
    $filterInfo[] = 'Quyền: ' . e(role_label($roleFilter));
}
if ($statusFilter !== '') {
    $filterInfo[] = 'Trạng thái: ' . e(status_label($statusFilter));
}
$filterText = $filterInfo ? implode(' • ', $filterInfo) : 'Tất cả';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo tài khoản</title>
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
      <div class="line"><b>MÃ BÁO CÁO:</b> TK-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <div class="line"><b>Tổng số:</b> <?= $stats['total'] ?> bản ghi</div>
    </td>
  </tr>
</table>

<div class="title" style="margin-bottom: 10px;">BÁO CÁO TÀI KHOẢN HỆ THỐNG</div>

<div class="filter-info" style="margin-bottom:5px;">
  <i>(Điều kiện lọc: <?= e($filterText) ?>)</i>
</div>

<table class="data">
  <thead>
    <tr>
      <th class="center nowrap" style="width:40px;">STT</th>
      <th style="width:200px;">Tài khoản</th>
      <th>Họ tên</th>
      <th class="center nowrap" style="width:110px;">Quyền</th>
      <th class="center nowrap" style="width:90px;">Trạng thái</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php $i = 1; foreach ($rows as $r):
        $fullName = $r['TenNhanVien'] ?: ($r['TenKhachHang'] ?: '');
    ?>
    <tr>
      <td class="center nowrap"><?= $i++ ?></td>
      <td>
        <div style="font-weight:bold; color:#0056b3;"><?= e((string)$r['TenDangNhap']) ?></div>
        <div class="small" style="color:#555;">✉ <?= e((string)$r['Email']) ?></div>
      </td>
      <td>
        <?php if ($fullName !== ''): ?>
          <?= e($fullName) ?>
        <?php else: ?>
          <span style="color:#999;">—</span>
        <?php endif; ?>
      </td>
      <td class="center nowrap"><?= e(role_label((string)$r['PhanQuyen'])) ?></td>
      <td class="center nowrap">
        <?php if ($r['TrangThai'] === 'HoatDong'): ?>
          <span style="color:green;">Hoạt động</span>
        <?php else: ?>
          <span style="color:red;">Bị khóa</span>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="5" class="center">Không tìm thấy dữ liệu phù hợp.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- GOM TỔNG HỢP + CHỮ KÝ VÀO 1 KHỐI ĐỂ HẠN CHẾ GÃY TRANG -->
<div class="report-footer">
  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:25%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số tài khoản:</span><br>
            <span class="sum-val" style="font-size:18px; color:#c00;"><?= $stats['total'] ?></span>
          </div>
        </td>
        <td style="width:40%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo vai trò:</div>
          <div class="sum-group">
            - Quản trị viên: <b><?= $stats['roles']['QuanTriVien'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Nhân viên: <b><?= $stats['roles']['NhanVien'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Khách hàng: <b><?= $stats['roles']['KhachHang'] ?? 0 ?></b>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái:</div>
          <div class="sum-group">
            - Hoạt động: <b style="color:green;"><?= $stats['status']['HoatDong'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Bị khóa: <b style="color:red;"><?= $stats['status']['BiKhoa'] ?? 0 ?></b>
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
    $w - 120,          // cách lề phải
    $h - 20,           // cách lề dưới
    "Trang {PAGE_NUM} / {PAGE_COUNT}",
    $font,
    9,
    [0, 0, 0]
);

$filename = 'BaoCaoTaiKhoan_' . date('dmY-His') . '.pdf';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
if (ob_get_length()) {
    @ob_end_clean();
}
$dompdf->stream($filename, ['Attachment' => 1]); // 1 = Tải xuống, 0 = Xem trên trình duyệt
exit;
