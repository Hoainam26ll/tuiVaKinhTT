<?php

declare(strict_types=1);

// Kiểm tra session trước khi start
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/batloisql.php'; 
require_once __DIR__ . '/auth.php'; 
require_staff_or_admin($pdo);

/*  CSRF INIT  */
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/*  LOAD PROMO  */
$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM khuyenmai WHERE MaKhuyenMai = ?");
$stmt->execute([$id]);
$promo = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$promo) { http_response_code(404); die("Không tìm thấy khuyến mãi."); }

/*  FILTERS & PAGING (GET)  */
$keyword  = trim((string)($_GET['keyword']  ?? ''));
$category = trim((string)($_GET['category'] ?? '')); 
$supplier = trim((string)($_GET['supplier'] ?? '')); 
$status   = trim((string)($_GET['status']   ?? '')); 

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset  = ($page - 1) * $perPage;

/*  WHERE BUILD  */
$where  = " WHERE 1=1 ";
$params = [];
if ($keyword !== '') {
  $where .= " AND (sp.TenSanPham LIKE ? OR ncc.TenNhaCungCap LIKE ?)";
  $kw = "%{$keyword}%"; $params[] = $kw; $params[] = $kw;
}
if ($category !== '') { $where .= " AND sp.MaDanhMucSanPham = ?"; $params[] = $category; }
if ($supplier !== '') { $where .= " AND sp.MaNhaCungCap = ?";     $params[] = $supplier; }
if ($status   !== '') { $where .= " AND sp.TrangThai = ?";        $params[] = $status; }

$sqlBase = "
  FROM sanpham sp
  LEFT JOIN nhacungcap ncc ON ncc.MaNhaCungCap = sp.MaNhaCungCap
  LEFT JOIN danhmucsanpham dm ON dm.MaDanhMucSanPham = sp.MaDanhMucSanPham
";

/*  HANDLE POST (attach/detach)  */
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  
  csrf_check(); 

  $action = $_POST['action'] ?? '';          
  $ids    = $_POST['sp'] ?? [];              

  if (!$ids || !is_array($ids)) {
    $err = "Chưa chọn sản phẩm.";
  } else {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    try {
      $pdo->beginTransaction();
      if ($action === 'attach') {
        $q = $pdo->prepare("UPDATE sanpham SET MaKhuyenMai = ? WHERE MaSanPham = ?");
        foreach ($ids as $sid) { $q->execute([$id, $sid]); }
        $msg = "Đã gán khuyến mãi cho ".count($ids)." sản phẩm.";
      } elseif ($action === 'detach') {
        $q = $pdo->prepare("UPDATE sanpham SET MaKhuyenMai = NULL WHERE MaSanPham = ? AND MaKhuyenMai = ?");
        foreach ($ids as $sid) { $q->execute([$sid, $id]); }
        $msg = "Đã bỏ gán khuyến mãi khỏi ".count($ids)." sản phẩm.";
      } else {
        throw new RuntimeException("Hành động không hợp lệ.");
      }
      $pdo->commit();

      $qs = [
        'id'       => $id,
        'keyword'  => $keyword,
        'category' => $category,
        'supplier' => $supplier,
        'status'   => $status,
        'msg'      => $msg
      ];
      header('Location: gan_khuyenmai_sanpham.php?' . http_build_query($qs));
      exit();
    } catch (PDOException $e) {
      $pdo->rollBack();
      if (function_exists('_sql_error_info')) {
        $info = _sql_error_info($e, 'UPDATE sanpham attach/detach');
        $err = $info['message'] ?? ('Lỗi SQL: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
      } else {
        $err = 'Lỗi SQL: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
      }
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $err = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    }
  }
}

