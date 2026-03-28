<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_admin($pdo);

/*  Cấu hình PDO  */
if ($pdo instanceof PDO) {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
}

/*  Flash Helpers  */
function flash_set(string $k, string $v): void { $_SESSION[$k] = $v; }
function flash_get(string $k): string {
    if (!empty($_SESSION[$k])) { $m = (string)$_SESSION[$k]; unset($_SESSION[$k]); return $m; }
    return '';
}

/*  Helper Upload Ảnh (Tái sử dụng)  */
function upload_avatar_edit(string $fieldName): ?string {
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) return null;
    $tmp  = $_FILES[$fieldName]['tmp_name'];
    $name = $_FILES[$fieldName]['name'];
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp'])) return null;
    
    $dir = __DIR__ . '/../uploads/';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    
    $new = uniqid('edit_', true) . '.' . $ext;
    move_uploaded_file($tmp, $dir . $new);
    return $new;
}

$backUrl = 'quanlytaikhoan.php';
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  Lấy ID cần sửa  */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $_SESSION['flash_error'] = 'Thiếu ID tài khoản cần sửa.';
    header("Location: {$backUrl}"); exit();
}

$currentUserId = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);
$isSelf = ($id === $currentUserId);

/*  1. Tải dữ liệu Tài khoản  */
$stmt = $pdo->prepare("SELECT * FROM taikhoan WHERE MaTaiKhoan = ? LIMIT 1");
pdo_execute_or_errorpage($stmt, [$id], 'Tải tài khoản', $backUrl);
$acc = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$acc) {
    $_SESSION['flash_error'] = 'Không tìm thấy tài khoản.';
    header("Location: {$backUrl}"); exit();
}

/*  2. Tải dữ liệu Hồ sơ (NV hoặc KH)  */
$roleGroup = ($acc['PhanQuyen'] === 'KhachHang') ? 'khachhang' : 'nhanvien'; // NhanVien hoặc QuanTriVien đều nằm bảng nhanvien
$stmtProfile = $pdo->prepare("SELECT * FROM $roleGroup WHERE MaTaiKhoan = ? LIMIT 1");
$stmtProfile->execute([$id]);
$profile = $stmtProfile->fetch(PDO::FETCH_ASSOC);

// Nếu chưa có hồ sơ (trường hợp data cũ lỗi), tạo mảng rỗng để tránh lỗi view
if (!$profile) {
    $profile = [
        'HoVaTen' => '', 'NgaySinh' => '', 'GioiTinh' => 'Nam', 
        'SDT' => '', 'DiaChi' => '', 'Luong' => 0, 'AnhDaiDien' => ''
    ];
}

