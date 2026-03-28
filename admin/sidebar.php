<?php
declare(strict_types=1);

$current = basename($_SERVER['PHP_SELF'] ?? '');

$pageTitles = [
    'dashboard.php'            => 'Dashboard',
    'quanlydonhang.php'        => 'Đơn hàng',
    'danhsachsanpham.php'      => 'Sản phẩm',
    'themsanpham.php'          => 'Thêm sản phẩm',
    'suasanpham.php'           => 'Sửa sản phẩm',
    'quanlydanhmuc.php'        => 'Danh mục',
    'quanlydanhmucsp.php'      => 'Danh mục Sản phẩm',
    'quanlykhuyenmai.php'      => 'Khuyến mãi',
    'danhsachnhacungcap.php'   => 'Nhà cung cấp',
    'themnhacungcap.php'       => 'Thêm nhà cung cấp',
    'suanhacungcap.php'        => 'Sửa nhà cung cấp',
    'quanlytaikhoan.php'       => 'Tài khoản',
    'quanlynhanvien.php'       => 'Nhân viên',
    'quanlykhachhang.php'      => 'Khách hàng',
    'quanlythongbao.php'       => 'Thông báo',
    'quanlybanner.php'         => 'Banner & Media',
    'baocaothongke.php'        => 'Báo cáo thống kê',
];
$currentTitle = $pageTitles[$current] ?? 'Bảng điều khiển';

/*  HELPERS  */
function activeIf($filenameOrArray, string $current): string {
    if (is_array($filenameOrArray)) {
        return in_array($current, $filenameOrArray, true) ? 'active' : '';
    }
    return $current === $filenameOrArray ? 'active' : '';
}

function isAdmin(): bool {
    return ($_SESSION['user']['PhanQuyen'] ?? '') === 'QuanTriVien';
}
function isStaff(): bool {
    return ($_SESSION['user']['PhanQuyen'] ?? '') === 'NhanVien';
}

/** Quyền cơ bản theo vai trò */
function can(string $cap): bool {
    $role = $_SESSION['user']['PhanQuyen'] ?? '';
    if ($role === 'QuanTriVien') return true;
    // Nhân viên: hạn chế
    $staffCaps = [
        'orders.view', 'orders.export',
        'products.view', 'products.edit',
        'categories.view',
        'promos.view',
        'suppliers.view',
        'customers.view',
        'media.view',
        'reports.view',
        // Không: accounts.manage, system.config
    ];
    return in_array($cap, $staffCaps, true);
}

/*  GROUPS FOR ACTIVE  */
$ordersGroup      = ['quanlydonhang.php'];
$productsGroup    = ['danhsachsanpham.php','themsanpham.php','suasanpham.php'];
$promoGroup       = ['quanlykhuyenmai.php'];
$supplierGroup    = ['danhsachnhacungcap.php','themnhacungcap.php','suanhacungcap.php'];
$accountGroup     = ['quanlytaikhoan.php'];
$staffManageGroup = ['quanlynhanvien.php'];
$customerGroup    = ['quanlykhachhang.php'];
$mediaGroup       = ['quanlybanner.php'];
$reportGroup      = ['baocaothongke.php']; // <--- NHÓM BÁO CÁO THỐNG KÊ ĐÚNG TÊN FILE
$configGroup      = ['cauhinh.php'];

/*  USER  */
$username    = $_SESSION['user']['TenDangNhap'] ?? 'User';
$displayRole = isAdmin() ? 'Quản trị viên' : (isStaff() ? 'Nhân viên' : 'Người dùng');

