<?php
session_start();
require_once '../connect.php';
require_once __DIR__.'/../vendor/autoload.php';
use Dompdf\Dompdf; use Dompdf\Options;

if (!isset($_SESSION['user']) || $_SESSION['user']['PhanQuyen'] === 'KhachHang') {
  http_response_code(403); exit('Forbidden');
}

/* =========================
   CẤU HÌNH HÓA ĐƠN
   ========================= */
$COMPANY = [
  'name'    => 'DreamBag Co., Ltd.',
  'tax_id'  => 'MST: 0312 345 678',
  'addr'    => '123 Nguyễn Trãi, Q.1, TP.HCM',
  'phone'   => 'Hotline: 0909 000 111',
  'email'   => 'Email: support@dreambag.vn',
  'web'     => 'Website: www.dreambag.vn',
];
$VAT_RATE   = 0.08;                      // 8%
$DISCOUNT   = 0;                         // giảm giá hóa đơn (nếu có)
$PAYMENT_TX = 'Phương thức: COD/Online'; // mô tả thanh toán mặc định
$APP_BASE   = rtrim((isset($_SERVER['HTTPS'])?'https':'http').'://'.$_SERVER['HTTP_HOST'].dirname($_SERVER['SCRIPT_NAME']),'/');
$IS_PDF     = (($_GET['mode'] ?? 'pdf') === 'pdf');

/* =========================
   INPUT
   ========================= */
$id   = (int)($_GET['id'] ?? 0);
$mode = ($_GET['mode'] ?? 'pdf'); // 'view' | 'pdf'
if ($id <= 0) { die('Thiếu mã đơn'); }

/* =========================
   DB HELPERS
   ========================= */
if (!$pdo instanceof PDO) { die('Không thể kết nối CSDL'); }

