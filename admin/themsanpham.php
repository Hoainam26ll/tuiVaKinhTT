<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/* 
   1. CONFIG & HELPERS
    */

// Cấu hình đường dẫn upload
const UPLOAD_DIR = __DIR__ . '/../images';
const ALLOWED_EXTS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

// Helper: Bật handler lỗi
$backUrl = 'danhsachsanpham.php';
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page($backUrl, 15);
}

/**
 * Helper: Trả về JSON response và kết thúc script (Dùng cho AJAX)
 */
function sendJsonResponse(bool $success, $dataOrMsg): void {
    header('Content-Type: application/json; charset=utf-8');
    if (!$success) {
        // Nếu lỗi, dataOrMsg là string thông báo lỗi
        echo json_encode(['ok' => false, 'msg' => $dataOrMsg]);
    } else {
        // Nếu thành công, dataOrMsg là array dữ liệu
        echo json_encode(array_merge(['ok' => true], $dataOrMsg));
    }
    exit;
}

/**
 * Helper: Xử lý upload 1 file ảnh
 */
function handleFileUpload(array $fileInfo, string $prefix = 'sp_'): ?string {
    if ($fileInfo['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Lỗi upload file (Mã lỗi: ' . $fileInfo['error'] . ')');
    }

    $ext = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTS, true)) {
        throw new Exception('Định dạng ảnh không hợp lệ (Chỉ hỗ trợ: jpg, png, webp, gif).');
    }

    if (!is_dir(UPLOAD_DIR)) {
        @mkdir(UPLOAD_DIR, 0775, true);
    }

    $newFileName = uniqid($prefix, true) . '.' . $ext;
    $destPath = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $newFileName;

    if (!move_uploaded_file($fileInfo['tmp_name'], $destPath)) {
        throw new Exception('Không thể lưu file lên máy chủ.');
    }

    return $newFileName;
}

/* 
   2. AJAX HANDLERS (Quick Add)
    */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['__quick_ncc']) || isset($_POST['__quick_dm']))) {
    // CSRF Check
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf'])) {
        http_response_code(400);
        sendJsonResponse(false, 'CSRF token không hợp lệ');
    }

    //  Xử lý Thêm nhanh Nhà Cung Cấp 
    if (isset($_POST['__quick_ncc'])) {
        $TenNhaCungCap = trim($_POST['TenNhaCungCap'] ?? '');
        $errors = [];
        if ($TenNhaCungCap === '') $errors[] = 'Tên nhà cung cấp là bắt buộc.';
        
        if (!empty($errors)) sendJsonResponse(false, implode("\n", $errors));

        try {
            $stmt = $pdo->prepare("INSERT INTO nhacungcap (TenNhaCungCap, DiaChi, Email, SDT, TrangThai, MoTa) VALUES (?,?,?,?,?,?)");
            $stmt->execute([
                $TenNhaCungCap,
                $_POST['DiaChi'] ?? null,
                $_POST['Email'] ?? null,
                $_POST['SDT'] ?? null,
                $_POST['TrangThai'] ?? 'HoatDong',
                $_POST['MoTa'] ?? null
            ]);
            sendJsonResponse(true, ['id' => (int)$pdo->lastInsertId(), 'name' => $TenNhaCungCap]);
        } catch (PDOException $e) {
            sendJsonResponse(false, _sql_error_info($e, 'Thêm nhanh NCC')['message']);
        }
    }

    //  Xử lý Thêm nhanh Danh Mục 
    if (isset($_POST['__quick_dm'])) {
        $TenDanhMuc = trim($_POST['TenDanhMucSanPham'] ?? '');
        if ($TenDanhMuc === '') sendJsonResponse(false, 'Tên danh mục là bắt buộc.');

        try {
            $stmt = $pdo->prepare("INSERT INTO danhmucsanpham (TenDanhMucSanPham, MoTa, TrangThai) VALUES (?,?,?)");
            $stmt->execute([
                $TenDanhMuc,
                $_POST['MoTa'] ?? null,
                $_POST['TrangThai'] ?? 'HoatDong'
            ]);
            sendJsonResponse(true, ['id' => (int)$pdo->lastInsertId(), 'name' => $TenDanhMuc]);
        } catch (PDOException $e) {
            sendJsonResponse(false, _sql_error_info($e, 'Thêm nhanh Danh mục')['message']);
        }
    }
}

