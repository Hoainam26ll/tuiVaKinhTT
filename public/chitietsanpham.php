<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/connect.php';

/* ===================== HELPER FUNCTIONS ===================== */


if (!function_exists('h')) {
    function h($s): string {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('vnd')) {
    function vnd(float $n): string {
        return number_format($n, 0, ',', '.') . '₫';
    }
}

if (!function_exists('getAvatarUrl')) {
    function getAvatarUrl(?string $fileName): string {
        // Kiểm tra ảnh trong thư mục uploads/avatars hoặc images
        if (!empty($fileName)) {
             if (file_exists(__DIR__ . '/uploads/avatars/' . $fileName)) {
                 return 'uploads/avatars/' . $fileName;
             }
             if (file_exists(__DIR__ . '/images/' . $fileName)) {
                 return 'images/' . $fileName;
             }
        }
        return 'images/default-user.png'; 
    }
}

if (!$pdo instanceof PDO) {
    die('Không thể kết nối CSDL');
}

/* ===================== 1. LẤY ID SẢN PHẨM ===================== */
if (!isset($_GET['id']) || !ctype_digit((string)$_GET['id'])) {
    header("Location: sanpham.php");
    exit();
}
$productId = (int) $_GET['id'];

/* ===================== 2. LẤY THÔNG TIN SẢN PHẨM & KHUYẾN MÃI ===================== */
// Join bảng khuyenmai để tính giá chính xác
$sql = "SELECT sp.*, 
               dm.TenDanhMucSanPham, 
               ncc.TenNhaCungCap,
               km.TenKhuyenMai, km.Loai AS KMLoai, km.GiaTri AS KMGiaTri, km.NgayKetThuc AS KMNgayKetThuc
        FROM sanpham sp
        JOIN danhmucsanpham dm ON sp.MaDanhMucSanPham = dm.MaDanhMucSanPham
        LEFT JOIN nhacungcap ncc ON sp.MaNhaCungCap = ncc.MaNhaCungCap
        LEFT JOIN khuyenmai km ON sp.MaKhuyenMai = km.MaKhuyenMai
        WHERE sp.MaSanPham = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$productId]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    // Sản phẩm không tồn tại
    header("Location: sanpham.php");
    exit();
}

/* ===================== 3. ẢNH PHỤ ===================== */
$imgSql = "SELECT DuongDan, AltText
           FROM hinhanhsanpham
           WHERE MaSanPham = ? AND TrangThai = 'HienThi'
           ORDER BY ThuTu, MaHinh";
$imgStmt = $pdo->prepare($imgSql);
$imgStmt->execute([$productId]);
$extraImages = $imgStmt->fetchAll(PDO::FETCH_ASSOC);

/* ===================== 4. TÍNH GIÁ KHUYẾN MÃI ===================== */
$price = (float)$product['Gia'];
$finalPrice = $price;
$discountPercent = 0;
$isPromoActive = false;

// Logic tính khuyến mãi dựa trên bảng khuyenmai trong SQL Dump
if (!empty($product['MaKhuyenMai']) && !empty($product['KMLoai'])) {
    // Kiểm tra ngày hết hạn
    $isExpired = false;
    if ($product['KMNgayKetThuc'] && strtotime($product['KMNgayKetThuc']) < time()) {
        $isExpired = true;
    }

    if (!$isExpired) {
        $isPromoActive = true;
        $val = (float)$product['KMGiaTri'];
        
        if ($product['KMLoai'] === 'Phan_Tram') {
            // Giảm theo %
            $discountPercent = $val;
            $finalPrice = $price * (1 - $discountPercent / 100);
        } elseif ($product['KMLoai'] === 'SoTien') {
            // Giảm tiền trực tiếp
            $finalPrice = $price - $val;
            if ($finalPrice < 0) $finalPrice = 0;
            // Tính % ảo để hiển thị badge
            if ($price > 0) {
                $discountPercent = round(($val / $price) * 100);
            }
        }
    }
}

/* ===================== 5. XỬ LÝ ẢNH CHÍNH ===================== */
$mainSrc = 'images/no-image.png';
if (!empty($product['HinhAnhChinh'])) {
    $mainSrc = 'images/' . $product['HinhAnhChinh'];
} elseif (!empty($extraImages)) {
    // Nếu bảng hinhanhsanpham lưu tên file (ví dụ sp_abc.png) thì thêm 'images/'
    // Nếu lưu đường dẫn full (uploads/...) thì giữ nguyên. Kiểm tra SQL dump thấy có prefix 'sp_sub...'
    $firstImg = $extraImages[0]['DuongDan'];
    $mainSrc = 'images/' . $firstImg; 
}
$mainAlt = $product['TenSanPham'];

