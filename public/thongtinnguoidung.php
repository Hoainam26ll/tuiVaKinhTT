<?php
session_start();
require_once __DIR__ . '/connect.php';
include __DIR__ . '/includes/header.php';

if (!isset($_SESSION['user'])) {
    echo "<script>window.location.href='dangnhap.php';</script>"; exit();
}

$maTaiKhoan = (int)($_SESSION['user']['MaTaiKhoan'] ?? 0);
$phanQuyen  = $_SESSION['user']['PhanQuyen'] ?? '';
$username   = $_SESSION['user']['TenDangNhap'] ?? '';

if (!in_array($phanQuyen, ['KhachHang','NhanVien','QuanTriVien'], true)) {
    echo "<script>window.location.href='index.php';</script>"; exit();
}

if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
function csrf_field(){ return '<input type="hidden" name="csrf" value="'.htmlspecialchars($_SESSION['csrf']).'">'; }
function csrf_check(){
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        die('Lỗi bảo mật CSRF. Vui lòng tải lại trang.');
    }
}
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function handle_image_upload(string $field='AnhDaiDien', string $dir='uploads'){
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
    $tmp  = $_FILES[$field]['tmp_name'];
    $name = $_FILES[$field]['name'];
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','gif','webp'];
    if (!in_array($ext, $allowed, true)) return ['error' => 'Chỉ chấp nhận ảnh JPG, PNG, GIF, WEBP'];
    
    if (getimagesize($tmp) === false) return ['error' => 'File không phải là ảnh hợp lệ'];

    $safeName = 'avatar_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $path = __DIR__ . '/' . $dir;
    if (!is_dir($path)) @mkdir($path, 0775, true);
    
    if (move_uploaded_file($tmp, $path . '/' . $safeName)) {
        return ['filename' => $safeName];
    }
    return ['error' => 'Lỗi lưu file server'];
}

function GuiEmailDoiMatKhau(string $email, string $hoTen, string $username): void {
    require_once "PHPMailer-master/src/PHPMailer.php";
    require_once "PHPMailer-master/src/SMTP.php";
    require_once "PHPMailer-master/src/Exception.php";

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->CharSet    = "utf-8";
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'dreambagtuivakinhtt2025@gmail.com';
        $mail->Password   = 'tgel ylfw pdet ohkl';
        $mail->SMTPSecure = 'ssl';
        $mail->Port       = 465;

        $mail->setFrom('dreambagtuivakinhtt2025@gmail.com', 'DreamBag Security');
        $mail->addAddress($email, $hoTen ?: $username);
        $mail->isHTML(true);
        $mail->Subject = 'Thông báo thay đổi mật khẩu - DreamBag';
        $body  = "<p>Xin chào <strong>".h($hoTen ?: $username)."</strong>,</p>";
        $body .= "<p>Mật khẩu tài khoản của bạn tại <strong>DreamBag</strong> vừa được thay đổi thành công.</p>";
        $mail->Body = $body;
        $mail->send();
    } catch (Exception $e) {}
}

$profileTable = ($phanQuyen === 'KhachHang') ? 'khachhang' : 'nhanvien';
$pkCol        = ($phanQuyen === 'KhachHang') ? 'MaKhachHang' : 'MaNhanVien';

$sqlLoad = "SELECT * FROM {$profileTable} WHERE MaTaiKhoan = ? LIMIT 1";
$stmt = $pdo->prepare($sqlLoad);
$stmt->execute([$maTaiKhoan]);
$me = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$me) $me = [];

$fullAddress = $me['DiaChi'] ?? '';
$addressParts = array_map('trim', explode(',', $fullAddress));
$countAddr = count($addressParts);
$currentTinh  = ($countAddr >= 1) ? $addressParts[$countAddr - 1] : '';
$currentHuyen = ($countAddr >= 2) ? $addressParts[$countAddr - 2] : '';
$currentXa    = ($countAddr >= 3) ? $addressParts[$countAddr - 3] : '';
$currentDetail = ($countAddr >= 4) ? implode(', ', array_slice($addressParts, 0, $countAddr - 3)) : (($countAddr == 1 && empty($currentTinh)) ? '' : '');

