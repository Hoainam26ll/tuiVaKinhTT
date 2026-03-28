<?php
//  Bảo vệ trang admin + đồng bộ trạng thái tài khoản + phân quyền chi tiết
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../connect.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

/* ===== CSRF token dùng chung ===== */
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function load_user_roles_and_caps(PDO $pdo, int $userId): array {
    $roleIds = [];

    // Main role
    $stMain = $pdo->prepare("SELECT MaPhanQuyen FROM taikhoan WHERE MaTaiKhoan = ? LIMIT 1");
    $stMain->execute([$userId]);
    $mainRoleId = (int)($stMain->fetchColumn() ?? 0);
    if ($mainRoleId > 0) {
        $roleIds[] = $mainRoleId;
    }

    // Role phụ
    $stExtra = $pdo->prepare("SELECT MaPhanQuyen FROM taikhoan_phanquyen WHERE MaTaiKhoan = ?");
    $stExtra->execute([$userId]);
    $extraIds = $stExtra->fetchAll(PDO::FETCH_COLUMN);
    foreach ((array)$extraIds as $rid) {
        $rid = (int)$rid;
        if ($rid > 0) {
            $roleIds[] = $rid;
        }
    }

    $roleIds = array_values(array_unique($roleIds));
    if (empty($roleIds)) {
        return [
            'role_ids' => [],
            'caps'     => [],
        ];
    }

    // Lấy CAP từ các role
    $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
    $sqlCaps = "
        SELECT DISTINCT c.MaQuyen
          FROM phanquyen_chucnang pqc
          JOIN chucnang c ON pqc.MaChucNang = c.MaChucNang
         WHERE pqc.MaPhanQuyen IN ($placeholders)
           AND c.TrangThai = 'HoatDong'
    ";
    $stCaps = $pdo->prepare($sqlCaps);
    $stCaps->execute($roleIds);
    $caps = $stCaps->fetchAll(PDO::FETCH_COLUMN);

    $caps = array_values(array_filter(array_map('strval', (array)$caps)));

    return [
        'role_ids' => $roleIds, // mảng int MaPhanQuyen
        'caps'     => $caps,    // mảng string MaQuyen (VD: orders.view,...)
    ];
}

function refresh_session_user(PDO $pdo): void {
    if (empty($_SESSION['user']['MaTaiKhoan'])) {
        // Chưa đăng nhập hoặc session cũ không đúng cấu trúc
        return;
    }

    $id = (int)$_SESSION['user']['MaTaiKhoan'];

    $sql = "
        SELECT
          tk.MaTaiKhoan,
          tk.TenDangNhap,
          tk.Email,
          tk.TrangThai,
          tk.MaPhanQuyen,
          tk.PhanQuyen,
          pq.TenPhanQuyen
        FROM taikhoan tk
        LEFT JOIN phanquyen pq ON tk.MaPhanQuyen = pq.MaPhanQuyen
        WHERE tk.MaTaiKhoan = ?
        LIMIT 1
    ";
    $st  = $pdo->prepare($sql);

    if (function_exists('pdo_execute_or_errorpage')) {
        pdo_execute_or_errorpage($st, [$id], 'Đồng bộ phiên người dùng');
    } else {
        $st->execute([$id]);
    }

    $u = $st->fetch(PDO::FETCH_ASSOC);

    // Không còn tài khoản → buộc đăng nhập lại
    if (!$u) {
        session_unset();
        session_destroy();
        header('Location: ../dangnhap.php');
        exit();
    }

    // Tài khoản bị khóa / trạng thái khác HoatDong 
    if (($u['TrangThai'] ?? '') !== 'HoatDong') {
        session_unset();
        session_destroy();
        header('Location: ../dangnhap.php?locked=1');
        exit();
    }

    // Ưu tiên tên quyền từ bảng phanquyen; fallback về cột text PhanQuyen cũ
    $roleName = (string)($u['TenPhanQuyen'] ?? '');
    if ($roleName === '') {
        $roleName = (string)($u['PhanQuyen'] ?? '');
    }

    // Cập nhật session user với quyền/trạng thái mới nhất
    $_SESSION['user'] = [
        'MaTaiKhoan'  => (int)$u['MaTaiKhoan'],
        'TenDangNhap' => (string)$u['TenDangNhap'],
        'Email'       => (string)$u['Email'],
        'MaPhanQuyen' => (int)($u['MaPhanQuyen'] ?? 0),
        'PhanQuyen'   => $roleName,
        'TrangThai'   => (string)$u['TrangThai'],
    ];

    // [AUTH2-ext] Nạp role_ids + caps chi tiết cho tài khoản
    $rc = load_user_roles_and_caps($pdo, (int)$u['MaTaiKhoan']);
    $_SESSION['user_role_ids'] = $rc['role_ids']; // mảng int
    $_SESSION['user_caps']     = $rc['caps'];     // mảng string
}

function current_user_can(string $cap): bool {
    $caps = $_SESSION['user_caps'] ?? [];
    return in_array($cap, (array)$caps, true);
}

/* Bắt buộc đăng nhập (mọi vai trò)*/
function require_login(PDO $pdo): void {
    if (empty($_SESSION['user'])) {
        header('Location: ../dangnhap.php');
        exit();
    }
    refresh_session_user($pdo);
}

/**
 * Bắt buộc quyền Quản trị viên
 */
function require_admin(PDO $pdo): void {
    require_login($pdo);
    if (($_SESSION['user']['PhanQuyen'] ?? '') !== 'QuanTriVien') {
        // Có thể redirect về ../index.php nếu muốn chặn luôn vào dashboard
        header('Location: dashboard.php');
        exit();
    }
}

/**
 * Bắt buộc là Nhân viên hoặc Quản trị viên
 */
function require_staff_or_admin(PDO $pdo): void {
    require_login($pdo);
    $role = $_SESSION['user']['PhanQuyen'] ?? '';
    if (!in_array($role, ['QuanTriVien','NhanVien'], true)) {
        header('Location: ../index.php');
        exit();
    }
}

/* ===== Helpers CSRF dùng cho form trong admin ===== */
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="'.
        htmlspecialchars($_SESSION['csrf'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').
        '">';
}

function csrf_check(): void {
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf'])) {
        http_response_code(400);
        exit('CSRF token không hợp lệ.');
    }
}
