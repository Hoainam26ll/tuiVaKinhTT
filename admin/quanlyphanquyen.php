<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_admin($pdo); // chỉ Admin mới vào được trang này


$currentUserId = isset($_SESSION['user']['MaTaiKhoan']) ? (int)$_SESSION['user']['MaTaiKhoan'] : 0;

// Bật handler PDO chung, backUrl là trang hiện tại (kèm query string nếu có)
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlyphanquyen.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  Flash message đơn giản  */
function flash_set(string $k, string $v): void { $_SESSION[$k] = $v; }
function flash_get(string $k): string {
    if (!empty($_SESSION[$k])) {
        $m = (string)$_SESSION[$k];
        unset($_SESSION[$k]);
        return $m;
    }
    return '';
}

const SYSTEM_ROLE_IDS    = [1, 2, 3]; // 1: KhachHang, 2: NhanVien, 3: QuanTriVien
const CUSTOMER_ROLE_ID   = 1;
const STAFF_ROLE_IDS     = [2, 3];    // Chỉ NhanVien, QuanTriVien dùng làm role phụ nội bộ

/*  Tab hiện tại  */
$tab = $_GET['tab'] ?? 'roles';

/* 
 *                      XỬ LÝ POST (FORM SUBMIT)
 *  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    /* === Thêm nhóm quyền mới === */
    if ($action === 'create_role') {
        $ten       = trim($_POST['TenPhanQuyen'] ?? '');
        $mota      = trim($_POST['MoTa'] ?? '');
        $trangthai = ($_POST['TrangThai'] ?? '') === 'NgungSuDung' ? 'NgungSuDung' : 'HoatDong';

        if ($ten === '') {
            flash_set('error', 'Tên phân quyền không được để trống.');
        } else {
            // [C] Không cho tạo trùng 3 quyền core
            if (in_array($ten, ['KhachHang','NhanVien','QuanTriVien'], true)) {
                flash_set('error', '3 quyền hệ thống KhachHang/NhanVien/QuanTriVien đã tồn tại, không được tạo trùng.');
            } else {
                $sql = "INSERT INTO phanquyen (TenPhanQuyen, MoTa, TrangThai)
                        VALUES (?, ?, ?)";
                $st  = $pdo->prepare($sql);
                if (function_exists('pdo_execute_or_errorpage')) {
                    pdo_execute_or_errorpage($st, [$ten, $mota, $trangthai], 'Thêm phân quyền');
                } else {
                    $st->execute([$ten, $mota, $trangthai]);
                }
                flash_set('success', 'Đã thêm nhóm quyền mới.');
            }
        }
        header('Location: quanlyphanquyen.php?tab=roles');
        exit();
    }

    /* === Sửa nhóm quyền === */
    if ($action === 'update_role') {
        $id        = (int)($_POST['MaPhanQuyen'] ?? 0);
        $ten       = trim($_POST['TenPhanQuyen'] ?? '');
        $mota      = trim($_POST['MoTa'] ?? '');
        $trangthai = ($_POST['TrangThai'] ?? '') === 'NgungSuDung' ? 'NgungSuDung' : 'HoatDong';

        // [D] Không cho sửa 3 quyền core
        if (in_array($id, SYSTEM_ROLE_IDS, true)) {
            flash_set('error', '3 quyền hệ thống không được phép chỉnh sửa.');
            header('Location: quanlyphanquyen.php?tab=roles');
            exit();
        }

        if ($ten === '') {
            flash_set('error', 'Tên phân quyền không được để trống.');
        } else {
            $sql = "UPDATE phanquyen
                    SET TenPhanQuyen = ?, MoTa = ?, TrangThai = ?
                    WHERE MaPhanQuyen = ?";
            $st  = $pdo->prepare($sql);
            if (function_exists('pdo_execute_or_errorpage')) {
                pdo_execute_or_errorpage($st, [$ten, $mota, $trangthai, $id], 'Cập nhật phân quyền');
            } else {
                $st->execute([$ten, $mota, $trangthai, $id]);
            }
            flash_set('success', 'Đã cập nhật nhóm quyền.');
        }
        header('Location: quanlyphanquyen.php?tab=roles');
        exit();
    }

    /* === Xóa nhóm quyền (chỉ khi không còn ai dùng, cả quyền chính & quyền phụ) === */
    if ($action === 'delete_role') {
        $id = (int)($_POST['MaPhanQuyen'] ?? 0);

        // [E] Không xoá 3 quyền core
        if (in_array($id, SYSTEM_ROLE_IDS, true)) {
            flash_set('error', '3 quyền hệ thống không được phép xóa.');
            header('Location: quanlyphanquyen.php?tab=roles');
            exit();
        }

        // Đếm tài khoản dùng role này làm QUYỀN CHÍNH
        $stMain = $pdo->prepare("SELECT COUNT(*) FROM taikhoan WHERE MaPhanQuyen = ?");
        $stMain->execute([$id]);
        $cntMain = (int)$stMain->fetchColumn();

        // Đếm tài khoản dùng role này làm QUYỀN PHỤ
        $stExtra = $pdo->prepare("SELECT COUNT(*) FROM taikhoan_phanquyen WHERE MaPhanQuyen = ?");
        $stExtra->execute([$id]);
        $cntExtra = (int)$stExtra->fetchColumn();

        if ($cntMain > 0 || $cntExtra > 0) {
            // Cấu trúc message rõ ràng cho 3 TH: chỉ main, chỉ extra, cả 2
            if ($cntMain > 0 && $cntExtra > 0) {
                $msg = 'Không thể xóa: phân quyền này đang được dùng làm quyền chính và quyền phụ của một số tài khoản. Vui lòng gỡ/đổi quyền ở màn quản lý tài khoản trước.';
            } elseif ($cntMain > 0) {
                $msg = 'Không thể xóa: phân quyền này đang được dùng làm quyền chính của một số tài khoản. Vui lòng đổi quyền chính sang role khác trước.';
            } else {
                $msg = 'Không thể xóa: phân quyền này đang được gán làm quyền phụ cho một số tài khoản. Vui lòng gỡ quyền phụ đó trước.';
            }
            flash_set('error', $msg);
            header('Location: quanlyphanquyen.php?tab=roles');
            exit();
        }

        // Dọn rác mapping nếu còn (phòng trường hợp dữ liệu cũ)
        $pdo->prepare("DELETE FROM phanquyen_chucnang WHERE MaPhanQuyen = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM taikhoan_phanquyen WHERE MaPhanQuyen = ?")->execute([$id]);

        // Xóa role
        $sqlDel = "DELETE FROM phanquyen WHERE MaPhanQuyen = ?";
        $stDel  = $pdo->prepare($sqlDel);
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($stDel, [$id], 'Xóa phân quyền');
        } else {
            $stDel->execute([$id]);
        }

        flash_set('success', 'Đã xóa nhóm quyền (sau khi đảm bảo không còn tài khoản nào sử dụng).');
        header('Location: quanlyphanquyen.php?tab=roles');
        exit();
    }

    /* === Thêm chức năng === */
    if ($action === 'create_feature') {
        $manhom    = trim($_POST['MaNhom'] ?? '');
        $maquyen   = trim($_POST['MaQuyen'] ?? '');
        $ten       = trim($_POST['TenHienThi'] ?? '');
        $mota      = trim($_POST['MoTa'] ?? '');
        $trangthai = ($_POST['TrangThai'] ?? '') === 'NgungSuDung' ? 'NgungSuDung' : 'HoatDong';

        if ($maquyen === '' || $ten === '') {
            flash_set('error', 'Mã quyền và Tên hiển thị không được để trống.');
        } else {
            $sql = "INSERT INTO chucnang (MaNhom, MaQuyen, TenHienThi, MoTa, TrangThai)
                    VALUES (?, ?, ?, ?, ?)";
            $st  = $pdo->prepare($sql);
            if (function_exists('pdo_execute_or_errorpage')) {
                pdo_execute_or_errorpage($st, [$manhom, $maquyen, $ten, $mota, $trangthai], 'Thêm chức năng');
            } else {
                $st->execute([$manhom, $maquyen, $ten, $mota, $trangthai]);
            }
            flash_set('success', 'Đã thêm chức năng mới.');
        }
        header('Location: quanlyphanquyen.php?tab=features');
        exit();
    }

    /* === Sửa chức năng === */
    if ($action === 'update_feature') {
        $id        = (int)($_POST['MaChucNang'] ?? 0);
        $manhom    = trim($_POST['MaNhom'] ?? '');
        $maquyen   = trim($_POST['MaQuyen'] ?? '');
        $ten       = trim($_POST['TenHienThi'] ?? '');
        $mota      = trim($_POST['MoTa'] ?? '');
        $trangthai = ($_POST['TrangThai'] ?? '') === 'NgungSuDung' ? 'NgungSuDung' : 'HoatDong';

        if ($maquyen === '' || $ten === '') {
            flash_set('error', 'Mã quyền và Tên hiển thị không được để trống.');
        } else {
            $sql = "UPDATE chucnang
                    SET MaNhom = ?, MaQuyen = ?, TenHienThi = ?, MoTa = ?, TrangThai = ?
                    WHERE MaChucNang = ?";
            $st  = $pdo->prepare($sql);
            if (function_exists('pdo_execute_or_errorpage')) {
                pdo_execute_or_errorpage($st, [$manhom, $maquyen, $ten, $mota, $trangthai, $id], 'Cập nhật chức năng');
            } else {
                $st->execute([$manhom, $maquyen, $ten, $mota, $trangthai, $id]);
            }
            flash_set('success', 'Đã cập nhật chức năng.');
        }
        header('Location: quanlyphanquyen.php?tab=features');
        exit();
    }

    /* === Xóa chức năng === */
    if ($action === 'delete_feature') {
        $id = (int)($_POST['MaChucNang'] ?? 0);

        // Nếu đang được gán cho quyền nào → xoá mapping trước
        $pdo->prepare("DELETE FROM phanquyen_chucnang WHERE MaChucNang = ?")->execute([$id]);

        $sql = "DELETE FROM chucnang WHERE MaChucNang = ?";
        $st  = $pdo->prepare($sql);
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, [$id], 'Xóa chức năng');
        } else {
            $st->execute([$id]);
        }
        flash_set('success', 'Đã xóa chức năng.');
        header('Location: quanlyphanquyen.php?tab=features');
        exit();
    }

    /* === Gán chức năng cho 1 quyền (phanquyen_chucnang) === */
    if ($action === 'save_role_features') {
        $roleId = (int)($_POST['MaPhanQuyen'] ?? 0);
        $caps   = $_POST['caps'] ?? [];
        $caps   = array_map('intval', (array)$caps);

        // [F] KHÔNG cho gán chức năng cho quyền KhachHang
        if ($roleId === CUSTOMER_ROLE_ID) {
            flash_set('error', 'Không được gán chức năng cho quyền KhachHang.');
            header('Location: quanlyphanquyen.php?tab=map');
            exit();
        }

        $pdo->beginTransaction();
        try {
            // Xóa mapping cũ
            $st = $pdo->prepare("DELETE FROM phanquyen_chucnang WHERE MaPhanQuyen = ?");
            $st->execute([$roleId]);

            // Insert lại mapping mới
            if (!empty($caps)) {
                $stIns = $pdo->prepare(
                    "INSERT INTO phanquyen_chucnang (MaPhanQuyen, MaChucNang) VALUES (?, ?)"
                );
                foreach ($caps as $cid) {
                    $stIns->execute([$roleId, $cid]);
                }
            }
            $pdo->commit();
            flash_set('success', 'Đã lưu chức năng cho nhóm quyền.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            if ($e instanceof PDOException && function_exists('sql_error_page')) {
                sql_error_page($e, 'Gán chức năng cho nhóm quyền');
            } else {
                flash_set('error', 'Lỗi khi lưu chức năng: ' . $e->getMessage());
            }
        }

        header('Location: quanlyphanquyen.php?tab=map&role=' . $roleId);
        exit();
    }

    /* === Gán nhóm quyền cho TÀI KHOẢN (role chính + role phụ) + AUDIT LOG === */
    if ($action === 'save_user_roles') {
        $uid      = (int)($_POST['MaTaiKhoan'] ?? 0);
        $mainRole = (int)($_POST['MaPhanQuyen'] ?? 0);           // role chính mới (0 = giữ nguyên)
        $extra    = $_POST['extra_roles'] ?? [];                 // role phụ
        $extra    = array_map('intval', (array)$extra);

        if ($uid <= 0) {
            flash_set('error', 'Không xác định được tài khoản.');
            header('Location: quanlyphanquyen.php?tab=user_roles');
            exit();
        }

        // [G] BẢO VỆ: không cho admin tự đổi quyền chính mình (anti self-escalation)
        if ($uid === $currentUserId) {
            flash_set('error', 'Bạn không được phép tự thay đổi quyền của chính tài khoản đang đăng nhập.');
            header('Location: quanlyphanquyen.php?tab=user_roles&user=' . $uid);
            exit();
        }

        // ----- Lấy trạng thái QUYỀN CŨ để ghi AUDIT LOG -----
        $oldMainRole   = null;
        $oldExtraRoles = [];

        // Role chính cũ
        $stOldMain = $pdo->prepare("SELECT MaPhanQuyen FROM taikhoan WHERE MaTaiKhoan = ?");
        $stOldMain->execute([$uid]);
        $oldMainRole = (int)($stOldMain->fetchColumn() ?? 0);

        // Role phụ cũ
        $stOldExtra = $pdo->prepare("SELECT MaPhanQuyen FROM taikhoan_phanquyen WHERE MaTaiKhoan = ?");
        $stOldExtra->execute([$uid]);
        $oldExtraRoles = $stOldExtra->fetchAll(PDO::FETCH_COLUMN);
        $oldExtraRoles = array_map('intval', (array)$oldExtraRoles);

        // ----- Chuẩn hóa role phụ MỚI: chỉ cho NhanVien + QuanTriVien -----
        // [H] Role phụ = giao nhiệm vụ nội bộ → chỉ nhận ID trong STAFF_ROLE_IDS (2,3)
        $extra = array_values(array_intersect($extra, STAFF_ROLE_IDS));

        // Nếu mainRole > 0 thì dùng mainRole mới, còn 0 thì giữ nguyên oldMainRole
        $newMainRole = $mainRole > 0 ? $mainRole : $oldMainRole;

        // Nếu role phụ trùng với role chính mới → bỏ
        if ($newMainRole > 0) {
            $extra = array_values(array_diff($extra, [$newMainRole]));
        }

        $newExtraRoles = $extra; // lưu để ghi log

        $pdo->beginTransaction();
        try {
            //  Cập nhật role chính (MaPhanQuyen) trong taikhoan — nếu chọn khác 0 
            if ($mainRole > 0) {
                $st = $pdo->prepare("UPDATE taikhoan SET MaPhanQuyen = ? WHERE MaTaiKhoan = ?");
                $st->execute([$mainRole, $uid]);
                // Trigger DB (nếu có) sẽ tự sync cột PhanQuyen = TenPhanQuyen
            }

            //  Xoá toàn bộ role phụ cũ 
            $stDel = $pdo->prepare("DELETE FROM taikhoan_phanquyen WHERE MaTaiKhoan = ?");
            $stDel->execute([$uid]);

            //  Thêm lại role phụ mới (nếu có) 
            if (!empty($extra)) {
                $stIns = $pdo->prepare(
                    "INSERT INTO taikhoan_phanquyen (MaTaiKhoan, MaPhanQuyen) VALUES (?, ?)"
                );
                foreach ($extra as $rid) {
                    $stIns->execute([$uid, $rid]);
                }
            }

            // [I] AUDIT LOG: Ghi lại lịch sử đổi quyền vào bảng taikhoan_phanquyen_log
            $logSql = "
                INSERT INTO taikhoan_phanquyen_log
                    (MaTaiKhoan, AdminId, OldMainRole, NewMainRole,
                     OldExtraRoles, NewExtraRoles, GhiChu, ThoiGian)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, NOW())
            ";
            $logStmt = $pdo->prepare($logSql);
            $logStmt->execute([
                $uid,
                $currentUserId, // Admin thực hiện
                $oldMainRole ?: null,
                $newMainRole ?: null,
                json_encode($oldExtraRoles, JSON_UNESCAPED_UNICODE),
                json_encode($newExtraRoles, JSON_UNESCAPED_UNICODE),
                'Cập nhật quyền tài khoản từ màn quanlyphanquyen.php'
            ]);

            $pdo->commit();
            flash_set('success', 'Đã cập nhật nhóm quyền cho tài khoản và ghi log.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            if ($e instanceof PDOException && function_exists('sql_error_page')) {
                sql_error_page($e, 'Gán quyền cho tài khoản');
            } else {
                flash_set('error', 'Lỗi khi gán quyền cho tài khoản: ' . $e->getMessage());
            }
        }

        header('Location: quanlyphanquyen.php?tab=user_roles&user=' . $uid);
        exit();
    }
}

