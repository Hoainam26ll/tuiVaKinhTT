<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/*  PDO safe modes  */
if ($pdo instanceof PDO) {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
}

/*  Flash helpers  */
function flash_set(string $k, string $v): void { $_SESSION[$k] = $v; }
function flash_get(string $k): string {
    if (!empty($_SESSION[$k])) {
        $m = (string)$_SESSION[$k];
        unset($_SESSION[$k]);
        return $m;
    }
    return '';
}

/*  Global Error Handler  */
$backUrl = 'themtaikhoan.php';
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  Helpers upload  */
function _uploads_dir(string $sub = 'uploads'): string {
    $root = dirname(__DIR__);
    $dir = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . $sub . DIRECTORY_SEPARATOR;
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    return $dir;
}

function upload_avatar(string $fieldName, string $sub='uploads'): ?string {
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Lỗi upload ảnh (mã '.$_FILES[$fieldName]['error'].')');
    }

    $tmp  = (string)$_FILES[$fieldName]['tmp_name'];
    $name = (string)$_FILES[$fieldName]['name'];
    $size = (int)$_FILES[$fieldName]['size'];

    if ($size > 2 * 1024 * 1024) throw new RuntimeException('Dung lượng ảnh tối đa 2MB');

    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowExt = ['jpg','jpeg','png','gif'];
    if (!in_array($ext, $allowExt, true)) {
        throw new RuntimeException('Ảnh chỉ chấp nhận JPG, JPEG, PNG, GIF');
    }

    $new = uniqid('avt_', true) . '.' . $ext;
    $dir = _uploads_dir($sub);
    if (!@move_uploaded_file($tmp, $dir . $new)) {
        throw new RuntimeException('Tải ảnh đại diện thất bại');
    }
    return $new;
}

/*  Helper ghép địa chỉ  */
function build_address(string $prefix): string {
    $tinh = trim($_POST[$prefix . '_Tinh'] ?? '');
    $huyen = trim($_POST[$prefix . '_Huyen'] ?? '');
    $xa = trim($_POST[$prefix . '_Xa'] ?? '');
    $chitiet = trim($_POST[$prefix . '_DiaChiChiTiet'] ?? '');

    if ($tinh === '' || $huyen === '' || $xa === '' || $chitiet === '') {
        return ''; // Trả về rỗng nếu thiếu thành phần
    }
    return "$chitiet, $xa, $huyen, $tinh";
}

