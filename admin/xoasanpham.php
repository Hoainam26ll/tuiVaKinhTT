<?php
session_start();
include('../connect.php');

// Kiểm tra quyền truy cập: chỉ admin (QuanTriVien) được vào
if (!isset($_SESSION['user'])) {
    // Chưa đăng nhập → quay về trang đăng nhập
    header("Location: ../dangnhap.php");
    exit();
} else {
    // Kiểm tra quyền admin
    if ($_SESSION['user']['PhanQuyen'] == 'KhachHang') {
        // Không phải admin → quay về trang chủ
        header("Location: ../index.php");
        exit();
    }
}

// Lấy ID sản phẩm từ GET và kiểm tra hợp lệ
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: danhsachsanpham.php");
    exit();
}
$productId = intval($_GET['id']);

// Lấy thông tin sản phẩm (để kiểm tra ảnh cần xóa, nếu có)
$stmt = $pdo->prepare("SELECT HinhAnhChinh FROM sanpham WHERE MaSanPham = ?");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    // Nếu sản phẩm không tồn tại, chuyển hướng về danh sách sản phẩm
    header("Location: danhsachsanpham.php");
    exit();
}

// Nếu sản phẩm có ảnh và file tồn tại, xóa file ảnh khỏi thư mục (nếu cần)
if (!empty($product['HinhAnhChinh'])) {
    $imagePath = '../images/' . $product['HinhAnhChinh'];
    if (file_exists($imagePath)) {
        unlink($imagePath);
    }
}

// Xóa sản phẩm khỏi cơ sở dữ liệu
$stmtDelete = $pdo->prepare("DELETE FROM sanpham WHERE MaSanPham = ?");
$stmtDelete->execute([$productId]);

// Chuyển hướng về trang danh sách sản phẩm sau khi xóa thành công
header("Location: danhsachsanpham.php");
exit();
?>
