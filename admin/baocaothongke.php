<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo); // Nhân viên + Quản trị viên đều xem được

// Bật handler lỗi SQL toàn cục
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'baocaothongke.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

$currentRole = $_SESSION['user']['PhanQuyen'] ?? 'KhachHang';
$isAdmin     = ($currentRole === 'QuanTriVien');

if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
if (!function_exists('vnd')) {
    function vnd(float|int $n): string {
        return number_format((float)$n, 0, ',', '.') . '₫';
    }
}

/*  HÀM DÙNG CHUNG  */
function fetchRow(PDO $pdo, string $sql, array $params = []): array {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: [];
}

function fetchAllAssoc(PDO $pdo, string $sql, array $params = []): array {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/*  XỬ LÝ BỘ LỌC THỜI GIAN  */

$today = date('Y-m-d');
$defaultRange = 'month';

$range = $_GET['range'] ?? $defaultRange;
$from  = trim($_GET['from'] ?? '');
$to    = trim($_GET['to'] ?? '');

if ($from !== '' && $to !== '') {
    // Nếu user chọn từ ngày -> đến ngày thì bỏ qua range
    $range = 'custom';
} else {
    // Tự tính from/to theo range
    switch ($range) {
        case 'today':
            $from = $to = $today;
            break;
        case 'week':
            // ISO week: thứ 2 là đầu tuần
            $monday = date('Y-m-d', strtotime('monday this week'));
            $sunday = date('Y-m-d', strtotime('sunday this week'));
            $from = $monday;
            $to   = $sunday;
            break;
        case 'month':
        default:
            $firstDay = date('Y-m-01');
            $lastDay  = date('Y-m-t');
            $from = $firstDay;
            $to   = $lastDay;
            $range = 'month';
            break;
        case 'quarter':
            $month = (int)date('n');
            $year  = (int)date('Y');
            $quarter = (int)ceil($month / 3);
            $startMonth = ($quarter - 1) * 3 + 1;
            $endMonth   = $startMonth + 2;
            $from = sprintf('%04d-%02d-01', $year, $startMonth);
            $to   = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $endMonth)));
            break;
        case 'year':
            $year = date('Y');
            $from = $year . '-01-01';
            $to   = $year . '-12-31';
            break;
        case 'all':
            $from = '';
            $to   = '';
            break;
    }
}

// WHERE cho bảng donhang
$whereDon   = '';
$paramsDon  = [];

if ($from !== '' && $to !== '') {
    $whereDon  = "WHERE DATE(d.NgayMuaHang) BETWEEN :from AND :to";
    $paramsDon = [':from' => $from, ':to' => $to];
}

/*  1. TỔNG HỢP ĐƠN HÀNG & DOANH THU  */

// Tóm tắt đơn hàng theo bộ lọc
$summarySql = "
    SELECT
        COUNT(*) AS so_don,
        SUM(CASE WHEN d.TrangThai <> 'Huy' THEN d.TongTien ELSE 0 END) AS doanh_thu,
        SUM(CASE WHEN d.TrangThai = 'Hoan Thanh' THEN d.TongTien ELSE 0 END) AS doanh_thu_hoan_thanh,
        SUM(CASE WHEN d.TrangThai = 'Huy' THEN d.TongTien ELSE 0 END) AS gia_tri_huy
    FROM donhang d
    $whereDon
";
$summary = fetchRow($pdo, $summarySql, $paramsDon);

$soDon            = (int)($summary['so_don'] ?? 0);
$doanhThu         = (float)($summary['doanh_thu'] ?? 0);
$doanhThuHT       = (float)($summary['doanh_thu_hoan_thanh'] ?? 0);
$giaTriDonHuy     = (float)($summary['gia_tri_huy'] ?? 0);
$avgOrderValue    = $soDon > 0 ? $doanhThu / $soDon : 0;

// Thống kê theo ngày trong khoảng (để xem trend)
$perDaySql = "
    SELECT
        DATE(d.NgayMuaHang) AS Ngay,
        COUNT(*) AS SoDon,
        SUM(CASE WHEN d.TrangThai <> 'Huy' THEN d.TongTien ELSE 0 END) AS DoanhThu
    FROM donhang d
    " . ($whereDon ?: '') . "
    GROUP BY DATE(d.NgayMuaHang)
    ORDER BY Ngay DESC
    LIMIT 30
";
$perDay = fetchAllAssoc($pdo, $perDaySql, $paramsDon);

/*  2. TỒN KHO & TOP 5 SẢN PHẨM  */

