<?php
session_start();
require_once 'connect.php';

$success = $error = '';
$hoten = $email = $sdt = $chude = $noidung = '';

$isLoggedIn = !empty($_SESSION['user']);
$currentName = $currentEmail = $currentPhone = '';
$accountLabel = '';

if ($isLoggedIn && isset($_SESSION['user']['MaTaiKhoan']) && $pdo instanceof PDO) {
    $maTK = (int)$_SESSION['user']['MaTaiKhoan'];

    try {
        $st = $pdo->prepare("
            SELECT HoVaTen, Email, SDT 
            FROM khachhang 
            WHERE MaTaiKhoan = ? 
            LIMIT 1
        ");
        $st->execute([$maTK]);
        if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $currentName   = $row['HoVaTen'] ?? '';
            $currentEmail  = $row['Email'] ?? '';
            $currentPhone  = $row['SDT'] ?? '';
        }
    } catch (Throwable $e) {
    }

    $username = $_SESSION['user']['TenDangNhap'] ?? '';
    if ($currentName) {
        $accountLabel = $currentName . ($username ? " ({$username})" : '');
    } elseif ($username) {
        $accountLabel = $username;
    } else {
        $accountLabel = 'tài khoản đã đăng nhập';
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $isLoggedIn) {
    if ($currentName   !== '') $hoten = $currentName;
    if ($currentEmail  !== '') $email = $currentEmail;
    if ($currentPhone  !== '') $sdt   = $currentPhone;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hoten   = trim($_POST['HoTen'] ?? '');
    $email   = trim($_POST['Email'] ?? '');
    $sdt     = trim($_POST['SoDienThoai'] ?? '');
    $chude   = trim($_POST['ChuDe'] ?? '');
    $noidung = trim($_POST['NoiDung'] ?? '');

    if ($hoten === '' || $email === '' || $noidung === '') {
        $error = "Vui lòng nhập đầy đủ Họ tên, Email và Nội dung!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email không hợp lệ. Vui lòng kiểm tra lại!";
    } elseif ($sdt !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $sdt)) {
        $error = "Số điện thoại không hợp lệ. Vui lòng chỉ nhập số và ký tự + -.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO lienhe (HoTen, Email, SoDienThoai, ChuDe, NoiDung)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$hoten, $email, $sdt, $chude, $noidung]);

            $success = "Gửi liên hệ thành công! DreamBag sẽ phản hồi trong thời gian sớm nhất.";

            $hoten = $email = $sdt = $chude = $noidung = '';
        } catch (Throwable $e) {
            $error = "Đã xảy ra lỗi hệ thống, vui lòng thử lại sau.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Liên hệ & Hỗ trợ - DreamBag</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        body {
            background-color: #f5f6fa;
        }
        .page-hero {
            background: linear-gradient(120deg, #f5f9ff, #ffffff);
            border-bottom: 1px solid #e9edf5;
        }
        .page-hero h2 {
            font-weight: 600;
            margin-bottom: .75rem;
        }
        .page-hero p.lead {
            color: #555;
            max-width: 820px;
            margin: 0 auto;
        }
        .form-section {
            background-color: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        }
        .map-container iframe {
            width: 100%;
            height: 320px;
            border: none;
            border-radius: 12px;
        }
        .info-icon {
            color: #0d6efd;
            margin-right: 8px;
        }
        .small-note {
            font-size: 0.85rem;
            color: #6c757d;
        }
        .badge-soft {
            background-color: #eef2ff;
            color: #3b5bdb;
            font-size: .8rem;
            padding: .35rem .6rem;
            border-radius: 999px;
        }
    </style>
</head>
<body>

<?php include('includes/header.php'); ?>

<section class="page-hero py-4">
    <div class="container text-center">
        <span class="badge-soft mb-2 d-inline-flex align-items-center gap-1">
            <i class="bi bi-headset"></i> Trung tâm hỗ trợ DreamBag
        </span>
        <h2>Liên hệ & Hỗ trợ khách hàng</h2>
        <p class="lead">
            Nếu bạn cần tư vấn sản phẩm, hỗ trợ đơn hàng, bảo hành – đổi trả hoặc góp ý cho DreamBag,
            hãy để lại thông tin bên dưới. Đội ngũ chăm sóc khách hàng sẽ liên hệ lại trong thời gian sớm nhất.
        </p>

        <?php if ($isLoggedIn): ?>
            <p class="small-note mt-3 text-success">
                <i class="bi bi-person-check-fill me-1"></i>
                Bạn đang đăng nhập với tài khoản
                <strong>
                    <?php echo htmlspecialchars($accountLabel, ENT_QUOTES, 'UTF-8'); ?>
                </strong>.
                Yêu cầu hỗ trợ sẽ được ghi nhận dưới hồ sơ khách hàng của bạn để tiện
                <strong>tra cứu đơn hàng, bảo hành, đổi trả và lịch sử liên hệ</strong>.
            </p>
        <?php else: ?>
            <p class="small-note mt-3 text-muted">
                <i class="bi bi-person-exclamation me-1"></i>
                Bạn đang ở chế độ <strong>khách vãng lai (chưa đăng nhập)</strong>.
                Bạn vẫn có thể gửi form bình thường, tuy nhiên DreamBag khuyến khích
                <a href="dangnhap.php">đăng nhập</a> hoặc <a href="dangky.php">tạo tài khoản</a>
                để dễ dàng <strong>theo dõi trạng thái xử lý liên hệ, bảo hành và đổi trả</strong>
                qua mục Thông báo / Lịch sử hỗ trợ trong tài khoản.
            </p>
        <?php endif; ?>
    </div>
</section>

<div class="container py-5">
    <div class="row g-4">
        <div class="col-md-5">
            <h3 class="mb-3">Thông tin liên hệ</h3>
            <p><i class="bi bi-geo-alt-fill info-icon"></i>1/115 Đường Máng Nước, An Đồng, An Dương, Hải Phòng</p>
            <p><i class="bi bi-envelope-fill info-icon"></i>tptecserco.ltd@gmail.com</p>
            <p><i class="bi bi-telephone-fill info-icon"></i>0989 567 499 &nbsp;|&nbsp; 02253 593 816</p>
            <p><i class="bi bi-facebook info-icon"></i>Fanpage: DREAM BAG (dự kiến)</p>
            <p><i class="bi bi-clock-fill info-icon"></i>Thời gian làm việc: 08:00 – 17:00 (Thứ 2 – Thứ 7)</p>

            <p class="small-note mt-3">
                • Các yêu cầu liên quan đến <strong>Bảo hành</strong>, <strong>Đổi trả/Hoàn tiền</strong> vui lòng chọn đúng
                chủ đề ở form bên cạnh để hệ thống phân loại và xử lý nhanh hơn.<br>
                • Ngoài giờ làm việc, bạn vẫn có thể gửi form – yêu cầu sẽ được ghi nhận và xử lý trong ngày làm việc tiếp theo.
            </p>

            <div class="map-container mt-4">
                <iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3724.0030620647194!2d106.64390261485997!3d20.991656094193557!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x3135acb8ecf1b8f1%3A0x4886dc0e0f28a073!2zMTE1IMSQxrDhu51uZyBNw6FuZyBOxrDhu6ljLCBBbiDEkMO0bmcsIEFuIMSQxrDGoW5nLCBI4bqjaSBD4buZY2g!5e0!3m2!1svi!2s!4v1711244213133!5m2!1svi!2s"
                        allowfullscreen="" loading="lazy"></iframe>
            </div>
        </div>

        <div class="col-md-7">
            <div class="form-section">
                <h3 class="mb-3">Gửi yêu cầu hỗ trợ</h3>
                <p class="small-note mb-3">
                    Vui lòng điền đầy đủ thông tin có dấu <span class="text-danger">*</span>.
                    DreamBag sẽ liên hệ lại qua email hoặc điện thoại của bạn.
                    <?php if ($isLoggedIn): ?>
                        <br>- Một số thông tin có thể đã được tự động điền từ hồ sơ khách hàng, bạn có thể chỉnh sửa nếu cần.
                    <?php else: ?>
                        <br>- Nếu bạn có tài khoản, hãy <a href="dangnhap.php">đăng nhập</a> để hệ thống
                        tự động liên kết yêu cầu này với lịch sử mua hàng của bạn.
                    <?php endif; ?>
                </p>

                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php elseif ($error): ?>
                    <div class="alert alert-danger">
                        <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" novalidate>
                    <div class="mb-3">
                        <label for="HoTen" class="form-label">Họ và tên <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            id="HoTen"
                            name="HoTen"
                            class="form-control"
                            value="<?php echo htmlspecialchars($hoten, ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="mb-3">
                        <label for="Email" class="form-label">Email <span class="text-danger">*</span></label>
                        <input
                            type="email"
                            id="Email"
                            name="Email"
                            class="form-control"
                            value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="mb-3">
                        <label for="SoDienThoai" class="form-label">Số điện thoại</label>
                        <input
                            type="text"
                            id="SoDienThoai"
                            name="SoDienThoai"
                            class="form-control"
                            placeholder="Ví dụ: 09xx xxx xxx"
                            value="<?php echo htmlspecialchars($sdt, ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    </div>

                    <div class="mb-3">
                        <label for="ChuDe" class="form-label">Chủ đề</label>
                        <select id="ChuDe" name="ChuDe" class="form-select">
                            <option value="" <?php echo $chude === '' ? 'selected' : ''; ?>>-- Chọn chủ đề phù hợp --</option>
                            <option value="Tu van san pham" <?php echo $chude === 'Tu van san pham' ? 'selected' : ''; ?>>
                                Tư vấn sản phẩm
                            </option>
                            <option value="Ho tro don hang" <?php echo $chude === 'Ho tro don hang' ? 'selected' : ''; ?>>
                                Hỗ trợ đơn hàng / thanh toán
                            </option>
                            <option value="Bao hanh" <?php echo $chude === 'Bao hanh' ? 'selected' : ''; ?>>
                                Bảo hành sản phẩm
                            </option>
                            <option value="Doi tra hoan tien" <?php echo $chude === 'Doi tra hoan tien' ? 'selected' : ''; ?>>
                                Đổi trả / Hoàn tiền
                            </option>
                            <option value="Khieu nai gop y" <?php echo $chude === 'Khieu nai gop y' ? 'selected' : ''; ?>>
                                Khiếu nại & Góp ý dịch vụ
                            </option>
                            <option value="Hop tac nha cung cap" <?php echo $chude === 'Hop tac nha cung cap' ? 'selected' : ''; ?>>
                                Hợp tác / Nhà cung cấp
                            </option>
                            <option value="Khac" <?php echo $chude === 'Khac' ? 'selected' : ''; ?>>
                                Khác
                            </option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="NoiDung" class="form-label">Nội dung chi tiết <span class="text-danger">*</span></label>
                        <textarea
                            id="NoiDung"
                            name="NoiDung"
                            class="form-control"
                            rows="5"
                            required
                        ><?php echo htmlspecialchars($noidung, ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-send me-1"></i>Gửi yêu cầu
                    </button>

                    <p class="small-note mt-3 mb-0">
                        Bằng việc gửi form, bạn đồng ý để DreamBag liên hệ lại qua email/điện thoại và lưu trữ thông tin
                        nhằm phục vụ công tác chăm sóc khách hàng, bảo hành – đổi trả theo chính sách đã công bố.
                        <?php if ($isLoggedIn): ?>
                            <br>Yêu cầu này có thể được liên kết với lịch sử đơn hàng của bạn để đội ngũ CSKH
                            dễ dàng tra cứu và gửi <strong>thông báo phản hồi</strong> trong tài khoản.
                        <?php else: ?>
                            <br>Nếu sau này bạn tạo tài khoản với cùng địa chỉ email, DreamBag có thể đối chiếu
                            các yêu cầu liên hệ trước đó để hỗ trợ bạn tốt hơn.
                        <?php endif; ?>
                    </p>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include('includes/footer.php'); ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