/* 
   3. FETCH MASTER DATA (Load dữ liệu cho Dropdown)
    */

$categories = $pdo->query("SELECT MaDanhMucSanPham, TenDanhMucSanPham FROM danhmucsanpham WHERE TrangThai='HoatDong' ORDER BY TenDanhMucSanPham")->fetchAll(PDO::FETCH_ASSOC);
$suppliers  = $pdo->query("SELECT MaNhaCungCap, TenNhaCungCap FROM nhacungcap WHERE TrangThai='HoatDong' ORDER BY TenNhaCungCap")->fetchAll(PDO::FETCH_ASSOC);
$promos     = $pdo->query("SELECT MaKhuyenMai, TenKhuyenMai FROM khuyenmai WHERE TrangThai='HoatDong' AND NOW() BETWEEN NgayBatDau AND NgayKetThuc ORDER BY TenKhuyenMai")->fetchAll(PDO::FETCH_ASSOC);

$colorMap = [
    'Đen'=>'#000000','Trắng'=>'#ffffff','Xám'=>'#808080','Ghi'=>'#9e9e9e','Bạc'=>'#c0c0c0',
    'Vàng'=>'#ffd700','Vàng nhạt'=>'#fff59d','Vàng gold'=>'#daa520',
    'Nâu'=>'#8b4513','Nâu bò'=>'#f7931e','Nâu đỏ'=>'#b22222','Nâu hạt dẻ'=>'#a0522d',
    'Đỏ'=>'#ff0000','Đỏ đô'=>'#8b0000','Cam'=>'#ffa500','Cam đất'=>'#d2691e',
    'Hồng'=>'#ff69b4','Hồng phấn'=>'#ffc0cb','Tím'=>'#800080','Tím than'=>'#4b0082',
    'Xanh lá'=>'#2e7d32','Xanh rêu'=>'#556b2f','Xanh olive'=>'#808000','Xanh ngọc'=>'#00bfa5',
    'Xanh dương'=>'#1e88e5','Xanh biển'=>'#00bcd4','Xanh navy'=>'#000080','Xanh cobalt'=>'#0047ab',
    'Be'=>'#f5f5dc','Kem'=>'#fffdd0','Nude'=>'#e3bc9a','Ghi sáng'=>'#bdbdbd','Ghi đậm'=>'#616161',
    'Bordeaux'=>'#5c0120','Rượu vang'=>'#722f37'
];

/* 
   4. MAIN FORM HANDLER (Tạo sản phẩm)
    */

