<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/* Bật handler lỗi SQL toàn cục */
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlyphuongthucthanhtoan.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/*  XỬ LÝ POST  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['hanh_dong'] ?? $_POST['action'] ?? '';
    $id     = isset($_POST['MaPhuongThuc']) ? (int)$_POST['MaPhuongThuc'] : 0;

    $ten  = trim($_POST['TenPhuongThuc'] ?? '');
    $moTa = trim($_POST['MoTa'] ?? '');
    $tt   = $_POST['TrangThai'] ?? 'HoatDong';

    $backUrl = 'quanlyphuongthucthanhtoan.php';

    if ($action === 'them') {
        if ($ten === '') {
            throw new PDOException("Thiếu tên phương thức thanh toán.");
        }
        $st = $pdo->prepare("INSERT INTO phuongthucthanhtoan (TenPhuongThuc, MoTa, TrangThai) VALUES (?,?,?)");
        pdo_execute_or_errorpage($st, [$ten, $moTa, $tt], 'Thêm phương thức thanh toán', $backUrl);

    } elseif ($action === 'sua' && $id > 0) {
        $st = $pdo->prepare("UPDATE phuongthucthanhtoan SET TenPhuongThuc=?, MoTa=?, TrangThai=? WHERE MaPhuongThuc=?");
        pdo_execute_or_errorpage($st, [$ten, $moTa, $tt, $id], 'Sửa phương thức thanh toán', $backUrl);

    } elseif ($action === 'xoa' && $id > 0) {
        $st = $pdo->prepare("DELETE FROM phuongthucthanhtoan WHERE MaPhuongThuc=?");
        pdo_execute_or_errorpage($st, [$id], 'Xóa phương thức thanh toán', $backUrl);
    }

    header('Location: quanlyphuongthucthanhtoan.php');
    exit();
}

/*  LỌC / TÌM  */
$keyword = trim($_GET['tukhoa'] ?? $_GET['keyword'] ?? '');
$tt      = trim($_GET['trangthai'] ?? '');

$conditions = [];
$params     = [];

if ($keyword !== '') {
    $conditions[] = "TenPhuongThuc LIKE ?";
    $params[] = "%{$keyword}%";
}
if ($tt !== '' && in_array($tt, ['HoatDong','TamDung','NgungHoatDong'], true)) {
    $conditions[] = "TrangThai = ?";
    $params[] = $tt;
}

$sql = "SELECT * FROM phuongthucthanhtoan";
if ($conditions) {
    $sql .= " WHERE " . implode(' AND ', $conditions);
}
$sql .= " ORDER BY MaPhuongThuc DESC";

$st = $pdo->prepare($sql);
pdo_execute_or_errorpage($st, $params, 'Danh sách phương thức thanh toán', 'quanlyphuongthucthanhtoan.php');
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