/*  Xử lý POST  */
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    csrf_check();

    $TenDangNhap = trim((string)($_POST['TenDangNhap'] ?? ''));
    $Email       = trim((string)($_POST['Email'] ?? ''));
    $MatKhauRaw  = (string)($_POST['MatKhau'] ?? '');
    $PhanQuyen   = (string)($_POST['PhanQuyen'] ?? 'KhachHang');
    $TrangThai   = (string)($_POST['TrangThai'] ?? 'HoatDong');

    if ($TenDangNhap === '' || $Email === '' || $MatKhauRaw === '') {
        throw new RuntimeException('Vui lòng nhập đủ Tên đăng nhập, Email, Mật khẩu.');
    }
    if (!filter_var($Email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Email không hợp lệ.');
    }
    
    // Check trùng tài khoản
    $s = $pdo->prepare("SELECT COUNT(*) FROM taikhoan WHERE TenDangNhap=? OR Email=?");
    pdo_execute_or_errorpage($s, [$TenDangNhap, $Email], 'Kiểm tra trùng tài khoản', $backUrl);
    if ((int)$s->fetchColumn() > 0) {
        throw new RuntimeException('Tên đăng nhập hoặc Email đã tồn tại trong tài khoản.');
    }

    // Hash MD5
    $MatKhau = md5($MatKhauRaw);

    $pdo->beginTransaction();

    // 1) Tạo tài khoản
    $insTK = $pdo->prepare("INSERT INTO taikhoan (TenDangNhap, MatKhau, Email, PhanQuyen, TrangThai) VALUES (?,?,?,?,?)");
    pdo_execute_or_errorpage($insTK, [$TenDangNhap, $MatKhau, $Email, $PhanQuyen, $TrangThai], 'Tạo tài khoản', $backUrl);
    $uid = (int)$pdo->lastInsertId();

    if ($PhanQuyen === 'KhachHang') {
        // --- XỬ LÝ KHÁCH HÀNG ---
        $KH_HoVaTen  = trim((string)($_POST['KH_HoVaTen'] ?? ''));
        $KH_NgaySinh = trim((string)($_POST['KH_NgaySinh'] ?? ''));
        $KH_GioiTinh = (string)($_POST['KH_GioiTinh'] ?? 'Nam');
        $KH_SDT      = trim((string)($_POST['KH_SDT'] ?? ''));
        
        // Ghép địa chỉ từ API fields
        $KH_DiaChi   = build_address('KH');

        if ($KH_HoVaTen==='' || $KH_NgaySinh==='' || $KH_GioiTinh==='' || $KH_SDT==='' || $KH_DiaChi==='') {
          throw new RuntimeException('Vui lòng nhập đầy đủ hồ sơ Khách hàng (bao gồm Tỉnh, Huyện, Xã, Chi tiết).');
        }

        $s2 = $pdo->prepare("SELECT COUNT(*) FROM khachhang WHERE Email=? OR SDT=?");
        pdo_execute_or_errorpage($s2, [$Email, $KH_SDT], 'Kiểm tra trùng hồ sơ KH', $backUrl);
        if ((int)$s2->fetchColumn() > 0) {
          throw new RuntimeException('Email hoặc SĐT đã tồn tại trong hồ sơ Khách hàng.');
        }

        $KH_Avatar = null;
        if (!empty($_FILES['KH_AnhDaiDien']) && $_FILES['KH_AnhDaiDien']['error'] !== UPLOAD_ERR_NO_FILE) {
          $KH_Avatar = upload_avatar('KH_AnhDaiDien');
        }

        $insKH = $pdo->prepare(
          "INSERT INTO khachhang (MaTaiKhoan, AnhDaiDien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi)
           VALUES (?,?,?,?,?,?,?,?)"
        );
        pdo_execute_or_errorpage(
            $insKH,
            [$uid, $KH_Avatar, $KH_HoVaTen, $KH_NgaySinh, $KH_GioiTinh, $KH_SDT, $Email, $KH_DiaChi],
            'Tạo hồ sơ KH',
            $backUrl
        );

    } else {
        // --- XỬ LÝ NHÂN VIÊN ---
        $NV_HoVaTen  = trim((string)($_POST['NV_HoVaTen'] ?? ''));
        $NV_NgaySinh = trim((string)($_POST['NV_NgaySinh'] ?? ''));
        $NV_GioiTinh = (string)($_POST['NV_GioiTinh'] ?? 'Nam');
        $NV_SDT      = trim((string)($_POST['NV_SDT'] ?? ''));
        $NV_Luong    = ($_POST['NV_Luong'] ?? '') !== '' ? (float)$_POST['NV_Luong'] : 0.0;
        
        // Ghép địa chỉ từ API fields
        $NV_DiaChi   = build_address('NV');

        if ($NV_HoVaTen==='' || $NV_NgaySinh==='' || $NV_GioiTinh==='' || $NV_SDT==='' || $NV_DiaChi==='') {
          throw new RuntimeException('Vui lòng nhập đầy đủ hồ sơ Nhân viên (bao gồm Tỉnh, Huyện, Xã, Chi tiết).');
        }

        $s3 = $pdo->prepare("SELECT COUNT(*) FROM nhanvien WHERE Email=? OR SDT=?");
        pdo_execute_or_errorpage($s3, [$Email, $NV_SDT], 'Kiểm tra trùng hồ sơ NV', $backUrl);
        if ((int)$s3->fetchColumn() > 0) {
          throw new RuntimeException('Email hoặc SĐT đã tồn tại trong hồ sơ Nhân viên.');
        }

        $NV_Avatar = null;
        if (!empty($_FILES['NV_AnhDaiDien']) && $_FILES['NV_AnhDaiDien']['error'] !== UPLOAD_ERR_NO_FILE) {
          $NV_Avatar = upload_avatar('NV_AnhDaiDien');
        }

        $ChucVu = ($PhanQuyen === 'QuanTriVien') ? 'QuanTriVien' : 'NhanVienBanHang';

        $insNV = $pdo->prepare(
          "INSERT INTO nhanvien (MaTaiKhoan, AnhDaiDien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi, ChucVu, Luong)
           VALUES (?,?,?,?,?,?,?,?,?,?)"
        );
        pdo_execute_or_errorpage(
            $insNV,
            [$uid, $NV_Avatar, $NV_HoVaTen, $NV_NgaySinh, $NV_GioiTinh, $NV_SDT, $Email, $NV_DiaChi, $ChucVu, $NV_Luong],
            'Tạo hồ sơ NV',
            $backUrl
        );
    }

    $pdo->commit();
    flash_set('flash_ok', 'Tạo tài khoản thành công (#'.$uid.')');
    header("Location: quanlytaikhoan.php");
    exit;

  } catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $err = $e->getMessage();
  }
}

