<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

try {
    $sqlAutoRemoveExpiredPromo = "
        UPDATE sanpham sp
        JOIN khuyenmai km ON sp.MaKhuyenMai = km.MaKhuyenMai
        SET sp.MaKhuyenMai = NULL
        WHERE km.NgayKetThuc < CURDATE()
    ";
    $pdo->exec($sqlAutoRemoveExpiredPromo);
} catch (PDOException $e) {
    error_log("Lỗi tự động xóa KM: " . $e->getMessage());
}

/*  1.1) BẬT HANDLER TOÀN CỤC  */
$backUrl = 'danhsachsanpham.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  2) INPUTS  */
$keyword   = trim($_GET['keyword']   ?? '');
$category  = trim($_GET['category']  ?? '');
$status    = trim($_GET['status']    ?? '');
$supplier  = trim($_GET['supplier']  ?? '');
$gender    = trim($_GET['gender']    ?? '');
$color     = trim($_GET['color']     ?? '');
//  Inputs cho Chất liệu & Kiểu dáng
$material  = trim($_GET['material']  ?? '');
$style     = trim($_GET['style']     ?? '');

$hasPromo  = trim($_GET['haspromo']  ?? '');
$promoId   = trim($_GET['promo']     ?? '');
$minPrice  = ($_GET['min_price'] ?? '') !== '' ? (float)$_GET['min_price'] : null;
$maxPrice  = ($_GET['max_price'] ?? '') !== '' ? (float)$_GET['max_price'] : null;

$sort      = trim($_GET['sort'] ?? 'newest');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 12;

/*  3) MASTER DATA  */
$categories = [];
$suppliers  = [];
$dbColors   = [];
$promos     = [];

/* Danh mục */
$st = $pdo->prepare("SELECT MaDanhMucSanPham, TenDanhMucSanPham FROM danhmucsanpham WHERE TrangThai='HoatDong' ORDER BY TenDanhMucSanPham ASC");
pdo_execute_or_errorpage($st, [], 'Tải danh mục', $_SERVER['REQUEST_URI']);
$categories = $st->fetchAll(PDO::FETCH_ASSOC);

/* Nhà cung cấp */
$st = $pdo->prepare("SELECT MaNhaCungCap, TenNhaCungCap FROM nhacungcap WHERE TrangThai='HoatDong' ORDER BY TenNhaCungCap ASC");
pdo_execute_or_errorpage($st, [], 'Tải nhà cung cấp', $_SERVER['REQUEST_URI']);
$suppliers = $st->fetchAll(PDO::FETCH_ASSOC);

/* Màu sắc */
$st = $pdo->prepare("SELECT DISTINCT MauSac FROM sanpham WHERE MauSac IS NOT NULL AND MauSac <> '' ORDER BY MauSac ASC");
pdo_execute_or_errorpage($st, [], 'Tải màu sắc', $_SERVER['REQUEST_URI']);
$dbColors = $st->fetchAll(PDO::FETCH_COLUMN);

/* Khuyến mãi */
$st = $pdo->prepare("SELECT MaKhuyenMai, TenKhuyenMai, TrangThai FROM khuyenmai ORDER BY TenKhuyenMai ASC");
pdo_execute_or_errorpage($st, [], 'Tải khuyến mãi', $_SERVER['REQUEST_URI']);
$promos = $st->fetchAll(PDO::FETCH_ASSOC);

/* Bảng màu */
$colorMap = [
    'Đen'=>'#000000','Trắng'=>'#ffffff','Xám'=>'#808080','Ghi'=>'#9e9e9e','Bạc'=>'#c0c0c0',
    'Vàng'=>'#ffd700','Vàng nhạt'=>'#fff59d','Vàng gold'=>'#daa520',
    'Nâu'=>'#8b4513','Nâu bò'=>'#f7931e','Nâu đỏ'=>'#b22222','Nâu hạt dẻ'=>'#a0522d',
    'Đỏ'=>'#ff0000','Đỏ đô'=>'#8b0000','Cam'=>'#ffa500','Cam đất'=>'#d2691e',
    'Hồng'=>'#ff69b4','Hồng phấn'=>'#ffc0cb','Tím'=>'#800080','Tím than'=>'#4b0082','Tím violet'=>'#8a2be2',
    'Xanh lá'=>'#2e7d32','Xanh rêu'=>'#556b2f','Xanh olive'=>'#808000','Xanh ngọc'=>'#00bfa5',
    'Xanh dương'=>'#1e88e5','Xanh biển'=>'#00bcd4','Xanh navy'=>'#000080','Xanh cobalt'=>'#0047ab',
    'Be'=>'#f5f5dc','Kem'=>'#fffdd0','Nude'=>'#e3bc9a','Ghi sáng'=>'#bdbdbd','Ghi đậm'=>'#616161',
    'Bordeaux'=>'#5c0120','Rượu vang'=>'#722f37'
];

