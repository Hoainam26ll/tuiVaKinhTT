<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/connect.php';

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

$colorMap = [
    'Đen'=>'#000000','Trắng'=>'#ffffff','Xám'=>'#808080','Ghi'=>'#9e9e9e','Bạc'=>'#c0c0c0',
    'Vàng'=>'#ffd700','Vàng nhạt'=>'#fff59d','Vàng gold'=>'#daa520',
    'Nâu'=>'#8b4513','Nâu đất'=>'#8b3a3a','Nâu đỏ'=>'#b22222','Nâu bò'=>'#f7931e','Nâu hạt dẻ'=>'#a0522d',
    'Đỏ'=>'#ff0000','Đỏ đô'=>'#8b0000','Cam'=>'#ffa500','Cam đất'=>'#d2691e',
    'Hồng'=>'#ff69b4','Hồng phấn'=>'#ffc0cb','Tím'=>'#800080','Tím than'=>'#4b0082','Tím violet'=>'#8a2be2',
    'Xanh lá'=>'#2e7d32','Xanh rêu'=>'#556b2f','Xanh olive'=>'#808000','Xanh ngọc'=>'#00bfa5',
    'Xanh dương'=>'#1e88e5','Xanh biển'=>'#00bcd4','Xanh navy'=>'#000080','Xanh cobalt'=>'#0047ab',
    'Be'=>'#f5f5dc','Kem'=>'#fffdd0','Nude'=>'#e3bc9a','Ghi sáng'=>'#bdbdbd','Ghi đậm'=>'#616161',
    'Bordeaux'=>'#5c0120','Rượu vang'=>'#722f37'
];

$keyword  = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$category = isset($_GET['category']) ? trim((string)$_GET['category']) : '';
$gender   = isset($_GET['gender']) ? trim((string)$_GET['gender']) : '';

$catStmt = $pdo->query("SELECT MaDanhMucSanPham, TenDanhMucSanPham FROM danhmucsanpham WHERE TrangThai='HoatDong' ORDER BY TenDanhMucSanPham");
$categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

$filterWhere = '';
if ($keyword !== '') {
    $filterWhere .= " AND sp.TenSanPham LIKE " . $pdo->quote('%' . $keyword . '%');
}
if ($category !== '') {
    $filterWhere .= " AND sp.MaDanhMucSanPham = " . (int)$category;
}
if ($gender !== '') {
    if ($gender === 'Nam') {
        $filterWhere .= " AND sp.GioiTinh IN ('Nam','Unisex')";
    } elseif ($gender === 'Nu') {
        $filterWhere .= " AND sp.GioiTinh IN ('Nu','Unisex')";
    } elseif ($gender === 'Unisex') {
        $filterWhere .= " AND sp.GioiTinh = 'Unisex'";
    }
}

$filterParams = [];
if ($keyword !== '')  $filterParams['keyword']  = $keyword;
if ($category !== '') $filterParams['category'] = $category;
if ($gender !== '')   $filterParams['gender']   = $gender;
$filterQuery = http_build_query($filterParams);

