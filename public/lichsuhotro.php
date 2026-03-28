<?php
session_start();
require_once __DIR__ . '/connect.php';
include __DIR__ . '/includes/header.php';

if (!isset($_SESSION['user'])) {
    echo "<script>window.location.href='dangnhap.php';</script>";
    exit();
}
$user = $_SESSION['user'];
$username = $user['TenDangNhap'];
$phanQuyen = $user['PhanQuyen'];

$stmtKH = $pdo->prepare("SELECT * FROM khachhang WHERE MaTaiKhoan = ?");
$stmtKH->execute([$user['MaTaiKhoan']]);
$me = $stmtKH->fetch(PDO::FETCH_ASSOC);

if (!$me && $phanQuyen !== 'KhachHang') {
    $stmtNV = $pdo->prepare("SELECT * FROM nhanvien WHERE MaTaiKhoan = ?");
    $stmtNV->execute([$user['MaTaiKhoan']]);
    $me = $stmtNV->fetch(PDO::FETCH_ASSOC);
}

$maKH = $me['MaKhachHang'] ?? 0;
$emailKH = $me['Email'] ?? '';
$hoTenDisplay = $me['HoVaTen'] ?? $username;

$stats = ['donhang' => 0, 'chitieu' => 0];
if ($phanQuyen === 'KhachHang' && $maKH) {
    try {
        $sqlStats = "SELECT COUNT(*) as TotalOrders, SUM(TongTien) as TotalSpent FROM donhang WHERE MaKhachHang = ?";
        $stStats = $pdo->prepare($sqlStats);
        $stStats->execute([$maKH]);
        $resStats = $stStats->fetch(PDO::FETCH_ASSOC);
        $stats['donhang'] = $resStats['TotalOrders'] ?? 0;
        $stats['chitieu'] = $resStats['TotalSpent'] ?? 0;
    } catch (Exception $e) {}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'huy_yeu_cau') {
    $maYeuCau = (int)$_POST['maYeuCau'];
    $stmtCheck = $pdo->prepare("SELECT TrangThai FROM yeucau_dichvu WHERE MaYeuCau = ? AND MaKhachHang = ?");
    $stmtCheck->execute([$maYeuCau, $maKH]);
    $yeuCau = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    if ($yeuCau && $yeuCau['TrangThai'] === 'MoiTiepNhan') {
        $pdo->prepare("DELETE FROM yeucau_dichvu WHERE MaYeuCau = ?")->execute([$maYeuCau]);
        $_SESSION['msg_success'] = "Đã hủy yêu cầu #$maYeuCau thành công.";
    } else {
        $_SESSION['msg_error'] = "Không thể hủy yêu cầu này.";
    }
    echo "<script>window.location.href='lichsuhotro.php';</script>";
    exit();
}

$sqlDichVu = "SELECT yc.*, sp.TenSanPham, sp.HinhAnhChinh 
              FROM yeucau_dichvu yc 
              JOIN sanpham sp ON yc.MaSanPham = sp.MaSanPham 
              WHERE yc.MaKhachHang = ? 
              ORDER BY yc.NgayYeuCau DESC";
$stmtDichVu = $pdo->prepare($sqlDichVu);
$stmtDichVu->execute([$maKH]);
$listDichVu = $stmtDichVu->fetchAll(PDO::FETCH_ASSOC);

$sqlLienHe = "
    SELECT lh.*,
           (SELECT NoiDung FROM phanhoi_thongbao 
            WHERE Loai = 'LienHe' AND ThamChieuID = lh.MaLienHe 
            ORDER BY ThoiGian DESC LIMIT 1) as PhanHoiAdmin,
           (SELECT ThoiGian FROM phanhoi_thongbao 
            WHERE Loai = 'LienHe' AND ThamChieuID = lh.MaLienHe 
            ORDER BY ThoiGian DESC LIMIT 1) as NgayPhanHoi
    FROM lienhe lh 
    WHERE lh.Email = ? 
    ORDER BY lh.NgayGui DESC
";
$stmtLienHe = $pdo->prepare($sqlLienHe);
$stmtLienHe->execute([$emailKH]);
$listLienHe = $stmtLienHe->fetchAll(PDO::FETCH_ASSOC);

function h($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
$avatarUrl = !empty($me['AnhDaiDien']) ? 'uploads/'.$me['AnhDaiDien'] : 'https://ui-avatars.com/api/?name='.urlencode($hoTenDisplay).'&background=random';
$bgCover = match($phanQuyen) {
    'QuanTriVien' => 'linear-gradient(135deg, #FF416C 0%, #FF4B2B 100%)',
    'NhanVien'    => 'linear-gradient(135deg, #11998e 0%, #38ef7d 100%)',
    default       => 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)'
};