/*  4) WHERE + PARAMS  */
$where  = [];
$params = [];

if ($keyword !== '') { $where[] = "sp.TenSanPham LIKE ?";          $params[] = "%{$keyword}%"; }
if ($category !== ''){ $where[] = "sp.MaDanhMucSanPham = ?";       $params[] = (int)$category; }
if ($status !== '')  { $where[] = "sp.TrangThai = ?";              $params[] = $status; }
if ($supplier !== ''){ $where[] = "sp.MaNhaCungCap = ?";           $params[] = (int)$supplier; }
if ($gender !== '')  { $where[] = "sp.GioiTinh = ?";               $params[] = $gender; }
if ($color !== '')   { $where[] = "sp.MauSac = ?";                 $params[] = $color; }
// Lọc theo ChatLieu & KieuDang
if ($material !== ''){ $where[] = "sp.ChatLieu LIKE ?";            $params[] = "%{$material}%"; }
if ($style !== '')   { $where[] = "sp.KieuDang LIKE ?";            $params[] = "%{$style}%"; }

if ($hasPromo === '1') {
    $where[] = "sp.MaKhuyenMai IS NOT NULL";
} elseif ($hasPromo === '0') {
    $where[] = "sp.MaKhuyenMai IS NULL";
}

if ($promoId !== '') {
    if ($promoId === 'none') {
        $where[] = "sp.MaKhuyenMai IS NULL";
    } elseif (ctype_digit($promoId)) {
        $where[] = "sp.MaKhuyenMai = ?";
        $params[] = (int)$promoId;
    }
}

if (!is_null($minPrice)) { $where[] = "sp.Gia >= ?"; $params[] = $minPrice; }
if (!is_null($maxPrice)) { $where[] = "sp.Gia <= ?"; $params[] = $maxPrice; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

/* Sort */
$sortSql = "sp.MaSanPham DESC";
switch ($sort) {
    case 'price_asc':  $sortSql = "sp.Gia ASC";        break;
    case 'price_desc': $sortSql = "sp.Gia DESC";       break;
    case 'qty_asc':    $sortSql = "sp.SoLuong ASC";    break;
    case 'qty_desc':   $sortSql = "sp.SoLuong DESC";   break;
    case 'name_asc':   $sortSql = "sp.TenSanPham ASC"; break;
    case 'name_desc':  $sortSql = "sp.TenSanPham DESC";break;
}

/*  5) COUNT  */
$countSql = "
    SELECT COUNT(*)
    FROM sanpham sp
    JOIN danhmucsanpham dm ON sp.MaDanhMucSanPham = dm.MaDanhMucSanPham
    LEFT JOIN nhacungcap ncc ON sp.MaNhaCungCap = ncc.MaNhaCungCap
    LEFT JOIN khuyenmai km ON sp.MaKhuyenMai = km.MaKhuyenMai
    $whereSql
";
$countStmt = $pdo->prepare($countSql);
pdo_execute_or_errorpage($countStmt, $params, 'Đếm sản phẩm', $_SERVER['REQUEST_URI']);
$total = (int)$countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

/*  6) DATA  */
$dataSql = "
    SELECT 
        sp.MaSanPham, sp.TenSanPham, sp.HinhAnhChinh, sp.Gia, sp.SoLuong, sp.TrangThai,
        sp.MauSac, sp.ChatLieu, sp.KieuDang, sp.GioiTinh, sp.ThoiGianBaoHanh, sp.MaKhuyenMai,
        dm.TenDanhMucSanPham,
        ncc.TenNhaCungCap,
        km.TenKhuyenMai, km.TrangThai AS TrangThaiKM
    FROM sanpham sp
    JOIN danhmucsanpham dm ON sp.MaDanhMucSanPham = dm.MaDanhMucSanPham
    LEFT JOIN nhacungcap ncc ON sp.MaNhaCungCap = ncc.MaNhaCungCap
    LEFT JOIN khuyenmai km ON sp.MaKhuyenMai = km.MaKhuyenMai
    $whereSql
    ORDER BY $sortSql
    LIMIT $perPage OFFSET $offset
";
$stmt = $pdo->prepare($dataSql);
pdo_execute_or_errorpage($stmt, $params, 'Tải danh sách sản phẩm', $_SERVER['REQUEST_URI']);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*  7) Query string giữ filter  */
function buildQueryExceptPage($arr) {
    unset($arr['page']);
    return http_build_query($arr);
}
$qsBase = buildQueryExceptPage($_GET);

