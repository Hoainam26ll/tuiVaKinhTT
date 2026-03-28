<?php
session_start();
require_once __DIR__ . '/connect.php';

// --- LOGIC HEADER: HELPERS ---
if (!function_exists('h')) { function h($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); } }

// --- PHẦN LOGIC PHP ---
if (!isset($_SESSION['user'])) {
    header("Location: dangnhap.php"); exit();
}

// Lấy ID khách hàng
$stmtKH = $pdo->prepare("SELECT MaKhachHang FROM khachhang WHERE MaTaiKhoan = ?");
$stmtKH->execute([$_SESSION['user']['MaTaiKhoan']]);
$maKH = $stmtKH->fetchColumn();

// Lấy tham số URL
$p_dh = $_GET['dh'] ?? '';
$p_sp = $_GET['sp'] ?? '';
$p_type = $_GET['type'] ?? 'BaoHanh';

$msg = ''; 
$err = '';
$requestSuccess = false; // Biến cờ để kích hoạt SweetAlert

// XỬ LÝ SUBMIT FORM
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $combo = $_POST['sanpham_chon'] ?? ''; // Dạng: MaDon_MaSP
    $parts = explode('_', $combo);
    $maDon = $parts[0] ?? '';
    $maSP  = $parts[1] ?? '';
    
    $loai = $_POST['loai_yeu_cau'] ?? '';
    $lyDo = trim($_POST['ly_do'] ?? '');
    $hinhAnh = '';

    // --- XỬ LÝ UPLOAD ẢNH ---
    if (isset($_FILES['hinh_anh']) && $_FILES['hinh_anh']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['hinh_anh']['tmp_name'];
        $fileName    = $_FILES['hinh_anh']['name'];
        $fileSize    = $_FILES['hinh_anh']['size'];
        $fileExt     = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'gif'];

        if (!in_array($fileExt, $allowedExts)) {
            $err = "Chỉ chấp nhận ảnh JPG, JPEG, PNG, GIF!";
        } elseif ($fileSize > 2 * 1024 * 1024) { // 2MB
            $err = "Dung lượng ảnh tối đa 2MB!";
        } else {
            $uploadFolder = 'uploads/yeucau/';
            if (!file_exists($uploadFolder)) { mkdir($uploadFolder, 0777, true); }
            $newFileName = uniqid('req_', true) . '.' . $fileExt;
            $destPath = $uploadFolder . $newFileName;
            if (move_uploaded_file($fileTmpPath, $destPath)) { $hinhAnh = $newFileName; } 
            else { $err = "Tải ảnh thất bại!"; }
        }
    }

    // Validate và Insert
    if (empty($err)) {
        if (empty($maDon) || empty($maSP) || empty($lyDo)) {
            $err = "Vui lòng điền đầy đủ thông tin (Sản phẩm & Lý do)!";
        } else {
            try {
                $sql = "INSERT INTO yeucau_dichvu (MaDonHang, MaSanPham, MaKhachHang, LoaiYeuCau, LyDo, HinhAnhMinhHoa, TrangThai, NgayYeuCau) 
                        VALUES (?, ?, ?, ?, ?, ?, 'MoiTiepNhan', NOW())";
                $stmt = $pdo->prepare($sql);
                
                if ($stmt->execute([$maDon, $maSP, $maKH, $loai, $lyDo, $hinhAnh])) {
                    // --- THÀNH CÔNG: BẬT CỜ SWAL, KHÔNG DÙNG HEADER HEADER ---
                    $requestSuccess = true; 
                    // Reset form để tránh gửi lại nếu user reload (tuy nhiên lát nữa sẽ redirect)
                    $p_dh = ''; $p_sp = ''; $lyDo = '';
                } else {
                    $err = "Có lỗi xảy ra khi lưu vào CSDL.";
                }
            } catch (Exception $e) {
                $err = "Lỗi hệ thống: " . $e->getMessage();
            }
        }
    }
}

