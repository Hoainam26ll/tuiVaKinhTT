<?php
/* admin/export_khuyenmai_pdf.php — Báo cáo Khuyến mãi (ENUM thuần Việt, chuẩn PDF DreamBag) */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page('quanlykhuyenmai.php', 15);
}

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

date_default_timezone_set('Asia/Ho_Chi_Minh');

/* ===== Company info ===== */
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

/* ===== Issuer (người xuất) ===== */
function fetchIssuer_km(PDO $pdo): array {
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

$issuer = fetchIssuer_km($pdo);

/* ===== Logo -> data URI ===== */
function km_logo_data_uri(array $paths): string {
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

$logoData = km_logo_data_uri([
    __DIR__ . '/../assets/logo.png',
    __DIR__ . '/../images/logo.png',
    __DIR__ . '/../assets/logo.jpg',
    __DIR__ . '/../images/logo_ToanPhuong.jpg',
]);

/* ===== Filters (đồng bộ trang danh sách) ===== */
$keyword = trim($_GET['keyword'] ?? '');
$status  = trim($_GET['status']  ?? '');
$kieu    = trim($_GET['kieu']    ?? '');
$loai    = trim($_GET['loai']    ?? '');

$where = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (km.TenKhuyenMai LIKE ? OR km.MaVoucher LIKE ? OR COALESCE(km.MoTa,'') LIKE ?)";
    $kw = "%{$keyword}%";
    array_push($params, $kw, $kw, $kw);
}
if ($status !== '') {
    $where .= " AND km.TrangThai = ?";
    $params[] = $status;
}
if ($kieu !== '') {
    $where .= " AND km.KieuApDung = ?";
    $params[] = $kieu;
}
if ($loai !== '') {
    $where .= " AND km.Loai = ?";
    $params[] = $loai;
}

/* ===== Data ===== */
$sql = "
    SELECT km.*,
           COALESCE(spc.so_sp, 0) AS SoSP
    FROM khuyenmai km
    LEFT JOIN (
        SELECT MaKhuyenMai, COUNT(*) AS so_sp
        FROM sanpham
        WHERE MaKhuyenMai IS NOT NULL
        GROUP BY MaKhuyenMai
    ) spc ON spc.MaKhuyenMai = km.MaKhuyenMai
    {$where}
    ORDER BY km.MaKhuyenMai DESC
";

$st = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($st, $params, 'Xuất PDF khuyến mãi', 'quanlykhuyenmai.php');
} else {
    $st->execute($params);
}
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ===== Mapping & format helpers ===== */
function money_vn(float|int $n): string {
    return number_format((float)$n, 0, ',', '.') . ' ₫';
}

function fmt_dt(?string $s): string {
    if (!$s) return '—';
    $ts = strtotime($s);
    return $ts ? date('d/m/Y H:i', $ts) : '—';
}

function value_label(array $r): string {
    $loai = (string)($r['Loai'] ?? '');
    $gt   = (float)($r['GiaTri'] ?? 0);
    return match ($loai) {
        'Phan_Tram'        => rtrim(rtrim(number_format($gt, 2, '.', ''), '0'), '.') . ' %',
        'SoTien'           => money_vn($gt),
        'MienPhiVanChuyen' => 'Miễn phí vận chuyển',
        default            => '—',
    };
}

function loai_label(string $t): string {
    return match ($t) {
        'Phan_Tram'        => 'Phần trăm',
        'SoTien'           => 'Số tiền',
        'MienPhiVanChuyen' => 'Miễn phí vận chuyển',
        default            => $t,
    };
}

function kieu_label(string $k): string {
    return match ($k) {
        'TOAN_SHOP'   => 'Toàn shop',
        'PHAM_VI'     => 'Phạm vi',
        'MA_GIAM_GIA' => 'Mã giảm giá',
        default       => $k,
    };
}

function trangthai_label(string $t): string {
    return match ($t) {
        'HoatDong' => 'Hoạt động',
        'TamDung'  => 'Tạm dừng',
        'HetHan'   => 'Hết hạn',
        default    => $t,
    };
}