require_once __DIR__ . '/sidebar.php';
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Thêm tài khoản</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
  body{min-height:100vh;background:#f6f7fb}
  .card{border:0; box-shadow:0 6px 18px rgba(0,0,0,.06); border-radius:14px}
  .section-title{font-weight:600; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-bottom: 15px;}
</style>
</head>
<body>
<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Thêm tài khoản</h4>
    <a href="quanlytaikhoan.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Danh sách</a>
  </div>

  <?php if($m = flash_get('flash_ok')): ?>
    <div class="alert alert-success alert-dismissible fade show">
      <?=$m?><button class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>
  <?php if(!empty($err)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
      <?=htmlspecialchars($err, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?>
      <button class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" class="row g-4" autocomplete="off">
    <?= csrf_field(); ?>

    <div class="col-12">
      <div class="card p-3">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">Tên đăng nhập *</label>
            <input name="TenDangNhap" class="form-control" required value="<?= htmlspecialchars($_POST['TenDangNhap']??'') ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Email *</label>
            <input name="Email" type="email" class="form-control" required value="<?= htmlspecialchars($_POST['Email']??'') ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Mật khẩu *</label>
            <input name="MatKhau" type="password" class="form-control" required>
          </div>
          <div class="col-md-4">
            <label class="form-label">Phân quyền *</label>
            <select name="PhanQuyen" id="role" class="form-select" onchange="toggleSections()" required>
              <option value="KhachHang" <?= ($_POST['PhanQuyen']??'')==='KhachHang'?'selected':'' ?>>Khách hàng</option>
              <option value="NhanVien" <?= ($_POST['PhanQuyen']??'')==='NhanVien'?'selected':'' ?>>Nhân viên</option>
              <option value="QuanTriVien" <?= ($_POST['PhanQuyen']??'')==='QuanTriVien'?'selected':'' ?>>Quản trị viên</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Trạng thái *</label>
            <select name="TrangThai" class="form-select">
              <option value="HoatDong" selected>Hoạt động</option>
              <option value="BiKhoa">Bị khóa</option>
            </select>
          </div>
        </div>
      </div>
    </div>

    <div class="col-12" id="blockKH" style="display:block">
      <div class="card p-3">
        <div class="mb-2 section-title">Thông tin khách hàng</div>
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label">Họ và tên *</label><input name="KH_HoVaTen" class="form-control" value="<?= htmlspecialchars($_POST['KH_HoVaTen']??'') ?>"></div>
          <div class="col-md-4"><label class="form-label">Ngày sinh *</label><input name="KH_NgaySinh" type="date" class="form-control" value="<?= htmlspecialchars($_POST['KH_NgaySinh']??'') ?>"></div>
          <div class="col-md-4">
            <label class="form-label">Giới tính *</label>
            <select name="KH_GioiTinh" class="form-select">
                <option value="Nam">Nam</option>
                <option value="Nu">Nữ</option>
                <option value="Khac">Khác</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label">SĐT *</label><input name="KH_SDT" class="form-control" value="<?= htmlspecialchars($_POST['KH_SDT']??'') ?>"></div>
          <div class="col-md-6">
            <label class="form-label">Ảnh đại diện (tối đa 2MB)</label>
            <input type="file" name="KH_AnhDaiDien" accept="image/*" class="form-control">
          </div>

          <div class="col-12"><hr class="text-muted my-1"><label class="fw-bold my-2">Địa chỉ Khách hàng:</label></div>
          <div class="col-md-4">
             <select name="KH_Tinh" id="KH_Tinh" class="form-select"><option value="">-- Tỉnh/Thành --</option></select>
          </div>
          <div class="col-md-4">
             <select name="KH_Huyen" id="KH_Huyen" class="form-select"><option value="">-- Quận/Huyện --</option></select>
          </div>
          <div class="col-md-4">
             <select name="KH_Xa" id="KH_Xa" class="form-select"><option value="">-- Phường/Xã --</option></select>
          </div>
          <div class="col-12">
             <input name="KH_DiaChiChiTiet" class="form-control" placeholder="Số nhà, tên đường..." value="<?= htmlspecialchars($_POST['KH_DiaChiChiTiet']??'') ?>">
          </div>
        </div>
      </div>
    </div>

    <div class="col-12" id="blockNV" style="display:none">
      <div class="card p-3">
        <div class="mb-2 section-title">Thông tin nhân viên</div>
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label">Họ và tên *</label><input name="NV_HoVaTen" class="form-control" value="<?= htmlspecialchars($_POST['NV_HoVaTen']??'') ?>"></div>
          <div class="col-md-4"><label class="form-label">Ngày sinh *</label><input name="NV_NgaySinh" type="date" class="form-control" value="<?= htmlspecialchars($_POST['NV_NgaySinh']??'') ?>"></div>
          <div class="col-md-4">
            <label class="form-label">Giới tính *</label>
            <select name="NV_GioiTinh" class="form-select">
                <option value="Nam">Nam</option>
                <option value="Nu">Nữ</option>
                <option value="Khac">Khác</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label">SĐT *</label><input name="NV_SDT" class="form-control" value="<?= htmlspecialchars($_POST['NV_SDT']??'') ?>"></div>
          <div class="col-md-4"><label class="form-label">Lương (VND)</label><input name="NV_Luong" type="number" step="1000" min="0" class="form-control" value="<?= htmlspecialchars($_POST['NV_Luong']??'0') ?>"></div>
          <div class="col-md-4">
            <label class="form-label">Ảnh đại diện (tối đa 2MB)</label>
            <input type="file" name="NV_AnhDaiDien" accept="image/*" class="form-control">
          </div>
          
          <div class="col-12"><hr class="text-muted my-1"><label class="fw-bold my-2">Địa chỉ Nhân viên:</label></div>
          <div class="col-md-4">
             <select name="NV_Tinh" id="NV_Tinh" class="form-select"><option value="">-- Tỉnh/Thành --</option></select>
          </div>
          <div class="col-md-4">
             <select name="NV_Huyen" id="NV_Huyen" class="form-select"><option value="">-- Quận/Huyện --</option></select>
          </div>
          <div class="col-md-4">
             <select name="NV_Xa" id="NV_Xa" class="form-select"><option value="">-- Phường/Xã --</option></select>
          </div>
          <div class="col-12">
             <input name="NV_DiaChiChiTiet" class="form-control" placeholder="Số nhà, tên đường..." value="<?= htmlspecialchars($_POST['NV_DiaChiChiTiet']??'') ?>">
          </div>

          <div class="col-12 text-muted">
            <small><i class="bi bi-info-circle"></i> Chức vụ: <b>QuanTriVien</b> → Quản trị viên, <b>NhanVien</b> → Nhân viên bán hàng.</small>
          </div>
        </div>
      </div>
    </div>

    <div class="col-12 d-flex gap-2 justify-content-end">
      <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save"></i> Lưu tài khoản</button>
      <a href="quanlytaikhoan.php" class="btn btn-light border">Danh sách</a>
    </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Logic hiển thị form
function toggleSections(){
  const role = document.getElementById('role').value;
  const kh = document.getElementById('blockKH');
  const nv = document.getElementById('blockNV');
  if(role==='KhachHang'){ kh.style.display='block'; nv.style.display='none'; }
  else { kh.style.display='none'; nv.style.display='block'; }
}
toggleSections();

// Hàm xử lý API địa chỉ (generic cho cả KH và NV)
function setupAddressSelector(idTinh, idHuyen, idXa) {
    const tinhSelect = document.getElementById(idTinh);
    const huyenSelect = document.getElementById(idHuyen);
    const xaSelect = document.getElementById(idXa);

    // 1. Load Tỉnh
    fetch('https://provinces.open-api.vn/api/p/')
        .then(res => res.json())
        .then(data => {
            let html = '<option value="">-- Chọn Tỉnh/Thành --</option>';
            data.forEach(t => html += `<option value="${t.name}" data-code="${t.code}">${t.name}</option>`);
            tinhSelect.innerHTML = html;
        });

    // 2. Chọn Tỉnh -> Load Huyện
    tinhSelect.addEventListener('change', function() {
        const selected = tinhSelect.selectedOptions[0];
        const code = selected.getAttribute('data-code');
        huyenSelect.innerHTML = '<option value="">-- Quận/Huyện --</option>';
        xaSelect.innerHTML = '<option value="">-- Phường/Xã --</option>';
        
        if(code) {
            fetch(`https://provinces.open-api.vn/api/p/${code}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Chọn Quận/Huyện --</option>';
                data.districts.forEach(d => html += `<option value="${d.name}" data-code="${d.code}">${d.name}</option>`);
                huyenSelect.innerHTML = html;
            });
        }
    });

    // 3. Chọn Huyện -> Load Xã
    huyenSelect.addEventListener('change', function() {
        const selected = huyenSelect.selectedOptions[0];
        const code = selected.getAttribute('data-code');
        xaSelect.innerHTML = '<option value="">-- Phường/Xã --</option>';
        
        if(code) {
            fetch(`https://provinces.open-api.vn/api/d/${code}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Chọn Phường/Xã --</option>';
                data.wards.forEach(w => html += `<option value="${w.name}">${w.name}</option>`);
                xaSelect.innerHTML = html;
            });
        }
    });
}

// Khởi chạy cho cả 2 form
document.addEventListener('DOMContentLoaded', function() {
    setupAddressSelector('KH_Tinh', 'KH_Huyen', 'KH_Xa');
    setupAddressSelector('NV_Tinh', 'NV_Huyen', 'NV_Xa');
});
</script>
</body>
</html>