/*  LIST DATA  */
try {
  // Count
  $stCnt = $pdo->prepare("SELECT COUNT(*) ".$sqlBase.$where);
  $stCnt->execute($params);
  $total = (int)$stCnt->fetchColumn();
  $pages = (int)ceil($total / $perPage);

  // Page items
  $sqlList = "
    SELECT sp.MaSanPham, sp.TenSanPham, sp.Gia, sp.TrangThai, sp.MaKhuyenMai,
           ncc.TenNhaCungCap, dm.TenDanhMucSanPham
    ".$sqlBase.$where."
    ORDER BY sp.MaSanPham DESC
    LIMIT {$perPage} OFFSET {$offset}
  ";
  $stList = $pdo->prepare($sqlList);
  $stList->execute($params);
  $items = $stList->fetchAll(PDO::FETCH_ASSOC);

  // Filters (dropdowns)
  $cats = $pdo->query("SELECT MaDanhMucSanPham, TenDanhMucSanPham FROM danhmucsanpham ORDER BY TenDanhMucSanPham")->fetchAll(PDO::FETCH_ASSOC);
  $sups = $pdo->query("SELECT MaNhaCungCap, TenNhaCungCap FROM nhacungcap ORDER BY TenNhaCungCap")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  if (function_exists('_sql_error_info')) {
    $info = _sql_error_info($e, 'SELECT sanpham list');
    $err  = $info['message'] ?? ('Lỗi SQL: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
  } else {
    $err  = 'Lỗi SQL: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
  }
  $total = 0; $pages = 1; $items = []; $cats = []; $sups = [];
}

/*  PAGINATION RENDER  */
function pag(int $pages, int $cur, array $q): string {
  if ($pages <= 1) return '';
  $h = '<nav><ul class="pagination justify-content-center">';
  // prev
  $q['page'] = max(1, $cur - 1);
  $h .= '<li class="page-item'.($cur<=1?' disabled':'').'"><a class="page-link" href="?'.http_build_query($q).'">&laquo;</a></li>';
  // window
  $s = max(1, $cur - 2); $e = min($pages, $cur + 2);
  if ($s > 1) { $q['page']=1; $h.='<li class="page-item"><a class="page-link" href="?'.http_build_query($q).'">1</a></li>'; if($s>2)$h.='<li class="page-item disabled"><span class="page-link">…</span></li>'; }
  for ($i=$s; $i<=$e; $i++) { $q['page']=$i; $h.='<li class="page-item'.($i==$cur?' active':'').'"><a class="page-link" href="?'.http_build_query($q).'">'.$i.'</a></li>'; }
  if ($e < $pages) { if ($e < $pages - 1) $h.='<li class="page-item disabled"><span class="page-link">…</span></li>'; $q['page']=$pages; $h.='<li class="page-item"><a class="page-link" href="?'.http_build_query($q).'">'.$pages.'</a></li>'; }
  // next
  $q['page'] = min($pages, $cur + 1);
  $h .= '<li class="page-item'.($cur>=$pages?' disabled':'').'"><a class="page-link" href="?'.http_build_query($q).'">&raquo;</a></li>';
  return $h.'</ul></nav>';
}

/*  VIEW  */
include __DIR__ . '/sidebar.php';
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Gán khuyến mãi → <?= htmlspecialchars((string)$promo['TenKhuyenMai'], ENT_QUOTES, 'UTF-8') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>.cell-nowrap{white-space:nowrap}</style>
</head>
<body class="bg-light">
<div class="container-fluid py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Gán khuyến mãi: <span class="text-primary"><?= htmlspecialchars((string)$promo['TenKhuyenMai'], ENT_QUOTES, 'UTF-8') ?></span></h4>
    <a class="btn btn-light" href="quanlykhuyenmai.php"><i class="fas fa-arrow-left me-1"></i>Quay lại</a>
  </div>

  <?php if(isset($_GET['msg']) && $_GET['msg']!==''): ?>
    <div class="alert alert-success"><?= htmlspecialchars((string)$_GET['msg'], ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>
  <?php if($err): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>

  <form class="row g-3 bg-white p-3 rounded mb-3" method="get">
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <div class="col-md-3">
      <label class="form-label">Từ khóa</label>
      <input name="keyword" class="form-control" value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>" placeholder="Tên SP / NCC">
    </div>
    <div class="col-md-3">
      <label class="form-label">Danh mục</label>
      <select name="category" class="form-select">
        <option value="">Tất cả</option>
        <?php foreach($cats as $c): ?>
          <option value="<?= (int)$c['MaDanhMucSanPham'] ?>" <?= ($category == $c['MaDanhMucSanPham'] ? 'selected' : '') ?>>
            <?= htmlspecialchars((string)$c['TenDanhMucSanPham'], ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Nhà cung cấp</label>
      <select name="supplier" class="form-select">
        <option value="">Tất cả</option>
        <?php foreach($sups as $s): ?>
          <option value="<?= (int)$s['MaNhaCungCap'] ?>" <?= ($supplier == $s['MaNhaCungCap'] ? 'selected' : '') ?>>
            <?= htmlspecialchars((string)$s['TenNhaCungCap'], ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Trạng thái</label>
      <select name="status" class="form-select">
        <option value="">Tất cả</option>
        <option value="ConHang"  <?= ($status==='ConHang'  ? 'selected' : '') ?>>Còn hàng</option>
        <option value="HetHang"  <?= ($status==='HetHang'  ? 'selected' : '') ?>>Hết hàng</option>
        <option value="NgungBan" <?= ($status==='NgungBan' ? 'selected' : '') ?>>Ngừng bán</option>
      </select>
    </div>
    <div class="col-12 d-flex gap-2">
      <button class="btn btn-primary">Lọc</button>
      <a class="btn btn-light" href="gan_khuyenmai_sanpham.php?id=<?= (int)$id ?>">Xóa lọc</a>
    </div>
  </form>

  <form method="post" class="bg-white p-3 rounded">
    <?= csrf_field() ?>
    
    <div class="d-flex justify-content-between align-items-center mb-2">
      <div class="d-flex gap-2">
        <button name="action" value="attach" class="btn btn-success btn-sm">
          <i class="fas fa-link me-1"></i>Gán KM
        </button>
        <button name="action" value="detach" class="btn btn-outline-danger btn-sm">
          <i class="fas fa-unlink me-1"></i>Bỏ gán
        </button>
      </div>
      <div class="text-muted">Tổng: <b><?= number_format($total) ?></b> SP</div>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered align-middle">
        <thead class="table-light">
          <tr>
            <th style="width:40px" class="text-center">
              <input type="checkbox" id="selectAll" class="form-check-input">
            </th>
            <th style="width:60px" class="text-center">STT</th>
            <th>Tên sản phẩm</th>
            <th>Danh mục</th>
            <th>NCC</th>
            <th class="cell-nowrap">Giá</th>
            <th class="cell-nowrap">Trạng thái</th>
            <th class="cell-nowrap">Đang gắn</th>
          </tr>
        </thead>
        <tbody>
        <?php if($items): foreach($items as $index => $it): 
            // Tính số thứ tự
            $stt = $offset + $index + 1;
        ?>
          <tr>
            <td class="text-center">
                <input class="chk form-check-input" type="checkbox" name="sp[]" value="<?= (int)$it['MaSanPham'] ?>">
            </td>
            <td class="text-center fw-bold text-muted"><?= $stt ?></td>
            
            <td><?= htmlspecialchars((string)$it['TenSanPham'], ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)($it['TenDanhMucSanPham'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)($it['TenNhaCungCap'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
            <td class="cell-nowrap"><?= number_format((float)$it['Gia'], 0) ?> ₫</td>
            <td class="cell-nowrap"><?= htmlspecialchars((string)$it['TrangThai'], ENT_QUOTES, 'UTF-8') ?></td>
            <td class="cell-nowrap">
              <?php if ((int)($it['MaKhuyenMai'] ?? 0) === (int)$id): ?>
                <span class="badge bg-success">Đã gắn</span>
              <?php elseif (!empty($it['MaKhuyenMai'])): ?>
                <span class="badge bg-secondary">KM#<?= (int)$it['MaKhuyenMai'] ?></span>
              <?php else: ?>
                <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="8" class="text-center">Không có sản phẩm.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
  </form>

  <div class="mt-3">
    <?= pag($pages, $page, [
      'id'       => $id,
      'keyword'  => $keyword,
      'category' => $category,
      'supplier' => $supplier,
      'status'   => $status
    ]) ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Script xử lý nút "Chọn tất cả"
document.addEventListener('DOMContentLoaded', function() {
    const selectAll = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.chk');

    // 1. Khi tick vào nút Select All ở header
    selectAll.addEventListener('change', function() {
        checkboxes.forEach(chk => {
            chk.checked = selectAll.checked;
        });
    });

    // 2. Khi tick vào từng dòng -> kiểm tra để update lại trạng thái nút Select All
    checkboxes.forEach(chk => {
        chk.addEventListener('change', function() {
            // Nếu có bất kỳ ô nào chưa tick -> bỏ tick Select All
            if (!this.checked) {
                selectAll.checked = false;
            } else {
                // Nếu tất cả đều được tick -> tick Select All
                const allChecked = Array.from(checkboxes).every(c => c.checked);
                selectAll.checked = allChecked;
            }
        });
    });
});
</script>
</body>
</html>