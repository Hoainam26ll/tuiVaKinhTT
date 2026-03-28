<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/* Bật handler lỗi SQL toàn cục */
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlyphuongthucthanhtoan.php';
    enable_pdo_global_handler_page($backUrl, 15);
}

function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/*  XỬ LÝ POST: THÊM  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $ten  = trim($_POST['TenPhuongThuc'] ?? '');
    $moTa = trim($_POST['MoTa'] ?? '');
    $tt   = $_POST['TrangThai'] ?? 'HoatDong';

    $backUrl = 'quanlyphuongthucthanhtoan.php';

    if ($ten === '') {
        throw new PDOException("Thiếu tên phương thức thanh toán.");
    }

    $st = $pdo->prepare(
        "INSERT INTO phuongthucthanhtoan (TenPhuongThuc, MoTa, TrangThai) VALUES (?,?,?)"
    );

    if (function_exists('pdo_execute_or_errorpage')) {
        pdo_execute_or_errorpage($st, [$ten, $moTa, $tt], 'Thêm phương thức thanh toán', $backUrl);
    } else {
        $st->execute([$ten, $moTa, $tt]);
    }

    header('Location: quanlyphuongthucthanhtoan.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thêm phương thức thanh toán</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    body{min-height:100vh;display:flex;flex-direction:row;background:#f8f9fa;}
    .noi-dung{flex:1;}
    .card-form{max-width:700px;margin:0 auto;}
  </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="noi-dung">
  <div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h4 class="mb-2 mb-md-0">Thêm phương thức thanh toán</h4>
      <a href="quanlyphuongthucthanhtoan.php" class="btn btn-outline-secondary btn-sm">
        <i class="fa-solid fa-arrow-left"></i> Quay lại danh sách
      </a>
    </div>

    <div class="card card-form">
      <div class="card-body">
        <form method="POST">
          <?= csrf_field() ?>

          <div class="mb-3">
            <label class="form-label">Tên phương thức <span class="text-danger">*</span></label>
            <input type="text" name="TenPhuongThuc" class="form-control" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" class="form-select">
              <option value="HoatDong">Hoạt động</option>
              <option value="TamDung">Tạm dừng</option>
              <option value="NgungHoatDong">Ngừng hoạt động</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Mô tả</label>
            <textarea name="MoTa" rows="4" class="form-control"
                      placeholder="Mô tả chi tiết về phương thức thanh toán (nếu cần)..."></textarea>
          </div>

          <div class="d-flex justify-content-end gap-2">
            <button type="submit" class="btn btn-success">
              <i class="fa-solid fa-floppy-disk me-1"></i> Lưu phương thức
            </button>
            <a href="quanlyphuongthucthanhtoan.php" class="btn btn-outline-primary px-3">
        <i class="fa-solid fa-list me-2"></i> Quản lý phương thức thanh toán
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
