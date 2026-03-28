<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/* 
   1. CONFIG & HELPERS
    */

const UPLOAD_DIR = __DIR__ . '/../images';
const ALLOWED_EXTS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

// Bật handler lỗi toàn cục
$backUrl = 'danhsachsanpham.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page($backUrl, 15);
}

/**
 * Helper: Xử lý upload file (Trả về tên file mới hoặc null nếu không upload)
 */
function handleFileUpload(array $fileInfo, string $prefix = 'sp_'): ?string {
    if ($fileInfo['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($fileInfo['error'] !== UPLOAD_ERR_OK) throw new Exception('Lỗi upload file: ' . $fileInfo['error']);

    $ext = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTS, true)) throw new Exception('Định dạng ảnh không hỗ trợ.');

    if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0775, true);

    $newFileName = uniqid($prefix, true) . '.' . $ext;
    $destPath = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $newFileName;

    if (!move_uploaded_file($fileInfo['tmp_name'], $destPath)) throw new Exception('Không thể lưu file.');

    return $newFileName;
}

/* 
   2. LOAD DATA (Current Product & Master Data)
    */

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { header("Location: danhsachsanpham.php"); exit(); }

// 2.1 Load Sản phẩm hiện tại
$stmt = $pdo->prepare("SELECT * FROM sanpham WHERE MaSanPham = ?");
$stmt->execute([$id]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) { header("Location: danhsachsanpham.php"); exit(); }

// 2.2 Load Hình ảnh phụ
$stmtImg = $pdo->prepare("SELECT MaHinh, DuongDan, AltText, ThuTu FROM hinhanhsanpham WHERE MaSanPham = ? AND TrangThai = 'HienThi' ORDER BY ThuTu, MaHinh");
$stmtImg->execute([$id]);
$galleryImages = $stmtImg->fetchAll(PDO::FETCH_ASSOC);

// 2.3 Load Master Data (Danh mục, NCC, KM)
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
   3. FORM HANDLER (Update)
    */

$errors = [];

