<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// Bật handler lỗi SQL toàn cục
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlydonvivanchuyen.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/*  XỬ LÝ POST (THÊM / SỬA / XOÁ)  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action    = $_POST['hanh_dong'] ?? $_POST['action'] ?? '';
    $maDonVi   = isset($_POST['MaDonVi']) ? (int)$_POST['MaDonVi'] : 0;

    $ten       = trim($_POST['TenDonVi'] ?? '');
    $sdt       = trim($_POST['SDT'] ?? '');
    $email     = trim($_POST['Email'] ?? '');
    $diaChi    = trim($_POST['DiaChi'] ?? '');
    $website   = trim($_POST['Website'] ?? '');
    $moTa      = trim($_POST['MoTa'] ?? '');
    $trangThai = $_POST['TrangThai'] ?? 'HoatDong';

    $backUrl = 'quanlydonvivanchuyen.php';

    if ($action === 'them') {
        if ($ten === '' || $sdt === '' || $email === '' || $diaChi === '') {
            throw new PDOException("Thiếu dữ liệu bắt buộc: Tên, SĐT, Email, Địa chỉ.");
        }

        $sql = "INSERT INTO donvivanchuyen (TenDonVi, SDT, Email, DiaChi, Website, MoTa, TrangThai)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        pdo_execute_or_errorpage(
            $stmt,
            [$ten, $sdt, $email, $diaChi, $website, $moTa, $trangThai],
            'Thêm đơn vị vận chuyển',
            $backUrl
        );

    } elseif ($action === 'sua' && $maDonVi > 0) {
        $sql = "UPDATE donvivanchuyen
                   SET TenDonVi=?, SDT=?, Email=?, DiaChi=?, Website=?, MoTa=?, TrangThai=?
                 WHERE MaDonVi=?";
        $stmt = $pdo->prepare($sql);
        pdo_execute_or_errorpage(
            $stmt,
            [$ten, $sdt, $email, $diaChi, $website, $moTa, $trangThai, $maDonVi],
            'Cập nhật đơn vị vận chuyển',
            $backUrl
        );

    } elseif ($action === 'xoa' && $maDonVi > 0) {
        // Nếu có FK từ donhang.MaDonVi -> donvivanchuyen thì batloisql sẽ bắt lỗi 1451
        $sql = "DELETE FROM donvivanchuyen WHERE MaDonVi=?";
        $stmt = $pdo->prepare($sql);
        pdo_execute_or_errorpage($stmt, [$maDonVi], 'Xoá đơn vị vận chuyển', $backUrl);
    }

    header('Location: quanlydonvivanchuyen.php');
    exit();
}

/*  LỌC / TÌM KIẾM  */
$keyword   = trim($_GET['tukhoa'] ?? $_GET['keyword'] ?? '');
$trangThai = trim($_GET['trangthai'] ?? '');

$conditions = [];
$params     = [];

