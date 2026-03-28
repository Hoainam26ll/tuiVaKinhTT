<?php
session_start(); include('../connect.php');
if (!isset($_SESSION['user'])) { header("Location: ../dangnhap.php"); exit(); }
if ($_SESSION['user']['PhanQuyen']==='KhachHang'){ header("Location: ../index.php"); exit(); }

$id=(int)($_GET['id']??0);
$pdo->beginTransaction();
try{
  // Bỏ liên kết ở sản phẩm
  $pdo->prepare("UPDATE sanpham SET MaKhuyenMai=NULL WHERE MaKhuyenMai=?")->execute([$id]);
  // Xóa khuyến mãi
  $pdo->prepare("DELETE FROM khuyenmai WHERE MaKhuyenMai=?")->execute([$id]);
  $pdo->commit();
  header("Location: quanlykhuyenmai.php?msg=deleted");
} catch(Exception $e){
  $pdo->rollBack();
  die("Không thể xóa: ".$e->getMessage());
}
