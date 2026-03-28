<?php
session_start();
require_once __DIR__ . '/connect.php';
include __DIR__ . '/includes/header.php';

if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!isset($_SESSION['user'])) {
    echo "<script>window.location.href='dangnhap.php';</script>"; exit();
}
$user = $_SESSION['user'];
$username = $user['TenDangNhap'];
$phanQuyen = $user['PhanQuyen'];

$stmtKH = $pdo->prepare("SELECT * FROM khachhang WHERE MaTaiKhoan = ?");
$stmtKH->execute([$user['MaTaiKhoan']]);
$khInfo = $stmtKH->fetch(PDO::FETCH_ASSOC);

if (!$khInfo) {
    $maKH = 0;
    $hoTenDisplay = $username;
    $avatarUrl = 'https://ui-avatars.com/api/?name='.urlencode($hoTenDisplay).'&background=random';
} else {
    $maKH = (int)$khInfo['MaKhachHang'];
    $hoTenDisplay = $khInfo['HoVaTen'] ?? $username;
    $avatarUrl = !empty($khInfo['AnhDaiDien']) ? 'uploads/'.$khInfo['AnhDaiDien'] : 'https://ui-avatars.com/api/?name='.urlencode($hoTenDisplay).'&background=random';
}
$bgCover = match($phanQuyen) {
    'QuanTriVien' => 'linear-gradient(135deg, #FF416C 0%, #FF4B2B 100%)',
    'NhanVien'    => 'linear-gradient(135deg, #11998e 0%, #38ef7d 100%)',
    default       => 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)'
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $maDon  = isset($_POST['maDon']) ? (int)$_POST['maDon'] : 0;

    $checkOwner = $pdo->prepare("SELECT TrangThai FROM donhang WHERE MaDonHang = ? AND MaKhachHang = ?");
    $checkOwner->execute([$maDon, $maKH]);
    $donHang = $checkOwner->fetch(PDO::FETCH_ASSOC);

    if ($donHang) {
        if ($action === 'huy_don' && $donHang['TrangThai'] === 'Cho Xac Nhan') {
            try {
                $pdo->beginTransaction();
                $stmtSP = $pdo->prepare("SELECT MaSanPham, SoLuong FROM chitiethoadon WHERE MaDonHang = ?");
                $stmtSP->execute([$maDon]);
                $listSP = $stmtSP->fetchAll(PDO::FETCH_ASSOC);

                $stmtUpdate = $pdo->prepare("UPDATE sanpham SET SoLuong = SoLuong + ? WHERE MaSanPham = ?");
                foreach ($listSP as $sp) {
                    if ((int)$sp['SoLuong'] > 0) $stmtUpdate->execute([(int)$sp['SoLuong'], (int)$sp['MaSanPham']]);
                }

                $pdo->prepare("UPDATE donhang SET TrangThai = 'Huy' WHERE MaDonHang = ?")->execute([$maDon]);
                $pdo->commit();
                $_SESSION['msg_success'] = "Đã hủy đơn hàng #$maDon thành công!";
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['msg_error'] = "Lỗi khi hủy đơn hàng.";
            }
        } elseif ($action === 'doi_dia_chi' && $donHang['TrangThai'] === 'Cho Xac Nhan') {
            $diaChiMoi = trim($_POST['diaChiMoi'] ?? '');
            if ($diaChiMoi !== '') {
                $pdo->prepare("UPDATE khachhang SET DiaChi = ? WHERE MaKhachHang = ?")->execute([$diaChiMoi, $maKH]);
                $_SESSION['msg_success'] = "Đã cập nhật địa chỉ mới.";
            }
        }
    }
    echo "<script>window.location.href='lichsumuahang.php';</script>"; exit();
}

$sqlDon = "SELECT * FROM donhang WHERE MaKhachHang = ? ORDER BY NgayMuaHang DESC";
$stmtDon = $pdo->prepare($sqlDon);
$stmtDon->execute([$maKH]);
$orders = $stmtDon->fetchAll(PDO::FETCH_ASSOC);

$stats = ['donhang' => count($orders), 'chitieu' => 0];
foreach($orders as $o) {
    if ($o['TrangThai'] !== 'Huy') $stats['chitieu'] += $o['TongTien'];
}