// Lấy danh sách sản phẩm ĐÃ MUA
$sqlProds = "SELECT dh.MaDonHang, sp.MaSanPham, sp.TenSanPham, sp.HinhAnhChinh, dh.NgayMuaHang 
             FROM donhang dh
             JOIN chitiethoadon ct ON dh.MaDonHang = ct.MaDonHang
             JOIN sanpham sp ON ct.MaSanPham = sp.MaSanPham
             WHERE dh.MaKhachHang = ? AND dh.TrangThai = 'Hoan Thanh'
             ORDER BY dh.NgayMuaHang DESC";
$stmtP = $pdo->prepare($sqlProds);
$stmtP->execute([$maKH]);
$boughtItems = $stmtP->fetchAll();

// Lấy lịch sử yêu cầu
$sqlHis = "SELECT yc.*, sp.TenSanPham 
           FROM yeucau_dichvu yc 
           JOIN sanpham sp ON yc.MaSanPham = sp.MaSanPham
           WHERE yc.MaKhachHang = ? ORDER BY yc.NgayYeuCau DESC";
$stmtH = $pdo->prepare($sqlHis);
$stmtH->execute([$maKH]);
$historyReq = $stmtH->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gửi yêu cầu hỗ trợ - DreamBag</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">

    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #f8f9fa; }
        .form-container { background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        #previewImg { 
            width: 100px; height: 100px; border-radius: 8px; 
            object-fit: cover; border: 2px solid #dee2e6; 
            display: none; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-left: 10px;
        }
        .form-label { font-weight: 500; color: #333; }
        .history-box { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); height: 100%; }
    </style>
</head>
<body>

<?php include 'includes/header.php'; ?>

