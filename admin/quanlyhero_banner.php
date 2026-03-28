<?php

declare(strict_types=1);


require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// Bật handler SQL toàn cục riêng cho trang này
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlyhero_banner.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

// Helper datetime-local
function dbToDatetimeLocal(?string $v): string {
    if (!$v || $v === '0000-00-00 00:00:00') return '';
    $t = strtotime($v);
    if ($t === false) return '';
    return date('Y-m-d\TH:i', $t);
}
function datetimeLocalToDb(string $v): ?string {
    $v = trim($v);
    if ($v === '') return null;
    // '2025-11-19T13:40' -> '2025-11-19 13:40:00'
    $v = str_replace('T', ' ', $v);
    if (strlen($v) === 16) $v .= ':00';
    return $v;
}

/*  XỬ LÝ POST (THÊM / SỬA / XÓA)  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';
    $maHero = isset($_POST['MaHero']) ? (int)$_POST['MaHero'] : 0;
    $backUrl = 'quanlyhero_banner.php';

    /*  XÓA  */
    if ($action === 'delete' && $maHero > 0) {
        $sql = "DELETE FROM hero_banner WHERE MaHero = :id";
        $st  = $pdo->prepare($sql);
        $params = [':id' => $maHero];

        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, $params, 'Xóa hero banner', $backUrl);
        } else {
            $st->execute($params);
        }
        header('Location: ' . $backUrl);
        exit();
    }

    //  CÁC CASE ADD / EDIT MỚI CẦN LẤY FIELD + VALIDATE 
    $trang      = trim($_POST['Trang']      ?? '');
    $tieuDe     = trim($_POST['TieuDe']     ?? '');
    $moTa       = trim($_POST['MoTa']       ?? '');
    $nut1_text  = trim($_POST['Nut1_Text']  ?? '');
    $nut1_link  = trim($_POST['Nut1_Link']  ?? '');
    $nut2_text  = trim($_POST['Nut2_Text']  ?? '');
    $nut2_link  = trim($_POST['Nut2_Link']  ?? '');
    $nut3_text  = trim($_POST['Nut3_Text']  ?? '');
    $nut3_link  = trim($_POST['Nut3_Link']  ?? '');
    $trangThai  = trim($_POST['TrangThai']  ?? 'HienThi');
    $thuTu      = isset($_POST['ThuTu']) ? (int)$_POST['ThuTu'] : 0;
    $ngayBD_in  = trim($_POST['NgayBatDau']  ?? '');
    $ngayKT_in  = trim($_POST['NgayKetThuc'] ?? '');

    $ngayBatDau  = datetimeLocalToDb($ngayBD_in);
    $ngayKetThuc = datetimeLocalToDb($ngayKT_in);

    if (!in_array($trang, ['TRANG_CHU','TUI','KINH'], true)) {
        throw new PDOException('Trang hero không hợp lệ.');
    }
    if ($tieuDe === '') {
        throw new PDOException('Tiêu đề hero không được để trống.');
    }
    if (!in_array($trangThai, ['HienThi','An'], true)) {
        throw new PDOException('Trạng thái hero không hợp lệ.');
    }

    // Upload ảnh nền nếu có
    $anhNen = null;
    $hasNewImage = false;
    if (isset($_FILES['AnhNen']) && $_FILES['AnhNen']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['AnhNen']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','gif','webp'];
        if (!in_array($ext, $allowed, true)) {
            throw new PDOException('Định dạng ảnh hero không hợp lệ (chỉ jpg, jpeg, png, gif, webp).');
        }
        $uploadDir = __DIR__ . '/../uploads/hero/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0777, true);
        }
        $fileName = 'hero_' . uniqid('', true) . '.' . $ext;
        if (!@move_uploaded_file($_FILES['AnhNen']['tmp_name'], $uploadDir . $fileName)) {
            throw new PDOException('Không thể lưu file ảnh hero.');
        }
        // Lưu đường dẫn tương đối từ root
        $anhNen = 'uploads/hero/' . $fileName;
        $hasNewImage = true;
    }

    /*  THÊM  */
    if ($action === 'add') {
        $sql = "INSERT INTO hero_banner
                    (Trang, TieuDe, MoTa,
                     Nut1_Text, Nut1_Link,
                     Nut2_Text, Nut2_Link,
                     Nut3_Text, Nut3_Link,
                     AnhNen, TrangThai, NgayBatDau, NgayKetThuc, ThuTu)
                VALUES
                    (:Trang, :TieuDe, :MoTa,
                     :N1T, :N1L,
                     :N2T, :N2L,
                     :N3T, :N3L,
                     :AnhNen, :TrangThai, :NgayBatDau, :NgayKetThuc, :ThuTu)";
        $st = $pdo->prepare($sql);
        $params = [
            ':Trang'      => $trang,
            ':TieuDe'     => $tieuDe,
            ':MoTa'       => $moTa !== '' ? $moTa : null,
            ':N1T'        => $nut1_text !== '' ? $nut1_text : null,
            ':N1L'        => $nut1_link !== '' ? $nut1_link : null,
            ':N2T'        => $nut2_text !== '' ? $nut2_text : null,
            ':N2L'        => $nut2_link !== '' ? $nut2_link : null,
            ':N3T'        => $nut3_text !== '' ? $nut3_text : null,
            ':N3L'        => $nut3_link !== '' ? $nut3_link : null,
            ':AnhNen'     => $anhNen,
            ':TrangThai'  => $trangThai,
            ':NgayBatDau' => $ngayBatDau,
            ':NgayKetThuc'=> $ngayKetThuc,
            ':ThuTu'      => $thuTu,
        ];
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, $params, 'Thêm hero banner', $backUrl);
        } else {
            $st->execute($params);
        }

        header('Location: ' . $backUrl);
        exit();
    }

    /*  SỬA  */
    if ($action === 'edit' && $maHero > 0) {
        $sql = "UPDATE hero_banner
                SET Trang = :Trang,
                    TieuDe = :TieuDe,
                    MoTa = :MoTa,
                    Nut1_Text = :N1T,
                    Nut1_Link = :N1L,
                    Nut2_Text = :N2T,
                    Nut2_Link = :N2L,
                    Nut3_Text = :N3T,
                    Nut3_Link = :N3L,
                    TrangThai = :TrangThai,
                    NgayBatDau = :NgayBatDau,
                    NgayKetThuc = :NgayKetThuc,
                    ThuTu = :ThuTu";
        $params = [
            ':Trang'      => $trang,
            ':TieuDe'     => $tieuDe,
            ':MoTa'       => $moTa !== '' ? $moTa : null,
            ':N1T'        => $nut1_text !== '' ? $nut1_text : null,
            ':N1L'        => $nut1_link !== '' ? $nut1_link : null,
            ':N2T'        => $nut2_text !== '' ? $nut2_text : null,
            ':N2L'        => $nut2_link !== '' ? $nut2_link : null,
            ':N3T'        => $nut3_text !== '' ? $nut3_text : null,
            ':N3L'        => $nut3_link !== '' ? $nut3_link : null,
            ':TrangThai'  => $trangThai,
            ':NgayBatDau' => $ngayBatDau,
            ':NgayKetThuc'=> $ngayKetThuc,
            ':ThuTu'      => $thuTu,
            ':MaHero'     => $maHero,
        ];
        if ($hasNewImage) {
            $sql .= ", AnhNen = :AnhNen";
            $params[':AnhNen'] = $anhNen;
        }
        $sql .= " WHERE MaHero = :MaHero";

        $st = $pdo->prepare($sql);
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, $params, 'Cập nhật hero banner', $backUrl);
        } else {
            $st->execute($params);
        }

        header('Location: ' . $backUrl);
        exit();
    }
}

