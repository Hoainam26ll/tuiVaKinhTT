<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

//  LỌC DỮ LIỆU 
$keyword   = trim($_GET['tukhoa'] ?? '');
$trangThai = trim($_GET['trangthai'] ?? '');

$conditions = [];
$params     = [];

if ($keyword !== '') {
    $conditions[] = "(sp.TenSanPham LIKE ? OR kh.HoVaTen LIKE ? OR kh.SDT LIKE ? OR bh.MaDonHang LIKE ?)";
    $like = "%{$keyword}%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($trangThai !== '') {
    $conditions[] = "bh.TrangThai = ?";
    $params[] = $trangThai;
}

// Query nối bảng để lấy thông tin chi tiết
$sqlList = "SELECT bh.*, sp.TenSanPham, kh.HoVaTen, kh.SDT 
            FROM baohanh bh
            JOIN sanpham sp ON bh.MaSanPham = sp.MaSanPham
            LEFT JOIN khachhang kh ON bh.MaKhachHang = kh.MaKhachHang"; // Dùng LEFT JOIN phòng trường hợp khách bị xóa

if ($conditions) {
    $sqlList .= " WHERE " . implode(' AND ', $conditions);
}
$sqlList .= " ORDER BY bh.NgayKetThuc ASC"; // Sắp xếp cái nào sắp hết hạn lên trước

$stmtList = $pdo->prepare($sqlList);
$stmtList->execute($params);
$rows = $stmtList->fetchAll(PDO::FETCH_ASSOC);

// Chuẩn bị query string để export giữ nguyên filter hiện tại
$exportParams = [
    'tukhoa'    => $keyword,
    'trangthai' => $trangThai,
];
$exportQuery = http_build_query($exportParams);
$exportSuffix = $exportQuery ? ('?' . $exportQuery) : '';

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Tra Cứu Bảo Hành</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        body{background:#f8f9fa; display:flex; min-height:100vh;}
        .noi-dung {flex:1; background:#f8f9fa; padding: 20px;}
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="noi-dung">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="text-primary mb-1">
                    <i class="fa-solid fa-magnifying-glass"></i> Tra Cứu Bảo Hành
                </h4>
                <small class="text-muted">Xem trạng thái bảo hành sản phẩm theo đơn hàng, khách hàng, thời gian...</small>
            </div>
            <div class="d-flex gap-2">
                <!-- Nút xuất PDF -->
                <a href="xuat_baohanh_pdf.php<?php echo $exportSuffix; ?>"
                   class="btn btn-outline-danger btn-sm">
                    <i class="fa-solid fa-file-pdf me-1"></i> Xuất PDF
                </a>
                <!-- Nút xuất Excel -->
                <a href="xuat_baohanh_excel.php<?php echo $exportSuffix; ?>"
                   class="btn btn-outline-success btn-sm">
                    <i class="fa-solid fa-file-excel me-1"></i> Xuất Excel
                </a>
                <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
            </div>
        </div>

        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <form class="row g-3" method="GET">
                    <div class="col-md-5">
                        <input type="text" name="tukhoa" class="form-control" 
                               placeholder="Mã đơn, Tên khách, SĐT, Tên SP..." value="<?= e($keyword) ?>">
                    </div>
                    <div class="col-md-3">
                        <select name="trangthai" class="form-select">
                            <option value="">-- Tất cả trạng thái --</option>
                            <option value="Con Bao Hanh" <?= $trangThai==='Con Bao Hanh'?'selected':'' ?>>Còn Bảo Hành</option>
                            <option value="Het Bao Hanh" <?= $trangThai==='Het Bao Hanh'?'selected':'' ?>>Hết Bảo Hành</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fa-solid fa-filter"></i> Tìm kiếm
                        </button>
                    </div>
                    <div class="col-md-2">
                         <a href="quanlybaohanh.php" class="btn btn-outline-secondary w-100">Đặt lại</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mã BH</th>
                            <th>Mã Đơn</th>
                            <th>Sản Phẩm</th>
                            <th>Khách Hàng</th>
                            <th>Hiệu Lực</th>
                            <th>Trạng Thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): 
                            $isExpired = (strtotime($r['NgayKetThuc']) < time());
                        ?>
                        <tr>
                            <td><strong>#<?= (int)$r['MaBaoHanh'] ?></strong></td>
                            <td>
                                <a href="chitietdonhang.php?id=<?= (int)$r['MaDonHang'] ?>" target="_blank">
                                    #<?= (int)$r['MaDonHang'] ?>
                                </a>
                            </td>
                            <td>
                                <span class="text-primary fw-bold"><?= e($r['TenSanPham']) ?></span>
                            </td>
                            <td>
                                <div><?= e($r['HoVaTen'] ?? '---') ?></div>
                                <small class="text-muted"><?= e($r['SDT'] ?? '') ?></small>
                            </td>
                            <td>
                                <small>
                                    BĐ: <?= date('d/m/Y', strtotime($r['NgayBatDau'])) ?><br>
                                    KT: <span class="<?= $isExpired ? 'text-danger fw-bold' : 'text-success fw-bold' ?>">
                                        <?= date('d/m/Y', strtotime($r['NgayKetThuc'])) ?>
                                    </span>
                                </small>
                            </td>
                            <td>
                                <?php if($r['TrangThai'] === 'Con Bao Hanh'): ?>
                                    <span class="badge bg-success">Đang bảo hành</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Hết hạn</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($rows)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    Không tìm thấy dữ liệu
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
