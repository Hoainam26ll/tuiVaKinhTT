<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Kết nối Database & Auth
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// Thư viện gửi mail (PHPMailer)
require_once __DIR__ . '/mail_helper.php';

// 
// 1. HÀM HỖ TRỢ
// 
function current_staff_info(PDO $pdo) {
    $id = $_SESSION['user']['MaTaiKhoan'] ?? 0;
    $stmt = $pdo->prepare("SELECT HoVaTen, Email FROM nhanvien WHERE MaTaiKhoan = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['HoVaTen' => 'Admin', 'Email' => 'admin@dream-bag.com'];
}

function log_phanhoi(PDO $pdo, $loai, $refId, $noiDung, $emailNhan, $tenNhan, $status = 'ThanhCong') {
    $staff = current_staff_info($pdo);
    $sql = "INSERT INTO phanhoi_thongbao 
            (Loai, ThamChieuID, MaTaiKhoan, TenNguoiTraLoi, HoTenNguoiNhan, EmailNguoiNhan, NoiDung, TrangThaiGui)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $pdo->prepare($sql)->execute([
        $loai,
        $refId,
        $_SESSION['user']['MaTaiKhoan'] ?? null,
        $staff['HoVaTen'],
        $tenNhan,
        $emailNhan,
        $noiDung,
        $status
    ]);
}

/**
 * Hàm escape an toàn cho HTML, tránh lỗi htmlspecialchars(null)
 */
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// 
// 2. XỬ LÝ POST
// 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    //  A. XỬ LÝ ĐƠN HÀNG 
    if (isset($_POST['action']) && $_POST['action'] === 'update_order') {
        $maDonHang    = isset($_POST['MaDonHang']) ? (int)$_POST['MaDonHang'] : 0;
        $trangThaiMoi = $_POST['TrangThai'] ?? '';
        $maDonVi      = !empty($_POST['MaDonVi']) ? (int)$_POST['MaDonVi'] : null;

        if ($maDonHang <= 0 || $trangThaiMoi === '') {
            header("Location: quanlythongbao.php?msg=error"); 
            exit;
        }
        try {
            $pdo->beginTransaction();

            // 1. Lấy thông tin đơn hiện tại
            $stmtOld = $pdo->prepare("SELECT TrangThai, TrangThaiGiaoHang, MaKhachHang 
                                      FROM donhang 
                                      WHERE MaDonHang = ?");
            $stmtOld->execute([$maDonHang]);
            $oldData = $stmtOld->fetch(PDO::FETCH_ASSOC);

            if (!$oldData) {
                throw new Exception("Đơn hàng không tồn tại.");
            }

            $trangThaiCu = $oldData['TrangThai'];
            $ttGiaoHang  = $oldData['TrangThaiGiaoHang'];
            $maKhachHang = (int)$oldData['MaKhachHang'];

            // 2. Kiểm tra luồng trạng thái (không cho nhảy bừa)
            $allowedTransitions = [
                'Cho Xac Nhan' => ['Cho Xac Nhan', 'Dang Giao', 'Huy'],
                'Dang Giao'    => ['Dang Giao', 'Hoan Thanh', 'Huy'],
                'Hoan Thanh'   => ['Hoan Thanh'],
                'Huy'          => ['Huy'],
            ];

            if (!isset($allowedTransitions[$trangThaiCu]) ||
                !in_array($trangThaiMoi, $allowedTransitions[$trangThaiCu], true)) {
                throw new Exception("Lỗi quy trình: Không thể chuyển từ '$trangThaiCu' sang '$trangThaiMoi'.");
            }

            // 3. Tự động cập nhật trạng thái giao hàng theo trạng thái đơn
            switch ($trangThaiMoi) {
                case 'Cho Xac Nhan':
                    $ttGiaoHang = 'Chua Van Chuyen';
                    break;
                case 'Dang Giao':
                    $ttGiaoHang = 'Dang Van Chuyen';
                    break;
                case 'Hoan Thanh':
                    $ttGiaoHang = 'Da Giao Thanh Cong';
                    break;
                case 'Huy':
                    $ttGiaoHang = 'Giao That Bai';
                    // Trigger SQL sẽ tự động cộng lại kho hàng (nếu bạn đã tạo ở DB)
                    break;
            }

            // 4. Cập nhật đơn hàng
            $sqlUpd  = "UPDATE donhang SET TrangThai = ?, TrangThaiGiaoHang = ?";
            $params  = [$trangThaiMoi, $ttGiaoHang];

            if (!empty($maDonVi)) {
                $sqlUpd .= ", MaDonVi = ?";
                $params[] = $maDonVi;
            }

            $sqlUpd .= " WHERE MaDonHang = ?";
            $params[] = $maDonHang;

            $pdo->prepare($sqlUpd)->execute($params);

            // 5. TẠO BẢO HÀNH – chỉ khi CHUYỂN SANG Hoàn Thành lần đầu
            if ($trangThaiCu !== 'Hoan Thanh' && $trangThaiMoi === 'Hoan Thanh') {

                $stmtItems = $pdo->prepare("SELECT cthd.MaSanPham, sp.ThoiGianBaoHanh
                                            FROM chitiethoadon cthd
                                            JOIN sanpham sp ON cthd.MaSanPham = sp.MaSanPham
                                            WHERE cthd.MaDonHang = ?");
                $stmtItems->execute([$maDonHang]);
                $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

                $ngayBatDau = date('Y-m-d');

                foreach ($items as $item) {
                    $thangBH = (int)$item['ThoiGianBaoHanh'];
                    if ($thangBH <= 0) {
                        continue;
                    }

                    // Tránh tạo trùng bảo hành
                    $check = $pdo->prepare("SELECT COUNT(*) FROM baohanh 
                                            WHERE MaDonHang = ? AND MaSanPham = ?");
                    $check->execute([$maDonHang, $item['MaSanPham']]);

                    if ((int)$check->fetchColumn() === 0) {
                        $ngayKetThuc = date(
                            'Y-m-d', 
                            strtotime("+{$thangBH} months", strtotime($ngayBatDau))
                        );
                        $pdo->prepare("INSERT INTO baohanh 
                                        (MaDonHang, MaSanPham, MaKhachHang, NgayBatDau, NgayKetThuc) 
                                       VALUES (?, ?, ?, ?, ?)")
                            ->execute([
                                $maDonHang,
                                $item['MaSanPham'],
                                $maKhachHang,
                                $ngayBatDau,
                                $ngayKetThuc
                            ]);
                    }
                }
            }

            // Hoàn tất transaction DB
            $pdo->commit();

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header("Location: quanlythongbao.php?msg=error");
            exit;
        }

        // 
        // 6. GỬI EMAIL THÔNG BÁO ĐƠN HÀNG
        // 

        // Lấy lại thông tin khách
        $stmtMail = $pdo->prepare("
            SELECT kh.HoVaTen, kh.Email 
            FROM donhang dh
            JOIN khachhang kh ON dh.MaKhachHang = kh.MaKhachHang
            WHERE dh.MaDonHang = ?
        ");
        $stmtMail->execute([$maDonHang]);
        $khach = $stmtMail->fetch(PDO::FETCH_ASSOC);

        if ($khach && !empty($khach['Email'])) {

            // Map trạng thái hiển thị tiếng Việt có dấu
            $mapTrangThai = [
                'Cho Xac Nhan' => 'Chờ Xác Nhận',
                'Dang Giao'    => 'Đang Giao',
                'Hoan Thanh'   => 'Hoàn Thành',
                'Huy'          => 'Hủy',
            ];

            $mapVanChuyen = [
                'Chua Van Chuyen'    => 'Chưa Vận Chuyển',
                'Dang Van Chuyen'    => 'Đang Vận Chuyển',
                'Da Giao Thanh Cong' => 'Đã Giao Thành Công',
                'Giao That Bai'      => 'Giao Thất Bại',
            ];

            $hienThiTrangThai = $mapTrangThai[$trangThaiMoi] ?? $trangThaiMoi;
            $hienThiVanChuyen = $mapVanChuyen[$ttGiaoHang] ?? $ttGiaoHang;

            $subject = "DreamBag - Cập nhật trạng thái đơn hàng #$maDonHang";

            // Có thể escape tên khách nếu muốn an toàn HTML hơn
            $tenKHMail = e($khach['HoVaTen'] ?? '');

            $body = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; border: 1px solid #e0e0e0; border-radius: 8px; overflow: hidden;'>
                <div style='background-color: #0d6efd; color: #ffffff; padding: 20px; text-align: center;'>
                    <h2 style='margin: 0;'>CẬP NHẬT ĐƠN HÀNG</h2>
                </div>
                <div style='padding: 20px;'>
                    <p>Chào <strong>{$tenKHMail}</strong>,</p>
                    <p>DreamBag xin thông báo rằng đơn hàng <strong>#$maDonHang</strong> của bạn vừa được cập nhật trạng thái mới:</p>
                    
                    <div style='background-color: #f8f9fa; padding: 15px; border-left: 4px solid #0d6efd; margin: 20px 0;'>
                        <p style='margin: 0;'>Trạng thái Đơn Hàng: 
                            <strong style='color: #0d6efd; font-size: 16px;'>{$hienThiTrangThai}</strong>
                        </p>
                        <p style='margin: 5px 0 0;'>Tình trạng vận chuyển: <strong>{$hienThiVanChuyen}</strong></p>
                    </div>";

            // Nội dung hướng dẫn tùy theo trạng thái
            if ($trangThaiMoi === 'Dang Giao') {
                $body .= "
                    <p>Đơn hàng của bạn đã được bàn giao cho đơn vị vận chuyển. Thời gian giao hàng dự kiến từ 
                    <strong>2–4 ngày làm việc</strong> (không tính Chủ Nhật và ngày lễ).</p>
                    <p><strong>Phiếu bảo hành điện tử</strong> cho sản phẩm (nếu có) sẽ được kích hoạt khi đơn hàng hoàn thành.</p>";
            } elseif ($trangThaiMoi === 'Hoan Thanh') {
                $body .= "
                    <p>Cảm ơn bạn đã tin tưởng và mua sắm tại DreamBag! Chúng tôi hy vọng bạn hài lòng với sản phẩm.</p>
                    <p>Các phiếu bảo hành điện tử (nếu có) đã được kích hoạt trên hệ thống. Bạn có thể tra cứu trong mục <strong>Đơn hàng / Bảo hành</strong> trên website.</p>
                    <p>Nếu có nhu cầu Bảo hành hoặc Đổi trả, bạn có thể gửi yêu cầu trực tiếp trên website trong vòng <strong>7 ngày</strong>.</p>";
            } elseif ($trangThaiMoi === 'Huy') {
                $body .= "
                    <p style='color: #dc3545;'>Đơn hàng đã bị hủy theo yêu cầu hoặc do sự cố giao hàng.</p>
                    <p>Nếu bạn đã thanh toán online, số tiền sẽ được hoàn lại vào tài khoản trong vòng <strong>3–5 ngày làm việc</strong>.</p>";
            }

            $body .= "
                    <hr style='border: 0; border-top: 1px solid #eee; margin: 20px 0;'>
                    <p style='font-size: 13px; color: #666;'>
                        Nếu bạn cần hỗ trợ, vui lòng liên hệ hotline: <strong>1900 xxxx</strong> 
                        hoặc email: <strong>support@dream-bag.com</strong>.<br>
                        Trân trọng,<br>
                        Đội ngũ DreamBag.
                    </p>
                </div>
                <div style='background-color: #f1f1f1; padding: 10px; text-align: center; font-size: 12px; color: #888;'>
                    &copy; 2025 DreamBag Store. Mọi quyền được bảo lưu.
                </div>
            </div>";

            $ok = guiEmailThongBao($khach['Email'], $subject, $body, $khach['HoVaTen']);

            // Lưu log phản hồi loại Đơn Hàng
            log_phanhoi(
                $pdo,
                'DonHang',
                $maDonHang,
                "Thông báo đơn hàng: {$hienThiTrangThai}",
                $khach['Email'],
                $khach['HoVaTen'],
                $ok ? 'ThanhCong' : 'ThatBai'
            );
        }

        header("Location: quanlythongbao.php?msg=order_ok");
        exit;
    }

    //  B. XỬ LÝ LIÊN HỆ 
    if (isset($_POST['action']) && $_POST['action'] === 'reply_contact') {
        $id    = (int)($_POST['MaLienHe'] ?? 0);
        $reply = trim($_POST['NoiDungPhanHoi'] ?? '');

        if ($id > 0) {
            $pdo->prepare("UPDATE lienhe SET TrangThai = 'Đã phản hồi' WHERE MaLienHe = ?")
                ->execute([$id]);

            if ($reply !== '') {
                $stmt = $pdo->prepare("SELECT HoTen, Email, NoiDung FROM lienhe WHERE MaLienHe = ?");
                $stmt->execute([$id]);
                $lh = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($lh) {
                    $hoTenLH   = e($lh['HoTen'] ?? '');
                    $noiDungLH = e($lh['NoiDung'] ?? '');
                    $replyMail = nl2br(e($reply));

                    $subject = "Phản hồi liên hệ - DreamBag";
                    $body = "<p>Chào {$hoTenLH},</p>
                             <p>Về tin nhắn: <em>{$noiDungLH}</em></p>
                             <hr>
                             <p><strong>DreamBag:</strong><br>{$replyMail}</p>";
                    $ok = guiEmailThongBao($lh['Email'], $subject, $body, $lh['HoTen']);
                    log_phanhoi($pdo, 'LienHe', $id, $reply, $lh['Email'], $lh['HoTen'], $ok ? 'ThanhCong' : 'ThatBai');
                }
            }
        }

        header("Location: quanlythongbao.php?msg=contact_ok");
        exit;
    }

    //  C. XỬ LÝ TƯ VẤN 
    if (isset($_POST['action']) && $_POST['action'] === 'reply_tuvan') {
        $id    = (int)($_POST['MaTuVan'] ?? 0);
        $st    = $_POST['TrangThai'] ?? 'DaLienHe';
        $reply = trim($_POST['GhiChu'] ?? '');

        if ($id > 0) {
            $pdo->prepare("UPDATE dangky_tuvan SET TrangThai = ? WHERE MaTuVan = ?")
                ->execute([$st, $id]);

            // Chỉ gửi mail nếu có ghi chú và trạng thái là "Đã liên hệ"
            if ($reply !== '' && $st === 'DaLienHe') {
                $stmt = $pdo->prepare("SELECT HoTen, Email FROM dangky_tuvan WHERE MaTuVan = ?");
                $stmt->execute([$id]);
                $tv = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($tv && !empty($tv['Email'])) {
                    $hoTenTV   = e($tv['HoTen'] ?? '');
                    $replyMail = nl2br(e($reply));

                    $subject = "Tư vấn sản phẩm - DreamBag";
                    $body    = "<p>Chào {$hoTenTV},</p><p>{$replyMail}</p>";
                    $ok      = guiEmailThongBao($tv['Email'], $subject, $body, $tv['HoTen']);
                    log_phanhoi($pdo, 'TuVan', $id, $reply, $tv['Email'], $tv['HoTen'], $ok ? 'ThanhCong' : 'ThatBai');
                }
            }
        }

        header("Location: quanlythongbao.php?msg=tuvan_ok");
        exit;
    }
}

// 
// 3. LẤY DỮ LIỆU HIỂN THỊ
// 

$sqlDon = "SELECT dh.MaDonHang, dh.NgayMuaHang, dh.TrangThai, dh.MaDonVi, dv.TenDonVi
           FROM donhang dh
           LEFT JOIN donvivanchuyen dv ON dh.MaDonVi = dv.MaDonVi
           WHERE dh.TrangThai IN ('Cho Xac Nhan', 'Dang Giao')
           ORDER BY dh.NgayMuaHang DESC";
$donHang = $pdo->query($sqlDon)->fetchAll(PDO::FETCH_ASSOC);

$sqlYC = "SELECT yc.*, kh.HoVaTen, sp.TenSanPham
          FROM yeucau_dichvu yc
          JOIN khachhang kh ON yc.MaKhachHang = kh.MaKhachHang
          JOIN sanpham sp ON yc.MaSanPham = sp.MaSanPham
          WHERE yc.TrangThai = 'MoiTiepNhan'
          ORDER BY yc.NgayYeuCau DESC";
$yeuCau = $pdo->query($sqlYC)->fetchAll(PDO::FETCH_ASSOC);

$lienHe = $pdo->query("SELECT * FROM lienhe WHERE TrangThai = 'Chưa xử lý' ORDER BY NgayGui DESC")->fetchAll(PDO::FETCH_ASSOC);
$tuVan  = $pdo->query("SELECT * FROM dangky_tuvan WHERE TrangThai = 'ChuaLienHe' ORDER BY NgayDangKy DESC")->fetchAll(PDO::FETCH_ASSOC);
$dvvc   = $pdo->query("SELECT MaDonVi, TenDonVi FROM donvivanchuyen WHERE TrangThai = 'HoatDong'")->fetchAll(PDO::FETCH_ASSOC);

$cntDon = count($donHang);
$cntYC  = count($yeuCau);
$cntLH  = count($lienHe);
$cntTV  = count($tuVan);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thông Báo & Tác Vụ - DreamBag</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; display: flex; min-height: 100vh; margin: 0; }
        .wrapper { display: flex; width: 100%; align-items: stretch; }
        #sidebar { min-width: 250px; max-width: 250px; background: #343a40; color: #fff; transition: all 0.3s; }
        .main-content { width: 100%; padding: 20px; min-height: 100vh; transition: all 0.3s; }
        .card-notify { border-left: 5px solid; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); background: #fff; }
        .card-order { border-left-color: #ffc107; }
        .card-service { border-left-color: #dc3545; }
        .card-contact { border-left-color: #0dcaf0; }
        @media (max-width: 768px) {
            #sidebar { margin-left: -250px; }
            #sidebar.active { margin-left: 0; }
            .main-content { padding: 10px; }
        }
    </style>
</head>
<body>

<div class="wrapper">
    <?php include 'sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid p-0">
            <h3 class="mb-4 text-primary border-bottom pb-2">
                <i class="fa-solid fa-bell"></i> Trung Tâm Thông Báo
            </h3>

            <?php if (isset($_GET['msg']) && $_GET['msg'] === 'error'): ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm">
                    <i class="fa-solid fa-triangle-exclamation"></i> Có lỗi xảy ra khi xử lý. Vui lòng thử lại.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif (isset($_GET['msg'])): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm">
                    <i class="fa-solid fa-check-circle"></i> Đã cập nhật thành công!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card card-notify card-order">
                <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap">
                    <h5 class="mb-0 text-warning fw-bold">
                        <i class="fa-solid fa-box-open"></i> Đơn Hàng Cần Duyệt (<?= $cntDon ?>)
                    </h5>
                    <a href="quanlydonhang.php" class="btn btn-sm btn-outline-secondary mt-2 mt-sm-0">
                        Quản lý chi tiết
                    </a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Mã Đơn</th>
                                    <th>Ngày Đặt</th>
                                    <th>Trạng Thái</th>
                                    <th>Vận Chuyển</th>
                                    <th>Tác Vụ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($donHang)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-3">
                                            Không có đơn hàng cần xử lý.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($donHang as $dh): ?>
                                        <tr>
                                            <td><strong>#<?= $dh['MaDonHang'] ?></strong></td>
                                            <td>
                                                <?php if (!empty($dh['NgayMuaHang'])): ?>
                                                    <?= date('d/m/Y', strtotime($dh['NgayMuaHang'])) ?>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($dh['TrangThai'] === 'Cho Xac Nhan'): ?>
                                                    <span class="badge bg-warning text-dark">Chờ xác nhận</span>
                                                <?php else: ?>
                                                    <span class="badge bg-info text-dark">Đang giao</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e($dh['TenDonVi'] ?? '-') ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-primary"
                                                    onclick='modalOrder(<?= json_encode($dh, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>)'>
                                                    <i class="fa-solid fa-pen"></i> Xử lý
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card card-notify card-service">
                <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap">
                    <h5 class="mb-0 text-danger fw-bold">
                        <i class="fa-solid fa-screwdriver-wrench"></i> Yêu Cầu Mới (<?= $cntYC ?>)
                    </h5>
                    <a href="quanlyyeucau.php" class="btn btn-sm btn-danger mt-2 mt-sm-0">
                        Đến trang Xử Lý Yêu Cầu
                    </a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <tbody>
                                <?php if (empty($yeuCau)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-3">
                                            Không có yêu cầu mới.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($yeuCau as $yc): ?>
                                        <tr>
                                            <td>
                                                <?php if ($yc['LoaiYeuCau'] === 'BaoHanh'): ?>
                                                    <span class="badge bg-warning text-dark">Bảo hành</span>
                                                <?php elseif ($yc['LoaiYeuCau'] === 'DoiHang'): ?>
                                                    <span class="badge bg-info text-dark">Đổi hàng</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Trả hàng</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?= e($yc['HoVaTen'] ?? '') ?></strong><br>
                                                <small class="text-muted">
                                                    SP: <?= e($yc['TenSanPham'] ?? '') ?>
                                                </small>
                                            </td>
                                            <td class="text-truncate" style="max-width: 250px;">
                                                <?= e($yc['LyDo'] ?? '') ?>
                                            </td>
                                            <td class="text-end pe-3">
                                                <a href="quanlyyeucau.php" class="btn btn-sm btn-outline-secondary">Xem</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-6 mb-3">
                    <div class="card card-notify card-contact h-100">
                        <div class="card-header bg-white">
                            <h6 class="mb-0">📩 Liên hệ mới (<?= $cntLH ?>)</h6>
                        </div>
                        <ul class="list-group list-group-flush">
                            <?php if (empty($lienHe)): ?>
                                <li class="list-group-item text-muted">
                                    Không có liên hệ mới.
                                </li>
                            <?php else: ?>
                                <?php foreach ($lienHe as $lh): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div class="text-truncate" style="max-width: 200px;">
                                            <strong><?= e($lh['HoTen'] ?? '') ?></strong>: 
                                            <?= e($lh['ChuDe'] ?? '') ?>
                                        </div>
                                        <button class="btn btn-sm btn-info text-white"
                                            onclick='modalContact(<?= json_encode($lh, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>)'>
                                            Rep
                                        </button>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>

                <div class="col-lg-6 mb-3">
                    <div class="card card-notify card-contact h-100" style="border-left-color: #198754;">
                        <div class="card-header bg-white">
                            <h6 class="mb-0">📞 ĐK Tư vấn (<?= $cntTV ?>)</h6>
                        </div>
                        <ul class="list-group list-group-flush">
                            <?php if (empty($tuVan)): ?>
                                <li class="list-group-item text-muted">
                                    Không có đăng ký tư vấn mới.
                                </li>
                            <?php else: ?>
                                <?php foreach ($tuVan as $tv): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong><?= e($tv['HoTen'] ?? '') ?></strong>
                                            <span class="text-success"><?= e($tv['SoDienThoai'] ?? '') ?></span>
                                        </div>
                                        <button class="btn btn-sm btn-success"
                                            onclick='modalTuVan(<?= json_encode($tv, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>)'>
                                            Gọi
                                        </button>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- MODAL ĐƠN HÀNG -->
<div class="modal fade" id="mdOrder" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="update_order">
                <input type="hidden" name="MaDonHang" id="o_ID">
                <div class="modal-header">
                    <h5 class="modal-title">
                        Cập nhật đơn #<span id="o_ShowID"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">Trạng thái:</label>
                    <select name="TrangThai" id="o_Status" class="form-select mb-3" onchange="toggleDVVC()">
                    </select>

                    <div id="divDVVC" class="d-none">
                        <label class="form-label text-danger">Chọn đơn vị vận chuyển (*)</label>
                        <select name="MaDonVi" id="o_DVVC" class="form-select">
                            <option value="">-- Chọn ĐVVC --</option>
                            <?php foreach ($dvvc as $dv): ?>
                                <option value="<?= $dv['MaDonVi'] ?>">
                                    <?= e($dv['TenDonVi'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="text-muted small mt-2 bg-light p-2 rounded border">
                        <ul class="mb-0 ps-3">
                            <li><strong>Quy trình:</strong> Chờ Xác Nhận &rarr; Đang Giao &rarr; Hoàn Thành.</li>
                            <li><strong>Vận chuyển:</strong> Tự động cập nhật theo trạng thái đơn.</li>
                            <li><strong>Hủy:</strong> Được phép ở bước Chờ Xác Nhận hoặc Đang Giao.</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-primary w-100">Lưu thay đổi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL LIÊN HỆ -->
<div class="modal fade" id="mdContact" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="reply_contact">
                <input type="hidden" name="MaLienHe" id="c_ID">
                <div class="modal-header">
                    <h5 class="modal-title">Trả lời liên hệ</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><strong>Khách:</strong> <span id="c_Name"></span></p>
                    <div class="bg-light p-2 rounded mb-3 border" id="c_Content"
                         style="max-height: 150px; overflow-y: auto;"></div>
                    <textarea name="NoiDungPhanHoi" class="form-control" rows="4"
                              placeholder="Nhập nội dung trả lời..." required></textarea>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-info text-white w-100">Gửi Mail</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL TƯ VẤN -->
<div class="modal fade" id="mdTuVan" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="reply_tuvan">
                <input type="hidden" name="MaTuVan" id="t_ID">
                <div class="modal-header">
                    <h5 class="modal-title">Xử lý tư vấn</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>
                        <strong>Khách:</strong> <span id="t_Name"></span> -
                        <span id="t_Phone" class="fw-bold"></span>
                    </p>
                    <select name="TrangThai" class="form-select mb-3">
                        <option value="DaLienHe">Đã liên hệ</option>
                        <option value="KhongLienHeDuoc">Không liên hệ được</option>
                    </select>
                    <textarea name="GhiChu" class="form-control" rows="2"
                              placeholder="Gửi mail ghi chú (tuỳ chọn)..."></textarea>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-success w-100">Xác nhận</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    //  XỬ LÝ MODAL ĐƠN HÀNG 
    function modalOrder(d) {
        const m = new bootstrap.Modal(document.getElementById('mdOrder'));
        document.getElementById('o_ID').value = d.MaDonHang;
        document.getElementById('o_ShowID').innerText = d.MaDonHang;
        document.getElementById('o_DVVC').value = d.MaDonVi || '';

        const select = document.getElementById('o_Status');
        select.innerHTML = '';
        let options = '';

        if (d.TrangThai === 'Cho Xac Nhan') {
            options += `<option value="Cho Xac Nhan" selected>Chờ xác nhận (Hiện tại)</option>`;
            options += `<option value="Dang Giao">🚀 Duyệt đơn (-> Đang giao)</option>`;
            options += `<option value="Huy" class="text-danger">✖ Hủy đơn</option>`;
        } else if (d.TrangThai === 'Dang Giao') {
            options += `<option value="Dang Giao" selected>Đang giao (Hiện tại)</option>`;
            options += `<option value="Hoan Thanh" class="text-success">✅ Giao thành công (-> Hoàn thành)</option>`;
            options += `<option value="Huy" class="text-danger">✖ Giao thất bại / Hủy</option>`;
        } else if (d.TrangThai === 'Hoan Thanh') {
            options += `<option value="Hoan Thanh" selected>Đã hoàn thành</option>`;
        } else if (d.TrangThai === 'Huy') {
            options += `<option value="Huy" selected>Đã hủy</option>`;
        }

        select.innerHTML = options;

        const btnSave = document.querySelector('#mdOrder .btn-primary');
        if (d.TrangThai === 'Hoan Thanh' || d.TrangThai === 'Huy') {
            select.disabled = true;
            document.getElementById('o_DVVC').disabled = true;
            btnSave.style.display = 'none';
        } else {
            select.disabled = false;
            document.getElementById('o_DVVC').disabled = false;
            btnSave.style.display = 'block';
        }

        toggleDVVC();
        m.show();
    }

    function toggleDVVC() {
        const st = document.getElementById('o_Status').value;
        const div = document.getElementById('divDVVC');
        if (st === 'Dang Giao') {
            div.classList.remove('d-none');
        } else {
            div.classList.add('d-none');
        }
    }

    function modalContact(d) {
        const m = new bootstrap.Modal(document.getElementById('mdContact'));
        document.getElementById('c_ID').value = d.MaLienHe;
        document.getElementById('c_Name').innerText = d.HoTen;
        document.getElementById('c_Content').innerText = d.NoiDung;
        m.show();
    }

    function modalTuVan(d) {
        const m = new bootstrap.Modal(document.getElementById('mdTuVan'));
        document.getElementById('t_ID').value = d.MaTuVan;
        document.getElementById('t_Name').innerText = d.HoTen;
        document.getElementById('t_Phone').innerText = d.SoDienThoai;
        m.show();
    }
</script>
</body>
</html>
