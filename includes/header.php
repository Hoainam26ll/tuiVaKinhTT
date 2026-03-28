<?php
// includes/header.php — Global header + navbar
declare(strict_types=1);

/* ===== KHỞI TẠO SESSION & KẾT NỐI ===== */
if (session_status() === PHP_SESSION_NONE) session_start();
$__connPath = __DIR__ . '/../connect.php';
if (!isset($pdo) && file_exists($__connPath)) require_once $__connPath;

/* ===== HÀM HỖ TRỢ ===== */
if (!function_exists('h')) {
    function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}

/* ===== TÍNH GIỎ HÀNG ===== */
if (!function_exists('getCartCount')) {
    function getCartCount(?PDO $pdo = null): int {
        if (!empty($_SESSION['user']['MaTaiKhoan']) && $pdo instanceof PDO) {
            $stmt = $pdo->prepare("SELECT MaGioHang FROM giohang WHERE MaTaiKhoan=? AND TrangThai='DangMo' LIMIT 1");
            $stmt->execute([(int)$_SESSION['user']['MaTaiKhoan']]);
            $id = $stmt->fetchColumn();
            if ($id) {
                $s = $pdo->prepare("SELECT COALESCE(SUM(SoLuong),0) FROM giohang_chitiet WHERE MaGioHang=?");
                $s->execute([$id]);
                return (int)$s->fetchColumn();
            }
            return 0;
        }
        $sum = 0;
        if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
            foreach ($_SESSION['cart'] as $q) $sum += (int)$q;
        }
        return $sum;
    }
}

/* ===== DATA HEADER ===== */
$__cartCount   = getCartCount($pdo instanceof PDO ? $pdo : null);
$currentPage   = basename($_SERVER['PHP_SELF'] ?? '');
$user          = $_SESSION['user'] ?? null;
$userRole      = $user['PhanQuyen'] ?? null;
$userName      = $user['TenDangNhap'] ?? ($user['HoVaTen'] ?? 'Tài khoản');
$kw            = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';

// Mảng các trang thuộc nhóm sản phẩm để highlight menu cha
$productPages = ['indextui.php', 'indexkinh.php', 'sanpham.php', 'tatcasanpham.php'];
?>