function hasColumn(PDO $pdo, string $table, string $col): bool {
  static $cache = [];
  $key = $table.'|'.$col;
  if (isset($cache[$key])) return $cache[$key];
  $s = $pdo->prepare("SELECT COUNT(*) c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
  $s->execute([$table, $col]);
  $cache[$key] = (bool)$s->fetchColumn();
  return $cache[$key];
}

/* =========================
   DATA — HEADER
   ========================= */
$kh_has_addr   = hasColumn($pdo, 'khachhang', 'DiaChi');
$dh_has_note   = hasColumn($pdo, 'donhang', 'GhiChu');
$dh_has_paym   = hasColumn($pdo, 'donhang', 'PhuongThucThanhToan');
$dh_has_txid   = hasColumn($pdo, 'donhang', 'MaGiaoDich');
$dh_has_shipad = hasColumn($pdo, 'donhang', 'DiaChiGiaoHang');

$selects = [
  "dh.MaDonHang","dh.NgayMuaHang","dh.TongTien","dh.TrangThai","dh.TrangThaiGiaoHang",
  "kh.HoVaTen","kh.SDT"
];
if ($kh_has_addr)   $selects[] = "kh.DiaChi AS KhachDiaChi";
if ($dh_has_note)   $selects[] = "dh.GhiChu";
if ($dh_has_paym)   $selects[] = "dh.PhuongThucThanhToan";
if ($dh_has_txid)   $selects[] = "dh.MaGiaoDich";
if ($dh_has_shipad) $selects[] = "dh.DiaChiGiaoHang";

$infoSql = "SELECT ".implode(',', $selects)."
            FROM donhang dh
            LEFT JOIN khachhang kh ON kh.MaKhachHang=dh.MaKhachHang
            WHERE dh.MaDonHang=?";
$st = $pdo->prepare($infoSql); $st->execute([$id]);
$hdr = $st->fetch(PDO::FETCH_ASSOC);
if (!$hdr) { die('Không tìm thấy đơn'); }

/* =========================
   DATA — ITEMS
   ========================= */
$rowsSql = "SELECT cthd.SoLuong, cthd.DonGia, sp.TenSanPham, sp.MaSanPham, ncc.TenNhaCungCap
            FROM chitiethoadon cthd
            JOIN sanpham sp ON sp.MaSanPham=cthd.MaSanPham
            LEFT JOIN nhacungcap ncc ON ncc.MaNhaCungCap=sp.MaNhaCungCap
            WHERE cthd.MaDonHang=?
            ORDER BY cthd.MaChiTietHoaDon";
$st2 = $pdo->prepare($rowsSql); $st2->execute([$id]); $items = $st2->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   ẢNH: data URI helper
   ========================= */
function data_uri_from_candidates(array $paths): string {
  foreach ($paths as $p) {
    if (is_file($p)) {
      $mime = function_exists('mime_content_type') ? mime_content_type($p) : null;
      if (!$mime) {
        $ext = strtolower(pathinfo($p, PATHINFO_EXTENSION));
        $mime = match($ext){
          'jpg','jpeg' => 'image/jpeg',
          'png'        => 'image/png',
          'gif'        => 'image/gif',
          'svg'        => 'image/svg+xml',
          default      => 'image/png'
        };
      }
      if ($mime === 'image/webp') continue; // dompdf cũ hay kén webp
      $bin = @file_get_contents($p);
      if ($bin !== false) return "data:$mime;base64,".base64_encode($bin);
    }
  }
  return '';
}

$logoData = data_uri_from_candidates([
  __DIR__.'/../assets/logo.png',
  __DIR__.'/../assets/logo.jpg',
  __DIR__.'/../images/logo.png',
  __DIR__.'/../images/logo.jpg',
  __DIR__.'/../images/logo_ToanPhuong.jpg',
]);

$signData = data_uri_from_candidates([
  __DIR__.'/../assets/seller-signature.png',
  __DIR__.'/../assets/seller-signature.jpg',
  __DIR__.'/../images/seller-signature.png',
  __DIR__.'/../images/seller-signature.jpg',
]);

/* =========================
   TÍNH TOÁN
   ========================= */
function money_vn($n){ return number_format((float)$n, 0, ',', '.') . '₫'; }
$subtotal = 0;
foreach($items as $it) $subtotal += ((float)$it['DonGia'] * (int)$it['SoLuong']);
$discount = (float)$DISCOUNT;
$vat      = ($subtotal - $discount) * (float)$VAT_RATE;
$grand    = $subtotal - $discount + $vat;

/* =========================
   NGƯỜI XUẤT (HoVaTen): ưu tiên session → nhanvien.HoVaTen
   ========================= */
function fetchIssuer(PDO $pdo): array {
  $issuer = [
    'name'  => trim($_SESSION['user']['HoVaTen'] ?? ''),
    'role'  => $_SESSION['user']['PhanQuyen'] ?? '',
    'phone' => trim($_SESSION['user']['SDT'] ?? ''),
    'code'  => '' // MaNhanVien nếu có
  ];
  $uid = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);

  // Nếu chưa có HoVaTen trong session → lấy từ bảng nhanvien theo MaTaiKhoan
  if (($issuer['name'] === '' || $issuer['name'] === null) && $uid > 0) {
    $sql = "SELECT HoVaTen, SDT, MaNhanVien FROM nhanvien WHERE MaTaiKhoan = ? LIMIT 1";
    $s = $pdo->prepare($sql);
    $s->execute([$uid]);
    if ($nv = $s->fetch(PDO::FETCH_ASSOC)) {
      if (!empty($nv['HoVaTen'])) $issuer['name']  = $nv['HoVaTen'];
      if (!$issuer['phone'] && !empty($nv['SDT'])) $issuer['phone'] = $nv['SDT'];
      if (!empty($nv['MaNhanVien']))               $issuer['code']  = $nv['MaNhanVien'];
    }
  }

  if ($issuer['name'] === '' || $issuer['name'] === null) {
    $issuer['name'] = 'Nhân viên bán hàng';
  }
  return $issuer;
}

$issuer_arr   = fetchIssuer($pdo);
$issuer_name  = $issuer_arr['name'];            // <-- luôn là HoVaTen
$issuer_role  = $_SESSION['user']['PhanQuyen'] ?? 'NhanVien';
$issuer_phone = $issuer_arr['phone'];
$issuer_code  = $issuer_arr['code'];
$issuer_when  = date('Y-m-d H:i:s');            // Ngày xuất
$approver     = '';                              // tuỳ workflow duyệt