/* Query string cho export */
$queryForExport = http_build_query([
    'tukhoa'    => $keyword,
    'trangthai' => $tt,
]);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý phương thức thanh toán</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    body{min-height:100vh;display:flex;flex-direction:row;}
    .noi-dung{flex:1;background:#f8f9fa;}
    .o-loc{background:#fff;padding:12px;border-radius:6px;}
  </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="noi-dung">
  <div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
      <h4 class="mb-2 mb-md-0">Phương thức thanh toán</h4>
      <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalPT" onclick="moThemPT()">
          <i class="fa-solid fa-plus me-1"></i> Thêm phương thức
        </a>
        <a href="xuat_phuongthucthanhtoan_pdf.php?<?= e($queryForExport) ?>" class="btn btn-danger">
          <i class="fa-solid fa-file-pdf me-1"></i> Xuất PDF
        </a>
        <a href="xuat_phuongthucthanhtoan_excel.php?<?= e($queryForExport) ?>" class="btn btn-success">
          <i class="fa-solid fa-file-excel me-1"></i> Xuất Excel
        </a>
        <a href="dashboard.php" class="btn btn-outline-secondary">
          <i class="fas fa-arrow-left"></i> Quay về Dashboard
        </a>
      </div>
    </div>

    <div class="o-loc mb-3">
      <form class="row g-3 align-items-end" method="GET">
        <div class="col-md-6 col-lg-4">
          <label class="form-label" for="tukhoa">Từ khóa</label>
          <input type="text" id="tukhoa" name="tukhoa" class="form-control"
                 placeholder="Nhập tên phương thức..."
                 value="<?= e($keyword) ?>">
        </div>
        <div class="col-md-4 col-lg-3">
          <label class="form-label" for="trangthai">Trạng thái</label>
          <select id="trangthai" name="trangthai" class="form-select">
            <option value="">-- Tất cả --</option>
            <option value="HoatDong"      <?= $tt==='HoatDong'?'selected':'' ?>>Hoạt động</option>
            <option value="TamDung"       <?= $tt==='TamDung'?'selected':'' ?>>Tạm dừng</option>
            <option value="NgungHoatDong" <?= $tt==='NgungHoatDong'?'selected':'' ?>>Ngừng hoạt động</option>
          </select>
        </div>
        <div class="col-md-2 col-lg-2">
          <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-magnifying-glass"></i> Lọc
          </button>
        </div>
      </form>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered table-hover bg-white align-middle">
        <thead class="table-light">
          <tr>
            <th>STT</th>
            <th>Mã</th>
            <th>Tên phương thức</th>
            <th>Trạng thái</th>
            <th>Mô tả</th>
            <th>Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php $stt=1; foreach ($rows as $r): ?>
          <tr>
            <td><?= $stt++ ?></td>
            <td><?= (int)$r['MaPhuongThuc'] ?></td>
            <td><?= e($r['TenPhuongThuc'] ?? '') ?></td>
            <td>
              <?php
                $t = $r['TrangThai'] ?? '';
                $badge = 'secondary'; $txt='Không rõ';
                if ($t==='HoatDong'){ $badge='success'; $txt='Hoạt động'; }
                elseif($t==='TamDung'){ $badge='warning'; $txt='Tạm dừng'; }
                elseif($t==='NgungHoatDong'){ $badge='danger'; $txt='Ngừng hoạt động'; }
              ?>
              <span class="badge bg-<?= $badge ?>"><?= e($txt) ?></span>
            </td>
            <td style="max-width:250px;white-space:pre-wrap;"><?= e($r['MoTa'] ?? '') ?></td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-info"
                onclick='moSuaPT(<?= json_encode($r, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>
                <i class="fas fa-edit"></i>
              </button>
              <form method="POST" class="d-inline" onsubmit="return confirm('Xóa phương thức này?')">
                <?= csrf_field() ?>
                <input type="hidden" name="hanh_dong" value="xoa">
                <input type="hidden" name="MaPhuongThuc" value="<?= (int)$r['MaPhuongThuc'] ?>">
                <button class="btn btn-sm btn-danger"><i class="fas fa-trash-alt"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="6" class="text-center text-muted">Chưa có phương thức thanh toán nào.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<!-- Modal Thêm/Sửa Phương thức -->
<div class="modal fade" id="modalPT" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <div class="modal-header">
          <h5 class="modal-title" id="titleModalPT">Thêm phương thức thanh toán</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <?= csrf_field() ?>
          <input type="hidden" name="hanh_dong" id="hanh_dong" value="them">
          <input type="hidden" name="MaPhuongThuc" id="MaPhuongThuc">

          <div class="col-12">
            <label class="form-label">Tên phương thức</label>
            <input type="text" name="TenPhuongThuc" id="TenPhuongThuc" class="form-control" required>
          </div>

          <div class="col-12">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" id="TrangThai" class="form-select">
              <option value="HoatDong">Hoạt động</option>
              <option value="TamDung">Tạm dừng</option>
              <option value="NgungHoatDong">Ngừng hoạt động</option>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label">Mô tả</label>
            <textarea name="MoTa" id="MoTa" rows="3" class="form-control"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-success">Lưu</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function moThemPT(){
  const modal = new bootstrap.Modal(document.getElementById('modalPT'));
  modal.show();
  document.getElementById('titleModalPT').innerText = 'Thêm phương thức thanh toán';
  document.getElementById('hanh_dong').value = 'them';
  document.getElementById('MaPhuongThuc').value = '';

  document.getElementById('TenPhuongThuc').value = '';
  document.getElementById('TrangThai').value = 'HoatDong';
  document.getElementById('MoTa').value = '';
}

function moSuaPT(row){
  const modal = new bootstrap.Modal(document.getElementById('modalPT'));
  modal.show();
  document.getElementById('titleModalPT').innerText = 'Chỉnh sửa phương thức thanh toán';
  document.getElementById('hanh_dong').value = 'sua';
  document.getElementById('MaPhuongThuc').value = row.MaPhuongThuc || '';

  document.getElementById('TenPhuongThuc').value = row.TenPhuongThuc || '';
  document.getElementById('TrangThai').value = row.TrangThai || 'HoatDong';
  document.getElementById('MoTa').value = row.MoTa || '';
}
</script>
</body>
</html>
