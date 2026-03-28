<?php
// + Phân quyền nút đúng nghiệp vụ
session_start();
require_once __DIR__.'/connect.php';

if (!$pdo instanceof PDO) { http_response_code(500); die('Không thể kết nối CSDL'); }

/* ==== Helpers ==== */
function money_vn($n){ return number_format((float)$n, 0, ',', '.').'₫'; }
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function role(){ return $_SESSION['user']['PhanQuyen'] ?? 'KhachHang'; }
function currentTaiKhoanId(){ return (int)($_SESSION['user']['MaTaiKhoan'] ?? 0); }

/* ==== Input ==== */
$maDonHang = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($maDonHang <= 0) { http_response_code(400); die('Không có mã đơn hàng hợp lệ!'); }

/* ==== Lấy đơn + khách ==== */
$sqlOrder = "
  SELECT dh.MaDonHang, dh.MaKhachHang, dh.NgayMuaHang, dh.TrangThai, dh.TrangThaiGiaoHang,
         dh.TongTien,
         kh.HoVaTen, kh.DiaChi, kh.SDT, kh.Email
  FROM donhang dh
  LEFT JOIN khachhang kh ON kh.MaKhachHang = dh.MaKhachHang
  WHERE dh.MaDonHang = ?
  LIMIT 1
";
$st = $pdo->prepare($sqlOrder);
$st->execute([$maDonHang]);
$donHang = $st->fetch(PDO::FETCH_ASSOC);
if (!$donHang) { http_response_code(404); die('Không tìm thấy đơn hàng.'); }

/* ==== Lấy chi tiết ==== */
$sqlItems = "
  SELECT ct.MaSanPham, ct.SoLuong, ct.DonGia, ct.ThanhTien, sp.TenSanPham
  FROM chitiethoadon ct
  JOIN sanpham sp ON sp.MaSanPham = ct.MaSanPham
  WHERE ct.MaDonHang = ?
  ORDER BY ct.MaChiTietHoaDon ASC
";
$st2 = $pdo->prepare($sqlItems);
$st2->execute([$maDonHang]);
$items = $st2->fetchAll(PDO::FETCH_ASSOC);

/* ==== Tổng tiền & fallback ==== */
$subTotal = 0; foreach ($items as $it) { $subTotal += (float)$it['ThanhTien']; }
$tongCong = (float)($donHang['TongTien'] ?? 0);
if ($tongCong <= 0) { $tongCong = $subTotal; } // theo logic hiện tại

/* ==== Tính chủ đơn (map MaTaiKhoan -> MaKhachHang) ==== */
$isOwner = false;
if (currentTaiKhoanId() > 0 && !empty($donHang['MaKhachHang'])) {
  $q = $pdo->prepare("SELECT MaKhachHang FROM khachhang WHERE MaTaiKhoan = ? LIMIT 1");
  $q->execute([currentTaiKhoanId()]);
  $khOfUser = $q->fetch(PDO::FETCH_ASSOC);
  $isOwner = $khOfUser && ((int)$khOfUser['MaKhachHang'] === (int)$donHang['MaKhachHang']);
}

/* ==== Phân quyền ==== */
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$ROLE = role();

