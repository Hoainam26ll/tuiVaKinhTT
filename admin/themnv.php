<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// Bật handler lỗi SQL toàn cục
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlynhanvien.php';
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  Hàm trợ giúp  */
function xss(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function phanquyen_tu_chuc_vu(string $chuc_vu): string {
    return ($chuc_vu === 'QuanTriVien') ? 'QuanTriVien' : 'NhanVien';
}

function get_ma_phan_quyen(PDO $pdo, string $ten_phan_quyen): ?int {
    $sql = "SELECT MaPhanQuyen FROM phanquyen WHERE TenPhanQuyen = ? LIMIT 1";
    $st  = $pdo->prepare($sql);
    $st->execute([$ten_phan_quyen]);
    $id = $st->fetchColumn();
    return $id !== false ? (int)$id : null;
}

/* Xử lý tải lên ảnh đại diện */
function tai_len_anh(string $truong = 'AnhDaiDien'): ?string {
    if (!isset($_FILES[$truong]) || $_FILES[$truong]['error'] !== UPLOAD_ERR_OK) return null;

    $tep          = $_FILES[$truong];
    $phan_mo_rong = strtolower(pathinfo($tep['name'], PATHINFO_EXTENSION));
    $chap_nhan    = ['jpg','jpeg','png','gif','webp'];

    if (!in_array($phan_mo_rong, $chap_nhan, true)) {
        throw new PDOException("Ảnh không hợp lệ. Chỉ chấp nhận: " . implode(', ', $chap_nhan));
    }

    $ten_moi = 'nv_' . uniqid('', true) . '.' . $phan_mo_rong;
    $thu_muc = __DIR__ . '/../uploads';
    if (!is_dir($thu_muc)) {
        @mkdir($thu_muc, 0777, true);
    }
    if (!move_uploaded_file($tep['tmp_name'], $thu_muc . '/' . $ten_moi)) {
        throw new PDOException("Không thể lưu ảnh tải lên.");
    }
    return $ten_moi;
}

/*  XỬ LÝ POST: THÊM NHÂN VIÊN  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $ten_dang_nhap = trim($_POST['TenDangNhap'] ?? '');
    $mat_khau      = (string)($_POST['MatKhau'] ?? '');
    $ho_va_ten     = trim($_POST['HoVaTen'] ?? '');
    $email         = trim($_POST['Email'] ?? '');
    $ngay_sinh     = trim($_POST['NgaySinh'] ?? '');
    $gioi_tinh     = (string)($_POST['GioiTinh'] ?? 'Nam');
    $sdt           = trim($_POST['SDT'] ?? '');
    
    // --- XỬ LÝ ĐỊA CHỈ TỪ API ---
    $tinh          = trim($_POST['Tinh'] ?? '');
    $huyen         = trim($_POST['Huyen'] ?? '');
    $xa            = trim($_POST['Xa'] ?? '');
    $chi_tiet      = trim($_POST['DiaChiChiTiet'] ?? '');
    
    // Ghép địa chỉ thành một chuỗi
    $dia_chi = '';
    if ($tinh !== '' && $huyen !== '' && $xa !== '' && $chi_tiet !== '') {
        $dia_chi = "$chi_tiet, $xa, $huyen, $tinh";
    }


    $chuc_vu       = (string)($_POST['ChucVu'] ?? 'NhanVienBanHang');
    $luong         = (string)($_POST['Luong'] ?? '0');

    $backUrl = 'quanlynhanvien.php';

    // Validate cơ bản
    if ($ten_dang_nhap === '' || $mat_khau === '' || $email === '' || $ho_va_ten === '' ||
        $ngay_sinh === '' || $gioi_tinh === '' || $sdt === '' || $dia_chi === '') {
        throw new PDOException("Vui lòng điền đầy đủ thông tin, bao gồm cả địa chỉ chi tiết.");
    }

    if (strlen($mat_khau) < 6) {
        throw new PDOException('Mật khẩu phải có ít nhất 6 ký tự.');
    }

    if ($sdt !== '' && !preg_match('/^[0-9]{10}$/', $sdt)) {
        throw new PDOException('Số điện thoại phải gồm đúng 10 chữ số.');
    }

    $ten_anh = tai_len_anh('AnhDaiDien'); 
    $role    = phanquyen_tu_chuc_vu($chuc_vu);  
    $ma_pq   = get_ma_phan_quyen($pdo, $role);  
    $bam_mat_khau = md5($mat_khau);

    $pdo->beginTransaction();
    try {
        // 1) Tạo tài khoản
        $sqlTK = "INSERT INTO taikhoan (TenDangNhap, MatKhau, Email, PhanQuyen, MaPhanQuyen, TrangThai) VALUES (?, ?, ?, ?, ?, 'HoatDong')";
        $lenh1 = $pdo->prepare($sqlTK);
        $lenh1->execute([$ten_dang_nhap, $bam_mat_khau, $email, $role, $ma_pq]);
        
        $ma_tai_khoan = (int)$pdo->lastInsertId();

        // 1b) Ghi vào bảng taikhoan_phanquyen
        if ($ma_pq !== null) {
            $sqlTKPQ = "INSERT INTO taikhoan_phanquyen (MaTaiKhoan, MaPhanQuyen) VALUES (?, ?)";
            $stTKPQ  = $pdo->prepare($sqlTKPQ);
            $stTKPQ->execute([$ma_tai_khoan, $ma_pq]);
        }

        // 2) Tạo hồ sơ nhân viên
        $lenh2 = $pdo->prepare(
            "INSERT INTO nhanvien
             (MaTaiKhoan, AnhDaiDien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi, ChucVu, Luong)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $lenh2->execute([
            $ma_tai_khoan, $ten_anh ?? '', $ho_va_ten, $ngay_sinh, $gioi_tinh, $sdt, $email, $dia_chi, $chuc_vu, $luong
        ]);

        $pdo->commit();
    } catch (PDOException $loi) {
        $pdo->rollBack();
        if (function_exists('sql_error_page')) {
            sql_error_page($loi, 'Thêm nhân viên', $backUrl, 15);
        } else {
            throw $loi;
        }
    }

    header('Location: quanlynhanvien.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thêm nhân viên</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    body {min-height:100vh;display:flex;flex-direction:row;background:#f8f9fa;}
    .noi-dung {flex:1;}
    .card-form {max-width:900px;margin:0 auto;}
  </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="noi-dung">
  <div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h4 class="mb-2 mb-md-0">Thêm nhân viên</h4>
      <a href="quanlynhanvien.php" class="btn btn-outline-secondary btn-sm">
        <i class="fa-solid fa-arrow-left"></i> Quay lại danh sách
      </a>
    </div>

    <div class="card card-form">
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?= csrf_field() ?>

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Tên đăng nhập <span class="text-danger">*</span></label>
              <input type="text" name="TenDangNhap" class="form-control" required value="<?= xss($_POST['TenDangNhap'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Mật khẩu <span class="text-danger">*</span></label>
              <input type="password" name="MatKhau" class="form-control" required minlength="6">
            </div>

            <div class="col-md-6">
              <label class="form-label">Họ và tên <span class="text-danger">*</span></label>
              <input type="text" name="HoVaTen" class="form-control" required value="<?= xss($_POST['HoVaTen'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email <span class="text-danger">*</span></label>
              <input type="email" name="Email" class="form-control" required value="<?= xss($_POST['Email'] ?? '') ?>">
            </div>

            <div class="col-md-6">
              <label class="form-label">Ngày sinh <span class="text-danger">*</span></label>
              <input type="date" name="NgaySinh" class="form-control" required value="<?= xss($_POST['NgaySinh'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Giới tính <span class="text-danger">*</span></label>
              <select name="GioiTinh" class="form-select" required>
                <option value="Nam" <?= ($_POST['GioiTinh']??'') === 'Nam' ? 'selected' : '' ?>>Nam</option>
                <option value="Nu" <?= ($_POST['GioiTinh']??'') === 'Nu' ? 'selected' : '' ?>>Nữ</option>
                <option value="Khac" <?= ($_POST['GioiTinh']??'') === 'Khac' ? 'selected' : '' ?>>Khác</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Số điện thoại <span class="text-danger">*</span></label>
              <input type="tel" name="SDT" class="form-control" required pattern="[0-9]{10}" maxlength="10" placeholder="09..." value="<?= xss($_POST['SDT'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Lương (đ)</label>
              <input type="number" step="1000" min="0" name="Luong" class="form-control" value="<?= xss($_POST['Luong'] ?? '0') ?>">
            </div>

            <div class="col-12"><hr class="my-2 text-muted"> <label class="fw-bold mb-2">Địa chỉ liên hệ:</label></div>
            
            <div class="col-md-4">
                <label class="form-label">Tỉnh / Thành phố <span class="text-danger">*</span></label>
                <select name="Tinh" id="Tinh" class="form-select" required>
                    <option value="">-- Chọn Tỉnh --</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Quận / Huyện <span class="text-danger">*</span></label>
                <select name="Huyen" id="Huyen" class="form-select" required>
                    <option value="">-- Chọn Huyện --</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Phường / Xã <span class="text-danger">*</span></label>
                <select name="Xa" id="Xa" class="form-select" required>
                    <option value="">-- Chọn Xã --</option>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label">Địa chỉ chi tiết (Số nhà, đường...) <span class="text-danger">*</span></label>
                <input type="text" name="DiaChiChiTiet" class="form-control" required 
                       value="<?= xss($_POST['DiaChiChiTiet'] ?? '') ?>" 
                       placeholder="VD: 123 Đường Nguyễn Huệ">
            </div>
            <div class="col-md-6">
              <label class="form-label">Chức vụ <span class="text-danger">*</span></label>
              <select name="ChucVu" class="form-select" required>
                <option value="NhanVienBanHang" <?= ($_POST['ChucVu']??'') === 'NhanVienBanHang' ? 'selected' : '' ?>>Nhân viên bán hàng</option>
                <option value="NhanVienKho" <?= ($_POST['ChucVu']??'') === 'NhanVienKho' ? 'selected' : '' ?>>Nhân viên kho</option>
                <option value="NhanVienCSKH" <?= ($_POST['ChucVu']??'') === 'NhanVienCSKH' ? 'selected' : '' ?>>Nhân viên CSKH</option>
                <option value="KeToan" <?= ($_POST['ChucVu']??'') === 'KeToan' ? 'selected' : '' ?>>Kế toán</option>
                <option value="QuanTriVien" <?= ($_POST['ChucVu']??'') === 'QuanTriVien' ? 'selected' : '' ?>>Quản trị viên</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Ảnh đại diện</label>
              <input type="file" name="AnhDaiDien" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp">
            </div>
          </div>

          <div class="mt-4 d-flex justify-content-end gap-2">
            <button type="submit" class="btn btn-success px-3">
                <i class="fa-solid fa-floppy-disk me-2"></i> Lưu nhân viên
            </button>
            <a href="quanlynhanvien.php" class="btn btn-outline-primary px-3">
                <i class="fa-solid fa-list me-2"></i> Quản lý Nhân Viên
            </a>
            <a href="quanlydanhmuc.php" class="btn btn-secondary px-3">
                <i class="fa-solid fa-xmark me-2"></i> Hủy
            </a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tinhSelect  = document.getElementById('Tinh');
    const huyenSelect = document.getElementById('Huyen');
    const xaSelect    = document.getElementById('Xa');

    // Giữ lại lựa chọn cũ nếu form bị lỗi reload lại
    const oldTinh  = <?= json_encode($_POST['Tinh']  ?? '') ?>;
    const oldHuyen = <?= json_encode($_POST['Huyen'] ?? '') ?>;
    const oldXa    = <?= json_encode($_POST['Xa']    ?? '') ?>;

    // 1) Load danh sách Tỉnh
    fetch('https://provinces.open-api.vn/api/p/')
        .then(res => res.json())
        .then(data => {
            let html = '<option value="">-- Chọn Tỉnh/Thành phố --</option>';
            data.forEach(t => {
                const selected = (t.name === oldTinh) ? 'selected' : '';
                html += `<option value="${t.name}" data-code="${t.code}" ${selected}>${t.name}</option>`;
            });
            tinhSelect.innerHTML = html;

            if (oldTinh) { loadHuyenByTinh(); }
        })
        .catch(err => console.error('Lỗi tải tỉnh:', err));

    // 2) Sự kiện chọn Tỉnh
    tinhSelect.addEventListener('change', loadHuyenByTinh);

    function loadHuyenByTinh() {
        const selectedOption = tinhSelect.selectedOptions[0];
        huyenSelect.innerHTML = '<option value="">-- Chọn Quận/Huyện --</option>';
        xaSelect.innerHTML    = '<option value="">-- Chọn Phường/Xã --</option>';

        if (!selectedOption) return;
        const tinhCode = selectedOption.getAttribute('data-code');
        if (!tinhCode) return;

        fetch(`https://provinces.open-api.vn/api/p/${tinhCode}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Chọn Quận/Huyện --</option>';
                data.districts.forEach(h => {
                    const selected = (h.name === oldHuyen) ? 'selected' : '';
                    html += `<option value="${h.name}" data-code="${h.code}" ${selected}>${h.name}</option>`;
                });
                huyenSelect.innerHTML = html;

                if (oldHuyen) { loadXaByHuyen(); }
            })
            .catch(err => console.error('Lỗi tải huyện:', err));
    }

    // 3) Sự kiện chọn Huyện
    huyenSelect.addEventListener('change', loadXaByHuyen);

    function loadXaByHuyen() {
        const selectedOption = huyenSelect.selectedOptions[0];
        xaSelect.innerHTML = '<option value="">-- Chọn Phường/Xã --</option>';

        if (!selectedOption) return;
        const huyenCode = selectedOption.getAttribute('data-code');
        if (!huyenCode) return;

        fetch(`https://provinces.open-api.vn/api/d/${huyenCode}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Chọn Phường/Xã --</option>';
                data.wards.forEach(x => {
                    const selected = (x.name === oldXa) ? 'selected' : '';
                    html += `<option value="${x.name}" ${selected}>${x.name}</option>`;
                });
                xaSelect.innerHTML = html;
            })
            .catch(err => console.error('Lỗi tải xã:', err));
    }
});
</script>
</body>
</html>