function fetchProductsWithKm(PDO $pdo, string $extraWhere, string $orderBy, int $limit): array {
    $sql = "
    SELECT
      sp.MaSanPham, sp.TenSanPham, sp.HinhAnhChinh, sp.Gia, sp.MauSac, sp.GioiTinh,
      sp.SoLuong, sp.TrangThai,
      ncc.TenNhaCungCap AS ThuongHieu,
      dm.TenDanhMucSanPham AS TenDanhMuc,
      km_sp.KieuApDung   AS KieuApDung_SP, km_sp.Loai AS Loai_SP, km_sp.GiaTri AS GiaTri_SP, km_sp.DonToiThieu AS DonToiThieu_SP, km_sp.GiamToiDa AS GiamToiDa_SP, km_sp.TenKhuyenMai AS TenKM_SP,
      km_shop.KieuApDung AS KieuApDung_SHOP, km_shop.Loai AS Loai_SHOP, km_shop.GiaTri AS GiaTri_SHOP, km_shop.DonToiThieu AS DonToiThieu_SHOP, km_shop.GiamToiDa AS GiamToiDa_SHOP, km_shop.TenKhuyenMai AS TenKM_SHOP
    FROM sanpham sp
    LEFT JOIN nhacungcap     ncc ON ncc.MaNhaCungCap    = sp.MaNhaCungCap
    LEFT JOIN danhmucsanpham dm  ON dm.MaDanhMucSanPham = sp.MaDanhMucSanPham
    LEFT JOIN khuyenmai km_sp ON km_sp.MaKhuyenMai = sp.MaKhuyenMai AND km_sp.TrangThai = 'HoatDong' AND NOW() BETWEEN km_sp.NgayBatDau AND km_sp.NgayKetThuc AND km_sp.KieuApDung = 'PHAM_VI' AND km_sp.Loai IN ('Phan_Tram','SoTien')
    LEFT JOIN khuyenmai km_shop ON km_shop.MaKhuyenMai = (
        SELECT km2.MaKhuyenMai FROM khuyenmai km2 WHERE km2.TrangThai = 'HoatDong' AND NOW() BETWEEN km2.NgayBatDau AND km2.NgayKetThuc AND km2.KieuApDung = 'TOAN_SHOP' AND km2.Loai IN ('Phan_Tram','SoTien') AND (km2.DonToiThieu IS NULL OR km2.DonToiThieu <= sp.Gia)
        ORDER BY CASE WHEN km2.Loai='SoTien' THEN km2.GiaTri WHEN km2.Loai='Phan_Tram' THEN (km2.GiaTri/100.0) * sp.Gia ELSE 0 END DESC, km2.GiamToiDa DESC LIMIT 1
      )
    WHERE sp.TrangThai IN ('ConHang','HetHang') $extraWhere
    ORDER BY $orderBy LIMIT :limit
    ";
    $st = $pdo->prepare($sql);
    $st->bindValue(':limit', $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function calcPromoPrice(array $row): array {
    $giaGoc  = (float)$row['Gia'];
    $giaSau  = $giaGoc;
    $labelKM = '';
    $tenKM   = '';

    $apDungLoai = null; $apDungGiaTri = null; $apDungCap = null; $apDungMin = null;
    if (!empty($row['Loai_SP'])) {
        $apDungLoai = $row['Loai_SP']; $apDungGiaTri = (float)$row['GiaTri_SP']; $apDungCap = isset($row['GiamToiDa_SP']) ? (float)$row['GiamToiDa_SP'] : null; $apDungMin = isset($row['DonToiThieu_SP']) ? (float)$row['DonToiThieu_SP'] : null; $tenKM = (string)($row['TenKM_SP'] ?? '');
    } elseif (!empty($row['Loai_SHOP'])) {
        $apDungLoai = $row['Loai_SHOP']; $apDungGiaTri = (float)$row['GiaTri_SHOP']; $apDungCap = isset($row['GiamToiDa_SHOP']) ? (float)$row['GiamToiDa_SHOP'] : null; $apDungMin = isset($row['DonToiThieu_SHOP']) ? (float)$row['DonToiThieu_SHOP'] : null; $tenKM = (string)($row['TenKM_SHOP'] ?? '');
    }

    if ($apDungLoai && $apDungGiaTri > 0) {
        $datMin = ($apDungMin === null) || ($giaGoc >= (float)$apDungMin);
        if ($datMin) {
            if ($apDungLoai === 'Phan_Tram') {
                $giam = $giaGoc * ($apDungGiaTri / 100.0);
                if ($apDungCap !== null) $giam = min($giam, (float)$apDungCap);
                $giaSau = max(0, $giaGoc - $giam);
                $labelKM = '-' . rtrim(rtrim(number_format($apDungGiaTri, 2, ',', '.'), '0'), ',') . '%';
            } elseif ($apDungLoai === 'SoTien') {
                $giam = (float)$apDungGiaTri;
                if ($apDungCap !== null) $giam = min($giam, (float)$apDungCap);
                $giaSau = max(0, $giaGoc - $giam);
                $labelKM = '-' . number_format((float)$apDungGiaTri, 0, ',', '.') . '₫';
            }
        }
    }
    return [$giaGoc, $giaSau, $labelKM, $tenKM];
}

$featuredProducts = fetchProductsWithKm($pdo, $filterWhere, 'RAND()', 6);
$newProducts = fetchProductsWithKm($pdo, $filterWhere, 'sp.MaSanPham DESC', 6);
$saleProducts = fetchProductsWithKm($pdo, $filterWhere . " AND (km_sp.MaKhuyenMai IS NOT NULL OR km_shop.MaKhuyenMai IS NOT NULL)", "CASE WHEN km_sp.Loai='SoTien' THEN km_sp.GiaTri WHEN km_sp.Loai='Phan_Tram' THEN (km_sp.GiaTri/100.0) * sp.Gia WHEN km_shop.Loai='SoTien' THEN km_shop.GiaTri WHEN km_shop.Loai='Phan_Tram' THEN (km_shop.GiaTri/100.0) * sp.Gia ELSE 0 END DESC, sp.MaSanPham DESC", 6);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Sản phẩm - DreamBag</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/index.css">
    <link rel="stylesheet" href="css/sanpham.css">
    <link rel="stylesheet" href="css/slidesanpham.css">
</head>
<body class="d-flex flex-column min-vh-100">

<?php require_once __DIR__ . '/includes/header.php'; ?>

<section class="page-hero">
  <div class="container py-4 py-md-5">
    <div class="row align-items-center gy-3">
      <div class="col-lg-7">
        <div class="d-inline-flex align-items-center gap-2 mb-2 small text-primary">
          <i class="bi bi-bag"></i> DreamBag • Bộ sưu tập sản phẩm
        </div>
        <h1 class="title h2 h1-md mb-2">Sản phẩm DreamBag</h1>
        <p class="sub text-muted mb-3">
          Tuyển chọn túi xách, kính và phụ kiện được DreamBag đề xuất – từ sản phẩm nổi bật, 
          mẫu mới nhất cho đến những item đang có khuyến mãi hấp dẫn.
        </p>
        <div class="d-flex flex-wrap gap-2">
          <a href="tatcasanpham.php<?= $filterQuery ? ('?'.$filterQuery) : '' ?>" class="btn btn-primary">
            <i class="bi bi-grid"></i> Xem tất cả sản phẩm
          </a>
          <a href="#sec-sale" class="btn btn-outline-secondary">
            <i class="bi bi-gift"></i> Đang khuyến mãi
          </a>
        </div>
      </div>
      <div class="col-lg-5 d-none d-lg-block text-end">
        <img src="images/banners/quangcaosanpham.jpg" alt="Sản phẩm DreamBag" class="img-fluid rounded-4 shadow-sm">
      </div>
    </div>
  </div>
</section>

<section class="filter-bar">
  <div class="container py-3">
    <form class="row g-2 align-items-center" method="GET" action="sanpham.php">
      <div class="col-12 col-md-5">
        <div class="position-relative">
          <i class="bi bi-search position-absolute" style="left:.75rem;top:50%;transform:translateY(-50%);opacity:.6"></i>
          <input type="text" name="keyword" class="form-control ps-5" placeholder="Tìm kiếm nhanh theo tên sản phẩm..."
                 value="<?= h($keyword) ?>">
        </div>
      </div>
      <div class="col-6 col-md-4">
        <select name="category" class="form-select">
          <option value="">Tất cả danh mục</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['MaDanhMucSanPham'] ?>" <?= $category == $cat['MaDanhMucSanPham'] ? 'selected' : '' ?>>
              <?= h($cat['TenDanhMucSanPham']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <div class="chips">
          <button type="submit" class="chip <?= $gender==='Nam'?'active':'' ?>" name="gender" value="Nam">Nam</button>
          <button type="submit" class="chip <?= $gender==='Nu'?'active':'' ?>"  name="gender" value="Nu">Nữ</button>
          <button type="submit" class="chip <?= $gender==='Unisex'?'active':'' ?>" name="gender" value="Unisex">Unisex</button>
        </div>
      </div>
      <div class="col-12 mt-2 d-flex justify-content-between align-items-center">
        <div class="small text-muted">
          <?php if ($keyword || $category || $gender): ?>
            Đang áp dụng bộ lọc:
            <?php if ($keyword): ?> <strong>Từ khóa:</strong> “<?= h($keyword) ?>”<?php endif; ?>
            <?php if ($category): ?> · <strong>Danh mục</strong><?php endif; ?>
            <?php if ($gender): ?> · <strong>Giới tính:</strong> <?= h($gender) ?><?php endif; ?>
          <?php else: ?>
            Chưa áp dụng bộ lọc nào. Bạn có thể lọc nhanh, hoặc xem chi tiết tại trang <a href="tatcasanpham.php">Tất cả sản phẩm</a>.
          <?php endif; ?>
        </div>
        <div>
          <a href="sanpham.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-circle"></i> Xoá lọc</a>
        </div>
      </div>
    </form>
  </div>
</section>

<div class="container py-4 py-md-5">

  <section id="sec-featured" class="mb-5 position-relative">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <div>
        <h2 class="section-title h4 mb-1">Sản phẩm nổi bật</h2>
        <small class="text-muted">
          Gợi ý các item tiêu biểu DreamBag chọn ngẫu nhiên từ danh mục<?= $keyword || $category || $gender ? ' theo bộ lọc hiện tại' : '' ?>.
        </small>
      </div>
      <?php
        $urlFeatured = 'tatcasanpham.php?' . ($filterQuery ? $filterQuery.'&' : '') . 'view=featured';
      ?>
      <a href="<?= h($urlFeatured) ?>" class="btn btn-outline-primary">
        Xem tất cả <i class="bi bi-arrow-right"></i>
      </a>
    </div>

    <?php if (!$featuredProducts): ?>
      <p class="text-muted small mb-0">Không có sản phẩm nổi bật phù hợp với bộ lọc hiện tại.</p>
    <?php else: ?>
      <?php $chunks = array_chunk($featuredProducts, 3); ?>
      <div id="featuredCarousel" class="carousel slide product-carousel" data-bs-ride="carousel">
        
        <div class="carousel-inner">
          <?php foreach ($chunks as $idx => $chunk): ?>
          <div class="carousel-item <?= $idx===0 ? 'active' : '' ?>">
            <div class="row g-3 g-md-4">
              <?php foreach ($chunk as $p):
                [$giaGoc, $giaSau, $labelKM, $tenKM] = calcPromoPrice($p);
                $swHex     = isset($colorMap[$p['MauSac'] ?? '']) ? $colorMap[$p['MauSac']] : '#9e9e9e';
                $soLuong   = (int)$p['SoLuong'];
                $trangThai = (string)($p['TrangThai'] ?? 'ConHang');
                $isHetHang = ($trangThai !== 'ConHang' || $soLuong <= 0);
                $r = $_SERVER['REQUEST_URI'] ?? 'sanpham.php';
                $redir = urlencode(str_contains($r,'?') ? $r.'&flash=added' : $r.'?flash=added');
              ?>
              <div class="col-12 col-md-4">
                <div class="card product-item position-relative h-100">
                  <?php if ($labelKM): ?>
                    <span class="badge text-bg-danger sale-badge"><?= h($labelKM) ?></span>
                  <?php endif; ?>
                  <?php if ($isHetHang): ?>
                    <span class="badge text-bg-secondary stock-badge">Hết hàng</span>
                  <?php endif; ?>
                  <div class="product-thumb">
    <a href="chitietsanpham.php?id=<?= (int)$p['MaSanPham'] ?>">
        <img loading="lazy"
             src="images/<?= h((string)$p['HinhAnhChinh']) ?>"
             alt="<?= h((string)$p['TenSanPham']) ?>"
             class="img-fluid">
    </a>
</div>

                  <div class="card-body d-flex flex-column">
                    <h5 class="card-title mb-2"><?= h((string)$p['TenSanPham']) ?></h5>
                    <div class="mb-2 d-flex flex-wrap gap-1">
                      <?php if (!empty($p['TenDanhMuc'])): ?>
                        <span class="pill"><i class="bi bi-grid-3x3-gap"></i> <?= h((string)$p['TenDanhMuc']) ?></span>
                      <?php endif; ?>
                      <?php if (!empty($p['ThuongHieu'])): ?>
                        <span class="pill"><i class="bi bi-building"></i> <?= h((string)$p['ThuongHieu']) ?></span>
                      <?php endif; ?>
                      <?php if (!empty($p['MauSac'])): ?>
                        <span class="pill">
                          <span class="swatch" style="background:<?= h($swHex) ?>"></span>
                          <?= h((string)$p['MauSac']) ?>
                        </span>
                      <?php endif; ?>
                      <?php if (!empty($p['GioiTinh'])): ?>
                        <span class="pill"><i class="bi bi-person"></i> <?= h((string)$p['GioiTinh']) ?></span>
                      <?php endif; ?>
                      <?php if ($tenKM): ?>
                        <span class="pill"><i class="bi bi-gift"></i> <?= h($tenKM) ?></span>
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
                        <span class="text-danger">Tạm hết hàng, vui lòng liên hệ.</span>
                      <?php else: ?>
                        <span class="text-muted">Còn <?= $soLuong ?> sản phẩm.</span>
                      <?php endif; ?>
                    </div>

                    <div class="mt-auto d-grid gap-2">
                      
                      <?php if ($isHetHang): ?>
                        <a href="lienhe.php?product=<?= (int)$p['MaSanPham'] ?>" class="btn btn-outline-danger btn-sm">
                          Liên hệ shop
                        </a>
                      <?php else: ?>
                        <a class="btn btn-primary btn-sm"
                           href="giohang.php?action=add&product_id=<?= (int)$p['MaSanPham'] ?>&qty=1&redirect=<?= $redir ?>">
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
          <?php foreach ($chunks as $idx => $_): ?>
            <button type="button" data-bs-target="#featuredCarousel" data-bs-slide-to="<?= $idx ?>" class="<?= $idx===0?'active':'' ?>" aria-current="<?= $idx===0?'true':'false' ?>" aria-label="Slide <?= $idx+1 ?>"></button>
          <?php endforeach; ?>
        </div>
        
        <button class="carousel-control-prev" type="button" data-bs-target="#featuredCarousel" data-bs-slide="prev">
          <span class="bi bi-chevron-left text-primary fs-2" aria-hidden="true"></span>
          <span class="visually-hidden">Trước</span>
        </button>
        <button class="carousel-control-next" type="button" data-bs-target="#featuredCarousel" data-bs-slide="next">
          <span class="bi bi-chevron-right text-primary fs-2" aria-hidden="true"></span>
          <span class="visually-hidden">Sau</span>
        </button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <section id="sec-new" class="mb-5">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <div>
        <h2 class="section-title h4 mb-1">Sản phẩm mới nhất</h2>
        <small class="text-muted">Các mẫu được cập nhật gần đây trên DreamBag<?= $keyword || $category || $gender ? ' theo bộ lọc hiện tại' : '' ?>.</small>
      </div>
      <?php
        $urlNew = 'tatcasanpham.php?' . ($filterQuery ? $filterQuery.'&' : '') . 'view=new';
      ?>
      <a href="<?= h($urlNew) ?>" class="btn btn-outline-primary">
        Xem tất cả <i class="bi bi-arrow-right"></i>
      </a>
    </div>

    <?php if (!$newProducts): ?>
      <p class="text-muted small mb-0">Chưa có sản phẩm mới phù hợp với bộ lọc.</p>
    <?php else: ?>
      <?php $chunks = array_chunk($newProducts, 3); ?>
      <div id="newCarousel" class="carousel slide product-carousel" data-bs-ride="carousel">
        <div class="carousel-inner">
          <?php foreach ($chunks as $idx => $chunk): ?>
          <div class="carousel-item <?= $idx===0 ? 'active' : '' ?>">
            <div class="row g-3 g-md-4">
              <?php foreach ($chunk as $p):
                [$giaGoc, $giaSau, $labelKM, $tenKM] = calcPromoPrice($p);
                $swHex     = isset($colorMap[$p['MauSac'] ?? '']) ? $colorMap[$p['MauSac']] : '#9e9e9e';
                $soLuong   = (int)$p['SoLuong'];
                $trangThai = (string)($p['TrangThai'] ?? 'ConHang');
                $isHetHang = ($trangThai !== 'ConHang' || $soLuong <= 0);
                $r = $_SERVER['REQUEST_URI'] ?? 'sanpham.php';
                $redir = urlencode(str_contains($r,'?') ? $r.'&flash=added' : $r.'?flash=added');
              ?>
              <div class="col-12 col-md-4">
                <div class="card product-item position-relative h-100">
                  <?php if ($labelKM): ?><span class="badge text-bg-danger sale-badge"><?= h($labelKM) ?></span><?php endif; ?>
                  <?php if ($isHetHang): ?><span class="badge text-bg-secondary stock-badge">Hết hàng</span><?php endif; ?>
                    <div class="product-thumb">
    <a href="chitietsanpham.php?id=<?= (int)$p['MaSanPham'] ?>">
        <img loading="lazy"
             src="images/<?= h((string)$p['HinhAnhChinh']) ?>"
             alt="<?= h((string)$p['TenSanPham']) ?>"
             class="img-fluid">
    </a>
</div>

                  <div class="card-body d-flex flex-column">
                    <h5 class="card-title mb-2"><?= h((string)$p['TenSanPham']) ?></h5>
                    <div class="mb-2 d-flex flex-wrap gap-1">
                      <?php if (!empty($p['TenDanhMuc'])): ?>
                        <span class="pill"><i class="bi bi-grid-3x3-gap"></i> <?= h((string)$p['TenDanhMuc']) ?></span>
                      <?php endif; ?>
                      <?php if (!empty($p['ThuongHieu'])): ?>
                        <span class="pill"><i class="bi bi-building"></i> <?= h((string)$p['ThuongHieu']) ?></span>
                      <?php endif; ?>
                      <?php if (!empty($p['MauSac'])): ?>
                        <span class="pill"><span class="swatch" style="background:<?= h($swHex) ?>"></span> <?= h((string)$p['MauSac']) ?></span>
                      <?php endif; ?>
                    </div>
                    <div class="mb-1">
                      <?php if ($giaSau < $giaGoc): ?>
                        <span class="fw-bold h6 mb-0"><?= vnd($giaSau) ?></span> <small class="text-muted ms-2 line-through"><?= vnd($giaGoc) ?></small>
                      <?php else: ?>
                        <span class="fw-bold h6 mb-0"><?= vnd($giaGoc) ?></span>
                      <?php endif; ?>
                    </div>
                    <div class="mb-3 small">
                        <?php if ($isHetHang): ?><span class="text-danger">Tạm hết hàng, vui lòng liên hệ.</span><?php else: ?><span class="text-muted">Còn <?= $soLuong ?> sản phẩm.</span><?php endif; ?>
                    </div>
                    <div class="mt-auto d-grid gap-2">
                      <?php if ($isHetHang): ?>
                        <a href="lienhe.php?product=<?= (int)$p['MaSanPham'] ?>" class="btn btn-outline-danger btn-sm">Liên hệ shop</a>
                      <?php else: ?>
                        <a class="btn btn-primary btn-sm" href="giohang.php?action=add&product_id=<?= (int)$p['MaSanPham'] ?>&qty=1&redirect=<?= $redir ?>">Thêm vào giỏ</a>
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
          <?php foreach ($chunks as $idx => $_): ?>
            <button type="button" data-bs-target="#newCarousel" data-bs-slide-to="<?= $idx ?>" class="<?= $idx===0?'active':'' ?>" aria-current="<?= $idx===0?'true':'false' ?>" aria-label="Slide <?= $idx+1 ?>"></button>
          <?php endforeach; ?>
        </div>
        <button class="carousel-control-prev" type="button" data-bs-target="#newCarousel" data-bs-slide="prev"><span class="bi bi-chevron-left text-primary fs-2" aria-hidden="true"></span><span class="visually-hidden">Trước</span></button>
        <button class="carousel-control-next" type="button" data-bs-target="#newCarousel" data-bs-slide="next"><span class="bi bi-chevron-right text-primary fs-2" aria-hidden="true"></span><span class="visually-hidden">Sau</span></button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <section id="sec-sale" class="mb-4">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <div>
        <h2 class="section-title h4 mb-1">Sản phẩm đang khuyến mãi</h2>
        <small class="text-muted">Ưu tiên các sản phẩm có mức giảm giá tốt<?= $keyword || $category || $gender ? ' theo bộ lọc hiện tại' : '' ?>.</small>
      </div>
      <?php $urlSale = 'tatcasanpham.php?' . ($filterQuery ? $filterQuery.'&' : '') . 'view=sale'; ?>
      <a href="<?= h($urlSale) ?>" class="btn btn-outline-primary">Xem tất cả <i class="bi bi-arrow-right"></i></a>
    </div>

    <?php if (!$saleProducts): ?>
      <p class="text-muted small mb-0">Hiện chưa có sản phẩm đang khuyến mãi phù hợp với bộ lọc.</p>
    <?php else: ?>
      <?php $chunks = array_chunk($saleProducts, 3); ?>
      <div id="saleCarousel" class="carousel slide product-carousel" data-bs-ride="carousel">
        <div class="carousel-inner">
          <?php foreach ($chunks as $idx => $chunk): ?>
          <div class="carousel-item <?= $idx===0 ? 'active' : '' ?>">
            <div class="row g-3 g-md-4">
              <?php foreach ($chunk as $p):
                [$giaGoc, $giaSau, $labelKM, $tenKM] = calcPromoPrice($p);
                $swHex     = isset($colorMap[$p['MauSac'] ?? '']) ? $colorMap[$p['MauSac']] : '#9e9e9e';
                $soLuong   = (int)$p['SoLuong'];
                $trangThai = (string)($p['TrangThai'] ?? 'ConHang');
                $isHetHang = ($trangThai !== 'ConHang' || $soLuong <= 0);
                $r = $_SERVER['REQUEST_URI'] ?? 'sanpham.php';
                $redir = urlencode(str_contains($r,'?') ? $r.'&flash=added' : $r.'?flash=added');
              ?>
              <div class="col-12 col-md-4">
                <div class="card product-item position-relative h-100">
                  <?php if ($labelKM): ?><span class="badge text-bg-danger sale-badge"><?= h($labelKM) ?></span><?php endif; ?>
                  <?php if ($isHetHang): ?><span class="badge text-bg-secondary stock-badge">Hết hàng</span><?php endif; ?>
                  <div class="product-thumb">
    <a href="chitietsanpham.php?id=<?= (int)$p['MaSanPham'] ?>">
        <img loading="lazy"
             src="images/<?= h((string)$p['HinhAnhChinh']) ?>"
             alt="<?= h((string)$p['TenSanPham']) ?>"
             class="img-fluid">
    </a>
</div>


                  <div class="card-body d-flex flex-column">
                    <h5 class="card-title mb-2"><?= h((string)$p['TenSanPham']) ?></h5>
                    <div class="mb-2 d-flex flex-wrap gap-1">
                      <?php if (!empty($p['TenDanhMuc'])): ?><span class="pill"><i class="bi bi-grid-3x3-gap"></i> <?= h((string)$p['TenDanhMuc']) ?></span><?php endif; ?>
                      <?php if (!empty($p['ThuongHieu'])): ?><span class="pill"><i class="bi bi-building"></i> <?= h((string)$p['ThuongHieu']) ?></span><?php endif; ?>
                      <?php if (!empty($p['MauSac'])): ?><span class="pill"><span class="swatch" style="background:<?= h($swHex) ?>"></span> <?= h((string)$p['MauSac']) ?></span><?php endif; ?>
                    </div>
                    <div class="mb-1">
                      <?php if ($giaSau < $giaGoc): ?>
                        <span class="fw-bold h6 mb-0"><?= vnd($giaSau) ?></span> <small class="text-muted ms-2 line-through"><?= vnd($giaGoc) ?></small>
                      <?php else: ?>
                        <span class="fw-bold h6 mb-0"><?= vnd($giaGoc) ?></span>
                      <?php endif; ?>
                    </div>
                    <div class="mb-3 small">
                      <?php if ($isHetHang): ?><span class="text-danger">Tạm hết hàng, vui lòng liên hệ.</span><?php else: ?><span class="text-muted">Còn <?= $soLuong ?> sản phẩm.</span><?php endif; ?>
                    </div>
                    <div class="mt-auto d-grid gap-2">
                      <?php if ($isHetHang): ?>
                        <a href="lienhe.php?product=<?= (int)$p['MaSanPham'] ?>" class="btn btn-outline-danger btn-sm">Liên hệ shop</a>
                      <?php else: ?>
                        <a class="btn btn-primary btn-sm" href="giohang.php?action=add&product_id=<?= (int)$p['MaSanPham'] ?>&qty=1&redirect=<?= $redir ?>">Thêm vào giỏ</a>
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
          <?php foreach ($chunks as $idx => $_): ?>
            <button type="button" data-bs-target="#saleCarousel" data-bs-slide-to="<?= $idx ?>" class="<?= $idx===0?'active':'' ?>" aria-current="<?= $idx===0?'true':'false' ?>" aria-label="Slide <?= $idx+1 ?>"></button>
          <?php endforeach; ?>
        </div>
        <button class="carousel-control-prev" type="button" data-bs-target="#saleCarousel" data-bs-slide="prev"><span class="bi bi-chevron-left text-primary fs-2" aria-hidden="true"></span><span class="visually-hidden">Trước</span></button>
        <button class="carousel-control-next" type="button" data-bs-target="#saleCarousel" data-bs-slide="next"><span class="bi bi-chevron-right text-primary fs-2" aria-hidden="true"></span><span class="visually-hidden">Sau</span></button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

</div>

<section class="support-section py-3">
  <div class="container">
    <div class="row g-3 g-md-4">
      <div class="col-12 col-md-4">
        <div class="support-card">
          <span class="support-tag mb-2"><i class="bi bi-gift"></i> Khuyến mãi hiện tại</span>
          <h3>Giảm giá & voucher DreamBag</h3>
          <p>Tận dụng các chương trình <strong>TOÀN SHOP</strong> và <strong>phạm vi sản phẩm</strong> để tối ưu hoá chi phí mua sắm.</p>
          <ul>
            <li>Áp dụng tự động giá sau khuyến mãi.</li>
            <li>Hỗ trợ <strong>mã giảm giá Freeship</strong> cho đơn đủ điều kiện.</li>
            <li>Có thể cộng dồn với chương trình ưu đãi khác (nếu cho phép).</li>
          </ul>
          <a href="gioithieu.php#khuyenmai" class="support-link">Tìm hiểu chi tiết khuyến mãi &rarr;</a>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="support-card">
          <span class="support-tag mb-2"><i class="bi bi-arrow-repeat"></i> Đổi trả linh hoạt</span>
          <h3>Chính sách đổi trả sản phẩm</h3>
          <p>Hỗ trợ đổi trả khi sản phẩm lỗi, sai mẫu hoặc không đúng mô tả.</p>
          <ul>
            <li>Thời gian yêu cầu đổi trả: <strong>theo quy định DreamBag</strong>.</li>
            <li>Xử lý nhanh, cập nhật trạng thái qua tài khoản của bạn.</li>
            <li>Đội ngũ CSKH luôn sẵn sàng hỗ trợ.</li>
          </ul>
          <a href="gioithieu.php#doitra" class="support-link">Xem chi tiết chính sách đổi trả &rarr;</a>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="support-card">
          <span class="support-tag mb-2"><i class="bi bi-shield-check"></i> Bảo hành & CSKH</span>
          <h3>Bảo hành sản phẩm chính hãng</h3>
          <p>Mỗi sản phẩm có thời gian <strong>bảo hành riêng</strong> theo nhà cung cấp.</p>
          <ul>
            <li>Có thể tra cứu lịch sử bảo hành từ đơn hàng.</li>
            <li>Thông báo xử lý qua email / tài khoản DreamBag.</li>
            <li>Cam kết sản phẩm chính hãng, rõ nguồn gốc.</li>
          </ul>
          <a href="lienhe.php" class="support-link">Liên hệ hỗ trợ thêm &rarr;</a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