// Tổng quan tồn kho
$invTotalProducts = fetchRow($pdo, "SELECT COUNT(*) AS c FROM sanpham");
$invOutOfStock    = fetchRow($pdo, "SELECT COUNT(*) AS c FROM sanpham WHERE SoLuong = 0 OR TrangThai = 'HetHang'");
$invTotalQty      = fetchRow($pdo, "SELECT SUM(SoLuong) AS s FROM sanpham");

$totalProducts   = (int)($invTotalProducts['c'] ?? 0);
$outOfStockCount = (int)($invOutOfStock['c'] ?? 0);
$totalQty        = (int)($invTotalQty['s'] ?? 0);

// Top 5 tồn nhiều nhất
$topInvHigh = fetchAllAssoc(
    $pdo,
    "SELECT MaSanPham, TenSanPham, SoLuong, TrangThai
     FROM sanpham
     ORDER BY SoLuong DESC
     LIMIT 5"
);

// Top 5 sắp hết / tồn ít nhất (nhưng vẫn còn hàng)
$topInvLow = fetchAllAssoc(
    $pdo,
    "SELECT MaSanPham, TenSanPham, SoLuong, TrangThai
     FROM sanpham
     ORDER BY SoLuong ASC
     LIMIT 5"
);

// Top 5 sản phẩm bán chạy theo số lượng trong khoảng ngày
$topBestSellerSql = "
    SELECT 
        sp.MaSanPham,
        sp.TenSanPham,
        SUM(ct.SoLuong) AS SoLuongBan,
        SUM(ct.ThanhTien) AS DoanhThu
    FROM chitiethoadon ct
    JOIN sanpham sp ON sp.MaSanPham = ct.MaSanPham
    JOIN donhang d ON d.MaDonHang = ct.MaDonHang
    " . ($whereDon ? $whereDon . " AND d.TrangThai <> 'Huy'" : "WHERE d.TrangThai <> 'Huy'") . "
    GROUP BY sp.MaSanPham, sp.TenSanPham
    ORDER BY SoLuongBan DESC
    LIMIT 5
";
$topBestSeller = fetchAllAssoc($pdo, $topBestSellerSql, $paramsDon);

// Top 5 khách hàng chi tiêu nhiều nhất (chỉ admin xem)
$topCustomers = [];
if ($isAdmin) {
    $topCustomersSql = "
        SELECT 
            k.MaKhachHang,
            k.HoVaTen,
            COUNT(d.MaDonHang) AS SoDon,
            SUM(CASE WHEN d.TrangThai <> 'Huy' THEN d.TongTien ELSE 0 END) AS TongChiTieu
        FROM khachhang k
        JOIN donhang d ON d.MaKhachHang = k.MaKhachHang
        " . ($whereDon ?: '') . "
        GROUP BY k.MaKhachHang, k.HoVaTen
        ORDER BY TongChiTieu DESC
        LIMIT 5
    ";
    $topCustomers = fetchAllAssoc($pdo, $topCustomersSql, $paramsDon);
}

// Top 5 nhà cung cấp theo số sản phẩm đang bán
$topSuppliersSql = "
    SELECT 
        n.MaNhaCungCap,
        n.TenNhaCungCap,
        COUNT(sp.MaSanPham) AS SoSanPham
    FROM nhacungcap n
    LEFT JOIN sanpham sp ON sp.MaNhaCungCap = n.MaNhaCungCap
    GROUP BY n.MaNhaCungCap, n.TenNhaCungCap
    ORDER BY SoSanPham DESC
    LIMIT 5
";
$topSuppliers = fetchAllAssoc($pdo, $topSuppliersSql);

/*  3. LINK XUẤT BÁO CÁO PDF  */

$queryExport = http_build_query([
    'range' => $range,
    'from'  => $from,
    'to'    => $to,
]);