// Map dữ liệu DB vào biến $data để fill form
$data = [
    'TenSanPham'       => $product['TenSanPham'],
    'Gia'              => (float)$product['Gia'],
    'SoLuong'          => (int)$product['SoLuong'],
    'MaDanhMucSanPham' => $product['MaDanhMucSanPham'],
    'MaNhaCungCap'     => $product['MaNhaCungCap'],
    'ThoiGianBaoHanh'  => $product['ThoiGianBaoHanh'] ?? 12,
    'MaKhuyenMai'      => $product['MaKhuyenMai'],
    'TrangThai'        => $product['TrangThai'],
    'MoTa'             => $product['MoTa'],
    'MauSac'           => $product['MauSac'],
    'GioiTinh'         => $product['GioiTinh'],
    'ChatLieu'         => $product['ChatLieu'] ?? '',
    'KieuDang'         => $product['KieuDang'] ?? ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // 3.1. Thu thập dữ liệu POST (ghi đè $data để hiển thị lại nếu lỗi)
    $fields = array_keys($data);
    foreach ($fields as $field) {
        if (isset($_POST[$field])) $data[$field] = trim((string)$_POST[$field]);
    }

    // 3.2. Validate
    if ($data['TenSanPham'] === '') $errors[] = 'Tên sản phẩm là bắt buộc.';
    if ($data['Gia'] <= 0) $errors[] = 'Giá phải lớn hơn 0.';
    if ($data['SoLuong'] < 0) $errors[] = 'Số lượng không được âm.';
    if (empty($data['MaDanhMucSanPham'])) $errors[] = 'Chưa chọn danh mục.';
    if (empty($data['MaNhaCungCap'])) $errors[] = 'Chưa chọn nhà cung cấp.';

    // Logic nghiệp vụ phụ
    $maKM = (!empty($data['MaKhuyenMai']) && ctype_digit((string)$data['MaKhuyenMai'])) ? (int)$data['MaKhuyenMai'] : null;
    
    // Auto Update Trạng thái (trừ khi đang chọn Ngừng Bán)
    if ($data['TrangThai'] !== 'NgungBan') {
        $data['TrangThai'] = ($data['SoLuong'] == 0) ? 'HetHang' : 'ConHang';
    }

    // 3.3. Xử lý File
    $hinhAnhChinh = $product['HinhAnhChinh']; // Mặc định giữ ảnh cũ
    $newGalleryItems = [];

    if (empty($errors)) {
        try {
            // Upload ảnh chính mới (nếu có)
            if (isset($_FILES['HinhAnhChinh'])) {
                $uploadedMain = handleFileUpload($_FILES['HinhAnhChinh'], 'sp_');
                if ($uploadedMain) $hinhAnhChinh = $uploadedMain;
            }

            // Upload ảnh phụ mới (Gallery)
            if (isset($_FILES['HinhAnhPhu']) && is_array($_FILES['HinhAnhPhu']['name'])) {
                $countFiles = count($_FILES['HinhAnhPhu']['name']);
                for ($i = 0; $i < $countFiles; $i++) {
                    $singleFile = [
                        'name'     => $_FILES['HinhAnhPhu']['name'][$i],
                        'type'     => $_FILES['HinhAnhPhu']['type'][$i],
                        'tmp_name' => $_FILES['HinhAnhPhu']['tmp_name'][$i],
                        'error'    => $_FILES['HinhAnhPhu']['error'][$i],
                        'size'     => $_FILES['HinhAnhPhu']['size'][$i]
                    ];
                    $uploadedSub = handleFileUpload($singleFile, 'sp_sub_');
                    if ($uploadedSub) {
                        $newGalleryItems[] = [
                            'file' => $uploadedSub,
                            'alt'  => $data['TenSanPham'] . ' - ảnh phụ',
                            'thuTu'=> $i + 1
                        ];
                    }
                }
            }
        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }
    }

    // 3.4. Update Database
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Update thông tin chính
            $sql = "UPDATE sanpham SET
                        TenSanPham=?, HinhAnhChinh=?, MauSac=?, ChatLieu=?, KieuDang=?, GioiTinh=?, 
                        SoLuong=?, Gia=?, MoTa=?, MaDanhMucSanPham=?, MaNhaCungCap=?, 
                        ThoiGianBaoHanh=?, MaKhuyenMai=?, TrangThai=?
                    WHERE MaSanPham=?";
            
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
                $data['TrangThai'],
                $id
            ]);

            // Xử lý Xóa ảnh phụ được chọn
            if (!empty($_POST['delete_img']) && is_array($_POST['delete_img'])) {
                $idsToDelete = array_map('intval', $_POST['delete_img']);
                if ($idsToDelete) {
                    $inQuery = implode(',', array_fill(0, count($idsToDelete), '?'));
                    // Soft delete (Chỉ set ẩn) hoặc Hard delete tùy logic của bạn. Ở đây set ẩn như code cũ.
                    $stmtDel = $pdo->prepare("UPDATE hinhanhsanpham SET TrangThai='An' WHERE MaSanPham=? AND MaHinh IN ($inQuery)");
                    $stmtDel->execute(array_merge([$id], $idsToDelete));
                }
            }

            // Xử lý Thêm ảnh phụ mới
            if (!empty($newGalleryItems)) {
                $stmtIns = $pdo->prepare("INSERT INTO hinhanhsanpham (MaSanPham, DuongDan, AltText, ThuTu, TrangThai) VALUES (?, ?, ?, ?, 'HienThi')");
                $baseOrder = count($galleryImages); // Tiếp nối thứ tự cũ
                foreach ($newGalleryItems as $idx => $item) {
                    $stmtIns->execute([$id, $item['file'], $item['alt'], $baseOrder + $idx + 1]);
                }
            }

            $pdo->commit();
            header("Location: danhsachsanpham.php");
            exit();

        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = "Lỗi CSDL: " . $e->getMessage();
        }
    }
}

include('sidebar.php');
?>

