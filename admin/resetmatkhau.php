<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_admin($pdo);

$backUrl = 'quanlytaikhoan.php';

/*  Input  */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $_SESSION['flash_error'] = 'Thiếu tham số tài khoản hợp lệ.';
    header("Location: {$backUrl}"); exit;
}

try {
    // Lấy TenDangNhap
    $sqlSel = "SELECT TenDangNhap FROM taikhoan WHERE MaTaiKhoan = ?";
    $stSel  = $pdo->prepare($sqlSel);
    pdo_execute_or_errorpage($stSel, [$id], 'Lấy thông tin tài khoản', $backUrl);
    $username = (string)$stSel->fetchColumn();

    if ($username === '') {
        $_SESSION['flash_error'] = 'Không tìm thấy tài khoản.';
        header("Location: {$backUrl}"); exit;
    }

    // Reset về md5(<username> . '')
    $newPlain = $username . '';
    $newHash  = md5($newPlain);

    $sqlUpd = "UPDATE taikhoan SET MatKhau = ?, Token = NULL, Token_Expire = NULL WHERE MaTaiKhoan = ?";
    $stUpd  = $pdo->prepare($sqlUpd);
    pdo_execute_or_errorpage($stUpd, [$newHash, $id], 'Reset mật khẩu', $backUrl);

    $_SESSION['flash_success'] = 'Đã reset mật khẩu về mặc định: <b>' .
        htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '</b>.';
    $back = !empty($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : $backUrl;
    header('Location: ' . $back); exit;

} catch (Throwable $e) {
    $_SESSION['flash_error'] = 'Không thể reset mật khẩu: ' . $e->getMessage();
    header("Location: {$backUrl}"); exit;
}