/* ===== SUMMARY (Thống kê) ===== */
$stats = [
    'total'   => count($rows),
    'status'  => [
        'HoatDong' => 0,
        'TamDung'  => 0,
        'HetHan'   => 0,
    ],
    'loai'    => [
        'Phan_Tram'        => 0,
        'SoTien'           => 0,
        'MienPhiVanChuyen' => 0,
    ],
    'sum_sp'  => 0,
];

foreach ($rows as $r) {
    $stats['sum_sp'] += (int)($r['SoSP'] ?? 0);

    $stt = (string)($r['TrangThai'] ?? '');
    if (isset($stats['status'][$stt])) {
        $stats['status'][$stt]++;
    } else {
        $stats['status'][$stt] = ($stats['status'][$stt] ?? 0) + 1;
    }

    $l = (string)($r['Loai'] ?? '');
    if (isset($stats['loai'][$l])) {
        $stats['loai'][$l]++;
    } else {
        $stats['loai'][$l] = ($stats['loai'][$l] ?? 0) + 1;
    }
}

/* ===== Filters text ===== */
$filterInfo = [];
if ($keyword !== '') $filterInfo[] = 'Từ khóa: "' . e($keyword) . '"';
if ($status  !== '') $filterInfo[] = 'Trạng thái: ' . e(trangthai_label($status));
if ($kieu    !== '') $filterInfo[] = 'Kiểu: ' . e(kieu_label($kieu));
if ($loai    !== '') $filterInfo[] = 'Loại: ' . e(loai_label($loai));

$filterText = $filterInfo ? implode(' • ', $filterInfo) : 'Tất cả khuyến mãi hiện có trong hệ thống tại thời điểm xuất báo cáo.';

/* ===== HTML ===== */
ob_start();
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo khuyến mãi</title>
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
      <div class="line"><b>MÃ BÁO CÁO:</b> KM-<?= date('Ymd-His') ?></div>
      <div class="line"><b>Xuất lúc:</b> <?= date('d/m/Y H:i') ?></div>
      <div class="line"><b>Người xuất:</b> <?= e($issuer['name']) ?></div>
      <?php if (!empty($issuer['role'])): ?>
      <div class="line"><b>Vai trò:</b> <?= e($issuer['role']) ?></div>
      <?php endif; ?>
      <?php if (!empty($issuer['phone'])): ?>
      <div class="line"><b>SĐT:</b> <?= e($issuer['phone']) ?></div>
      <?php endif; ?>
      <div class="line"><b>Tổng:</b> <?= $stats['total'] ?> khuyến mãi</div>
    </td>
  </tr>
</table>

<!-- TIÊU ĐỀ + FILTER -->
<div class="title">BÁO CÁO KHUYẾN MÃI</div>
<div class="filter-info"><b>Phạm vi dữ liệu:</b> <?= $filterText ?></div>

