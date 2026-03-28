<?php
// Trang Túi DreamBag
declare(strict_types=1);

session_start();
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/includes/hero_helper.php';

if (!$pdo instanceof PDO) {
    http_response_code(500);
    exit('Không thể kết nối CSDL');
}

if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
if (!function_exists('vnd')) {
    function vnd(int|float $n): string {
        return number_format((float)$n, 0, ',', '.') . '₫';
    }
}

// Hero TRANG TÚI
$heroBanners = getActiveHeroBanners($pdo, 'TUI');

// Form tư vấn
$lead_success = '';
$lead_error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lead_submit'])) {
    $hoten   = trim($_POST['HoTen'] ?? '');
    $sdt     = trim($_POST['SoDienThoai'] ?? '');
    $email   = trim($_POST['Email'] ?? '');
    $noidung = trim($_POST['NoiDung'] ?? '');

    if ($hoten === '' || $sdt === '' || $email === '') {
        $lead_error = 'Vui lòng nhập đầy đủ Họ tên, Số điện thoại và Email.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $lead_error = 'Email không hợp lệ. Vui lòng kiểm tra lại.';
    } else {
        try {
            $sqlLead = "
                INSERT INTO dangky_tuvan (HoTen, SoDienThoai, Email, NoiDung, Kenh)
                VALUES (:ten, :sdt, :email, :noidung, 'Website')
            ";
            $st = $pdo->prepare($sqlLead);
            $st->execute([
                ':ten'     => $hoten,
                ':sdt'     => $sdt,
                ':email'   => $email,
                ':noidung' => ($noidung !== '' ? $noidung : null),
            ]);
            $lead_success = 'Cảm ơn bạn đã để lại thông tin. Nhân viên DreamBag sẽ liên hệ sớm.';
        } catch (Throwable $e) {
            $lead_error = 'Có lỗi khi gửi thông tin. Vui lòng thử lại sau.';
        }
    }
}

// Color map
$colorMap = [
    'Đen'=>'#000000','Trắng'=>'#ffffff','Xám'=>'#808080','Ghi'=>'#9e9e9e','Bạc'=>'#c0c0c0',
    'Vàng'=>'#ffd700','Vàng nhạt'=>'#fff59d','Vàng gold'=>'#daa520',
    'Nâu'=>'#8b4513','Nâu đất'=>'#8b3a3a','Nâu đỏ'=>'#b22222','Nâu bò'=>'#f7931e','Nâu hạt dẻ'=>'#a0522d',
    'Đỏ'=>'#ff0000','Cam'=>'#ffa500','Cam đất'=>'#d2691e',
    'Hồng'=>'#ff69b4','Hồng phấn'=>'#ffc0cb','Tím'=>'#800080','Tím than'=>'#4b0082','Tím violet'=>'#8a2be2',
    'Xanh lá'=>'#2e7d32','Xanh rêu'=>'#556b2f','Xanh olive'=>'#808000','Xanh ngọc'=>'#00bfa5',
    'Xanh dương'=>'#1e88e5','Xanh biển'=>'#00bcd4','Xanh navy'=>'#000080','Xanh cobalt'=>'#0047ab',
    'Be'=>'#f5f5dc','Kem'=>'#fffdd0','Nude'=>'#e3bc9a','Ghi sáng'=>'#bdbdbd','Ghi đậm'=>'#616161',
    'Bordeaux'=>'#5c0120','Rượu vang'=>'#722f37'
];

// 9 Túi xách mới nhất
$sql = "
SELECT
  sp.MaSanPham, sp.TenSanPham, sp.HinhAnhChinh, sp.Gia, sp.MauSac, sp.GioiTinh,
  sp.SoLuong, sp.TrangThai,
  sp.MaDanhMucSanPham,
  ncc.TenNhaCungCap AS ThuongHieu,
  dm.TenDanhMucSanPham AS TenDanhMuc,

  km_sp.KieuApDung   AS KieuApDung_SP,
  km_sp.Loai         AS Loai_SP,
  km_sp.GiaTri       AS GiaTri_SP,
  km_sp.DonToiThieu  AS DonToiThieu_SP,
  km_sp.GiamToiDa    AS GiamToiDa_SP,
  km_sp.TenKhuyenMai AS TenKM_SP,

  km_shop.KieuApDung   AS KieuApDung_SHOP,
  km_shop.Loai         AS Loai_SHOP,
  km_shop.GiaTri       AS GiaTri_SHOP,
  km_shop.DonToiThieu  AS DonToiThieu_SHOP,
  km_shop.GiamToiDa    AS GiamToiDa_SHOP,
  km_shop.TenKhuyenMai AS TenKM_SHOP

FROM sanpham sp
LEFT JOIN nhacungcap    ncc ON ncc.MaNhaCungCap       = sp.MaNhaCungCap
LEFT JOIN danhmucsanpham dm ON dm.MaDanhMucSanPham    = sp.MaDanhMucSanPham

