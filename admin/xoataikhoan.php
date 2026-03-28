<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_admin($pdo);

$backUrl = 'quanlytaikhoan.php';

/*  Input  */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $_SESSION['flash_error'] = 'Thiếu ID tài khoản cần xóa.';
    header("Location: {$backUrl}");
    exit();
}

/* Không cho tự xóa chính mình */
$meId = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);
if ($id === $meId) {
    $_SESSION['flash_error'] = 'Không thể xóa tài khoản đang đăng nhập.';
    header("Location: {$backUrl}");
    exit();
}

try {
    $pdo->beginTransaction();

    // Xóa hồ sơ Nhân viên (nếu có)
    $delNV = $pdo->prepare("DELETE FROM nhanvien WHERE MaTaiKhoan = ?");
    pdo_execute_or_errorpage($delNV, [$id], 'Xóa hồ sơ nhân viên', $backUrl);

    // Xóa hồ sơ Khách hàng (nếu có)
    $delKH = $pdo->prepare("DELETE FROM khachhang WHERE MaTaiKhoan = ?");
    pdo_execute_or_errorpage($delKH, [$id], 'Xóa hồ sơ khách hàng', $backUrl);

    // Xóa tài khoản
    $delTK = $pdo->prepare("DELETE FROM taikhoan WHERE MaTaiKhoan = ?");
    pdo_execute_or_errorpage($delTK, [$id], 'Xóa tài khoản', $backUrl);

    if ($delTK->rowCount() === 0) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Không tìm thấy tài khoản #'.$id.' để xóa.';
    } else {
        $pdo->commit();
        $_SESSION['flash_success'] = 'Đã xóa tài khoản #'.$id.' và hồ sơ liên quan (nếu có).';
    }

    header("Location: {$backUrl}");
    exit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof PDOException && function_exists('sql_error_page')) {
        sql_error_page($e, 'Xóa tài khoản #'.$id, $backUrl, 15);
        exit();
    }

    $_SESSION['flash_error'] = 'Không thể xóa tài khoản: '.$e->getMessage();
    header("Location: {$backUrl}");
    exit();
}