<!-- BẢNG DỮ LIỆU -->
<table class="data">
  <colgroup>
    <col style="width:5%">
    <col style="width:20%">
    <col style="width:24%">
    <col style="width:10%">
    <col style="width:10%">
    <col style="width:10%">
    <col style="width:14%">
    <col style="width:7%">
  </colgroup>
  <thead>
    <tr>
      <th class="center nowrap">STT</th>
      <th>Tên / Mã voucher</th>
      <th>Mô tả & Điều kiện</th>
      <th class="center nowrap">Kiểu</th>
      <th class="center nowrap">Loại</th>
      <th class="center nowrap">Giá trị</th>
      <th>Thời gian áp dụng</th>
      <th class="center nowrap">SP áp</th>
    </tr>
  </thead>
  <tbody>
  <?php if ($rows): ?>
    <?php $i = 1; foreach ($rows as $r): ?>
      <tr>
        <td class="center nowrap"><?= $i++ ?></td>
        <td>
          <div><b><?= e((string)$r['TenKhuyenMai']) ?></b></div>
          <?php if (!empty($r['MaVoucher'])): ?>
            <div class="small">Voucher: <?= e((string)$r['MaVoucher']) ?></div>
          <?php endif; ?>
          <div class="small" style="margin-top:4px;">
            <span class="pill"><?= e(kieu_label((string)$r['KieuApDung'])) ?></span>
            <span class="pill"><?= e(loai_label((string)$r['Loai'])) ?></span>
            <?php if (!empty($r['TrangThai'])): ?>
              <span class="pill"><?= e(trangthai_label((string)$r['TrangThai'])) ?></span>
            <?php endif; ?>
          </div>
        </td>

        <td>
          <?php if (!empty($r['MoTa'])): ?>
            <div class="small muted"><?= nl2br(e((string)$r['MoTa'])) ?></div>
          <?php endif; ?>
          <div class="small" style="margin-top:4px;">
            <?php if ((int)($r['ApDungToanCuaHang'] ?? 0) === 1): ?>
              <span class="pill">Toàn cửa hàng</span>
            <?php endif; ?>
            <?php if ((int)($r['ChoPhepCongDon'] ?? 0) === 1): ?>
              <span class="pill">Cho phép cộng dồn</span>
            <?php endif; ?>
            <?php if ((int)($r['GioiHanTheoKhach'] ?? 0) === 1): ?>
              <span class="pill">Giới hạn theo khách</span>
            <?php endif; ?>
            <?php if (isset($r['DonToiThieu']) && (float)$r['DonToiThieu'] > 0): ?>
              <span class="pill">Đơn tối thiểu: <?= e(money_vn((float)$r['DonToiThieu'])) ?></span>
            <?php endif; ?>
            <?php if (isset($r['GiamToiDa']) && (float)$r['GiamToiDa'] > 0): ?>
              <span class="pill">Giảm tối đa: <?= e(money_vn((float)$r['GiamToiDa'])) ?></span>
            <?php endif; ?>
          </div>
        </td>

        <td class="center nowrap"><?= e(kieu_label((string)$r['KieuApDung'])) ?></td>
        <td class="center nowrap"><?= e(loai_label((string)$r['Loai'])) ?></td>
        <td class="center nowrap"><?= e(value_label($r)) ?></td>
        <td>
          <?= e(fmt_dt($r['NgayBatDau'] ?? null)) ?>
          &nbsp;→&nbsp;
          <?= e(fmt_dt($r['NgayKetThuc'] ?? null)) ?>
        </td>
        <td class="center nowrap"><?= (int)$r['SoSP'] ?></td>
      </tr>
    <?php endforeach; ?>
  <?php else: ?>
    <tr><td colspan="8" class="center">Không có dữ liệu phù hợp.</td></tr>
  <?php endif; ?>
  </tbody>
</table>

<!-- TỔNG HỢP + CHỮ KÝ -->
<div class="report-footer">
  <div class="summary-section">
    <div class="summary-title">Tổng hợp số liệu</div>
    <table class="summary-table">
      <tr>
        <td style="width:30%;">
          <div class="sum-group">
            <span class="sum-label">Tổng số khuyến mãi:</span><br>
            <span class="sum-val" style="font-size:18px; color:#c00;"><?= $stats['total'] ?></span>
          </div>
          <div class="sum-group">
            <span class="sum-label">Tổng số sản phẩm đang áp dụng:</span><br>
            <span class="sum-val"><?= $stats['sum_sp'] ?></span>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo trạng thái:</div>
          <div class="sum-group">
            - Hoạt động:
            <b style="color:green;"><?= $stats['status']['HoatDong'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Tạm dừng:
            <b style="color:#d28b00;"><?= $stats['status']['TamDung'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Hết hạn:
            <b style="color:red;"><?= $stats['status']['HetHan'] ?? 0 ?></b>
          </div>
        </td>
        <td style="width:35%;">
          <div class="sum-label" style="font-weight:bold; margin-bottom:4px;">Theo loại giá trị:</div>
          <div class="sum-group">
            - Phần trăm: <b><?= $stats['loai']['Phan_Tram'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Số tiền: <b><?= $stats['loai']['SoTien'] ?? 0 ?></b>
          </div>
          <div class="sum-group">
            - Miễn phí vận chuyển: <b><?= $stats['loai']['MienPhiVanChuyen'] ?? 0 ?></b>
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
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

/* ===== Đánh số trang ===== */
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

$filename = 'BaoCaoKhuyenMai_' . date('Ymd_His') . '.pdf';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
if (ob_get_length()) {
    @ob_end_clean();
}

$dompdf->stream($filename, ['Attachment' => 1]);
exit;
