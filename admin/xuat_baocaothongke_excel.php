<?php
declare(strict_types=1);
// admin/baocaothongke.php
require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// --- BỘ LỌC ---
$endDate   = $_GET['to_date'] ?? date('Y-m-d');
$startDate = $_GET['from_date'] ?? date('Y-m-d', strtotime('-30 days'));
$currentTab = $_GET['tab'] ?? 'dashboard'; 

// --- LOGIC TRUY VẤN ---

// 1. Top 5 Sản phẩm bán chạy (Theo số lượng)
function getTop5Products(PDO $pdo, $s, $e) {
    return $pdo->prepare("SELECT sp.TenSanPham, SUM(ct.SoLuong) as SL, SUM(ct.ThanhTien) as Tien 
        FROM chitiethoadon ct JOIN sanpham sp ON ct.MaSanPham = sp.MaSanPham 
        JOIN donhang dh ON ct.MaDonHang = dh.MaDonHang 
        WHERE dh.TrangThai != 'Huy' AND DATE(dh.NgayMuaHang) BETWEEN ? AND ? 
        GROUP BY sp.MaSanPham ORDER BY SL DESC LIMIT 5");
}

// 2. Thống kê kho (Hết hàng & Sắp hết)
function getInventoryStats(PDO $pdo) {
    $outOfStock = $pdo->query("SELECT * FROM sanpham WHERE SoLuong = 0")->fetchAll(PDO::FETCH_ASSOC);
    $lowStock   = $pdo->query("SELECT * FROM sanpham WHERE SoLuong > 0 AND SoLuong <= 10")->fetchAll(PDO::FETCH_ASSOC);
    return ['out' => $outOfStock, 'low' => $lowStock];
}

// 3. Thống kê đơn hàng theo ngày
function getDailyStats(PDO $pdo, $s, $e) {
    $sql = "SELECT DATE(NgayMuaHang) as Ngay, COUNT(*) as Don, SUM(CASE WHEN TrangThai!='Huy' THEN TongTien ELSE 0 END) as Rev 
            FROM donhang WHERE DATE(NgayMuaHang) BETWEEN ? AND ? GROUP BY DATE(NgayMuaHang) ORDER BY Ngay ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$s, $e]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$stmtTop5 = getTop5Products($pdo, $startDate, $endDate);
$stmtTop5->execute([$startDate, $endDate]);
$top5Products = $stmtTop5->fetchAll(PDO::FETCH_ASSOC);

$inventory = getInventoryStats($pdo);
$dailyStats = getDailyStats($pdo, $startDate, $endDate);

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Thống kê & Báo cáo - DreamBag</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { background: #f0f2f5; font-family: 'Segoe UI', sans-serif; }
        .card-dashboard { border: none; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card-header { background: white; border-bottom: 1px solid #eee; font-weight: 600; padding: 15px; border-radius: 10px 10px 0 0 !important; }
        .icon-box { width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; border-radius: 50%; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content p-4" style="margin-left: 250px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h3><i class="fa-solid fa-chart-simple text-primary me-2"></i>Báo cáo & Thống kê</h3>
            <a href="xuat_baocao_tonghop.php?from_date=<?= $startDate ?>&to_date=<?= $endDate ?>" target="_blank" class="btn btn-danger shadow-sm">
                <i class="fa-solid fa-file-pdf me-2"></i>Xuất Báo Cáo Tổng Hợp (PDF)
            </a>
        </div>

        <div class="card card-dashboard p-3 mb-4">
            <form class="row g-3 align-items-end" method="GET">
                <input type="hidden" name="tab" value="<?= $currentTab ?>">
                <div class="col-md-3">
                    <label class="form-label">Từ ngày</label>
                    <input type="date" name="from_date" class="form-control" value="<?= $startDate ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Đến ngày</label>
                    <input type="date" name="to_date" class="form-control" value="<?= $endDate ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="fa-solid fa-filter"></i> Lọc dữ liệu</button>
                </div>
            </form>
        </div>

        <ul class="nav nav-pills mb-3" id="pills-tab">
            <li class="nav-item"><a class="nav-link <?= $currentTab=='dashboard'?'active':'' ?>" href="?tab=dashboard">Tổng quan & Top 5</a></li>
            <li class="nav-item"><a class="nav-link <?= $currentTab=='inventory'?'active':'' ?>" href="?tab=inventory">Kho hàng & Tồn kho</a></li>
            <li class="nav-item"><a class="nav-link <?= $currentTab=='daily'?'active':'' ?>" href="?tab=daily">Doanh số theo ngày</a></li>
        </ul>

        <?php if($currentTab == 'dashboard'): ?>
        <div class="row">
            <div class="col-md-6">
                <div class="card card-dashboard h-100">
                    <div class="card-header d-flex justify-content-between">
                        <span>🏆 Top 5 Sản phẩm bán chạy nhất</span>
                        <a href="xuat_excel.php?type=top_sanpham&start=<?=$startDate?>&end=<?=$endDate?>" class="btn btn-sm btn-success"><i class="fa-solid fa-file-excel"></i> Excel</a>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-striped mb-0">
                            <thead><tr><th>Sản phẩm</th><th class="text-center">SL Bán</th><th class="text-end">Doanh thu</th></tr></thead>
                            <tbody>
                                <?php foreach($top5Products as $p): ?>
                                <tr>
                                    <td><?= htmlspecialchars($p['TenSanPham']) ?></td>
                                    <td class="text-center fw-bold text-primary"><?= $p['SL'] ?></td>
                                    <td class="text-end"><?= number_format($p['Tien'], 0, ',', '.') ?>₫</td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            </div>
        <?php endif; ?>

        <?php if($currentTab == 'inventory'): ?>
        <div class="card card-dashboard">
            <div class="card-header d-flex justify-content-between">
                <span class="text-danger fw-bold"><i class="fa-solid fa-triangle-exclamation"></i> Cảnh báo tồn kho</span>
                <a href="xuat_excel.php?type=sanpham_tonkho" class="btn btn-sm btn-success"><i class="fa-solid fa-file-excel"></i> Xuất Excel Kho</a>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <h6 class="text-danger border-bottom pb-2">Đã hết hàng (Stock = 0)</h6>
                        <ul class="list-group list-group-flush">
                            <?php foreach($inventory['out'] as $p): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <?= $p['TenSanPham'] ?>
                                    <span class="badge bg-danger rounded-pill">Hết hàng</span>
                                </li>
                            <?php endforeach; ?>
                            <?php if(empty($inventory['out'])) echo '<li class="text-muted small">Không có sản phẩm hết hàng</li>'; ?>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-warning border-bottom pb-2">Sắp hết hàng (Stock <= 10)</h6>
                        <ul class="list-group list-group-flush">
                            <?php foreach($inventory['low'] as $p): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <?= $p['TenSanPham'] ?>
                                    <span class="badge bg-warning text-dark rounded-pill">Còn <?= $p['SoLuong'] ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if($currentTab == 'daily'): ?>
        <div class="card card-dashboard">
            <div class="card-header d-flex justify-content-between">
                <span>📈 Hiệu suất kinh doanh theo ngày</span>
                <a href="xuat_excel.php?type=doanhthu_ngay&start=<?=$startDate?>&end=<?=$endDate?>" class="btn btn-sm btn-success"><i class="fa-solid fa-file-excel"></i> Excel</a>
            </div>
            <div class="card-body">
                <canvas id="dailyChart" style="max-height: 400px;"></canvas>
                <div class="table-responsive mt-3">
                    <table class="table table-bordered table-sm">
                        <thead><tr><th>Ngày</th><th>Số đơn</th><th>Doanh thu</th></tr></thead>
                        <tbody>
                            <?php foreach($dailyStats as $d): ?>
                            <tr>
                                <td><?= date('d/m/Y', strtotime($d['Ngay'])) ?></td>
                                <td><?= $d['Don'] ?></td>
                                <td><?= number_format($d['Rev'],0,',','.') ?>₫</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <script>
            const ctx = document.getElementById('dailyChart');
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: <?= json_encode(array_column($dailyStats, 'Ngay')) ?>,
                    datasets: [{
                        label: 'Doanh thu (VNĐ)',
                        data: <?= json_encode(array_column($dailyStats, 'Rev')) ?>,
                        borderColor: '#0d6efd', tension: 0.3, fill: true
                    }]
                }
            });
        </script>
        <?php endif; ?>

    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>