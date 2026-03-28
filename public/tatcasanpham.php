<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/includes/header.php';

$keyword  = isset($_GET['keyword'])  ? trim((string)$_GET['keyword'])  : '';
$category = isset($_GET['category']) ? trim((string)$_GET['category']) : '';
$supplier = isset($_GET['supplier']) ? trim((string)$_GET['supplier']) : '';
$color    = isset($_GET['color'])    ? trim((string)$_GET['color'])    : '';
$gender   = isset($_GET['gender'])   ? trim((string)$_GET['gender'])   : '';
$sort     = isset($_GET['sort'])     ? (string)$_GET['sort']           : '';
$minPrice = (isset($_GET['min_price']) && $_GET['min_price'] !== '') ? (float)$_GET['min_price'] : null;
$maxPrice = (isset($_GET['max_price']) && $_GET['max_price'] !== '') ? (float)$_GET['max_price'] : null;
$material = isset($_GET['material']) ? trim((string)$_GET['material']) : '';
$style    = isset($_GET['style'])    ? trim((string)$_GET['style'])    : '';

$categories = $pdo->query("
    SELECT MaDanhMucSanPham, TenDanhMucSanPham 
    FROM danhmucsanpham 
    WHERE TrangThai='HoatDong' 
    ORDER BY TenDanhMucSanPham
")->fetchAll(PDO::FETCH_ASSOC);

$suppliers  = $pdo->query("
    SELECT MaNhaCungCap, TenNhaCungCap 
    FROM nhacungcap 
    WHERE TrangThai='HoatDong' 
    ORDER BY TenNhaCungCap
")->fetchAll(PDO::FETCH_ASSOC);

$attrWhere = "TrangThai IN ('ConHang','HetHang','NgungBan') AND ChatLieu IS NOT NULL AND ChatLieu <> ''";
$attrParams = [];

if ($category !== '') {
    $attrWhere .= " AND MaDanhMucSanPham = ?";
    $attrParams[] = $category;
}

function getDistinctAttributes($pdo, $column, $where, $params) {
    $sql = "SELECT DISTINCT $column FROM sanpham WHERE $where ORDER BY $column";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

$rawMaterials = getDistinctAttributes($pdo, 'ChatLieu', $attrWhere, $attrParams);
$rawStyles    = getDistinctAttributes($pdo, 'KieuDang', str_replace('ChatLieu', 'KieuDang', $attrWhere), $attrParams);

function normalizeList(array $items): array {
    $cleanList = [];
    foreach ($items as $item) {
        $val = trim($item);
        if ($val === '') continue;

        $lower = mb_strtolower($val, 'UTF-8');
        
        if (str_contains($lower, 'nhựa')) {
            $cleanList[] = 'Nhựa';
        } elseif (str_contains($lower, 'da')) {
            $cleanList[] = 'Da';
        } elseif (str_contains($lower, 'kim loại') || str_contains($lower, 'titan')) {
            $cleanList[] = 'Kim loại'; 
        } elseif (str_contains($lower, 'vải')) {
            $cleanList[] = 'Vải';
        } else {
            $cleanList[] = ucfirst($lower); 
        }
    }
    return array_unique($cleanList);
}

$displayMaterials = normalizeList($rawMaterials);
$displayStyles    = $rawStyles;

$dbColors = $pdo->query("
    SELECT DISTINCT MauSac 
    FROM sanpham 
    WHERE MauSac IS NOT NULL AND MauSac <> ''
")->fetchAll(PDO::FETCH_COLUMN);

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
foreach ($dbColors as $c) {
    if (!isset($colorMap[$c])) $colorMap[$c] = '#9e9e9e';
}

$where  = "sp.TrangThai IN ('ConHang','HetHang','NgungBan')";
$params = [];

if ($keyword !== '') { $where .= " AND sp.TenSanPham LIKE ?"; $params[] = "%{$keyword}%"; }
if ($category !== '') { $where .= " AND sp.MaDanhMucSanPham = ?"; $params[] = (int)$category; }
if ($supplier !== '') { $where .= " AND sp.MaNhaCungCap = ?"; $params[] = (int)$supplier; }
if ($color !== '') { $where .= " AND sp.MauSac = ?"; $params[] = $color; }

if ($material !== '') { 
    $where .= " AND sp.ChatLieu LIKE ?"; 
    $params[] = "%{$material}%";
}
if ($style !== '') { 
    $where .= " AND sp.KieuDang LIKE ?"; 
    $params[] = "%{$style}%"; 
}

if ($gender !== '') {
    if ($gender === 'Nam') {
        $where .= " AND sp.GioiTinh IN ('Nam','Unisex')";
    } elseif ($gender === 'Nu') {
        $where .= " AND sp.GioiTinh IN ('Nu','Unisex')";
    } else {
        $where .= " AND sp.GioiTinh = 'Unisex'";
    }
}

if ($minPrice !== null) { $where .= " AND sp.Gia >= ?"; $params[] = $minPrice; }
if ($maxPrice !== null) { $where .= " AND sp.Gia <= ?"; $params[] = $maxPrice; }

$page    = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 9;
$offset  = ($page - 1) * $perPage;

$orderBy = "sp.MaSanPham DESC";
switch ($sort) {
    case 'price_asc':  $orderBy = "sp.Gia ASC"; break;
    case 'price_desc': $orderBy = "sp.Gia DESC"; break;
    case 'name_asc':   $orderBy = "sp.TenSanPham ASC"; break;
    case 'name_desc':  $orderBy = "sp.TenSanPham DESC"; break;
}

$sqlCount = "SELECT COUNT(*) FROM sanpham sp WHERE $where";
$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);
$totalRows  = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$sql = "
SELECT
  sp.MaSanPham,
  sp.TenSanPham,
  sp.HinhAnhChinh,
  sp.Gia,
  sp.MauSac,
  sp.GioiTinh,
  sp.ChatLieu,
  sp.KieuDang,
  sp.TrangThai,
  sp.SoLuong,
  ncc.TenNhaCungCap AS ThuongHieu,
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
LEFT JOIN nhacungcap ncc 
  ON ncc.MaNhaCungCap = sp.MaNhaCungCap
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
        WHEN km2.Loai='Phan_Tram' THEN (km2.GiaTri/100.0)*sp.Gia
        ELSE 0
      END DESC,
      km2.GiamToiDa DESC
    LIMIT 1
  )
WHERE $where
ORDER BY $orderBy
LIMIT ? OFFSET ?";

$stmt = $pdo->prepare($sql);
$bindIndex = 1;
foreach ($params as $p) {
    $stmt->bindValue($bindIndex++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue($bindIndex++, (int)$perPage, PDO::PARAM_INT);
$stmt->bindValue($bindIndex++, (int)$offset,  PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$qs = $_GET;
unset($qs['page']);
$baseQuery = http_build_query($qs);
$mkUrl = fn($p) => 'tatcasanpham.php?' . ($baseQuery ? $baseQuery . '&' : '') . 'page=' . (int)$p;

function vnd(int|float $n): string {
    return number_format((float)$n, 0, ',', '.') . '₫';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Sản phẩm - Túi Xách Shop</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
:root{ --card-bd:#eef0f2;--muted:#6c757d;--shade:#f8f9fb;--chip:#f1f3f5;--chip-bd:#e9ecef; }
.page-hero{background:linear-gradient(90deg,#f8fbff, #fff);border-bottom:1px solid #eef2f6}
.filter-sidebar { background: #fff; border-radius: 8px; border: 1px solid #eef2f6; padding: 1.25rem; }
.filter-title { font-weight: 700; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem; }
.filter-group { margin-bottom: 1.25rem; border-bottom: 1px dashed #e9ecef; padding-bottom: 1.25rem; }
.filter-group:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
.filter-label { font-size: 0.85rem; font-weight: 600; color: #333; margin-bottom: 0.5rem; display: block;}
.card.product-item{transition:box-shadow .25s,transform .25s;border:1px solid var(--card-bd);border-radius:14px;overflow:hidden}
.card.product-item:hover{box-shadow:0 14px 30px rgba(0,0,0,.07);transform:translateY(-2px)}
.card-title{font-size:1rem;font-weight:600;min-height:2.6em}
.sale-badge{position:absolute;top:12px;left:12px; z-index: 5;}
.line-through{text-decoration:line-through;opacity:.75}
.product-thumb{aspect-ratio:1/1;overflow:hidden;background:#f8f9fa}
.product-thumb img{width:100%;height:100%;object-fit:cover;transition:transform .3s,filter .3s;display:block}
.card.product-item:hover .product-thumb img{transform:scale(1.04);filter:saturate(1.05)}
.color-options { display: flex; flex-wrap: wrap; gap: 6px; }
.color-opt { width: 24px; height: 24px; border-radius: 50%; border: 1px solid #ddd; cursor: pointer; position: relative; }
.color-opt:hover { transform: scale(1.1); border-color: #999; }
.color-opt.active { outline: 2px solid #0d6efd; outline-offset: 2px; border-color: transparent; }
@media (max-width: 991.98px) { .filter-sidebar { margin-bottom: 1.5rem; background: #f8f9fa; border: 1px solid #dee2e6; } }
</style>
</head>
<body class="d-flex flex-column min-vh-100">

<div class="page-hero">
  <div class="container py-3">
    <div class="d-flex align-items-center gap-3">
      <i class="bi bi-bag fs-3 text-primary"></i>
      <div>
        <div class="title h4 mb-0">Sản phẩm</div>
        <small class="text-muted">
            Bộ sưu tập mới nhất (<?= number_format($totalRows, 0, ',', '.') ?> sản phẩm)
        </small>
      </div>
    </div>
  </div>
</div>

<div class="container my-4">
    <div class="row">
        <div class="col-lg-3">
            <button class="btn btn-primary w-100 mb-3 d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#filterPanel">
                <i class="bi bi-funnel"></i> Hiển thị bộ lọc
            </button>

            <div class="collapse d-lg-block" id="filterPanel">
                <div class="filter-sidebar">
                    <form method="GET" action="tatcasanpham.php" id="filterForm">
                        <div class="filter-title"><i class="bi bi-sliders"></i> Bộ lọc</div>
                        
                        <div class="filter-group">
                            <label class="filter-label">Tìm kiếm</label>
                            <input type="text" name="keyword" class="form-control form-control-sm" placeholder="Tên sản phẩm..." value="<?= htmlspecialchars($keyword) ?>">
                        </div>

                        <div class="filter-group">
                            <label class="filter-label">Danh mục</label>
                            <select name="category" class="form-select form-select-sm" id="categorySelect" onchange="this.form.submit()">
                                <option value="">Tất cả danh mục</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int)$cat['MaDanhMucSanPham'] ?>" <?= $category == $cat['MaDanhMucSanPham'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat['TenDanhMucSanPham']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            
                        </div>

                        <?php if (!empty($displayMaterials)): ?>
                        <div class="filter-group">
                            <label class="filter-label">Chất liệu</label>
                            <select name="material" class="form-select form-select-sm mb-2">
                                <option value="">Tất cả</option>
                                <?php foreach ($displayMaterials as $mat): ?>
                                    <option value="<?= htmlspecialchars($mat) ?>" <?= $material === $mat ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($mat) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($displayStyles)): ?>
                        <div class="filter-group">
                            <label class="filter-label">Kiểu dáng</label>
                            <select name="style" class="form-select form-select-sm">
                                <option value="">Tất cả</option>
                                <?php foreach ($displayStyles as $st): ?>
                                    <option value="<?= htmlspecialchars($st) ?>" <?= $style === $st ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($st) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <div class="filter-group">
                            <label class="filter-label">Khoảng giá</label>
                            <div class="d-flex gap-1">
                                <input type="number" min="0" name="min_price" class="form-control form-control-sm" placeholder="Min" value="<?= $minPrice!==null?htmlspecialchars((string)$minPrice):'' ?>">
                                <span class="align-self-center">-</span>
                                <input type="number" min="0" name="max_price" class="form-control form-control-sm" placeholder="Max" value="<?= $maxPrice!==null?htmlspecialchars((string)$maxPrice):'' ?>">
                            </div>
                        </div>

                        <div class="filter-group">
                            <label class="filter-label">Màu sắc</label>
                            <input type="hidden" name="color" id="colorInput" value="<?= htmlspecialchars($color) ?>">
                            <div class="color-options" id="colorContainer">
                                <div class="color-opt <?= $color===''?'active':'' ?>" data-value="" title="Tất cả" style="background:linear-gradient(45deg,#ddd,#fff);"></div>
                                <?php foreach ($colorMap as $label => $hex): ?>
                                    <div class="color-opt <?= $color===$label?'active':'' ?>" 
                                         data-value="<?= htmlspecialchars($label) ?>" 
                                         title="<?= htmlspecialchars($label) ?>"
                                         style="background:<?= htmlspecialchars($hex) ?>"></div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="filter-group">
                            <label class="filter-label">Thương hiệu &amp; Giới tính</label>
                            <select name="supplier" class="form-select form-select-sm mb-2">
                                <option value="">Tất cả thương hiệu</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?= (int)$s['MaNhaCungCap'] ?>" <?= $supplier == $s['MaNhaCungCap'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($s['TenNhaCungCap']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select name="gender" class="form-select form-select-sm">
                                <option value="">Giới tính: Tất cả</option>
                                <option value="Nam"     <?= $gender==='Nam'?'selected':''; ?>>Nam</option>
                                <option value="Nu"      <?= $gender==='Nu'?'selected':''; ?>>Nữ</option>
                                <option value="Unisex"  <?= $gender==='Unisex'?'selected':''; ?>>Unisex</option>
                            </select>
                        </div>
                        
                        <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-funnel-fill"></i> Áp dụng
                            </button>
                            <a href="tatcasanpham.php" class="btn btn-outline-secondary btn-sm">Đặt lại</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-9">
            <div class="d-flex justify-content-between align-items-center mb-3 p-2 border rounded bg-white">
                <div class="text-muted small">
                    Hiển thị <b><?= count($rows) ?></b> / <b><?= $totalRows ?></b> kết quả
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted text-nowrap">Sắp xếp:</span>
                    <form method="GET" action="tatcasanpham.php" id="sortForm">
                        <input type="hidden" name="keyword" value="<?= htmlspecialchars($keyword) ?>">
                        <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
                        <input type="hidden" name="supplier" value="<?= htmlspecialchars($supplier) ?>">
                        <input type="hidden" name="color" value="<?= htmlspecialchars($color) ?>">
                        <input type="hidden" name="material" value="<?= htmlspecialchars($material) ?>">
                        <input type="hidden" name="style" value="<?= htmlspecialchars($style) ?>">
                        <input type="hidden" name="gender" value="<?= htmlspecialchars($gender) ?>">
                        <input type="hidden" name="min_price" value="<?= $minPrice ?>">
                        <input type="hidden" name="max_price" value="<?= $maxPrice ?>">
                        
                        <select name="sort" class="form-select form-select-sm" onchange="document.getElementById('sortForm').submit()">
                            <option value="">Mặc định</option>
                            <option value="price_asc"  <?= $sort=='price_asc'?'selected':''; ?>>Giá thấp đến cao</option>
                            <option value="price_desc" <?= $sort=='price_desc'?'selected':''; ?>>Giá cao đến thấp</option>
                            <option value="name_asc"   <?= $sort=='name_asc'?'selected':''; ?>>Tên A-Z</option>
                            <option value="name_desc"  <?= $sort=='name_desc'?'selected':''; ?>>Tên Z-A</option>
                        </select>
                    </form>
                </div>
            </div>

            <?php if (!$rows): ?>
                <div class="text-center py-5 bg-light rounded border border-dashed">
                    <i class="bi bi-search display-6 text-muted"></i>
                    <p class="mt-3 text-muted">Không tìm thấy sản phẩm nào phù hợp.</p>
                    <a href="tatcasanpham.php" class="btn btn-outline-primary btn-sm">Xem tất cả sản phẩm</a>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($rows as $row):

                        $giaGoc = (float)$row['Gia'];
                        $giaSau = $giaGoc;
                        $labelKM = '';

                        $apDungLoai   = null;
                        $apDungGiaTri = null;
                        $apDungCap    = null;
                        $apDungMin    = null;

                        if (!empty($row['Loai_SP'])) {
                            $apDungLoai   = $row['Loai_SP'];
                            $apDungGiaTri = (float)$row['GiaTri_SP'];
                            $apDungCap    = isset($row['GiamToiDa_SP']) ? (float)$row['GiamToiDa_SP'] : null;
                            $apDungMin    = isset($row['DonToiThieu_SP']) ? (float)$row['DonToiThieu_SP'] : null;
                        } elseif (!empty($row['Loai_SHOP'])) {
                            $apDungLoai   = $row['Loai_SHOP'];
                            $apDungGiaTri = (float)$row['GiaTri_SHOP'];
                            $apDungCap    = isset($row['GiamToiDa_SHOP']) ? (float)$row['GiamToiDa_SHOP'] : null;
                            $apDungMin    = isset($row['DonToiThieu_SHOP']) ? (float)$row['DonToiThieu_SHOP'] : null;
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
                                    $labelKM = '-' . round($apDungGiaTri) . '%';
                                } elseif ($apDungLoai === 'SoTien') {
                                    $giam = (float)$apDungGiaTri;
                                    if ($apDungCap !== null) {
                                        $giam = min($giam, (float)$apDungCap);
                                    }
                                    $giaSau = max(0, $giaGoc - $giam);
                                    $labelKM = 'Giảm ' . number_format($apDungGiaTri / 1000) . 'k';
                                }
                            }
                        }

                        $trangThai = (string)($row['TrangThai'] ?? '');
                        $soLuong   = (int)($row['SoLuong'] ?? 0);

                        $isConHang  = ($trangThai === 'ConHang' && $soLuong > 0);
                        $isHetHang  = ($trangThai === 'HetHang' || $soLuong <= 0);
                        $isNgungBan = ($trangThai === 'NgungBan');
                    ?>
                    <div class="col-6 col-md-4">
                        <div class="card product-item h-100 position-relative">
                            <?php if ($labelKM): ?>
                                <span class="badge bg-danger sale-badge"><?= $labelKM ?></span>
                            <?php endif; ?>

                            <?php if ($isNgungBan): ?>
                                <span class="badge bg-secondary position-absolute top-0 end-0 m-2">
                                    Ngừng bán
                                </span>
                            <?php elseif ($isHetHang && !$isConHang): ?>
                                <span class="badge bg-warning text-dark position-absolute top-0 end-0 m-2">
                                    Hết hàng
                                </span>
                            <?php endif; ?>

                            <div class="product-thumb">
                                <a href="chitietsanpham.php?id=<?= (int)$row['MaSanPham'] ?>">
                                    <img loading="lazy"
                                         src="images/<?= htmlspecialchars((string)$row['HinhAnhChinh']) ?>"
                                         alt="<?= htmlspecialchars((string)$row['TenSanPham']) ?>">
                                </a>
                            </div>
                            <div class="card-body d-flex flex-column p-3">
    <div class="text-uppercase text-muted fw-bold" style="font-size: 10px; letter-spacing: 0.5px;">
        <?= !empty($row['ThuongHieu']) ? htmlspecialchars($row['ThuongHieu']) : 'NO BRAND' ?>
    </div>

    <h6 class="card-title text-truncate mb-2 mt-1" style="min-height: auto;">
        <a href="chitietsanpham.php?id=<?= (int)$row['MaSanPham'] ?>" 
           class="text-decoration-none text-dark fw-bold" 
           title="<?= htmlspecialchars((string)$row['TenSanPham']) ?>">
            <?= htmlspecialchars((string)$row['TenSanPham']) ?>
        </a>
    </h6>
    
    <div class="mb-2">
        <?php if(!empty($row['MauSac'])): 
            $mauHienTai = $row['MauSac'];
            // Lấy mã màu từ mảng $colorMap, nếu không có thì mặc định màu xám (#eee)
            $hexColor = isset($colorMap[$mauHienTai]) ? $colorMap[$mauHienTai] : '#eee';
        ?>
            <div class="d-flex align-items-center mb-2" title="Màu: <?= htmlspecialchars($mauHienTai) ?>">
                <span style="
                    display: inline-block;
                    width: 16px; 
                    height: 16px; 
                    border-radius: 50%; 
                    background-color: <?= htmlspecialchars($hexColor) ?>; 
                    border: 1px solid #ced4da;
                    margin-right: 6px;
                "></span>
                <span class="small text-muted" style="font-size: 12px;">
                    <?= htmlspecialchars($mauHienTai) ?>
                </span>
            </div>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-1">
            <?php if(!empty($row['KieuDang'])): ?>
                <span class="badge bg-light text-dark border fw-normal" style="font-size: 10px;">
                    <i class="bi bi-eyeglasses"></i> <?= htmlspecialchars($row['KieuDang']) ?>
                </span>
            <?php endif; ?>

            <?php if(!empty($row['ChatLieu'])): ?>
                <span class="badge bg-light text-dark border fw-normal" style="font-size: 10px;">
                    <i class="bi bi-gem"></i> <?= htmlspecialchars($row['ChatLieu']) ?>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <div class="mt-auto mb-2 pt-2 border-top border-light">
        <div class="d-flex align-items-center justify-content-between">
            <?php if ($giaSau < $giaGoc): ?>
                <div>
                    <div class="text-danger fw-bold" style="font-size: 1.1rem;"><?= vnd($giaSau) ?></div>
                    <div class="text-muted text-decoration-line-through small" style="font-size: 0.8rem;"><?= vnd($giaGoc) ?></div>
                </div>
            <?php else: ?>
                <div class="fw-bold text-dark" style="font-size: 1.1rem;"><?= vnd($giaGoc) ?></div>
            <?php endif; ?>
            
            <?php if ($isConHang): ?>
                <a href="giohang.php?action=add&product_id=<?= (int)$row['MaSanPham'] ?>&qty=1&redirect=<?= urlencode($_SERVER['REQUEST_URI']) ?>" 
                   class="btn btn-primary btn-sm rounded-circle d-flex align-items-center justify-content-center" 
                   style="width: 32px; height: 32px;" 
                   title="Thêm vào giỏ">
                    <i class="bi bi-plus-lg"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isHetHang): ?>
        <div class="text-center bg-light py-1 rounded">
            <span class="text-danger fw-bold small" style="font-size: 11px;">HẾT HÀNG</span>
        </div>
    <?php elseif ($soLuong < 5): ?>
        <div class="text-warning small" style="font-size: 11px;">
            <i class="bi bi-exclamation-circle"></i> Chỉ còn <?= $soLuong ?> cái
        </div>
    <?php endif; ?>
</div>
                            
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($totalPages > 1): ?>
            <div class="mt-4">
                <nav>
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?= $page<=1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= htmlspecialchars($mkUrl(max(1, $page-1))) ?>">&laquo;</a>
                        </li>
                        <?php for ($i=max(1,$page-2); $i<=min($totalPages,$page+2); $i++): ?>
                            <li class="page-item <?= $i===$page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= htmlspecialchars($mkUrl($i)) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page>=$totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= htmlspecialchars($mkUrl(min($totalPages, $page+1))) ?>">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function(){
    const colorContainer = document.getElementById('colorContainer');
    const colorInput = document.getElementById('colorInput');
    if (colorContainer && colorInput){
        colorContainer.querySelectorAll('.color-opt').forEach(opt => {
            opt.addEventListener('click', () => {
                colorContainer.querySelectorAll('.color-opt').forEach(o => o.classList.remove('active'));
                opt.classList.add('active');
                colorInput.value = opt.dataset.value;
            });
        });
    }
});
</script>
</body>
</html>