/* ===================== 6. QUYỀN ĐÁNH GIÁ (Logic mua hàng xong mới được review) ===================== */
$currentCustomerId = null;
$canReview         = false;
$reviewSuccess     = '';
$reviewError       = '';

if (isset($_SESSION['user'])) {
    $maTaiKhoan = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);
    // Lấy thông tin khách hàng từ tài khoản
    $stmtKH = $pdo->prepare("SELECT MaKhachHang, HoVaTen, AnhDaiDien FROM khachhang WHERE MaTaiKhoan = ?");
    $stmtKH->execute([$maTaiKhoan]);
    $kh = $stmtKH->fetch(PDO::FETCH_ASSOC);

    if ($kh) {
        $currentCustomerId = (int)$kh['MaKhachHang'];
        
        // Kiểm tra xem khách đã mua sản phẩm này và đơn hàng 'Hoan Thanh' chưa
        $sqlCheckOrder = "SELECT dh.MaDonHang 
                          FROM donhang dh
                          JOIN chitiethoadon ct ON ct.MaDonHang = dh.MaDonHang
                          WHERE dh.MaKhachHang = ? AND ct.MaSanPham = ? AND dh.TrangThai = 'Hoan Thanh'";
        $stmtCheckOrder = $pdo->prepare($sqlCheckOrder);
        $stmtCheckOrder->execute([$currentCustomerId, $productId]);
        if ($stmtCheckOrder->rowCount() > 0) {
            $canReview = true;
        }
    }
}

/* ===================== 7. XỬ LÝ POST ĐÁNH GIÁ ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_action']) && $_POST['review_action'] === 'submit_review') {
    if (!$currentCustomerId || !$canReview) {
        $reviewError = 'Bạn chưa mua sản phẩm này hoặc chưa đăng nhập.';
    } else {
        $soSao   = isset($_POST['rating']) ? (int)$_POST['rating'] : 5;
        $tieuDe  = trim($_POST['title'] ?? '');
        $noiDung = trim($_POST['content'] ?? '');

        if ($soSao < 1 || $soSao > 5) $soSao = 5;

        try {
            // Lấy mã đơn hàng gần nhất để gắn vào review
            $sqlOrder = "SELECT dh.MaDonHang FROM donhang dh
                         JOIN chitiethoadon ct ON ct.MaDonHang = dh.MaDonHang
                         WHERE dh.MaKhachHang = ? AND ct.MaSanPham = ? AND dh.TrangThai = 'Hoan Thanh'
                         ORDER BY dh.NgayMuaHang DESC LIMIT 1";
            $stmtOrder = $pdo->prepare($sqlOrder);
            $stmtOrder->execute([$currentCustomerId, $productId]);
            $maDonHang = $stmtOrder->fetchColumn() ?: null;

            // Kiểm tra xem đã đánh giá đơn này chưa
            $sqlCheck = "SELECT MaDanhGia FROM danhgia_sanpham WHERE MaSanPham = ? AND MaKhachHang = ? AND MaDonHang = ?";
            $stmtCheck = $pdo->prepare($sqlCheck);
            $stmtCheck->execute([$productId, $currentCustomerId, $maDonHang]);
            
            if ($stmtCheck->rowCount() > 0) {
                 $reviewError = 'Bạn đã đánh giá sản phẩm cho đơn hàng này rồi.';
            } else {
                $sqlIns = "INSERT INTO danhgia_sanpham (MaSanPham, MaKhachHang, MaDonHang, SoSao, TieuDe, NoiDung, TrangThai, NgayTao, NgayCapNhat) 
                           VALUES (?, ?, ?, ?, ?, ?, 'ChoDuyet', NOW(), NOW())";
                $pdo->prepare($sqlIns)->execute([$productId, $currentCustomerId, $maDonHang, $soSao, $tieuDe, $noiDung]);
                $reviewSuccess = 'Gửi đánh giá thành công! Đang chờ duyệt.';
            }
        } catch (Throwable $e) {
            $reviewError = 'Lỗi hệ thống: ' . $e->getMessage();
        }
    }
}

/* ===================== 8. THỐNG KÊ SAO & LẤY ĐÁNH GIÁ ===================== */
$ratingSummary = ['count' => 0, 'avg' => 0.0];
$stmtSum = $pdo->prepare("SELECT COUNT(*) as total, AVG(SoSao) as avg_star FROM danhgia_sanpham WHERE MaSanPham = ? AND TrangThai = 'DaDuyet'");
$stmtSum->execute([$productId]);
$sumRow = $stmtSum->fetch(PDO::FETCH_ASSOC);
if ($sumRow && $sumRow['total'] > 0) {
    $ratingSummary['count'] = (int)$sumRow['total'];
    $ratingSummary['avg']   = (float)$sumRow['avg_star'];
}

