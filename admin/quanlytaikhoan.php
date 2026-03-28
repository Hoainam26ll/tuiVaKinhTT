<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/*  Guard  */
require_admin($pdo);

/*  Global handler (tùy chọn) — override backUrl riêng cho trang này  */
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlytaikhoan.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  Inputs + whitelist  */
$keyword   = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$roleRaw   = isset($_GET['role'])    ? trim((string)$_GET['role'])    : '';
$statusRaw = isset($_GET['status'])  ? trim((string)$_GET['status'])  : '';

$allowedRoles  = ['KhachHang','NhanVien','QuanTriVien'];
$roleFilter    = in_array($roleRaw, $allowedRoles, true) ? $roleRaw : '';

$allowedStatus = ['HoatDong','BiKhoa'];
$statusFilter  = in_array($statusRaw, $allowedStatus, true) ? $statusRaw : '';

/*  Helpers  */
function role_label(string $r): string {
    // Map 3 role core → label TV, các role custom giữ nguyên
    return [
        'KhachHang'   => 'Khách Hàng',
        'NhanVien'    => 'Nhân viên',
        'QuanTriVien' => 'Quản trị viên',
    ][$r] ?? $r;
}
function status_label(string $s): string {
    return [
        'HoatDong' => 'Hoạt động',
        'BiKhoa'   => 'Bị khóa',
    ][$s] ?? $s;
}

/*  WHERE  */
$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (tk.TenDangNhap LIKE ? OR tk.Email LIKE ?)";
    $kw = "%{$keyword}%";
    $params[] = $kw; $params[] = $kw;
}

if ($roleFilter !== '') {
    $where .= " AND (pq.TenPhanQuyen = ? OR tk.PhanQuyen = ?)";
    $params[] = $roleFilter;
    $params[] = $roleFilter;
}
if ($statusFilter !== '') {
    $where .= " AND tk.TrangThai = ?";
    $params[] = $statusFilter;
}

$sql = "
SELECT
  tk.MaTaiKhoan,
  tk.TenDangNhap,
  tk.Email,
  tk.PhanQuyen,
  tk.TrangThai,
  tk.MaPhanQuyen,
  pq.TenPhanQuyen AS RoleName,
  nv.HoVaTen AS TenNhanVien,
  kh.HoVaTen AS TenKhachHang
FROM taikhoan tk
LEFT JOIN nhanvien  nv ON nv.MaTaiKhoan = tk.MaTaiKhoan
LEFT JOIN khachhang kh ON kh.MaTaiKhoan = tk.MaTaiKhoan
LEFT JOIN phanquyen pq ON tk.MaPhanQuyen = pq.MaPhanQuyen
{$where}
ORDER BY tk.MaTaiKhoan DESC";
$stmt = $pdo->prepare($sql);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stmt, $params, 'Tải danh sách tài khoản', 'quanlytaikhoan.php');
} else {
    $stmt->execute($params);
}
$accounts = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* [ACC5] Lấy ID admin hiện tại để chặn tự khóa/xóa/reset mình */
$currentAdminId = isset($_SESSION['user']['MaTaiKhoan']) ? (int)$_SESSION['user']['MaTaiKhoan'] : 0;

/*  CSRF cho các nút POST (khóa/mở...)  */
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/*  Sidebar (bọc IIFE để không rò biến)  */
(function(){ include __DIR__ . '/sidebar.php'; })();

