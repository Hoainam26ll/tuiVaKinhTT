<?php
declare(strict_types=1);

// Dashboard thống kê tổng quan
require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/*  Helpers thống kê  */
function fetch_int(PDO $pdo, string $sql, array $params = []): int {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return (int)($v ?? 0);
}

function fetch_float(PDO $pdo, string $sql, array $params = []): float {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return (float)($v ?? 0.0);
}

$currentUser = $_SESSION['user']['TenDangNhap'] ?? 'User';
$currentRole = $_SESSION['user']['PhanQuyen']   ?? 'KhachHang';
$isAdmin     = ($currentRole === 'QuanTriVien');

/*  KHỐI 1: Thống kê nhanh  */
$totalOrders    = fetch_int($pdo, "SELECT COUNT(*) FROM donhang");
$totalCustomers = fetch_int($pdo, "SELECT COUNT(*) FROM khachhang");
$totalProducts  = fetch_int($pdo, "SELECT COUNT(*) FROM sanpham");
$activePromos   = fetch_int($pdo, "SELECT COUNT(*) FROM khuyenmai WHERE TrangThai = 'HoatDong' AND NgayBatDau <= CURDATE() AND NgayKetThuc >= CURDATE()");

$totalEmployees = 0;
if ($isAdmin) {
    $totalEmployees = fetch_int($pdo, "SELECT COUNT(*) FROM nhanvien");
}

/*  KHỐI 2: Trạng thái đơn & Dịch vụ (CSDL MỚI)  */
// Đơn hàng
$pendingOrders   = fetch_int($pdo, "SELECT COUNT(*) FROM donhang WHERE TrangThai = 'Cho Xac Nhan'");
$shippedOrders   = fetch_int($pdo, "SELECT COUNT(*) FROM donhang WHERE TrangThai = 'Dang Giao'");
$deliveredOrders = fetch_int($pdo, "SELECT COUNT(*) FROM donhang WHERE TrangThai = 'Hoan Thanh'");
$canceledOrders  = fetch_int($pdo, "SELECT COUNT(*) FROM donhang WHERE TrangThai = 'Huy'");

// Yêu cầu dịch vụ (Thay thế Đổi trả/Bảo hành cũ)
$ycMoi = fetch_int($pdo, "SELECT COUNT(*) FROM yeucau_dichvu WHERE TrangThai = 'MoiTiepNhan'");
$ycXuLy = fetch_int($pdo, "SELECT COUNT(*) FROM yeucau_dichvu WHERE TrangThai = 'DangXuLy'");

// Bảo hành (Phiếu hết hạn)
$bhHetHan = fetch_int($pdo, "SELECT COUNT(*) FROM baohanh WHERE TrangThai = 'Het Bao Hanh'");

/*  KHỐI 3: Doanh thu  */
$revenueTotal   = fetch_float($pdo, "SELECT SUM(TongTien) FROM donhang WHERE TrangThai <> 'Huy'");
$revenueYear    = fetch_float($pdo, "SELECT SUM(TongTien) FROM donhang WHERE YEAR(NgayMuaHang) = YEAR(CURDATE()) AND TrangThai <> 'Huy'");
$revenueQuarter = fetch_float($pdo, "SELECT SUM(TongTien) FROM donhang WHERE YEAR(NgayMuaHang) = YEAR(CURDATE()) AND QUARTER(NgayMuaHang) = QUARTER(CURDATE()) AND TrangThai <> 'Huy'");
$revenueMonth   = fetch_float($pdo, "SELECT SUM(TongTien) FROM donhang WHERE YEAR(NgayMuaHang) = YEAR(CURDATE()) AND MONTH(NgayMuaHang) = MONTH(CURDATE()) AND TrangThai <> 'Huy'");
$revenueWeek    = fetch_float($pdo, "SELECT SUM(TongTien) FROM donhang WHERE YEARWEEK(NgayMuaHang, 1) = YEARWEEK(CURDATE(), 1) AND TrangThai <> 'Huy'");
$revenueDay     = fetch_float($pdo, "SELECT SUM(TongTien) FROM donhang WHERE DATE(NgayMuaHang) = CURDATE() AND TrangThai <> 'Huy'");

