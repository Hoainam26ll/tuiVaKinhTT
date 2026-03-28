<?php
session_start();
require_once __DIR__ . '/connect.php';

if (!isset($_SESSION['user']) || !isset($_POST['maDon'])) {
    echo "Không có quyền truy cập.";
    exit;
}

$maDon = (int)$_POST['maDon'];
$tkID = $_SESSION['user']['MaTaiKhoan'];
$stmtKH = $pdo->prepare("SELECT MaKhachHang FROM khachhang WHERE MaTaiKhoan = ?");
$stmtKH->execute([$tkID]);
$kh = $stmtKH->fetch();
$maKH = $kh['MaKhachHang'];

$sqlDon = "SELECT dh.*, dv.TenDonVi, kh.HoVaTen, kh.SDT, kh.DiaChi 
           FROM donhang dh
           JOIN khachhang kh ON dh.MaKhachHang = kh.MaKhachHang
           LEFT JOIN donvivanchuyen dv ON dh.MaDonVi = dv.MaDonVi
           WHERE dh.MaDonHang = ? AND dh.MaKhachHang = ?";
$stmt = $pdo->prepare($sqlDon);
$stmt->execute([$maDon, $maKH]);
$don = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$don) {
    echo "<div class='alert alert-danger'>Không tìm thấy đơn hàng.</div>";
    exit;
}

$sqlCT = "SELECT ct.*, sp.TenSanPham, sp.HinhAnhChinh, sp.MauSac
          FROM chitiethoadon ct
          JOIN sanpham sp ON ct.MaSanPham = sp.MaSanPham
          WHERE ct.MaDonHang = ?";
$stmtCT = $pdo->prepare($sqlCT);
$stmtCT->execute([$maDon]);
$items = $stmtCT->fetchAll(PDO::FETCH_ASSOC);

function formatMoney($n) {
    return number_format((float)$n, 0, ',', '.') . ' đ';
}

$statusMap = [
    'Cho Xac Nhan' => ['text' => 'Chờ Xác Nhận', 'class' => 'warning text-dark'],
    'Dang Giao'    => ['text' => 'Đang Giao',    'class' => 'info text-dark'],
    'Hoan Thanh'   => ['text' => 'Hoàn Thành',   'class' => 'success'],
    'Huy'          => ['text' => 'Đã Hủy',       'class' => 'danger']
];

$stKey = $don['TrangThai'];
$stText = $statusMap[$stKey]['text'] ?? $stKey;
$stClass = $statusMap[$stKey]['class'] ?? 'secondary';
?>

<div class="row mb-3">
    <div class="col-md-6">
        <h6 class="fw-bold text-primary">Thông tin người nhận</h6>
        <p class="mb-1"><strong>Họ tên:</strong> <?= htmlspecialchars($don['HoVaTen']) ?></p>
        <p class="mb-1"><strong>SĐT:</strong> <?= htmlspecialchars($don['SDT']) ?></p>
        <p class="mb-1"><strong>Địa chỉ:</strong> <?= htmlspecialchars($don['DiaChi']) ?></p>
    </div>
    <div class="col-md-6 text-md-end">
        <h6 class="fw-bold text-primary">Thông tin đơn hàng</h6>
        <p class="mb-1">Mã đơn: <strong>#<?= $don['MaDonHang'] ?></strong></p>
        <p class="mb-1">Ngày đặt: <?= date('d/m/Y H:i', strtotime($don['NgayMuaHang'])) ?></p>
        <p class="mb-1">Trạng thái: <span class="badge bg-<?= $stClass ?>"><?= $stText ?></span></p>
        <p class="mb-1">Đơn vị VC: <?= $don['TenDonVi'] ?? 'Chưa cập nhật' ?></p>
    </div>
</div>

<h6 class="fw-bold border-bottom pb-2">Danh sách sản phẩm</h6>
<div class="table-responsive">
    <table class="table align-middle">
        <thead class="table-light">
            <tr>
                <th>Sản phẩm</th>
                <th class="text-center">SL</th>
                <th class="text-end">Đơn giá</th>
                <th class="text-end">Thành tiền</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td>
                    <div class="d-flex align-items-center">
                        <img src="images/<?= htmlspecialchars($item['HinhAnhChinh']) ?>" 
                             style="width: 50px; height: 50px; object-fit: cover; border-radius: 4px; border:1px solid #ddd" class="me-2">
                        <div>
                            <div class="small fw-bold"><?= htmlspecialchars($item['TenSanPham']) ?></div>
                            <small class="text-muted">Màu: <?= htmlspecialchars($item['MauSac']) ?></small>
                        </div>
                    </div>
                </td>
                <td class="text-center"><?= $item['SoLuong'] ?></td>
                <td class="text-end"><?= formatMoney($item['DonGia']) ?></td>
                <td class="text-end fw-bold"><?= formatMoney($item['ThanhTien']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot class="border-top">
            <tr>
                <td colspan="3" class="text-end fw-bold">Tổng tiền:</td>
                <td class="text-end fw-bold text-danger fs-5"><?= formatMoney($don['TongTien']) ?></td>
            </tr>
            <tr>
                <td colspan="3" class="text-end text-muted small">Phương thức thanh toán:</td>
                <td class="text-end small text-uppercase"><?= htmlspecialchars($don['PhuongThucThanhToan']) ?></td>
            </tr>
        </tfoot>
    </table>
</div>