/* =========================
   ĐƯỜNG DẪN XÁC THỰC/QR
   ========================= */
$verify_url = $APP_BASE . "/hoadon_xem.php?id=" . $id;

/* =========================
   HTML TEMPLATE (dùng chung)
   ========================= */
ob_start(); ?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
  @page { margin: 24px 24px 40px 24px; }
  body{font-family: DejaVu Sans, Arial, sans-serif; font-size:12px; color:#222;}
  .row{display:flex;flex-wrap:nowrap}
  .col{flex:1}
  .text-right{text-align:right}
  .text-center{text-align:center}
  .small{font-size:11px;color:#555}
  .muted{color:#666}
  .mb-1{margin-bottom:6px}.mb-2{margin-bottom:10px}.mb-3{margin-bottom:14px}.mb-4{margin-bottom:18px}
  .fw-600{font-weight:600}
  .badge{display:inline-block;border:1px solid #bbb;border-radius:4px;padding:2px 6px;font-size:10px;color:#444}
  .header { border-bottom:2px solid #111; padding-bottom:8px; margin-bottom:12px; }
  .brand-left { width:55%; }
  .inv-right { width:45%; text-align:right; }
  .table{width:100%; border-collapse:collapse; }
  .table th{background:#f2f2f2; border:1px solid #ddd; padding:8px; font-weight:600}
  .table td{border:1px solid #ddd; padding:7px;}
  .totals td{padding:6px}
  .w-30{width:30px}.w-90{width:90px}.w-70{width:70px}.w-110{width:110px}
  .sign-box{height:100px;border:1px dashed #bbb;border-radius:6px;display:flex;align-items:center;justify-content:center}
  .footer-note{font-size:10px;color:#666;margin-top:8px}
  .footer{position: fixed;bottom: -5px;left: 0;right: 0;text-align:center;font-size:10px;color:#777;}
  .page:after { content: counter(page) " / " counter(pages); }

  /* Thanh công cụ cho chế độ view */
  .toolbar{display:<?= $IS_PDF? 'none':'flex' ?>;gap:8px;align-items:center;justify-content:flex-end;background:#fff;border:1px solid #e5e5e5;border-radius:8px;padding:8px;margin-bottom:12px;}
  .btn{display:inline-block;padding:8px 12px;border:1px solid #e5e5e5;border-radius:6px;text-decoration:none;color:#111;background:#f8f8f8}
  .btn:hover{background:#f0f0f0}

  .pill{display:inline-block;background:#f7f7f7;border:1px solid #e3e3e3;border-radius:999px;padding:3px 8px;font-size:10px;color:#333}
  .qrbox{border:1px dashed #ccc;border-radius:6px;padding:10px;text-align:center}
  .muted-link{color:#444;text-decoration:none;border-bottom:1px dotted #aaa}

  /* Không in toolbar khi print HTML */
  @media print { .toolbar{display:none!important;} }
</style>
</head>
<body>

<?php if ($mode === 'view'): ?>
  <div class="toolbar">
    <a class="btn" href="?mode=pdf&id=<?= (int)$hdr['MaDonHang'] ?>" target="_blank" rel="noopener">Tải/ Xem PDF</a>
    <button class="btn" onclick="window.print()">In trang này</button>
  </div>
<?php endif; ?>

<!-- HEADER -->
<div class="row header">
  <div class="brand-left">
    <div class="row" style="gap:12px; align-items:center;">
      <div style="width:160px;">
        <?php if ($logoData): ?>
          <img src="<?= $logoData ?>" style="max-width:160px; max-height:70px;">
        <?php else: ?>
          <div class="small muted">[Chưa tìm thấy logo – đặt /assets/logo.png hoặc /images/logo.jpg]</div>
        <?php endif; ?>
      </div>
      <div class="col">
        <div class="fw-600" style="font-size:16px;"><?= htmlspecialchars($COMPANY['name']) ?></div>
        <div class="small"><?= htmlspecialchars($COMPANY['addr']) ?></div>
        <div class="small"><?= htmlspecialchars($COMPANY['phone']) ?> | <?= htmlspecialchars($COMPANY['email']) ?></div>
        <div class="small"><?= htmlspecialchars($COMPANY['web']) ?> | <?= htmlspecialchars($COMPANY['tax_id']) ?></div>
      </div>
    </div>
  </div>
  <div class="inv-right">
    <div style="font-size:22px; font-weight:700;">HÓA ĐƠN BÁN HÀNG</div>
    <div class="small">Số: <span class="badge">INV-<?= (int)$hdr['MaDonHang'] ?></span></div>
    <div class="small">Ngày lập đơn: <?= htmlspecialchars($hdr['NgayMuaHang']) ?></div>
    <div class="small">Ngày xuất hóa đơn: <span class="pill"><?= htmlspecialchars($issuer_when) ?></span></div>
    <div class="small">
      <?php if (!empty($hdr['PhuongThucThanhToan'])): ?>
        Phương thức: <?= htmlspecialchars($hdr['PhuongThucThanhToan']) ?>
      <?php else: ?>
        <?= htmlspecialchars($PAYMENT_TX) ?>
      <?php endif; ?>
      <?php if (!empty($hdr['MaGiaoDich'])): ?>
        &nbsp;|&nbsp; Mã GD: <span class="pill"><?= htmlspecialchars($hdr['MaGiaoDich']) ?></span>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- INFO -->
<div class="row mb-3" style="gap:16px;">
  <div class="col" style="border:1px solid #e5e5e5; border-radius:6px; padding:8px;">
    <div class="fw-600 mb-1">Thông tin người mua</div>
    <div>Họ tên: <?= htmlspecialchars($hdr['HoVaTen'] ?? 'Khách vãng lai') ?></div>
    <div>Điện thoại: <?= htmlspecialchars($hdr['SDT'] ?? '-') ?></div>
    <div>Địa chỉ: <?= htmlspecialchars($hdr['KhachDiaChi'] ?? '-') ?></div>
    <?php if (!empty($hdr['DiaChiGiaoHang'])): ?>
      <div>Đ/c giao hàng: <?= htmlspecialchars($hdr['DiaChiGiaoHang']) ?></div>
    <?php endif; ?>
  </div>
  <div class="col" style="border:1px solid #e5e5e5; border-radius:6px; padding:8px;">
    <div class="fw-600 mb-1">Thông tin đơn</div>
    <div>Mã đơn: <span class="fw-600">#<?= (int)$hdr['MaDonHang'] ?></span></div>
    <div>Trạng thái: <?= htmlspecialchars($hdr['TrangThai']) ?> / <?= htmlspecialchars($hdr['TrangThaiGiaoHang']) ?></div>
    <div>Ghi chú: <?= htmlspecialchars($hdr['GhiChu'] ?? '—') ?></div>
  </div>
</div>

<!-- ITEMS -->
<table class="table">
  <thead>
    <tr>
      <th class="w-30">#</th>
      <th>Sản phẩm</th>
      <th>Nhà cung cấp</th>
      <th class="w-90 text-right">Đơn giá</th>
      <th class="w-70 text-right">SL</th>
      <th class="w-110 text-right">Thành tiền</th>
    </tr>
  </thead>
  <tbody>
  <?php $i=1; foreach($items as $it): $tt=(float)$it['DonGia']*(int)$it['SoLuong']; ?>
    <tr>
      <td class="text-center"><?= $i++ ?></td>
      <td>
        <div class="fw-600"><?= htmlspecialchars($it['TenSanPham']) ?></div>
        <div class="small muted">Mã SP: <?= (int)$it['MaSanPham'] ?></div>
      </td>
      <td><?= htmlspecialchars($it['TenNhaCungCap'] ?? '-') ?></td>
      <td class="text-right"><?= money_vn($it['DonGia']) ?></td>
      <td class="text-right"><?= (int)$it['SoLuong'] ?></td>
      <td class="text-right"><?= money_vn($tt) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<!-- TOTALS -->
<table class="totals" style="width:100%; margin-top:8px;">
  <tr>
    <td style="width:60%; vertical-align:top;">
      <div class="qrbox">
        <div class="small mb-1"><b>Xác thực hóa đơn</b></div>
        <div class="small">Truy cập: <a class="muted-link" href="<?= htmlspecialchars($verify_url) ?>"><?= htmlspecialchars($verify_url) ?></a></div>
        <div class="small muted">* Gắn QR thực tế nếu cần (vd: lưu ảnh QR vào /images/qr/inv_<?= (int)$hdr['MaDonHang'] ?>.png)</div>
      </div>
      <div class="small muted" style="margin-top:8px;">
        Điều khoản: Hóa đơn có giá trị trong 30 ngày. Hàng đổi trả trong 7 ngày (nguyên tem, chưa sử dụng).
      </div>
    </td>
    <td style="width:40%;">
      <table style="width:100%; border-collapse:collapse;">
        <tr>
          <td class="text-right" style="padding:6px; border-bottom:1px solid #eee;">Tạm tính</td>
          <td class="text-right" style="padding:6px; border-bottom:1px solid #eee;"><?= money_vn($subtotal) ?></td>
        </tr>
        <tr>
          <td class="text-right" style="padding:6px; border-bottom:1px solid #eee;">Giảm giá</td>
          <td class="text-right" style="padding:6px; border-bottom:1px solid #eee;"><?= money_vn($discount) ?></td>
        </tr>
        <tr>
          <td class="text-right" style="padding:6px; border-bottom:1px solid #eee;">VAT (<?= (int)($VAT_RATE*100) ?>%)</td>
          <td class="text-right" style="padding:6px; border-bottom:1px solid #eee;"><?= money_vn($vat) ?></td>
        </tr>
        <tr>
          <td class="text-right fw-600" style="padding:6px; border-top:2px solid #111;">Tổng thanh toán</td>
          <td class="text-right fw-600" style="padding:6px; border-top:2px solid #111;"><?= money_vn($grand) ?></td>
        </tr>
      </table>
    </td>
  </tr>
</table>

<!-- SIGNATURES -->
<div class="row" style="gap:20px; margin-top:24px;">
  <div class="col">
    <div class="fw-600 mb-1 text-center">Người xuất hóa đơn</div>
    <div class="sign-box">
      <?php if ($signData): ?>
        <img src="<?= $signData ?>" style="max-height:90px; max-width:100%;">
      <?php else: ?>
        <span class="small muted">Ký & ghi rõ họ tên</span>
      <?php endif; ?>
    </div>
    <div class="small text-center mt-1">
      <?= htmlspecialchars($issuer_name) ?> <?= $issuer_code? ' • Mã NV: '.htmlspecialchars($issuer_code):'' ?> (<?= htmlspecialchars($issuer_role) ?>)
      <?= $issuer_phone? ' • '.htmlspecialchars($issuer_phone):'' ?>
    </div>
  </div>
  <div class="col">
    <div class="fw-600 mb-1 text-center">Người duyệt</div>
    <div class="sign-box"><span class="small muted"><?= $approver ? 'Ký & ghi rõ họ tên' : 'Chưa phân công' ?></span></div>
    <div class="small text-center mt-1"><?= htmlspecialchars($approver ?: '—') ?></div>
  </div>
  <div class="col">
    <div class="fw-600 mb-1 text-center">Người mua hàng</div>
    <div class="sign-box"><span class="small muted">Ký và ghi rõ họ tên</span></div>
    <div class="small text-center mt-1"><?= htmlspecialchars($hdr['HoVaTen'] ?? 'Khách hàng') ?></div>
  </div>
</div>

<div class="footer-note">
  * Hóa đơn được tạo điện tử từ hệ thống DreamBag; nếu có sai lệch vui lòng liên hệ <?= htmlspecialchars($COMPANY['email']) ?>.
</div>

<div class="footer"><span class="page"></span></div>
</body>
</html>
<?php
$html = ob_get_clean();

/* =========================
   RENDER
   ========================= */
if ($mode === 'view') {
  header('Content-Type: text/html; charset=UTF-8');
  echo $html;
  exit;
}

// PDF (mặc định)
$opt = new Options();
$opt->set('isHtml5ParserEnabled', true);
$opt->set('isRemoteEnabled', true);
$opt->setChroot(realpath(__DIR__.'/..'));
$dompdf = new Dompdf($opt);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream('invoice_'.$id.'.pdf', ['Attachment'=>false]);

include('sidebar.php');