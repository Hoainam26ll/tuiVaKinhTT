<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/*  (Tuỳ chọn) Bật handler toàn cục riêng với backUrl về list  */
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'danhsachnhacungcap.php';
    enable_pdo_global_handler_page($backUrl, 15);
}

$errors  = [];

$data = [
  'TenNhaCungCap' => '',
  'Email'         => '',
  'SDT'           => '',
  'DiaChi'        => '',
  'MoTa'          => '',
  'TrangThai'     => 'HoatDong',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF của auth.php
    csrf_check();

    $data['TenNhaCungCap'] = trim((string)($_POST['TenNhaCungCap'] ?? ''));
    $data['Email']         = trim((string)($_POST['Email'] ?? ''));
    $data['SDT']           = trim((string)($_POST['SDT'] ?? ''));
    $data['DiaChi']        = trim((string)($_POST['DiaChi'] ?? ''));
    $data['MoTa']          = trim((string)($_POST['MoTa'] ?? ''));
    $data['TrangThai']     = trim((string)($_POST['TrangThai'] ?? 'HoatDong'));

    // Validate cơ bản
    if ($data['TenNhaCungCap'] === '') $errors[] = 'Tên nhà cung cấp là bắt buộc.';
    if ($data['Email'] !== '' && !filter_var($data['Email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email không hợp lệ.';
    if ($data['SDT'] !== '' && !preg_match('/^[0-9]+$/', $data['SDT'])) $errors[] = 'Số điện thoại chỉ được chứa chữ số.';
    if (!in_array($data['TrangThai'], ['HoatDong','NgungHopTac'], true)) $errors[] = 'Trạng thái không hợp lệ.';

    /*  Upload ảnh logo (nếu có)  */
    $logoFile = null;
    if (isset($_FILES['HinhAnh']) && $_FILES['HinhAnh']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['HinhAnh']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Tải ảnh logo thất bại, vui lòng thử lại.';
        } else {
            $tmp  = $_FILES['HinhAnh']['tmp_name'];
            $name = $_FILES['HinhAnh']['name'];
            $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $allow = ['jpg','jpeg','png','webp','gif'];

            if (!in_array($ext, $allow, true)) {
                $errors[] = 'Định dạng ảnh logo không hợp lệ (jpg, jpeg, png, webp, gif).';
            } else {
                $newFileName = uniqid('ncc_', true) . '.' . $ext;
                $destDir = realpath(__DIR__ . '/../images/nhacungcap') ?: (__DIR__ . '/../images/nhacungcap');
                if (!is_dir($destDir)) {
                    @mkdir($destDir, 0775, true);
                }
                $destPath = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR . $newFileName;
                if (!@move_uploaded_file($tmp, $destPath)) {
                    $errors[] = 'Không thể lưu tệp ảnh logo lên máy chủ.';
                } else {
                    $logoFile = $newFileName;
                }
            }
        }
    }

    if (!$errors) {
        $sql = "INSERT INTO nhacungcap (TenNhaCungCap, DiaChi, Email, SDT, TrangThai, MoTa, HinhAnh)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);

        pdo_execute_or_errorpage(
            $stmt,
            [
              $data['TenNhaCungCap'],
              ($data['DiaChi'] !== '' ? $data['DiaChi'] : null),
              ($data['Email']  !== '' ? $data['Email']  : null),
              ($data['SDT']    !== '' ? $data['SDT']    : null),
              $data['TrangThai'],
              ($data['MoTa']   !== '' ? $data['MoTa']   : null),
              $logoFile
            ],
            'Thêm nhà cung cấp',
            'danhsachnhacungcap.php'
        );

        header("Location: danhsachnhacungcap.php");
        exit();
    }
}

include __DIR__ . '/sidebar.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thêm nhà cung cấp</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { min-height: 100vh; display: flex; flex-direction: row; }
    .sidebar { width: 250px; background-color: #343a40; min-height: 100vh; }
    .sidebar .nav-link { color: #fff; }
    .sidebar .nav-link:hover { background-color: #495057; }
    .main-content { flex: 1; background: #f8f9fa; }
    .logo-preview {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 8px;
        border: 1px solid #eee;
        background: #fff;
    }
  </style>
</head>
<body>
  <div class="main-content">
    <nav class="navbar navbar-light bg-white border-bottom"><div class="container-fluid">
      <span class="navbar-brand">Thêm nhà cung cấp</span>
    </div></nav>

    <div class="container py-4">
      <?php if ($errors): ?>
        <div class="alert alert-danger">
          <ul class="mb-0">
            <?php foreach($errors as $er) echo '<li>'.htmlspecialchars((string)$er, ENT_QUOTES, 'UTF-8').'</li>'; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data" class="bg-white p-3 rounded shadow-sm" novalidate>
        <?= csrf_field(); ?> <!-- CSRF hidden -->

        <div class="mb-3">
          <label class="form-label">Tên nhà cung cấp <span class="text-danger">*</span></label>
          <input type="text" name="TenNhaCungCap" class="form-control"
                 value="<?php echo htmlspecialchars((string)$data['TenNhaCungCap'], ENT_QUOTES, 'UTF-8'); ?>" required>
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Email</label>
            <input type="email" name="Email" class="form-control"
                   value="<?php echo htmlspecialchars((string)$data['Email'], ENT_QUOTES, 'UTF-8'); ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Số điện thoại</label>
            <input type="text" name="SDT" class="form-control"
                   value="<?php echo htmlspecialchars((string)$data['SDT'], ENT_QUOTES, 'UTF-8'); ?>">
          </div>
        </div>
        <div class="mb-3 mt-3">
          <label class="form-label">Địa chỉ</label>
          <input type="text" name="DiaChi" class="form-control"
                 value="<?php echo htmlspecialchars((string)$data['DiaChi'], ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="mb-3">
          <label class="form-label">Mô tả</label>
          <textarea name="MoTa" class="form-control" rows="3"><?php echo htmlspecialchars((string)$data['MoTa'], ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>

        <div class="mb-3">
          <label class="form-label">Logo nhà cung cấp</label>
          <input type="file" name="HinhAnh" class="form-control">
          <small class="text-muted">Tuỳ chọn. Hỗ trợ: jpg, jpeg, png, webp, gif. Lưu tại <code>../images/nhacungcap/</code></small>
        </div>

        <div class="mb-3">
          <label class="form-label">Trạng thái</label>
          <select name="TrangThai" class="form-select">
            <option value="HoatDong"    <?php if($data['TrangThai']==='HoatDong') echo 'selected'; ?>>Hoạt động</option>
            <option value="NgungHopTac" <?php if($data['TrangThai']==='NgungHopTac') echo 'selected'; ?>>Ngừng hợp tác</option>
          </select>
        </div>
        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Thêm</button>
          <a href="danhsachnhacungcap.php" class="btn btn-light">Danh Sách Nhà Cung Cấp</a>
          <a href="quanlydanhmuc.php" class="btn btn-secondary px-3">
        <i class="fa-solid fa-xmark me-2"></i> Hủy
    </a>
                      <button type="reset" class="btn btn-light">Làm lại</button>

        </div>
      </form>
    </div>
  </div>
</body>
</html>