LEFT JOIN khuyenmai km_sp
  ON km_sp.MaKhuyenMai = sp.MaKhuyenMai
 AND km_sp.TrangThai   = 'HoatDong'
 AND NOW() BETWEEN km_sp.NgayBatDau AND km_sp.NgayKetThuc
 AND km_sp.KieuApDung  = 'PHAM_VI'
 AND km_sp.Loai IN ('Phan_Tram','SoTien')

LEFT JOIN khuyenmai km_shop
  ON km_shop.MaKhuyenMai = (
    SELECT km2.MaKhuyenMai
    FROM khuyenmai km2
    WHERE km2.TrangThai  = 'HoatDong'
      AND NOW() BETWEEN km2.NgayBatDau AND km2.NgayKetThuc
      AND km2.KieuApDung = 'TOAN_SHOP'
      AND km2.Loai IN ('Phan_Tram','SoTien')
      AND (km2.DonToiThieu IS NULL OR km2.DonToiThieu <= sp.Gia)
    ORDER BY
      CASE
        WHEN km2.Loai='SoTien'    THEN km2.GiaTri
        WHEN km2.Loai='Phan_Tram' THEN (km2.GiaTri/100.0) * sp.Gia
        ELSE 0
      END DESC,
      km2.GiamToiDa DESC
    LIMIT 1
  )

WHERE sp.TrangThai IN ('ConHang','HetHang')
  AND sp.MaDanhMucSanPham = 2
ORDER BY sp.MaSanPham DESC
LIMIT 9
";