if ($keyword !== '') {
    $conditions[] = "(TenDonVi LIKE ? OR SDT LIKE ? OR Email LIKE ? OR DiaChi LIKE ?)";
    $like = "%{$keyword}%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

if ($trangThai !== '' && in_array($trangThai, ['HoatDong', 'TamDung', 'NgungHoatDong'], true)) {
    $conditions[] = "TrangThai = ?";
    $params[] = $trangThai;
}

$sqlList = "SELECT * FROM donvivanchuyen";
if ($conditions) {
    $sqlList .= " WHERE " . implode(' AND ', $conditions);
}
$sqlList .= " ORDER BY MaDonVi DESC";

$stmtList = $pdo->prepare($sqlList);
pdo_execute_or_errorpage($stmtList, $params, 'Danh sách đơn vị vận chuyển', 'quanlydonvivanchuyen.php');
$rows = $stmtList->fetchAll(PDO::FETCH_ASSOC);

// Để truyền filter sang export
$queryForExport = http_build_query([
    'tukhoa'    => $keyword,
    'trangthai' => $trangThai,
]);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý đơn vị vận chuyển</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    body{
      min-height:100vh;
      display:flex;
      flex-direction:row;
    }
    .noi-dung{
      flex:1;
      background:#f8f9fa;
    }
    .o-loc{
      background:#fff;
      padding:12px;
      border-radius:6px;
    }
  </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="noi-dung">
  <div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
      <h4 class="mb-2 mb-md-0">Đơn vị vận chuyển</h4>
      <div class="d-flex gap-2 flex-wrap">
        <!-- Nút Thêm: CHỈ dùng JS, KHÔNG dùng data-bs-toggle/data-bs-target -->
        <a class="btn btn-primary" href="javascript:void(0)" onclick="moThem()">
          <i class="fa-solid fa-plus me-1"></i> Thêm đơn vị
        </a>
        <a href="xuat_dvvc_pdf.php?<?= e($queryForExport) ?>" class="btn btn-danger">
          <i class="fa-solid fa-file-pdf me-1"></i> Xuất PDF
        </a>
        <a href="xuat_dvvc_excel.php?<?= e($queryForExport) ?>" class="btn btn-success">
          <i class="fa-solid fa-file-excel me-1"></i> Xuất Excel
        </a>
        <a href="dashboard.php" class="btn btn-outline-secondary">
          <i class="fas fa-arrow-left"></i> Quay về Dashboard
        </a>
      </div>
    </div>

    <div class="o-loc mb-3">
      <form class="row g-3 align-items-end" method="GET">
        <div class="col-md-6 col-lg-4">
          <label class="form-label" for="tukhoa">Từ khóa</label>
          <input type="text" id="tukhoa" name="tukhoa" class="form-control"
                 placeholder="Tên ĐVVC, SĐT, Email, Địa chỉ..."
                 value="<?= e($keyword) ?>">
        </div>
        <div class="col-md-4 col-lg-3">
          <label class="form-label" for="trangthai">Trạng thái</label>
          <select id="trangthai" name="trangthai" class="form-select">
            <option value="">-- Tất cả --</option>
            <option value="HoatDong"      <?= $trangThai==='HoatDong'?'selected':'' ?>>Hoạt động</option>
            <option value="TamDung"       <?= $trangThai==='TamDung'?'selected':'' ?>>Tạm dừng</option>
            <option value="NgungHoatDong" <?= $trangThai==='NgungHoatDong'?'selected':'' ?>>Ngừng hoạt động</option>
          </select>
        </div>
        <div class="col-md-2 col-lg-2">
          <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-magnifying-glass"></i> Lọc
          </button>
        </div>
      </form>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered table-hover bg-white align-middle">
        <thead class="table-light">
          <tr>
            <th>STT</th>
            <th>Tên đơn vị</th>
            <th>SĐT</th>
            <th>Email</th>
            <th>Địa chỉ</th>
            <th>Website</th>
            <th>Trạng thái</th>
            <th>Ghi chú</th>
            <th>Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php $i = 1; foreach ($rows as $r): ?>
          <tr>
            <td><?= $i++ ?></td>
            <td><?= e($r['TenDonVi'] ?? '') ?></td>
            <td><?= e($r['SDT'] ?? '') ?></td>
            <td><?= e($r['Email'] ?? '') ?></td>
            <td><?= e($r['DiaChi'] ?? '') ?></td>
            <td>
              <?php if (!empty($r['Website'])): ?>
                <a href="<?= e($r['Website']) ?>" target="_blank"><?= e($r['Website']) ?></a>
              <?php endif; ?>
            </td>
            <td>
              <?php
                $tt = $r['TrangThai'] ?? '';
                $badge = 'secondary';
                $txt   = 'Không rõ';
                if ($tt === 'HoatDong')      { $badge='success'; $txt='Hoạt động'; }
                elseif ($tt === 'TamDung')   { $badge='warning'; $txt='Tạm dừng'; }
                elseif ($tt === 'NgungHoatDong') { $badge='danger'; $txt='Ngừng hoạt động'; }
              ?>
              <span class="badge bg-<?= $badge ?>"><?= e($txt) ?></span>
            </td>
            <td style="max-width:200px"><?= e($r['MoTa'] ?? '') ?></td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-info"
                onclick='moSua(<?= json_encode($r, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>
                <i class="fas fa-edit"></i>
              </button>
              <form method="POST" class="d-inline" onsubmit="return confirm('Xoá đơn vị này?')">
                <?= csrf_field() ?>
                <input type="hidden" name="hanh_dong" value="xoa">
                <input type="hidden" name="MaDonVi" value="<?= (int)$r['MaDonVi'] ?>">
                <button class="btn btn-sm btn-danger"><i class="fas fa-trash-alt"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="9" class="text-center text-muted">Chưa có đơn vị vận chuyển nào.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<!-- Modal Thêm/Sửa ĐVVC -->
<div class="modal fade" id="modalDonVi" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST">
        <div class="modal-header">
          <h5 class="modal-title" id="titleModal">Thêm đơn vị vận chuyển</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <?= csrf_field() ?>
          <input type="hidden" name="hanh_dong" id="hanh_dong" value="them">
          <input type="hidden" name="MaDonVi" id="MaDonVi">

          <div class="col-md-6">
            <label class="form-label">Tên đơn vị</label>
            <input type="text" name="TenDonVi" id="TenDonVi" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label class="form-label">SĐT</label>
            <input type="text" name="SDT" id="SDT" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label class="form-label">Email</label>
            <input type="email" name="Email" id="Email" class="form-control" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Địa chỉ</label>
            <input type="text" name="DiaChi" id="DiaChi" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Website</label>
            <input type="text" name="Website" id="Website" class="form-control" placeholder="https://...">
          </div>

          <div class="col-md-4">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" id="TrangThai" class="form-select">
              <option value="HoatDong">Hoạt động</option>
              <option value="TamDung">Tạm dừng</option>
              <option value="NgungHoatDong">Ngừng hoạt động</option>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label">Ghi chú</label>
            <textarea name="MoTa" id="MoTa" class="form-control" rows="3"></textarea>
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
// Dùng 1 instance modal duy nhất cho cả Thêm & Sửa
const modalEl       = document.getElementById('modalDonVi');
const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);

function moThem(){
  modalInstance.show();
  document.getElementById('titleModal').innerText = 'Thêm đơn vị vận chuyển';
  document.getElementById('hanh_dong').value = 'them';
  document.getElementById('MaDonVi').value = '';

  ['TenDonVi','SDT','Email','DiaChi','Website','MoTa'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.value = '';
  });
  document.getElementById('TrangThai').value = 'HoatDong';
}

function moSua(row){
  modalInstance.show();
  document.getElementById('titleModal').innerText = 'Chỉnh sửa đơn vị vận chuyển';
  document.getElementById('hanh_dong').value = 'sua';
  document.getElementById('MaDonVi').value = row.MaDonVi || '';

  document.getElementById('TenDonVi').value  = row.TenDonVi  || '';
  document.getElementById('SDT').value       = row.SDT       || '';
  document.getElementById('Email').value     = row.Email     || '';
  document.getElementById('DiaChi').value    = row.DiaChi    || '';
  document.getElementById('Website').value   = row.Website   || '';
  document.getElementById('MoTa').value      = row.MoTa      || '';
  document.getElementById('TrangThai').value = row.TrangThai || 'HoatDong';
}
</script>
</body>
</html>