/*  LỌC DANH SÁCH (GET)  */
$keyword      = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$filterTrang  = isset($_GET['trang'])   ? trim((string)$_GET['trang'])   : '';
$filterStatus = isset($_GET['status'])  ? trim((string)$_GET['status'])  : '';

$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (TieuDe LIKE :kw OR MoTa LIKE :kw)";
    $params[':kw'] = '%' . $keyword . '%';
}
if ($filterTrang !== '' && in_array($filterTrang, ['TRANG_CHU','TUI','KINH'], true)) {
    $where .= " AND Trang = :trang";
    $params[':trang'] = $filterTrang;
}
if ($filterStatus !== '' && in_array($filterStatus, ['HienThi','An'], true)) {
    $where .= " AND TrangThai = :st";
    $params[':st'] = $filterStatus;
}

$sqlList = "SELECT * FROM hero_banner $where ORDER BY Trang, ThuTu, MaHero DESC";
$stList = $pdo->prepare($sqlList);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stList, $params, 'Xem danh sách hero_banner', 'quanlyhero_banner.php');
} else {
    $stList->execute($params);
}
$heroes = $stList->fetchAll(PDO::FETCH_ASSOC) ?: [];

?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý Hero Banner</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body {
      min-height: 100vh;
      display: flex;
      flex-direction: row;
      background-color: #f8f9fa;
    }
    .main-content {
      flex: 1;
      min-width: 0;
    }
    .filter-area {
      background:#fff;
      padding:10px 15px;
      border-radius:5px;
    }
    .hero-thumb {
      width: 120px;
      height: 60px;
      object-fit: cover;
      border-radius: 4px;
      border:1px solid #dee2e6;
    }

    /* Modal responsive + scroll tốt */
    #heroModal .modal-body {
      position: relative;
    }
    .modal-dialog.modal-lg.modal-dialog-scrollable .modal-body {
      max-height: calc(100vh - 180px);
      overflow-y: auto;
    }

    @media (max-width: 991.98px) {
      .modal-dialog.modal-lg {
        max-width: 95%;
        margin: .5rem auto;
      }
    }

    @media (max-width: 768px) {
      body {
        flex-direction: column; /* sidebar nằm trên, content dưới */
      }
      .modal-dialog.modal-lg {
        max-width: 100%;
        margin: .5rem;
      }
    }

    @media (max-width: 575.98px) {
      .modal-dialog.modal-lg {
        margin: .25rem;
      }
      .modal-dialog.modal-lg.modal-dialog-scrollable .modal-body {
        max-height: calc(100vh - 150px);
      }
    }
  </style>