<div class="container py-5">
    <div class="row g-4">
        
        <div class="col-lg-5">
            <div class="form-container">
                <h4 class="mb-4 text-primary fw-bold"><i class="bi bi-envelope-paper-heart"></i> Gửi yêu cầu mới</h4>
                
                <?php if($err): ?> 
                    <div class="alert alert-danger d-flex align-items-center"><i class="bi bi-exclamation-triangle-fill me-2"></i> <?= $err ?></div> 
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" id="requestForm">
                    <div class="mb-3">
                        <label class="form-label">Sản phẩm cần hỗ trợ <span class="text-danger">*</span></label>
                        <select name="sanpham_chon" class="form-select" required>
                            <option value="">-- Chọn sản phẩm đã mua --</option>
                            <?php foreach ($boughtItems as $item): ?>
                                <?php 
                                    $val = $item['MaDonHang'] . '_' . $item['MaSanPham'];
                                    $isSelected = ($item['MaDonHang'] == $p_dh && $item['MaSanPham'] == $p_sp) ? 'selected' : '';
                                ?>
                                <option value="<?= $val ?>" <?= $isSelected ?>>
                                    Đơn #<?= $item['MaDonHang'] ?> - <?= h($item['TenSanPham']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Chỉ hiển thị các sản phẩm trong đơn hàng đã hoàn thành.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Bạn muốn yêu cầu gì? <span class="text-danger">*</span></label>
                        <select name="loai_yeu_cau" class="form-select">
                            <option value="BaoHanh" <?= ($p_type ?? '') =='BaoHanh'?'selected':'' ?>>🛡️ Bảo hành (Sửa chữa)</option>
                            <option value="DoiHang" <?= ($p_type ?? '') =='DoiHang'?'selected':'' ?>>🔄 Đổi hàng (Sai mẫu/Lỗi)</option>
                            <option value="TraHang" <?= ($p_type ?? '') =='TraHang'?'selected':'' ?>>💸 Trả hàng (Hoàn tiền)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Chi tiết vấn đề <span class="text-danger">*</span></label>
                        <textarea name="ly_do" class="form-control" rows="4" placeholder="Mô tả chi tiết vấn đề của bạn..." required><?= h($_POST['ly_do'] ?? '') ?></textarea>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Hình ảnh minh họa (Tùy chọn)</label>
                        <div class="d-flex align-items-start">
                            <div style="flex-grow: 1;">
                                <input type="file" name="hinh_anh" id="hinh_anh" class="form-control" accept="image/*">
                                <div class="form-text">Định dạng: JPG, PNG. Tối đa 2MB.</div>
                            </div>
                            <img id="previewImg" alt="Xem trước">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-bold shadow-sm">
                        <i class="bi bi-send-fill me-2"></i> GỬI YÊU CẦU
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="history-box">
                <h4 class="mb-4 fw-bold text-secondary border-bottom pb-2"><i class="bi bi-clock-history"></i> Lịch sử yêu cầu</h4>
                <?php if (empty($historyReq)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-inbox display-1 text-light"></i>
                        <p class="mt-3">Chưa có yêu cầu nào được gửi.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Mã YC</th>
                                    <th>Sản phẩm</th>
                                    <th>Loại</th>
                                    <th>Trạng thái</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($historyReq as $his): ?>
                                    <tr>
                                        <td>
                                            <strong>#<?= $his['MaYeuCau'] ?></strong><br>
                                            <small class="text-muted"><?= date('d/m/Y', strtotime($his['NgayYeuCau'])) ?></small>
                                        </td>
                                        <td>
                                            <div class="text-truncate" style="max-width: 200px;" title="<?= h($his['TenSanPham']) ?>">
                                                <?= h($his['TenSanPham']) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php 
                                                if($his['LoaiYeuCau'] == 'BaoHanh') echo '<span class="badge bg-primary">Bảo hành</span>';
                                                elseif($his['LoaiYeuCau'] == 'DoiHang') echo '<span class="badge bg-info text-dark">Đổi hàng</span>';
                                                else echo '<span class="badge bg-danger">Trả hàng</span>';
                                            ?>
                                        </td>
                                        <td>
                                            <?php 
                                                $sttClass = 'bg-secondary';
                                                $sttText = $his['TrangThai'];
                                                if($his['TrangThai'] == 'MoiTiepNhan') { $sttClass = 'bg-info'; $sttText = 'Mới tiếp nhận'; }
                                                if($his['TrangThai'] == 'DangXuLy') { $sttClass = 'bg-warning text-dark'; $sttText = 'Đang xử lý'; }
                                                if($his['TrangThai'] == 'DaHoanThanh') { $sttClass = 'bg-success'; $sttText = 'Hoàn thành'; }
                                                if($his['TrangThai'] == 'TuChoi') { $sttClass = 'bg-danger'; $sttText = 'Đã từ chối'; }
                                            ?>
                                            <span class="badge <?= $sttClass ?>"><?= $sttText ?></span>
                                            <?php if(!empty($his['HinhAnhMinhHoa'])): ?>
                                                <a href="uploads/yeucau/<?= h($his['HinhAnhMinhHoa']) ?>" target="_blank" class="ms-1 text-secondary"><i class="bi bi-image"></i></a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // --- LOGIC PREVIEW ẢNH ---
    const avatarInput = document.getElementById('hinh_anh');
    const avatarPreview = document.getElementById('previewImg');
    if (avatarInput && avatarPreview) {
        avatarInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const validImageTypes = ['image/gif', 'image/jpeg', 'image/png'];
                if (!validImageTypes.includes(file.type)) {
                    alert('Chỉ chấp nhận file ảnh (JPG, PNG, GIF)!');
                    this.value = ''; avatarPreview.style.display = 'none'; return;
                }
                const reader = new FileReader();
                reader.onload = function(e) {
                    avatarPreview.src = e.target.result;
                    avatarPreview.style.display = 'block';
                }
                reader.readAsDataURL(file);
            } else {
                avatarPreview.style.display = 'none'; avatarPreview.src = '';
            }
        });
    }

    // --- LOGIC HIỂN THỊ THÔNG BÁO THÀNH CÔNG ---
    <?php if ($requestSuccess): ?>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            title: 'Gửi yêu cầu thành công! 📩',
            html: 'Chúng tôi đã nhận được yêu cầu của bạn.<br>DreamBag sẽ xử lý và phản hồi sớm nhất.',
            icon: 'success',
            confirmButtonText: 'Về trang Lịch sử mua hàng',
            confirmButtonColor: '#0d6efd',
            allowOutsideClick: false,
            timer: 3000,
            timerProgressBar: true
        }).then((result) => {
            // Chuyển hướng sau khi đóng thông báo hoặc hết giờ
            window.location.href = 'lichsumuahang.php';
        });
    });
    <?php endif; ?>
</script>

</body>
</html>