// Lấy danh sách review đã duyệt
$sqlReviews = "SELECT dg.*, kh.HoVaTen, kh.AnhDaiDien
               FROM danhgia_sanpham dg
               JOIN khachhang kh ON dg.MaKhachHang = kh.MaKhachHang
               WHERE dg.MaSanPham = ? AND dg.TrangThai = 'DaDuyet'
               ORDER BY dg.NgayTao DESC";
$stmtReviews = $pdo->prepare($sqlReviews);
$stmtReviews->execute([$productId]);
$reviews = $stmtReviews->fetchAll(PDO::FETCH_ASSOC);

// Lấy phản hồi (replies)
$repliesByReview = [];
if (!empty($reviews)) {
    $ids = array_column($reviews, 'MaDanhGia');
    if (!empty($ids)) {
        $placeholders = str_repeat('?,', count($ids) - 1) . '?';
        $sqlReplies = "SELECT ph.*, nv.HoVaTen AS TenNhanVien
                       FROM phanhoi_danhgia ph
                       LEFT JOIN nhanvien nv ON ph.MaNhanVien = nv.MaNhanVien
                       WHERE ph.TrangThai = 'HienThi'
                         AND ph.MaDanhGia IN ($placeholders)
                       ORDER BY ph.NgayPhanHoi ASC";
        $stmtReplies = $pdo->prepare($sqlReplies);
        $stmtReplies->execute($ids);
        $allReplies = $stmtReplies->fetchAll(PDO::FETCH_ASSOC);
        foreach ($allReplies as $r) {
            $repliesByReview[(int)$r['MaDanhGia']][] = $r;
        }
    }
}

