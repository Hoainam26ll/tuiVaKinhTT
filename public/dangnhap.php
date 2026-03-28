<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/connect.php';

if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('getCartCount')) {
    function getCartCount(?PDO $pdo = null): int {
        if (!empty($_SESSION['user']['MaTaiKhoan']) && $pdo instanceof PDO) {
            $uid = (int)$_SESSION['user']['MaTaiKhoan'];
            $stmt = $pdo->prepare("SELECT MaGioHang FROM giohang WHERE MaTaiKhoan=? AND TrangThai='DangMo' LIMIT 1");
            $stmt->execute([$uid]);
            $id = $stmt->fetchColumn();
            if ($id) {
                $s = $pdo->prepare("SELECT COALESCE(SUM(SoLuong),0) FROM giohang_chitiet WHERE MaGioHang=?");
                $s->execute([$id]);
                return (int)$s->fetchColumn();
            }
            return 0;
        }
        $sum = 0;
        if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
            foreach ($_SESSION['cart'] as $q) {
                $sum += (int)$q;
            }
        }
        return $sum;
    }
}

if (!function_exists('getUserNotifications')) {
    function getUserNotifications(?PDO $pdo = null, ?int $userId = null): array {
        if (!$pdo instanceof PDO || !$userId) return [];
        $sql = "SELECT MaPhanHoi, Loai, ThamChieuID, NoiDung, TrangThaiGui, ThoiGian FROM phanhoi_thongbao WHERE MaTaiKhoan = ? ORDER BY ThoiGian DESC LIMIT 5";
        $st = $pdo->prepare($sql);
        $st->execute([$userId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

$__cartCount   = getCartCount($pdo);
$currentPage   = basename($_SERVER['PHP_SELF'] ?? '');
$user          = $_SESSION['user'] ?? null;
$userRole      = $user['PhanQuyen'] ?? null;
$userName      = $user['TenDangNhap'] ?? ($user['HoVaTen'] ?? 'Tài khoản');
$userId        = isset($user['MaTaiKhoan']) ? (int)$user['MaTaiKhoan'] : null;
$notifications = getUserNotifications($pdo, $userId);
$notiCount     = count($notifications);
$kw            = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';

$current_convo_id = $_SESSION['bot_conversation_id'] ?? null;
$message_history_json = "[]";
if ($current_convo_id && isset($pdo)) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM (SELECT Role, NoiDung, ThoiGian FROM chatbot_message WHERE MaConversation = ? ORDER BY ThoiGian DESC LIMIT 10) AS sub ORDER BY ThoiGian ASC");
        $stmt->execute([$current_convo_id]);
        $messages_from_db = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $botman_history = [];
        foreach ($messages_from_db as $msg) {
            $type = ($msg['Role'] === 'User') ? 'human' : 'bot';
            $botman_history[] = ['type' => $type, 'text' => $msg['NoiDung']];
        }
        $message_history_json = json_encode($botman_history, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        $message_history_json = "[]";
    }
}

if (isset($_SESSION['user'])) {
    if ($_SESSION['user']['PhanQuyen'] === 'QuanTriVien' || $_SESSION['user']['PhanQuyen'] === 'NhanVien') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$error = '';
$loginSuccess = false;
$redirectUrl  = '';
$successTitle = '';
$successHtml  = '';

if (isset($_GET['locked']) && $_GET['locked'] === '1') {
    $error = 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ Quản trị viên.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameRaw = trim((string)($_POST['username'] ?? ''));
    $passwordRaw = trim((string)($_POST['password'] ?? ''));

    if ($usernameRaw === '' || $passwordRaw === '') {
        $error = 'Vui lòng nhập đầy đủ Tên đăng nhập và Mật khẩu.';
    } else {
        $password = md5($passwordRaw);
        $sql = "SELECT tk.*, kh.MaKhachHang, kh.HoVaTen as TenKhachHang, nv.HoVaTen as TenNhanVien 
                FROM taikhoan tk 
                LEFT JOIN khachhang kh ON tk.MaTaiKhoan = kh.MaTaiKhoan 
                LEFT JOIN nhanvien nv ON tk.MaTaiKhoan = nv.MaTaiKhoan 
                WHERE tk.TenDangNhap = ? AND tk.MatKhau = ? LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$usernameRaw, $password]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $error = 'Tên đăng nhập hoặc mật khẩu không đúng!';
        } else {
            if ((string)$user['TrangThai'] === 'BiKhoa') {
                $error = 'Tài khoản của bạn đã bị khóa.';
            } else {
                $displayName = $user['TenDangNhap'];
                if (!empty($user['TenNhanVien'])) {
                    $displayName = $user['TenNhanVien'];
                } elseif (!empty($user['TenKhachHang'])) {
                    $displayName = $user['TenKhachHang'];
                }

                $_SESSION['user'] = [
                    'MaTaiKhoan'  => (int)$user['MaTaiKhoan'],
                    'TenDangNhap' => (string)$user['TenDangNhap'],
                    'PhanQuyen'   => (string)$user['PhanQuyen'],
                    'TrangThai'   => (string)$user['TrangThai'],
                    'HoVaTen'     => $displayName,
                    'MaKhachHang' => $user['MaKhachHang'] ?? null,
                ];

                if ($user['PhanQuyen'] === 'QuanTriVien' || $user['PhanQuyen'] === 'NhanVien') {
                    $redirectUrl  = 'admin/dashboard.php';
                    $successTitle = 'Hệ Thống Quản Trị';
                    $successHtml  = "Xin chào <b>" . htmlspecialchars($displayName) . "</b>,<br>Bạn đã đăng nhập vào hệ thống quản trị thành công.<br>Chúc bạn một ngày làm việc hiệu quả!";
                } else {
                    $redirectUrl  = 'index.php';
                    $successTitle = 'Đăng nhập thành công!';
                    $successHtml  = "Xin chào <b>" . htmlspecialchars($displayName) . "</b>,<br>Chào mừng bạn quay trở lại DreamBag.<br>Hãy khám phá các ưu đãi mới nhất và mua hàng ngay nào! 🛍️";
                }
                $loginSuccess = true;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đăng nhập - DreamBag</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">

    <style>
        body { font-family: 'Poppins', sans-serif; min-height: 100vh; display: flex; flex-direction: column; background: linear-gradient(135deg, #e3f2fd, #f8f9fa); }
        .login-wrapper { flex: 1; display: flex; align-items: center; justify-content: center; padding: 60px 15px; }
        .login-container { width: 100%; max-width: 420px; padding: 40px 30px; background: #ffffff; border-radius: 18px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12); position: relative; overflow: hidden; animation: fadeIn 0.6s ease; }
        .top-badge { position: absolute; right: 16px; top: 16px; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; }
        .login-header h2 { font-weight: 700; color: #333; margin-bottom: 5px; }
        .login-header .subtitle { font-size: 0.95rem; color: #6c757d; }
        .form-control:focus { box-shadow: 0 0 0 0.2rem rgba(13,110,253,0.18); border-color: #0d6efd; }
        .btn-toggle-password { cursor: pointer; background: white; border-left: none; }
        @keyframes fadeIn { from {opacity: 0; transform: translateY(12px);} to {opacity: 1; transform: translateY(0);} }
    </style>
</head>
<body>

<?php require_once __DIR__ . '/includes/header_auth.php'; ?>

<div class="login-wrapper">
    <div class="login-container">
        <span class="badge bg-success-subtle text-success border border-success-subtle top-badge rounded-pill">Chào mừng trở lại</span>
        <div class="login-header text-center mb-4">
            <h2>Đăng nhập</h2>
            <p class="subtitle">Truy cập vào tài khoản DreamBag của bạn</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2 d-flex align-items-center" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <div class="ms-2"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="dangnhap.php" autocomplete="off">
            <div class="mb-3">
                <label for="username" class="form-label fw-medium">Tên đăng nhập</label>
                <div class="input-group">
                    <span class="input-group-text bg-white text-secondary"><i class="bi bi-person"></i></span>
                    <input type="text" class="form-control" id="username" name="username" required placeholder="Nhập tên đăng nhập" value="<?= isset($usernameRaw) ? htmlspecialchars($usernameRaw) : '' ?>">
                </div>
            </div>
            <div class="mb-4">
                <div class="d-flex justify-content-between">
                    <label for="password" class="form-label fw-medium">Mật khẩu</label>
                    <a href="quenmatkhau.php" class="text-decoration-none small text-primary">Quên mật khẩu?</a>
                </div>
                <div class="input-group">
                    <span class="input-group-text bg-white text-secondary border-end-0"><i class="bi bi-lock"></i></span>
                    <input type="password" class="form-control border-start-0 border-end-0" id="password" name="password" required placeholder="Nhập mật khẩu">
                    <span class="input-group-text btn-toggle-password" id="togglePassword">
                        <i class="bi bi-eye-slash" id="eyeIcon"></i>
                    </span>
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold shadow-sm">
                <i class="bi bi-box-arrow-in-right me-1"></i> Đăng nhập
            </button>
        </form>

        <div class="mt-4 text-center border-top pt-3">
            <p class="text-secondary mb-0">
                Bạn chưa có tài khoản? <a href="dangky.php" class="text-decoration-none fw-semibold">Đăng ký ngay</a>
            </p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/FOOTER_auth.php'; ?>

<script>
    const togglePassword = document.querySelector('#togglePassword');
    const passwordInput = document.querySelector('#password');
    const icon = document.querySelector('#eyeIcon');
    if (togglePassword) {
        togglePassword.addEventListener('click', function () {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            if (type === 'text') {
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            } else {
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            }
        });
    }

    <?php if ($loginSuccess): ?>
        Swal.fire({
            icon: 'success',
            title: '<?php echo $successTitle; ?>',
            html: `<?php echo $successHtml; ?>`,
            showConfirmButton: false,
            timer: 2500,
            timerProgressBar: true
        }).then(() => {
            window.location.href = '<?php echo $redirectUrl; ?>';
        });
    <?php endif; ?>
</script>

</body>
</html>
