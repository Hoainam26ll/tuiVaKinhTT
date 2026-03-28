<?php
// includes/header_auth.php — Header riêng cho Đăng nhập/Đăng ký
declare(strict_types=1);

// Chống lỗi header sent (quan trọng)
if (ob_get_level() === 0) ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DreamBag - Đăng nhập / Đăng ký</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: #f0f2f5; /* Nền trang màu xám nhạt */
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .auth-header {
            background: #fff;
            box-shadow: 0 2px 4px rgba(0,0,0,.08);
            padding: 15px 0;
        }
        .brand-text {
            color: #333;
            font-weight: 600;
            font-size: 1.2rem;
            text-decoration: none;
        }
        .brand-text:hover { color: #0d6efd; }
        .nav-link-custom {
            text-decoration: none;
            color: #555;
            font-size: 0.9rem;
            font-weight: 500;
            transition: color 0.2s;
        }
        .nav-link-custom:hover { color: #0d6efd; }
    </style>
</head>
<body>

<header class="auth-header sticky-top">
    <div class="container d-flex align-items-center justify-content-between">
        <a href="index.php" class="d-flex align-items-center text-decoration-none">
            <img src="images/logo_ToanPhuong.jpg" alt="Logo" 
                 style="width:50px; height:50px; object-fit:contain;" class="me-2">
            <span class="brand-text d-none d-sm-block">DreamBag</span>
        </a>

        <div class="d-flex gap-3 align-items-center">
            <a href="index.php" class="nav-link-custom"><i class="bi bi-house-door"></i> Trang chủ</a>
            <a href="tatcasanpham.php" class="nav-link-custom d-none d-md-block">Sản phẩm</a>
            <a href="tintucvakhuyenmai.php" class="nav-link-custom d-none d-md-block">Tin tức</a>
            <a href="lienhe.php" class="nav-link-custom">Hỗ trợ?</a>
        </div>
    </div>
</header>

<main class="flex-grow-1 d-flex align-items-center justify-content-center py-5">