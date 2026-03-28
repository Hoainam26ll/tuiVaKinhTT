<?php
/* admin/quanlynhanvien.php — Quản lý nhân viên (Đã sửa lỗi Modal lặp lại) */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlynhanvien.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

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

function tai_len_anh(string $truong = 'AnhDaiDien'): ?string {
    if (!isset($_FILES[$truong]) || $_FILES[$truong]['error'] !== UPLOAD_ERR_OK) return null;
    $tep = $_FILES[$truong];
    $ext = strtolower(pathinfo($tep['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp'], true)) {
        throw new PDOException("Ảnh không hợp lệ.");
    }
    $new = 'nv_' . uniqid('', true) . '.' . $ext;
    $dir = __DIR__ . '/../uploads';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    move_uploaded_file($tep['tmp_name'], $dir . '/' . $new);
    return $new;
}

/*  XỬ LÝ POST  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $hanh_dong    = $_POST['hanh_dong']    ?? $_POST['action'] ?? '';
    $ma_nhan_vien = isset($_POST['MaNhanVien']) ? (int)$_POST['MaNhanVien'] : 0;

    // Các trường cơ bản
    $ten_dang_nhap = trim($_POST['TenDangNhap'] ?? '');
    $mat_khau      = (string)($_POST['MatKhau'] ?? '');
    $ho_va_ten     = trim($_POST['HoVaTen'] ?? '');
    $email         = trim($_POST['Email'] ?? '');
    $ngay_sinh     = trim($_POST['NgaySinh'] ?? '');
    $gioi_tinh     = (string)($_POST['GioiTinh'] ?? 'Nam');
    $sdt           = trim($_POST['SDT'] ?? '');
    $chuc_vu       = (string)($_POST['ChucVu'] ?? 'NhanVienBanHang');
    $luong         = (string)($_POST['Luong'] ?? '0');

    // --- XỬ LÝ ĐỊA CHỈ API ---
    $tinh     = trim($_POST['Tinh'] ?? '');
    $huyen    = trim($_POST['Huyen'] ?? '');
    $xa       = trim($_POST['Xa'] ?? '');
    $chi_tiet = trim($_POST['DiaChiChiTiet'] ?? '');
    $dia_chi_cu = trim($_POST['DiaChiCu'] ?? ''); 

    // Logic ghép địa chỉ
    $dia_chi = '';
    if ($tinh !== '' && $huyen !== '' && $xa !== '' && $chi_tiet !== '') {
        $dia_chi = "$chi_tiet, $xa, $huyen, $tinh";
    } else {
        if ($hanh_dong === 'sua' && $dia_chi_cu !== '') {
            $dia_chi = $dia_chi_cu;
        }
    }

    $backUrl = 'quanlynhanvien.php';

    if ($sdt !== '' && !preg_match('/^[0-9]{10}$/', $sdt)) {
        throw new PDOException('Số điện thoại phải gồm đúng 10 chữ số.');
    }

    /*  THÊM MỚI  */
    if ($hanh_dong === 'them') {
        if ($ten_dang_nhap === '' || $mat_khau === '' || $email === '' || $ho_va_ten === '' ||
            $ngay_sinh === '' || $gioi_tinh === '' || $sdt === '' || $dia_chi === '') {
            throw new PDOException("Vui lòng điền đầy đủ thông tin (bao gồm chọn đầy đủ Địa chỉ).");
        }
        if (strlen($mat_khau) < 6) throw new PDOException('Mật khẩu tối thiểu 6 ký tự.');

        $ten_anh = tai_len_anh('AnhDaiDien');
        $role    = phanquyen_tu_chuc_vu($chuc_vu);
        $ma_pq   = get_ma_phan_quyen($pdo, $role);
        $bam_mk  = md5($mat_khau);

        $pdo->beginTransaction();
        try {
            $stmtTK = $pdo->prepare("INSERT INTO taikhoan (TenDangNhap, MatKhau, Email, PhanQuyen, MaPhanQuyen, TrangThai) VALUES (?, ?, ?, ?, ?, 'HoatDong')");
            $stmtTK->execute([$ten_dang_nhap, $bam_mk, $email, $role, $ma_pq]);
            $ma_tk = (int)$pdo->lastInsertId();

            if ($ma_pq !== null) {
                $pdo->prepare("INSERT INTO taikhoan_phanquyen (MaTaiKhoan, MaPhanQuyen) VALUES (?, ?)")->execute([$ma_tk, $ma_pq]);
            }

            $stmtNV = $pdo->prepare("INSERT INTO nhanvien (MaTaiKhoan, AnhDaiDien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi, ChucVu, Luong) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmtNV->execute([$ma_tk, $ten_anh ?? '', $ho_va_ten, $ngay_sinh, $gioi_tinh, $sdt, $email, $dia_chi, $chuc_vu, $luong]);

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            sql_error_page($e, 'Thêm nhân viên', $backUrl, 15);
        }

    /*  SỬA  */
    } elseif ($hanh_dong === 'sua' && $ma_nhan_vien > 0) {
        if ($ho_va_ten === '' || $email === '' || $ngay_sinh === '' || $gioi_tinh === '' || $sdt === '' || $dia_chi === '') {
            throw new PDOException("Thiếu dữ liệu bắt buộc (hoặc chưa chọn địa chỉ).");
        }
        if ($mat_khau !== '' && strlen($mat_khau) < 6) throw new PDOException('Mật khẩu mới phải >= 6 ký tự.');

        $ten_anh_moi = tai_len_anh('AnhDaiDien');
        $role  = phanquyen_tu_chuc_vu($chuc_vu);
        $ma_pq = get_ma_phan_quyen($pdo, $role);

        $pdo->beginTransaction();
        try {
            $sql = "UPDATE nhanvien SET HoVaTen=?, NgaySinh=?, GioiTinh=?, SDT=?, Email=?, DiaChi=?, ChucVu=?, Luong=?";
            $arg = [$ho_va_ten, $ngay_sinh, $gioi_tinh, $sdt, $email, $dia_chi, $chuc_vu, $luong];
            if ($ten_anh_moi) {
                $sql .= ", AnhDaiDien=?";
                $arg[] = $ten_anh_moi;
            }
            $sql .= " WHERE MaNhanVien=?";
            $arg[] = $ma_nhan_vien;
            $pdo->prepare($sql)->execute($arg);

            $stmtGetTK = $pdo->prepare("SELECT MaTaiKhoan FROM nhanvien WHERE MaNhanVien=?");
            $stmtGetTK->execute([$ma_nhan_vien]);
            $ma_tk = (int)$stmtGetTK->fetchColumn();

            if ($ma_tk) {
                $pdo->prepare("UPDATE taikhoan SET Email=?, PhanQuyen=?, MaPhanQuyen=? WHERE MaTaiKhoan=?")->execute([$email, $role, $ma_pq, $ma_tk]);
                
                $pdo->prepare("DELETE FROM taikhoan_phanquyen WHERE MaTaiKhoan=?")->execute([$ma_tk]);
                if ($ma_pq !== null) {
                    $pdo->prepare("INSERT INTO taikhoan_phanquyen (MaTaiKhoan, MaPhanQuyen) VALUES (?, ?)")->execute([$ma_tk, $ma_pq]);
                }

                if ($mat_khau !== '') {
                    $pdo->prepare("UPDATE taikhoan SET MatKhau=? WHERE MaTaiKhoan=?")->execute([md5($mat_khau), $ma_tk]);
                }
            }
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            sql_error_page($e, 'Cập nhật nhân viên', $backUrl, 15);
        }

    /*  XÓA  */
    } elseif ($hanh_dong === 'xoa' && $ma_nhan_vien > 0) {
        $pdo->beginTransaction();
        try {
            $stmtGetTK = $pdo->prepare("SELECT MaTaiKhoan FROM nhanvien WHERE MaNhanVien=?");
            $stmtGetTK->execute([$ma_nhan_vien]);
            $ma_tk = (int)$stmtGetTK->fetchColumn();

            $pdo->prepare("DELETE FROM nhanvien WHERE MaNhanVien=?")->execute([$ma_nhan_vien]);
            if ($ma_tk) {
                $pdo->prepare("DELETE FROM taikhoan WHERE MaTaiKhoan=?")->execute([$ma_tk]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            sql_error_page($e, 'Xoá nhân viên', $backUrl, 15);
        }
    }
    header("Location: quanlynhanvien.php");
    exit();
}

/*  LỌC / TÌM KIẾM  */
$tu_khoa = trim($_GET['tukhoa'] ?? $_GET['keyword'] ?? '');
if ($tu_khoa !== '') {
    $sql = "SELECT nv.*, tk.TenDangNhap, tk.TrangThai AS TrangThaiTK FROM nhanvien nv JOIN taikhoan tk ON nv.MaTaiKhoan = tk.MaTaiKhoan WHERE nv.HoVaTen LIKE ? OR nv.Email LIKE ? OR nv.SDT LIKE ? OR tk.TenDangNhap LIKE ? OR nv.ChucVu LIKE ? ORDER BY nv.MaNhanVien DESC";
    $like = "%{$tu_khoa}%";
    $lenh = $pdo->prepare($sql);
    $lenh->execute([$like,$like,$like,$like,$like]);
    $ds = $lenh->fetchAll(PDO::FETCH_ASSOC);
} else {
    $sql = "SELECT nv.*, tk.TenDangNhap, tk.TrangThai AS TrangThaiTK FROM nhanvien nv JOIN taikhoan tk ON nv.MaTaiKhoan = tk.MaTaiKhoan ORDER BY nv.MaNhanVien DESC";
    $lenh = $pdo->prepare($sql);
    $lenh->execute();
    $ds = $lenh->fetchAll(PDO::FETCH_ASSOC);
}
$exportQuery = http_build_query(['tukhoa' => $tu_khoa]);
$pdfUrl   = 'xuat_nhanvien_pdf.php' . ($exportQuery ? ('?' . $exportQuery) : '');
$excelUrl = 'xuat_nhanvien_excel.php' . ($exportQuery ? ('?' . $exportQuery) : '');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý nhân viên</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    body{min-height:100vh;display:flex;flex-direction:row;background:#f8f9fa;}
    .noi-dung{flex:1;}
    .bang img{width:60px;height:60px;object-fit:cover;border-radius:8px;}
    .o-loc{background:#fff;padding:12px;border-radius:6px;}
  </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="noi-dung">
  <div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h4 class="mb-2 mb-md-0">Danh sách nhân viên</h4>
      <div class="d-flex gap-2 flex-wrap">
        <a href="<?= xss($pdfUrl) ?>" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-file-pdf"></i> Xuất PDF</a>
        <a href="<?= xss($excelUrl) ?>" class="btn btn-outline-success btn-sm"><i class="fa-solid fa-file-excel"></i> Xuất Excel</a>
        <a class="btn btn-primary btn-sm" href="javascript:void(0);" onclick="moThem()">
          <i class="fa-solid fa-user-plus me-1"></i> Thêm nhân viên
        </a>
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Quay về Dashboard</a>
      </div>
    </div>

    <div class="o-loc mb-3">
      <form class="row g-3 align-items-end" method="GET">
        <div class="col-md-6 col-lg-4">
          <label class="form-label" for="tukhoa">Tìm kiếm</label>
          <input type="text" id="tukhoa" name="tukhoa" class="form-control" placeholder="Nhập tên, email, SĐT..." value="<?= xss($tu_khoa) ?>">
        </div>
        <div class="col-md-6 col-lg-2">
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Tìm</button>
        </div>
      </form>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered table-hover bg-white align-middle bang">
        <thead class="table-light">
          <tr>
            <th>STT</th>
            <th>Ảnh</th>
            <th>Họ và tên</th>
            <th>Email</th>
            <th>SĐT</th>
            <th>Tài khoản</th>
            <th>Chức vụ</th>
            <th>Lương</th>
            <th>Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$ds): ?>
          <tr><td colspan="9" class="text-center text-muted py-3">Không có nhân viên nào.</td></tr>
        <?php else: ?>
          <?php $stt = 1; foreach ($ds as $dong): ?>
          <tr>
            <td><?= $stt++ ?></td>
            <td>
              <?php if (!empty($dong['AnhDaiDien'])): ?>
                <img src="../uploads/<?= xss($dong['AnhDaiDien']) ?>" alt="">
              <?php else: ?>
                <span class="text-muted">Không có ảnh</span>
              <?php endif; ?>
            </td>
            <td><?= xss($dong['HoVaTen'] ?? '') ?></td>
            <td><?= xss($dong['Email'] ?? '') ?></td>
            <td><?= xss($dong['SDT'] ?? '') ?></td>
            <td>
              <?= xss($dong['TenDangNhap'] ?? '') ?>
              <?php if (!empty($dong['TrangThaiTK'])): ?><small class="text-muted d-block">(<?= xss($dong['TrangThaiTK']) ?>)</small><?php endif; ?>
            </td>
            <td>
              <?php
                $cv = $dong['ChucVu'] ?? '';
                $lb = 'Nhân viên'; $cl = 'secondary';
                if($cv==='QuanTriVien'){$lb='Quản trị viên';$cl='danger';}
                elseif($cv==='KeToan'){$lb='Kế toán';$cl='warning';}
                elseif($cv==='NhanVienKho'){$lb='NV Kho';$cl='info';}
                elseif($cv==='NhanVienCSKH'){$lb='CSKH';$cl='primary';}
              ?>
              <span class="badge bg-<?= $cl ?>"><?= xss($lb) ?></span>
            </td>
            <td><?= number_format((float)($dong['Luong'] ?? 0), 0, ',', '.') ?> đ</td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-warning" onclick='moSua(<?= json_encode($dong, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>
                <i class="fas fa-edit"></i>
              </button>
              <form method="POST" class="d-inline" onsubmit="return confirm('Xoá nhân viên này?');">
                <?= csrf_field() ?>
                <input type="hidden" name="hanh_dong" value="xoa">
                <input type="hidden" name="MaNhanVien" value="<?= (int)($dong['MaNhanVien'] ?? 0) ?>">
                <button class="btn btn-sm btn-danger"><i class="fas fa-trash-alt"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<div class="modal fade" id="hopThoaiNV" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <div class="modal-header">
          <h5 class="modal-title" id="tieuDeHopThoai">Thêm nhân viên</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body row g-3">
          <?= csrf_field() ?>
          <input type="hidden" name="hanh_dong" id="hanh_dong" value="them">
          <input type="hidden" name="MaNhanVien" id="MaNhanVien">

          <div class="col-md-6">
            <label class="form-label">Tên đăng nhập</label>
            <input type="text" name="TenDangNhap" id="TenDangNhap" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Mật khẩu</label>
            <input type="password" name="MatKhau" id="MatKhau" class="form-control" required minlength="6" placeholder="Tối thiểu 6 ký tự">
          </div>

          <div class="col-md-6">
            <label class="form-label">Họ và tên</label>
            <input type="text" name="HoVaTen" id="HoVaTen" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Email</label>
            <input type="email" name="Email" id="Email" class="form-control" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Ngày sinh</label>
            <input type="date" name="NgaySinh" id="NgaySinh" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Giới tính</label>
            <select name="GioiTinh" id="GioiTinh" class="form-select" required>
              <option value="Nam">Nam</option>
              <option value="Nu">Nữ</option>
              <option value="Khac">Khác</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Số điện thoại</label>
            <input type="tel" name="SDT" id="SDT" class="form-control" required pattern="[0-9]{10}" maxlength="10">
          </div>
          <div class="col-md-6">
            <label class="form-label">Lương (đ)</label>
            <input type="number" step="1000" min="0" name="Luong" id="Luong" class="form-control" value="0">
          </div>

          <div class="col-12"><hr class="my-1"><label class="fw-bold">Địa chỉ</label></div>
          
          <div class="col-12" id="divDiaChiCu" style="display:none;">
            <div class="alert alert-light border">
                <small class="text-muted fw-bold">Địa chỉ hiện tại:</small><br>
                <span id="txtDiaChiCu"></span>
                <input type="hidden" name="DiaChiCu" id="valDiaChiCu">
                <div class="mt-1 text-danger small fst-italic">* Nếu không muốn đổi địa chỉ, hãy để trống các ô bên dưới.</div>
            </div>
          </div>

          <div class="col-md-4">
             <select name="Tinh" id="Tinh" class="form-select"><option value="">-- Tỉnh/Thành --</option></select>
          </div>
          <div class="col-md-4">
             <select name="Huyen" id="Huyen" class="form-select"><option value="">-- Quận/Huyện --</option></select>
          </div>
          <div class="col-md-4">
             <select name="Xa" id="Xa" class="form-select"><option value="">-- Phường/Xã --</option></select>
          </div>
          <div class="col-12">
             <input type="text" name="DiaChiChiTiet" id="DiaChiChiTiet" class="form-control" placeholder="Số nhà, tên đường...">
          </div>
          <div class="col-12"><hr class="my-1"></div>

          <div class="col-md-6">
            <label class="form-label">Chức vụ</label>
            <select name="ChucVu" id="ChucVu" class="form-select" required>
              <option value="NhanVienBanHang">Nhân viên bán hàng</option>
              <option value="NhanVienKho">Nhân viên kho</option>
              <option value="NhanVienCSKH">Nhân viên CSKH</option>
              <option value="KeToan">Kế toán</option>
              <option value="QuanTriVien">Quản trị viên</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Ảnh đại diện</label>
            <input type="file" name="AnhDaiDien" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp">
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
// --- LOGIC API ĐỊA CHÍNH ---
let apiLoaded = false;
function loadProvinceAPI() {
    if(apiLoaded) return;
    const tinhSelect = document.getElementById('Tinh');
    fetch('https://provinces.open-api.vn/api/p/')
        .then(res => res.json())
        .then(data => {
            let html = '<option value="">-- Tỉnh/Thành --</option>';
            data.forEach(t => html += `<option value="${t.name}" data-code="${t.code}">${t.name}</option>`);
            tinhSelect.innerHTML = html;
            apiLoaded = true;
        })
        .catch(e => console.error(e));
}

document.getElementById('Tinh').addEventListener('change', function() {
    const code = this.selectedOptions[0].getAttribute('data-code');
    const huyen = document.getElementById('Huyen');
    const xa = document.getElementById('Xa');
    huyen.innerHTML = '<option value="">-- Quận/Huyện --</option>';
    xa.innerHTML = '<option value="">-- Phường/Xã --</option>';
    if(code) {
        fetch(`https://provinces.open-api.vn/api/p/${code}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Quận/Huyện --</option>';
                data.districts.forEach(d => html += `<option value="${d.name}" data-code="${d.code}">${d.name}</option>`);
                huyen.innerHTML = html;
            });
    }
});

document.getElementById('Huyen').addEventListener('change', function() {
    const code = this.selectedOptions[0].getAttribute('data-code');
    const xa = document.getElementById('Xa');
    xa.innerHTML = '<option value="">-- Phường/Xã --</option>';
    if(code) {
        fetch(`https://provinces.open-api.vn/api/d/${code}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Phường/Xã --</option>';
                data.wards.forEach(w => html += `<option value="${w.name}">${w.name}</option>`);
                xa.innerHTML = html;
            });
    }
});
document.addEventListener('DOMContentLoaded', loadProvinceAPI);

function resetAddress() {
    document.getElementById('Tinh').value = "";
    document.getElementById('Huyen').innerHTML = '<option value="">-- Quận/Huyện --</option>';
    document.getElementById('Xa').innerHTML = '<option value="">-- Phường/Xã --</option>';
    document.getElementById('DiaChiChiTiet').value = "";
}

// SỬA LỖI LẶP
// Thay vì new bootstrap.Modal() mỗi lần click, ta dùng getOrCreateInstance
function getModalInstance() {
    const el = document.getElementById('hopThoaiNV');
    return bootstrap.Modal.getOrCreateInstance(el);
}

function moThem(){
  const hop = getModalInstance();
  
  document.getElementById('tieuDeHopThoai').innerText = 'Thêm nhân viên';
  document.getElementById('hanh_dong').value = 'them';
  document.getElementById('MaNhanVien').value = '';

  document.getElementById('TenDangNhap').value = '';
  document.getElementById('TenDangNhap').removeAttribute('readonly');
  document.getElementById('MatKhau').value = '';
  document.getElementById('MatKhau').required = true;
  document.getElementById('MatKhau').placeholder = "Tối thiểu 6 ký tự";

  ['HoVaTen','Email','NgaySinh','GioiTinh','SDT','Luong'].forEach(id => {
    const o = document.getElementById(id);
    if (!o) return;
    o.value = (id === 'Luong') ? '0' : '';
  });
  document.getElementById('ChucVu').value = 'NhanVienBanHang';

  document.getElementById('divDiaChiCu').style.display = 'none';
  document.getElementById('valDiaChiCu').value = '';
  resetAddress();

  hop.show();
}

function moSua(d){
  const hop = getModalInstance();

  document.getElementById('tieuDeHopThoai').innerText = 'Chỉnh sửa nhân viên';
  document.getElementById('hanh_dong').value = 'sua';
  document.getElementById('MaNhanVien').value = d.MaNhanVien || '';

  document.getElementById('TenDangNhap').value = d.TenDangNhap || '';
  document.getElementById('TenDangNhap').setAttribute('readonly', 'readonly');

  document.getElementById('MatKhau').value = '';
  document.getElementById('MatKhau').required = false;
  document.getElementById('MatKhau').placeholder = "Để trống nếu không đổi";

  document.getElementById('HoVaTen').value  = d.HoVaTen  || '';
  document.getElementById('Email').value    = d.Email    || '';
  document.getElementById('NgaySinh').value = d.NgaySinh || '';
  document.getElementById('GioiTinh').value = d.GioiTinh || 'Nam';
  document.getElementById('SDT').value      = d.SDT      || '';
  document.getElementById('ChucVu').value   = d.ChucVu   || 'NhanVienBanHang';
  document.getElementById('Luong').value    = d.Luong    || '0';

  document.getElementById('divDiaChiCu').style.display = 'block';
  document.getElementById('txtDiaChiCu').innerText = d.DiaChi || '(Chưa có)';
  document.getElementById('valDiaChiCu').value = d.DiaChi || '';
  
  resetAddress();

  hop.show();
}
</script>
</body>
</html>