</head>
<body>

<?php require __DIR__ . '/sidebar.php'; ?>

<div class="main-content">
  <div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h4 class="mb-0">Quản lý Hero Banner</h4>
      <div class="d-flex gap-2">
        <a href="javascript:void(0);" class="btn btn-primary btn-sm" onclick="openAddHeroModal()">
          <i class="fa-solid fa-plus me-1"></i> Thêm Hero Banner
        </a>
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">
          <i class="fas fa-arrow-left"></i> Quay lại Dashboard
        </a>
      </div>
    </div>

    <!-- Bộ lọc -->
    <div class="filter-area mb-3">
      <form class="row g-3 align-items-end" method="GET" action="quanlyhero_banner.php">
        <div class="col-md-4">
          <label class="form-label" for="keyword">Từ khóa (tiêu đề / mô tả)</label>
          <input type="text" id="keyword" name="keyword" class="form-control"
                 placeholder="Nhập tiêu đề hoặc mô tả..."
                 value="<?= h($keyword) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label" for="trang">Trang hiển thị banner</label>
          <select id="trang" name="trang" class="form-select">
            <option value="">-- Tất cả --</option>
            <option value="TRANG_CHU" <?= $filterTrang==='TRANG_CHU'?'selected':'' ?>>Trang chủ</option>
            <option value="TUI" <?= $filterTrang==='TUI'?'selected':'' ?>>Trang Túi xách</option>
            <option value="KINH" <?= $filterTrang==='KINH'?'selected':'' ?>>Trang Kính</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label" for="status">Trạng thái hiển thị</label>
          <select id="status" name="status" class="form-select">
            <option value="">-- Tất cả --</option>
            <option value="HienThi" <?= $filterStatus==='HienThi'?'selected':'' ?>>Đang hiển thị</option>
            <option value="An" <?= $filterStatus==='An'?'selected':'' ?>>Ẩn</option>
          </select>
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-primary mt-3 mt-md-0">
            <i class="fa-solid fa-magnifying-glass"></i> Lọc
          </button>
          <a href="quanlyhero_banner.php" class="btn btn-outline-secondary mt-3 mt-md-0 ms-1">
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
            <th>Trang</th>
            <th>Ảnh nền</th>
            <th>Tiêu đề & mô tả</th>
            <th>Thời gian</th>
            <th>Trạng thái</th>
            <th>Thứ tự</th>
            <th width="130">Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$heroes): ?>
          <tr>
            <td colspan="8" class="text-center text-muted py-3">Chưa có hero banner nào.</td>
          </tr>
        <?php else: ?>
          <?php $stt = 1; ?>
          <?php foreach ($heroes as $row): ?>
            <tr>
              <td><?= $stt++ ?></td>
              <td>
                <?php
                  $labelTrang = $row['Trang'] ?? '';
                  if ($labelTrang === 'TRANG_CHU') echo 'Trang chủ';
                  elseif ($labelTrang === 'TUI') echo 'Trang Túi xách';
                  elseif ($labelTrang === 'KINH') echo 'Trang Kính';
                  else echo h($labelTrang);
                ?>
              </td>
              <td>
                <?php if (!empty($row['AnhNen'])): ?>
                  <img src="../<?= h($row['AnhNen']) ?>" alt="" class="hero-thumb">
                <?php else: ?>
                  <span class="text-muted">Không có</span>
                <?php endif; ?>
              </td>
              <td>
                <strong><?= h($row['TieuDe']) ?></strong><br>
                <small class="text-muted"><?= nl2br(h((string)$row['MoTa'])) ?></small>
              </td>
              <td>
                <small>
                  Bắt đầu: <?= h($row['NgayBatDau'] ?? '') ?><br>
                  Kết thúc: <?= h($row['NgayKetThuc'] ?? '') ?>
                </small>
              </td>
              <td>
                <?php if (($row['TrangThai'] ?? '') === 'HienThi'): ?>
                  <span class="badge bg-success-subtle text-success">Đang hiển thị</span>
                <?php else: ?>
                  <span class="badge bg-secondary-subtle text-secondary">Đang ẩn</span>
                <?php endif; ?>
              </td>
              <td><?= (int)$row['ThuTu'] ?></td>
              <td>
                <button class="btn btn-sm btn-info text-white mb-1"
                        onclick='openEditHeroModal(<?= json_encode($row, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>
                  <i class="fas fa-edit"></i>
                </button>
                <form method="POST" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="MaHero" value="<?= (int)$row['MaHero'] ?>">
                  <button class="btn btn-sm btn-danger"
                          onclick="return confirm('Xóa hero banner này?');">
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

