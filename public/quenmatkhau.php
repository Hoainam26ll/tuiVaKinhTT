<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');
session_start();

require_once __DIR__ . '/connect.php';

$loi = "";
$thanhcong = "";

function GuiEmailKhoiPhuc($email, $token, $hoTen = '') {
    require "PHPMailer-master/src/PHPMailer.php";
    require "PHPMailer-master/src/SMTP.php";
    require "PHPMailer-master/src/Exception.php";

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->CharSet = "utf-8";
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'dreambagtuivakinhtt2025@gmail.com';
        $mail->Password = 'tgel ylfw pdet ohkl';
        $mail->SMTPSecure = 'ssl';
        $mail->Port = 465;

        $displayName = $hoTen ? $hoTen : 'Khách hàng';

        $mail->setFrom('dreambagtuivakinhtt2025@gmail.com', 'DreamBag Security');
        $mail->addAddress($email);
        $mail->isHTML(true);
        $mail->Subject = 'Yêu cầu đặt lại mật khẩu - DreamBag';

        $resetLink = "http://localhost/tuivakinhtt/datlaimatkhau.php?token={$token}";

        $body  = "<div style='font-family: Arial, sans-serif; background-color: #f4f4f4; padding: 20px;'>";
        $body .= "<div style='max-width: 600px; margin: 0 auto; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 5px rgba(0,0,0,0.1);'>";
        $body .= "<div style='background-color: #2c3e50; color: #fff; padding: 15px; text-align: center; font-size: 18px; font-weight: bold;'>DreamBag Support</div>";
        $body .= "<div style='padding: 20px;'>";
        $body .= "<p>Xin chào <strong>{$displayName}</strong>,</p>";
        $body .= "<p>Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản liên kết với email này.</p>";
        $body .= "<p>Vui lòng nhấn vào nút bên dưới để tạo mật khẩu mới (Liên kết có hiệu lực trong 30 phút):</p>";
        $body .= "<div style='text-align: center; margin: 25px 0;'>";
        $body .= "<a href='{$resetLink}' style='background-color: #0d6efd; color: #fff; text-decoration: none; padding: 12px 24px; border-radius: 5px; font-weight: bold;'>Đặt Lại Mật Khẩu</a>";
        $body .= "</div>";
        $body .= "<p style='font-size: 13px; color: #666;'>Nếu bạn không yêu cầu thay đổi mật khẩu, vui lòng bỏ qua email này. Tài khoản của bạn vẫn an toàn.</p>";
        $body .= "</div>";
        $body .= "<div style='background-color: #eee; padding: 10px; text-align: center; font-size: 12px; color: #888;'>&copy; 2025 DreamBag. All rights reserved.</div>";
        $body .= "</div></div>";

        $mail->Body = $body;
        $mail->send();
    } catch (Exception $e) {
    }
}

if (isset($_POST['nutguiyeucau'])) {
    $email = trim($_POST['email'] ?? '');

    if (empty($email)) {
        $loi = "Vui lòng nhập địa chỉ email.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loi = "Địa chỉ email không hợp lệ.";
    } else {
        try {
            $sql = "SELECT MaTaiKhoan, TenDangNhap FROM taikhoan WHERE Email = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $loi = "Email này chưa được đăng ký tại hệ thống.";
            } else {
                $token = bin2hex(random_bytes(32));
                $expire = date('Y-m-d H:i:s', strtotime('+30 minutes'));

                $sql = "UPDATE taikhoan SET Token = ?, Token_Expire = ? WHERE Email = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$token, $expire, $email]);

                $stmtKH = $pdo->prepare("SELECT HoVaTen FROM khachhang WHERE MaTaiKhoan = ?");
                $stmtKH->execute([$user['MaTaiKhoan']]);
                $kh = $stmtKH->fetch();
                $hoTen = $kh['HoVaTen'] ?? $user['TenDangNhap'];

                GuiEmailKhoiPhuc($email, $token, $hoTen);

                $thanhcong = "Liên kết đặt lại mật khẩu đã được gửi tới <strong>{$email}</strong>.<br>Vui lòng kiểm tra hộp thư (cả mục Spam/Quảng cáo).";
            }
        } catch (PDOException $e) {
            $loi = "Lỗi hệ thống, vui lòng thử lại sau.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quên mật khẩu - DreamBag</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body>

<?php include('includes/header_auth.php'); ?>

<div class="card shadow-sm border-0" style="width: 100%; max-width: 450px;">
    <div class="card-header bg-white text-center py-4 border-bottom-0">
        <div class="mb-3">
            <span class="d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary rounded-circle" style="width: 60px; height: 60px;">
                <i class="bi bi-envelope-paper-fill fs-2"></i>
            </span>
        </div>
        <h4 class="fw-bold text-uppercase mb-1">Quên Mật Khẩu?</h4>
        <p class="text-muted small mb-0">Nhập email của bạn để nhận liên kết đặt lại mật khẩu</p>
    </div>

    <div class="card-body p-4 pt-0">
        <?php if ($loi): ?>
            <div class="alert alert-danger d-flex align-items-center small" role="alert">
                <i class="bi bi-exclamation-circle-fill me-2"></i> <?php echo $loi; ?>
            </div>
        <?php endif; ?>

        <?php if ($thanhcong): ?>
            <div class="alert alert-success small text-center" role="alert">
                <i class="bi bi-check-circle-fill fs-4 d-block mb-2"></i>
                <?php echo $thanhcong; ?>
            </div>
            <div class="d-grid">
                <a href="dangnhap.php" class="btn btn-outline-primary fw-bold">Quay lại Đăng nhập</a>
            </div>
        <?php else: ?>
            <form method="post">
                <div class="mb-4">
                    <label for="email" class="form-label fw-medium small">Địa chỉ Email</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                        <input value="<?= isset($email) ? htmlspecialchars($email) : '' ?>" type="email" class="form-control" id="email" name="email" required placeholder="vidu@gmail.com">
                    </div>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" name="nutguiyeucau" class="btn btn-primary fw-bold py-2 shadow-sm">
                        Gửi Yêu Cầu
                    </button>
                </div>
            </form>
            
            <div class="text-center mt-4 border-top pt-3">
                <p class="small text-muted mb-2">Nhớ lại mật khẩu?</p>
                <a href="dangnhap.php" class="text-decoration-none fw-bold me-3"><i class="bi bi-box-arrow-in-right"></i> Đăng nhập</a>
                <a href="dangky.php" class="text-decoration-none fw-bold"><i class="bi bi-person-plus"></i> Đăng ký</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include('includes/footer_auth.php'); ?>

</body>
</html>
