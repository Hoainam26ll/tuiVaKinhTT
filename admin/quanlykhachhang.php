<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlykhachhang.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  HELPER  */
function tai_len_anh(string $truong = 'AnhDaiDien'): ?string {
    if (!isset($_FILES[$truong]) || $_FILES[$truong]['error'] !== UPLOAD_ERR_OK) return null;
    $ext = strtolower(pathinfo($_FILES[$truong]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp'], true)) {
        throw new PDOException('Ảnh không hợp lệ.');
    }
    $new = 'avt_' . uniqid('', true) . '.' . $ext;
    $dir = __DIR__ . '/../uploads/';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    move_uploaded_file($_FILES[$truong]['tmp_name'], $dir . $new);
    return $new;
}

/*  XỬ LÝ POST  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action      = $_POST['action']      ?? '';
    $maKhachHang = isset($_POST['MaKhachHang']) ? (int)$_POST['MaKhachHang'] : 0;

    $tenDangNhap = trim($_POST['TenDangNhap'] ?? '');
    $email       = trim($_POST['Email']       ?? '');
    $matKhau     = (string)($_POST['MatKhau'] ?? '');
    $hoVaTen     = trim($_POST['HoVaTen']     ?? '');
    $ngaySinh    = trim($_POST['NgaySinh']    ?? '');
    $gioiTinh    = trim($_POST['GioiTinh']    ?? '');
    $sdt         = trim($_POST['SDT']         ?? '');
    
    // --- XỬ LÝ ĐỊA CHỈ API ---
    $tinh     = trim($_POST['Tinh'] ?? '');
    $huyen    = trim($_POST['Huyen'] ?? '');
    $xa       = trim($_POST['Xa'] ?? '');
    $chiTiet  = trim($_POST['DiaChiChiTiet'] ?? '');
    $diaChiCu = trim($_POST['DiaChiCu'] ?? '');

    // Ghép địa chỉ
    $diaChi = '';
    if ($tinh !== '' && $huyen !== '' && $xa !== '' && $chiTiet !== '') {
        $diaChi = "$chiTiet, $xa, $huyen, $tinh";
    } else {
        // Nếu không chọn đủ bộ mới, kiểm tra xem có phải đang Sửa và giữ cũ không
        if ($action === 'edit' && $diaChiCu !== '') {
            $diaChi = $diaChiCu;
        }
    }

    $backUrl = 'quanlykhachhang.php';

    if ($sdt !== '' && !preg_match('/^[0-9]{10}$/', $sdt)) {
        throw new PDOException('Số điện thoại phải gồm đúng 10 chữ số.');
    }

    /*  THÊM MỚI  */
    if ($action === 'add') {
        if ($tenDangNhap === '' || $matKhau === '' || $email === '' || $hoVaTen === '' ||
            $ngaySinh === '' || $gioiTinh === '' || $sdt === '' || $diaChi === '') {
            throw new PDOException('Vui lòng điền đầy đủ thông tin (bao gồm chọn địa chỉ đầy đủ).');
        }
        if (strlen($matKhau) < 6) throw new PDOException('Mật khẩu tối thiểu 6 ký tự.');

        $anhDaiDien = tai_len_anh('AnhDaiDien');
        $hashed     = md5($matKhau);

        $pdo->beginTransaction();
        try {
            // 1. Tạo tài khoản
            $sql1 = "INSERT INTO taikhoan (TenDangNhap, MatKhau, Email, PhanQuyen, TrangThai) VALUES (?, ?, ?, 'KhachHang', 'HoatDong')";
            $pdo->prepare($sql1)->execute([$tenDangNhap, $hashed, $email]);
            $maTaiKhoan = (int)$pdo->lastInsertId();

            // 2. Tạo hồ sơ
            $sql2 = "INSERT INTO khachhang (MaTaiKhoan, AnhDaiDien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $pdo->prepare($sql2)->execute([$maTaiKhoan, $anhDaiDien ?? '', $hoVaTen, $ngaySinh, $gioiTinh, $sdt, $email, $diaChi]);

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            sql_error_page($e, 'Thêm khách hàng', $backUrl, 15);
        }

    /*  SỬA  */
    } elseif ($action === 'edit' && $maKhachHang > 0) {
        if ($hoVaTen === '' || $email === '' || $ngaySinh === '' || $gioiTinh === '' || $sdt === '' || $diaChi === '') {
            throw new PDOException('Thiếu dữ liệu bắt buộc (hoặc chưa chọn địa chỉ).');
        }

        $anhDaiDienNew = tai_len_anh('AnhDaiDien');

        $pdo->beginTransaction();
        try {
            // 1. Update Khách hàng
            $sql = "UPDATE khachhang SET HoVaTen=?, NgaySinh=?, GioiTinh=?, SDT=?, Email=?, DiaChi=?";
            $params = [$hoVaTen, $ngaySinh, $gioiTinh, $sdt, $email, $diaChi];
            if ($anhDaiDienNew) {
                $sql .= ", AnhDaiDien=?";
                $params[] = $anhDaiDienNew;
            }
            $sql .= " WHERE MaKhachHang=?";
            $params[] = $maKhachHang;
            $pdo->prepare($sql)->execute($params);

            // 2. Đồng bộ Email sang Tài khoản
            $sqlGetTK = "SELECT MaTaiKhoan FROM khachhang WHERE MaKhachHang=?";
            $stGet = $pdo->prepare($sqlGetTK);
            $stGet->execute([$maKhachHang]);
            $maTK = (int)$stGet->fetchColumn();

            if ($maTK) {
                $pdo->prepare("UPDATE taikhoan SET Email=? WHERE MaTaiKhoan=?")->execute([$email, $maTK]);
                
                // 3. Đổi mật khẩu nếu có nhập
                if ($matKhau !== '') {
                    if (strlen($matKhau) < 6) throw new PDOException('Mật khẩu mới phải >= 6 ký tự.');
                    $pdo->prepare("UPDATE taikhoan SET MatKhau=? WHERE MaTaiKhoan=?")->execute([md5($matKhau), $maTK]);
                }
            }
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            sql_error_page($e, 'Cập nhật khách hàng', $backUrl, 15);
        }

    /*  XÓA  */
    } elseif ($action === 'delete' && $maKhachHang > 0) {
        $pdo->beginTransaction();
        try {
            $stGet = $pdo->prepare("SELECT MaTaiKhoan FROM khachhang WHERE MaKhachHang=?");
            $stGet->execute([$maKhachHang]);
            $maTK = (int)$stGet->fetchColumn();

            $pdo->prepare("DELETE FROM khachhang WHERE MaKhachHang=?")->execute([$maKhachHang]);
            if ($maTK) {
                $pdo->prepare("DELETE FROM taikhoan WHERE MaTaiKhoan=?")->execute([$maTK]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            sql_error_page($e, 'Xóa khách hàng', $backUrl, 15);
        }
    }
    header("Location: quanlykhachhang.php");
    exit();
}

/*  LỌC DANH SÁCH  */
$keyword = trim($_GET['keyword'] ?? '');
$address = trim($_GET['address'] ?? '');

$where = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (kh.HoVaTen LIKE ? OR kh.Email LIKE ? OR kh.SDT LIKE ? OR tk.TenDangNhap LIKE ?)";
    $like = "%$keyword%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($address !== '') {
    $where .= " AND kh.DiaChi LIKE ?";
    $params[] = "%$address%";
}

$sqlList = "SELECT kh.*, tk.TenDangNhap, tk.TrangThai 
            FROM khachhang kh 
            JOIN taikhoan tk ON kh.MaTaiKhoan = tk.MaTaiKhoan 
            $where ORDER BY kh.MaKhachHang DESC";
$stList = $pdo->prepare($sqlList);
$stList->execute($params);
$customers = $stList->fetchAll(PDO::FETCH_ASSOC) ?: [];

$exportQuery = http_build_query(['keyword' => $keyword, 'address' => $address]);
$pdfUrl   = 'xuat_khachhang_pdf.php'   . ($exportQuery ? ('?' . $exportQuery) : '');
$excelUrl = 'xuat_khachhang_excel.php' . ($exportQuery ? ('?' . $exportQuery) : '');

require __DIR__ . '/sidebar.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý khách hàng</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body { min-height: 100vh; display: flex; flex-direction: row; background-color: #f8f9fa; }
    .main-content { flex: 1; }
    .filter-area { background: #fff; padding: 10px 15px; border-radius: 5px; }
    
    /* CSS CHO ẢNH TRONG BẢNG */
    .table img { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; }
  </style>
</head>
<body>

<div class="main-content">
  <div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h4 class="mb-0">Danh Sách Khách Hàng</h4>
      <div class="d-flex gap-2">
        <a href="<?= htmlspecialchars($pdfUrl) ?>" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-file-pdf"></i> Xuất PDF</a>
        <a href="<?= htmlspecialchars($excelUrl) ?>" class="btn btn-outline-success btn-sm"><i class="fa-solid fa-file-excel"></i> Xuất Excel</a>
        <a href="javascript:void(0);" class="btn btn-primary btn-sm" onclick="openAddModal()">
          <i class="fa-solid fa-user-plus me-1"></i> Thêm khách hàng
        </a>
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Quay lại Dashboard</a>
      </div>
    </div>

    <div class="filter-area mb-3">
      <form class="row g-3 align-items-end" method="GET">
        <div class="col-md-4">
          <label class="form-label">Tìm kiếm</label>
          <input type="text" name="keyword" class="form-control" placeholder="Tên, email, SĐT..." value="<?= htmlspecialchars($keyword) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Địa chỉ</label>
          <input type="text" name="address" class="form-control" placeholder="Lọc theo địa chỉ..." value="<?= htmlspecialchars($address) ?>">
        </div>
        <div class="col-md-4">
          <button type="submit" class="btn btn-primary mt-3 mt-md-0"><i class="fa-solid fa-magnifying-glass"></i> Lọc</button>
          <a href="quanlykhachhang.php" class="btn btn-outline-secondary mt-3 mt-md-0 ms-1">Đặt lại</a>
        </div>
      </form>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered table-hover bg-white align-middle">
        <thead class="table-light">
          <tr>
            <th>STT</th>
            <th>Ảnh</th> <th>Họ tên</th>
            <th>Email</th>
            <th>SDT</th>
            <th>Tài khoản</th>
            <th>Trạng thái TK</th>
            <th>Địa Chỉ</th>
            <th width="120">Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$customers): ?>
          <tr><td colspan="9" class="text-center text-muted py-3">Không có khách hàng nào.</td></tr>
        <?php else: ?>
          <?php $stt = 1; foreach ($customers as $row): ?>
            <tr>
              <td><?= $stt++ ?></td>
              <td>
                <?php if (!empty($row['AnhDaiDien'])): ?>
                    <img src="../uploads/<?= htmlspecialchars($row['AnhDaiDien']) ?>" alt="Avatar">
                <?php else: ?>
                    <span class="text-muted small">Không có ảnh</span>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($row['HoVaTen'] ?? '') ?></td>
              <td><?= htmlspecialchars($row['Email'] ?? '') ?></td>
              <td><?= htmlspecialchars($row['SDT'] ?? '') ?></td>
              <td><?= htmlspecialchars($row['TenDangNhap'] ?? '') ?></td>
              <td>
                <?php if (($row['TrangThai'] ?? '') === 'HoatDong'): ?>
                  <span class="badge bg-success-subtle text-success">Hoạt động</span>
                <?php else: ?>
                  <span class="badge bg-danger-subtle text-danger">Bị khóa</span>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($row['DiaChi'] ?? '') ?></td>
              <td>
                <button class="btn btn-sm btn-warning" onclick='openEditModal(<?= json_encode($row, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>
                  <i class="fas fa-edit"></i>
                </button>
                <form method="POST" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="MaKhachHang" value="<?= (int)$row['MaKhachHang'] ?>">
                  <button class="btn btn-sm btn-danger" onclick="return confirm('Xoá khách hàng này?');"><i class="fas fa-trash-alt"></i></button>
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

<div class="modal fade" id="customerModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title" id="modalTitle">Thêm khách hàng</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <input type="hidden" name="action" id="action" value="add">
          <input type="hidden" name="MaKhachHang" id="MaKhachHang">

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
            <label class="form-label">SĐT</label>
            <input type="tel" name="SDT" id="SDT" class="form-control" required pattern="[0-9]{10}" maxlength="10">
          </div>
          
          <div class="col-12">
            <label class="form-label">Ảnh đại diện</label>
            <input type="file" name="AnhDaiDien" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp">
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
// API ĐỊA CHÍNH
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

// === FIX MODAL (Sử dụng getOrCreateInstance thay vì new) ===
function getModalInstance() {
    const el = document.getElementById('customerModal');
    return bootstrap.Modal.getOrCreateInstance(el);
}

function openAddModal() {
  const modal = getModalInstance();
  document.getElementById('modalTitle').innerText = 'Thêm khách hàng';
  document.getElementById('action').value = 'add';
  document.getElementById('MaKhachHang').value = '';

  document.getElementById('TenDangNhap').value = '';
  document.getElementById('TenDangNhap').removeAttribute('readonly');
  document.getElementById('MatKhau').value = '';
  document.getElementById('MatKhau').required = true;
  document.getElementById('MatKhau').placeholder = "Tối thiểu 6 ký tự";

  ['HoVaTen','Email','NgaySinh','SDT'].forEach(id => {
    document.getElementById(id).value = '';
  });
  document.getElementById('GioiTinh').value = 'Nam';

  // Address Reset
  document.getElementById('divDiaChiCu').style.display = 'none';
  document.getElementById('valDiaChiCu').value = '';
  resetAddress();

  modal.show();
}

function openEditModal(data) {
  const modal = getModalInstance();
  document.getElementById('modalTitle').innerText = 'Chỉnh sửa khách hàng';
  document.getElementById('action').value = 'edit';
  document.getElementById('MaKhachHang').value = data.MaKhachHang;

  document.getElementById('TenDangNhap').value = data.TenDangNhap || '';
  document.getElementById('TenDangNhap').setAttribute('readonly', 'readonly');

  document.getElementById('MatKhau').value = '';
  document.getElementById('MatKhau').required = false;
  document.getElementById('MatKhau').placeholder = "Để trống nếu không đổi";

  document.getElementById('HoVaTen').value  = data.HoVaTen  || '';
  document.getElementById('Email').value    = data.Email    || '';
  document.getElementById('NgaySinh').value = data.NgaySinh || '';
  document.getElementById('GioiTinh').value = data.GioiTinh || '';
  document.getElementById('SDT').value      = data.SDT      || '';

  // Show Old Address
  document.getElementById('divDiaChiCu').style.display = 'block';
  document.getElementById('txtDiaChiCu').innerText = data.DiaChi || '(Chưa có)';
  document.getElementById('valDiaChiCu').value = data.DiaChi || '';
  resetAddress();

  modal.show();
}
</script>
</body>
</html>