/*  KHỐI 4: Top SP & Đơn mới  */
// Top 5 bán chạy
$topProducts = $pdo->query("
    SELECT sp.TenSanPham, COALESCE(SUM(ct.SoLuong),0) AS SoLuongBan, COALESCE(SUM(ct.ThanhTien),0) AS DoanhThu
    FROM sanpham sp LEFT JOIN chitiethoadon ct ON ct.MaSanPham = sp.MaSanPham
    GROUP BY sp.MaSanPham, sp.TenSanPham ORDER BY SoLuongBan DESC LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// 5 đơn mới nhất
$latestOrders = $pdo->query("
    SELECT d.MaDonHang, d.NgayMuaHang, d.TongTien, d.TrangThai, k.HoVaTen
    FROM donhang d LEFT JOIN khachhang k ON k.MaKhachHang = d.MaKhachHang
    ORDER BY d.NgayMuaHang DESC LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1"> <title>Dashboard - DreamBag Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        /* Layout Flexbox toàn trang */
        body { 
            background-color: #f8f9fa; 
            min-height: 100vh; 
            display: flex; 
            margin: 0; 
        }
        
        /* Sidebar cố định bên trái */
        .sidebar-wrapper {
            min-width: 250px;
            max-width: 250px;
            background: #343a40;
            color: #fff;
            transition: all 0.3s;
        }

        /* Nội dung chính tự động giãn */
        .main-content-wrapper {
            width: 100%;
            padding: 20px;
            overflow-x: hidden; /* Tránh thanh cuộn ngang */
        }

        /* Card Style */
        .card { border: 0; box-shadow: 0 2px 10px rgba(0,0,0,0.03); border-radius: 12px; transition: transform 0.2s; }
        .card:hover { transform: translateY(-3px); }
        .card-title { font-size: 0.85rem; text-transform: uppercase; color: #6c757d; letter-spacing: 0.5px; font-weight: 600; }
        .stat-value { font-size: 1.6rem; font-weight: 700; color: #212529; }
        .stat-icon { font-size: 2.2rem; opacity: 0.2; position: absolute; right: 20px; top: 20px; }
        
        /* Responsive Mobile */
        @media (max-width: 768px) {
            .sidebar-wrapper { display: none; } /* Ẩn sidebar trên mobile (cần nút toggle nếu muốn hiện lại) */
            .main-content-wrapper { padding: 10px; }
            .stat-value { font-size: 1.4rem; }
        }
    </style>
</head>
<body>

    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content-wrapper">
        <div class="container-fluid p-0">
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h4 class="mb-0 text-primary"><i class="fa-solid fa-gauge-high me-2"></i>Dashboard</h4>
                <span class="text-muted small">Cập nhật: <?= date('H:i d/m/Y') ?></span>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card h-100 p-3 position-relative border-start border-4 border-primary">
                        <div class="card-title">Đơn hàng</div>
                        <div class="stat-value"><?= number_format($totalOrders) ?></div>
                        <i class="fa-solid fa-cart-shopping stat-icon text-primary"></i>
                        <a href="quanlydonhang.php" class="stretched-link text-decoration-none text-muted small mt-2 d-block">Xem chi tiết &rarr;</a>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card h-100 p-3 position-relative border-start border-4 border-success">
                        <div class="card-title">Khách hàng</div>
                        <div class="stat-value"><?= number_format($totalCustomers) ?></div>
                        <i class="fa-solid fa-users stat-icon text-success"></i>
                        <a href="danhsachkhachhang.php" class="stretched-link text-decoration-none text-muted small mt-2 d-block">Xem danh sách &rarr;</a>
                    </div>
                </div>
                <?php if ($isAdmin): ?>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card h-100 p-3 position-relative border-start border-4 border-danger">
                        <div class="card-title">Nhân viên</div>
                        <div class="stat-value"><?= number_format($totalEmployees) ?></div>
                        <i class="fa-solid fa-user-tie stat-icon text-danger"></i>
                        <a href="quanlynhanvien.php" class="stretched-link text-decoration-none text-muted small mt-2 d-block">Quản lý &rarr;</a>
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card h-100 p-3 position-relative border-start border-4 border-warning">
                        <div class="card-title">Khuyến mãi</div>
                        <div class="stat-value"><?= number_format($activePromos) ?></div>
                        <i class="fa-solid fa-tags stat-icon text-warning"></i>
                        <a href="quanlykhuyenmai.php" class="stretched-link text-decoration-none text-muted small mt-2 d-block">Đang chạy &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-lg-8">
                    <div class="card h-100">
                        <div class="card-header bg-white py-3">
                            <h6 class="m-0 font-weight-bold text-primary"><i class="fa-solid fa-list-check me-1"></i> Trạng thái đơn hàng</h6>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-3 border-end">
                                    <div class="h4 fw-bold text-warning mb-0"><?= $pendingOrders ?></div>
                                    <div class="small text-muted">Chờ xử lý</div>
                                </div>
                                <div class="col-3 border-end">
                                    <div class="h4 fw-bold text-info mb-0"><?= $shippedOrders ?></div>
                                    <div class="small text-muted">Đang giao</div>
                                </div>
                                <div class="col-3 border-end">
                                    <div class="h4 fw-bold text-success mb-0"><?= $deliveredOrders ?></div>
                                    <div class="small text-muted">Hoàn thành</div>
                                </div>
                                <div class="col-3">
                                    <div class="h4 fw-bold text-danger mb-0"><?= $canceledOrders ?></div>
                                    <div class="small text-muted">Đã hủy</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card h-100">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold text-danger"><i class="fa-solid fa-headset me-1"></i> Yêu cầu dịch vụ</h6>
                            <a href="quanlyyeucau.php" class="btn btn-sm btn-light">Chi tiết</a>
                        </div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span><i class="fa-solid fa-bell text-warning me-2"></i>Mới tiếp nhận</span>
                                <span class="badge bg-warning text-dark rounded-pill"><?= $ycMoi ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span><i class="fa-solid fa-screwdriver-wrench text-info me-2"></i>Đang xử lý</span>
                                <span class="badge bg-info rounded-pill"><?= $ycXuLy ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span><i class="fa-solid fa-clock text-secondary me-2"></i>Hết hạn BH</span>
                                <span class="badge bg-secondary rounded-pill"><?= $bhHetHan ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="m-0 font-weight-bold text-success"><i class="fa-solid fa-sack-dollar me-1"></i> Doanh thu bán hàng</h6>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="p-3 border rounded bg-light">
                                <div class="text-muted small text-uppercase">Hôm nay</div>
                                <div class="h5 mb-0 fw-bold text-success"><?= number_format($revenueDay, 0, ',', '.') ?>₫</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="p-3 border rounded">
                                <div class="text-muted small text-uppercase">Tuần này</div>
                                <div class="h5 mb-0 fw-bold"><?= number_format($revenueWeek, 0, ',', '.') ?>₫</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="p-3 border rounded">
                                <div class="text-muted small text-uppercase">Tháng này</div>
                                <div class="h5 mb-0 fw-bold"><?= number_format($revenueMonth, 0, ',', '.') ?>₫</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="p-3 border rounded">
                                <div class="text-muted small text-uppercase">Quý này</div>
                                <div class="h5 mb-0 fw-bold"><?= number_format($revenueQuarter, 0, ',', '.') ?>₫</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="p-3 border rounded bg-light">
                                <div class="text-muted small text-uppercase">Năm nay</div>
                                <div class="h5 mb-0 fw-bold text-primary"><?= number_format($revenueYear, 0, ',', '.') ?>₫</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="p-3 border rounded">
                                <div class="text-muted small text-uppercase">Tổng cộng</div>
                                <div class="h5 mb-0 fw-bold"><?= number_format($revenueTotal, 0, ',', '.') ?>₫</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-header bg-white py-3">
                            <h6 class="m-0 font-weight-bold text-dark">🔥 Top 5 Sản phẩm bán chạy</h6>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Sản phẩm</th>
                                        <th class="text-end">SL</th>
                                        <th class="text-end">Doanh thu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($topProducts as $p): ?>
                                    <tr>
                                        <td class="text-truncate" style="max-width: 200px;"><?= htmlspecialchars($p['TenSanPham']) ?></td>
                                        <td class="text-end fw-bold"><?= number_format((int)$p['SoLuongBan']) ?></td>
                                        <td class="text-end text-success"><?= number_format((float)$p['DoanhThu'], 0, ',', '.') ?>₫</td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if(empty($topProducts)) echo '<tr><td colspan="3" class="text-center py-3 text-muted">Chưa có dữ liệu</td></tr>'; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-header bg-white py-3">
                            <h6 class="m-0 font-weight-bold text-dark">🆕 5 Đơn hàng mới nhất</h6>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Mã</th>
                                        <th>Khách</th>
                                        <th>Ngày</th>
                                        <th class="text-end">Tiền</th>
                                        <th>Trạng thái</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($latestOrders as $o): ?>
                                    <tr>
                                        <td><a href="quanlydonhang.php" class="text-decoration-none fw-bold">#<?= $o['MaDonHang'] ?></a></td>
                                        <td class="text-truncate" style="max-width: 120px;"><?= htmlspecialchars($o['HoVaTen'] ?? 'Guest') ?></td>
                                        <td class="small text-muted"><?= date('d/m', strtotime($o['NgayMuaHang'])) ?></td>
                                        <td class="text-end fw-bold"><?= number_format((float)$o['TongTien'], 0, ',', '.') ?></td>
                                        <td>
                                            <?php 
                                                $cls = 'secondary';
                                                if($o['TrangThai']=='Cho Xac Nhan') $cls='warning text-dark';
                                                elseif($o['TrangThai']=='Hoan Thanh') $cls='success';
                                                elseif($o['TrangThai']=='Dang Giao') $cls='info text-dark';
                                                elseif($o['TrangThai']=='Huy') $cls='danger';
                                            ?>
                                            <span class="badge bg-<?= $cls ?>"><?= $o['TrangThai'] ?></span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if(empty($latestOrders)) echo '<tr><td colspan="5" class="text-center py-3 text-muted">Chưa có đơn hàng</td></tr>'; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-4 mb-5">
                <div class="card bg-light border-0">
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <span class="fw-bold text-secondary me-2"><i class="fa-solid fa-bolt"></i> Truy cập nhanh:</span>
                            <a href="themsanpham.php" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-plus"></i> Thêm SP</a>
                            <a href="themkhuyenmai.php" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-percent"></i> Tạo KM</a>
                            <a href="quanlyyeucau.php" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-headset"></i> CSKH</a>
                            <a href="quanlythongbao.php" class="btn btn-sm btn-outline-info"><i class="fa-solid fa-bell"></i> Thông báo</a>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>