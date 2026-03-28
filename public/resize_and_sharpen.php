<?php
// ==========================================
// CẤU HÌNH HỆ THỐNG
// ==========================================
ini_set('memory_limit', '1024M'); 
set_time_limit(600); 

// CẤU HÌNH ĐƯỜNG DẪN
$uploadDir = 'uploads/original/'; // Thư mục tạm

// ĐƯỜNG DẪN TUYỆT ĐỐI TRÊN WINDOWS ĐẾN THƯ MỤC DESKTOP
$processedDir = 'C:\\Users\\huukh\\Desktop\\Ảnh sản phẩm(đã sửa)\\'; 
$targetSize = 2560;                     

if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

if (!is_dir($processedDir)) {
    if (!@mkdir($processedDir, 0777, true)) {
        die("<div style='color:red; padding:20px; border:2px solid red; text-align:center; font-family: sans-serif;'>
            <h1>⚠️ LỖI QUYỀN TRUY CẬP!</h1>
            <p>Vui lòng tạo thư mục này thủ công trên Desktop và cấp quyền 'Write' cho Everyone:<br> <strong>$processedDir</strong></p>
            </div>");
    }
}


// ==========================================
// HÀM XỬ LÝ ẢNH CHÍNH (ĐÃ THÊM AVIF)
// ==========================================
function processImage($filePath, $targetSize, $processedDir) {
    $imageInfo = getimagesize($filePath);
    if (!$imageInfo) return array(false, "Không phải file ảnh hợp lệ.");

    list($width, $height, $type) = $imageInfo;

    // --- PHẦN THAY ĐỔI: THÊM CHECK AVIF ---
    switch ($type) {
        case IMAGETYPE_JPEG: $source = imagecreatefromjpeg($filePath); break;
        case IMAGETYPE_PNG: $source = imagecreatefrompng($filePath); break;
        case IMAGETYPE_GIF: $source = imagecreatefromgif($filePath); break;
        // Hỗ trợ WebP
        case IMAGETYPE_WEBP:
            if (function_exists('imagecreatefromwebp')) {
                $source = imagecreatefromwebp($filePath);
            } else { return array(false, "Server chưa bật hỗ trợ WebP."); }
            break;
        // Hỗ trợ AVIF (Mới thêm)
        // IMAGETYPE_AVIF chỉ có sẵn từ PHP 8.1
        case (defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : -1):
            if (function_exists('imagecreatefromavif')) {
                $source = imagecreatefromavif($filePath);
            } else { 
                return array(false, "Server PHP của bạn chưa hỗ trợ đọc file AVIF (Cần PHP 8.1+ và GD enabled)."); 
            }
            break;
        default: 
            return array(false, "Định dạng ảnh không được hỗ trợ.");
    }
    // ----------------------------------

    if (!$source) return array(false, "Lỗi khi đọc file ảnh gốc.");

    // 1. Resize & Căn giữa
    $ratio = min($targetSize / $width, $targetSize / $height);
    $newWidth = round($width * $ratio);
    $newHeight = round($height * $ratio);
    
    $finalImage = imagecreatetruecolor($targetSize, $targetSize);
    $white = imagecolorallocate($finalImage, 255, 255, 255);
    imagefill($finalImage, 0, 0, $white);

    $dstX = round(($targetSize - $newWidth) / 2);
    $dstY = round(($targetSize - $newHeight) / 2);
    imagecopyresampled($finalImage, $source, $dstX, $dstY, 0, 0, $newWidth, $newHeight, $width, $height);

    // 2. Làm nét (Mạnh tay)
    $sharpenMatrix = array(array(-1, -1, -1), array(-1, 16, -1), array(-1, -1, -1));
    $divisor = 8; 
    imageconvolution($finalImage, $sharpenMatrix, $divisor, 0);
    imageconvolution($finalImage, $sharpenMatrix, $divisor, 0);

    // 3. Lưu file (Luôn là JPG)
    $newName = 'processed_' . time() . '_' . rand(100,999) . '.jpg';
    $processedFilePath = $processedDir . $newName;

    if (imagejpeg($finalImage, $processedFilePath, 100)) { 
        imagedestroy($source); imagedestroy($finalImage);
        return array(true, $newName);
    } else {
        imagedestroy($source); imagedestroy($finalImage);
        return array(false, "Lỗi khi ghi file vào thư mục đích trên Desktop.");
    }
}


// ==========================================
// XỬ LÝ FORM UPLOAD (GIỮ NGUYÊN)
// ==========================================
$results = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['images'])) {
    $totalFiles = count($_FILES['images']['name']);
    for ($i = 0; $i < $totalFiles; $i++) {
        $fileName = $_FILES['images']['name'][$i];
        $fileTmpName = $_FILES['images']['tmp_name'][$i];
        $fileError = $_FILES['images']['error'][$i];
        if (empty($fileName)) continue;
        if ($fileError === UPLOAD_ERR_OK) {
            $uploadPath = $uploadDir . time() . '_' . basename($fileName);
            if (move_uploaded_file($fileTmpName, $uploadPath)) {
                list($success, $savedFileName) = processImage($uploadPath, $targetSize, $processedDir);
                if ($success) {
                    $results[] = "<li style='color:green;'><strong>$fileName</strong>: ✅ Đã lưu thành công <strong>$savedFileName</strong> (JPG) vào Desktop.</li>";
                } else {
                    $results[] = "<li style='color:red;'><strong>$fileName</strong>: ❌ Lỗi - $savedFileName</li>";
                }
                unlink($uploadPath); 
            } else { $results[] = "<li style='color:red;'>Lỗi di chuyển file tạm: $fileName</li>"; }
        } else { if ($fileError != 4) $results[] = "<li style='color:red;'>Lỗi upload ($fileError): $fileName</li>"; }
    }
    if (empty($results) && $totalFiles > 0 && !empty($_FILES['images']['name'][0])) { $results[] = "<li>Có lỗi không xác định.</li>"; }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Fix Ảnh All-in-One -> JPG Desktop</title>
    <style>
        body { font-family: sans-serif; padding: 30px; background: #f0f2f5; color: #333; }
        .container { max-width: 800px; margin: 0 auto; background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        h1 { text-align: center; }
        .info-box { background: #e2e6ea; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 5px solid #007BFF; word-break: break-all;}
        .upload-area { border: 3px dashed #ccc; padding: 40px; text-align: center; border-radius: 8px; margin-bottom: 20px; background: #fafafa; transition: border-color 0.3s; }
        .upload-area:hover { border-color: #007BFF; }
        input[type="file"] { display: none; }
        .custom-file-upload { border: 2px solid #007BFF; display: inline-block; padding: 12px 24px; cursor: pointer; background: #e7f1ff; border-radius: 5px; font-weight: bold; color: #007BFF; transition: all 0.3s;}
        .custom-file-upload:hover { background: #007BFF; color: white; }
        button { background: #6f42c1; color: white; padding: 15px 24px; border: none; border-radius: 5px; cursor: pointer; font-size: 18px; width: 100%; font-weight: bold; transition: background 0.3s;}
        button:hover { background: #5a32a3; }
        .results { margin-top: 30px; }
        .results ul { list-style-type: none; padding: 0; }
        .results li { margin-bottom: 10px; padding: 15px; background: #f8f9fa; border-radius: 8px; border-left: 5px solid #ccc; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
    </style>
</head>
<body>
    <div class="container">
        <h1>Tool Xử Lý Ảnh Đa Năng</h1>
        
        <div class="info-box">
            <strong>📂 Thư mục lưu ảnh (JPG):</strong><br>
            <code><?php echo $processedDir; ?></code>
        </div>

        <form method="POST" enctype="multipart/form-data">
            <div class="upload-area">
                <label for="fileInput" class="custom-file-upload">📁 Chọn ảnh (JPG, PNG, GIF, WebP, AVIF)</label>
                <input type="file" name="images[]" id="fileInput" multiple required accept="image/png, image/jpeg, image/gif, image/webp, image/avif">
                <p id="file-count">Chưa chọn file nào</p>
            </div>
            <button type="submit">💾 Xử lý và Lưu xuống Desktop</button>
        </form>

        <?php if (!empty($results)): ?>
            <div class="results">
                <h3>Kết quả:</h3>
                <ul><?php foreach ($results as $result) { echo $result; } ?></ul>
            </div>
        <?php endif; ?>
    </div>
    <script>
        document.getElementById('fileInput').addEventListener('change', function(e) {
            var count = e.target.files.length;
            document.getElementById('file-count').textContent = count > 0 ? 'Đã chọn: ' + count + ' file' : 'Chưa chọn file nào';
        });
    </script>
</body>
</html>