$errors = [];
// Khởi tạo dữ liệu mặc định
$data = [
    'TenSanPham'       => '', 'Gia' => '', 'SoLuong' => '0',
    'MaDanhMucSanPham' => '', 'MaNhaCungCap' => '',
    'ThoiGianBaoHanh'  => '12', 'MaKhuyenMai' => '',
    'TrangThai'        => 'ConHang', 'MoTa' => '',
    'MauSac'           => '', 'GioiTinh' => 'Unisex',
    'ChatLieu'         => '', 'KieuDang' => '' // [NEW]
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // 4.1. Thu thập & Làm sạch dữ liệu
    foreach ($data as $key => $val) {
        if (isset($_POST[$key])) {
            $data[$key] = trim($_POST[$key]);
        }
    }

    // 4.2. Validate cơ bản
    if ($data['TenSanPham'] === '') $errors[] = 'Tên sản phẩm là bắt buộc.';
    if (!is_numeric($data['Gia']) || (float)$data['Gia'] <= 0) $errors[] = 'Giá phải là số dương.';
    if (!ctype_digit($data['SoLuong']) || (int)$data['SoLuong'] < 0) $errors[] = 'Số lượng không hợp lệ.';
    if (empty($data['MaDanhMucSanPham'])) $errors[] = 'Vui lòng chọn danh mục.';
    if (empty($data['MaNhaCungCap'])) $errors[] = 'Vui lòng chọn nhà cung cấp.';

    // 4.3. Logic nghiệp vụ (FK Check, KM, Trạng thái)
    if (empty($errors)) {
        // Check FK exists
        $catExists = $pdo->query("SELECT count(*) FROM danhmucsanpham WHERE MaDanhMucSanPham=".(int)$data['MaDanhMucSanPham'])->fetchColumn();
        if (!$catExists) $errors[] = 'Danh mục không tồn tại.';
        
        $supExists = $pdo->query("SELECT count(*) FROM nhacungcap WHERE MaNhaCungCap=".(int)$data['MaNhaCungCap'])->fetchColumn();
        if (!$supExists) $errors[] = 'Nhà cung cấp không tồn tại.';
    }

    // Xử lý Khuyến mãi (Nullable)
    $maKM = null;
    if (!empty($data['MaKhuyenMai']) && ctype_digit($data['MaKhuyenMai'])) {
        $maKM = (int)$data['MaKhuyenMai'];
    }

    // Tự động cập nhật trạng thái theo số lượng (nếu không phải Ngừng Bán)
    if ($data['TrangThai'] !== 'NgungBan') {
        $data['TrangThai'] = ((int)$data['SoLuong'] === 0) ? 'HetHang' : 'ConHang';
    }

    // 4.4. Xử lý File Upload
    $hinhAnhChinh = null;
    $newGallery = [];

    if (empty($errors)) {
        try {
            // Upload ảnh chính
            if (isset($_FILES['HinhAnhChinh'])) {
                $hinhAnhChinh = handleFileUpload($_FILES['HinhAnhChinh'], 'sp_');
            }

            // Upload ảnh phụ (Gallery)
            if (isset($_FILES['HinhAnhPhu']) && is_array($_FILES['HinhAnhPhu']['name'])) {
                $countFiles = count($_FILES['HinhAnhPhu']['name']);
                for ($i = 0; $i < $countFiles; $i++) {
                    // Gom thông tin từng file để tái sử dụng hàm handleFileUpload
                    $singleFile = [
                        'name'     => $_FILES['HinhAnhPhu']['name'][$i],
                        'type'     => $_FILES['HinhAnhPhu']['type'][$i],
                        'tmp_name' => $_FILES['HinhAnhPhu']['tmp_name'][$i],
                        'error'    => $_FILES['HinhAnhPhu']['error'][$i],
                        'size'     => $_FILES['HinhAnhPhu']['size'][$i]
                    ];
                    $uploaded = handleFileUpload($singleFile, 'sp_sub_');
                    if ($uploaded) {
                        $newGallery[] = [
                            'file'  => $uploaded,
                            'alt'   => $data['TenSanPham'] . ' - ảnh phụ ' . (count($newGallery) + 1),
                            'thuTu' => $i + 1
                        ];
                    }
                }
            }
        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }
    }

    // 4.5. Insert Database
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Insert Sản phẩm
            $sql = "INSERT INTO sanpham (
                        TenSanPham, HinhAnhChinh, MauSac, ChatLieu, KieuDang, GioiTinh, 
                        SoLuong, Gia, MoTa, MaDanhMucSanPham, MaNhaCungCap, 
                        ThoiGianBaoHanh, MaKhuyenMai, TrangThai
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $data['TenSanPham'],
                $hinhAnhChinh,
                $data['MauSac'] ?: null,
                $data['ChatLieu'] ?: null,
                $data['KieuDang'] ?: null,
                $data['GioiTinh'],
                (int)$data['SoLuong'],
                (float)$data['Gia'],
                $data['MoTa'] ?: null,
                (int)$data['MaDanhMucSanPham'],
                (int)$data['MaNhaCungCap'],
                (int)$data['ThoiGianBaoHanh'],
                $maKM,
                $data['TrangThai']
            ]);

            $newProdId = (int)$pdo->lastInsertId();

            // Insert Gallery
            if (!empty($newGallery)) {
                $stmtGallery = $pdo->prepare("INSERT INTO hinhanhsanpham (MaSanPham, DuongDan, AltText, ThuTu, TrangThai) VALUES (?, ?, ?, ?, 'HienThi')");
                foreach ($newGallery as $img) {
                    $stmtGallery->execute([$newProdId, $img['file'], $img['alt'], $img['thuTu']]);
                }
            }

            $pdo->commit();
            header("Location: danhsachsanpham.php");
            exit();

        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = "Lỗi cơ sở dữ liệu: " . $e->getMessage();
        }
    }
}