$stmt = $pdo->prepare($sql);
$stmt->execute();
$newProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Danh mục, brand, promo, news
$categories = [];
try {
    $cat = $pdo->query("
        SELECT MaDanhMucSanPham, TenDanhMucSanPham
        FROM danhmucsanpham
        WHERE TrangThai='HoatDong'
        ORDER BY TenDanhMucSanPham
    ");
    $categories = $cat->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $categories = [];
}

$brandStmt = $pdo->prepare("
    SELECT MaNhaCungCap, TenNhaCungCap, HinhAnh
    FROM nhacungcap
    WHERE TrangThai = 'HoatDong'
    ORDER BY MaNhaCungCap ASC
    LIMIT 8
");
$brandStmt->execute();
$brands = $brandStmt->fetchAll(PDO::FETCH_ASSOC);

$today = date('Y-m-d');

$promoPreview = [];
try {
    $sqlPromoPreview = "
        SELECT MaKhuyenMai, TenKhuyenMai, Loai, GiaTri, NgayBatDau, NgayKetThuc
        FROM khuyenmai
        WHERE TrangThai = 'HoatDong'
          AND NgayKetThuc >= :today
        ORDER BY NgayBatDau DESC, MaKhuyenMai DESC
        LIMIT 3
    ";
    $st = $pdo->prepare($sqlPromoPreview);
    $st->execute([':today' => $today]);
    $promoPreview = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $promoPreview = [];
}

$newsPreview = [];
try {
    $sqlNewsPreview = "
        SELECT MaTin, TieuDe, TomTat, NgayDang
        FROM tintuc
        WHERE TrangThai = 'Dang_Hien_Thi'
        ORDER BY NgayDang DESC, MaTin DESC
        LIMIT 3
    ";
    $st = $pdo->prepare($sqlNewsPreview);
    $st->execute();
    $newsPreview = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $newsPreview = [];
}

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>DreamBag - Túi xách &amp; balo thời trang</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Front CSS chung -->
    <link rel="stylesheet" href="css/index.css">
    <link rel="stylesheet" href="css/slidesanpham.css">
</head>
<body class="d-flex flex-column min-vh-100">

<?php require_once __DIR__ . '/includes/header.php'; ?>

<?php if ($lead_success || $lead_error): ?>
    <div class="container mt-3">
        <div class="alert <?= $lead_success ? 'alert-success' : 'alert-danger' ?> py-2 small mb-0">
            <?= h($lead_success ?: $lead_error) ?>
        </div>
    </div>
<?php endif; ?>

<!-- HERO TRANG TÚI -->
<section class="page-hero">
    <div class="container py-4 py-md-5">

        <?php if (!$heroBanners): ?>
            <!-- Fallback khi chưa có hero trong CSDL -->
            <div class="row align-items-center gy-4">
                <div class="col-lg-7">
                    <div class="d-inline-flex align-items-center gap-2 mb-2 small text-primary">
                        <i class="bi bi-bag"></i> DreamBag • Bộ sưu tập Túi
                    </div>
                    <h1 class="title h2 h1-md mb-3">
                        Túi xách &amp; balo cho học sinh, sinh viên và dân văn phòng
                    </h1>
                    <p class="sub text-muted mb-4">
                        Từ túi đeo chéo, balo đi học đến túi tote công sở, DreamBag giúp bạn mix &amp; match mọi outfit.
                    </p>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="tatcasanpham.php?category=2" class="btn btn-primary btn-main-hero">
                            <i class="bi bi-bag"></i> Xem tất cả túi
                        </a>
                        <a href="indexkinh.php" class="btn btn-outline-secondary btn-main-hero">
                            <i class="bi bi-sunglasses"></i> Xem bộ sưu tập kính
                        </a>
                        <a href="#section-new-products" class="btn btn-outline-secondary btn-main-hero">
                            <i class="bi bi-arrow-down"></i> Túi mới cập nhật
                        </a>
                    </div>
                </div>
                <div class="col-lg-5 d-none d-lg-block text-end">
                    <img src="images/fallback/fallback_tui.jpg"
                         alt="DreamBag - Túi xách thời trang"
                         class="img-fluid rounded-4 shadow-soft">
                </div>
            </div>

        <?php elseif (count($heroBanners) === 1): ?>
            <?php $hero = $heroBanners[0]; ?>
            <div class="row align-items-center gy-4">
                <div class="col-lg-7">
                    <div class="d-inline-flex align-items-center gap-2 mb-2 small text-primary">
                        <i class="bi bi-bag"></i> DreamBag • Bộ sưu tập Túi
                    </div>
                    <h1 class="title h2 h1-md mb-3">
                        <?= h((string)$hero['TieuDe']) ?>
                    </h1>
                    <?php if (!empty($hero['MoTa'])): ?>
                        <p class="sub text-muted mb-4">
                            <?= nl2br(h((string)$hero['MoTa'])) ?>
                        </p>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap gap-2">
                        <?php if (!empty($hero['Nut1_Text']) && !empty($hero['Nut1_Link'])): ?>
                            <a href="<?= h((string)$hero['Nut1_Link']) ?>" class="btn btn-primary btn-main-hero">
                                <?= h((string)$hero['Nut1_Text']) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($hero['Nut2_Text']) && !empty($hero['Nut2_Link'])): ?>
                            <a href="<?= h((string)$hero['Nut2_Link']) ?>" class="btn btn-outline-secondary btn-main-hero">
                                <?= h((string)$hero['Nut2_Text']) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($hero['Nut3_Text']) && !empty($hero['Nut3_Link'])): ?>
                            <a href="<?= h((string)$hero['Nut3_Link']) ?>" class="btn btn-outline-secondary btn-main-hero">
                                <?= h((string)$hero['Nut3_Text']) ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-lg-5 d-none d-lg-block text-end">
                    <?php if (!empty($hero['AnhNen'])): ?>
                        <img src="<?= h((string)$hero['AnhNen']) ?>"
                             alt="DreamBag - Hero Túi"
                             class="img-fluid rounded-4 shadow-soft">
                    <?php endif; ?>
                </div>
            </div>

        <?php else: ?>
            <!-- Carousel hero nhiều banner -->
            <div id="heroCarousel" class="carousel slide hero-carousel" data-bs-ride="carousel" data-bs-interval="6000">
                <div class="carousel-inner">
                    <?php foreach ($heroBanners as $i => $hero): ?>
                        <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
                            <div class="row align-items-center gy-4">
                                <div class="col-lg-7">
                                    <div class="d-inline-flex align-items-center gap-2 mb-2 small text-primary">
                                        <i class="bi bi-bag"></i> DreamBag • Bộ sưu tập Túi
                                    </div>
                                    <h1 class="title h2 h1-md mb-3">
                                        <?= h((string)$hero['TieuDe']) ?>
                                    </h1>
                                    <?php if (!empty($hero['MoTa'])): ?>
                                        <p class="sub text-muted mb-4">
                                            <?= nl2br(h((string)$hero['MoTa'])) ?>
                                        </p>
                                    <?php endif; ?>

                                    <div class="d-flex flex-wrap gap-2">
                                        <?php if (!empty($hero['Nut1_Text']) && !empty($hero['Nut1_Link'])): ?>
                                            <a href="<?= h((string)$hero['Nut1_Link']) ?>"
                                               class="btn btn-primary btn-main-hero">
                                                <?= h((string)$hero['Nut1_Text']) ?>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($hero['Nut2_Text']) && !empty($hero['Nut2_Link'])): ?>
                                            <a href="<?= h((string)$hero['Nut2_Link']) ?>"
                                               class="btn btn-outline-secondary btn-main-hero">
                                                <?= h((string)$hero['Nut2_Text']) ?>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($hero['Nut3_Text']) && !empty($hero['Nut3_Link'])): ?>
                                            <a href="<?= h((string)$hero['Nut3_Link']) ?>"
                                               class="btn btn-outline-secondary btn-main-hero">
                                                <?= h((string)$hero['Nut3_Text']) ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-lg-5 d-none d-lg-block text-end">
                                    <?php if (!empty($hero['AnhNen'])): ?>
                                        <img src="<?= h((string)$hero['AnhNen']) ?>"
                                             alt="DreamBag - Hero Túi"
                                             class="img-fluid rounded-4 shadow-soft">
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (count($heroBanners) > 1): ?>
                    <div class="carousel-indicators">
                        <?php foreach ($heroBanners as $i => $_): ?>
                            <button type="button"
                                    data-bs-target="#heroCarousel"
                                    data-bs-slide-to="<?= $i ?>"
                                    class="<?= $i === 0 ? 'active' : '' ?>"
                                    aria-current="<?= $i === 0 ? 'true' : 'false' ?>"
                                    aria-label="Slide <?= $i + 1 ?>"></button>
                        <?php endforeach; ?>
                    </div>

                    <!-- Nút slide, CSS sẽ lo không đè lên card -->
                    <button class="carousel-control-prev" type="button" data-bs-target="#heroCarousel" data-bs-slide="prev">
                        <span class="visually-hidden">Trước</span>
                        <i class="bi bi-chevron-left text-primary fs-2"></i>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#heroCarousel" data-bs-slide="next">
                        <span class="visually-hidden">Sau</span>
                        <i class="bi bi-chevron-right text-primary fs-2"></i>
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    </div>
</section>