$pdfExportUrl = 'xuat_baocaothongke_pdf.php?' . $queryExport;

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Báo cáo thống kê - DreamBag</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            min-height: 100vh;
            display: flex;
            margin: 0;
        }
        .sidebar-wrapper {
            min-width: 250px;
            max-width: 250px;
            background: #343a40;
            color: #fff;
        }
        .main-content-wrapper {
            width: 100%;
            padding: 20px;
            overflow-x: hidden;
        }
        .card {
            border: 0;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.08);
        }
        .card-title-small {
            font-size: 0.85rem;
            text-transform: uppercase;
            color: #6c757d;
            letter-spacing: .5px;
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .sidebar-wrapper { display: none; }
            .main-content-wrapper { padding: 10px; }
        }
        .badge-soft {
            background-color: #eef2ff;
            color: #4338ca;
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="main-content-wrapper">
    <div class="container-fluid p-0">

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
            <div>
                <h4 class="mb-0 text-primary">
                    <i class="fa-solid fa-chart-column me-2"></i>Báo cáo thống kê
                </h4>
                <div class="text-muted small">
                    Thời gian: 
                    <?php if ($from && $to): ?>
                        <?= h(date('d/m/Y', strtotime($from))) ?> - <?= h(date('d/m/Y', strtotime($to))) ?>
                    <?php else: ?>
                        Toàn bộ dữ liệu
                    <?php endif; ?>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="?range=today" class="btn btn-sm btn-outline-secondary<?= $range==='today'?' active':''; ?>">Hôm nay</a>
                <a href="?range=week" class="btn btn-sm btn-outline-secondary<?= $range==='week'?' active':''; ?>">Tuần này</a>
                <a href="?range=month" class="btn btn-sm btn-outline-secondary<?= $range==='month'?' active':''; ?>">Tháng này</a>
                <a href="?range=quarter" class="btn btn-sm btn-outline-secondary<?= $range==='quarter'?' active':''; ?>">Quý này</a>
                <a href="?range=year" class="btn btn-sm btn-outline-secondary<?= $range==='year'?' active':''; ?>">Năm nay</a>
                <a href="?range=all" class="btn btn-sm btn-outline-secondary<?= $range==='all'?' active':''; ?>">Tất cả</a>
                <a href="<?= h($pdfExportUrl) ?>" class="btn btn-sm btn-success">
                    <i class="fa-solid fa-file-pdf me-1"></i>Xuất PDF tổng hợp
                </a>
            </div>
        </div>

        <!-- Bộ lọc tùy chọn ngày -->
        <form method="get" class="row g-2 align-items-end mb-4">
            <div class="col-sm-3">
                <label class="form-label small text-muted">Từ ngày</label>
                <input type="date" name="from" value="<?= h($from) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-sm-3">
                <label class="form-label small text-muted">Đến ngày</label>
                <input type="date" name="to" value="<?= h($to) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-sm-3">
                <label class="form-label small text-muted">Khoảng nhanh</label>
                <select name="range" class="form-select form-select-sm">
                    <option value="custom" <?= $range==='custom'?'selected':''; ?>>Tùy chọn</option>
                    <option value="today" <?= $range==='today'?'selected':''; ?>>Hôm nay</option>
                    <option value="week" <?= $range==='week'?'selected':''; ?>>Tuần này</option>
                    <option value="month" <?= $range==='month'?'selected':''; ?>>Tháng này</option>
                    <option value="quarter" <?= $range==='quarter'?'selected':''; ?>>Quý này</option>
                    <option value="year" <?= $range==='year'?'selected':''; ?>>Năm nay</option>
                    <option value="all" <?= $range==='all'?'selected':''; ?>>Tất cả</option>
                </select>
            </div>
            <div class="col-sm-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill">
                    <i class="fa-solid fa-filter me-1"></i>Lọc
                </button>
                <a href="baocaothongke.php" class="btn btn-light btn-sm">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            </div>
        </form>

        <!-- 1. Khối tổng quan đơn hàng & doanh thu -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="card-title-small mb-1">Số đơn hàng</div>
                        <div class="h4 fw-bold mb-0"><?= number_format($soDon) ?></div>
                        <div class="text-muted small mt-1">Bao gồm cả đơn hủy</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="card-title-small mb-1">Doanh thu (trừ đơn hủy)</div>
                        <div class="h4 fw-bold text-success mb-0"><?= vnd($doanhThu) ?></div>
                        <div class="text-muted small mt-1">Tổng tiền đơn trạng thái khác "Hủy"</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="card-title-small mb-1">Giá trị đơn hoàn thành</div>
                        <div class="h4 fw-bold text-primary mb-0"><?= vnd($doanhThuHT) ?></div>
                        <div class="text-muted small mt-1">Trạng thái "Hoàn thành"</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="card-title-small mb-1">Đơn hủy</div>
                        <div class="h4 fw-bold text-danger mb-0"><?= vnd($giaTriDonHuy) ?></div>
                        <div class="text-muted small mt-1">Tổng giá trị các đơn bị hủy</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 1b. Thống kê theo ngày -->
        <div class="card mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="m-0 fw-bold text-secondary">
                    <i class="fa-solid fa-calendar-day me-1"></i>Thống kê đơn hàng theo ngày
                </h6>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light">
                    <tr>
                        <th>Ngày</th>
                        <th class="text-end">Số đơn</th>
                        <th class="text-end">Doanh thu (trừ hủy)</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($perDay): ?>
                        <?php foreach ($perDay as $row): ?>
                            <tr>
                                <td><?= h(date('d/m/Y', strtotime($row['Ngay']))) ?></td>
                                <td class="text-end"><?= number_format((int)$row['SoDon']) ?></td>
                                <td class="text-end"><?= vnd((float)$row['DoanhThu']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" class="text-center text-muted py-3">Không có đơn hàng trong khoảng này</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 2. Tồn kho & top sản phẩm -->
        <div class="row g-3 mb-4">
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-white py-3">
                        <h6 class="m-0 fw-bold text-secondary">
                            <i class="fa-solid fa-warehouse me-1"></i>Tổng quan tồn kho
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="small text-muted">Số lượng mặt hàng</span>
                            <span class="fw-bold"><?= number_format($totalProducts) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="small text-muted">Tổng số lượng tồn</span>
                            <span class="fw-bold"><?= number_format($totalQty) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="small text-muted">Sản phẩm hết hàng</span>
                            <span class="fw-bold text-danger"><?= number_format($outOfStockCount) ?></span>
                        </div>
                        <div class="small text-muted mt-2">
                            * Dựa trên bảng <code>sanpham</code> (SoLuong, TrangThai).
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-white py-3">
                        <h6 class="m-0 fw-bold text-secondary">Top 5 tồn kho nhiều nhất</h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>Sản phẩm</th>
                                <th class="text-end">SL tồn</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if ($topInvHigh): ?>
                                <?php foreach ($topInvHigh as $sp): ?>
                                    <tr>
                                        <td><?= h($sp['TenSanPham']) ?></td>
                                        <td class="text-end"><?= number_format((int)$sp['SoLuong']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="2" class="text-center text-muted py-2">Không có dữ liệu</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-white py-3">
                        <h6 class="m-0 fw-bold text-secondary">Top 5 tồn kho ít nhất</h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>Sản phẩm</th>
                                <th class="text-end">SL tồn</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if ($topInvLow): ?>
                                <?php foreach ($topInvLow as $sp): ?>
                                    <tr>
                                        <td><?= h($sp['TenSanPham']) ?></td>
                                        <td class="text-end"><?= number_format((int)$sp['SoLuong']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="2" class="text-center text-muted py-2">Không có dữ liệu</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2b. Top bán chạy, khách hàng, nhà cung cấp -->
        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header bg-white py-3">
                        <h6 class="m-0 fw-bold text-secondary">🔥 Top 5 sản phẩm bán chạy (theo khoảng ngày)</h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>Sản phẩm</th>
                                <th class="text-end">SL bán</th>
                                <th class="text-end">Doanh thu</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if ($topBestSeller): ?>
                                <?php foreach ($topBestSeller as $p): ?>
                                    <tr>
                                        <td><?= h($p['TenSanPham']) ?></td>
                                        <td class="text-end fw-bold"><?= number_format((int)$p['SoLuongBan']) ?></td>
                                        <td class="text-end text-success"><?= vnd((float)$p['DoanhThu']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="3" class="text-center text-muted py-2">Chưa có dữ liệu trong khoảng này</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 fw-bold text-secondary">🏬 Top 5 nhà cung cấp theo số lượng sản phẩm</h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>Nhà cung cấp</th>
                                <th class="text-end">Sản phẩm đang bán</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if ($topSuppliers): ?>
                                <?php foreach ($topSuppliers as $ncc): ?>
                                    <tr>
                                        <td><?= h($ncc['TenNhaCungCap']) ?></td>
                                        <td class="text-end"><?= number_format((int)$ncc['SoSanPham']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="2" class="text-center text-muted py-2">Không có dữ liệu</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($isAdmin): ?>
        <!-- Chỉ admin xem: Top khách hàng -->
        <div class="card mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="m-0 fw-bold text-secondary">👤 Top 5 khách hàng chi tiêu nhiều nhất</h6>
                <span class="badge badge-soft">Chỉ Quản trị viên</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>Khách hàng</th>
                        <th class="text-end">Số đơn</th>
                        <th class="text-end">Tổng chi tiêu</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($topCustomers): ?>
                        <?php foreach ($topCustomers as $kh): ?>
                            <tr>
                                <td><?= h($kh['HoVaTen']) ?></td>
                                <td class="text-end"><?= number_format((int)$kh['SoDon']) ?></td>
                                <td class="text-end fw-bold text-success"><?= vnd((float)$kh['TongChiTieu']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="3" class="text-center text-muted py-2">Không có dữ liệu</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Gợi ý: link sang các file xuất chi tiết từng mảng (sẵn có) -->
        <div class="card bg-light border-0 mt-3 mb-5">
            <div class="card-body small text-muted">
                <strong><i class="fa-solid fa-circle-info me-1"></i>Gợi ý:</strong>
                Bạn có thể dùng thêm các file xuất chi tiết đã có sẵn như
                <code>xuat_sanpham_excel.php</code>,
                <code>xuat_donhang_excel.php</code>,
                <code>xuat_khachhang_excel.php</code>, ...
                để lấy dữ liệu chi tiết theo từng bảng khi cần.
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