include('sidebar.php');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Danh sách sản phẩm - Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet"/>
<link rel="stylesheet" href="../css/danhsach.css">
</head>
<body>
  <div class="main-content">
    <div class="container-fluid py-4">
      <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Danh sách sản phẩm <span class="text-muted fs-6">(<?php echo $total; ?> mục)</span></h4>
        <div class="d-flex gap-2">
          <a href="dashboard.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Quay lại Dashboard</a>
          <a href="danhsachnhacungcap.php" class="btn btn-outline-secondary btn-new"><i class="fa-solid fa-truck"></i> Quản lý NCC</a>
          <a href="quanlykhuyenmai.php" class="btn btn-outline-secondary btn-new"><i class="fas fa-tags"></i> Quản lý khuyến mại</a>
          <a href="quanlydanhgia.php" class="btn btn-outline-secondary btn-new"><i class="fas fa-star"></i> Xử Lý Đánh Giá</a>
          <a href="xuat_sanpham_pdf.php?<?php echo $qsBase; ?>" class="btn btn-outline-danger btn-new" target="_blank"><i class="fas fa-file-pdf"></i> Xuất PDF</a>
          <a href="xuat_sanpham_excel.php?<?php echo $qsBase; ?>" class="btn btn-outline-success btn-new"><i class="fas fa-file-excel"></i> Xuất Excel</a>
          <a href="themsanpham.php" class="btn btn-primary btn-new"><i class="fas fa-plus"></i> Thêm Sản Phẩm </a>
        </div>
      </div>

      <div class="filter-area mb-3">
        <form class="row g-3" method="GET" action="danhsachsanpham.php">
          <div class="col-lg-3 col-md-6">
            <label class="form-label">Từ khóa</label>
            <input type="text" name="keyword" class="form-control" placeholder="Tên sản phẩm..." value="<?php echo htmlspecialchars($keyword); ?>">
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label">Danh mục</label>
            <select name="category" class="form-select">
              <option value="">Tất cả</option>
              <?php foreach($categories as $cat): ?>
              <option value="<?php echo (int)$cat['MaDanhMucSanPham']; ?>" <?php echo ($category==$cat['MaDanhMucSanPham'])?'selected':''; ?>>
                <?php echo htmlspecialchars($cat['TenDanhMucSanPham']); ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label">Nhà cung cấp</label>
            <select name="supplier" class="form-select">
              <option value="">Tất cả</option>
              <?php foreach($suppliers as $s): ?>
              <option value="<?php echo (int)$s['MaNhaCungCap']; ?>" <?php echo ($supplier==$s['MaNhaCungCap'])?'selected':''; ?>>
                <?php echo htmlspecialchars($s['TenNhaCungCap']); ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label">Trạng thái</label>
            <select name="status" class="form-select">
              <option value="">Tất cả</option>
              <option value="ConHang"  <?php echo ($status==='ConHang')?'selected':''; ?>>Còn Hàng</option>
              <option value="HetHang"  <?php echo ($status==='HetHang')?'selected':''; ?>>Hết Hàng</option>
              <option value="NgungBan" <?php echo ($status==='NgungBan')?'selected':''; ?>>Ngừng Bán</option>
            </select>
          </div>
          
          <div class="col-lg-1 col-md-6">
            <label class="form-label">Giới tính</label>
            <select name="gender" class="form-select">
              <option value="">All</option>
              <option value="Unisex" <?php echo ($gender==='Unisex')?'selected':''; ?>>Unisex</option>
              <option value="Nam"    <?php echo ($gender==='Nam')?'selected':''; ?>>Nam</option>
              <option value="Nu"     <?php echo ($gender==='Nu')?'selected':''; ?>>Nữ</option>
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label">Màu sắc</label>
            <select name="color" class="form-select">
              <option value="">Tất cả</option>
              <optgroup label="Bảng màu chuẩn">
                <?php foreach(array_keys($colorMap) as $c): ?>
                <option value="<?php echo htmlspecialchars($c); ?>" <?php echo ($color===$c)?'selected':''; ?>>
                  <?php echo htmlspecialchars($c); ?>
                </option>
                <?php endforeach; ?>
              </optgroup>
              <optgroup label="Màu khác trong kho">
                <?php foreach($dbColors as $c): if (!isset($colorMap[$c])): ?>
                <option value="<?php echo htmlspecialchars($c); ?>" <?php echo ($color===$c)?'selected':''; ?>>
                  <?php echo htmlspecialchars($c); ?>
                </option>
                <?php endif; endforeach; ?>
              </optgroup>
            </select>
          </div>
          
          <div class="col-lg-2 col-md-6">
             <label class="form-label">Chất liệu</label>
             <input type="text" name="material" class="form-control" placeholder="Da, Nhựa..." value="<?php echo htmlspecialchars($material); ?>">
          </div>
          <div class="col-lg-2 col-md-6">
             <label class="form-label">Kiểu dáng</label>
             <input type="text" name="style" class="form-control" placeholder="Tròn, Vuông..." value="<?php echo htmlspecialchars($style); ?>">
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label">Khoảng giá</label>
            <div class="input-group">
              <input type="number" name="min_price" class="form-control" placeholder="Từ" value="<?php echo htmlspecialchars($_GET['min_price'] ?? ''); ?>">
              <span class="input-group-text">-</span>
              <input type="number" name="max_price" class="form-control" placeholder="Đến" value="<?php echo htmlspecialchars($_GET['max_price'] ?? ''); ?>">
            </div>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label">Khuyến mãi (cụ thể)</label>
            <select name="promo" class="form-select">
              <option value="" <?php echo ($promoId==='')?'selected':''; ?>>Tất cả</option>
              <option value="none" <?php echo ($promoId==='none')?'selected':''; ?>>— Không có KM —</option>
              <?php foreach($promos as $km): ?>
                <option value="<?php echo (int)$km['MaKhuyenMai']; ?>" <?php echo ($promoId==$km['MaKhuyenMai'])?'selected':''; ?>>
                  <?php echo htmlspecialchars($km['TenKhuyenMai']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label">Sắp xếp</label>
            <select name="sort" class="form-select">
              <option value="newest"     <?php echo ($sort==='newest')?'selected':''; ?>>Mới nhất</option>
              <option value="name_asc"   <?php echo ($sort==='name_asc')?'selected':''; ?>>Tên A→Z</option>
              <option value="name_desc"  <?php echo ($sort==='name_desc')?'selected':''; ?>>Tên Z→A</option>
              <option value="price_asc"  <?php echo ($sort==='price_asc')?'selected':''; ?>>Giá ↑</option>
              <option value="price_desc" <?php echo ($sort==='price_desc')?'selected':''; ?>>Giá ↓</option>
              <option value="qty_asc"    <?php echo ($sort==='qty_asc')?'selected':''; ?>>Tồn kho ↑</option>
              <option value="qty_desc"   <?php echo ($sort==='qty_desc')?'selected':''; ?>>Tồn kho ↓</option>
            </select>
          </div>
          <div class="col-lg-1 col-md-6 d-flex align-items-end">
             <button type="submit" class="btn btn-primary w-100"><i class="fa-solid fa-filter"></i> Lọc</button>
          </div>
        </form>
      </div>

      <div class="table-responsive">
        <table class="table table-bordered align-middle bg-white table-hover">
          <thead class="table-light">
            <tr class="text-nowrap">
              <th style="width:50px;">STT</th>
              <th style="width:70px;">Ảnh</th>
              <th>Tên sản phẩm</th>
              <th>Danh mục</th>
              <th>Thương hiệu</th>
              <th>Chất liệu</th>
              <th>Kiểu dáng</th>
              <th>Giá</th>
              <th>Tồn</th>
              <th>Màu</th>
              <th>Giới tính</th>
              <th>KM</th>
              <th>Trạng thái</th>
              <th style="width:140px;">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($products): ?>
              <?php
              $sttStart = $offset + 1;
              foreach($products as $i => $p):
                $stt = $sttStart + $i;
                $hex = $colorMap[$p['MauSac']] ?? null;
                $kmBadge = $p['MaKhuyenMai']
                  ? '<span class="badge '.($p['TrangThaiKM']==='HoatDong'?'bg-info':'bg-secondary').'">'.htmlspecialchars($p['TenKhuyenMai'] ?? 'KM').'</span>'
                  : '<span class="text-muted">—</span>';
              ?>
              <tr>
                <td class="text-center"><?php echo (int)$stt; ?></td>

                <td>
                  <?php if (!empty($p['HinhAnhChinh'])): ?>
                    <img src="../images/<?php echo htmlspecialchars($p['HinhAnhChinh']); ?>" alt="" style="width:50px;height:50px;object-fit:cover;border-radius:4px;">
                  <?php else: ?>
                    <img src="../images/no-image.png" alt="No Image" style="width:50px;height:50px;object-fit:cover;opacity:0.5;">
                  <?php endif; ?>
                </td>

                <td class="fw-semibold">
                    <?php echo htmlspecialchars($p['TenSanPham']); ?>
                    <div class="small text-muted">BH: <?php echo $p['ThoiGianBaoHanh']; ?> tháng</div>
                </td>

                <td><?php echo htmlspecialchars($p['TenDanhMucSanPham']); ?></td>

                <td><?php echo htmlspecialchars($p['TenNhaCungCap'] ?? '—'); ?></td>
                
                <td><?php echo htmlspecialchars($p['ChatLieu'] ?? '—'); ?></td>

                <td><?php echo htmlspecialchars($p['KieuDang'] ?? '—'); ?></td>

                <td class="text-end text-danger fw-bold"><?php echo number_format((float)$p['Gia'], 0, ',', '.'); ?>₫</td>

                <td class="text-center"><?php echo (int)$p['SoLuong']; ?></td>

                <td>
                  <?php if ($p['MauSac']): ?>
                    <?php if ($hex): ?>
                        <span class="d-inline-block border" style="width:12px;height:12px;background:<?php echo $hex; ?>;" title="<?php echo htmlspecialchars($p['MauSac']); ?>"></span>
                    <?php endif; ?>
                    <small><?php echo htmlspecialchars($p['MauSac']); ?></small>
                  <?php else: ?>
                    <span class="text-muted">—</span>
                  <?php endif; ?>
                </td>

                <td class="text-center"><?php echo htmlspecialchars($p['GioiTinh'] ?? '—'); ?></td>

                <td><?php echo $kmBadge; ?></td>

                <td class="text-center">
                  <?php
                  if($p['TrangThai'] === 'ConHang')      echo '<span class="badge bg-success">Còn Hàng</span>';
                  elseif($p['TrangThai'] === 'HetHang')  echo '<span class="badge bg-danger">Hết Hàng</span>';
                  else                                   echo '<span class="badge bg-secondary">Ngừng Bán</span>';
                  ?>
                </td>

                <td class="text-nowrap text-center">
                  <a href="../chitietsanpham.php?id=<?php echo (int)$p['MaSanPham']; ?>" class="btn btn-sm btn-info text-white" target="_blank" title="Xem ngoài web">
                    <i class="fas fa-eye"></i>
                  </a>
                  
                  <a href="suasanpham.php?id=<?php echo (int)$p['MaSanPham']; ?>" class="btn btn-sm btn-warning" title="Sửa">
                    <i class="fas fa-edit"></i>
                  </a>

                  <a href="xoasanpham.php?id=<?php echo (int)$p['MaSanPham']; ?>" class="btn btn-sm btn-danger"
                     onclick="return confirm('Bạn có chắc muốn xóa sản phẩm này?');" title="Xóa">
                     <i class="fas fa-trash-alt"></i>
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr><td colspan="14" class="text-center py-4">Không tìm thấy sản phẩm nào phù hợp.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalPages > 1): ?>
      <nav aria-label="Page navigation">
        <ul class="pagination justify-content-center">
          <?php
          $base = 'danhsachsanpham.php?' . $qsBase;
          $prev = max(1, $page-1);
          $next = min($totalPages, $page+1);
          ?>
          <li class="page-item <?php echo ($page<=1)?'disabled':''; ?>">
            <a class="page-link" href="<?php echo $base . '&page=' . $prev; ?>" aria-label="Previous">&laquo;</a>
          </li>
          <?php
          $start = max(1, $page-2);
          $end   = min($totalPages, $page+2);
          if ($start > 1) {
            echo '<li class="page-item"><a class="page-link" href="'.$base.'&page=1">1</a></li>';
            if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
          }
          for ($i=$start; $i<=$end; $i++) {
            echo '<li class="page-item '.($i==$page?'active':'').'"><a class="page-link" href="'.$base.'&page='.$i.'">'.$i.'</a></li>';
          }
          if ($end < $totalPages) {
            if ($end < $totalPages-1) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
            echo '<li class="page-item"><a class="page-link" href="'.$base.'&page='.$totalPages.'">'.$totalPages.'</a></li>';
          }
          ?>
          <li class="page-item <?php echo ($page>=$totalPages)?'disabled':''; ?>">
            <a class="page-link" href="<?php echo $base . '&page=' . $next; ?>" aria-label="Next">&raquo;</a>
          </li>
        </ul>
      </nav>
      <?php endif; ?>
    </div>
  </div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>