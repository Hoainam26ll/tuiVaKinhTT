<?php
//Giao diện kết quả trả về từ VNPay
declare(strict_types=1);
session_start();
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/vnpay_config.php';

try {
    $expireTime = date('Y-m-d H:i:s', time() - (15 * 60));
    $stmtExpire = $pdo->prepare("UPDATE donhang SET TrangThai = 'Huy' WHERE TrangThai = 'Cho Thanh Toan' AND NgayDat < ?");
    $stmtExpire->execute([$expireTime]);
} catch (Exception $e) {
}

$inputData = [];
foreach ($_GET as $key => $value) {
    if (substr($key, 0, 4) == "vnp_") {
        $inputData[$key] = $value;
    }
}

$vnp_SecureHash = $inputData['vnp_SecureHash'];
unset($inputData['vnp_SecureHash']);
ksort($inputData);
$i = 0;
$hashData = "";
foreach ($inputData as $key => $value) {
    if ($i == 1) {
        $hashData = $hashData . '&' . urlencode($key) . "=" . urlencode($value);
    } else {
        $hashData = $hashData . urlencode($key) . "=" . urlencode($value);
        $i = 1;
    }
}

$secureHash = hash_hmac('sha512', $hashData, $vnp_HashSecret);
$isSuccess = false;
$msg = "";
try{
    if ($secureHash == $vnp_SecureHash) {
        // Check chữ ký OK, tiến hành lấy thông tin đơn
        $orderId = (int)$inputData['vnp_TxnRef'];
        $vnp_Amount = (int)$inputData['vnp_Amount'] / 100;
        $vnp_TransactionNo = $inputData['vnp_TransactionNo'];
        $vnp_ResponseCode = $inputData['vnp_ResponseCode'];

        // Lấy thông tin đơn hàng hiện tại từ DB
        $stmt = $pdo->prepare("SELECT MaDonHang, TongTien, TrangThai FROM donhang WHERE MaDonHang = ? LIMIT 1");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($order) {
            // Kiểm tra số tiền
            if ((int)$order['TongTien'] == (int)$vnp_Amount) {
                
                if ($vnp_ResponseCode == '00') {
                    // THANH TOÁN THÀNH CÔNG 
                    $isSuccess = true;
                    $msg = "Giao dịch thành công. Cảm ơn quý khách!";

                    
                    
                    // XÓA GIỎ HÀNG VÀ VOUCHER
                    if (isset($_SESSION['user']['MaTaiKhoan'])) {
                        $uid = $_SESSION['user']['MaTaiKhoan'];
                        unset($_SESSION['coupon_code']);

                        // Xóa sản phẩm trong giỏ
                        $stmtCart = $pdo->prepare("SELECT MaGioHang FROM giohang WHERE MaTaiKhoan=? AND TrangThai='DangMo' LIMIT 1");
                        $stmtCart->execute([$uid]);
                        $cartId = $stmtCart->fetchColumn();
                        if ($cartId) {
                            $pdo->prepare("DELETE FROM giohang_chitiet WHERE MaGioHang=?")->execute([$cartId]);
                            $pdo->prepare("UPDATE giohang SET TrangThai='ChotDon' WHERE MaGioHang=?")->execute([$cartId]);
                        }
                    }

                } else {
                    // THANH TOÁN THẤT BẠI / HỦY 
                    $msg = "Giao dịch bị hủy hoặc thất bại.";
                    
                }
            } else {
                $msg = "Lỗi: Số tiền thanh toán không khớp với đơn hàng.";
            }
        } else {
            $msg = "Lỗi: Không tìm thấy đơn hàng.";
        }
    } else {
        $msg = "Lỗi: Chữ ký bảo mật không hợp lệ (Sai Checksum).";
    }
}catch (Exception $e) {
    $msg = "Lỗi: " . $e->getMessage();
}
if ($isSuccess) {
    if ($order['TrangThai'] === 'Cho Thanh Toan') {
    $pdo->prepare("UPDATE donhang SET TrangThai = ? WHERE MaDonHang = ?")
        ->execute(['Cho Xac Nhan', $orderId]);}
} else {
    if ($order['TrangThai'] === 'Cho Thanh Toan') {
                        $pdo->prepare("UPDATE donhang SET TrangThai = ? WHERE MaDonHang = ?")
                            ->execute(['Huy', $orderId]);
                    }
}
// Định dạng tiền tệ hiển thị
function money($n) { return number_format((float)$n, 0, ',', '.'); }
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kết quả thanh toán - DreamBag</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100 bg-light">
    <?php include __DIR__ . '/includes/header.php'; ?>
    
    <main class="flex-grow-1 d-flex align-items-center justify-content-center py-5">
        <div class="card shadow-sm" style="max-width: 500px; width: 100%;">
            <div class="card-body text-center p-5">
                <?php if ($isSuccess): ?>
                    <div class="mb-4 text-success">
                        <i class="bi bi-check-circle-fill" style="font-size: 4rem;"></i>
                    </div>
                    <h3 class="fw-bold text-success mb-3">Thanh toán thành công!</h3>
                    <p class="text-muted"><?php echo $msg; ?></p>
                <?php else: ?>
                    <div class="mb-4 text-danger">
                        <i class="bi bi-x-circle-fill" style="font-size: 4rem;"></i>
                    </div>
                    <h3 class="fw-bold text-danger mb-3">Thanh toán thất bại</h3>
                    <p class="text-muted"><?php echo $msg; ?></p>
                <?php endif; ?>

                <div class="list-group list-group-flush text-start my-4 bg-white rounded border">
                    <div class="list-group-item d-flex justify-content-between">
                        <span class="text-muted">Mã đơn hàng:</span>
                        <span class="fw-bold">#<?php echo htmlspecialchars($_GET['vnp_TxnRef'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span class="text-muted">Số tiền:</span>
                        <span class="fw-bold"><?php echo money((int)($_GET['vnp_Amount'] ?? 0)/100); ?> đ</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span class="text-muted">Ngân hàng:</span>
                        <span><?php echo htmlspecialchars($_GET['vnp_BankCode'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span class="text-muted">Mã giao dịch:</span>
                        <small><?php echo htmlspecialchars($_GET['vnp_TransactionNo'] ?? 'N/A'); ?></small>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span class="text-muted">Thời gian:</span>
                        <span><?php echo htmlspecialchars($_GET['vnp_PayDate'] ?? 'N/A'); ?></span>
                    </div>
                </div>

                <div class="d-grid gap-2">
                    <?php if ($isSuccess): ?>
                        <a href="index.php" class="btn btn-primary">Tiếp tục mua sắm</a>
                        <?php else: ?>
                        <a href="thanhtoan.php" class="btn btn-warning">Thử thanh toán lại</a>
                        <a href="index.php" class="btn btn-outline-secondary">Về trang chủ</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>