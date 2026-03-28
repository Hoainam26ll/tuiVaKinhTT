<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');
$loi = "";
$thanhcong = "";

function GuiEmailDatLaiMatKhau(string $email, string $hoTen = '', string $username = ''): void
{
    if ($email === '') return;
    require "PHPMailer-master/src/PHPMailer.php";
    require "PHPMailer-master/src/SMTP.php";
    require "PHPMailer-master/src/Exception.php";
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->CharSet    = "utf-8";
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'dreambagtuivakinhtt2025@gmail.com';
        $mail->Password   = 'tgel ylfw pdet ohkl';
        $mail->SMTPSecure = 'ssl';
        $mail->Port       = 465;

        $displayName = $hoTen !== '' ? $hoTen : ($username !== '' ? $username : $email);
        $safeName    = htmlspecialchars($displayName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUser    = htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $mail->setFrom('dreambagtuivakinhtt2025@gmail.com', 'DreamBag Security');
        $mail->addAddress($email, $displayName);
        $mail->isHTML(true);
        $mail->Subject = 'Thông báo: Mật khẩu đã được đặt lại thành công';

        $body  = "<div style='font-family: Arial, sans-serif; padding: 20px; background-color: #f4f4f4;'>";
        $body .= "<div style='max-width: 600px; margin: 0 auto; background: #fff; padding: 20px; border-radius: 8px;'>";
        $body .= "<h2 style='color: #27ae60;'>Đặt lại mật khẩu thành công</h2>";
        $body .= "<p>Xin chào <strong>{$safeName}</strong>,</p>";
        $body .= "<p>Mật khẩu tài khoản của bạn tại <strong>DreamBag</strong> vừa được thay đổi thành công qua chức năng Quên mật khẩu.</p>";
        $body .= "<p style='color: #e74c3c; font-weight:bold;'>Nếu không phải bạn thực hiện, vui lòng liên hệ ngay với chúng tôi.</p>";
        $body .= "<p>Trân trọng,<br>DreamBag Team</p>";
        $body .= "</div></div>";

        $mail->Body = $body;
        $mail->send();
    } catch (Exception $e) {}
}

if (isset($_GET['token']) && !empty($_GET['token'])) {
    $token = $_GET['token'];
    try {
        $conn = new PDO('mysql:host=localhost;dbname=shopkinhvatuithoitrangtp1', 'root', '');
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $sql  = "SELECT * FROM taikhoan WHERE Token = ? AND Token_Expire >= NOW()";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$token]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            if (isset($_POST['nutdatlaimatkhau'])) {
                $matkhau_moi     = $_POST['matkhau_moi']     ?? '';
                $matkhau_confirm = $_POST['matkhau_confirm'] ?? '';

                if (strlen($matkhau_moi) < 6) {
                    $loi = "Mật khẩu phải có ít nhất 6 ký tự.";
                } elseif ($matkhau_moi !== $matkhau_confirm) {
                    $loi = "Mật khẩu xác nhận không khớp.";
                } else {
                    $matkhau_md5 = md5($matkhau_moi);

                    $sql  = "UPDATE taikhoan SET MatKhau = ?, Token = NULL, Token_Expire = NULL WHERE Token = ?";
                    $stmt = $conn->prepare($sql);
                    $stmt->execute([$matkhau_md5, $token]);

                    $email    = $user['Email'] ?? '';
                    $username = $user['TenDangNhap'] ?? '';
                    $hoTen    = '';
                    if (!empty($user['MaTaiKhoan'])) {
                        $stmtKH = $conn->prepare("SELECT HoVaTen FROM khachhang WHERE MaTaiKhoan = ?");
                        $stmtKH->execute([$user['MaTaiKhoan']]);
                        $khInfo = $stmtKH->fetch(PDO::FETCH_ASSOC);
                        $hoTen = $khInfo['HoVaTen'] ?? '';
                    }
                    GuiEmailDatLaiMatKhau($email, $hoTen, $username);

                    $thanhcong = "Mật khẩu đã được cập nhật thành công!";
                }
            }
        } else {
            $loi = "Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.";
        }
    } catch (PDOException $e) {
        $loi = "Lỗi hệ thống. Vui lòng thử lại sau.";
    }
} else {
    $loi = "Thiếu mã xác thực (Token).";
}
?>

<?php include('includes/header_auth.php'); ?>

<div class="card shadow-sm border-0" style="width: 100%; max-width: 450px;">
    
    <div class="card-header bg-white text-center py-4 border-bottom-0">
        <h4 class="fw-bold text-uppercase mb-0 text-primary"><i class="bi bi-key-fill"></i> Đặt lại mật khẩu</h4>
        <p class="text-muted small mb-0 mt-1">Nhập mật khẩu mới cho tài khoản của bạn</p>
    </div>

    <div class="card-body p-4 pt-0">
        
        <?php if ($loi): ?>
            <div class="alert alert-danger d-flex align-items-center p-3" role="alert">
                <i class="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
                <div><?php echo $loi; ?></div>
            </div>
            <div class="text-center mt-3">
                <a href="index.php" class="btn btn-outline-secondary btn-sm">Quay về trang chủ</a>
            </div>
        
        <?php elseif ($thanhcong): ?>
            <div class="alert alert-success text-center p-4">
                <div class="mb-3"><i class="bi bi-check-circle-fill text-success" style="font-size: 3rem;"></i></div>
                <h5 class="alert-heading fw-bold">Thành công!</h5>
                <p class="mb-4"><?php echo $thanhcong; ?></p>
                <a href="dangnhap.php" class="btn btn-success fw-bold px-4 py-2 w-100">Đăng nhập ngay</a>
            </div>

        <?php else: ?>
            <form method="post" id="resetForm">
                
                <div class="mb-3">
                    <label class="form-label fw-medium small">Mật khẩu mới</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="matkhau_moi" name="matkhau_moi" required minlength="6" placeholder="Nhập mật khẩu mới">
                        <span class="input-group-text bg-white toggle-password" style="cursor:pointer" data-target="matkhau_moi"><i class="bi bi-eye-slash"></i></span>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-medium small">Xác nhận mật khẩu</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="matkhau_confirm" name="matkhau_confirm" required minlength="6" placeholder="Nhập lại mật khẩu mới">
                        <span class="input-group-text bg-white toggle-password" style="cursor:pointer" data-target="matkhau_confirm"><i class="bi bi-eye-slash"></i></span>
                    </div>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" name="nutdatlaimatkhau" class="btn btn-primary fw-bold py-2 shadow-sm">
                        Xác nhận thay đổi
                    </button>
                    <a href="dangnhap.php" class="btn btn-light text-muted btn-sm">Hủy bỏ</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php include('includes/footer_auth.php'); ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const toggles = document.querySelectorAll('.toggle-password');
    toggles.forEach(toggle => {
        toggle.addEventListener('click', function() {
            const targetId = this.getAttribute('data-target');
            const input = document.getElementById(targetId);
            const icon = this.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            } else {
                input.type = 'password';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            }
        });
    });

    const form = document.getElementById('resetForm');
    if (form) {
        form.addEventListener('submit', function (e) {
            const pass  = document.getElementById('matkhau_moi').value.trim();
            const pass2 = document.getElementById('matkhau_confirm').value.trim();

            if (pass.length < 6) {
                e.preventDefault();
                alert('Mật khẩu phải có ít nhất 6 ký tự.');
                return;
            }
            if (pass !== pass2) {
                e.preventDefault();
                alert('Mật khẩu xác nhận không khớp.');
            }
        });
    }
});
</script>
