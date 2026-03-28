<?php
session_start();
include('../connect.php');

if (!isset($_SESSION['user'])) { header("Location: ../dangnhap.php"); exit(); }
if ($_SESSION['user']['PhanQuyen'] === 'KhachHang') { header("Location: ../index.php"); exit(); }

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { header("Location: danhsachnhacungcap.php"); exit(); }

// Kiểm tra tồn tại
$stmt = $pdo->prepare("SELECT MaNhaCungCap, TenNhaCungCap FROM nhacungcap WHERE MaNhaCungCap = ?");
$stmt->execute([$id]);
$exists = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$exists) { header("Location: danhsachnhacungcap.php"); exit(); }

// Chặn xóa nếu vẫn còn sản phẩm tham chiếu (để tránh orphan)
$cnt = (int)$pdo->prepare("SELECT COUNT(*) FROM sanpham WHERE MaNhaCungCap = ?")
                ->execute([$id]) ? (int)$pdo->query("SELECT ROW_COUNT()")->fetchColumn() : 0;
// Cách trên không đúng để lấy COUNT. Làm chuẩn:
$stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM sanpham WHERE MaNhaCungCap = ?");
$stmtCnt->execute([$id]);
$spCount = (int)$stmtCnt->fetchColumn();

if ($spCount > 0) {
    // Gợi ý chuyển trạng thái thay vì xóa
    // Truyền thông báo qua query string
    header("Location: danhsachnhacungcap.php?msg=".rawurlencode("Không thể xóa vì còn $spCount sản phẩm thuộc nhà cung cấp này. Hãy chuyển trạng thái 'NgungHopTac' hoặc đổi MaNhaCungCap của sản phẩm trước."));
    exit();
}

// Cho xóa
try {
    $del = $pdo->prepare("DELETE FROM nhacungcap WHERE MaNhaCungCap = ?");
    $del->execute([$id]);
    header("Location: danhsachnhacungcap.php?msg=".rawurlencode("Đã xóa nhà cung cấp #$id: ".$exists['TenNhaCungCap']));
    exit();
} catch (PDOException $e) {
    header("Location: danhsachnhacungcap.php?msg=".rawurlencode("Không thể xóa: ".$e->getMessage()));
    exit();
}
