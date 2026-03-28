<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlytintuc.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$maNguoiDang = isset($_SESSION['user']['MaTaiKhoan']) ? (int)$_SESSION['user']['MaTaiKhoan'] : 0;
if ($maNguoiDang <= 0) {
    throw new PDOException('Không xác định được tài khoản đang đăng nhập để gán MaNguoiDang.');
}

/**
 * Upload 1 file ảnh
 */
function upload_image_single(array $file, string $prefix = 'tin_', string $subDir = 'tintuc'): ?string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','gif','webp'];
    if (!in_array($ext, $allowed, true)) {
        throw new PDOException('Định dạng ảnh không hợp lệ (chỉ jpg, jpeg, png, gif, webp).');
    }

    $baseDir   = __DIR__ . '/../uploads/';
    $uploadDir = $baseDir . $subDir . '/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }

    $fileName = $prefix . uniqid('', true) . '.' . $ext;
    $fullPath = $uploadDir . $fileName;

    if (!@move_uploaded_file($file['tmp_name'], $fullPath)) {
        throw new PDOException('Không thể lưu file ảnh.');
    }

    return 'uploads/' . $subDir . '/' . $fileName;
}

/**
 * Upload nhiều ảnh phụ (album) cho 1 bài viết
 */
function upload_extra_images_for_post(PDO $pdo, array $files, int $maTin): void
{
    if (!isset($files['name']) || !is_array($files['name'])) {
        return;
    }

    $count = count($files['name']);
    if ($count === 0) {
        return;
    }

    $stmtInsert = $pdo->prepare(
        "INSERT INTO tintuc_anh (MaTin, DuongDan, ChuThich)
         VALUES (:MaTin, :DuongDan, :ChuThich)"
    );

    for ($i = 0; $i < $count; $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK || $files['name'][$i] === '') {
            continue;
        }

        $file = [
            'name'     => $files['name'][$i],
            'type'     => $files['type'][$i],
            'tmp_name' => $files['tmp_name'][$i],
            'error'    => $files['error'][$i],
            'size'     => $files['size'][$i],
        ];

        $duongDan = upload_image_single($file, 'tin_extra_' . $maTin . '_', 'tintuc');
        if ($duongDan === null) {
            continue;
        }

        $paramsImg = [
            ':MaTin'    => $maTin,
            ':DuongDan' => $duongDan,
            ':ChuThich' => null,
        ];

        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($stmtInsert, $paramsImg, 'Thêm ảnh phụ cho tin tức', 'quanlytintuc.php');
        } else {
            $stmtInsert->execute($paramsImg);
        }
    }
}

