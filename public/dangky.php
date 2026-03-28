<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/connect.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');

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
$user          = $_SESSION['user'] ?? null;
$notifications = getUserNotifications($pdo, isset($user['MaTaiKhoan']) ? (int)$user['MaTaiKhoan'] : null);
$notiCount     = count($notifications);

$maxDate16 = date('Y-m-d', strtotime('-16 years'));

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

$error = '';
$success = '';
$registerSuccess = false;

function GuiEmailDangKyThanhCong(string $email, string $hoTen, string $username): void {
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
        $mail->setFrom('dreambagtuivakinhtt2025@gmail.com', 'DreamBag');
        $mail->addAddress($email, $hoTen);
        $mail->isHTML(true);
        $mail->Subject = 'Chào mừng bạn đến với DreamBag!';
        $dangnhapluon = "http://localhost/tuivakinhtt/dangnhap.php";
        $body  = "<div style='font-family: Arial, sans-serif; padding: 0; margin: 0; background-color: #f4f4f4;'>";
        $body .= "  <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>";
        $body .= "    <div style='background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05);'>";
        $body .= "      <div style='background: linear-gradient(90deg, #4f46e5, #6366f1); padding: 16px 24px;'>";
        $body .= "        <h2 style='margin: 0; color: #ffffff; font-size: 20px; font-weight: 600;'>Chào mừng bạn đến với hệ thống</h2>";
        $body .= "      </div>";
        $body .= "      <div style='padding: 24px 24px 16px 24px; color: #111827; font-size: 14px; line-height: 1.6;'>";
        $body .= "        <p style='margin-top: 0;'>Xin chào <strong>" . htmlspecialchars($hoTen) . "</strong>,</p>";
        $body .= "        <p>Chúc mừng bạn đã đăng ký tài khoản thành công 🎉</p>";
        $body .= "        <p>Thông tin đăng nhập của bạn:</p>";
        $body .= "        <div style='background-color: #f9fafb; border-radius: 6px; padding: 12px 16px; border: 1px solid #e5e7eb; margin-bottom: 16px;'>";
        $body .= "          <p style='margin: 0;'><strong>Tên đăng nhập: </strong>" . htmlspecialchars($username) . "</p>";
        $body .= "        </div>";
        $body .= "        <p>Vì lý do bảo mật, vui lòng không chia sẻ thông tin tài khoản với bất kỳ ai.</p>";
        $body .= "        <div style='text-align: center; margin: 24px 0 8px 0;'>";
        $body .= "          <a href='{$dangnhapluon}' ";
        $body .= "             style='display: inline-block; padding: 10px 20px; border-radius: 999px; background-color: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 14px;'>";
        $body .= "             Đăng nhập ngay";
        $body .= "          </a>";
        $body .= "        </div>";
        $body .= "        <p style='font-size: 12px; color: #6b7280; margin-top: 24px;'>Nếu bạn không thực hiện đăng ký này, vui lòng bỏ qua email.</p>";
        $body .= "      </div>";
        $body .= "      <div style='border-top: 1px solid #e5e7eb; padding: 12px 24px; text-align: center; font-size: 11px; color: #9ca3af;'>";
        $body .= "        © " . date('Y') . " Your Company. Mọi quyền được bảo lưu.";
        $body .= "      </div>";
        $body .= "    </div>";
        $body .= "  </div>";
        $body .= "</div>";
        $mail->Body = $body;
        $mail->send();
    } catch (Exception $e) {}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['TenDangNhap'] ?? '');
    $email = trim($_POST['Email'] ?? '');
    $password = trim($_POST['MatKhau'] ?? '');
    $confirmPassword = trim($_POST['XacNhanMatKhau'] ?? '');
    $hoTen = trim($_POST['HoVaTen'] ?? '');
    $ngaySinh = $_POST['NgaySinh'] ?? '';
    $gioiTinh = $_POST['GioiTinh'] ?? '';
    $sdt = trim($_POST['SDT'] ?? '');
    
    $tinh = trim($_POST['Tinh'] ?? '');
    $huyen = trim($_POST['Huyen'] ?? '');
    $xa = trim($_POST['Xa'] ?? '');
    $diaChiChiTiet = trim($_POST['DiaChiChiTiet'] ?? '');

    $parts = [];
    if ($diaChiChiTiet !== '') $parts[] = $diaChiChiTiet;
    if ($xa !== '') $parts[] = $xa;
    if ($huyen !== '') $parts[] = $huyen;
    if ($tinh !== '') $parts[] = $tinh;
    $diaChi = implode(', ', $parts);

    $anhDaiDien = null;
    if (isset($_FILES['AnhDaiDien']) && $_FILES['AnhDaiDien']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['AnhDaiDien']['tmp_name'];
        $fileName = $_FILES['AnhDaiDien']['name'];
        $fileExt = pathinfo($fileName, PATHINFO_EXTENSION);
        $allowedExts = ['jpg', 'jpeg', 'png', 'gif'];
        if (!in_array(strtolower($fileExt), $allowedExts, true)) {
            $error = "Chỉ chấp nhận ảnh JPG, JPEG, PNG, GIF!";
        } elseif ($_FILES['AnhDaiDien']['size'] > 2 * 1024 * 1024) {
            $error = "Dung lượng ảnh tối đa 2MB!";
        } else {
            $newFileName = uniqid('avatar_', true) . '.' . $fileExt;
            $uploadFolder = 'uploads/';
            if (!file_exists($uploadFolder)) mkdir($uploadFolder, 0777, true);
            if (move_uploaded_file($fileTmpPath, $uploadFolder . $newFileName)) {
                $anhDaiDien = $newFileName;
            } else {
                $error = "Tải ảnh thất bại!";
            }
        }
    }

    if ($error === '') {
        if ($username === '' || $email === '' || $password === '' || $hoTen === '' || $sdt === '' || $tinh === '') {
            $error = "Vui lòng điền đủ thông tin!";
        } elseif (!preg_match('/^[A-Za-z0-9_]{4,30}$/', $username)) {
            $error = "Tên đăng nhập không hợp lệ.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Email không hợp lệ.";
        } elseif (strlen($password) < 6) {
            $error = "Mật khẩu quá ngắn.";
        } elseif ($password !== $confirmPassword) {
            $error = "Mật khẩu không khớp.";
        } elseif ($password === $username) {
            $error = "Mật khẩu không được trùng tên đăng nhập.";
        } elseif (!preg_match('/^0[0-9]{9,10}$/', $sdt)) {
            $error = "SĐT không hợp lệ.";
        } else {
            $age = (int)date_diff(date_create($ngaySinh), date_create('today'))->y;
            if ($age < 16) $error = "Bạn phải từ 16 tuổi trở lên mới được đăng ký.";
        }
    }

    if ($error === '') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM taikhoan WHERE TenDangNhap = ? OR Email = ?");
        $stmt->execute([$username, $email]);
        if ((int)$stmt->fetchColumn() > 0) { 
            $error = "Tài khoản hoặc Email đã tồn tại!"; 
        } else {
            $stmtSDT = $pdo->prepare("SELECT COUNT(*) FROM khachhang WHERE SDT = ?");
            $stmtSDT->execute([$sdt]);
            if ((int)$stmtSDT->fetchColumn() > 0) {
                $error = "Số điện thoại này đã được sử dụng bởi một tài khoản khác!";
            } else {
                try {
                    $pdo->beginTransaction();

                    $hashedPassword = md5($password);
                    $stmt = $pdo->prepare("INSERT INTO taikhoan (TenDangNhap, MatKhau, Email, PhanQuyen, TrangThai) VALUES (?, ?, ?, 'KhachHang', 'HoatDong')");
                    $stmt->execute([$username, $hashedPassword, $email]);
                    $maTaiKhoan = $pdo->lastInsertId();

                    $stmt = $pdo->prepare("INSERT INTO khachhang (MaTaiKhoan, AnhDaiDien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$maTaiKhoan, $anhDaiDien, $hoTen, $ngaySinh, $gioiTinh, $sdt, $email, $diaChi]);

                    $pdo->commit();

                    GuiEmailDangKyThanhCong($email, $hoTen, $username);
                    $_POST = [];
                    $registerSuccess = true; 
                } catch (Exception $e) {
                    $pdo->rollBack();
                    
                    $msg = $e->getMessage();
                    
                    if (strpos($msg, '16 tuổi') !== false) {
                        $error = "Lỗi: Khách hàng phải từ 16 tuổi trở lên (Ràng buộc hệ thống).";
                    } elseif (strpos($msg, 'Duplicate entry') !== false && strpos($msg, 'SDT') !== false) {
                        $error = "Số điện thoại đã tồn tại trên hệ thống.";
                    } elseif (strpos($msg, 'Duplicate entry') !== false) {
                        $error = "Thông tin đăng ký (Tên đăng nhập hoặc Email) đã tồn tại.";
                    } else {
                        $error = "Lỗi hệ thống: " . $msg;
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đăng ký tài khoản - DreamBag</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; min-height: 100vh; background: linear-gradient(135deg, #e3f2fd, #f8f9fa); display: flex; flex-direction: column; }
        .register-wrapper { flex: 1; display: flex; align-items: center; justify-content: center; padding: 40px 15px; }
        .register-container { width: 100%; max-width: 800px; padding: 40px; background: #ffffff; border-radius: 18px; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.1); position: relative; animation: fadeIn 0.6s ease; }
        .register-header h2 { font-weight: 700; color: #333; margin-bottom: 5px; }
        .register-header .subtitle { font-size: 0.9rem; color: #6c757d; }
        .form-control:focus, .form-select:focus { box-shadow: 0 0 0 0.2rem rgba(13,110,253,0.18); border-color: #0d6efd; }
        .top-badge { position: absolute; right: 16px; top: 16px; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; }
        
        #avatarPreview { 
            width: 120px; 
            height: 120px; 
            border-radius: 10px; 
            object-fit: cover; 
            border: 2px solid #dee2e6; 
            display: none; 
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        @keyframes fadeIn { from {opacity: 0; transform: translateY(12px);} to {opacity: 1; transform: translateY(0);} }
    </style>
</head>
<body>

<?php require_once __DIR__ . '/includes/header_auth.php'; ?>

<div class="register-wrapper">
    <div class="register-container">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle top-badge rounded-pill">
            Thành viên mới
        </span>
        
        <div class="register-header text-center mb-4">
            <h2>Đăng ký tài khoản khách hàng</h2>
            <p class="subtitle">Tham gia DreamBag để nhận ưu đãi độc quyền và trải nghiệm mua sắm tốt hơn</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2">
                <strong>Lỗi:</strong> <?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="dangky.php" enctype="multipart/form-data" id="registerForm">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-medium">Tên đăng nhập <span class="text-danger">*</span></label>
                    <input type="text" name="TenDangNhap" class="form-control" required
                           value="<?= htmlspecialchars($_POST['TenDangNhap'] ?? '') ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-medium">Email <span class="text-danger">*</span></label>
                    <input type="email" name="Email" class="form-control" required
                           value="<?= htmlspecialchars($_POST['Email'] ?? '') ?>">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-medium">Họ và tên <span class="text-danger">*</span></label>
                    <input type="text" name="HoVaTen" class="form-control" required
                           value="<?= htmlspecialchars($_POST['HoVaTen'] ?? '') ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-medium">Số điện thoại <span class="text-danger">*</span></label>
                    <input type="text" name="SDT" class="form-control" required
                           value="<?= htmlspecialchars($_POST['SDT'] ?? '') ?>">
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-medium">Ngày sinh <span class="text-danger">*</span></label>
                    <input type="date" name="NgaySinh" class="form-control" required
                           max="<?= $maxDate16 ?>"
                           oninvalid="this.setCustomValidity('Bạn phải đủ 16 tuổi mới được đăng ký')"
                           oninput="this.setCustomValidity('')"
                           value="<?= htmlspecialchars($_POST['NgaySinh'] ?? '') ?>">
                    <div class="form-text text-muted small">Yêu cầu từ 16 tuổi trở lên.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-medium">Giới tính <span class="text-danger">*</span></label>
                    <select name="GioiTinh" class="form-select" required>
                        <option value="">Chọn...</option>
                        <option value="Nam" <?= (($_POST['GioiTinh'] ?? '') === 'Nam') ? 'selected' : '' ?>>Nam</option>
                        <option value="Nu"  <?= (($_POST['GioiTinh'] ?? '') === 'Nu')  ? 'selected' : '' ?>>Nữ</option>
                        <option value="Khac" <?= (($_POST['GioiTinh'] ?? '') === 'Khac') ? 'selected' : '' ?>>Khác</option>
                    </select>
                </div>
            </div>

            <hr class="my-3 text-muted">
            <h6 class="fw-bold text-secondary mb-3">Địa chỉ liên hệ</h6>
            
            <div class="row mb-3">
                <div class="col-md-4 mb-2">
                    <label class="form-label small text-muted">Tỉnh/Thành phố</label>
                    <select name="Tinh" id="Tinh" class="form-select" required><option value="">-- Chọn --</option></select>
                </div>
                <div class="col-md-4 mb-2">
                    <label class="form-label small text-muted">Quận/Huyện</label>
                    <select name="Huyen" id="Huyen" class="form-select" required><option value="">-- Chọn --</option></select>
                </div>
                <div class="col-md-4 mb-2">
                    <label class="form-label small text-muted">Phường/Xã</label>
                    <select name="Xa" id="Xa" class="form-select" required><option value="">-- Chọn --</option></select>
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label small text-muted">Địa chỉ chi tiết (Số nhà, tên đường)</label>
                <input type="text" name="DiaChiChiTiet" id="DiaChiChiTiet" class="form-control" placeholder="Ví dụ: Số 10, Đường ABC..." required
                       value="<?= htmlspecialchars($_POST['DiaChiChiTiet'] ?? '') ?>">
            </div>

            <div class="mb-4 p-3 bg-light rounded border border-secondary-subtle">
                <label class="form-label fw-bold text-primary mb-1"><i class="bi bi-geo-alt-fill"></i> Địa chỉ giao hàng đầy đủ:</label>
                <input type="text" id="PreviewDiaChi" class="form-control-plaintext text-dark fw-medium ps-2" readonly placeholder="Địa chỉ đầy đủ sẽ hiển thị ở đây..." value="">
            </div>

            <hr class="my-3 text-muted">

            <div class="mb-3">
                <label class="form-label fw-medium">Ảnh đại diện (Tùy chọn)</label>
                <div class="d-flex align-items-center gap-3">
                    <div style="flex-grow: 1;">
                        <input type="file" name="AnhDaiDien" id="AnhDaiDien" class="form-control" accept="image/*">
                        <div class="form-text">Định dạng: JPG, PNG, GIF. Tối đa 2MB.</div>
                    </div>
                    <img id="avatarPreview" alt="Xem trước ảnh">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-medium">Mật khẩu <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="password" name="MatKhau" id="MatKhau" class="form-control" required minlength="6">
                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="#MatKhau">
                            <i class="bi bi-eye-slash"></i>
                        </button>
                    </div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-medium">Nhập lại mật khẩu <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="password" name="XacNhanMatKhau" id="XacNhanMatKhau" class="form-control" required minlength="6">
                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="#XacNhanMatKhau">
                            <i class="bi bi-eye-slash"></i>
                        </button>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-3 fw-bold shadow-sm mt-3 text-uppercase">
                <i class="bi bi-person-plus-fill me-2"></i> Đăng Ký Tài Khoản
            </button>
        </form>

        <p class="mt-4 text-center mb-0 text-secondary">
            Đã có tài khoản? <a href="dangnhap.php" class="text-decoration-none fw-semibold">Đăng nhập ngay</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer_auth.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tinhSelect = document.getElementById('Tinh');
    const huyenSelect = document.getElementById('Huyen');
    const xaSelect = document.getElementById('Xa');
    const diaChiChiTietInput = document.getElementById('DiaChiChiTiet');
    const previewDiaChi = document.getElementById('PreviewDiaChi');

    const oldTinh = <?= json_encode($_POST['Tinh'] ?? ''); ?>;
    const oldHuyen = <?= json_encode($_POST['Huyen'] ?? ''); ?>;
    const oldXa = <?= json_encode($_POST['Xa'] ?? ''); ?>;

    function updateAddressPreview() {
        const specific = diaChiChiTietInput.value.trim();
        const xa = xaSelect.options[xaSelect.selectedIndex]?.text || '';
        const huyen = huyenSelect.options[huyenSelect.selectedIndex]?.text || '';
        const tinh = tinhSelect.options[tinhSelect.selectedIndex]?.text || '';
        
        const cleanText = (t) => (t && !t.includes('--') && !t.includes('TP') && !t.includes('Huyện') && !t.includes('Xã')) ? t : t;
        
        let parts = [];
        if(specific) parts.push(specific);
        if(xa && !xa.includes('--')) parts.push(xa);
        if(huyen && !huyen.includes('--')) parts.push(huyen);
        if(tinh && !tinh.includes('--')) parts.push(tinh);

        previewDiaChi.value = parts.length > 0 ? parts.join(', ') : '';
    }

    [tinhSelect, huyenSelect, xaSelect].forEach(el => el.addEventListener('change', updateAddressPreview));
    diaChiChiTietInput.addEventListener('input', updateAddressPreview);

    fetch('https://provinces.open-api.vn/api/p/')
        .then(res => res.json())
        .then(data => {
            let html = '<option value="">-- Chọn Tỉnh/TP --</option>';
            data.forEach(t => {
                const selected = (t.name === oldTinh) ? 'selected' : '';
                html += `<option value="${t.name}" data-code="${t.code}" ${selected}>${t.name}</option>`;
            });
            tinhSelect.innerHTML = html;
            if(oldTinh) loadHuyenByTinh();
        });

    tinhSelect.addEventListener('change', () => loadHuyenByTinh(true));

    function loadHuyenByTinh(reset = false) {
        const tCode = tinhSelect.selectedOptions[0].getAttribute('data-code');
        if(!tCode) {
            huyenSelect.innerHTML = '<option value="">-- Chọn Quận/Huyện --</option>';
            xaSelect.innerHTML = '<option value="">-- Chọn Phường/Xã --</option>';
            updateAddressPreview();
            return;
        }
        fetch(`https://provinces.open-api.vn/api/p/${tCode}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Chọn Quận/Huyện --</option>';
                data.districts.forEach(d => {
                    const selected = (!reset && d.name === oldHuyen) ? 'selected' : '';
                    html += `<option value="${d.name}" data-code="${d.code}" ${selected}>${d.name}</option>`;
                });
                huyenSelect.innerHTML = html;
                xaSelect.innerHTML = '<option value="">-- Chọn Phường/Xã --</option>';
                if(!reset && oldHuyen) loadXaByHuyen();
                updateAddressPreview();
            });
    }

    huyenSelect.addEventListener('change', () => loadXaByHuyen(true));

    function loadXaByHuyen(reset = false) {
        const hCode = huyenSelect.selectedOptions[0].getAttribute('data-code');
        if(!hCode) {
            xaSelect.innerHTML = '<option value="">-- Chọn Phường/Xã --</option>';
            updateAddressPreview();
            return;
        }
        fetch(`https://provinces.open-api.vn/api/d/${hCode}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Chọn Phường/Xã --</option>';
                data.wards.forEach(w => {
                    const selected = (!reset && w.name === oldXa) ? 'selected' : '';
                    html += `<option value="${w.name}" ${selected}>${w.name}</option>`;
                });
                xaSelect.innerHTML = html;
                updateAddressPreview();
            });
    }
});

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.toggle-password').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetSelector = this.getAttribute('data-target');
            const input = document.querySelector(targetSelector);
            const icon = this.querySelector('i');
            if (!input) return;
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('bi-eye-slash', 'bi-eye');
            } else {
                input.type = 'password';
                icon.classList.replace('bi-eye', 'bi-eye-slash');
            }
        });
    });
});

const avatarInput = document.getElementById('AnhDaiDien');
const avatarPreview = document.getElementById('avatarPreview');
if (avatarInput && avatarPreview) {
    avatarInput.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                avatarPreview.src = e.target.result;
                avatarPreview.style.display = 'block';
            }
            reader.readAsDataURL(file);
        } else {
            avatarPreview.style.display = 'none';
            avatarPreview.src = '';
        }
    });
}

<?php if ($registerSuccess): ?>
Swal.fire({
    title: 'Đăng ký thành công! 🎉',
    html: 'Chào mừng bạn đến với <b>DreamBag</b>.<br>Vui lòng kiểm tra email của bạn để xem thông tin chi tiết.',
    icon: 'success',
    confirmButtonText: 'Đăng nhập ngay',
    confirmButtonColor: '#0d6efd',
    allowOutsideClick: false,
    timer: 3000,
    timerProgressBar: true
}).then((result) => {
    window.location.href = 'dangnhap.php';
});
<?php endif; ?>
</script>

</body>
</html>
