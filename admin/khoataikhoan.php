<?php
//  Khóa tài khoản (TrangThai = 'BiKhoa')
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_admin($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: quanlytaikhoan.php");
    exit();
}
if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'], (string)$_POST['csrf'])) {
    http_response_code(400);
    die('CSRF token không hợp lệ');
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($id <= 0) {
    $_SESSION['flash_error'] = 'Thiếu ID tài khoản cần khóa.';
    header("Location: quanlytaikhoan.php");
    exit();
}

/* Không cho tự khóa mình */
$meId = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);
if ($id === $meId) {
    $_SESSION['flash_error'] = 'Không thể tự khóa tài khoản của chính mình.';
    header("Location: quanlytaikhoan.php");
    exit();
}

$backUrl = 'quanlytaikhoan.php';

try {
    $sql  = "UPDATE taikhoan SET TrangThai = 'BiKhoa' WHERE MaTaiKhoan = ?";
    $stmt = $pdo->prepare($sql);

    pdo_execute_or_errorpage(
        $stmt,
        [$id],
        'Khóa tài khoản #'.$id,
        $backUrl,
        15
    );

    if ($stmt->rowCount() === 0) {
        $_SESSION['flash_error'] = 'Không tìm thấy tài khoản #'.$id.' hoặc tài khoản đã bị khóa.';
    } else {
        $_SESSION['flash_success'] = 'Đã khóa tài khoản #'.$id.' thành công.';
    }

    header("Location: {$backUrl}");
    exit();
} catch (PDOException $e) {
    sql_error_page($e, 'Khóa tài khoản #'.$id, $backUrl, 15);
    exit();
}