/* =========== XỬ LÝ POST =========== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';
    $maTin  = isset($_POST['MaTin']) ? (int)$_POST['MaTin'] : 0;

    $tieuDe    = trim($_POST['TieuDe']   ?? '');
    $tomTat    = trim($_POST['TomTat']   ?? '');
    $noiDung   = (string)($_POST['NoiDung'] ?? '');
    $trangThai = trim($_POST['TrangThai'] ?? 'Dang_Hien_Thi');

    if ($tieuDe === '') {
        throw new PDOException('Tiêu đề tin tức không được để trống.');
    }
    if ($noiDung === '') {
        throw new PDOException('Nội dung tin tức không được để trống.');
    }
    if (!in_array($trangThai, ['Nha_Ban','Dang_Hien_Thi'], true)) {
        throw new PDOException('Trạng thái tin tức không hợp lệ.');
    }

    // Ảnh đại diện
    $anhDaiDien = null;
    $hasNewImage = false;
    if (isset($_FILES['AnhDaiDien']) && $_FILES['AnhDaiDien']['error'] === UPLOAD_ERR_OK) {
        $anhDaiDien = upload_image_single($_FILES['AnhDaiDien'], 'tin_cover_', 'tintuc');
        $hasNewImage = true;
    }

    $backUrl = 'quanlytintuc.php';

    /* ===== THÊM ===== */
    if ($action === 'add') {
        $sql = "INSERT INTO tintuc (TieuDe, TomTat, NoiDung, AnhDaiDien, MaNguoiDang, TrangThai)
                VALUES (:TieuDe, :TomTat, :NoiDung, :AnhDaiDien, :MaNguoiDang, :TrangThai)";
        $st  = $pdo->prepare($sql);
        $params = [
            ':TieuDe'      => $tieuDe,
            ':TomTat'      => $tomTat !== '' ? $tomTat : null,
            ':NoiDung'     => $noiDung,
            ':AnhDaiDien'  => $anhDaiDien,
            ':MaNguoiDang' => $maNguoiDang,
            ':TrangThai'   => $trangThai,
        ];
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, $params, 'Thêm tin tức', $backUrl);
        } else {
            $st->execute($params);
        }

        $maTinMoi = (int)$pdo->lastInsertId();

        if (isset($_FILES['AnhPhu'])) {
            upload_extra_images_for_post($pdo, $_FILES['AnhPhu'], $maTinMoi);
        }

        header('Location: quanlytintuc.php');
        exit();
    }

    /* ===== SỬA ===== */
    if ($action === 'edit' && $maTin > 0) {
        $sql = "UPDATE tintuc
                SET TieuDe = :TieuDe,
                    TomTat = :TomTat,
                    NoiDung = :NoiDung,
                    TrangThai = :TrangThai";
        $params = [
            ':TieuDe'    => $tieuDe,
            ':TomTat'    => $tomTat !== '' ? $tomTat : null,
            ':NoiDung'   => $noiDung,
            ':TrangThai' => $trangThai,
            ':MaTin'     => $maTin,
        ];
        if ($hasNewImage && $anhDaiDien !== null) {
            $sql .= ", AnhDaiDien = :AnhDaiDien";
            $params[':AnhDaiDien'] = $anhDaiDien;
        }
        $sql .= " WHERE MaTin = :MaTin";

        $st = $pdo->prepare($sql);
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, $params, 'Cập nhật tin tức', $backUrl);
        } else {
            $st->execute($params);
        }

        if (isset($_FILES['AnhPhu'])) {
            upload_extra_images_for_post($pdo, $_FILES['AnhPhu'], $maTin);
        }

        header('Location: quanlytintuc.php');
        exit();
    }

    /* ===== XÓA ===== */
    if ($action === 'delete' && $maTin > 0) {
        $sql = "DELETE FROM tintuc WHERE MaTin = :id";
        $st  = $pdo->prepare($sql);
        $params = [':id' => $maTin];
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, $params, 'Xóa tin tức', $backUrl);
        } else {
            $st->execute($params);
        }

        header('Location: quanlytintuc.php');
        exit();
    }
}

/* =========== LỌC DANH SÁCH =========== */
$keyword      = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$filterStatus = isset($_GET['status'])  ? trim((string)$_GET['status'])  : '';

$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (t.TieuDe LIKE :kw OR t.TomTat LIKE :kw)";
    $params[':kw'] = '%' . $keyword . '%';
}
if ($filterStatus !== '' && in_array($filterStatus, ['Nha_Ban','Dang_Hien_Thi'], true)) {
    $where .= " AND t.TrangThai = :st";
    $params[':st'] = $filterStatus;
}

$sqlList = "SELECT t.*, tk.TenDangNhap
            FROM tintuc t
            LEFT JOIN taikhoan tk ON t.MaNguoiDang = tk.MaTaiKhoan
            $where
            ORDER BY t.NgayDang DESC, t.MaTin DESC";
$stList = $pdo->prepare($sqlList);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stList, $params, 'Xem danh sách tin tức', 'quanlytintuc.php');
} else {
    $stList->execute($params);
}
$posts = $stList->fetchAll(PDO::FETCH_ASSOC) ?: [];

?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý Tin tức & Khuyến mãi</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body {
      min-height:100vh;
      display:flex;
      flex-direction:row;
      background:#f8f9fa;
    }
    .main-content { 
      flex:1; 
      min-width:0;
    }
    .filter-area {
      background:#fff;
      padding:10px 15px;
      border-radius:5px;
    }
    .cover-thumb {
      width: 80px;
      height: 60px;
      object-fit: cover;
      border-radius: 4px;
      border:1px solid #dee2e6;
    }
    .format-helper {
      background:#f8f9fa;
      border:1px dashed #ced4da;
      border-radius:6px;
      padding:10px 12px;
      font-size: .85rem;
      margin-top: .75rem;
    }
    .format-helper code {
      background: #e9ecef;
      padding: 2px 4px;
      border-radius: 4px;
      font-size: .8rem;
    }

    /* Modal body + nút cuộn */
    #postModal .modal-body {
      position: relative;
    }
    .modal-scroll-nav {
      position: absolute;
      right: 12px;
      bottom: 12px;
      display: flex;
      flex-direction: column;
      gap: 6px;
      z-index: 10;
    }
    .modal-scroll-nav .btn {
      padding: 4px 8px;
      border-radius: 999px;
      font-size: .75rem;
      opacity: 0.85;
    }
    .modal-scroll-nav .btn:hover {
      opacity: 1;
    }

    /* Chiều cao modal cho màn hình vừa & nhỏ (đảm bảo luôn scroll được) */
    .modal-dialog.modal-xl.modal-dialog-scrollable .modal-body {
      max-height: calc(100vh - 180px);
      overflow-y: auto;
    }

    @media (max-width: 991.98px) {
      .modal-dialog.modal-xl {
        max-width: 95%;
        margin: .5rem auto;
      }
    }

    @media (max-width: 768px) {
      body {
        flex-direction: column;
      }
      .modal-dialog.modal-xl {
        max-width: 100%;
        margin: .5rem;
      }
      .format-helper {
        font-size: 0.8rem;
      }
    }

    @media (max-width: 575.98px) {
      .modal-dialog.modal-xl {
        margin: .25rem;
      }
      .modal-dialog.modal-xl.modal-dialog-scrollable .modal-body {
        max-height: calc(100vh - 150px);
      }
      .modal-scroll-nav {
        right: 8px;
        bottom: 8px;
      }
    }
  </style>
