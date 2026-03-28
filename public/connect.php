<?php
declare(strict_types=1);


/* 1) Nạp trang lỗi PDO trước để bắt cả lỗi kết nối */
require_once __DIR__ . '/admin/batloisql.php';

/* 2) Bật handler trang lỗi toàn cục */
enable_pdo_global_handler_page(null, 15);

/* 3) Thông tin kết nối */
$host    = 'localhost';
$db      = 'your_database_name'; // Thay bằng tên database của bạn
$user    = 'root';
$pass    = '';
$charset = 'utf8mb4';

/* 4) DSN + Options */
$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

/* 5) Kết nối DB */
$pdo = new PDO($dsn, $user, $pass, $options);