<!-- INTRO VỀ TÚI DREAMBAG -->
<section class="py-5 intro">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <h2 class="section-title mb-3">Túi xách &amp; balo DreamBag</h2>
                <p class="mb-3">
                    DreamBag cung cấp túi xách, túi đeo chéo, balo và túi tote phù hợp cho đi học, đi làm
                    và dạo phố cuối tuần.
                </p>
                <div class="mb-3">
                    <i class="bi bi-check2-circle text-primary"></i> Thiết kế trẻ trung, dễ phối đồ.<br>
                    <i class="bi bi-check2-circle text-primary"></i> Chất liệu bền, đựng được laptop, giáo trình.<br>
                    <i class="bi bi-check2-circle text-primary"></i> Phù hợp học sinh, sinh viên, dân văn phòng.
                </div>
                <div class="d-flex gap-2">
                    <a href="tatcasanpham.php?category=2" class="btn btn-primary">
                        <i class="bi bi-bag"></i> Xem tất cả túi
                    </a>
                    <a href="gioithieu.php" class="btn btn-outline-secondary">
                        <i class="bi bi-journal-richtext"></i> Giới thiệu DreamBag
                    </a>
                </div>
            </div>
            <div class="col-lg-6">
                <img src="/tuivakinhtt/images/logo_ToanPhuong.jpg"
                     class="img-fluid rounded-4 shadow-soft"
                     alt="DreamBag Store">
            </div>
        </div>
    </div>
</section>

<!-- THƯƠNG HIỆU ĐỐI TÁC -->
<?php if ($brands): ?>
<section class="brand-strip py-3">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-patch-check-fill text-success"></i>
                <span class="small fw-semibold text-uppercase text-muted">Thương hiệu đối tác</span>
            </div>
            <small class="text-muted d-none d-md-inline">
                Hàng chính hãng từ các nhà cung cấp uy tín.
            </small>
        </div>
        <div class="row g-2 g-md-3">
            <?php foreach ($brands as $b): ?>
                <div class="col-6 col-sm-4 col-md-3 col-lg-2">
                    <div class="brand-card">
                        <div class="brand-logo">
                            <?php if (!empty($b['HinhAnh'])): ?>
                                <img src="images/nhacungcap/<?= h((string)$b['HinhAnh']) ?>"
                                     alt="<?= h((string)$b['TenNhaCungCap']) ?>">
                            <?php else: ?>
                                <?= strtoupper(mb_substr((string)$b['TenNhaCungCap'], 0, 2, 'UTF-8')) ?>
                            <?php endif; ?>
                        </div>
                        <div class="small fw-semibold text-truncate"
                             title="<?= h((string)$b['TenNhaCungCap']) ?>">
                            <?= h((string)$b['TenNhaCungCap']) ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ƯU ĐIỂM NGẮN -->
<section class="py-4">
    <div class="container">
        <div class="row g-3">
            <div class="col-6 col-lg-3">
                <div class="p-3 d-flex align-items-center gap-3 shadow-soft rounded-4 bg-white">
                    <div class="icon"><i class="bi bi-truck fs-5"></i></div>
                    <div>
                        <div class="fw-bold">Giao nhanh 24–48h</div>
                        <small class="text-muted">Đồng giá nội thành</small>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="p-3 d-flex align-items-center gap-3 shadow-soft rounded-4 bg-white">
                    <div class="icon"><i class="bi bi-arrow-repeat fs-5"></i></div>
                    <div>
                        <div class="fw-bold">Đổi trả 7 ngày</div>
                        <small class="text-muted">Miễn phí 1 lần</small>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="p-3 d-flex align-items-center gap-3 shadow-soft rounded-4 bg-white">
                    <div class="icon"><i class="bi bi-shield-check fs-5"></i></div>
                    <div>
                        <div class="fw-bold">Hàng chính hãng</div>
                        <small class="text-muted">Bảo hành NSX</small>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="p-3 d-flex align-items-center gap-3 shadow-soft rounded-4 bg-white">
                    <div class="icon"><i class="bi bi-headset fs-5"></i></div>
                    <div>
                        <div class="fw-bold">Hỗ trợ 24/7</div>
                        <small class="text-muted">Chat, Zalo, Hotline</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- PREVIEW TIN TỨC & KHUYẾN MÃI -->