</head>
<body>

<?php require __DIR__ . '/sidebar.php'; ?>

<div class="main-content">
  <div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h4 class="mb-0">Quản lý Tin tức & Khuyến mãi</h4>
      <div class="d-flex gap-2">
        <a href="javascript:void(0);" class="btn btn-primary btn-sm" onclick="openAddPostModal()">
          <i class="fa-solid fa-square-plus me-1"></i> Thêm bài viết
        </a>
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">
          <i class="fas fa-arrow-left"></i> Quay lại Dashboard
        </a>
      </div>
    </div>

    <!-- Lọc -->
    <div class="filter-area mb-3">
      <form class="row g-3 align-items-end" method="GET" action="quanlytintuc.php">
        <div class="col-md-6">
          <label class="form-label" for="keyword">Từ khóa</label>
          <input type="text" id="keyword" name="keyword" class="form-control"
                 placeholder="Nhập tiêu đề hoặc tóm tắt..."
                 value="<?= h($keyword) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label" for="status">Trạng thái</label>
          <select id="status" name="status" class="form-select">
            <option value="">-- Tất cả --</option>
            <option value="Dang_Hien_Thi" <?= $filterStatus==='Dang_Hien_Thi'?'selected':'' ?>>Đang hiển thị</option>
            <option value="Nha_Ban" <?= $filterStatus==='Nha_Ban'?'selected':'' ?>>Nháp</option>
          </select>
        </div>
        <div class="col-md-3">
          <button type="submit" class="btn btn-primary mt-3 mt-md-0">
            <i class="fa-solid fa-magnifying-glass"></i> Lọc
          </button>
          <a href="quanlytintuc.php" class="btn btn-outline-secondary mt-3 mt-md-0 ms-1">
            Đặt lại
          </a>
        </div>
      </form>
    </div>

    <!-- Bảng danh sách -->
    <div class="table-responsive">
      <table class="table table-bordered table-hover bg-white align-middle">
        <thead class="table-light">
          <tr>
            <th>STT</th>
            <th>Ảnh</th>
            <th>Tiêu đề</th>
            <th>Tóm tắt</th>
            <th>Người đăng</th>
            <th>Ngày đăng</th>
            <th>Trạng thái</th>
            <th width="130">Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$posts): ?>
          <tr>
            <td colspan="8" class="text-center text-muted py-3">Chưa có bài viết nào.</td>
          </tr>
        <?php else: ?>
          <?php $stt = 1; ?>
          <?php foreach ($posts as $row): ?>
            <tr>
              <td><?= $stt++ ?></td>
              <td>
                <?php if (!empty($row['AnhDaiDien'])): ?>
                  <img src="../<?= h($row['AnhDaiDien']) ?>" class="cover-thumb" alt="">
                <?php else: ?>
                  <span class="text-muted">Không có</span>
                <?php endif; ?>
              </td>
              <td><strong><?= h($row['TieuDe']) ?></strong></td>
              <td><small class="text-muted"><?= nl2br(h((string)$row['TomTat'])) ?></small></td>
              <td><?= h($row['TenDangNhap'] ?? 'N/A') ?></td>
              <td><small><?= h($row['NgayDang']) ?></small></td>
              <td>
                <?php if (($row['TrangThai'] ?? '') === 'Dang_Hien_Thi'): ?>
                  <span class="badge bg-success-subtle text-success">Đang hiển thị</span>
                <?php else: ?>
                  <span class="badge bg-warning-subtle text-warning">Nháp</span>
                <?php endif; ?>
              </td>
              <td>
                <button class="btn btn-sm btn-info text-white mb-1"
                        onclick='openEditPostModal(<?= json_encode($row, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>
                  <i class="fas fa-edit"></i>
                </button>
                <form method="POST" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="MaTin" value="<?= (int)$row['MaTin'] ?>">
                  <button class="btn btn-sm btn-danger"
                          onclick="return confirm('Xóa bài viết này?');">
                    <i class="fas fa-trash-alt"></i>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<!-- Modal Thêm/Sửa Tin tức (CHỈ 1 MODAL DUY NHẤT) -->
