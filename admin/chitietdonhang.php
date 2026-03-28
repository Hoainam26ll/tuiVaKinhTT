<?php
//  Nội dung chi tiết đơn hàng (load vào modal AJAX)
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo); // chỉ cho Nhân viên + Admin xem

//  Helper nhỏ 
function fmt_money($v): string {
    return number_format((float)$v, 0, ',', '.') . '₫';
}
function badgeOrder(string $st): string {
    return match ($st) {
        'Cho Xac Nhan' => '<span class="badge bg-warning text-dark">Chờ xác nhận</span>',
        'Dang Giao'    => '<span class="badge bg-primary">Đang giao</span>',
        'Hoan Thanh'   => '<span class="badge bg-success">Hoàn thành</span>',
        'Huy'          => '<span class="badge bg-danger">Đã hủy</span>',
        default        => '<span class="badge bg-secondary">Không rõ</span>',
    };
}
function badgeShip(string $st): string {
    return match ($st) {
        'Chua Van Chuyen'    => '<span class="badge bg-secondary">Chưa vận chuyển</span>',
        'Dang Van Chuyen'    => '<span class="badge bg-info text-dark">Đang vận chuyển</span>',
        'Da Giao Thanh Cong' => '<span class="badge bg-success">Đã giao thành công</span>',
        'Giao That Bai'      => '<span class="badge bg-danger">Giao thất bại</span>',
        default              => '<span class="badge bg-light text-dark">Không rõ</span>',
    };
}

function payment_label(?string $code): string {
    $code = (string)$code;
    return match ($code) {
        'cod'      => 'Thanh toán khi nhận hàng (COD)',
        'vidientu' => 'Thanh toán qua ví điện tử',
        'stripe'   => 'Thanh toán online (Stripe)',
        default    => ($code !== '' ? $code : 'Không rõ'),
    };
}

//  Lấy ID đơn 
$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) {
    echo '<div class="alert alert-danger mb-0">Mã đơn không hợp lệ.</div>';
    exit;
}

//  Lấy thông tin đơn + khách + đơn vị VC 
$sqlOrder = "
    SELECT dh.*,
           kh.HoVaTen      AS TenKhachHang,
           kh.SDT          AS SDTKhach,
           kh.Email        AS EmailKhach,
           kh.DiaChi       AS DiaChiKhach,
           dv.TenDonVi     AS TenDonVi
    FROM donhang dh
    LEFT JOIN khachhang kh ON kh.MaKhachHang = dh.MaKhachHang
    LEFT JOIN donvivanchuyen dv ON dv.MaDonVi = dh.MaDonVi
    WHERE dh.MaDonHang = ?
";
$st = $pdo->prepare($sqlOrder);
$st->execute([$orderId]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    echo '<div class="alert alert-warning mb-0">Không tìm thấy đơn hàng này.</div>';
    exit;
}

//  Lấy danh sách sản phẩm trong đơn 
$sqlItems = "
    SELECT cthd.*,
           sp.TenSanPham,
           sp.HinhAnhChinh,
           sp.MauSac,
           sp.Gia AS GiaGoc,
           ncc.TenNhaCungCap
    FROM chitiethoadon cthd
    JOIN sanpham sp ON sp.MaSanPham = cthd.MaSanPham
    LEFT JOIN nhacungcap ncc ON ncc.MaNhaCungCap = sp.MaNhaCungCap
    WHERE cthd.MaDonHang = ?
    ORDER BY cthd.MaChiTietHoaDon ASC
";
$st2   = $pdo->prepare($sqlItems);
$st2->execute([$orderId]);
$items = $st2->fetchAll(PDO::FETCH_ASSOC);

// Tính tổng lại (đề phòng)
$subTotal = 0;
foreach ($items as $it) {
    $subTotal += (float)($it['ThanhTien'] ?? 0);
}