// Include layout
include 'sidebar.php';
?>

<div class="main-content flex-grow-1 bg-light">
    <style>
        .swatch { display: inline-block; width: 16px; height: 16px; border-radius: 4px; border: 1px solid #ccc; margin-left: 8px; vertical-align: -2px; }
    </style>

    <nav class="navbar navbar-light bg-white border-bottom">
        <div class="container-fluid"><span class="navbar-brand">Thêm sản phẩm</span></div>
    </nav>

    <div class="container py-4">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $er): ?>
                        <li><?= htmlspecialchars($er) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" class="bg-white p-3 rounded shadow-sm">
            <?= csrf_field() ?>

            <div class="mb-3">
                <label class="form-label">Tên sản phẩm <span class="text-danger">*</span></label>
                <input type="text" name="TenSanPham" class="form-control" required 
                       value="<?= htmlspecialchars($data['TenSanPham']) ?>">
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Giá (₫) <span class="text-danger">*</span></label>
                    <input type="number" name="Gia" class="form-control" step="100000" min="0" required 
                           value="<?= htmlspecialchars($data['Gia']) ?>">
                </div>
                <div class="col-md-6"><label class="form-label">
        Số lượng
        <span class="text-danger"
              style="cursor: help;" 
              data-bs-toggle="tooltip" 
              data-bs-placement="top" 
              title="Lưu ý: Nhập 0 hệ thống sẽ tự chuyển trạng thái thành 'Hết Hàng'. Nhập > 0 sẽ là 'Còn Hàng'.">
            <i class="bi bi-info-circle-fill"></i>
        </span>
    </label>
                    <input  type="number" id="qtyInput" name="SoLuong" class="form-control" min="0" required 
                           value="<?= htmlspecialchars($data['SoLuong']) ?>">
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <label class="form-label d-flex justify-content-between">
                        <span>Danh mục <span class="text-danger">*</span></span>
                        <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#modalDM">
                            <i class="bi bi-plus-circle"></i> Thêm nhanh
                        </button>
                    </label>
                    <select name="MaDanhMucSanPham" id="dmSelect" class="form-select" required>
                        <option value="">-- Chọn danh mục --</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['MaDanhMucSanPham'] ?>" <?= ($c['MaDanhMucSanPham'] == $data['MaDanhMucSanPham']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['TenDanhMucSanPham']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label d-flex justify-content-between">
                        <span>Nhà cung cấp <span class="text-danger">*</span></span>
                        <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#modalNCC">
                            <i class="bi bi-plus-circle"></i> Thêm nhanh
                        </button>
                    </label>
                    <select name="MaNhaCungCap" id="nccSelect" class="form-select" required>
                        <option value="">-- Chọn nhà cung cấp --</option>
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?= $s['MaNhaCungCap'] ?>" <?= ($s['MaNhaCungCap'] == $data['MaNhaCungCap']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['TenNhaCungCap']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-3">
                    <label class="form-label">Giới tính</label>
                    <select name="GioiTinh" class="form-select">
                        <option value="Unisex" <?= ($data['GioiTinh'] === 'Unisex') ? 'selected' : '' ?>>Unisex</option>
                        <option value="Nam"    <?= ($data['GioiTinh'] === 'Nam') ? 'selected' : '' ?>>Nam</option>
                        <option value="Nu"     <?= ($data['GioiTinh'] === 'Nu') ? 'selected' : '' ?>>Nữ</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Màu sắc <span id="mauSwatch" class="swatch" style="display:none"></span></label>
                    <select name="MauSac" id="mauSelect" class="form-select">
                        <option value="">-- Chọn màu --</option>
                        <?php foreach ($colorMap as $label => $hex): ?>
                            <option value="<?= htmlspecialchars($label) ?>" <?= ($data['MauSac'] === $label) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="__custom__">Tự nhập...</option>
                    </select>
                    <input type="text" id="mauCustom" class="form-control mt-2 d-none" placeholder="Nhập tên màu...">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Chất liệu</label>
                    <input type="text" name="ChatLieu" class="form-control" placeholder="VD: Da, Vải..." 
                           value="<?= htmlspecialchars($data['ChatLieu']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Kiểu dáng</label>
                    <input type="text" name="KieuDang" class="form-control" placeholder="VD: Balo, Túi tote..." 
                           value="<?= htmlspecialchars($data['KieuDang']) ?>">
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <label class="form-label">Bảo hành (tháng)</label>
                    <input type="number" name="ThoiGianBaoHanh" class="form-control" min="0" 
                           value="<?= htmlspecialchars($data['ThoiGianBaoHanh']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Khuyến mãi (tuỳ chọn)</label>
                    <select name="MaKhuyenMai" class="form-select">
                        <option value="">-- Không áp dụng --</option>
                        <?php foreach ($promos as $km): ?>
                            <option value="<?= $km['MaKhuyenMai'] ?>" <?= ($data['MaKhuyenMai'] == $km['MaKhuyenMai']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($km['TenKhuyenMai']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mt-3">
                <label class="form-label">Trạng thái</label>
                <select id="statusSelect" name="TrangThai" class="form-select">
                    <option value="ConHang"  <?= ($data['TrangThai'] === 'ConHang') ? 'selected' : '' ?>>Còn Hàng</option>
                    <option value="HetHang"  <?= ($data['TrangThai'] === 'HetHang') ? 'selected' : '' ?>>Hết Hàng</option>
                    <option value="NgungBan" <?= ($data['TrangThai'] === 'NgungBan') ? 'selected' : '' ?>>Ngừng Bán</option>
                </select>
            </div>

            <div class="mt-3">
                <label class="form-label">Mô tả</label>
                <textarea name="MoTa" rows="4" class="form-control"><?= htmlspecialchars($data['MoTa']) ?></textarea>
            </div>

            <div class="mt-3">
                <label class="form-label">Hình ảnh chính</label>
                <input type="file" name="HinhAnhChinh" class="form-control">
            </div>

            <div class="mt-3">
                <label class="form-label">Hình ảnh phụ (gallery)</label>
                <input type="file" name="HinhAnhPhu[]" class="form-control" multiple>
                <small class="text-muted">Giữ Ctrl để chọn nhiều ảnh.</small>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Thêm sản phẩm</button>
                <a href="danhsachsanpham.php" class="btn btn-outline-secondary">Danh sách sản phẩm</a>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalNCC" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="quickNccForm">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-building-add"></i> Thêm nhà cung cấp</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?= csrf_field() ?>
                <input type="hidden" name="__quick_ncc" value="1">
                <div class="mb-2">
                    <label class="form-label">Tên NCC <span class="text-danger">*</span></label>
                    <input type="text" name="TenNhaCungCap" class="form-control" required>
                </div>
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="Email" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">SĐT</label><input type="text" name="SDT" class="form-control"></div>
                </div>
                <div class="mt-2"><label class="form-label">Địa chỉ</label><input type="text" name="DiaChi" class="form-control"></div>
                <div class="mt-2"><label class="form-label">Mô tả</label><textarea name="MoTa" class="form-control" rows="2"></textarea></div>
                <div class="mt-2">
                    <label class="form-label">Trạng thái</label>
                    <select name="TrangThai" class="form-select">
                        <option value="HoatDong">Hoạt động</option>
                        <option value="NgungHopTac">Ngừng hợp tác</option>
                    </select>
                </div>
                <div class="alert alert-danger d-none mt-3" id="nccErr"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Huỷ</button>
                <button class="btn btn-primary" type="submit">Lưu NCC</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalDM" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="quickDmForm">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-tags"></i> Thêm danh mục</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?= csrf_field() ?>
                <input type="hidden" name="__quick_dm" value="1">
                <div class="mb-2">
                    <label class="form-label">Tên danh mục <span class="text-danger">*</span></label>
                    <input type="text" name="TenDanhMucSanPham" class="form-control" required>
                </div>
                <div class="mt-2"><label class="form-label">Mô tả</label><textarea name="MoTa" class="form-control" rows="2"></textarea></div>
                <div class="mt-2">
                    <label class="form-label">Trạng thái</label>
                    <select name="TrangThai" class="form-select">
                        <option value="HoatDong">Hoạt động</option>
                        <option value="NgungHoatDong">Ngừng hoạt động</option>
                    </select>
                </div>
                <div class="alert alert-danger d-none mt-3" id="dmErr"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary" type="submit">Lưu</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const COLOR_MAP = <?= json_encode($colorMap, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
    const mauSelect = document.getElementById('mauSelect');
    const mauCustom = document.getElementById('mauCustom');
    const mauSwatch = document.getElementById('mauSwatch');

    // Xử lý hiển thị màu
    function setSwatch(val) {
        if (!val) { mauSwatch.style.display = 'none'; return; }
        let hex = COLOR_MAP[val] || (/^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(val) ? val : null);
        if (hex) {
            mauSwatch.style.display = 'inline-block';
            mauSwatch.style.background = hex;
        } else {
            mauSwatch.style.display = 'none';
        }
    }

    mauSelect.addEventListener('change', () => {
        if (mauSelect.value === '__custom__') {
            mauCustom.classList.remove('d-none');
            mauCustom.focus();
            setSwatch(mauCustom.value.trim());
        } else {
            mauCustom.classList.add('d-none');
            mauCustom.value = '';
            setSwatch(mauSelect.value);
        }
    });

    mauCustom.addEventListener('input', () => setSwatch(mauCustom.value.trim()));
    
    // Init Swatch
    setSwatch(mauSelect.value || "<?= addslashes($data['MauSac']) ?>");

    // Đồng bộ trạng thái tồn kho
    const qtyInput = document.getElementById('qtyInput');
    const statusSelect = document.getElementById('statusSelect');
    qtyInput.addEventListener('input', () => {
        if (statusSelect.value === 'NgungBan') return;
        statusSelect.value = (parseInt(qtyInput.value || '0', 10) === 0) ? 'HetHang' : 'ConHang';
    });

    // Helper: Xử lý Form AJAX
    async function handleQuickAdd(formId, errorBoxId, selectId, modalId) {
        const form = document.getElementById(formId);
        const errorBox = document.getElementById(errorBoxId);
        const select = document.getElementById(selectId);
        
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            errorBox.classList.add('d-none');
            
            try {
                const res = await fetch(location.href, { method: 'POST', body: new FormData(form) });
                const json = await res.json();
                
                if (!json.ok) {
                    errorBox.textContent = json.msg || 'Có lỗi xảy ra.';
                    errorBox.classList.remove('d-none');
                    return;
                }
                
                // Thêm option mới vào select và chọn nó
                const opt = document.createElement('option');
                opt.value = json.id;
                opt.textContent = json.name;
                select.appendChild(opt);
                select.value = json.id;
                
                bootstrap.Modal.getInstance(document.getElementById(modalId)).hide();
                form.reset();
            } catch (err) {
                errorBox.textContent = 'Lỗi kết nối máy chủ.';
                errorBox.classList.remove('d-none');
            }
        });
    }

    // Kích hoạt 2 form AJAX
    handleQuickAdd('quickNccForm', 'nccErr', 'nccSelect', 'modalNCC');
    handleQuickAdd('quickDmForm', 'dmErr', 'dmSelect', 'modalDM');
</script>
</body>
</html>