function formatMoney($n) { return number_format((float)$n, 0, ',', '.') . ' đ'; }
function getOrderStatusBadge($status) {
    switch ($status) {
        case 'Cho Xac Nhan': return '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning px-3">Chờ xác nhận</span>';
        case 'Dang Giao': return '<span class="badge bg-info bg-opacity-10 text-info border border-info px-3">Đang giao</span>';
        case 'Hoan Thanh': return '<span class="badge bg-success bg-opacity-10 text-success border border-success px-3">Hoàn thành</span>';
        case 'Huy': return '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger px-3">Đã hủy</span>';
        default: return '<span class="badge bg-secondary px-3">' . h($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Lịch Sử Mua Hàng - DreamBag</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background-color: #f0f2f5; }
    .profile-cover { height: 150px; background: <?php echo $bgCover; ?>; border-radius: 15px 15px 0 0; position: relative; }
    .profile-avatar-container { position: absolute; bottom: -50px; left: 50%; transform: translateX(-50%); }
    .profile-avatar { width: 100px; height: 100px; border-radius: 50%; border: 4px solid #fff; object-fit: cover; background: #fff; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
    .card-dashboard { border: none; border-radius: 15px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); margin-bottom: 20px; overflow: hidden; background: #fff; }
    .list-group-item { border: none; padding: 12px 20px; border-radius: 8px !important; margin-bottom: 5px; color: #555; font-weight: 500; }
    .list-group-item.active { background-color: #e7f1ff; color: #0d6efd; font-weight: 600; }
    .list-group-item-action:hover { background-color: #f8f9fa; color: #0d6efd; }
    .stat-card { background: #fff; border-radius: 12px; padding: 15px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border-left: 4px solid #0d6efd; height: 100%; }
    .sp-thumb { width: 70px; height: 70px; object-fit: cover; border-radius: 8px; border: 1px solid #eee; }
    .order-item-wrapper { border-bottom: 10px solid #f8f9fa; padding: 20px 0; }
    .order-item-wrapper:last-child { border-bottom: none; }
    .btn-action-group .btn { font-size: 0.8rem; display: inline-flex; align-items: center; gap: 4px; }
  </style>
</head>
<body>

<div class="container py-5">
    <?php if (isset($_SESSION['msg_success'])): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i><?= h($_SESSION['msg_success']); unset($_SESSION['msg_success']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['msg_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-triangle me-2"></i><?= h($_SESSION['msg_error']); unset($_SESSION['msg_error']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-dashboard">
                <div class="profile-cover">
                    <div class="profile-avatar-container">
                        <img src="<?= h($avatarUrl) ?>" class="profile-avatar">
                        <span class="position-absolute bottom-0 end-0 badge rounded-pill bg-dark border border-white">Member</span>
                    </div>
                </div>
                <div class="card-body text-center pt-5 mt-2">
                    <h5 class="fw-bold mb-1"><?= h($hoTenDisplay) ?></h5>
                    <p class="text-muted small mb-3">@<?= h($username) ?></p>
                    <div class="list-group text-start px-2">
                        <a href="thongtinnguoidung.php" class="list-group-item list-group-item-action"><i class="bi bi-person-badge me-2"></i> Hồ sơ cá nhân</a>
                        <a href="#" class="list-group-item list-group-item-action active"><i class="bi bi-bag-check me-2"></i> Lịch sử đơn hàng</a>
                        <a href="lichsuhotro.php" class="list-group-item list-group-item-action"><i class="bi bi-headset me-2"></i> Lịch sử hỗ trợ</a>
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-6">
                    <div class="stat-card border-primary">
                        <div class="text-muted small fw-bold">ĐƠN HÀNG</div>
                        <div class="fs-4 fw-bold text-primary"><?= $stats['donhang'] ?></div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="stat-card border-success border-start-0 border-bottom border-4" style="border-left:none !important; border-bottom: 4px solid #198754 !important;">
                        <div class="text-muted small fw-bold">CHI TIÊU</div>
                        <div class="fs-6 fw-bold text-success"><?= number_format($stats['chitieu'], 0, ',', '.') ?>đ</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-dashboard h-100">
                <div class="card-header bg-white border-bottom pt-4 pb-3 px-4">
                    <h5 class="fw-bold m-0"><i class="bi bi-receipt me-2 text-primary"></i> Lịch sử đơn hàng</h5>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($orders)): ?>
                        <div class="text-center py-5">
                            <img src="https://cdn-icons-png.flaticon.com/512/2038/2038854.png" width="80" class="mb-3 opacity-25" alt="">
                            <p class="text-muted">Bạn chưa có đơn hàng nào.</p>
                            <a href="tatcasanpham.php" class="btn btn-primary btn-sm rounded-pill px-4">Mua sắm ngay</a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($orders as $don): ?>
                            <div class="order-item-wrapper px-4">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div>
                                        <span class="fw-bold me-2">#<?= (int)$don['MaDonHang'] ?></span>
                                        <span class="text-muted small"><i class="bi bi-calendar3"></i> <?= date('d/m/Y H:i', strtotime($don['NgayMuaHang'])) ?></span>
                                    </div>
                                    <?= getOrderStatusBadge($don['TrangThai']) ?>
                                </div>

                                <?php
                                    $sqlCT = "SELECT ct.*, sp.TenSanPham, sp.HinhAnhChinh,
                                            (SELECT COUNT(*) FROM danhgia_sanpham dg WHERE dg.MaSanPham = ct.MaSanPham AND dg.MaDonHang = ct.MaDonHang AND dg.MaKhachHang = :makh) as DaDanhGia
                                        FROM chitiethoadon ct
                                        JOIN sanpham sp ON ct.MaSanPham = sp.MaSanPham
                                        WHERE ct.MaDonHang = :madon";
                                    $stmtCT = $pdo->prepare($sqlCT);
                                    $stmtCT->execute([':madon' => $don['MaDonHang'], ':makh' => $maKH]);
                                    $items = $stmtCT->fetchAll(PDO::FETCH_ASSOC);
                                ?>
                                <?php foreach ($items as $item): ?>
                                    <div class="d-flex align-items-start mb-3">
                                        <a href="chitietsanpham.php?id=<?= $item['MaSanPham'] ?>">
                                            <img src="images/<?= h($item['HinhAnhChinh']) ?>" class="sp-thumb me-3">
                                        </a>
                                        <div class="flex-grow-1">
                                            <h6 class="mb-1" style="font-size: 0.95rem;">
                                                <a href="chitietsanpham.php?id=<?= $item['MaSanPham'] ?>" class="text-decoration-none text-dark fw-bold"><?= h($item['TenSanPham']) ?></a>
                                            </h6>
                                            <div class="text-muted small">x<?= (int)$item['SoLuong'] ?></div>
                                            
                                            <?php if ($don['TrangThai'] === 'Hoan Thanh'): ?>
                                                <div class="mt-2 btn-action-group d-flex flex-wrap gap-2">
                                                    <?php if ($item['DaDanhGia'] > 0): ?>
                                                        <a href="chitietsanpham.php?id=<?= $item['MaSanPham'] ?>#review-list" class="text-warning small text-decoration-none"><i class="bi bi-star-fill"></i> Đã đánh giá</a>
                                                    <?php else: ?>
                                                        <a href="chitietsanpham.php?id=<?= $item['MaSanPham'] ?>" class="btn btn-warning text-dark"><i class="bi bi-pencil-square"></i> Đánh giá</a>
                                                    <?php endif; ?>

                                                    <a href="yeucaukhachhang.php?dh=<?= $don['MaDonHang'] ?>&sp=<?= $item['MaSanPham'] ?>" 
                                                       class="btn btn-outline-primary">
                                                        <i class="bi bi-headset"></i> Yêu cầu bảo hành / đổi trả
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-end">
                                            <div class="fw-bold text-dark"><?= formatMoney($item['DonGia']) ?></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <div class="border-top pt-3 d-flex justify-content-between align-items-center">
                                    <div class="text-muted small">Tổng tiền: <span class="fs-5 fw-bold text-primary ms-1"><?= formatMoney($don['TongTien']) ?></span></div>
                                    <div>
                                        <?php if ($don['TrangThai'] === 'Cho Xac Nhan'): ?>
                                            <button class="btn btn-sm btn-outline-primary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalAddr<?= (int)$don['MaDonHang'] ?>"><i class="bi bi-geo-alt"></i> Đổi địa chỉ</button>
                                            <button class="btn btn-sm btn-outline-danger rounded-pill px-3 ms-2" onclick="confirmHuy(<?= (int)$don['MaDonHang'] ?>)">Hủy đơn</button>
                                            
                                            <div class="modal fade" id="modalAddr<?= (int)$don['MaDonHang'] ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <form method="POST" class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title fs-6 fw-bold">Cập nhật địa chỉ</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <input type="hidden" name="action" value="doi_dia_chi">
                                                            <input type="hidden" name="maDon" value="<?= (int)$don['MaDonHang'] ?>">
                                                            <div class="mb-3">
                                                                <label class="form-label small fw-bold">Địa chỉ mới:</label>
                                                                <input type="text" name="diaChiMoi" class="form-control" required placeholder="Nhập địa chỉ mới...">
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="submit" class="btn btn-primary btn-sm">Lưu</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<form id="formHuy" method="POST" style="display:none;">
    <input type="hidden" name="action" value="huy_don">
    <input type="hidden" name="maDon" id="inputMaDonHuy">
</form>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function confirmHuy(id) {
        if (confirm('Bạn muốn hủy đơn hàng này?')) {
            document.getElementById('inputMaDonHuy').value = id;
            document.getElementById('formHuy').submit();
        }
    }
</script>
<?php include 'includes/footer.php'; ?>
</body>
</html>
