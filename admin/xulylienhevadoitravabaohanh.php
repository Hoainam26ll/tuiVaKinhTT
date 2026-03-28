<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Ho_Chi_Minh');


require_once __DIR__ . '/../connect.php';  // tạo $pdo
require_once __DIR__ . '/mail_helper.php'; // hàm guiEmailThongBao()

$loi = '';
$thanhcong = '';

// 
// XỬ LÝ FORM
// 
$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // 1) LIÊN HỆ: /admin/xulylienhevadoitravabaohanh.php?action=contact
        if ($action === 'contact') {
            $hoten   = trim($_POST['hoten'] ?? '');
            $email   = trim($_POST['email'] ?? '');
            $sdt     = trim($_POST['sdt'] ?? '');
            $chude   = trim($_POST['chude'] ?? '');
            $noidung = trim($_POST['noidung'] ?? '');

            if ($hoten === '' || $email === '' || $noidung === '') {
                $loi = "Vui lòng nhập đầy đủ Họ tên, Email và Nội dung liên hệ.";
            } else {
                $sql = "INSERT INTO lienhe (HoTen, Email, SoDienThoai, ChuDe, NoiDung, TrangThai)
                        VALUES (?, ?, ?, ?, ?, 'Chưa xử lý')";
                $stm = $pdo->prepare($sql);
                $stm->execute([$hoten, $email, $sdt, $chude, $noidung]);

                // Gửi mail cho shop / admin
                $subject = "📧 Liên hệ mới từ khách hàng: {$hoten}";
                $body    = "
                    <p>Khách hàng vừa gửi liên hệ mới:</p>
                    <ul>
                        <li><strong>Họ tên:</strong> " . htmlspecialchars($hoten) . "</li>
                        <li><strong>Email:</strong> " . htmlspecialchars($email) . "</li>
                        <li><strong>SĐT:</strong> " . htmlspecialchars($sdt) . "</li>
                        <li><strong>Chủ đề:</strong> " . htmlspecialchars($chude) . "</li>
                    </ul>
                    <p><strong>Nội dung:</strong><br>" . nl2br(htmlspecialchars($noidung)) . "</p>
                    <p>Vui lòng vào Admin &gt; Quản lý thông báo &gt; mục Liên hệ để xử lý.</p>
                ";

                guiEmailThongBao('dreambagtuivakinhtt2025@gmail.com', $subject, $body);
                $thanhcong = "✅ Gửi liên hệ thành công. Chúng tôi sẽ phản hồi sớm nhất.";
            }
        }

        // 2) ĐỔI TRẢ: /admin/xulylienhevadoitravabaohanh.php?action=return
        elseif ($action === 'return') {
            $maDonHang   = (int)($_POST['madonhang'] ?? 0);
            $maSanPham   = (int)($_POST['masanpham'] ?? 0);
            $maKhachHang = (int)($_POST['makhachhang'] ?? 0);
            $lydo        = trim($_POST['lydo'] ?? '');

            if ($maDonHang <= 0 || $maSanPham <= 0 || $maKhachHang <= 0 || $lydo === '') {
                $loi = "Vui lòng nhập đầy đủ thông tin đổi trả (Đơn hàng, Sản phẩm, Lý do).";
            } else {
                $sql = "INSERT INTO doitrasanpham (MaDonHang, MaSanPham, MaKhachHang, LyDoDoiTra, TrangThai)
                        VALUES (?, ?, ?, ?, 'Cho Xac Nhan')";
                $stm = $pdo->prepare($sql);
                $stm->execute([$maDonHang, $maSanPham, $maKhachHang, $lydo]);

                // Gửi mail thông báo cho shop
                $subject = "📦 Yêu cầu đổi trả mới - Đơn #{$maDonHang}";
                $body = "
                    <p>Có yêu cầu đổi trả mới từ khách hàng (MaKH: {$maKhachHang}):</p>
                    <ul>
                        <li><strong>Mã đơn hàng:</strong> {$maDonHang}</li>
                        <li><strong>Mã sản phẩm:</strong> {$maSanPham}</li>
                    </ul>
                    <p><strong>Lý do đổi trả:</strong><br>" . nl2br(htmlspecialchars($lydo)) . "</p>
                    <p>Vui lòng vào Admin &gt; Quản lý thông báo &gt; mục Đổi trả để xử lý.</p>
                ";

                guiEmailThongBao('dreambagtuivakinhtt2025@gmail.com', $subject, $body);
                $thanhcong = "✅ Gửi yêu cầu đổi trả thành công. Vui lòng chờ nhân viên duyệt.";
            }
        }

        // 3) BẢO HÀNH: /admin/xulylienhevadoitravabaohanh.php?action=warranty
        elseif ($action === 'warranty') {
            $maBaoHanh = (int)($_POST['mabaohanh'] ?? 0);
            $lydo      = trim($_POST['lydo_baohanh'] ?? '');

            if ($maBaoHanh <= 0 || $lydo === '') {
                $loi = "Vui lòng chọn mã bảo hành và nhập lý do.";
            } else {
                $sql = "UPDATE baohanh
                           SET LyDoBaoHanh = ?, YeuCauTuKhachHang = 1
                         WHERE MaBaoHanh = ?";
                $stm = $pdo->prepare($sql);
                $stm->execute([$lydo, $maBaoHanh]);

                $sqlInfo = "SELECT b.MaBaoHanh, b.NgayBatDau, b.NgayKetThuc,
                                   b.MaSanPham, b.MaKhachHang, kh.HoVaTen, kh.Email
                            FROM baohanh b
                            LEFT JOIN khachhang kh ON b.MaKhachHang = kh.MaKhachHang
                            WHERE b.MaBaoHanh = ?";
                $stmInfo = $pdo->prepare($sqlInfo);
                $stmInfo->execute([$maBaoHanh]);
                $info = $stmInfo->fetch(PDO::FETCH_ASSOC);

                $subject = "🔧 Yêu cầu bảo hành mới - Mã BH #{$maBaoHanh}";
                $body = "<p>Có yêu cầu bảo hành mới từ khách hàng.</p>";

                if ($info) {
                    $body .= "
                        <ul>
                            <li><strong>Mã bảo hành:</strong> {$info['MaBaoHanh']}</li>
                            <li><strong>Khách hàng:</strong> " . htmlspecialchars($info['HoVaTen']) . " (MaKH: {$info['MaKhachHang']})</li>
                            <li><strong>Email KH:</strong> " . htmlspecialchars($info['Email']) . "</li>
                            <li><strong>Mã sản phẩm:</strong> {$info['MaSanPham']}</li>
                            <li><strong>Thời gian BH:</strong> {$info['NgayBatDau']} → {$info['NgayKetThuc']}</li>
                        </ul>
                    ";
                }

                $body .= "
                    <p><strong>Lý do bảo hành (khách nhập từ textbox):</strong><br>"
                    . nl2br(htmlspecialchars($lydo)) .
                    "</p>
                    <p>Vui lòng vào Admin &gt; Quản lý thông báo &gt; mục Bảo hành để xử lý.</p>
                ";

                guiEmailThongBao('dreambagtuivakinhtt2025@gmail.com', $subject, $body);
                $thanhcong = "✅ Gửi yêu cầu bảo hành thành công. Vui lòng chờ nhân viên xử lý.";
            }
        } else {
            $loi = "Yêu cầu không hợp lệ (thiếu hoặc sai tham số action).";
        }
    } catch (Throwable $e) {
        $loi = "Lỗi hệ thống: " . $e->getMessage();
    }
}
require_once __DIR__ . 'sidebar.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Xử lý liên hệ / đổi trả / bảo hành</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container my-4" style="max-width: 700px;">
    <?php if ($loi): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($loi) ?></div>
    <?php elseif ($thanhcong): ?>
        <div class="alert alert-success"><?= htmlspecialchars($thanhcong) ?></div>
    <?php else: ?>
        <div class="alert alert-info">
            Không có dữ liệu gửi lên. Vui lòng gửi form từ trang chính.
        </div>
    <?php endif; ?>

    <a href="../index.php" class="btn btn-outline-primary mt-3">⬅ Về trang chủ</a>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