<section class="py-4 py-md-5 bg-light">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-3 mb-md-4 gap-2">
            <div>
                <div class="section-title h5 mb-1">Tin tức &amp; Khuyến mãi</div>
                <small class="text-muted">
                    Lướt nhanh ưu đãi và tin mới nhất từ DreamBag. Xem chi tiết ở trang Tin tức &amp; Khuyến mãi.
                </small>
            </div>
            <div>
                <a href="tintucvakhuyenmai.php" class="btn btn-outline-primary btn-sm">
                    Xem tất cả <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-md-6">
                <h3 class="h6 mb-3">
                    <i class="bi bi-gift text-danger me-1"></i> Chương trình khuyến mãi
                </h3>
                <?php if (!$promoPreview): ?>
                    <p class="small text-muted mb-0">
                        Hiện chưa có chương trình khuyến mãi đang áp dụng. Vui lòng xem lại sau hoặc truy cập trang khuyến mãi.
                    </p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($promoPreview as $p):
                            $start = (string)$p['NgayBatDau'];
                            $end   = (string)$p['NgayKetThuc'];
                            $label = '';
                            if ($p['Loai'] === 'Phan_Tram') {
                                $label = 'Giảm ' . (float)$p['GiaTri'] . '%';
                            } elseif ($p['Loai'] === 'SoTien') {
                                $label = 'Giảm ' . vnd((float)$p['GiaTri']);
                            } elseif ($p['Loai'] === 'MienPhiVanChuyen') {
                                $label = 'Miễn phí vận chuyển';
                            }
                            ?>
                            <li class="mb-2">
                                <a href="chitietkhuyenmai.php?id=<?= (int)$p['MaKhuyenMai'] ?>"
                                   class="text-decoration-none d-block">
                                    <strong><?= h((string)$p['TenKhuyenMai']) ?></strong>
                                </a>
                                <div class="small text-muted">
                                    <?= h($label) ?> •
                                    <?= date('d/m', strtotime($start)) ?>–<?= date('d/m', strtotime($end)) ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <h3 class="h6 mb-3">
                    <i class="bi bi-newspaper text-primary me-1"></i> Tin tức mới nhất
                </h3>
                <?php if (!$newsPreview): ?>
                    <p class="small text-muted mb-0">
                        Hiện chưa có bài tin tức nào được đăng.
                    </p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($newsPreview as $n): ?>
                            <li class="mb-2">
                                <a href="chitiettintuc.php?id=<?= (int)$n['MaTin'] ?>"
                                   class="text-decoration-none d-block">
                                    <strong><?= h((string)$n['TieuDe']) ?></strong>
                                </a>
                                <div class="small text-muted">
                                    <i class="bi bi-calendar-event"></i>
                                    <?= date('d/m/Y', strtotime((string)$n['NgayDang'])) ?>
                                </div>
                                <?php if (!empty($n['TomTat'])):
                                    $tomTat = (string)$n['TomTat'];
                                    $short  = mb_substr($tomTat, 0, 120, 'UTF-8');
                                    $hasMore = mb_strlen($tomTat, 'UTF-8') > 120;
                                    ?>
                                    <div class="small text-muted">
                                        <?= nl2br(h($short)) ?><?= $hasMore ? '…' : '' ?>
                                    </div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- SLIDER TÚI MỚI NHẤT -->