function can($action, $role, $isOwner){
  switch ($action) {
    case 'view':              return $role === 'KhachHang' ? $isOwner : true;
    case 'print':             return true;
    // KH quyền yêu cầu
    case 'rma_request':       return $role === 'KhachHang' && $isOwner;
    case 'warranty_request':  return $role === 'KhachHang' && $isOwner;
    // Nội bộ tạo phiếu
    case 'rma_create':        return in_array($role, ['NhanVien','QuanTriVien'], true);
    case 'warranty_create':   return in_array($role, ['NhanVien','QuanTriVien'], true);
    // Admin tác vụ rủi ro
    case 'order_refund':      return $role === 'QuanTriVien';
    case 'order_cancel':      return $role === 'QuanTriVien';
    default:                  return false;
  }
}
if (!can('view', $ROLE, $isOwner)) { http_response_code(403); die('Bạn không có quyền xem hóa đơn này.'); }
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Hóa Đơn #<?= $maDonHang ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    :root { --receipt-width: 360px; }  body { background:#f7f7f7; }
    @media print { body * { visibility: hidden; } .print-scope, .print-scope * { visibility: visible; } .print-scope { position:absolute; left:0; top:0; width:100%; } .page-actions{ display:none!important; } }
    .receipt { max-width:var(--receipt-width); margin:20px auto; padding:18px; background:#fff; border:1px solid #e5e5e5; border-radius:10px; font:13px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif; color:#222; }
    .brand-line{ display:flex; align-items:center; gap:10px; }
    .logo{ width:38px; height:38px; object-fit:cover; border-radius:6px; }
    .brand{ font-weight:700; font-size:14px; line-height:1.2; }
    .mini{ font-size:12px; color:#666; }
    .title{ text-align:center; font-weight:700; margin:8px 0 10px; }
    hr{ margin:10px 0; border-top:1px dashed #999; opacity:1; }
    table.items{ width:100%; } table.items th, table.items td{ padding:4px 0; vertical-align:top; }
    table.items th{ font-weight:600; border-bottom:1px dashed #ccc; }
    .qty,.price,.total{ text-align:right; white-space:nowrap; }
    .totals .row{ display:flex; justify-content:space-between; margin:4px 0; }
    .totals .label{ color:#555; } .totals .value{ font-weight:700; }
    .receipt.a5{ max-width:100%; border:none; padding:24px; font-size:14px; }
    .receipt.a5 .title{ font-size:18px; } .receipt.a5 table.items th,.receipt.a5 table.items td{ padding:6px 0; }
    .page-actions{ max-width:980px; margin:16px auto 0; padding:0 12px 8px; display:grid; grid-template-columns:repeat(auto-fill, minmax(180px,1fr)); gap:8px; }
    /* ===== Unify buttons in .page-actions ===== */
.page-actions .btn,
.page-actions button,
.page-actions a.btn,
.page-actions form .btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;                 /* khoảng giữa icon & text */
  height: 42px;             /* cùng chiều cao */
  padding: 0 14px;          /* cùng padding ngang */
  border-radius: 10px;      /* cùng bo góc */
  font-weight: 600;         /* cùng độ dày chữ */
  letter-spacing: .2px;     /* khoảng chữ nhẹ */
  line-height: 1;           /* tránh “đội” chiều cao */
  white-space: nowrap;      /* không xuống dòng giữa chừng */
}

/* Icon kích thước & canh chuẩn */
.page-actions .btn .bi {
  font-size: 16px;
  margin-top: -1px;         /* căn giữa quang học với chữ */
}

/* Chiều rộng tối thiểu để nhìn cân đối trên desktop */
@media (min-width: 576px) {
  .page-actions .btn,
  .page-actions button,
  .page-actions a.btn,
  .page-actions form .btn {
    min-width: 190px;
  }
}

/* Mobile: mỗi nút 100% hàng để dễ bấm */
@media (max-width: 575.98px) {
  .page-actions {
    grid-template-columns: 1fr !important;
  }
  .page-actions .btn,
  .page-actions button,
  .page-actions a.btn,
  .page-actions form .btn {
    width: 100%;
    min-width: 0;
  }
}

/* (Tuỳ chọn) hiệu ứng hover thống nhất nhẹ nhàng */
.page-actions .btn:hover {
  transform: translateY(-1px);
}
.page-actions .btn:active {
  transform: translateY(0);
}

  </style>
</head>
<body>

  <?php require_once __DIR__.'/includes/header.php'; ?>
  <!-- PHẠM VI IN -->
  <div class="print-scope">
    <div id="receipt" class="receipt">
      <div class="brand-line">
        <img src="/tuivakinhtt/images/logo_ToanPhuong.jpg" class="logo" alt="Logo">
        <div class="brand">
          Công ty TNHH TM & DV Kỹ Thuật Toàn Phương<br>
          <span class="mini">DreamBag • 1900 0000 • support@dreambag.vn</span>
        </div>
      </div>

      <div class="title">HÓA ĐƠN BÁN HÀNG</div>

      <div class="mini">
        <div><strong>Mã đơn:</strong> #<?= $maDonHang ?></div>
        <div><strong>Ngày đặt:</strong> <?= $donHang['NgayMuaHang'] ? date('d/m/Y H:i', strtotime($donHang['NgayMuaHang'])) : '—' ?></div>
        <div><strong>Trạng thái:</strong> <?= h($donHang['TrangThai'] ?? '—') ?> · <?= h($donHang['TrangThaiGiaoHang'] ?? '—') ?></div>
      </div>

      <hr>

      <div class="mini">
        <div><strong>Khách hàng:</strong> <?= h($donHang['HoVaTen'] ?? 'Khách vãng lai') ?></div>
        <div><strong>Địa chỉ:</strong> <?= h($donHang['DiaChi'] ?? '—') ?></div>
        <div><strong>Liên hệ:</strong> <?= h($donHang['SDT'] ?? '—') ?> · <?= h($donHang['Email'] ?? '—') ?></div>
      </div>

      <hr>

      <table class="items">
        <thead>
          <tr>
            <th style="width:50%">Sản phẩm</th>
            <th class="qty" style="width:10%">SL</th>
            <th class="price" style="width:20%">Đơn giá</th>
            <th class="total" style="width:20%">Thành tiền</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($items): foreach ($items as $row): ?>
            <tr>
              <td><?= h($row['TenSanPham']) ?></td>
              <td class="qty"><?= (int)$row['SoLuong'] ?></td>
              <td class="price"><?= money_vn($row['DonGia']) ?></td>
              <td class="total"><?= money_vn($row['ThanhTien']) ?></td>
            </tr>
          <?php endforeach; else: ?>
            <tr><td colspan="4" class="text-center text-muted">Chưa có dòng hàng.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <hr>

      <div class="totals">
        <div class="row"><div class="label">Tạm tính</div><div class="value"><?= money_vn($subTotal) ?></div></div>
        <div class="row"><div class="label">Tổng cộng</div><div class="value"><?= money_vn($tongCong) ?></div></div>
      </div>

      <div class="text-center mini mt-2">Cảm ơn Quý khách đã mua sắm tại DreamBag!</div>
    </div>
  </div>
            <div class="page-actions">
    <a class="btn btn-secondary" href="lichsumuahang.php">
    <i class="bi bi-arrow-left"></i> Quay lại 
  </a>

    <?php if (can('print',$ROLE,$isOwner)): ?>
      <button class="btn btn-primary" onclick="printK80()"><i class="bi bi-printer"></i> In hóa đơn (K80)</button>
      <button class="btn btn-outline-primary" onclick="printA5()"><i class="bi bi-file-earmark"></i> In A5 / PDF</button>
    <?php endif; ?>

    <?php if (can('rma_create',$ROLE,$isOwner)): ?>
      <form method="post" action="doitra_tao_phieu.php" class="d-inline">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <input type="hidden" name="order" value="<?= (int)$maDonHang ?>">
        <button class="btn btn-outline-warning"><i class="bi bi-arrow-repeat"></i> Tạo phiếu Đổi/Trả</button>
      </form>
    <?php endif; ?>

    <?php if (can('warranty_create',$ROLE,$isOwner)): ?>
      <form method="post" action="baohanh_tao_phieu.php" class="d-inline">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <input type="hidden" name="order" value="<?= (int)$maDonHang ?>">
        <button class="btn btn-outline-success"><i class="bi bi-shield-check"></i> Tạo phiếu Bảo hành</button>
      </form>
    <?php endif; ?>

    <?php if (can('rma_request',$ROLE,$isOwner)): ?>
      <a class="btn btn-outline-warning" href="kh_yeucau_doitra.php?order=<?= (int)$maDonHang ?>"><i class="bi bi-arrow-repeat"></i> YÊU CẦU đổi/trả</a>
    <?php endif; ?>

    <?php if (can('warranty_request',$ROLE,$isOwner)): ?>
      <a class="btn btn-outline-success" href="kh_yeucau_baohanh.php?order=<?= (int)$maDonHang ?>"><i class="bi bi-shield"></i> YÊU CẦU bảo hành</a>
    <?php endif; ?>

    <?php if (can('order_refund',$ROLE,$isOwner)): ?>
      <form method="post" action="donhang_hoan_tien.php" class="d-inline" onsubmit="return confirm('Xác nhận HOÀN tiền đơn #<?= $maDonHang ?>?');">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <input type="hidden" name="id" value="<?= (int)$maDonHang ?>">
        <button class="btn btn-outline-danger"><i class="bi bi-cash-coin"></i> Hoàn tiền</button>
      </form>
    <?php endif; ?>

    <?php if (can('order_cancel',$ROLE,$isOwner)): ?>
      <form method="post" action="donhang_huy.php" class="d-inline" onsubmit="return confirm('Xác nhận HỦY đơn #<?= $maDonHang ?>?');">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <input type="hidden" name="id" value="<?= (int)$maDonHang ?>">
        <button class="btn btn-outline-dark"><i class="bi bi-x-octagon"></i> Hủy đơn</button>
      </form>
    <?php endif; ?>
  </div>
  <div class="text-center my-3">
    <a href="index.php" class="btn btn-link">&larr; Về trang chủ</a>
  </div>

  <script>
    function printK80(){ const r=document.getElementById('receipt'); r.classList.remove('a5'); window.print(); }
    function printA5(){ const r=document.getElementById('receipt'); r.classList.add('a5'); window.print(); setTimeout(()=>r.classList.remove('a5'),300); }
  </script>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <?php require_once __DIR__.'/includes/footer.php'; ?>
</body>
</html>