?>
<div class="mb-3">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <div>
      <h6 class="mb-1">
        Đơn hàng #<?= (int)$order['MaDonHang'] ?>
      </h6>
      <div class="text-muted small">
        Ngày đặt: <?= htmlspecialchars($order['NgayMuaHang']) ?>
      </div>
      <div class="mt-1">
        <?= badgeOrder($order['TrangThai']) ?>
        <?= badgeShip($order['TrangThaiGiaoHang']) ?>
      </div>
    </div>
    <div class="text-end small">
      <div><strong>Giá trị đơn:</strong> <?= fmt_money($order['TongTien']) ?></div>
      <div><strong>PT thanh toán:</strong> <?= htmlspecialchars(payment_label($order['PhuongThucThanhToan'] ?? '')) ?></div>
      <?php if (!empty($order['MaThanhToanStripe'])): ?>
        <div class="text-muted">Mã thanh toán: <?= htmlspecialchars($order['MaThanhToanStripe']) ?></div>
      <?php endif; ?>
      <?php if (!empty($order['TenDonVi'])): ?>
        <div><strong>Đơn vị VC:</strong> <?= htmlspecialchars($order['TenDonVi']) ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-md-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header py-2">
        <strong>Thông tin khách hàng</strong>
      </div>
      <div class="card-body small">
        <div><i class="fa-solid fa-user me-1"></i><?= htmlspecialchars($order['TenKhachHang'] ?? 'Khách vãng lai') ?></div>
        <div><i class="fa-solid fa-phone me-1"></i><?= htmlspecialchars($order['SDTKhach'] ?? '-') ?></div>
        <div><i class="fa-solid fa-envelope me-1"></i><?= htmlspecialchars($order['EmailKhach'] ?? '-') ?></div>
        <div class="mt-1">
          <i class="fa-solid fa-location-dot me-1"></i>
          <?= htmlspecialchars($order['DiaChiKhach'] ?? '-') ?>
        </div>
      </div>
    </div>
  </div>

  <div class="col-md-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header py-2">
        <strong>Trạng thái xử lý</strong>
      </div>
      <div class="card-body small">
        <div><strong>Ngày gửi hàng:</strong> <?= htmlspecialchars($order['NgayGuiHang']   ?? '-') ?></div>
        <div><strong>Dự kiến nhận:</strong>  <?= htmlspecialchars($order['NgayDuKienNhan'] ?? '-') ?></div>
        <div><strong>Ngày nhận thực tế:</strong> <?= htmlspecialchars($order['NgayNhanHang'] ?? '-') ?></div>
      </div>
    </div>
  </div>
</div>

<div class="table-responsive mb-2">
  <table class="table table-sm table-hover align-middle">
    <thead class="table-light">
      <tr>
        <th class="text-center" style="width:50px">#</th>
        <th>Sản phẩm</th>
        <th class="text-nowrap">Nhà cung cấp</th>
        <th class="text-center text-nowrap" style="width:80px">SL</th>
        <th class="text-end text-nowrap" style="width:120px">Đơn giá</th>
        <th class="text-end text-nowrap" style="width:120px">Thành tiền</th>
      </tr>
    </thead>
    <tbody>
    <?php if ($items): ?>
      <?php $i = 0; foreach ($items as $it): ?>
        <tr>
          <td class="text-center"><?= ++$i ?></td>
          <td>
            <div class="fw-semibold"><?= htmlspecialchars($it['TenSanPham']) ?></div>
            <?php if (!empty($it['MauSac'])): ?>
              <div class="text-muted small">Màu: <?= htmlspecialchars($it['MauSac']) ?></div>
            <?php endif; ?>
          </td>
          <td class="small"><?= htmlspecialchars($it['TenNhaCungCap'] ?? '-') ?></td>
          <td class="text-center"><?= (int)$it['SoLuong'] ?></td>
          <td class="text-end"><?= fmt_money($it['DonGia']) ?></td>
          <td class="text-end fw-semibold"><?= fmt_money($it['ThanhTien']) ?></td>
        </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr>
        <td colspan="6" class="text-center text-muted py-3">
          Không có dòng sản phẩm nào trong đơn này.
        </td>
      </tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>

<div class="d-flex justify-content-end">
  <div class="text-end small">
    <div><strong>Tổng tiền sản phẩm:</strong> <?= fmt_money($subTotal) ?></div>
    <div class="fw-semibold fs-6"><strong>Tổng thanh toán:</strong> <?= fmt_money($order['TongTien']) ?></div>
  </div>
</div>
