<?php
session_start();
include('connect.php');

if (!isset($_SESSION['user'])) {
    header("Location: dangnhap.php");
    exit();
}

$error   = '';
$success = '';

$usernameDisplay = $_SESSION['user']['TenDangNhap'] ?? 'Không xác định';

function GuiEmailDoiMatKhau(string $email, string $hoTen, string $username): void
{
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

        $mail->setFrom('dreambagtuivakinhtt2025@gmail.com', 'DreamBag Security');
        $mail->addAddress($email, $hoTen ?: $username);
        $mail->isHTML(true);
        $mail->Subject = 'Thông báo thay đổi mật khẩu - DreamBag';

        $safeName = htmlspecialchars($hoTen ?: $username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body  = "<div style='font-family: Arial, sans-serif; padding: 0; margin: 0; background-color: #f4f4f4;'>";
        $body .= "  <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>";
        $body .= "    <div style='background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05);'>";
        $body .= "      <div style='background: linear-gradient(90deg, #e11d48, #fb7185); padding: 16px 24px;'>";
        $body .= "        <h2 style='margin: 0; color: #ffffff; font-size: 20px; font-weight: 600;'>Mật khẩu đã được thay đổi</h2>";
        $body .= "      </div>";
        $body .= "      <div style='padding: 24px; color: #111827; font-size: 14px; line-height: 1.6;'>";
        $body .= "        <p style='margin-top: 0;'>Xin chào <strong>" . htmlspecialchars($safeName, ENT_QUOTES, 'UTF-8') . "</strong>,</p>";
        $body .= "        <p>Mật khẩu tài khoản của bạn tại <strong>DreamBag</strong> vừa được thay đổi thành công.</p>";
        $body .= "        <div style='background-color: #fff7ed; border: 1px solid #fed7aa; border-radius: 6px; padding: 12px 16px; margin: 16px 0;'>";
        $body .= "          <p style='margin: 0; font-size: 13px;'><strong>Lưu ý bảo mật:</strong></p>";
        $body .= "          <ul style='margin: 8px 0 0 18px; padding: 0; font-size: 13px;'>";
        $body .= "            <li>Không chia sẻ mật khẩu với bất kỳ ai.</li>";
        $body .= "            <li>Sử dụng mật khẩu mạnh, khó đoán và khác với các dịch vụ khác.</li>";
        $body .= "          </ul>";
        $body .= "        </div>";
        $body .= "        <p style='font-size: 13px;'>Nếu bạn <strong>không thực hiện</strong> yêu cầu đổi mật khẩu này, hãy:</p>";
        $body .= "        <ol style='margin: 8px 0 0 18px; padding: 0; font-size: 13px;'>";
        $body .= "          <li>Đổi mật khẩu lại ngay lập tức.</li>";
        $body .= "          <li>Liên hệ với đội ngũ hỗ trợ của <strong>DreamBag</strong>.</li>";
        $body .= "        </ol>";
        $body .= "        <p style='margin-top: 20px;'>Trân trọng,<br><strong>DreamBag Team</strong></p>";
        $body .= "      </div>";
        $body .= "      <div style='border-top: 1px solid #e5e7eb; padding: 12px 24px; text-align: center; font-size: 11px; color: #9ca3af;'>";
        $body .= "        Đây là email tự động, vui lòng không trả lời. © " . date('Y') . " DreamBag.";
        $body .= "      </div></div></div></div>";
        $mail->Body = $body;
        $mail->send();
    } catch (Exception $e) {}
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $current_password = trim($_POST['current_password'] ?? '');
    $new_password     = trim($_POST['new_password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    $user_id          = $_SESSION['user']['MaTaiKhoan'] ?? 0;

    if ($current_password === '' || $new_password === '' || $confirm_password === '') {
        $error = "Vui lòng nhập đầy đủ thông tin.";
    } elseif (strlen($new_password) < 6) {
        $error = "Mật khẩu mới phải có ít nhất 6 ký tự.";
    } elseif ($new_password === $current_password) {
        $error = "Mật khẩu mới không được trùng với mật khẩu cũ.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Xác nhận mật khẩu không khớp.";
    } else {
        $stmt = $pdo->prepare("SELECT MatKhau FROM taikhoan WHERE MaTaiKhoan = ?");
        $stmt->execute([$user_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || md5($current_password) !== $row['MatKhau']) {
            $error = "Mật khẩu hiện tại không đúng.";
        } else {
            $stmt = $pdo->prepare("UPDATE taikhoan SET MatKhau = ? WHERE MaTaiKhoan = ?");
            $stmt->execute([md5($new_password), $user_id]);

            $email = $_SESSION['user']['Email'] ?? '';
            $hoTen = '';
            if ($email === '') {
                $stmtInfo = $pdo->prepare("SELECT tk.Email, kh.HoVaTen FROM taikhoan tk LEFT JOIN khachhang kh ON kh.MaTaiKhoan = tk.MaTaiKhoan WHERE tk.MaTaiKhoan = ?");
                $stmtInfo->execute([$user_id]);
                $info = $stmtInfo->fetch(PDO::FETCH_ASSOC);
                $email = $info['Email'] ?? '';
                $hoTen = $info['HoVaTen'] ?? '';
            }
            if ($email !== '') GuiEmailDoiMatKhau($email, $hoTen, $_SESSION['user']['TenDangNhap'] ?? '');

            $success = "Đổi mật khẩu thành công!";
        }
    }
}
?>

<?php include('includes/header_auth.php'); ?>

<div class="card shadow-sm border-0" style="width: 100%; max-width: 450px;">
    
    <div class="pt-3 px-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb justify-content-center mb-0 small">
                <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Trang chủ</a></li>
                <li class="breadcrumb-item"><a href="thongtinnguoidung.php" class="text-decoration-none text-muted">Tài khoản</a></li>
                <li class="breadcrumb-item active" aria-current="page">Đổi mật khẩu</li>
            </ol>
        </nav>
    </div>

    <div class="card-header bg-white text-center py-3 border-bottom-0">
        <h4 class="fw-bold text-uppercase mb-0 text-primary"><i class="bi bi-shield-lock-fill"></i> Đổi mật khẩu</h4>
        <p class="text-muted small mb-0 mt-1">Bảo vệ tài khoản của bạn</p>
    </div>

    <div class="card-body p-4 pt-0">
        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center p-2 small" role="alert">
                <i class="bi bi-exclamation-circle-fill me-2"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success d-flex align-items-center p-2 small" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" id="changePassForm">
            
            <div class="mb-3">
                <label class="form-label fw-medium small text-muted">Tài khoản đang thao tác</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-primary"><i class="bi bi-person-fill"></i></span>
                    <input type="text" class="form-control bg-light border-start-0 fw-bold text-dark" 
                           value="<?php echo htmlspecialchars($usernameDisplay); ?>" readonly disabled>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-medium small">Mật khẩu hiện tại</label>
                <div class="input-group">
                    <input type="password" class="form-control" name="current_password" id="current_password" required placeholder="Nhập mật khẩu cũ">
                    <span class="input-group-text bg-white toggle-password" style="cursor:pointer" data-target="current_password"><i class="bi bi-eye-slash"></i></span>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-medium small">Mật khẩu mới</label>
                <div class="input-group">
                    <input type="password" class="form-control" name="new_password" id="new_password" required minlength="6" placeholder="Nhập mật khẩu mới">
                    <span class="input-group-text bg-white toggle-password" style="cursor:pointer" data-target="new_password"><i class="bi bi-eye-slash"></i></span>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-medium small">Xác nhận mật khẩu mới</label>
                <div class="input-group">
                    <input type="password" class="form-control" name="confirm_password" id="confirm_password" required minlength="6" placeholder="Nhập lại mật khẩu mới">
                    <span class="input-group-text bg-white toggle-password" style="cursor:pointer" data-target="confirm_password"><i class="bi bi-eye-slash"></i></span>
                </div>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary fw-bold py-2 shadow-sm">Xác nhận thay đổi</button>
                <a href="thongtinnguoidung.php" class="btn btn-light text-muted btn-sm">Quay lại thông tin</a>
            </div>
        </form>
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
});
</script>