?>
<style>
  :root{
    --sb-bg:#0f172a; /* slate-900 */
    --sb-fg:#e5e7eb; /* gray-200 */
    --sb-fg-dim:#9ca3af; /* gray-400 */
    --sb-active-start:#2563eb; /* blue-600 */
    --sb-active-end:#7c3aed;   /* violet-600 */
    --topbar-bg:#ffffff;
    --border:#e5e7eb;
  }
  html,body{height:100%}
  .app-wrap{display:flex;min-height:100vh;width:100%}
  /* Sidebar */
  .app-sidebar{
    width:260px;flex:0 0 260px;flex-shrink:0;background:var(--sb-bg);color:var(--sb-fg);
    position:sticky;top:0;height:100vh;overflow-y:auto;box-shadow:inset -1px 0 0 rgba(255,255,255,.06)
  }
  .app-sidebar .brand{padding:.9rem 1rem;border-bottom:1px solid rgba(255,255,255,.08)}
  .app-sidebar .brand h5{color:#fff;margin:0;font-weight:600}
  .app-sidebar .nav{padding: .5rem 1rem 1rem 1rem}
  .app-sidebar .nav .section-title{
    font-size:.75rem;text-transform:uppercase;letter-spacing:.08em;color:var(--sb-fg-dim);
    padding:.75rem .25rem .25rem
  }
  .app-sidebar .nav .nav-link{
    color:var(--sb-fg);border-radius:.6rem;padding:.55rem .75rem;display:flex;align-items:center;gap:.6rem;
    transition:background .15s ease,color .15s ease;font-weight:500
  }
  .app-sidebar .nav .nav-link i{width:1.25rem;text-align:center}
  .app-sidebar .nav .nav-link:hover{background:rgba(255,255,255,.07);color:#fff;text-decoration:none}
  .app-sidebar .nav .nav-link.active{
    background:linear-gradient(90deg,var(--sb-active-start),var(--sb-active-end));
    color:#fff!important;box-shadow:0 8px 24px rgba(37,99,235,.24)
  }

  /* Main */
  .app-main{flex:1 1 auto;display:flex;flex-direction:column;min-width:0;background:#f8fafc}
  .topbar{
    position:sticky;top:0;z-index:1020;background:var(--topbar-bg);
    border-bottom:1px solid var(--border)
  }
  .topbar .page-title{font-weight:700;margin:0}
  .app-content{flex:1;padding:1rem 1rem 2rem 1rem;overflow:auto}

  /* Bottom nav for mobile */
  .app-bottomnav{
    position:fixed;left:0;right:0;bottom:0;background:#fff;border-top:1px solid var(--border);
    height:56px;display:none;z-index:1030
  }
  .app-bottomnav .tab{flex:1;text-align:center;font-size:.75rem;text-decoration:none;color:#374151;padding-top:.35rem}
  .app-bottomnav .tab i{display:block;font-size:1.1rem;line-height:1;margin-bottom:.15rem}
  .app-bottomnav .tab.active,.app-bottomnav .tab:hover{color:#111827}

  @media (max-width: 991.98px){
    .app-sidebar{display:none}
    .app-bottomnav{display:flex}
    .app-content{padding-bottom:72px}
  }

  /* Small utilities */
  .badge-role{
    font-size:.7rem;background:#111827;color:#fff;border-radius:.4rem;padding:.15rem .4rem
  }
</style>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css"/>
<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<script src="autoreload.js"></script>
<div class="app-wrap">
  <!-- SIDEBAR -->
  <aside class="app-sidebar d-flex flex-column">
    <a href="dashboard.php" class="brand d-flex align-items-center text-decoration-none">
      <img src="../images/logo_ToanPhuong.jpg" alt="Logo" style="width:40px;height:40px;object-fit:cover;border-radius:.5rem;margin-right:.6rem">
      <h5 class="mb-0"><i class="bi bi-shop-window me-2"></i>DreamBag Panel</h5>
    </a>

    <ul class="nav flex-column mb-auto">
      <div class="section-title">Tổng quan</div>
      <li class="nav-item">
        <a href="dashboard.php" class="nav-link <?php echo activeIf('dashboard.php',$current); ?>">
          <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>
      </li>

      <?php if (can('categories.view')): ?>
      <li>
        <a href="quanlydanhmuc.php"
           class="nav-link <?php echo activeIf('quanlydanhmuc.php',$current); ?>">
          <i class="fas fa-list-alt"></i> Quản lý Danh mục
        </a>
      </li>
      <?php endif; ?>

      <div class="section-title">Vận hành</div>

      <?php if (can('orders.view')): ?>
      <li>
        <a href="quanlydonhang.php" class="nav-link <?php echo activeIf($ordersGroup,$current); ?>">
          <i class="fas fa-shopping-cart"></i> Đơn hàng
        </a>
      </li>
      <?php endif; ?>

      <?php if (can('products.view')): ?>
      <li>
        <a href="danhsachsanpham.php" class="nav-link <?php echo activeIf($productsGroup,$current); ?>">
          <i class="fas fa-box-open"></i> Sản phẩm
        </a>
      </li>
      <?php endif; ?>

      <?php if (can('categories.view')): ?>
      <li>
        <a href="quanlydanhmucsp.php"
           class="nav-link <?php echo activeIf('quanlydanhmucsp.php',$current); ?>">
           <i class="fas fa-layer-group"></i> Danh mục Sản phẩm
        </a>
      </li>
      <?php endif; ?>

      <?php if (can('promos.view')): ?>
      <li>
        <a href="quanlykhuyenmai.php" class="nav-link <?php echo activeIf($promoGroup,$current); ?>">
          <i class="fas fa-gift"></i> Khuyến mãi
        </a>
      </li>
      <?php endif; ?>

      <?php if (can('suppliers.view')): ?>
      <li>
        <a href="danhsachnhacungcap.php" class="nav-link <?php echo activeIf($supplierGroup,$current); ?>">
          <i class="fas fa-truck"></i> Nhà cung cấp
        </a>
      </li>
      <?php endif; ?>

      <div class="section-title">Người dùng & Thông báo</div>

      <?php if (isAdmin()): ?>
      <li>
        <a href="quanlytaikhoan.php" class="nav-link <?php echo activeIf($accountGroup,$current); ?>">
          <i class="fas fa-users-cog"></i> Tài khoản
        </a>
      </li>
      <?php endif; ?>

      <?php if (isAdmin()): ?>
      <li>
        <a href="quanlynhanvien.php" class="nav-link <?php echo activeIf($staffManageGroup,$current); ?>">
          <i class="fas fa-id-card-alt"></i> Nhân viên
        </a>
      </li>
      <?php endif; ?>

      <?php if (can('customers.view')): ?>
      <li>
        <a href="quanlykhachhang.php" class="nav-link <?php echo activeIf($customerGroup,$current); ?>">
          <i class="fas fa-user-friends"></i> Khách hàng
        </a>
      </li>
      <?php endif; ?>

      <li>
        <a href="quanlythongbao.php" class="nav-link <?php echo activeIf('quanlythongbao.php',$current); ?>">
          <i class="fas fa-bell"></i> Thông báo
        </a>
      </li>

      <div class="section-title">Khác</div>

      <?php if (can('reports.view')): ?>
      <li>
        <a href="baocaothongke.php" class="nav-link <?php echo activeIf($reportGroup,$current); ?>">
          <i class="fas fa-chart-line"></i> Báo cáo thống kê
        </a>
      </li>
      <?php endif; ?>

      <li>
        <a href="../index.php" class="nav-link">
          <i class="fas fa-home"></i> Về trang chủ
        </a>
      </li>
      <li>
        <a href="../dangxuat.php" class="nav-link">
          <i class="fas fa-right-from-bracket"></i> Đăng xuất
        </a>
      </li>
    </ul>
  </aside>

  <!-- MAIN -->
  <div class="app-main">
    <!-- TOPBAR -->
    <div class="topbar">
      <div class="container-fluid py-2 px-3 d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-3">
          <h5 class="page-title mb-0"><?php echo htmlspecialchars($currentTitle); ?></h5>
          <span class="badge-role"><?php echo htmlspecialchars($displayRole); ?></span>
        </div>
        
        <div class="dropdown">
          <button class="btn btn-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle me-1"></i> <?php echo htmlspecialchars($username); ?>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="quanlythongbao.php"><i class="bi bi-bell me-2"></i>Thông báo</a></li>
            <?php if (isAdmin()): ?>
              <li><a class="dropdown-item" href="cauhinh.php"><i class="bi bi-gear me-2"></i>Cấu hình</a></li>
            <?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="../dangxuat.php"><i class="bi bi-box-arrow-right me-2"></i>Đăng xuất</a></li>
          </ul>
        </div>
      </div>
    </div>

    <!-- CONTENT OUTLET -->
    <div class="app-content container-fluid">
      <!-- Trang con sẽ đặt nội dung vào đây và TỰ ĐÓNG 2 THẺ DIV + body/html ở cuối -->