<section id="section-new-products" class="py-4 py-md-5">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-3">
            <div>
                <div class="section-title h4 mb-0">Túi xách mới nhất</div>
                <small class="text-muted">
                    Tối đa 9 mẫu túi xách/balo mới cập nhật, đang hiển thị trên DreamBag.
                </small>
            </div>
            <div>
                <a href="tatcasanpham.php?category=2" class="btn btn-link btn-sm text-decoration-none">
                    Xem tất cả túi <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>

        <?php if (!$newProducts): ?>
            <div class="alert alert-light border text-muted">
                Hiện chưa có sản phẩm nào. Nếu bạn quan tâm sản phẩm riêng, vui lòng
                <a href="lienhe.php">liên hệ với DreamBag</a> để được tư vấn.
            </div>
        <?php else: ?>
            <?php $chunks = array_chunk($newProducts, 3); ?>
            <div id="productCarousel" class="carousel slide product-carousel" data-bs-ride="carousel">
                <div class="carousel-inner">
                    <?php foreach ($chunks as $idx => $chunk): ?>
                        <div class="carousel-item <?= $idx === 0 ? 'active' : '' ?>">
                            <div class="row g-3 g-md-4">
                                <?php foreach ($chunk as $row):
                                    $giaGoc = (float)$row['Gia'];
                                    $giaSau = $giaGoc;
                                    $labelKM = '';
                                    $tenKM   = '';

                                    $colorKey = (string)($row['MauSac'] ?? '');
                                    $swHex    = $colorMap[$colorKey] ?? '#9e9e9e';

                                    $soLuong   = (int)$row['SoLuong'];
                                    $trangThai = (string)($row['TrangThai'] ?? 'ConHang');
                                    $isHetHang = ($trangThai !== 'ConHang' || $soLuong <= 0);

                                    $apDungLoai   = null;
                                    $apDungGiaTri = null;
                                    $apDungCap    = null;
                                    $apDungMin    = null;

                                    if (!empty($row['Loai_SP'])) {
                                        $apDungLoai   = $row['Loai_SP'];
                                        $apDungGiaTri = (float)$row['GiaTri_SP'];
                                        $apDungCap    = isset($row['GiamToiDa_SP']) ? (float)$row['GiamToiDa_SP'] : null;
                                        $apDungMin    = isset($row['DonToiThieu_SP']) ? (float)$row['DonToiThieu_SP'] : null;
                                        $tenKM        = (string)($row['TenKM_SP'] ?? '');
                                    } elseif (!empty($row['Loai_SHOP'])) {
                                        $apDungLoai   = $row['Loai_SHOP'];
                                        $apDungGiaTri = (float)$row['GiaTri_SHOP'];
                                        $apDungCap    = isset($row['GiamToiDa_SHOP']) ? (float)$row['GiamToiDa_SHOP'] : null;
                                        $apDungMin    = isset($row['DonToiThieu_SHOP']) ? (float)$row['DonToiThieu_SHOP'] : null;
                                        $tenKM        = (string)($row['TenKM_SHOP'] ?? '');
                                    }

                                    if ($apDungLoai && $apDungGiaTri > 0) {
                                        $datMin = ($apDungMin === null) || ($giaGoc >= (float)$apDungMin);
                                        if ($datMin) {
                                            if ($apDungLoai === 'Phan_Tram') {
                                                $giam = $giaGoc * ($apDungGiaTri / 100.0);
                                                if ($apDungCap !== null) {
                                                    $giam = min($giam, (float)$apDungCap);
                                                }
                                                $giaSau = max(0, $giaGoc - $giam);
                                                $labelKM = '-' . rtrim(rtrim(number_format($apDungGiaTri, 2, ',', '.'), '0'), ',') . '%';
                                            } elseif ($apDungLoai === 'SoTien') {
                                                $giam = (float)$apDungGiaTri;
                                                if ($apDungCap !== null) {
                                                    $giam = min($giam, (float)$apDungCap);
                                                }
                                                $giaSau = max(0, $giaGoc - $giam);
                                                $labelKM = '-' . number_format((float)$apDungGiaTri, 0, ',', '.') . '₫';
                                            }
                                        }
                                    }

                                    $r = $_SERVER['REQUEST_URI'] ?? 'indextui.php';
                                    $redir = urlencode(str_contains($r, '?') ? $r . '&flash=added' : $r . '?flash=added');
                                    ?>
                                    <div class="col-12 col-sm-6 col-lg-4">
                                        <div class="card product-item position-relative h-100">
                                            <?php if ($labelKM): ?>
                                                <span class="badge text-bg-danger sale-badge"><?= h($labelKM) ?></span>
                                            <?php endif; ?>
                                            <?php if ($isHetHang): ?>
                                                <span class="badge text-bg-secondary stock-badge">Hết hàng</span>
                                            <?php endif; ?>

                                              <div class="product-thumb">
                                                <a href="chitietsanpham.php?id=<?= (int)$row['MaSanPham'] ?>">
                                                    <img loading="lazy"
                                                        src="images/<?= h((string)$row['HinhAnhChinh']) ?>"
                                                        alt="<?= h((string)$row['TenSanPham']) ?>"
                                                        class="img-fluid">
                                                </a>
                                            </div>
                                            <div class="card-body d-flex flex-column">
                                                <h5 class="card-title mb-2">
                                                    <?= h((string)$row['TenSanPham']) ?>
                                                </h5>

                                                <div class="mb-2 d-flex flex-wrap gap-1">
                                                    <?php if (!empty($row['TenDanhMuc'])): ?>
                                                        <span class="pill">
                                                            <i class="bi bi-grid-3x3-gap"></i>
                                                            <?= h((string)$row['TenDanhMuc']) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($row['ThuongHieu'])): ?>
                                                        <span class="pill">
                                                            <i class="bi bi-building"></i>
                                                            <?= h((string)$row['ThuongHieu']) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($row['MauSac'])): ?>
                                                        <span class="pill">
                                                            <span class="swatch" style="background:<?= h($swHex) ?>"></span>
                                                            <?= h((string)$row['MauSac']) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($row['GioiTinh'])): ?>
                                                        <span class="pill">
                                                            <i class="bi bi-person"></i>
                                                            <?= h((string)$row['GioiTinh']) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if ($tenKM): ?>
                                                        <span class="pill">
                                                            <i class="bi bi-gift"></i>
                                                            <?= h($tenKM) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="mb-1">
                                                    <?php if ($giaSau < $giaGoc): ?>
                                                        <span class="fw-bold h6 mb-0"><?= vnd($giaSau) ?></span>
                                                        <small class="text-muted ms-2 line-through"><?= vnd($giaGoc) ?></small>
                                                    <?php else: ?>
                                                        <span class="fw-bold h6 mb-0"><?= vnd($giaGoc) ?></span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="mb-3 small">
                                                    <?php if ($isHetHang): ?>
                                                        <span class="text-danger">Tạm hết hàng, vui lòng liên hệ shop.</span>
                                                    <?php else: ?>
                                                        <span class="text-muted">Còn <?= $soLuong ?> sản phẩm trong kho.</span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="mt-auto d-grid gap-2">
                                                    

                                                    <?php if ($isHetHang): ?>
                                                        <a class="btn btn-outline-danger btn-sm w-100"
                                                           href="lienhe.php?product=<?= (int)$row['MaSanPham'] ?>">
                                                            Liên hệ shop
                                                        </a>
                                                    <?php else: ?>
                                                        <a class="btn btn-primary btn-sm w-100"
                                                           href="giohang.php?action=add&product_id=<?= (int)$row['MaSanPham'] ?>&qty=1&redirect=<?= $redir ?>">
                                                            Thêm vào giỏ
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (count($chunks) > 1): ?>
                    <div class="carousel-indicators">
                        <?php foreach ($chunks as $i => $_): ?>
                            <button type="button"
                                    data-bs-target="#productCarousel"
                                    data-bs-slide-to="<?= $i ?>"
                                    class="<?= $i === 0 ? 'active' : '' ?>"
                                    aria-current="<?= $i === 0 ? 'true' : 'false' ?>"
                                    aria-label="Slide <?= $i + 1 ?>"></button>
                        <?php endforeach; ?>
                    </div>

                    <!-- Nút slide, CSS index.css sẽ xử lý vị trí để không đè lên card -->
                    <button class="carousel-control-prev" type="button" data-bs-target="#productCarousel" data-bs-slide="prev">
                        <span class="visually-hidden">Trước</span>
                        <i class="bi bi-chevron-left text-primary fs-2"></i>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#productCarousel" data-bs-slide="next">
                        <span class="visually-hidden ">Sau</span>
                                                <i class="bi bi-chevron-right text-primary fs-2"></i>

                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- DANH MỤC -->