<div class="main-content flex-grow-1 bg-light">
    <style>
        .swatch { display: inline-block; width: 16px; height: 16px; border-radius: 4px; border: 1px solid #ccc; margin-left: 8px; vertical-align: -2px; }
        .thumb-img { width: 100%; height: 120px; object-fit: cover; border-radius: 6px; border: 1px solid #e9ecef; }
        .gallery-item { position: relative; }
    </style>

    <nav class="navbar navbar-light bg-white border-bottom">
        <div class="container-fluid"><span class="navbar-brand">Sửa sản phẩm #<?= (int)$id ?></span></div>
    </nav>

    <div class="container py-4">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach($errors as $er): ?><li><?= htmlspecialchars($er) ?></li><?php endforeach; ?>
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
                           value="<?= htmlspecialchars((string)$data['Gia']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Số lượng <span class="text-danger"
              style="cursor: help;" 
              data-bs-toggle="tooltip" 
              data-bs-placement="top" 
              title="Lưu ý: Nhập 0 hệ thống sẽ tự chuyển trạng thái thành 'Hết Hàng'. Nhập > 0 sẽ là 'Còn Hàng'.">
            <i class="bi bi-info-circle-fill"></i>
        </span></label>
                    <input type="number" id="qtyInput" name="SoLuong" class="form-control" min="0" required 
                           value="<?= htmlspecialchars((string)$data['SoLuong']) ?>">
                </div>
            </div>
            
                

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <label class="form-label">Danh mục <span class="text-danger">*</span></label>
                    <select name="MaDanhMucSanPham" class="form-select" required>
                        <option value="">-- Chọn danh mục --</option>
                        <?php foreach($categories as $c): ?>
                            <option value="<?= $c['MaDanhMucSanPham'] ?>" <?= ($c['MaDanhMucSanPham'] == $data['MaDanhMucSanPham']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['TenDanhMucSanPham']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Nhà cung cấp <span class="text-danger">*</span></label>
                    <select name="MaNhaCungCap" class="form-select" required>
                        <option value="">-- Chọn nhà cung cấp --</option>
                        <?php foreach($suppliers as $s): ?>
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
                        <option value="Nam"    <?= ($data['GioiTinh'] === 'Nam')    ? 'selected' : '' ?>>Nam</option>
                        <option value="Nu"     <?= ($data['GioiTinh'] === 'Nu')     ? 'selected' : '' ?>>Nữ</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Màu sắc <span id="mauSwatch" class="swatch" style="display:none"></span></label>
                    <select id="mauSelect" class="form-select">
                        <option value="">-- Chọn màu --</option>
                        <?php foreach ($colorMap as $label => $hex): ?>
                            <option value="<?= htmlspecialchars($label) ?>"><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                        <option value="__custom__">Tự nhập...</option>
                    </select>
                    <input type="text" id="mauCustom" class="form-control mt-2 d-none" placeholder="Nhập tên màu...">
                    <input type="hidden" name="MauSac" id="MauSacHidden" value="<?= htmlspecialchars($data['MauSac']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Chất liệu</label>
                    <input type="text" name="ChatLieu" class="form-control" value="<?= htmlspecialchars($data['ChatLieu']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Kiểu dáng</label>
                    <input type="text" name="KieuDang" class="form-control" value="<?= htmlspecialchars($data['KieuDang']) ?>">
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-4">
                    <label class="form-label">Bảo hành (tháng)</label>
                    <input type="number" name="ThoiGianBaoHanh" class="form-control" min="0" 
                           value="<?= htmlspecialchars((string)$data['ThoiGianBaoHanh']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Khuyến mãi</label>
                    <select name="MaKhuyenMai" class="form-select">
                        <option value="">-- Không áp dụng --</option>
                        <?php foreach($promos as $km): ?>
                            <option value="<?= $km['MaKhuyenMai'] ?>" <?= ($data['MaKhuyenMai'] == $km['MaKhuyenMai']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($km['TenKhuyenMai']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Trạng thái</label>
                    <select id="statusSelect" name="TrangThai" class="form-select">
                        <option value="ConHang"  <?= ($data['TrangThai'] === 'ConHang') ? 'selected' : '' ?>>Còn Hàng</option>
                        <option value="HetHang"  <?= ($data['TrangThai'] === 'HetHang') ? 'selected' : '' ?>>Hết Hàng</option>
                        <option value="NgungBan" <?= ($data['TrangThai'] === 'NgungBan') ? 'selected' : '' ?>>Ngừng Bán</option>
                    </select>
                    <small class="text-muted">Tự động cập nhật nếu không phải "Ngừng Bán".</small>
                </div>
            </div>

            <div class="mt-3">
                <label class="form-label">Mô tả</label>
                <textarea name="MoTa" rows="4" class="form-control"><?= htmlspecialchars($data['MoTa']) ?></textarea>
            </div>

            <div class="mt-3">
                <label class="form-label">Hình ảnh chính</label>
                <?php if (!empty($product['HinhAnhChinh'])): ?>
                    <div class="mb-2">
                        <img src="../images/<?= htmlspecialchars($product['HinhAnhChinh']) ?>" alt="Ảnh chính" 
                             style="width:120px; height:120px; object-fit:cover; border-radius:6px; border:1px solid #ccc;">
                    </div>
                <?php endif; ?>
                <input type="file" name="HinhAnhChinh" class="form-control">
                <small class="text-muted">Chọn file mới để thay thế ảnh cũ.</small>
            </div>

            <div class="mt-3">
                <label class="form-label">Hình ảnh phụ (Gallery)</label>
                <input type="file" name="HinhAnhPhu[]" class="form-control" multiple>
                
                <?php if (!empty($galleryImages)): ?>
                    <div class="mt-3 p-3 bg-white border rounded">
                        <p class="fw-bold mb-2 small text-uppercase text-muted">Ảnh hiện tại:</p>
                        <div class="row row-cols-2 row-cols-md-4 row-cols-lg-6 g-3">
                            <?php foreach($galleryImages as $img): ?>
                                <div class="col gallery-item">
                                    <div class="border rounded p-2 bg-light h-100 d-flex flex-column">
                                        <img src="../images/<?= htmlspecialchars($img['DuongDan']) ?>" class="thumb-img mb-2">
                                        <div class="mt-auto form-check">
                                            <input class="form-check-input" type="checkbox" name="delete_img[]" 
                                                   value="<?= $img['MaHinh'] ?>" id="del_<?= $img['MaHinh'] ?>">
                                            <label class="form-check-label small text-danger" for="del_<?= $img['MaHinh'] ?>">
                                                Xóa ảnh này
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-warning"><i class="bi bi-save"></i> Cập nhật</button>
                <a href="danhsachsanpham.php" class="btn btn-light">Hủy bỏ</a>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const COLOR_MAP = <?= json_encode($colorMap, JSON_UNESCAPED_UNICODE) ?>;
    const mauSelect = document.getElementById('mauSelect');
    const mauCustom = document.getElementById('mauCustom');
    const mauSwatch = document.getElementById('mauSwatch');
    const mauHidden = document.getElementById('MauSacHidden');

    function setSwatch(val){
        if (!val){ mauSwatch.style.display='none'; return; }
        let hex = COLOR_MAP[val] || ( /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(val) ? val : null );
        if (hex){ 
            mauSwatch.style.display='inline-block'; 
            mauSwatch.style.background = hex; 
        } else { 
            mauSwatch.style.display='none'; 
        }
    }

    // Init: Load màu hiện tại từ input hidden lên giao diện
    (function(){
        const old = mauHidden.value;
        if (old){
            if (COLOR_MAP[old]) {
                mauSelect.value = old;
            } else {
                mauSelect.value = '__custom__';
                mauCustom.classList.remove('d-none');
                mauCustom.value = old;
            }
            setSwatch(old);
        }
    })();

    mauSelect.addEventListener('change', ()=>{
        if (mauSelect.value === '__custom__'){
            mauCustom.classList.remove('d-none');
            mauCustom.focus();
            mauHidden.value = mauCustom.value.trim();
            setSwatch(mauHidden.value);
        } else {
            mauCustom.classList.add('d-none');
            mauCustom.value='';
            mauHidden.value = mauSelect.value;
            setSwatch(mauHidden.value);
        }
    });

    mauCustom.addEventListener('input', ()=> {
        mauHidden.value = mauCustom.value.trim();
        setSwatch(mauHidden.value);
    });
    
    // Auto Update Status (Sync logic)
    const qtyInput = document.getElementById('qtyInput');
    const statusSelect = document.getElementById('statusSelect');
    qtyInput.addEventListener('input', ()=>{
        if (statusSelect.value === 'NgungBan') return;
        statusSelect.value = (parseInt(qtyInput.value || '0', 10) === 0) ? 'HetHang' : 'ConHang';
    });
</script>
</body>
</html>