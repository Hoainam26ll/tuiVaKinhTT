<?php
// Trả JSON hồ sơ theo MaTaiKhoan (NV hoặc KH)
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/auth.php';
require_admin($pdo);

header('Content-Type: application/json; charset=utf-8');

$ma = isset($_GET['ma_tk']) ? (int)$_GET['ma_tk'] : 0;
if ($ma <= 0) {
  http_response_code(400);
  echo json_encode(['found'=>false,'message'=>'Thiếu ma_tk']); exit;
}

// Lấy quyền tài khoản 
$st = $pdo->prepare("SELECT TenDangNhap, Email, PhanQuyen FROM taikhoan WHERE MaTaiKhoan=?");
$st->execute([$ma]);
$tk = $st->fetch(PDO::FETCH_ASSOC);
if (!$tk) { echo json_encode(['found'=>false]); exit; }

// Thử tìm hồ sơ nhân viên
$st = $pdo->prepare("SELECT MaNhanVien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi, ChucVu, Luong
                     FROM nhanvien WHERE MaTaiKhoan=? LIMIT 1");
$st->execute([$ma]);
$nv = $st->fetch(PDO::FETCH_ASSOC);

if ($nv) {
  echo json_encode([
    'found'=>true,
    'type'=>'NV',
    'detail'=>[
      'Mã nhân viên' => $nv['MaNhanVien'],
      'Họ và tên'    => $nv['HoVaTen'],
      'Ngày sinh'    => $nv['NgaySinh'],
      'Giới tính'    => $nv['GioiTinh'],
      'SĐT'          => $nv['SDT'],
      'Email'        => $nv['Email'],
      'Địa chỉ'      => $nv['DiaChi'],
      'Chức vụ'      => $nv['ChucVu'],
      'Lương'        => $nv['Luong'],
    ],
  ]);
  exit;
}

// Thử tìm hồ sơ khách hàng
$st = $pdo->prepare("SELECT MaKhachHang, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi
                     FROM khachhang WHERE MaTaiKhoan=? LIMIT 1");
$st->execute([$ma]);
$kh = $st->fetch(PDO::FETCH_ASSOC);

if ($kh) {
  echo json_encode([
    'found'=>true,
    'type'=>'KH',
    'detail'=>[
      'Mã khách hàng' => $kh['MaKhachHang'],
      'Họ và tên'     => $kh['HoVaTen'],
      'Ngày sinh'     => $kh['NgaySinh'],
      'Giới tính'     => $kh['GioiTinh'],
      'SĐT'           => $kh['SDT'],
      'Email'         => $kh['Email'],
      'Địa chỉ'       => $kh['DiaChi'],
    ],
  ]);
  exit;
}

// Không có hồ sơ
echo json_encode(['found'=>false]);