/*  Query string export  */
$exportQS = htmlspecialchars(http_build_query([
    'keyword' => $keyword,
    'role'    => $roleFilter,
    'status'  => $statusFilter,
]), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý tài khoản - Admin</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    body { min-height: 100vh; display: flex; flex-direction: row; }
    .main-content { flex: 1; background-color: #f8f9fa; }
    .filter-area { background: #fff; padding: 10px; border-radius: 5px; }
    .badge-status { font-size: 0.85rem; }
    .text-muted-small { font-size: .9rem; color: #6c757d; }
    .cell-nowrap { white-space: nowrap; }
    .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono","Courier New", monospace; }
  </style>
</head>
<body>
  <div class="main-content">
    <div class="container-fluid py-4">

      <!-- Flash -->
      <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
          <?php echo $_SESSION['flash_success']; unset($_SESSION['flash_success']); ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>
      <?php if (!empty($_SESSION['flash_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
          <?php echo $_SESSION['flash_error']; unset($_SESSION['flash_error']); ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Quản lý tài khoản</h4>
        <div class="d-flex gap-2">
          <a href="dashboard.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> Quay lại Dashboard
          </a>
          <a href="quanlynhanvien.php" class="btn btn-outline-secondary">
            <i class="fas fa-user"></i> Quản lý Nhân Viên
          </a>
          <a href="themtaikhoan.php" class="btn btn-primary">
            <i class="fas fa-user-plus"></i> Thêm tài khoản
          </a>
          <a href="xuat_taikhoan_pdf.php?<?php echo $exportQS; ?>" class="btn btn-outline-danger">
            <i class="fas fa-file-pdf"></i> Xuất PDF
          </a>
          <a href="xuat_taikhoan_excel.php?<?php echo $exportQS; ?>" class="btn btn-success">
            <i class="fas fa-file-excel"></i> Xuất XLSX
          </a>
        </div>
      </div>

      <!-- Filters -->
      <div class="filter-area mb-3">
        <form class="row g-3" method="GET" action="quanlytaikhoan.php" autocomplete="off">
          <div class="col-md-4">
            <label for="keyword" class="form-label">Tìm kiếm (Tên đăng nhập / Email)</label>
            <input type="text" name="keyword" id="keyword" class="form-control"
                   placeholder="VD: admin / user@mail.com"
                   value="<?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>">
          </div>

          <div class="col-md-3">
            <label for="role" class="form-label">Quyền</label>
            <select name="role" id="role" class="form-select">
              <option value="">Tất cả</option>
              <option value="KhachHang"  <?php echo ($roleFilter==='KhachHang'  ? 'selected' : ''); ?>>Khách Hàng</option>
              <option value="NhanVien"    <?php echo ($roleFilter==='NhanVien'    ? 'selected' : ''); ?>>Nhân viên</option>
              <option value="QuanTriVien" <?php echo ($roleFilter==='QuanTriVien' ? 'selected' : ''); ?>>Quản trị viên</option>
            </select>
          </div>

          <div class="col-md-3">
            <label for="status" class="form-label">Trạng thái</label>
            <select name="status" id="status" class="form-select">
              <option value="">Tất cả</option>
              <option value="HoatDong" <?php echo ($statusFilter==='HoatDong' ? 'selected' : ''); ?>>Hoạt động</option>
              <option value="BiKhoa"    <?php echo ($statusFilter==='BiKhoa'   ? 'selected' : ''); ?>>Bị khóa</option>
            </select>
          </div>

          <div class="col-md-2 d-flex align-items-end">
            <div class="w-100 d-flex gap-2">
              <button type="submit" class="btn btn-primary w-50">
                <i class="fa-solid fa-filter"></i> Lọc
              </button>
              <a href="quanlytaikhoan.php" class="btn btn-light w-50">Xóa lọc</a>
            </div>
          </div>
        </form>
        <div class="mt-2 text-muted-small">
          Tổng: <strong><?php echo number_format(count($accounts)); ?></strong> tài khoản
          <?php if ($keyword || $roleFilter || $statusFilter): ?> (đang áp dụng bộ lọc) <?php endif; ?>
        </div>
      </div>

      <!-- Table -->
      <div class="table-responsive">
        <table class="table table-bordered align-middle bg-white">
          <thead class="table-light">
            <tr>
              <th style="width: 70px;">STT</th>
              <th style="width: 280px;">Tài khoản</th>
              <th>Hồ sơ</th>
              <th style="width: 150px;">Quyền</th>
              <th style="width: 130px;">Trạng thái</th>
              <th style="width: 260px;">Thao tác</th>
            </tr>
          </thead>
          <tbody>
          <?php if (!empty($accounts)): ?>
            <?php foreach ($accounts as $idx => $row):
              $stt      = $idx + 1;
              $maTK     = (int)$row['MaTaiKhoan'];

              // [ACC4] roleVal ưu tiên RoleName (TenPhanQuyen từ phanquyen), fallback về PhanQuyen text cũ
              $roleValDb   = (string)($row['RoleName'] ?? '');
              $roleValText = $roleValDb !== '' ? $roleValDb : (string)($row['PhanQuyen'] ?? '');
              $roleVal     = $roleValText;

              $fullName = $row['TenNhanVien'] ?: ($row['TenKhachHang'] ?: '');
              $isSelf   = ($maTK === $currentAdminId); // [ACC5] tài khoản đang đăng nhập
            ?>
              <tr>
                <td class="cell-nowrap"><?php echo $stt; ?></td>
                <td>
                  <div class="fw-semibold">
                    <i class="fa-solid fa-user me-1"></i>
                    <?php echo htmlspecialchars((string)$row['TenDangNhap'], ENT_QUOTES, 'UTF-8'); ?>
                  </div>
                  <div class="text-muted-small mono">
                    <i class="fa-solid fa-envelope me-1"></i>
                    <?php echo htmlspecialchars((string)$row['Email'], ENT_QUOTES, 'UTF-8'); ?>
                  </div>
                </td>

                <!-- Hồ sơ: nút mở modal + nút tạo/ghép -->
                <td>
                  <div class="d-flex gap-2">
                    <button
                      type="button"
                      class="btn btn-sm btn-outline-primary btn-view-profile"
                      data-id="<?php echo $maTK; ?>"
                      data-role="<?php echo htmlspecialchars($roleVal, ENT_QUOTES, 'UTF-8'); ?>">
                      <i class="fa-regular fa-address-card"></i> Chi tiết
                    </button>

                    <?php if ($fullName === ''): ?>
                      <button
                        type="button"
                        class="btn btn-sm btn-outline-success btn-attach-profile"
                        data-id="<?php echo $maTK; ?>"
                        data-role="<?php echo htmlspecialchars($roleVal, ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="fa-solid fa-user-plus"></i> Tạo/ghép hồ sơ
                      </button>
                    <?php else: ?>
                      <span class="text-muted-small">
                        <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
                      </span>
                    <?php endif; ?>
                  </div>
                </td>

                <!-- Quyền -->
                <td>
                  <?php
                    $badge = 'bg-secondary';
                    if     ($roleVal === 'QuanTriVien') $badge = 'bg-danger';
                    elseif ($roleVal === 'NhanVien')    $badge = 'bg-primary';
                    elseif ($roleVal === 'KhachHang')   $badge = 'bg-info';

                    echo '<span class="badge '.$badge.'">'.
                         htmlspecialchars(role_label($roleVal), ENT_QUOTES, 'UTF-8').
                         '</span>';
                  ?>
                </td>

                <!-- Trạng thái -->
                <td>
                  <?php
                    $st = (string)$row['TrangThai'];
                    if ($st === 'HoatDong') {
                      echo '<span class="badge bg-success badge-status">'.
                           htmlspecialchars(status_label($st), ENT_QUOTES, 'UTF-8').'</span>';
                    } elseif ($st === 'BiKhoa') {
                      echo '<span class="badge bg-danger badge-status">'.
                           htmlspecialchars(status_label($st), ENT_QUOTES, 'UTF-8').'</span>';
                    } else {
                      echo '<span class="badge bg-light text-dark badge-status">—</span>';
                    }
                  ?>
                </td>

                <!-- Thao tác: Sửa / Khóa-Mở / Reset / Xóa -->
                <td class="cell-nowrap">
                  <a href="suataikhoan.php?id=<?php echo $maTK; ?>" class="btn btn-sm btn-warning" title="Sửa">
                    <i class="fas fa-edit"></i>
                  </a>

                  <?php if ((string)$row['TrangThai'] === 'HoatDong' && !$isSelf): ?>
                    <form method="post" action="khoataikhoan.php" class="d-inline"
                          onsubmit="return confirm('Khóa tài khoản này?');">
                      <input type="hidden" name="csrf"
                            value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                      <input type="hidden" name="id" value="<?php echo $maTK; ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger" title="Khóa">
                        <i class="fas fa-lock"></i>
                      </button>
                    </form>
                  <?php elseif ((string)$row['TrangThai'] !== 'HoatDong' && !$isSelf): ?>
                    <form method="post" action="mokhoataikhoan.php" class="d-inline"
                          onsubmit="return confirm('Mở khóa tài khoản này?');">
                      <input type="hidden" name="csrf"
                            value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                      <input type="hidden" name="id" value="<?php echo $maTK; ?>">
                      <button type="submit" class="btn btn-sm btn-outline-success" title="Mở khóa">
                        <i class="fas fa-unlock"></i>
                      </button>
                    </form>
                  <?php endif; ?>

                  <?php if (!$isSelf): ?>
                    <a href="resetmatkhau.php?id=<?php echo $maTK; ?>" class="btn btn-sm btn-danger" title="Reset mật khẩu"
                       onclick="return confirm('Reset mật khẩu về mặc định (TenDangNhap + 123)?');">
                      <i class="fas fa-key"></i>
                    </a>

                    <a href="xoataikhoan.php?id=<?php echo $maTK; ?>" class="btn btn-sm btn-outline-danger" title="Xóa"
                       onclick="return confirm('Xóa tài khoản này? Hành động không thể hoàn tác! Hồ sơ liên quan (khách hàng/nhân viên) sẽ bị xóa.');">
                      <i class="fas fa-trash-alt"></i>
                    </a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="6" class="text-center">Không tìm thấy tài khoản.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
      <!-- KHÔNG có phân trang -->
    </div>
  </div>

  <!-- Modal xem hồ sơ -->
  <div class="modal fade" id="profileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">
            <i class="fa-regular fa-address-card me-2"></i>Hồ sơ tài khoản
          </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
        </div>
        <div class="modal-body">
          <div id="profileLoading" class="text-center py-4">
            <div class="spinner-border" role="status"></div>
            <div class="mt-2">Đang tải...</div>
          </div>
          <div id="profileEmpty" class="alert alert-warning d-none">Tài khoản này chưa có hồ sơ.</div>
          <div id="profileBody" class="d-none">
            <table class="table table-sm">
              <tbody id="profileTable"></tbody>
            </table>
          </div>
        </div>
        <div class="modal-footer">
          <button id="btnQuickAttach" type="button" class="btn btn-outline-success d-none">
            <i class="fa-solid fa-user-plus"></i> Tạo/ghép hồ sơ nhanh
          </button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal tạo/ghép hồ sơ (nhập nhanh) -->
  <div class="modal fade" id="attachModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form id="attachForm" class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fa-solid fa-user-plus me-2"></i>Tạo/ghép hồ sơ nhanh</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
          <input type="hidden" name="ma_tk" id="attach_ma_tk">
          <input type="hidden" name="role" id="attach_role">

          <div class="mb-3">
            <label class="form-label">Họ và tên</label>
            <input type="text" name="hovaten" class="form-control" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Ngày sinh</label>
            <input type="date" name="ngaysinh" class="form-control" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Giới tính</label>
            <select name="gioitinh" class="form-select" required>
              <option value="Nam">Nam</option>
              <option value="Nu">Nữ</option>
              <option value="Khac">Khác</option>
              <option value="Unisex">Unisex</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">SĐT</label>
            <input type="text" name="sdt" class="form-control" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Địa chỉ</label>
            <input type="text" name="diachi" class="form-control" required>
          </div>

          <!-- LƯƠNG: chỉ hiện khi role = NhanVien/QuanTriVien -->
          <div class="mb-0 d-none" id="wrap_luong">
            <label class="form-label">Lương (VND)</label>
            <input type="number" name="luong" class="form-control" min="0" step="0.01" placeholder="0">
            <small class="text-muted">* Để trống = 0</small>
          </div>

          <small class="text-muted d-block mt-2">
            * Chức vụ tự đặt theo Quyền tài khoản (<code>NhanVien</code> hoặc <code>QuanTriVien</code>). Lương tùy chọn.
          </small>
        </div>
        <div class="modal-footer">
          <button class="btn btn-success" type="submit"><i class="fa-solid fa-floppy-disk"></i> Lưu</button>
          <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Đóng</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    const CSRF = <?php echo json_encode($_SESSION['csrf']); ?>;
  </script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
  (function(){
    const profileModal = new bootstrap.Modal(document.getElementById('profileModal'));
    const attachModal  = new bootstrap.Modal(document.getElementById('attachModal'));
    const profileLoading = document.getElementById('profileLoading');
    const profileEmpty   = document.getElementById('profileEmpty');
    const profileBody    = document.getElementById('profileBody');
    const profileTable   = document.getElementById('profileTable');
    const btnQuickAttach = document.getElementById('btnQuickAttach');
    const wrapLuong      = document.getElementById('wrap_luong');

    function toggleLuongByRole(role) {
      if (!wrapLuong) return;
      if (role === 'NhanVien' || role === 'QuanTriVien') {
        wrapLuong.classList.remove('d-none');
      } else {
        wrapLuong.classList.add('d-none');
        const luongInput = document.querySelector('#attachForm [name="luong"]');
        if (luongInput) luongInput.value = '';
      }
    }

    // Mở modal Chi tiết
    document.querySelectorAll('.btn-view-profile').forEach(btn=>{
      btn.addEventListener('click', async ()=>{
        const ma = btn.getAttribute('data-id');
        const role = btn.getAttribute('data-role');
        // Reset modal UI
        profileLoading.classList.remove('d-none');
        profileEmpty.classList.add('d-none');
        profileBody.classList.add('d-none');
        btnQuickAttach.classList.add('d-none');
        btnQuickAttach.onclick = null;
        profileTable.innerHTML = '';
        profileModal.show();

        try {
          const rs = await fetch('api_tk_profile.php?ma_tk=' + encodeURIComponent(ma));
          if (!rs.ok) throw new Error('HTTP ' + rs.status);
          const data = await rs.json();

          profileLoading.classList.add('d-none');

          if (!data || !data.found) {
            profileEmpty.classList.remove('d-none');
            // Cho phép tạo nhanh
            btnQuickAttach.classList.remove('d-none');
            btnQuickAttach.onclick = ()=>{
              document.getElementById('attach_ma_tk').value = ma;
              document.getElementById('attach_role').value = role;
              toggleLuongByRole(role);
              attachModal.show();
            };
            return;
          }

          // render bảng
          const rows = [];
          rows.push(`<tr><th style="width:220px">Loại hồ sơ</th><td>${data.type === 'NV' ? 'Nhân viên' : 'Khách hàng'}</td></tr>`);
          for (const [k, v] of Object.entries(data.detail)) {
            rows.push(`<tr><th>${k}</th><td>${v === null ? '—' : String(v)}</td></tr>`);
          }
          profileTable.innerHTML = rows.join('');
          profileBody.classList.remove('d-none');
        } catch (e) {
          profileLoading.classList.add('d-none');
          profileEmpty.classList.remove('d-none');
          profileEmpty.textContent = 'Không tải được hồ sơ: ' + e.message;
        }
      });
    });

    // Mở modal Tạo/ghép trực tiếp từ dòng
    document.querySelectorAll('.btn-attach-profile').forEach(btn=>{
      btn.addEventListener('click', ()=>{
        const role = btn.getAttribute('data-role');
        document.getElementById('attach_ma_tk').value = btn.getAttribute('data-id');
        document.getElementById('attach_role').value  = role;
        toggleLuongByRole(role);
        attachModal.show();
      });
    });

    // Submit form attach
    document.getElementById('attachForm').addEventListener('submit', async (e)=>{
      e.preventDefault();
      const form = e.currentTarget;
      const fd = new FormData(form);
      try {
        const rs = await fetch('api_tk_attach_profile.php', {
          method: 'POST',
          body: fd
        });
        const data = await rs.json();
        if (!rs.ok || !data || !data.ok) throw new Error(data?.message || ('HTTP ' + rs.status));
        alert('Đã tạo/ghép hồ sơ thành công!');
        location.reload(); // để cập nhật cột Hồ sơ
      } catch (err) {
        alert('Lỗi tạo/ghép hồ sơ: ' + err.message);
      }
    });
  })();
  </script>
</body>
</html>