$pageTitle = $product['TenSanPham'];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title><?= h($pageTitle) ?> - DreamBag</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="css/index.css">
    
    <style>
        body { background: #f8f9fa; }
        .product-container { max-width: 1200px; margin: 30px auto; }
        .card-custom { border: none; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); background: #fff; overflow: hidden; }
        
        .main-img-box { height: 450px; display: flex; align-items: center; justify-content: center; background: #fff; border-bottom: 1px solid #eee; position: relative; }
        .main-img-box img { max-height: 100%; max-width: 100%; object-fit: contain; }
        .thumb-list { padding: 10px; overflow-x: auto; white-space: nowrap; }
        .thumb-btn { width: 70px; height: 70px; border: 2px solid #ddd; border-radius: 8px; margin-right: 8px; padding: 2px; }
        .thumb-btn.active { border-color: #0d6efd; }
        .thumb-btn img { width: 100%; height: 100%; object-fit: cover; border-radius: 6px; }

        .price-tag { font-size: 1.8rem; font-weight: 700; color: #dc3545; }
        .old-price { font-size: 1.1rem; color: #999; text-decoration: line-through; margin-left: 10px; }
        .badge-discount { font-size: 0.9rem; vertical-align: text-top; }
        
        .avatar-circle { width: 45px; height: 45px; border-radius: 50%; object-fit: cover; }
        .reply-box { background: #f0f2f5; border-radius: 8px; padding: 10px; margin-top: 10px; border-left: 3px solid #0d6efd; }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="flex-grow-1">
  <div class="container product-container">
    
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-3">
        <li class="breadcrumb-item"><a href="index.php">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="sanpham.php">Sản phẩm</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= h($product['TenSanPham']) ?></li>
      </ol>
    </nav>

    <?php if (isset($_GET['flash']) && $_GET['flash'] === 'added'): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill"></i> Đã thêm vào giỏ hàng thành công!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card-custom mb-5">
      <div class="row g-0">
        <div class="col-lg-5 border-end">
            <div class="main-img-box">
                <img id="mainImg" src="<?= h($mainSrc) ?>" alt="<?= h($mainAlt) ?>">
                <?php if($isPromoActive): ?>
                    <div class="position-absolute top-0 start-0 m-3 badge bg-danger fs-6">
                        -<?= $discountPercent ?>%
                    </div>
                <?php endif; ?>
            </div>
            <?php if (!empty($extraImages)): ?>
                <div class="thumb-list text-center bg-white">
                    <button class="btn thumb-btn active" data-src="<?= h($mainSrc) ?>">
                        <img src="<?= h($mainSrc) ?>">
                    </button>
                    <?php foreach ($extraImages as $img): 
                        $src = 'images/' . $img['DuongDan']; 
                    ?>
                        <button class="btn thumb-btn" data-src="<?= h($src) ?>">
                            <img src="<?= h($src) ?>">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-7">
            <div class="p-4">
                <h1 class="h3 fw-bold"><?= h($product['TenSanPham']) ?></h1>
                
                <div class="d-flex align-items-center mb-3">
                    <div class="text-warning me-2">
                        <?php 
                            $stars = round($ratingSummary['avg']);
                            for($i=1; $i<=5; $i++) echo ($i <= $stars) ? '<i class="fa-solid fa-star"></i>' : '<i class="fa-regular fa-star"></i>';
                        ?>
                    </div>
                    <span class="text-muted small">(<?= $ratingSummary['count'] ?> đánh giá)</span>
                    <span class="mx-2">|</span>
                    <span class="badge bg-light text-dark border"><?= h($product['TenDanhMucSanPham']) ?></span>
                </div>

                <div class="mb-4">
                    <?php if ($isPromoActive): ?>
                        <span class="price-tag"><?= vnd($finalPrice) ?></span>
                        <span class="old-price"><?= vnd($price) ?></span>
                        <span class="badge bg-danger ms-2">Giảm <?= h($product['TenKhuyenMai']) ?></span>
                    <?php else: ?>
                        <span class="price-tag"><?= vnd($price) ?></span>
                    <?php endif; ?>
                </div>

                <div class="mb-4">
                    <p class="text-muted"><?= nl2br(h($product['MoTa'])) ?></p>
                </div>

                <form action="giohang.php" method="get" class="d-flex gap-3 mb-4 align-items-end">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= $productId ?>">
                    <input type="hidden" name="redirect" value="chitietsanpham.php?id=<?= $productId ?>">
                    
                    <div style="width: 100px;">
                        <label class="form-label fw-semibold small">Số lượng</label>
                        <input type="number" name="qty" class="form-control" value="1" min="1" max="<?= max(1, $product['SoLuong']) ?>">
                    </div>
                    
                    <?php if ($product['TrangThai'] === 'HetHang' || $product['SoLuong'] <= 0): ?>
                        <button type="button" class="btn btn-secondary flex-fill py-2" disabled>
                            Hết hàng
                        </button>
                    <?php else: ?>
                        <button type="submit" class="btn btn-primary flex-fill py-2">
                            <i class="bi bi-cart-plus-fill"></i> Thêm vào giỏ
                        </button>
                    <?php endif; ?>
                </form>

                <div class="bg-light rounded p-3 small">
                    <div class="row mb-2">
                        <div class="col-4 fw-bold text-muted">Thương hiệu:</div>
                        <div class="col-8"><?= h($product['TenNhaCungCap'] ?? 'Đang cập nhật') ?></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-4 fw-bold text-muted">Màu sắc:</div>
                        <div class="col-8"><?= h($product['MauSac'] ?? '—') ?></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-4 fw-bold text-muted">Chất liệu:</div>
                        <div class="col-8"><?= h($product['ChatLieu'] ?? '—') ?></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-4 fw-bold text-muted">Kiểu dáng:</div>
                        <div class="col-8"><?= h($product['KieuDang'] ?? '—') ?></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-4 fw-bold text-muted">Bảo hành:</div>
                        <div class="col-8"><?= h((string)$product['ThoiGianBaoHanh']) ?> tháng
</div>
                    </div>
                    <div class="row">
                        <div class="col-4 fw-bold text-muted">Tình trạng:</div>
                        <div class="col-8">
                            <?php if($product['SoLuong'] > 0): ?>
                                <span class="text-success fw-bold">Còn hàng (<?= $product['SoLuong'] ?>)</span>
                            <?php else: ?>
                                <span class="text-danger fw-bold">Hết hàng</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

            </div>
        </div>
      </div>
    </div>

    <div class="row">
        <div class="col-lg-8 mx-auto">
            <h3 class="mb-4 border-bottom pb-2">Đánh giá khách hàng</h3>

            <div class="card p-4 mb-4 shadow-sm border-0">
                <h5 class="card-title">Viết đánh giá của bạn</h5>
                <?php if ($reviewSuccess) echo "<div class='alert alert-success'>$reviewSuccess</div>"; ?>
                <?php if ($reviewError) echo "<div class='alert alert-danger'>$reviewError</div>"; ?>

                <?php if ($canReview): ?>
                    <form method="post">
                        <input type="hidden" name="review_action" value="submit_review">
                        <div class="mb-3">
                            <label class="form-label me-3 fw-bold">Chọn sao:</label>
                            <?php for($i=1; $i<=5; $i++): ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="rating" id="r<?= $i ?>" value="<?= $i ?>" <?= $i==5?'checked':'' ?>>
                                    <label class="form-check-label text-warning" for="r<?= $i ?>">
                                        <?= $i ?> <i class="fa-solid fa-star"></i>
                                    </label>
                                </div>
                            <?php endfor; ?>
                        </div>
                        <div class="mb-3">
                            <input type="text" name="title" class="form-control" placeholder="Tiêu đề (Ví dụ: Sản phẩm rất tốt)">
                        </div>
                        <div class="mb-3">
                            <textarea name="content" class="form-control" rows="3" placeholder="Chia sẻ cảm nhận của bạn..."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Gửi đánh giá</button>
                    </form>
                <?php else: ?>
                    <div class="alert alert-light border text-center">
                        <i class="bi bi-info-circle"></i> Bạn cần mua sản phẩm này và đơn hàng đã hoàn thành để viết đánh giá.
                        <?php if(!$currentCustomerId): ?>
                            <br><a href="dangnhap.php">Đăng nhập ngay</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (empty($reviews)): ?>
                <div class="text-center text-muted py-4">Chưa có đánh giá nào.</div>
            <?php else: ?>
                <?php foreach ($reviews as $rv): ?>
                    <div class="card mb-3 border-0 shadow-sm">
                        <div class="card-body">
                            <div class="d-flex gap-3">
                          
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between">
                                        <h6 class="fw-bold mb-0"><?= h($rv['HoVaTen']) ?></h6>
                                        <small class="text-muted"><?= date('d/m/Y', strtotime($rv['NgayTao'])) ?></small>
                                    </div>
                                    <div class="text-warning small mb-1">
                                        <?php for($k=1; $k<=5; $k++) echo ($k<=$rv['SoSao']) ? '<i class="fa-solid fa-star"></i>' : '<i class="fa-regular fa-star"></i>'; ?>
                                    </div>
                                    <?php if($rv['TieuDe']): ?>
                                        <div class="fw-semibold text-dark"><?= h($rv['TieuDe']) ?></div>
                                    <?php endif; ?>
                                    <p class="mb-1 text-secondary"><?= nl2br(h($rv['NoiDung'])) ?></p>

                                    <?php if (isset($repliesByReview[$rv['MaDanhGia']])): ?>
                                        <?php foreach ($repliesByReview[$rv['MaDanhGia']] as $rep): ?>
                                            <div class="reply-box">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <strong class="text-primary small">
                                                        <?= h($rep['TenNhanVien'] ?? 'CSKH DreamBag') ?>
                                                        <i class="bi bi-patch-check-fill"></i>
                                                    </strong>
                                                    <small class="text-muted" style="font-size:0.75rem"><?= date('d/m/Y', strtotime($rep['NgayPhanHoi'])) ?></small>
                                                </div>
                                                <div class="small"><?= nl2br(h($rep['NoiDung'])) ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

<script>
    const mainImg = document.getElementById('mainImg');
    const btns = document.querySelectorAll('.thumb-btn');
    
    btns.forEach(btn => {
        btn.addEventListener('click', () => {
            mainImg.src = btn.dataset.src;
            btns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
        });
    });
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>