<style>
    .header-wrapper { box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); background: #fff; }
    .top-header { padding: 10px 0; border-bottom: 1px solid #f1f1f1; }
    
    /* Search Bar */
    .search-modern { position: relative; width: 100%; max-width: 500px; }
    .search-modern .form-control { border-radius: 50px; padding-left: 20px; padding-right: 50px; background-color: #f8f9fa; border: 1px solid #e0e0e0; }
    .search-modern .form-control:focus { background-color: #fff; border-color: #333; box-shadow: none; }
    .search-modern .btn-search { position: absolute; right: 5px; top: 2px; border: none; background: none; color: #666; padding: 6px 12px; border-radius: 50%; }
    
    /* Icons & Actions */
    .action-group .btn-icon { position: relative; font-size: 1.25rem; color: #333; margin-left: 15px; text-decoration: none; display: flex; align-items: center; cursor: pointer; }
    .action-group .btn-icon:hover { color: #0d6efd; }
    .badge-float { position: absolute; top: -5px; right: -8px; font-size: 0.65rem; }

    /* Navbar Menu */
    .navbar-dream { background-color: #fff; padding: 0; }
    .navbar-dream .nav-link { 
        color: #333 !important; font-weight: 600; font-size: 0.9rem; text-transform: uppercase; 
        padding: 18px 15px !important; transition: color 0.2s; white-space: nowrap;
    }
    .navbar-dream .nav-link:hover, .navbar-dream .nav-link.active { color: #0d6efd !important; }
    
    /* Dropdown User & Product Menu */
    .dropdown-menu { border-radius: 8px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
    .dropdown-item { font-size: 0.9rem; padding: 8px 20px; font-weight: 500; }
    .dropdown-item:hover { background-color: #f8f9fa; color: #0d6efd; }
    .dropdown-item i { width: 20px; text-align: center; margin-right: 8px; }

    @media (max-width: 991px) {
        .navbar-dream .nav-link { border-bottom: 1px solid #f0f0f0; padding: 12px !important; }
    }
</style>

<div class="header-wrapper sticky-top">
    <div class="top-header bg-white">
        <div class="container d-flex align-items-center justify-content-between flex-wrap gap-3">
            
            <a href="index.php" class="d-flex align-items-center text-decoration-none text-dark flex-shrink-0">
                <img src="images/logo_ToanPhuong.jpg" alt="Logo" style="width:55px; height:55px; object-fit:contain;" class="me-3">
                <div class="d-none d-sm-block">
                    <div class="fw-bold fs-6">DREAMBAG</div>
                    <small class="text-muted" style="font-size: 0.75rem;">Túi xách & Kính thời trang</small>
                </div>
            </a>

            <form class="d-none d-lg-block flex-grow-1 mx-4 search-modern" method="get" action="tatcasanpham.php">
                <input type="text" name="keyword" class="form-control" placeholder="Tìm kiếm sản phẩm..." value="<?php echo h($kw); ?>">
                <button class="btn-search"><i class="bi bi-search"></i></button>
            </form>

            <div class="action-group d-flex align-items-center">
                <?php if ($user): ?>
                    <div class="dropdown">
                        <a href="#" class="btn-icon dropdown-toggle text-decoration-none" id="userDrop" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle"></i>
                            <span class="d-none d-md-inline ms-2 fs-6 fw-medium"><?php echo h($userName); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end mt-2" aria-labelledby="userDrop">
                            <?php if (in_array($userRole, ['QuanTriVien','NhanVien'], true)): ?>
                                <li><a class="dropdown-item" href="admin/quanlydanhmuc.php"><i class="bi bi-speedometer2"></i> Quản trị</a></li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>
                            
                            <li><a class="dropdown-item" href="lichsumuahang.php"><i class="bi bi-bag-check"></i> Lịch sử đơn mua</a></li>
                            <li><a class="dropdown-item" href="lichsuhotro.php"><i class="bi bi-headset"></i> Lịch sử hỗ trợ</a></li>
                            <li><a class="dropdown-item" href="thongtinnguoidung.php"><i class="bi bi-person-gear"></i> Thông tin tài khoản</a></li>
                            <li><a class="dropdown-item" href="doimatkhau.php"><i class="bi bi-key"></i> Đổi mật khẩu</a></li>
                            
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="dangxuat.php"><i class="bi bi-box-arrow-right"></i> Đăng xuất</a></li>
                        </ul>
                    </div>
                <?php else: ?>
                    <div class="d-flex gap-2 ms-3">
                        <a href="dangnhap.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">Đăng nhập</a>
                        <a href="dangky.php" class="btn btn-primary btn-sm rounded-pill px-3">Đăng ký</a>
                    </div>
                <?php endif; ?>

                <a href="giohang.php" class="btn-icon ms-3">
                    <i class="bi bi-bag-fill"></i>
                    <?php if ($__cartCount > 0): ?>
                        <span class="badge rounded-pill bg-danger badge-float"><?php echo $__cartCount; ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </div>
    </div>

    <nav class="navbar navbar-expand-lg navbar-dream border-bottom">
        <div class="container">
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <form class="d-flex d-lg-none flex-grow-1 ms-2 me-2 search-modern" method="get" action="tatcasanpham.php">
                <input type="text" name="keyword" class="form-control py-1" placeholder="Tìm kiếm..." value="<?php echo h($kw); ?>">
                <button class="btn-search top-0"><i class="bi bi-search"></i></button>
            </form>

            <div class="collapse navbar-collapse justify-content-center" id="mainNav">
                <ul class="navbar-nav gap-2">
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage==='index.php'?'active':''; ?>" href="index.php">Trang chủ</a>
                    </li>
                    
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle <?php echo in_array($currentPage, $productPages)?'active':''; ?>" 
                           href="#" id="prodDrop" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            SẢN PHẨM
                        </a>
                        <ul class="dropdown-menu" aria-labelledby="prodDrop">
                            <li><a class="dropdown-item" href="indextui.php">Túi xách</a></li>
                            <li><a class="dropdown-item" href="indexkinh.php">Kính mắt</a></li>
                            <li><a class="dropdown-item" href="sanpham.php">Sản phẩm nổi bật</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="tatcasanpham.php">Tất cả sản phẩm</a></li>
                        </ul>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage==='tintucvakhuyenmai.php'?'active':''; ?>" href="tintucvakhuyenmai.php">Tin tức</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage==='gioithieu.php'?'active':''; ?>" href="gioithieu.php">Giới thiệu</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage==='lienhe.php'?'active':''; ?>" href="lienhe.php">Liên hệ</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>