$stats = ['donhang' => 0, 'chitieu' => 0];
if ($phanQuyen === 'KhachHang' && !empty($me['MaKhachHang'])) {
    try {
        $sqlStats = "SELECT COUNT(*) as TotalOrders, SUM(TongTien) as TotalSpent FROM donhang WHERE MaKhachHang = ?";
        $stStats = $pdo->prepare($sqlStats);
        $stStats->execute([$me['MaKhachHang']]);
        $resStats = $stStats->fetch(PDO::FETCH_ASSOC);
        $stats['donhang'] = $resStats['TotalOrders'] ?? 0;
        $stats['chitieu'] = $resStats['TotalSpent'] ?? 0;
    } catch (Exception $e) {}
}

$err = ''; $msg = ''; $action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if ($action === 'update_info') {
        $hoTen    = trim($_POST['HoVaTen'] ?? '');
        $ngaySinh = $_POST['NgaySinh'] ?? null;
        $gioiTinh = $_POST['GioiTinh'] ?? 'Khac';
        $email    = trim($_POST['Email'] ?? '');
        $sdt      = trim($_POST['SDT'] ?? '');
        
        $tinh     = trim($_POST['Tinh'] ?? '');
        $huyen    = trim($_POST['Huyen'] ?? '');
        $xa       = trim($_POST['Xa'] ?? '');
        $chiTiet  = trim($_POST['DiaChiChiTiet'] ?? '');
        
        $addrArr = [];
        if($chiTiet) $addrArr[] = $chiTiet;
        if($xa && strpos($xa, '--') === false) $addrArr[] = $xa;
        if($huyen && strpos($huyen, '--') === false) $addrArr[] = $huyen;
        if($tinh && strpos($tinh, '--') === false) $addrArr[] = $tinh;
        $diaChi = implode(', ', $addrArr);

        $anhDaiDien = $me['AnhDaiDien'] ?? null;
        $up = handle_image_upload('AnhDaiDien');
        if (isset($up['error'])) $err = $up['error'];
        elseif (isset($up['filename'])) $anhDaiDien = $up['filename'];

        if (!$hoTen || !$email) $err = "Họ tên và Email không được để trống.";

        if (!$err) {
            try {
                $sql = "UPDATE {$profileTable} SET 
                        HoVaTen=?, NgaySinh=?, GioiTinh=?, Email=?, SDT=?, DiaChi=?, AnhDaiDien=? 
                        WHERE {$pkCol}=? AND MaTaiKhoan=?";
                $params = [$hoTen, $ngaySinh, $gioiTinh, $email, $sdt, $diaChi, $anhDaiDien, $me[$pkCol], $maTaiKhoan];
                $pdo->prepare($sql)->execute($params);
                echo "<script>alert('✅ Cập nhật hồ sơ thành công!'); window.location.href='thongtinnguoidung.php';</script>";
                exit;
            } catch (PDOException $e) {
                $err = "Lỗi cập nhật: " . $e->getMessage();
            }
        }
    }

    if ($action === 'change_pass') {
        $curPass  = trim($_POST['current_password'] ?? '');
        $newPass  = trim($_POST['new_password'] ?? '');
        $confPass = trim($_POST['confirm_password'] ?? '');

        if (!$curPass || !$newPass || !$confPass) $err = "Vui lòng nhập đủ thông tin mật khẩu.";
        elseif (strlen($newPass) < 6) $err = "Mật khẩu mới phải từ 6 ký tự.";
        elseif ($newPass === $curPass) $err = "Mật khẩu mới không được trùng mật khẩu cũ.";
        elseif ($newPass !== $confPass) $err = "Xác nhận mật khẩu không khớp.";
        else {
            $stmtCk = $pdo->prepare("SELECT MatKhau FROM taikhoan WHERE MaTaiKhoan = ?");
            $stmtCk->execute([$maTaiKhoan]);
            $rowCk = $stmtCk->fetch(PDO::FETCH_ASSOC);

            if (!$rowCk || md5($curPass) !== $rowCk['MatKhau']) {
                $err = "Mật khẩu hiện tại không đúng.";
            } else {
                $pdo->prepare("UPDATE taikhoan SET MatKhau = ? WHERE MaTaiKhoan = ?")
                    ->execute([md5($newPass), $maTaiKhoan]);
                
                GuiEmailDoiMatKhau($me['Email'] ?? '', $me['HoVaTen'] ?? '', $username);
                
                echo "<script>alert('✅ Đổi mật khẩu thành công!'); window.location.href='thongtinnguoidung.php';</script>";
                exit;
            }
        }
    }
}

