<?php
session_start();

$hoTen = $_SESSION['user']['HoVaTen'] ?? 'Bạn';
$phanQuyen = $_SESSION['user']['PhanQuyen'] ?? 'KhachHang';

session_unset();
session_destroy();

$title = '';
$message = '';
$redirectUrl = 'index.php';

if ($phanQuyen === 'QuanTriVien' || $phanQuyen === 'NhanVien') {
    $title = 'Đăng xuất thành công';
    $message = "Hẹn gặp lại <b>$hoTen</b>.<br>Chúc bạn nghỉ ngơi vui vẻ!";
    $redirectUrl = 'dangnhap.php';
} else {
    $title = 'Tạm biệt!';
    $message = "Cảm ơn <b>$hoTen</b> đã mua sắm tại DreamBag.<br>Hẹn gặp lại bạn sớm nhé! ❤️";
    $redirectUrl = 'index.php';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đăng xuất - DreamBag</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #e3f2fd, #f8f9fa);
        }
    </style>
</head>
<body>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                title: '<?php echo $title; ?>',
                html: '<?php echo $message; ?>',
                icon: 'success',
                timer: 2000,
                timerProgressBar: false,
                showConfirmButton: false,
                allowOutsideClick: false,
                allowEscapeKey: true,
                backdrop: `
                    rgba(255,255,255,0.8)
                    left top
                    no-repeat
                `
            }).then(() => {
                window.location.href = '<?php echo $redirectUrl; ?>';
            });
        });
    </script>
</body>
</html>