/* 
 *                      LẤY DỮ LIỆU ĐỂ HIỂN THỊ
 *  */

// Danh sách nhóm quyền
$rolesStmt = $pdo->query("SELECT * FROM phanquyen ORDER BY MaPhanQuyen ASC");
$roles = $rolesStmt->fetchAll(PDO::FETCH_ASSOC);

// Danh sách chức năng
$featuresStmt = $pdo->query("SELECT * FROM chucnang ORDER BY MaNhom ASC, MaQuyen ASC");
$features = $featuresStmt->fetchAll(PDO::FETCH_ASSOC);

// Danh sách tài khoản (để gán role) — loại bỏ KhachHang (MaPhanQuyen = 1)
$accountsStmt = $pdo->query("
    SELECT tk.MaTaiKhoan, tk.TenDangNhap, tk.Email, tk.MaPhanQuyen, tk.TrangThai,
           pq.TenPhanQuyen
      FROM taikhoan tk
      LEFT JOIN phanquyen pq ON tk.MaPhanQuyen = pq.MaPhanQuyen
     WHERE tk.MaPhanQuyen <> " . CUSTOMER_ROLE_ID . "
     ORDER BY tk.MaTaiKhoan ASC
");
$accounts = $accountsStmt->fetchAll(PDO::FETCH_ASSOC);

// Role đang chọn cho tab "Gán chức năng"
$selectedRoleId = isset($_GET['role']) ? (int)$_GET['role'] : 0;
if ($selectedRoleId === 0 && !empty($roles)) {
    // [J] Mặc định chọn role đầu tiên KHÔNG phải KhachHang
    foreach ($roles as $r) {
        if ((int)$r['MaPhanQuyen'] !== CUSTOMER_ROLE_ID) {
            $selectedRoleId = (int)$r['MaPhanQuyen'];
            break;
        }
    }
}

// Lấy các MaChucNang đang được gán cho role được chọn
$roleCaps = [];
if ($selectedRoleId > 0) {
    $st = $pdo->prepare("SELECT MaChucNang FROM phanquyen_chucnang WHERE MaPhanQuyen = ?");
    $st->execute([$selectedRoleId]);
    $roleCaps = $st->fetchAll(PDO::FETCH_COLUMN);
    $roleCaps = array_map('intval', (array)$roleCaps);
}

// Tài khoản đang chọn cho tab "Tài khoản - Quyền"
$selectedUserId = isset($_GET['user']) ? (int)$_GET['user'] : 0;
if ($selectedUserId === 0 && !empty($accounts)) {
    $selectedUserId = (int)$accounts[0]['MaTaiKhoan'];
}

// Role phụ của tài khoản đang chọn
$userExtraRoles = [];
if ($selectedUserId > 0) {
    $st = $pdo->prepare("SELECT MaPhanQuyen FROM taikhoan_phanquyen WHERE MaTaiKhoan = ?");
    $st->execute([$selectedUserId]);
    $userExtraRoles = $st->fetchAll(PDO::FETCH_COLUMN);
    $userExtraRoles = array_map('intval', (array)$userExtraRoles);
}

// Flash messages
$flashSuccess = flash_get('success');
$flashError   = flash_get('error');

?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý phân quyền - DreamBag</title>
</head>
<body>
<?php require __DIR__ . '/sidebar.php'; ?>

<!-- BẮT ĐẦU NỘI DUNG TRONG .app-content -->
<div class="row mb-3">
  <div class="col-12 d-flex justify-content-between align-items-center">
    <div>
      <h3 class="mb-0">Quản lý phân quyền</h3>
      <small class="text-muted">
        Nhóm quyền & Chức năng & Gán chức năng & Gán quyền cho tài khoản
      </small>
    </div>
  </div>
</div>

<?php if ($flashSuccess): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($flashSuccess, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<?php if ($flashError): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($flashError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<ul class="nav nav-tabs mb-3">
  <li class="nav-item">
    <a class="nav-link <?php echo $tab === 'roles' ? 'active' : ''; ?>"
       href="quanlyphanquyen.php?tab=roles">Nhóm quyền</a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?php echo $tab === 'features' ? 'active' : ''; ?>"
       href="quanlyphanquyen.php?tab=features">Chức năng</a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?php echo $tab === 'map' ? 'active' : ''; ?>"
       href="quanlyphanquyen.php?tab=map">Gán chức năng</a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?php echo $tab === 'user_roles' ? 'active' : ''; ?>"
       href="quanlyphanquyen.php?tab=user_roles">Tài khoản - Quyền</a>
  </li>
</ul>

<?php if ($tab === 'roles'): ?>

  <!-- TAB 1: NHÓM QUYỀN -->
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span><i class="bi bi-people me-2"></i>Danh sách nhóm quyền</span>
      <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateRole">
        <i class="bi bi-plus-lg me-1"></i>Thêm nhóm quyền
      </button>
    </div>
    <div class="card-body table-responsive">
      <table class="table table-hover align-middle">
        <thead>
          <tr>
            <th>STT</th>
            <th>Mã</th>
            <th>Tên phân quyền</th>
            <th>Mô tả</th>
            <th>Trạng thái</th>
            <th>Hệ thống</th>
            <th class="text-end">Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($roles)): ?>
          <tr><td colspan="7" class="text-center text-muted">Chưa có nhóm quyền.</td></tr>
        <?php else: ?>
          <?php $stt = 1; foreach ($roles as $r): ?>
            <?php
              $id  = (int)$r['MaPhanQuyen'];
              $sys = in_array($id, SYSTEM_ROLE_IDS, true);
            ?>
            <tr>
              <td><?php echo $stt++; ?></td>
              <td><?php echo (int)$r['MaPhanQuyen']; ?></td>
              <td><?php echo htmlspecialchars($r['TenPhanQuyen'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
              <td><?php echo htmlspecialchars((string)$r['MoTa'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
              <td>
                <?php if ($r['TrangThai'] === 'HoatDong'): ?>
                  <span class="badge bg-success">Hoạt động</span>
                <?php else: ?>
                  <span class="badge bg-secondary">Ngừng sử dụng</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($sys): ?>
                  <span class="badge bg-dark">Hệ thống</span>
                <?php else: ?>
                  <span class="badge bg-light text-muted">Tùy chỉnh</span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <?php if (!$sys): ?>
                  <button class="btn btn-sm btn-outline-primary"
                          data-bs-toggle="modal"
                          data-bs-target="#modalEditRole"
                          data-id="<?php echo (int)$r['MaPhanQuyen']; ?>"
                          data-ten="<?php echo htmlspecialchars($r['TenPhanQuyen'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                          data-mota="<?php echo htmlspecialchars((string)$r['MoTa'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                          data-trangthai="<?php echo htmlspecialchars($r['TrangThai'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                    Sửa
                  </button>

                  <form method="post" class="d-inline" onsubmit="return confirm('Xóa nhóm quyền này?');">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete_role">
                    <input type="hidden" name="MaPhanQuyen" value="<?php echo (int)$r['MaPhanQuyen']; ?>">
                    <button class="btn btn-sm btn-outline-danger">Xóa</button>
                  </form>
                <?php else: ?>
                  <span class="text-muted small">Không chỉnh sửa</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Modal: Thêm nhóm quyền -->
  <div class="modal fade" id="modalCreateRole" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="post">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_role">
        <div class="modal-header">
          <h5 class="modal-title">Thêm nhóm quyền</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Tên phân quyền</label>
            <input type="text" name="TenPhanQuyen" class="form-control" placeholder="VD: KeToan, NhanVienKho">
            <div class="form-text">Không nên đặt trùng KhachHang/NhanVien/QuanTriVien.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Mô tả</label>
            <textarea name="MoTa" class="form-control" rows="3"></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" class="form-select">
              <option value="HoatDong">Hoạt động</option>
              <option value="NgungSuDung">Ngừng sử dụng</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
          <button class="btn btn-primary">Lưu</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal: Sửa nhóm quyền -->
  <div class="modal fade" id="modalEditRole" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="post">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="update_role">
        <input type="hidden" name="MaPhanQuyen" id="editRoleId">
        <div class="modal-header">
          <h5 class="modal-title">Sửa nhóm quyền</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Tên phân quyền</label>
            <input type="text" name="TenPhanQuyen" id="editRoleTen" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">Mô tả</label>
            <textarea name="MoTa" id="editRoleMoTa" class="form-control" rows="3"></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" id="editRoleTrangThai" class="form-select">
              <option value="HoatDong">Hoạt động</option>
              <option value="NgungSuDung">Ngừng sử dụng</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
          <button class="btn btn-primary">Lưu thay đổi</button>
        </div>
      </form>
    </div>
  </div>

<?php elseif ($tab === 'features'): ?>

  <!-- TAB 2: CHỨC NĂNG -->
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span><i class="bi bi-grid me-2"></i>Danh sách chức năng</span>
      <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateFeature">
        <i class="bi bi-plus-lg me-1"></i>Thêm chức năng
      </button>
    </div>
    <div class="card-body table-responsive">
      <table class="table table-hover align-middle">
        <thead>
          <tr>
            <th>STT</th>
            <th>Mã chức năng</th>
            <th>Mã nhóm</th>
            <th>Tên hiển thị</th>
            <th>Mô tả</th>
            <th>Trạng thái</th>
            <th class="text-end">Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($features)): ?>
          <tr><td colspan="7" class="text-center text-muted">Chưa có chức năng.</td></tr>
        <?php else: ?>
          <?php $stt = 1; foreach ($features as $f): ?>
            <tr>
              <td><?php echo $stt++; ?></td>
              <td><?php echo htmlspecialchars($f['MaQuyen'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
              <td><?php echo htmlspecialchars((string)$f['MaNhom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
              <td><?php echo htmlspecialchars($f['TenHienThi'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
              <td><?php echo htmlspecialchars((string)$f['MoTa'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
              <td>
                <?php if ($f['TrangThai'] === 'HoatDong'): ?>
                  <span class="badge bg-success">Hoạt động</span>
                <?php else: ?>
                  <span class="badge bg-secondary">Ngừng sử dụng</span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <button class="btn btn-sm btn-outline-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#modalEditFeature"
                        data-id="<?php echo (int)$f['MaChucNang']; ?>"
                        data-manhom="<?php echo htmlspecialchars((string)$f['MaNhom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                        data-maquyen="<?php echo htmlspecialchars($f['MaQuyen'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                        data-ten="<?php echo htmlspecialchars($f['TenHienThi'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                        data-mota="<?php echo htmlspecialchars((string)$f['MoTa'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                        data-trangthai="<?php echo htmlspecialchars($f['TrangThai'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                  Sửa
                </button>

                <form method="post" class="d-inline" onsubmit="return confirm('Xóa chức năng này?');">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="action" value="delete_feature">
                  <input type="hidden" name="MaChucNang" value="<?php echo (int)$f['MaChucNang']; ?>">
                  <button class="btn btn-sm btn-outline-danger">Xóa</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Modal: Thêm chức năng -->
  <div class="modal fade" id="modalCreateFeature" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="post">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_feature">
        <div class="modal-header">
          <h5 class="modal-title">Thêm chức năng</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Mã nhóm (tùy chọn)</label>
            <input type="text" name="MaNhom" class="form-control" placeholder="VD: DONHANG, SANPHAM">
            <div class="form-text">Dùng để nhóm chức năng trên UI.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Mã quyền (key máy)</label>
            <input type="text" name="MaQuyen" class="form-control" placeholder="VD: orders.view, products.edit">
          </div>
          <div class="mb-3">
            <label class="form-label">Tên hiển thị</label>
            <input type="text" name="TenHienThi" class="form-control" placeholder="VD: Xem đơn hàng">
          </div>
          <div class="mb-3">
            <label class="form-label">Mô tả</label>
            <textarea name="MoTa" class="form-control" rows="3"></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" class="form-select">
              <option value="HoatDong">Hoạt động</option>
              <option value="NgungSuDung">Ngừng sử dụng</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
          <button class="btn btn-primary">Lưu</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal: Sửa chức năng -->
  <div class="modal fade" id="modalEditFeature" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="post">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="update_feature">
        <input type="hidden" name="MaChucNang" id="editFeatureId">
        <div class="modal-header">
          <h5 class="modal-title">Sửa chức năng</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Mã nhóm</label>
            <input type="text" name="MaNhom" id="editFeatureMaNhom" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">Mã quyền (key máy)</label>
            <input type="text" name="MaQuyen" id="editFeatureMaQuyen" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">Tên hiển thị</label>
            <input type="text" name="TenHienThi" id="editFeatureTen" class="form-control">
          </div>
          <div class="mb-3">
            <label class="form-label">Mô tả</label>
            <textarea name="MoTa" id="editFeatureMoTa" class="form-control" rows="3"></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" id="editFeatureTrangThai" class="form-select">
              <option value="HoatDong">Hoạt động</option>
              <option value="NgungSuDung">Ngừng sử dụng</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
          <button class="btn btn-primary">Lưu thay đổi</button>
        </div>
      </form>
    </div>
  </div>

<?php elseif ($tab === 'map'): ?>

  <!-- TAB 3: GÁN CHỨC NĂNG CHO NHÓM QUYỀN -->
  <div class="card mb-4">
    <div class="card-header d-flex align-items-center gap-3">
      <span><i class="bi bi-link-45deg me-2"></i>Gán chức năng cho nhóm quyền</span>
      <form method="get" class="ms-auto d-flex align-items-center gap-2">
        <input type="hidden" name="tab" value="map">
        <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
          <?php foreach ($roles as $r): ?>
            <?php if ((int)$r['MaPhanQuyen'] === CUSTOMER_ROLE_ID) continue; // [K] Không cho chọn KhachHang ở màn gán chức năng ?>
            <option value="<?php echo (int)$r['MaPhanQuyen']; ?>"
              <?php echo $selectedRoleId === (int)$r['MaPhanQuyen'] ? 'selected' : ''; ?>>
              <?php echo (int)$r['MaPhanQuyen']; ?> - <?php echo htmlspecialchars($r['TenPhanQuyen'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
    <div class="card-body">
      <?php if ($selectedRoleId === 0): ?>
        <p class="text-muted mb-0">Chưa có nhóm quyền nào (trừ KhachHang) để gán chức năng.</p>
      <?php else: ?>
        <form method="post">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="save_role_features">
          <input type="hidden" name="MaPhanQuyen" value="<?php echo $selectedRoleId; ?>">

          <div class="row row-cols-1 row-cols-md-2 g-3">
            <?php if (empty($features)): ?>
              <div class="col">
                <div class="alert alert-secondary mb-0">Chưa có chức năng nào. Hãy thêm ở tab "Chức năng".</div>
              </div>
            <?php else: ?>
              <?php foreach ($features as $f): ?>
                <?php
                  $cid     = (int)$f['MaChucNang'];
                  $checked = in_array($cid, $roleCaps, true);
                ?>
                <div class="col">
                  <div class="form-check border rounded p-2 h-100">
                    <input class="form-check-input"
                           type="checkbox"
                           name="caps[]"
                           value="<?php echo $cid; ?>"
                           id="cap_<?php echo $cid; ?>"
                           <?php echo $checked ? 'checked' : ''; ?>>
                    <label class="form-check-label w-100" for="cap_<?php echo $cid; ?>">
                      <div class="fw-semibold">
                        <?php echo htmlspecialchars($f['TenHienThi'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                        <span class="badge bg-light text-muted ms-1">
                          <?php echo htmlspecialchars($f['MaQuyen'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                        </span>
                      </div>
                      <div class="small text-muted">
                        Nhóm: <?php echo htmlspecialchars((string)$f['MaNhom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                      </div>
                      <?php if (!empty($f['MoTa'])): ?>
                        <div class="small text-muted">
                          <?php echo htmlspecialchars((string)$f['MoTa'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                        </div>
                      <?php endif; ?>
                    </label>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <?php if (!empty($features)): ?>
            <div class="mt-3 d-flex justify-content-between align-items-center">
              <span class="text-muted small">Tích chọn các chức năng mà nhóm quyền này được phép sử dụng (trừ KhachHang).</span>
              <button class="btn btn-primary">Lưu chức năng</button>
            </div>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </div>
  </div>

<?php else: ?>

  <!-- TAB 4: GÁN NHÓM QUYỀN CHO TÀI KHOẢN -->
  <div class="card mb-4">
    <div class="card-header d-flex align-items-center gap-3">
      <span><i class="bi bi-person-gear me-2"></i>Gán nhóm quyền cho tài khoản</span>
      <form method="get" class="ms-auto d-flex align-items-center gap-2">
        <input type="hidden" name="tab" value="user_roles">
        <select name="user" class="form-select form-select-sm" onchange="this.form.submit()">
          <?php foreach ($accounts as $acc): ?>
            <option value="<?php echo (int)$acc['MaTaiKhoan']; ?>"
              <?php echo $selectedUserId === (int)$acc['MaTaiKhoan'] ? 'selected' : ''; ?>>
              #<?php echo (int)$acc['MaTaiKhoan']; ?> - <?php echo htmlspecialchars($acc['TenDangNhap'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
    <div class="card-body">
      <?php if ($selectedUserId === 0 || empty($accounts)): ?>
        <p class="text-muted mb-0">Chưa có tài khoản nào để gán quyền (hoặc tất cả đều là Khách Hàng).</p>
      <?php else: ?>
        <?php
          $currentUser = null;
          foreach ($accounts as $acc) {
              if ((int)$acc['MaTaiKhoan'] === $selectedUserId) {
                  $currentUser = $acc;
                  break;
              }
          }
          $currentMainRoleId = $currentUser ? (int)($currentUser['MaPhanQuyen'] ?? 0) : 0;
        ?>

        <?php if ($currentUser): ?>
          <div class="mb-3">
            <div class="border rounded p-3 bg-light">
              <div><b>Tài khoản:</b> #<?php echo (int)$currentUser['MaTaiKhoan']; ?> - <?php echo htmlspecialchars($currentUser['TenDangNhap'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
              <div><b>Email:</b> <?php echo htmlspecialchars((string)$currentUser['Email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
              <div>
                <b>Trạng thái:</b>
                <?php if ($currentUser['TrangThai'] === 'HoatDong'): ?>
                  <span class="badge bg-success">Hoạt động</span>
                <?php else: ?>
                  <span class="badge bg-secondary">Khác</span>
                <?php endif; ?>
              </div>
              <div>
                <b>Role chính hiện tại:</b>
                <?php echo htmlspecialchars((string)($currentUser['TenPhanQuyen'] ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
              </div>
            </div>
          </div>

          <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_user_roles">
            <input type="hidden" name="MaTaiKhoan" value="<?php echo (int)$currentUser['MaTaiKhoan']; ?>">

            <div class="mb-3">
              <label class="form-label"><b>Role chính (MaPhanQuyen trong bảng taikhoan)</b></label>
              <select name="MaPhanQuyen" class="form-select">
                <option value="0">-- Giữ nguyên (không đổi) --</option>
                <?php foreach ($roles as $r): ?>
                  <option value="<?php echo (int)$r['MaPhanQuyen']; ?>"
                    <?php echo $currentMainRoleId === (int)$r['MaPhanQuyen'] ? 'selected' : ''; ?>>
                    <?php echo (int)$r['MaPhanQuyen']; ?> - <?php echo htmlspecialchars($r['TenPhanQuyen'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="form-text">
                Khi đổi role chính, trigger DB (nếu có) sẽ tự cập nhật cột PhanQuyen trong bảng taikhoan.
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label"><b>Role phụ (chỉ cho NhanVien + QuanTriVien)</b></label>
              <div class="row row-cols-1 row-cols-md-2 g-2">
                <?php foreach ($roles as $r): ?>
                  <?php
                    $rid = (int)$r['MaPhanQuyen'];
                    // [L] Chỉ render checkbox role phụ cho 2,3 (staff roles)
                    if (!in_array($rid, STAFF_ROLE_IDS, true)) continue;
                    $checked = in_array($rid, $userExtraRoles, true);
                  ?>
                  <div class="col">
                    <div class="form-check border rounded p-2 h-100">
                      <input class="form-check-input"
                             type="checkbox"
                             name="extra_roles[]"
                             value="<?php echo $rid; ?>"
                             id="role_extra_<?php echo $rid; ?>"
                             <?php echo $checked ? 'checked' : ''; ?>>
                      <label class="form-check-label" for="role_extra_<?php echo $rid; ?>">
                        <?php echo (int)$r['MaPhanQuyen']; ?> - <?php echo htmlspecialchars($r['TenPhanQuyen'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                      </label>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
              <div class="form-text">
                Role phụ dùng để cộng thêm quyền nội bộ (Nhân viên / Quản trị viên), không áp dụng cho Khách Hàng.
              </div>
            </div>

            <div class="mt-3 d-flex justify-content-between align-items-center">
              <span class="text-muted small">
                Sau khi lưu, lần request tiếp theo auth.php sẽ tự load lại danh sách chức năng cho tài khoản này.
              </span>
              <button class="btn btn-primary">Lưu quyền cho tài khoản</button>
            </div>
          </form>
        <?php else: ?>
          <p class="text-muted mb-0">Không tìm thấy thông tin tài khoản.</p>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

<?php endif; ?>

    </div> <!-- .app-content -->
  </div>   <!-- .app-main -->
</div>     <!-- .app-wrap -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Autoload data vào modal Edit Role
var modalEditRole = document.getElementById('modalEditRole');
if (modalEditRole) {
  modalEditRole.addEventListener('show.bs.modal', function (event) {
    var button = event.relatedTarget;
    if (!button) return;
    var id   = button.getAttribute('data-id');
    var ten  = button.getAttribute('data-ten');
    var mota = button.getAttribute('data-mota');
    var tt   = button.getAttribute('data-trangthai');

    document.getElementById('editRoleId').value   = id;
    document.getElementById('editRoleTen').value  = ten || '';
    document.getElementById('editRoleMoTa').value = mota || '';
    document.getElementById('editRoleTrangThai').value = tt || 'HoatDong';
  });
}

// Autoload data vào modal Edit Feature
var modalEditFeature = document.getElementById('modalEditFeature');
if (modalEditFeature) {
  modalEditFeature.addEventListener('show.bs.modal', function (event) {
    var button = event.relatedTarget;
    if (!button) return;
    var id      = button.getAttribute('data-id');
    var manhom  = button.getAttribute('data-manhom');
    var maquyen = button.getAttribute('data-maquyen');
    var ten     = button.getAttribute('data-ten');
    var mota    = button.getAttribute('data-mota');
    var tt      = button.getAttribute('data-trangthai');

    document.getElementById('editFeatureId').value      = id;
    document.getElementById('editFeatureMaNhom').value  = manhom || '';
    document.getElementById('editFeatureMaQuyen').value = maquyen || '';
    document.getElementById('editFeatureTen').value     = ten || '';
    document.getElementById('editFeatureMoTa').value    = mota || '';
    document.getElementById('editFeatureTrangThai').value = tt || 'HoatDong';
  });
}
</script>
</body>
</html>