$avatarUrl = !empty($me['AnhDaiDien']) ? 'uploads/'.$me['AnhDaiDien'] : 'https://ui-avatars.com/api/?name='.urlencode($username).'&background=random';
$bgCover = match($phanQuyen) {
    'QuanTriVien' => 'linear-gradient(135deg, #FF416C 0%, #FF4B2B 100%)',
    'NhanVien'    => 'linear-gradient(135deg, #11998e 0%, #38ef7d 100%)',
    default       => 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)'
};
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Hồ sơ cá nhân</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background-color: #f0f2f5; }
    /* Style đồng bộ với lichsumuahang.php */
    .profile-cover { height: 150px; background: <?php echo $bgCover; ?>; border-radius: 15px 15px 0 0; position: relative; }
    .profile-avatar-container { position: absolute; bottom: -50px; left: 50%; transform: translateX(-50%); }
    .profile-avatar { width: 100px; height: 100px; border-radius: 50%; border: 4px solid #fff; object-fit: cover; background: #fff; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
    
    .card-dashboard { border: none; border-radius: 15px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: visible; margin-bottom: 20px; background: #fff; }
    
    /* List Group Style Mới */
    .list-group-item { border: none; padding: 12px 20px; border-radius: 8px !important; margin-bottom: 5px; color: #555; font-weight: 500; }
    .list-group-item.active { background-color: #e7f1ff; color: #0d6efd; font-weight: 600; }
    .list-group-item-action:hover { background-color: #f8f9fa; color: #0d6efd; }

    /* Stat Cards Style Mới */
    .stat-card { background: #fff; border-radius: 12px; padding: 15px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border-left: 4px solid #0d6efd; height: 100%; transition: transform 0.2s; }
    .stat-card:hover { transform: translateY(-3px); }

    /* Nội dung chi tiết */
    .info-label { font-weight: 600; color: #6c757d; font-size: 0.9rem; }
    .info-value { font-weight: 500; color: #2c3e50; font-size: 1rem; }
  </style>
</head>
<body>

<div class="container py-5">
    
    <?php if ($err): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-octagon-fill me-2"></i> <?php echo $err; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-dashboard">
                <div class="profile-cover">
                    <div class="profile-avatar-container">
                        <img src="<?php echo h($avatarUrl); ?>" alt="Avatar" class="profile-avatar">
                        <span class="position-absolute bottom-0 end-0 badge rounded-pill bg-dark border border-white">
                            <?php echo ($phanQuyen=='QuanTriVien')?'Admin':(($phanQuyen=='NhanVien')?'Staff':'Member'); ?>
                        </span>
                    </div>
                </div>
                
                <div class="card-body text-center pt-5 mt-2">
                    <h5 class="fw-bold mb-1"><?php echo h($me['HoVaTen'] ?? $username); ?></h5>
                    <p class="text-muted small mb-3">@<?php echo h($username); ?></p>
                    
                    <div class="d-grid gap-2 mb-4 px-3">
                        <button class="btn btn-sm btn-primary rounded-pill" data-bs-toggle="modal" data-bs-target="#editModal">
                            <i class="bi bi-pencil-square me-1"></i> Chỉnh sửa
                        </button>
                        <button class="btn btn-sm btn-outline-secondary rounded-pill" data-bs-toggle="modal" data-bs-target="#passwordModal">
                            <i class="bi bi-key me-1"></i> Đổi mật khẩu
                        </button>
                    </div>

                    <div class="list-group text-start px-2 pb-3">
                        <a href="#" class="list-group-item list-group-item-action active">
                            <i class="bi bi-person-badge me-2"></i> Hồ sơ cá nhân
                        </a>
                        <a href="lichsumuahang.php" class="list-group-item list-group-item-action">
                            <i class="bi bi-bag-check me-2"></i> Lịch sử đơn hàng
                        </a>
                        <a href="lichsuhotro.php" class="list-group-item list-group-item-action">
                            <i class="bi bi-headset me-2"></i> Lịch sử hỗ trợ
                        </a>
                    </div>
                </div>
            </div>

            <?php if ($phanQuyen === 'KhachHang'): ?>
            <div class="row g-3">
                <div class="col-6">
                    <div class="stat-card border-primary">
                        <div class="text-muted small fw-bold">ĐƠN HÀNG</div>
                        <div class="fs-4 fw-bold text-primary"><?= $stats['donhang'] ?></div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="stat-card border-success border-start-0 border-bottom border-4" style="border-left:none !important; border-bottom: 4px solid #198754 !important;">
                        <div class="text-muted small fw-bold">CHI TIÊU</div>
                        <div class="fs-6 fw-bold text-success"><?= number_format($stats['chitieu'], 0, ',', '.') ?>đ</div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-8">
            <div class="card card-dashboard h-100">
                <div class="card-header bg-white border-bottom pt-4 pb-3 px-4">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-info-circle me-2 text-primary"></i>Thông tin chi tiết</h5>
                </div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 h-100 border-0">
                                <label class="info-label mb-1">Họ và tên</label>
                                <div class="info-value"><?php echo h($me['HoVaTen'] ?? 'Chưa cập nhật'); ?></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 h-100 border-0">
                                <label class="info-label mb-1">Email</label>
                                <div class="info-value"><?php echo h($me['Email'] ?? 'Chưa cập nhật'); ?></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 h-100 border-0">
                                <label class="info-label mb-1">Số điện thoại</label>
                                <div class="info-value"><?php echo h($me['SDT'] ?? 'Chưa cập nhật'); ?></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 bg-light rounded-3 h-100 border-0">
                                <label class="info-label mb-1">Giới tính & Ngày sinh</label>
                                <div class="info-value">
                                    <?php 
                                        $g = $me['GioiTinh'] ?? 'Khac';
                                        echo ($g=='Nam') ? '<i class="bi bi-gender-male text-primary"></i> Nam' : (($g=='Nu')?'<i class="bi bi-gender-female text-danger"></i> Nữ':'Khác');
                                        echo ' - ';
                                        echo !empty($me['NgaySinh']) ? date('d/m/Y', strtotime($me['NgaySinh'])) : 'N/A';
                                    ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="p-3 bg-light rounded-3 h-100 border-0">
                                <label class="info-label mb-1">Địa chỉ mặc định</label>
                                <div class="info-value text-break">
                                    <i class="bi bi-geo-alt text-danger"></i> <?php echo h($me['DiaChi'] ?? 'Chưa cập nhật'); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="post" enctype="multipart/form-data" class="modal-content border-0 shadow">
            <?=csrf_field()?>
            <input type="hidden" name="action" value="update_info">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-fill me-2"></i>Cập nhật hồ sơ</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-12 text-center mb-3">
                        <img src="<?=h($avatarUrl)?>" id="previewAvatar" style="width:100px; height:100px; object-fit:cover; border-radius:50%; border:1px solid #ddd;" class="mb-2">
                        <div>
                            <label class="btn btn-sm btn-light border" for="AnhDaiDien">
                                <i class="bi bi-camera"></i> Chọn ảnh mới
                            </label>
                            <input type="file" name="AnhDaiDien" id="AnhDaiDien" class="d-none" accept="image/*">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Họ và tên <span class="text-danger">*</span></label>
                        <input type="text" name="HoVaTen" class="form-control" value="<?=h($me['HoVaTen'] ?? '')?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Email <span class="text-danger">*</span></label>
                        <input type="email" name="Email" class="form-control" value="<?=h($me['Email'] ?? '')?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Số điện thoại</label>
                        <input type="text" name="SDT" class="form-control" value="<?=h($me['SDT'] ?? '')?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Ngày sinh</label>
                        <input type="date" name="NgaySinh" class="form-control" value="<?=h($me['NgaySinh'] ?? '')?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Giới tính</label>
                        <select name="GioiTinh" class="form-select">
                            <option value="Nam" <?=($me['GioiTinh']??'')=='Nam'?'selected':''?>>Nam</option>
                            <option value="Nu" <?=($me['GioiTinh']??'')=='Nu'?'selected':''?>>Nữ</option>
                            <option value="Khac" <?=($me['GioiTinh']??'')=='Khac'?'selected':''?>>Khác</option>
                        </select>
                    </div>

                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-12"><h6 class="small fw-bold text-secondary">Địa chỉ liên hệ</h6></div>

                    <div class="col-md-4">
                        <label class="form-label small text-muted">Tỉnh/TP</label>
                        <select name="Tinh" id="Tinh" class="form-select"><option value="">-- Chọn --</option></select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted">Quận/Huyện</label>
                        <select name="Huyen" id="Huyen" class="form-select"><option value="">-- Chọn --</option></select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted">Phường/Xã</label>
                        <select name="Xa" id="Xa" class="form-select"><option value="">-- Chọn --</option></select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small text-muted">Địa chỉ chi tiết (Số nhà, đường...)</label>
                        <input type="text" name="DiaChiChiTiet" id="DiaChiChiTiet" class="form-control" 
                               value="<?=h($currentDetail)?>" placeholder="Số nhà, tên đường...">
                    </div>
                    <div class="col-12 bg-light p-2 rounded border small text-muted">
                        <i class="bi bi-eye"></i> <strong>Xem trước:</strong> <span id="PreviewDiaChi"><?=h($me['DiaChi']??'')?></span>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary fw-bold px-4">Lưu thay đổi</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="passwordModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content border-0 shadow">
            <?=csrf_field()?>
            <input type="hidden" name="action" value="change_pass">

            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-shield-lock me-2"></i>Đổi mật khẩu</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Mật khẩu hiện tại</label>
                    <div class="input-group">
                        <input type="password" name="current_password" id="curPass" class="form-control" required>
                        <button class="btn btn-outline-secondary toggle-pass" type="button" data-target="#curPass"><i class="bi bi-eye"></i></button>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Mật khẩu mới</label>
                    <div class="input-group">
                        <input type="password" name="new_password" id="newPass" class="form-control" required minlength="6">
                        <button class="btn btn-outline-secondary toggle-pass" type="button" data-target="#newPass"><i class="bi bi-eye"></i></button>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Nhập lại mật khẩu mới</label>
                    <div class="input-group">
                        <input type="password" name="confirm_password" id="confPass" class="form-control" required minlength="6">
                        <button class="btn btn-outline-secondary toggle-pass" type="button" data-target="#confPass"><i class="bi bi-eye"></i></button>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-success fw-bold px-4">Xác nhận đổi</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tinhSelect = document.getElementById('Tinh');
    const huyenSelect = document.getElementById('Huyen');
    const xaSelect = document.getElementById('Xa');
    const diaChiChiTietInput = document.getElementById('DiaChiChiTiet');
    const previewDiaChi = document.getElementById('PreviewDiaChi');

    const oldTinh = <?= json_encode($currentTinh) ?>;
    const oldHuyen = <?= json_encode($currentHuyen) ?>;
    const oldXa = <?= json_encode($currentXa) ?>;

    function updateAddressPreview() {
        const specific = diaChiChiTietInput.value.trim();
        const xa = xaSelect.options[xaSelect.selectedIndex]?.text || '';
        const huyen = huyenSelect.options[huyenSelect.selectedIndex]?.text || '';
        const tinh = tinhSelect.options[tinhSelect.selectedIndex]?.text || '';

        let parts = [];
        if(specific) parts.push(specific);
        if(xa && !xa.includes('--')) parts.push(xa);
        if(huyen && !huyen.includes('--')) parts.push(huyen);
        if(tinh && !tinh.includes('--')) parts.push(tinh);

        previewDiaChi.innerText = parts.length > 0 ? parts.join(', ') : 'Chưa nhập đủ thông tin';
    }

    [tinhSelect, huyenSelect, xaSelect, diaChiChiTietInput].forEach(el => el.addEventListener('change', updateAddressPreview));
    diaChiChiTietInput.addEventListener('input', updateAddressPreview);

    fetch('https://provinces.open-api.vn/api/p/')
        .then(res => res.json())
        .then(data => {
            let html = '<option value="">-- Chọn Tỉnh/TP --</option>';
            data.forEach(t => {
                const selected = (oldTinh && t.name.includes(oldTinh)) ? 'selected' : ''; 
                html += `<option value="${t.name}" data-code="${t.code}" ${selected}>${t.name}</option>`;
            });
            tinhSelect.innerHTML = html;
            if(tinhSelect.value) loadHuyenByTinh(false);
        });

    tinhSelect.addEventListener('change', () => loadHuyenByTinh(true));

    function loadHuyenByTinh(reset = false) {
        const tCode = tinhSelect.selectedOptions[0]?.getAttribute('data-code');
        if(!tCode) {
            huyenSelect.innerHTML = '<option value="">-- Chọn Quận/Huyện --</option>';
            xaSelect.innerHTML = '<option value="">-- Chọn Phường/Xã --</option>';
            return;
        }
        fetch(`https://provinces.open-api.vn/api/p/${tCode}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Chọn Quận/Huyện --</option>';
                data.districts.forEach(d => {
                    const selected = (!reset && oldHuyen && d.name.includes(oldHuyen)) ? 'selected' : '';
                    html += `<option value="${d.name}" data-code="${d.code}" ${selected}>${d.name}</option>`;
                });
                huyenSelect.innerHTML = html;
                if(!reset && huyenSelect.value) loadXaByHuyen(false);
                else xaSelect.innerHTML = '<option value="">-- Chọn Phường/Xã --</option>';
                updateAddressPreview();
            });
    }

    huyenSelect.addEventListener('change', () => loadXaByHuyen(true));

    function loadXaByHuyen(reset = false) {
        const hCode = huyenSelect.selectedOptions[0]?.getAttribute('data-code');
        if(!hCode) {
            xaSelect.innerHTML = '<option value="">-- Chọn Phường/Xã --</option>';
            return;
        }
        fetch(`https://provinces.open-api.vn/api/d/${hCode}?depth=2`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Chọn Phường/Xã --</option>';
                data.wards.forEach(w => {
                    const selected = (!reset && oldXa && w.name.includes(oldXa)) ? 'selected' : '';
                    html += `<option value="${w.name}" ${selected}>${w.name}</option>`;
                });
                xaSelect.innerHTML = html;
                updateAddressPreview();
            });
    }

    document.querySelectorAll('.toggle-pass').forEach(btn => {
        btn.addEventListener('click', function() {
            const input = document.querySelector(this.getAttribute('data-target'));
            if(input.type === 'password') {
                input.type = 'text';
                this.innerHTML = '<i class="bi bi-eye-slash"></i>';
            } else {
                input.type = 'password';
                this.innerHTML = '<i class="bi bi-eye"></i>';
            }
        });
    });

    const avtInput = document.getElementById('AnhDaiDien');
    if(avtInput) {
        avtInput.addEventListener('change', e => {
            const file = e.target.files[0];
            if(file) document.getElementById('previewAvatar').src = URL.createObjectURL(file);
        });
    }
});
</script>

<?php if ($_SERVER['REQUEST_METHOD']==='POST' && $err): ?>
<script>
    <?php if($action === 'change_pass'): ?>
        new bootstrap.Modal(document.getElementById('passwordModal')).show();
    <?php else: ?>
        new bootstrap.Modal(document.getElementById('editModal')).show();
    <?php endif; ?>
</script>
<?php endif; ?>

</body>
</html>