<!-- Modal Thêm/Sửa Hero (CHỈ 1 MODAL) -->
<div class="modal fade" id="heroModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data" action="quanlyhero_banner.php">
        <?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title" id="heroModalTitle">Thêm Hero Banner</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="action" id="hero_action" value="add">
          <input type="hidden" name="MaHero" id="MaHero">

          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Trang hiển thị banner</label>
              <select name="Trang" id="Trang" class="form-select" required>
                <option value="TRANG_CHU">Trang chủ</option>
                <option value="TUI">Trang Túi xách</option>
                <option value="KINH">Trang Kính</option>
              </select>
            </div>
            <div class="col-md-8">
              <label class="form-label">Tiêu đề chính <span class="text-danger">*</span></label>
              <input type="text" name="TieuDe" id="TieuDe" class="form-control" required>
            </div>

            <div class="col-12">
              <label class="form-label">Mô tả ngắn (hiển thị dưới tiêu đề)</label>
              <textarea name="MoTa" id="MoTa" class="form-control" rows="3"></textarea>
            </div>

            <!-- Nút 1 -->
            <div class="col-md-6">
              <label class="form-label">Nút 1 – nội dung hiển thị</label>
              <select name="Nut1_Text" id="Nut1_Text" class="form-select">
                <option value="">-- Không dùng nút 1 --</option>
                <option value="Mua ngay">Mua ngay</option>
                <option value="Xem sản phẩm">Xem sản phẩm</option>
                <option value="Xem bộ sưu tập">Xem bộ sưu tập</option>
                <option value="Xem khuyến mãi">Xem khuyến mãi</option>
                <option value="Xem chi tiết">Xem chi tiết</option>
                <option value="Liên hệ tư vấn">Liên hệ tư vấn</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Nút 1 – trang khi bấm vào</label>
              <select name="Nut1_Link" id="Nut1_Link" class="form-select">
                <option value="">-- Không gắn link --</option>
                <option value="index.php">Trang tổng DreamBag (index.php)</option>
                <option value="indextui.php">Trang Túi xách (indextui.php)</option>
                <option value="indexkinh.php">Trang Kính (indexkinh.php)</option>
                <option value="sanpham.php">Danh sách sản phẩm (sanpham.php)</option>
                <option value="tatcasanpham.php">Tất cả sản phẩm (tatcasanpham.php)</option>
                <option value="tintucvakhuyenmai.php">Tin tức & Khuyến mãi (tintucvakhuyenmai.php)</option>
                <option value="gioithieu.php">Trang Giới thiệu (gioithieu.php)</option>
                <option value="lienhe.php">Trang Liên hệ (lienhe.php)</option>
                <option value="giohang.php">Giỏ hàng (giohang.php)</option>
              </select>
            </div>

            <!-- Nút 2 -->
            <div class="col-md-6">
              <label class="form-label">Nút 2 – nội dung hiển thị</label>
              <select name="Nut2_Text" id="Nut2_Text" class="form-select">
                <option value="">-- Không dùng nút 2 --</option>
                <option value="Mua ngay">Mua ngay</option>
                <option value="Xem sản phẩm">Xem sản phẩm</option>
                <option value="Xem bộ sưu tập">Xem bộ sưu tập</option>
                <option value="Xem khuyến mãi">Xem khuyến mãi</option>
                <option value="Xem chi tiết">Xem chi tiết</option>
                <option value="Liên hệ tư vấn">Liên hệ tư vấn</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Nút 2 – trang khi bấm vào</label>
              <select name="Nut2_Link" id="Nut2_Link" class="form-select">
                <option value="">-- Không gắn link --</option>
                <option value="index.php">Trang tổng DreamBag (index.php)</option>
                <option value="indextui.php">Trang Túi xách (indextui.php)</option>
                <option value="indexkinh.php">Trang Kính (indexkinh.php)</option>
                <option value="sanpham.php">Danh sách sản phẩm (sanpham.php)</option>
                <option value="tatcasanpham.php">Tất cả sản phẩm (tatcasanpham.php)</option>
                <option value="tintucvakhuyenmai.php">Tin tức & Khuyến mãi (tintucvakhuyenmai.php)</option>
                <option value="gioithieu.php">Trang Giới thiệu (gioithieu.php)</option>
                <option value="lienhe.php">Trang Liên hệ (lienhe.php)</option>
                <option value="giohang.php">Giỏ hàng (giohang.php)</option>
              </select>
            </div>

            <!-- Nút 3 -->
            <div class="col-md-6">
              <label class="form-label">Nút 3 – nội dung hiển thị</label>
              <select name="Nut3_Text" id="Nut3_Text" class="form-select">
                <option value="">-- Không dùng nút 3 --</option>
                <option value="Mua ngay">Mua ngay</option>
                <option value="Xem sản phẩm">Xem sản phẩm</option>
                <option value="Xem bộ sưu tập">Xem bộ sưu tập</option>
                <option value="Xem khuyến mãi">Xem khuyến mãi</option>
                <option value="Xem chi tiết">Xem chi tiết</option>
                <option value="Liên hệ tư vấn">Liên hệ tư vấn</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Nút 3 – trang khi bấm vào</label>
              <select name="Nut3_Link" id="Nut3_Link" class="form-select">
                <option value="">-- Không gắn link --</option>
                <option value="index.php">Trang tổng DreamBag (index.php)</option>
                <option value="indextui.php">Trang Túi xách (indextui.php)</option>
                <option value="indexkinh.php">Trang Kính (indexkinh.php)</option>
                <option value="sanpham.php">Danh sách sản phẩm (sanpham.php)</option>
                <option value="tatcasanpham.php">Tất cả sản phẩm (tatcasanpham.php)</option>
                <option value="tintucvakhuyenmai.php">Tin tức & Khuyến mãi (tintucvakhuyenmai.php)</option>
                <option value="gioithieu.php">Trang Giới thiệu (gioithieu.php)</option>
                <option value="lienhe.php">Trang Liên hệ (lienhe.php)</option>
                <option value="giohang.php">Giỏ hàng (giohang.php)</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Ảnh nền (banner)</label>
              <input type="file" name="AnhNen" id="AnhNen" class="form-control"
                     accept=".jpg,.jpeg,.png,.gif,.webp">
              <div class="form-text">Nếu không chọn khi sửa, hệ thống sẽ giữ ảnh cũ.</div>
            </div>

            <div class="col-md-3">
              <label class="form-label">Trạng thái hiển thị</label>
              <select name="TrangThai" id="TrangThai" class="form-select">
                <option value="HienThi">Đang hiển thị</option>
                <option value="An">Ẩn</option>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Thứ tự hiển thị (số nhỏ sẽ đứng trước)</label>
              <input type="number" name="ThuTu" id="ThuTu" class="form-control" value="0" min="0">
            </div>

            <div class="col-md-6">
              <label class="form-label">Ngày bắt đầu áp dụng</label>
              <input type="datetime-local" name="NgayBatDau" id="NgayBatDau" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Ngày kết thúc áp dụng</label>
              <input type="datetime-local" name="NgayKetThuc" id="NgayKetThuc" class="form-control">
            </div>

          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-success">Lưu hero banner</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toDatetimeLocalFromDb(dbVal) {
  if (!dbVal) return '';
  // 'YYYY-MM-DD HH:MM:SS' -> 'YYYY-MM-DDTHH:MM'
  return dbVal.replace(' ', 'T').substring(0, 16);
}