function getStatusBadge($status) {
    switch ($status) {
        case 'MoiTiepNhan':
            return '<span class="badge bg-info bg-opacity-10 text-info border border-info px-3">Mới tiếp nhận</span>';
        case 'DangXuLy':
            return '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning px-3">Đang xử lý</span>';
        case 'DaHoanThanh':
            return '<span class="badge bg-success bg-opacity-10 text-success border border-success px-3">Hoàn thành</span>';
        case 'TuChoi':
            return '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger px-3">Bị từ chối</span>';
        case 'Chưa xử lý':
            return '<span class="badge bg-secondary px-3">Chờ phản hồi</span>';
        case 'Đã phản hồi':
            return '<span class="badge bg-success px-3">Đã phản hồi</span>';
        default:
            return '<span class="badge bg-secondary px-3">' . h($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Lịch Sử Hỗ Trợ - DreamBag</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background-color: #f0f2f5; }
    .profile-cover { height: 150px; background: <?php echo $bgCover; ?>; border-radius: 15px 15px 0 0; position: relative; }
    .profile-avatar-container { position: absolute; bottom: -50px; left: 50%; transform: translateX(-50%); }
    .profile-avatar { width: 100px; height: 100px; border-radius: 50%; border: 4px solid #fff; object-fit: cover; background: #fff; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
    .card-dashboard { border: none; border-radius: 15px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); margin-bottom: 20px; overflow: hidden; }
    .list-group-item { border: none; padding: 12px 20px; border-radius: 8px !important; margin-bottom: 5px; color: #555; font-weight: 500; }
    .list-group-item.active { background-color: #e7f1ff; color: #0d6efd; font-weight: 600; }
    .list-group-item-action:hover { background-color: #f8f9fa; color: #0d6efd; }
    .stat-card { background: #fff; border-radius: 12px; padding: 15px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border-left: 4px solid #0d6efd; height: 100%; }
    .sp-thumb { width: 65px; height: 65px; object-fit: cover; border-radius: 8px; border: 1px solid #eee; }
    .nav-tabs .nav-link { color: #666; font-weight: 600; border: none; padding-bottom: 12px; }
    .nav-tabs .nav-link.active { color: #0d6efd; border-bottom: 3px solid #0d6efd; background: none; }
    .nav-tabs .nav-link:hover { color: #0d6efd; }
    .support-item { border-bottom: 1px solid #f1f1f1; padding: 20px 0; }
    .support-item:last-child { border-bottom: none; }
    .admin-reply-box {
        background-color: #f0f9ff;
        border-left: 4px solid #0d6efd;
        padding: 15px;
        border-radius: 0 8px 8px 0;
        margin-top: 15px;
    }
    .admin-reply-header {
        font-size: 0.9rem;
        font-weight: 700;
        color: #0d6efd;
        margin-bottom: 5px;
        display: flex;
        align-items: center;
    }
</style>
</head>
<body>

<div class="container py-5">
    <?php if (isset($_SESSION['msg_success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle me-2"></i><?= h($_SESSION['msg_success']); unset($_SESSION['msg_success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['msg_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle me-2"></i><?= h($_SESSION['msg_error']); unset($_SESSION['msg_error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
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
                        <a href="thongtinnguoidung.php" class="list-group-item list-group-item-action">
                            <i class="bi bi-person-badge me-2"></i> Hồ sơ cá nhân
                        </a>
                        <a href="lichsumuahang.php" class="list-group-item list-group-item-action">
                            <i class="bi bi-bag-check me-2"></i> Lịch sử đơn hàng
                        </a>
                        <a href="#" class="list-group-item list-group-item-action active">
                            <i class="bi bi-headset me-2"></i> Lịch sử hỗ trợ
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-dashboard h-100">
                <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4">
                    <h5 class="fw-bold mb-3">
                        <i class="bi bi-headset me-2 text-primary"></i> Lịch sử hỗ trợ
                    </h5>
                    <ul class="nav nav-tabs" id="supportTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active" id="service-tab" data-bs-toggle="tab" data-bs-target="#service-pane">
                                Bảo hành / Đổi trả
                                <span class="badge bg-light text-dark border ms-1"><?= count($listDichVu) ?></span>
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="contact-tab" data-bs-toggle="tab" data-bs-target="#contact-pane">
                                Góp ý chung
                                <span class="badge bg-light text-dark border ms-1"><?= count($listLienHe) ?></span>
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="card-body p-4 pt-2">
                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="service-pane">
                            <?php if (empty($listDichVu)): ?>
                                <div class="text-center py-5">
                                    <p class="text-muted">Chưa có yêu cầu nào.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($listDichVu as $item): ?>
                                    <div class="support-item">
                                        <div class="d-flex justify-content-between mb-3">
                                            <div>
                                                <span class="badge bg-light text-dark border me-2">#<?= $item['MaYeuCau'] ?></span>
                                                <span class="text-muted small">
                                                    <i class="bi bi-clock"></i>
                                                    <?= date('d/m/Y H:i', strtotime($item['NgayYeuCau'])) ?>
                                                </span>
                                            </div>
                                            <?= getStatusBadge($item['TrangThai']) ?>
                                        </div>
                                        
                                        <div class="d-flex align-items-start">
                                            <img src="images/<?= h($item['HinhAnhChinh']) ?>" class="sp-thumb me-3">
                                            <div class="flex-grow-1">
                                                <h6 class="fw-bold mb-1"><?= h($item['TenSanPham']) ?></h6>
                                                <div class="small text-muted mb-2">
                                                    Yêu cầu: <strong><?= h($item['LoaiYeuCau']) ?></strong>
                                                </div>
                                                <div class="p-2 bg-light rounded small text-secondary border">
                                                    <strong>Lý do của bạn:</strong> <?= h($item['LyDo']) ?>
                                                </div>

                                                <?php if (!empty($item['GhiChuKyThuat']) || !empty($item['KetQuaXuLy'])): ?>
                                                    <div class="admin-reply-box">
                                                        <div class="admin-reply-header">
                                                            <i class="bi bi-tools me-2"></i> Phản hồi từ Kỹ thuật viên
                                                        </div>
                                                        <?php if (!empty($item['GhiChuKyThuat'])): ?>
                                                            <div class="text-dark small mb-1">
                                                                <?= nl2br(h($item['GhiChuKyThuat'])) ?>
                                                            </div>
                                                        <?php endif; ?>
                                                        
                                                        <?php if (!empty($item['KetQuaXuLy'])): ?>
                                                            <div class="text-success small fw-bold mt-2 pt-2 border-top border-primary border-opacity-25">
                                                                <i class="bi bi-check-circle-fill me-1"></i>
                                                                Kết luận: <?= h($item['KetQuaXuLy']) ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php if ($item['TrangThai'] === 'MoiTiepNhan'): ?>
                                            <div class="text-end mt-2">
                                                <button class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="confirmCancel(<?= $item['MaYeuCau'] ?>)">
                                                    Hủy yêu cầu
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="tab-pane fade" id="contact-pane">
                            <?php if (empty($listLienHe)): ?>
                                <div class="text-center py-5">
                                    <p class="text-muted">Chưa có tin nhắn nào.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($listLienHe as $lh): ?>
                                    <div class="support-item">
                                        <div class="d-flex justify-content-between">
                                            <h6 class="fw-bold text-primary mb-1"><?= h($lh['ChuDe'] ?? 'Góp ý') ?></h6>
                                            <?= getStatusBadge($lh['TrangThai']) ?>
                                        </div>
                                        <small class="text-muted d-block mb-2">
                                            <i class="bi bi-calendar-event me-1"></i>
                                            <?= date('d/m/Y H:i', strtotime($lh['NgayGui'])) ?>
                                        </small>
                                        
                                        <div class="p-2 bg-light rounded small text-secondary border mb-2">
                                            <strong>Nội dung:</strong> <?= h($lh['NoiDung']) ?>
                                        </div>

                                        <?php if (!empty($lh['PhanHoiAdmin'])): ?>
                                            <div class="admin-reply-box">
                                                <div class="admin-reply-header">
                                                    <i class="bi bi-reply-fill me-2"></i> Phản hồi từ Quản trị viên
                                                    <small class="ms-auto text-muted fw-normal" style="font-size: 0.8em;">
                                                        <?= date('d/m/Y H:i', strtotime($lh['NgayPhanHoi'])) ?>
                                                    </small>
                                                </div>
                                                <div class="text-dark small">
                                                    <?= nl2br(h($lh['PhanHoiAdmin'])) ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<form id="formAction" method="POST" style="display:none;">
    <input type="hidden" name="action" value="huy_yeu_cau">
    <input type="hidden" name="maYeuCau" id="inputMaYeuCau">
</form>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function confirmCancel(id) {
        if (confirm("Bạn muốn hủy yêu cầu này?")) {
            document.getElementById('inputMaYeuCau').value = id;
            document.getElementById('formAction').submit();
        }
    }
</script>
<?php include 'includes/footer.php'; ?>
</body>
</html>
