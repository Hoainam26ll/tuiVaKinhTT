<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlylienhe.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* POST: đánh dấu đã phản hồi / xóa */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['hanh_dong'] ?? '';
    $id     = isset($_POST['MaLienHe']) ? (int)$_POST['MaLienHe'] : 0;

    if ($action === 'da_phan_hoi' && $id>0) {
        $st = $pdo->prepare("UPDATE lienhe SET TrangThai='Đã phản hồi' WHERE MaLienHe=?");
        pdo_execute_or_errorpage($st, [$id], 'Cập nhật liên hệ', 'quanlylienhe.php');
    } elseif ($action === 'xoa' && $id>0) {
        $st = $pdo->prepare("DELETE FROM lienhe WHERE MaLienHe=?");
        pdo_execute_or_errorpage($st, [$id], 'Xóa liên hệ', 'quanlylienhe.php');
    }

    header('Location: quanlylienhe.php');
    exit();
}

/* Lọc */
$tt = trim($_GET['trangthai'] ?? '');
$kw = trim($_GET['tukhoa'] ?? '');

$conds = [];
$params = [];

if ($tt !== '' && in_array($tt, ['Chưa xử lý','Đã phản hồi'], true)) {
    $conds[] = "TrangThai = ?";
    $params[] = $tt;
}
if ($kw !== '') {
    $conds[] = "(HoTen LIKE ? OR Email LIKE ? OR ChuDe LIKE ? OR NoiDung LIKE ?)";
    $like = "%{$kw}%";
    $params = array_merge($params, [$like,$like,$like,$like]);
}

$sql = "SELECT * FROM lienhe";
if ($conds) $sql .= " WHERE ".implode(' AND ', $conds);
$sql .= " ORDER BY NgayGui DESC";

$st = $pdo->prepare($sql);
pdo_execute_or_errorpage($st, $params, 'Danh sách liên hệ', 'quanlylienhe.php');
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$queryForExport = http_build_query([
    'tukhoa'    => $kw,
    'trangthai' => $tt,
]);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý liên hệ</title>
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
      <h4 class="mb-2 mb-md-0">Quản lý liên hệ khách hàng</h4>
      <div class="d-flex gap-2 flex-wrap">
        <a href="xuat_lienhe_pdf.php?<?= e($queryForExport) ?>" class="btn btn-danger">
          <i class="fa-solid fa-file-pdf me-1"></i> Xuất PDF
        </a>
        <a href="xuat_lienhe_excel.php?<?= e($queryForExport) ?>" class="btn btn-success">
          <i class="fa-solid fa-file-excel me-1"></i> Xuất Excel
        </a>
        <a href="dashboard.php" class="btn btn-outline-secondary">
          <i class="fas fa-arrow-left"></i> Quay về Dashboard
        </a>
      </div>
    </div>

    <div class="o-loc mb-3">
      <form class="row g-3 align-items-end" method="GET">
        <div class="col-md-5 col-lg-4">
          <label class="form-label" for="tukhoa">Từ khóa</label>
          <input type="text" id="tukhoa" name="tukhoa" class="form-control"
                 placeholder="Họ tên, email, chủ đề, nội dung..."
                 value="<?= e($kw) ?>">
        </div>
        <div class="col-md-4 col-lg-3">
          <label class="form-label" for="trangthai">Trạng thái</label>
          <select id="trangthai" name="trangthai" class="form-select">
            <option value="">-- Tất cả --</option>
            <option value="Chưa xử lý"  <?= $tt==='Chưa xử lý'?'selected':'' ?>>Chưa xử lý</option>
            <option value="Đã phản hồi" <?= $tt==='Đã phản hồi'?'selected':'' ?>>Đã phản hồi</option>
          </select>
        </div>
        <div class="col-md-3 col-lg-2">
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
            <th>Họ tên</th>
            <th>Email</th>
            <th>SĐT</th>
            <th>Chủ đề</th>
            <th>Nội dung</th>
            <th>Ngày gửi</th>
            <th>Trạng thái</th>
            <th>Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php $stt=1; foreach ($rows as $r): ?>
          <tr>
            <td><?= $stt++ ?></td>
            <td><?= (int)$r['MaLienHe'] ?></td>
            <td><?= e($r['HoTen'] ?? '') ?></td>
            <td><?= e($r['Email'] ?? '') ?></td>
            <td><?= e($r['SoDienThoai'] ?? '') ?></td>
            <td><?= e($r['ChuDe'] ?? '') ?></td>
            <td style="max-width:250px;white-space:pre-wrap;"><?= e($r['NoiDung'] ?? '') ?></td>
            <td><?= e($r['NgayGui'] ?? '') ?></td>
            <td>
              <?php
                $t = $r['TrangThai'] ?? '';
                $badge='secondary'; $txt='Không rõ';
                if     ($t==='Chưa xử lý'){ $badge='warning'; $txt='Chưa xử lý'; }
                elseif ($t==='Đã phản hồi'){ $badge='success'; $txt='Đã phản hồi'; }
              ?>
              <span class="badge bg-<?= $badge ?>"><?= e($txt) ?></span>
            </td>
            <td class="text-nowrap">
              <?php if (($r['TrangThai'] ?? '') !== 'Đã phản hồi'): ?>
              <form method="POST" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="hanh_dong" value="da_phan_hoi">
                <input type="hidden" name="MaLienHe" value="<?= (int)$r['MaLienHe'] ?>">
                <button class="btn btn-sm btn-info"><i class="fas fa-check"></i> Đã phản hồi</button>
              </form>
              <?php endif; ?>
              <form method="POST" class="d-inline" onsubmit="return confirm('Xóa liên hệ này?')">
                <?= csrf_field() ?>
                <input type="hidden" name="hanh_dong" value="xoa">
                <input type="hidden" name="MaLienHe" value="<?= (int)$r['MaLienHe'] ?>">
                <button class="btn btn-sm btn-danger"><i class="fas fa-trash-alt"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="10" class="text-center text-muted">Chưa có liên hệ nào.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