<div class="modal fade" id="postModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data" action="quanlytintuc.php">
        <?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title" id="postModalTitle">Thêm bài viết</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="action" id="post_action" value="add">
          <input type="hidden" name="MaTin" id="MaTin">

          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label">Tiêu đề <span class="text-danger">*</span></label>
              <input type="text" name="TieuDe" id="TieuDe" class="form-control" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Trạng thái</label>
              <select name="TrangThai" id="TrangThai" class="form-select">
                <option value="Dang_Hien_Thi">Đang hiển thị</option>
                <option value="Nha_Ban">Nháp</option>
              </select>
            </div>

            <div class="col-md-8">
              <label class="form-label">Tóm tắt</label>
              <textarea name="TomTat" id="TomTat" class="form-control" rows="3"
                        placeholder="Viết vài dòng tóm tắt ngắn gọn nội dung chính..."></textarea>
            </div>
            <div class="col-md-4">
              <label class="form-label">Ảnh đại diện</label>
              <input type="file" name="AnhDaiDien" id="AnhDaiDien" class="form-control"
                     accept=".jpg,.jpeg,.png,.gif,.webp">
              <div class="form-text">Nếu không chọn, khi sửa bài sẽ giữ nguyên ảnh cũ.</div>
            </div>

            <div class="col-12">
              <label class="form-label">Ảnh phụ (album trong bài viết)</label>
              <input type="file" name="AnhPhu[]" id="AnhPhu" class="form-control"
                     accept=".jpg,.jpeg,.png,.gif,.webp" multiple>
              <div class="form-text">
                Bạn có thể chọn <strong>1 hoặc nhiều ảnh</strong>. Những ảnh này sẽ hiển thị như một
                album / bộ sưu tập trong nội dung bài viết (trang chi tiết tin tức).
              </div>
            </div>

            <div class="col-12">
              <label class="form-label">Nội dung (HTML / mô tả chi tiết) <span class="text-danger">*</span></label>
              <textarea name="NoiDung" id="NoiDung" class="form-control" rows="10"
                        placeholder="Bạn có thể gõ nội dung bình thường. Nếu muốn xuống dòng, gạch đầu dòng... hãy xem phần Gợi ý định dạng bên dưới."></textarea>

              <!-- Gợi ý định dạng -->
              <div class="format-helper mt-2">
                <strong>Gợi ý định dạng nội dung (cho người không rành HTML):</strong>
                <div class="mt-2">
                  <ul class="mb-2">
                    <li><strong>Tiêu đề lớn của trang</strong> đã được lấy từ ô <em>Tiêu đề</em> phía trên.
                        Trong phần nội dung bạn nên dùng <code>&lt;h2&gt;</code>, <code>&lt;h3&gt;</code> cho các tiêu đề nhỏ.</li>
                  </ul>
                  <div class="row g-2">
                    <div class="col-md-6">
                      <p class="mb-1"><span class="badge bg-secondary">Tiêu đề nhỏ (H2)</span></p>
                      <code>&lt;h2&gt;Cách bảo quản túi da&lt;/h2&gt;</code>
                      <p class="mb-0 mt-1 text-muted">Dùng cho các mục lớn trong bài (phần 1, phần 2...).</p>
                    </div>
                    <div class="col-md-6">
                      <p class="mb-1"><span class="badge bg-secondary">Tiêu đề con (H3)</span></p>
                      <code>&lt;h3&gt;1. Không phơi nắng trực tiếp&lt;/h3&gt;</code>
                      <p class="mb-0 mt-1 text-muted">Dùng cho tiêu đề nhỏ bên trong từng phần.</p>
                    </div>
                  </div>

                  <hr class="my-2">

                  <div class="row g-2">
                    <div class="col-md-6">
                      <p class="mb-1"><span class="badge bg-secondary">Đoạn văn (P)</span></p>
                      <code>&lt;p&gt;Nội dung đoạn văn của bạn...&lt;/p&gt;</code>
                      <p class="mb-0 mt-1 text-muted">Mỗi đoạn nên đặt trong 1 cặp &lt;p&gt;...&lt;/p&gt; để dễ đọc.</p>
                    </div>
                    <div class="col-md-6">
                      <p class="mb-1"><span class="badge bg-secondary">In đậm / in nghiêng</span></p>
                      <code>&lt;strong&gt;chữ in đậm&lt;/strong&gt;</code><br>
                      <code>&lt;em&gt;chữ in nghiêng&lt;/em&gt;</code>
                      <p class="mb-0 mt-1 text-muted">Dùng để nhấn mạnh từ khóa quan trọng.</p>
                    </div>
                  </div>

                  <hr class="my-2">

                  <div class="row g-2">
                    <div class="col-md-6">
                      <p class="mb-1"><span class="badge bg-secondary">Danh sách gạch đầu dòng</span></p>
                      <code>
                        &lt;ul&gt;<br>
                        &nbsp;&nbsp;&lt;li&gt;Dòng 1&lt;/li&gt;<br>
                        &nbsp;&nbsp;&lt;li&gt;Dòng 2&lt;/li&gt;<br>
                        &lt;/ul&gt;
                      </code>
                      <p class="mb-0 mt-1 text-muted">Dùng khi bạn cần liệt kê nhiều ý.</p>
                    </div>
                    <div class="col-md-6">
                      <p class="mb-1"><span class="badge bg-secondary">Chèn link</span></p>
                      <code>&lt;a href="https://dreambag.vn"&gt;Xem thêm tại DreamBag&lt;/a&gt;</code>
                      <p class="mb-0 mt-1 text-muted">Dùng để dẫn khách sang trang sản phẩm / khuyến mãi.</p>
                    </div>
                  </div>

                  <p class="mt-2 mb-0 text-muted">
                    Nếu bạn không muốn dùng thẻ HTML, có thể chỉ gõ nội dung bình thường.
                    Hệ thống vẫn hiển thị, chỉ là không có tiêu đề to/nhỏ, in đậm, gạch đầu dòng rõ ràng như ví dụ trên.
                  </p>
                </div>
              </div>
            </div>
          </div>

          <!-- Nút cuộn trong modal -->
          <div class="modal-scroll-nav">
            <button type="button"
                    class="btn btn-light border shadow-sm"
                    title="Lên đầu nội dung"
                    onclick="scrollPostModal('top')">
              <i class="fa-solid fa-arrow-up"></i>
            </button>
            <button type="button"
                    class="btn btn-light border shadow-sm"
                    title="Xuống cuối nội dung"
                    onclick="scrollPostModal('bottom')">
              <i class="fa-solid fa-arrow-down"></i>
            </button>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-success">Lưu</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openAddPostModal() {
  const modalEl = document.getElementById('postModal');
  const modal   = new bootstrap.Modal(modalEl);

  document.getElementById('postModalTitle').innerText = 'Thêm bài viết';
  document.getElementById('post_action').value = 'add';
  document.getElementById('MaTin').value = '';

  document.getElementById('TieuDe').value = '';
  document.getElementById('TomTat').value = '';
  document.getElementById('NoiDung').value = '';
  document.getElementById('TrangThai').value = 'Dang_Hien_Thi';
  document.getElementById('AnhDaiDien').value = '';
  document.getElementById('AnhPhu').value = '';

  const body = modalEl.querySelector('.modal-body');
  if (body) body.scrollTop = 0;

  modal.show();
}

function openEditPostModal(data) {
  const modalEl = document.getElementById('postModal');
  const modal   = new bootstrap.Modal(modalEl);

  document.getElementById('postModalTitle').innerText = 'Chỉnh sửa bài viết';
  document.getElementById('post_action').value = 'edit';
  document.getElementById('MaTin').value = data.MaTin;

  document.getElementById('TieuDe').value = data.TieuDe || '';
  document.getElementById('TomTat').value = data.TomTat || '';
  document.getElementById('NoiDung').value = data.NoiDung || '';
  document.getElementById('TrangThai').value = data.TrangThai || 'Dang_Hien_Thi';

  // reset input file
  document.getElementById('AnhDaiDien').value = '';
  document.getElementById('AnhPhu').value = '';

  const body = modalEl.querySelector('.modal-body');
  if (body) body.scrollTop = 0;

  modal.show();
}

// Cuộn lên / xuống trong modal tin tức
function scrollPostModal(direction) {
  const body = document.querySelector('#postModal .modal-body');
  if (!body) return;

  if (direction === 'top') {
    body.scrollTo({ top: 0, behavior: 'smooth' });
  } else {
    body.scrollTo({ top: body.scrollHeight, behavior: 'smooth' });
  }
}
</script>
</body>
</html>