function openAddHeroModal() {
  const modalEl = document.getElementById('heroModal');
  const modal   = new bootstrap.Modal(modalEl);

  document.getElementById('heroModalTitle').innerText = 'Thêm Hero Banner';
  document.getElementById('hero_action').value = 'add';
  document.getElementById('MaHero').value = '';

  document.getElementById('Trang').value = 'TRANG_CHU';
  document.getElementById('TieuDe').value = '';
  document.getElementById('MoTa').value = '';

  document.getElementById('Nut1_Text').value = '';
  document.getElementById('Nut1_Link').value = '';
  document.getElementById('Nut2_Text').value = '';
  document.getElementById('Nut2_Link').value = '';
  document.getElementById('Nut3_Text').value = '';
  document.getElementById('Nut3_Link').value = '';

  document.getElementById('TrangThai').value = 'HienThi';
  document.getElementById('ThuTu').value = '0';
  document.getElementById('NgayBatDau').value = '';
  document.getElementById('NgayKetThuc').value = '';
  document.getElementById('AnhNen').value = '';

  modal.show();
}

function openEditHeroModal(data) {
  const modalEl = document.getElementById('heroModal');
  const modal   = new bootstrap.Modal(modalEl);

  document.getElementById('heroModalTitle').innerText = 'Chỉnh sửa Hero Banner';
  document.getElementById('hero_action').value = 'edit';
  document.getElementById('MaHero').value = data.MaHero;

  document.getElementById('Trang').value = data.Trang || 'TRANG_CHU';
  document.getElementById('TieuDe').value = data.TieuDe || '';
  document.getElementById('MoTa').value = data.MoTa || '';

  document.getElementById('Nut1_Text').value = data.Nut1_Text || '';
  document.getElementById('Nut1_Link').value = data.Nut1_Link || '';
  document.getElementById('Nut2_Text').value = data.Nut2_Text || '';
  document.getElementById('Nut2_Link').value = data.Nut2_Link || '';
  document.getElementById('Nut3_Text').value = data.Nut3_Text || '';
  document.getElementById('Nut3_Link').value = data.Nut3_Link || '';

  document.getElementById('TrangThai').value = data.TrangThai || 'HienThi';
  document.getElementById('ThuTu').value = (data.ThuTu ?? '0');
  document.getElementById('NgayBatDau').value = toDatetimeLocalFromDb(data.NgayBatDau);
  document.getElementById('NgayKetThuc').value = toDatetimeLocalFromDb(data.NgayKetThuc);
  document.getElementById('AnhNen').value = '';

  modal.show();
}
</script>
</body>
</html>
