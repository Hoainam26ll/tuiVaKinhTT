<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// Bật handler lỗi SQL toàn cục cho trang này
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlydonvivanchuyen.php';
    enable_pdo_global_handler_page($backUrl, 15);
}

// Helpers
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function old(array $old, string $key, string $default = ''): string {
    return e($old[$key] ?? $default);
}

$errors = [];
$old    = [
    'TenDonVi'  => '',
    'SDT'       => '',
    'Email'     => '',
    'DiaChi'    => '',
    'Website'   => '',
    'MoTa'      => '',
    'TrangThai' => 'HoatDong',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Lấy dữ liệu
    $old['TenDonVi']  = trim($_POST['TenDonVi'] ?? '');
    $old['SDT']       = trim($_POST['SDT'] ?? '');
    $old['Email']     = trim($_POST['Email'] ?? '');
    $old['DiaChi']    = trim($_POST['DiaChi'] ?? '');
    $old['Website']   = trim($_POST['Website'] ?? '');
    $old['MoTa']      = trim($_POST['MoTa'] ?? '');
    $old['TrangThai'] = $_POST['TrangThai'] ?? 'HoatDong';

    // Validate cơ bản
    if ($old['TenDonVi'] === '')  $errors['TenDonVi'] = 'Vui lòng nhập Tên đơn vị.';
    if ($old['SDT'] === '')       $errors['SDT']      = 'Vui lòng nhập SĐT.';
    if ($old['Email'] === '')     $errors['Email']    = 'Vui lòng nhập Email.';
    if ($old['DiaChi'] === '')    $errors['DiaChi']   = 'Vui lòng nhập Địa chỉ.';

    if ($old['Email'] !== '' && !filter_var($old['Email'], FILTER_VALIDATE_EMAIL)) {
        $errors['Email'] = 'Email không hợp lệ.';
    }
    if ($old['SDT'] !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $old['SDT'])) {
        $errors['SDT'] = 'SĐT chỉ gồm số/ký tự + - và có 8-20 ký tự.';
    }
    if ($old['Website'] !== '' && !filter_var($old['Website'], FILTER_VALIDATE_URL)) {
        $errors['Website'] = 'Website không hợp lệ. Hãy nhập dạng https://...';
    }
    if (!in_array($old['TrangThai'], ['HoatDong','TamDung','NgungHoatDong'], true)) {
        $errors['TrangThai'] = 'Trạng thái không hợp lệ.';
    }

    // Lưu
    if (!$errors) {
        $sql = "INSERT INTO donvivanchuyen (TenDonVi, SDT, Email, DiaChi, Website, MoTa, TrangThai)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        pdo_execute_or_errorpage(
            $stmt,
            [$old['TenDonVi'], $old['SDT'], $old['Email'], $old['DiaChi'], $old['Website'], $old['MoTa'], $old['TrangThai']],
            'Thêm đơn vị vận chuyển',
            'quanlydonvivanchuyen.php'
        );

        header('Location: quanlydonvivanchuyen.php');
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thêm đơn vị vận chuyển</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    body{min-height:100vh;display:flex;flex-direction:row;background:#f8f9fa;}
    .noi-dung{flex:1;}
    .card{border-radius:10px;}
  </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="noi-dung">
  <div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
      <h4 class="mb-2 mb-md-0">Thêm đơn vị vận chuyển</h4>
      <div class="d-flex gap-2 flex-wrap">
        <a href="quanlydonvivanchuyen.php" class="btn btn-outline-secondary">
          <i class="fa-solid fa-list-ul me-1"></i> Quay về danh mục
        </a>
      </div>
    </div>

    <div class="card shadow-sm">
      <div class="card-body">
        <form method="POST" class="row g-3">
          <?= csrf_field() ?>

          <div class="col-md-6">
            <label class="form-label">Tên đơn vị <span class="text-danger">*</span></label>
            <input type="text" name="TenDonVi" class="form-control <?= isset($errors['TenDonVi'])?'is-invalid':'' ?>"
                   value="<?= old($old,'TenDonVi') ?>" autofocus>
            <?php if(isset($errors['TenDonVi'])): ?>
              <div class="invalid-feedback"><?= e($errors['TenDonVi']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-3">
            <label class="form-label">SĐT <span class="text-danger">*</span></label>
            <input type="text" name="SDT" class="form-control <?= isset($errors['SDT'])?'is-invalid':'' ?>"
                   value="<?= old($old,'SDT') ?>">
            <?php if(isset($errors['SDT'])): ?>
              <div class="invalid-feedback"><?= e($errors['SDT']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-3">
            <label class="form-label">Email <span class="text-danger">*</span></label>
            <input type="email" name="Email" class="form-control <?= isset($errors['Email'])?'is-invalid':'' ?>"
                   value="<?= old($old,'Email') ?>">
            <?php if(isset($errors['Email'])): ?>
              <div class="invalid-feedback"><?= e($errors['Email']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-6">
            <label class="form-label">Địa chỉ <span class="text-danger">*</span></label>
            <input type="text" name="DiaChi" class="form-control <?= isset($errors['DiaChi'])?'is-invalid':'' ?>"
                   value="<?= old($old,'DiaChi') ?>">
            <?php if(isset($errors['DiaChi'])): ?>
              <div class="invalid-feedback"><?= e($errors['DiaChi']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-6">
            <label class="form-label">Website</label>
            <input type="text" name="Website" class="form-control <?= isset($errors['Website'])?'is-invalid':'' ?>"
                   placeholder="https://..." value="<?= old($old,'Website') ?>">
            <?php if(isset($errors['Website'])): ?>
              <div class="invalid-feedback"><?= e($errors['Website']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-4">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" class="form-select <?= isset($errors['TrangThai'])?'is-invalid':'' ?>">
              <option value="HoatDong"      <?= $old['TrangThai']==='HoatDong'?'selected':'' ?>>Hoạt động</option>
              <option value="TamDung"       <?= $old['TrangThai']==='TamDung'?'selected':'' ?>>Tạm dừng</option>
              <option value="NgungHoatDong" <?= $old['TrangThai']==='NgungHoatDong'?'selected':'' ?>>Ngừng hoạt động</option>
            </select>
            <?php if(isset($errors['TrangThai'])): ?>
              <div class="invalid-feedback"><?= e($errors['TrangThai']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-12">
            <label class="form-label">Ghi chú</label>
            <textarea name="MoTa" class="form-control" rows="3"><?= old($old,'MoTa') ?></textarea>
          </div>

          <div class="col-12 d-flex gap-2 mt-2">
            <button type="submit" class="btn btn-success">
              <i class="fa-solid fa-floppy-disk me-1"></i> Lưu
            </button>
            <a href="quanlydonvivanchuyen.php" class="btn btn-outline-primary px-3">
        <i class="fa-solid fa-list me-2"></i> Quản lý  đơn vị vận chuyển
    </a>

    <a href="quanlydanhmuc.php" class="btn btn-secondary px-3">
        <i class="fa-solid fa-xmark me-2"></i> Hủy
    </a>
            <button type="reset" class="btn btn-light">Làm lại</button>
          </div>
        </form>
      </div>
    </div>

  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
