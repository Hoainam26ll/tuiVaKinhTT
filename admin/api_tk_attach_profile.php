<?php
// Tạo/ghép hồ sơ tối thiểu 
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/auth.php';
require_admin($pdo);

header('Content-Type: application/json; charset=utf-8');

// CSRF
if (empty($_SESSION['csrf']) || !isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'], (string)$_POST['csrf'])) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'message'=>'CSRF không hợp lệ']); exit;
}

// Inputs
$ma       = isset($_POST['ma_tk']) ? (int)$_POST['ma_tk'] : 0;
$role     = isset($_POST['role'])  ? trim((string)$_POST['role']) : '';
$hovaten  = trim((string)($_POST['hovaten']  ?? ''));
$ngaysinh = trim((string)($_POST['ngaysinh'] ?? ''));
$gioitinh = trim((string)($_POST['gioitinh'] ?? ''));
$sdt      = trim((string)($_POST['sdt']      ?? ''));
$diachi   = trim((string)($_POST['diachi']   ?? ''));
$luongRaw = (string)($_POST['luong'] ?? ''); // chỉ dùng cho NV/QTV

if ($ma <= 0 || $hovaten === '' || $ngaysinh === '' || $gioitinh === '' || $sdt === '' || $diachi === '') {
  http_response_code(400);
  echo json_encode(['ok'=>false,'message'=>'Thiếu dữ liệu bắt buộc']); exit;
}

// Lấy tài khoản để kiểm tra role + email mặc định
$st = $pdo->prepare("SELECT Email, PhanQuyen FROM taikhoan WHERE MaTaiKhoan=?");
$st->execute([$ma]);
$tk = $st->fetch(PDO::FETCH_ASSOC);
if (!$tk) { http_response_code(404); echo json_encode(['ok'=>false,'message'=>'Không tìm thấy tài khoản']); exit; }

$emailTK = (string)$tk['Email'];              // dùng chung cho NV/KH (không nhận từ form)
$roleTK  = (string)$tk['PhanQuyen'];          // Quyền thực tế từ DB
$luong   = 0.0;

// Nếu là NV/QTV thì parse lương (không bắt buộc, mặc định 0)
if (in_array($roleTK, ['NhanVien','QuanTriVien'], true)) {
  if ($luongRaw !== '') {
    if (!is_numeric($luongRaw) || (float)$luongRaw < 0) {
      http_response_code(400);
      echo json_encode(['ok'=>false,'message'=>'Lương không hợp lệ']); exit;
    }
    $luong = (float)$luongRaw;
  }
}

try {
  $pdo->beginTransaction();

  if (in_array($roleTK, ['NhanVien','QuanTriVien'], true)) {
    // Kiểm tra tồn tại
    $st = $pdo->prepare("SELECT 1 FROM nhanvien WHERE MaTaiKhoan=? LIMIT 1");
    $st->execute([$ma]);
    if ($st->fetchColumn()) { throw new RuntimeException('Hồ sơ nhân viên đã tồn tại.'); }

    // Chức vụ = đúng theo quyền
    $chucVu = $roleTK; // 'NhanVien' | 'QuanTriVien'

    $sql = "INSERT INTO nhanvien (MaTaiKhoan, AnhDaiDien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi, ChucVu, Luong)
            VALUES (?, '', ?, ?, ?, ?, ?, ?, ?, ?)";
    $st = $pdo->prepare($sql);
    $st->execute([$ma, $hovaten, $ngaysinh, $gioitinh, $sdt, $emailTK, $diachi, $chucVu, $luong]);

  } elseif ($roleTK === 'KhachHang') {
    // Kiểm tra tồn tại
    $st = $pdo->prepare("SELECT 1 FROM khachhang WHERE MaTaiKhoan=? LIMIT 1");
    $st->execute([$ma]);
    if ($st->fetchColumn()) { throw new RuntimeException('Hồ sơ khách hàng đã tồn tại.'); }

    $sql = "INSERT INTO khachhang (MaTaiKhoan, AnhDaiDien, HoVaTen, NgaySinh, GioiTinh, SDT, Email, DiaChi)
            VALUES (?, NULL, ?, ?, ?, ?, ?, ?)";
    $st = $pdo->prepare($sql);
    $st->execute([$ma, $hovaten, $ngaysinh, $gioitinh, $sdt, $emailTK, $diachi]);

  } else {
    throw new RuntimeException('Quyền tài khoản không hợp lệ để tạo hồ sơ.');
  }

  $pdo->commit();
  echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  http_response_code(400);
  echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);
}