/*  Xử lý POST  */
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        csrf_check();

        //  Data Tài khoản 
        $TenDangNhap = trim((string)($_POST['TenDangNhap'] ?? ''));
        $Email       = trim((string)($_POST['Email'] ?? ''));
        $TrangThai   = trim((string)($_POST['TrangThai'] ?? 'HoatDong'));
        $MatKhauNew  = (string)($_POST['MatKhauMoi'] ?? '');
        
        // Chỉ cho phép đổi quyền giữa Admin <-> Nhân viên (cùng bảng nhanvien). 
        // Không đổi KhachHang <-> NhanVien ở form này vì cấu trúc bảng khác nhau.
        $PhanQuyen = $acc['PhanQuyen']; 
        if (isset($_POST['PhanQuyen']) && !$isSelf) {
            $newRole = $_POST['PhanQuyen'];
            // Logic an toàn: Chỉ đổi nếu cùng nhóm bảng (NV/QTV) hoặc giữ nguyên
            if (($acc['PhanQuyen'] !== 'KhachHang' && $newRole !== 'KhachHang') || $acc['PhanQuyen'] === $newRole) {
                $PhanQuyen = $newRole;
            }
        }

        //  Data Hồ sơ 
        $HoVaTen  = trim((string)$_POST['HoVaTen'] ?? '');
        $NgaySinh = $_POST['NgaySinh'] ?? '';
        $GioiTinh = $_POST['GioiTinh'] ?? 'Nam';
        $SDT      = trim((string)$_POST['SDT'] ?? '');
        $Luong    = isset($_POST['Luong']) ? (float)$_POST['Luong'] : 0;

        //  Logic ĐỊA CHỈ (Quan trọng) 
        // Nếu user chọn Tỉnh mới -> Ghép chuỗi mới.
        // Nếu user để trống Tỉnh -> Giữ nguyên địa chỉ cũ trong DB.
        $TinhAPI  = trim($_POST['Tinh'] ?? '');
        $HuyenAPI = trim($_POST['Huyen'] ?? '');
        $XaAPI    = trim($_POST['Xa'] ?? '');
        $ChiTiet  = trim($_POST['DiaChiChiTiet'] ?? '');
        
        $DiaChiFinal = $profile['DiaChi']; // Mặc định giữ cũ
        
        if (!empty($TinhAPI) && !empty($HuyenAPI) && !empty($XaAPI) && !empty($ChiTiet)) {
            $DiaChiFinal = "$ChiTiet, $XaAPI, $HuyenAPI, $TinhAPI";
        }

        //  Validate cơ bản 
        if ($TenDangNhap === '' || $Email === '' || $HoVaTen === '') {
            throw new RuntimeException('Vui lòng nhập Tên đăng nhập, Email và Họ tên.');
        }

        // Check trùng (trừ chính mình)
        $sCheck = $pdo->prepare("SELECT COUNT(*) FROM taikhoan WHERE (TenDangNhap=? OR Email=?) AND MaTaiKhoan <> ?");
        $sCheck->execute([$TenDangNhap, $Email, $id]);
        if ($sCheck->fetchColumn() > 0) throw new RuntimeException('Tên đăng nhập hoặc Email đã tồn tại.');

        // Xử lý Upload Avatar
        $newAvatar = upload_avatar_edit('AnhDaiDien');
        $AvatarFinal = $newAvatar ? $newAvatar : $profile['AnhDaiDien'];

        $pdo->beginTransaction();

        // 1. Update Tài khoản
        if ($MatKhauNew !== '') {
            $hash = md5($MatKhauNew);
            $sqlTK = "UPDATE taikhoan SET TenDangNhap=?, Email=?, TrangThai=?, PhanQuyen=?, MatKhau=? WHERE MaTaiKhoan=?";
            $pdo->prepare($sqlTK)->execute([$TenDangNhap, $Email, $TrangThai, $PhanQuyen, $hash, $id]);
        } else {
            $sqlTK = "UPDATE taikhoan SET TenDangNhap=?, Email=?, TrangThai=?, PhanQuyen=? WHERE MaTaiKhoan=?";
            $pdo->prepare($sqlTK)->execute([$TenDangNhap, $Email, $TrangThai, $PhanQuyen, $id]);
        }

        // 2. Update Hồ sơ (NV hoặc KH)
        if ($roleGroup === 'nhanvien') {
            $sqlProfile = "UPDATE nhanvien SET HoVaTen=?, NgaySinh=?, GioiTinh=?, SDT=?, DiaChi=?, AnhDaiDien=?, Luong=? WHERE MaTaiKhoan=?";
            $pdo->prepare($sqlProfile)->execute([$HoVaTen, $NgaySinh, $GioiTinh, $SDT, $DiaChiFinal, $AvatarFinal, $Luong, $id]);
        } else {
            $sqlProfile = "UPDATE khachhang SET HoVaTen=?, NgaySinh=?, GioiTinh=?, SDT=?, DiaChi=?, AnhDaiDien=? WHERE MaTaiKhoan=?";
            $pdo->prepare($sqlProfile)->execute([$HoVaTen, $NgaySinh, $GioiTinh, $SDT, $DiaChiFinal, $AvatarFinal, $id]);
        }

        $pdo->commit();
        flash_set('flash_success', 'Cập nhật tài khoản và hồ sơ thành công.');
        header("Location: {$backUrl}");
        exit();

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
<title>Sửa tài khoản</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
  body{min-height:100vh;background:#f6f7fb}
  .card{border:0; box-shadow:0 6px 18px rgba(0,0,0,.06); border-radius:14px}
  .section-header { background: #f8f9fa; padding: 10px 15px; border-radius: 8px; font-weight: bold; margin-bottom: 15px; border-left: 4px solid #0d6efd; }
  .img-preview { width: 80px; height: 80px; object-fit: cover; border-radius: 50%; border: 2px solid #ddd; }
</style>
</head>
<body>
<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Sửa tài khoản #<?=$id?> (<?=$acc['TenDangNhap']?>)</h4>
    <a href="<?=$backUrl?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Danh sách</a>
  </div>

  <?php if($m = flash_get('flash_success')): ?>
    <div class="alert alert-success alert-dismissible fade show"><?=$m?><button class="btn-close" data-bs-dismiss="alert"></button></div>
  <?php endif; ?>
  <?php if(!empty($err)): ?>
    <div class="alert alert-danger alert-dismissible fade show"><?=htmlspecialchars($err)?><button class="btn-close" data-bs-dismiss="alert"></button></div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" autocomplete="off">
    <?= csrf_field(); ?>
    
    <div class="row g-4">
        <!-- Cột trái: Thông tin đăng nhập -->
        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <div class="section-header">Thông tin đăng nhập</div>
                <div class="mb-3">
                    <label class="form-label">Tên đăng nhập</label>
                    <input name="TenDangNhap" class="form-control" value="<?=htmlspecialchars($acc['TenDangNhap'])?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input name="Email" type="email" class="form-control" value="<?=htmlspecialchars($acc['Email'])?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Mật khẩu mới</label>
                    <input name="MatKhauMoi" type="password" class="form-control" placeholder="Bỏ trống nếu không đổi">
                </div>
                <div class="mb-3">
                    <label class="form-label">Trạng thái</label>
                    <select name="TrangThai" class="form-select">
                        <option value="HoatDong" <?=$acc['TrangThai']=='HoatDong'?'selected':''?>>Hoạt động</option>
                        <option value="BiKhoa" <?=$acc['TrangThai']=='BiKhoa'?'selected':''?>>Bị khóa</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Quyền hạn</label>
                    <?php if($isSelf || $acc['PhanQuyen']=='KhachHang'): ?>
                        <input type="text" class="form-control" value="<?=$acc['PhanQuyen']?>" disabled>
                        <input type="hidden" name="PhanQuyen" value="<?=$acc['PhanQuyen']?>">
                        <?php if($isSelf): ?><small class="text-muted">Không thể tự sửa quyền.</small><?php endif; ?>
                    <?php else: ?>
                        <select name="PhanQuyen" class="form-select">
                            <option value="NhanVien" <?=$acc['PhanQuyen']=='NhanVien'?'selected':''?>>Nhân viên</option>
                            <option value="QuanTriVien" <?=$acc['PhanQuyen']=='QuanTriVien'?'selected':''?>>Quản trị viên</option>
                        </select>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Cột phải: Hồ sơ chi tiết -->
        <div class="col-lg-8">
            <div class="card p-3 h-100">
                <div class="section-header">Hồ sơ chi tiết (<?= $roleGroup=='nhanvien' ? 'Nhân viên' : 'Khách hàng' ?>)</div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Họ và tên</label>
                                <input name="HoVaTen" class="form-control" value="<?=htmlspecialchars($profile['HoVaTen'])?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Số điện thoại</label>
                                <input name="SDT" class="form-control" value="<?=htmlspecialchars($profile['SDT'])?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Ngày sinh</label>
                                <input name="NgaySinh" type="date" class="form-control" value="<?=htmlspecialchars($profile['NgaySinh'])?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Giới tính</label>
                                <select name="GioiTinh" class="form-select">
                                    <option value="Nam" <?=$profile['GioiTinh']=='Nam'?'selected':''?>>Nam</option>
                                    <option value="Nu" <?=$profile['GioiTinh']=='Nu'?'selected':''?>>Nữ</option>
                                    <option value="Khac" <?=$profile['GioiTinh']=='Khac'?'selected':''?>>Khác</option>
                                </select>
                            </div>
                            <?php if($roleGroup === 'nhanvien'): ?>
                            <div class="col-md-12">
                                <label class="form-label">Lương cơ bản</label>
                                <input name="Luong" type="number" class="form-control" value="<?=htmlspecialchars((string)$profile['Luong'])?>">
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-4 text-center">
                        <label class="form-label d-block">Ảnh đại diện</label>
                        <?php 
                            $imgUrl = !empty($profile['AnhDaiDien']) ? '../uploads/'.$profile['AnhDaiDien'] : 'https://via.placeholder.com/150';
                        ?>
                        <img src="<?=$imgUrl?>" class="img-preview mb-2" alt="Avatar">
                        <input type="file" name="AnhDaiDien" class="form-control form-control-sm" accept="image/*">
                    </div>

                    <!-- KHU VỰC CẬP NHẬT ĐỊA CHỈ API -->
                    <div class="col-12">
                        <hr>
                        <label class="form-label fw-bold text-primary"><i class="bi bi-geo-alt"></i> Quản lý địa chỉ</label>
                        
                        <div class="alert alert-light border mb-2 py-2">
                            <small class="text-muted fw-bold">Địa chỉ hiện tại trong hệ thống:</small><br>
                            <?= !empty($profile['DiaChi']) ? htmlspecialchars($profile['DiaChi']) : '<span class="text-danger">(Chưa có địa chỉ)</span>' ?>
                        </div>

                        <div class="card card-body bg-light border-0">
                            <p class="mb-2 small text-muted">Muốn đổi địa chỉ? Hãy chọn bên dưới. Nếu không đổi, vui lòng để trống.</p>
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <select name="Tinh" id="Tinh" class="form-select form-select-sm">
                                        <option value="">-- Chọn Tỉnh/TP (Giữ nguyên) --</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <select name="Huyen" id="Huyen" class="form-select form-select-sm">
                                        <option value="">-- Quận/Huyện --</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <select name="Xa" id="Xa" class="form-select form-select-sm">
                                        <option value="">-- Phường/Xã --</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <input name="DiaChiChiTiet" class="form-control form-control-sm" placeholder="Nhập số nhà, tên đường mới...">
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- HẾT KHU VỰC ĐỊA CHỈ -->
                </div>
            </div>
        </div>

        <div class="col-12 text-end">
            <a href="<?=$backUrl?>" class="btn btn-secondary px-4 me-2">Hủy bỏ</a>
            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save"></i> Cập nhật ngay</button>
        </div>
    </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- API HÀNH CHÍNH -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const tinhSelect = document.getElementById('Tinh');
    const huyenSelect = document.getElementById('Huyen');
    const xaSelect = document.getElementById('Xa');

    // 1. Load Tỉnh
    fetch('https://provinces.open-api.vn/api/p/')
        .then(res => res.json())
        .then(data => {
            let html = '<option value="">-- Chọn Tỉnh/TP (Để đổi) --</option>';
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
});
</script>
</body>
</html>