<?php if ($categories): ?>
<section class="py-4">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-3">
            <h2 class="section-title mb-0">Danh mục sản phẩm</h2>
            <a href="tatcasanpham.php" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-grid"></i> Xem tất cả
            </a>
        </div>
        <div class="row g-3">
            <?php foreach ($categories as $c): ?>
                <div class="col-6 col-md-3">
                    <a class="text-decoration-none" href="sanpham.php?category=<?= (int)$c['MaDanhMucSanPham'] ?>">
                        <div class="shadow-soft rounded-4 p-4 h-100 bg-white d-flex justify-content-between">
                            <span class="fw-semibold"><?= h($c['TenDanhMucSanPham']) ?></span>
                            <i class="bi bi-arrow-right"></i>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- HỖ TRỢ & CHÍNH SÁCH (túi) -->
<section class="support-section py-4 py-md-5">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-3 mb-md-4">
            <div>
                <div class="section-title h5 mb-1">Hỗ trợ &amp; chính sách dành cho bạn</div>
                <small class="text-muted">
                    DreamBag đồng hành từ lúc chọn túi đến khi bảo hành, đổi trả &amp; hỗ trợ sử dụng.
                </small>
            </div>
            <div class="d-none d-md-block">
                <span class="support-tag">
                    <i class="bi bi-headset"></i> Tổng đài hỗ trợ: 1900.xxx.xxx
                </span>
            </div>
        </div>

        <div class="row mb-3 mb-md-4">
            <div class="col-12">
                <div class="support-card">
                    <div class="d-md-flex align-items-center justify-content-between gap-3">
                        <div>
                            <h3 class="mb-2">
                                <i class="bi bi-people me-1 text-primary"></i> Đăng ký tư vấn 1-1
                            </h3>
                            <p class="mb-2 mb-md-1">
                                Chưa rõ chọn mẫu túi nào, size nào đựng vừa laptop/sách vở? Để lại thông tin,
                                đội ngũ DreamBag sẽ gọi lại tư vấn chi tiết.
                            </p>
                            <ul class="mb-2 mb-md-0">
                                <li>Tư vấn chọn túi phù hợp nhu cầu sử dụng.</li>
                                <li>Gợi ý túi đi học, đi làm, dạo phố.</li>
                            </ul>
                        </div>
                        <div class="text-md-end mt-2 mt-md-0">
                            <button type="button"
                                    class="btn btn-sm btn-primary"
                                    data-bs-toggle="modal" data-bs-target="#leadModal">
                                <i class="bi bi-telephone"></i> Để lại thông tin tư vấn
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row gy-3 gy-md-4">
            <div class="col-md-6 col-lg-3">
                <div class="support-card">
                    <h3><i class="bi bi-question-circle me-1 text-success"></i> Câu hỏi thường gặp (FAQ)</h3>
                    <p>
                        Tổng hợp các câu hỏi khách hàng hay thắc mắc về kích thước túi, chất liệu, bảo quản.
                    </p>
                    <ul>
                        <li>Chọn size túi phù hợp laptop/giáo trình.</li>
                        <li>Cách vệ sinh &amp; bảo quản túi.</li>
                    </ul>
                    <a href="faq.php" class="support-link text-primary">
                        Xem FAQ chi tiết <i class="bi bi-arrow-right-short"></i>
                    </a>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="support-card">
                    <h3><i class="bi bi-truck me-1 text-info"></i> Chính sách vận chuyển</h3>
                    <p>
                        DreamBag áp dụng chính sách giao hàng toàn quốc, thời gian dự kiến
                        và điều kiện freeship đã nêu rõ trong trang Giới thiệu &amp; Chính sách.
                    </p>
                    <ul>
                        <li>Thời gian giao hàng từng khu vực.</li>
                        <li>Phí ship &amp; điều kiện miễn phí vận chuyển.</li>
                    </ul>
                    <a href="gioithieu.php#chinhsachvanchuyen" class="support-link text-primary">
                        Xem chi tiết vận chuyển <i class="bi bi-arrow-right-short"></i>
                    </a>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="support-card">
                    <h3><i class="bi bi-shield-check me-1 text-warning"></i> Bảo hành sản phẩm</h3>
                    <p>
                        Sản phẩm được bảo hành theo điều kiện đã công bố tại trang Giới thiệu &amp; Chính sách,
                        áp dụng cho các trường hợp lỗi kỹ thuật, lỗi từ nhà sản xuất...
                    </p>
                    <ul>
                        <li>Đối tượng &amp; thời hạn bảo hành.</li>
                        <li>Các trường hợp được/không được bảo hành.</li>
                    </ul>
                    <a href="gioithieu.php#chinhsachbaohanh" class="support-link text-primary">
                        Xem chính sách bảo hành <i class="bi bi-arrow-right-short"></i>
                    </a>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="support-card">
                    <h3><i class="bi bi-arrow-left-right me-1 text-info"></i> Đổi trả &amp; hoàn tiền</h3>
                    <p>
                        Hỗ trợ đổi mẫu, đổi size hoặc hoàn tiền theo quy định, tạo cảm giác an tâm khi mua sắm trực tuyến.
                    </p>
                    <ul>
                        <li>Thời hạn &amp; điều kiện đổi/trả.</li>
                        <li>Quy trình xử lý &amp; hoàn tiền.</li>
                    </ul>
                    <a href="gioithieu.php#chinhsachdoitravahoantien" class="support-link text-primary">
                        Xem chính sách đổi trả <i class="bi bi-arrow-right-short"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- MODAL ĐĂNG KÝ TƯ VẤN -->
<div class="modal fade" id="leadModal" tabindex="-1" aria-labelledby="leadModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5 class="modal-title small" id="leadModalLabel">
                        <i class="bi bi-telephone me-1"></i> Đăng ký tư vấn cùng DreamBag
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">
                        Bạn chưa rõ chọn mẫu túi nào, hoặc muốn được báo giá / khuyến mãi chi tiết?
                        Hãy để lại thông tin, đội ngũ DreamBag sẽ liên hệ lại trong giờ làm việc.
                    </p>

                    <div class="mb-3">
                        <label class="form-label small">Họ và tên *</label>
                        <input type="text" name="HoTen" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Số điện thoại *</label>
                        <input type="text" name="SoDienThoai" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Email *</label>
                        <input type="email" name="Email" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Nội dung cần tư vấn (tuỳ chọn)</label>
                        <textarea name="NoiDung" rows="3" class="form-control form-control-sm"
                                  placeholder="Ví dụ: cần tư vấn túi đi học, ngân sách 500k–1 triệu..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" name="lead_submit" value="1" class="btn btn-primary btn-sm">
                        Gửi thông tin
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
