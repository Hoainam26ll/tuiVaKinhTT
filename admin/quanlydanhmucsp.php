<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';       
require_staff_or_admin($pdo);             // chỉ cho NhanVien + QuanTriVien

if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlydanhmucsp.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}


function renderPagination(int $totalPages, int $currentPage, array $query = []): string {
    if ($totalPages <= 1) return '';

    $html = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center">';
    $q    = $query;

    // Prev
    $prev      = max(1, $currentPage - 1);
    $q['page'] = $prev;
    $html .= '<li class="page-item'.($currentPage <= 1 ? ' disabled' : '').'">
                <a class="page-link" href="?'.htmlspecialchars(http_build_query($q), ENT_QUOTES).'">&laquo;</a>
              </li>';

    // Trang xung quanh
    $start = max(1, $currentPage - 2);
    $end   = min($totalPages, $currentPage + 2);

    if ($start > 1) {
        $q['page'] = 1;
        $html .= '<li class="page-item">
                    <a class="page-link" href="?'.htmlspecialchars(http_build_query($q), ENT_QUOTES).'">1</a>
                  </li>';
        if ($start > 2) {
            $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        }
    }

    for ($i = $start; $i <= $end; $i++) {
        $q['page'] = $i;
        $active = ($i === $currentPage) ? ' active' : '';
        $html .= '<li class="page-item'.$active.'">
                    <a class="page-link" href="?'.htmlspecialchars(http_build_query($q), ENT_QUOTES).'">'.$i.'</a>
                  </li>';
    }

    if ($end < $totalPages) {
        if ($end < $totalPages - 1) {
            $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        }
        $q['page'] = $totalPages;
        $html .= '<li class="page-item">
                    <a class="page-link" href="?'.htmlspecialchars(http_build_query($q), ENT_QUOTES).'">'.$totalPages.'</a>
                  </li>';
    }

    // Next
    $next      = min($totalPages, $currentPage + 1);
    $q['page'] = $next;
    $html .= '<li class="page-item'.($currentPage >= $totalPages ? ' disabled' : '').'">
                <a class="page-link" href="?'.htmlspecialchars(http_build_query($q), ENT_QUOTES).'">&raquo;</a>
              </li>';

    $html .= '</ul></nav>';
    return $html;
}

/* ============================================================
 *  BỘ LỌC + PHÂN TRANG
 * ============================================================ */
$keyword = trim($_GET['keyword'] ?? '');
$status  = trim($_GET['status']  ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset  = ($page - 1) * $perPage;

/* ============================================================
 *  XỬ LÝ POST: Thêm / Sửa / Xóa
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Giữ lại query string khi redirect
    $keepQS  = ['keyword' => $keyword, 'status' => $status, 'page' => $page];
    $backUrl = 'quanlydanhmucsp.php?' . http_build_query($keepQS);

    if ($action === 'save') {
        // CSRF check: dùng hàm trong auth.php (nếu sai sẽ http 400 + exit)
        csrf_check();

        $id        = trim($_POST['MaDanhMucSanPham'] ?? '');
        $ten       = trim($_POST['TenDanhMucSanPham'] ?? '');
        $mota      = trim($_POST['MoTa'] ?? '');
        $trangthai = trim($_POST['TrangThai'] ?? 'HoatDong');

        if ($ten === '') {
            http_response_code(422);
            die('Tên danh mục là bắt buộc.');
        }

        if ($id === '') {
            // Thêm mới
            $sql  = "INSERT INTO danhmucsanpham (TenDanhMucSanPham, MoTa, TrangThai)
                     VALUES (?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            // Nếu trùng TenDanhMucSanPham (UNIQUE), batloisql.php sẽ bắt lỗi 1062
            pdo_execute_or_errorpage($stmt, [$ten, $mota, $trangthai], 'Thêm danh mục', $backUrl, 15);
        } else {
            // Cập nhật
            $sql  = "UPDATE danhmucsanpham
                     SET TenDanhMucSanPham = ?, MoTa = ?, TrangThai = ?
                     WHERE MaDanhMucSanPham = ?";
            $stmt = $pdo->prepare($sql);
            pdo_execute_or_errorpage($stmt, [$ten, $mota, $trangthai, (int)$id], 'Sửa danh mục', $backUrl, 15);
        }

        header("Location: " . $backUrl);
        exit();
    }

    if ($action === 'delete') {
        csrf_check();

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            // Nếu danh mục đang được tham chiếu ở sanpham (FK) -> lỗi 1451, batloisql sẽ show tiếng Việt
            $stmt = $pdo->prepare("DELETE FROM danhmucsanpham WHERE MaDanhMucSanPham = ?");
            pdo_execute_or_errorpage($stmt, [$id], 'Xóa danh mục', $backUrl, 15);
        }

        header("Location: " . $backUrl);
        exit();
    }
}

/* ============================================================
 *  BUILD WHERE cho SELECT
 *  (DÙNG ALIAS d. vì SELECT chính sẽ JOIN sanpham)
 * ============================================================ */
$where  = ["1=1"];
$params = [];

if ($keyword !== '') {
    $where[]  = "(d.TenDanhMucSanPham LIKE ? OR d.MoTa LIKE ?)";
    $kw       = '%' . $keyword . '%';
    $params[] = $kw;
    $params[] = $kw;
}

if ($status !== '') {
    $where[]  = "d.TrangThai = ?";
    $params[] = $status;
}

$whereSql = implode(' AND ', $where);

/* ============================================================
 *  COUNT tổng bản ghi (phục vụ phân trang)
 *  - Chỉ đếm số danh mục, KHÔNG cần JOIN sản phẩm
 * ============================================================ */
$sqlCount  = "SELECT COUNT(*) FROM danhmucsanpham d WHERE $whereSql";
$stmtCount = $pdo->prepare($sqlCount);
pdo_execute_or_errorpage($stmtCount, $params, 'Đếm danh mục');
$totalRows  = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

/* ============================================================
 *  LẤY DỮ LIỆU 1 TRANG + ĐẾM SỐ SẢN PHẨM / DANH MỤC
 *  - LEFT JOIN sanpham để lấy COUNT(sp.MaSanPham) AS SoSanPham
 *  - LIMIT/OFFSET nối thẳng số (int) để tránh HY093 khi ATTR_EMULATE_PREPARES=false
 * ============================================================ */
$sql = "SELECT 
            d.MaDanhMucSanPham,
            d.TenDanhMucSanPham,
            d.MoTa,
            d.TrangThai,
            COUNT(sp.MaSanPham) AS SoSanPham
        FROM danhmucsanpham d
        LEFT JOIN sanpham sp 
            ON sp.MaDanhMucSanPham = d.MaDanhMucSanPham
        WHERE $whereSql
        GROUP BY d.MaDanhMucSanPham, d.TenDanhMucSanPham, d.MoTa, d.TrangThai
        ORDER BY d.MaDanhMucSanPham DESC
        LIMIT $perPage OFFSET $offset";

$stmt = $pdo->prepare($sql);
pdo_execute_or_errorpage($stmt, $params, 'Tải danh mục');
$danhmucs = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Giữ lại QS cho link Export & phân trang */
$qsKeep = ['keyword' => $keyword, 'status' => $status];

/* Sidebar trái (admin shell) */
require_once __DIR__ . '/sidebar.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Danh mục sản phẩm - Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap + Icons giống các trang khác -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css"/>
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { min-height: 100vh; display: flex; flex-direction: row; }
        .main-content { flex: 1; background-color: #f8f9fa; }
        .filter-area { background: #fff; padding: 10px; border-radius: 5px; }
        .badge-status { font-size: 0.85rem; }
        .cell-nowrap { white-space: nowrap; }
    </style>
</head>
<body>

<div class="main-content">
    <div class="container-fluid py-4">
        <!-- Header + actions -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">Danh sách danh mục Sản Phẩm</h4>
            <div class="d-flex gap-2">
                <a href="dashboard.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Quay lại Dashboard
                </a>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#dmModal" onclick="openAdd()">
                    <i class="fas fa-plus"></i> Thêm Danh Mục
                </button>
                <a href="xuat_danhmucsanpham_pdf.php?<?php echo htmlspecialchars(http_build_query($qsKeep), ENT_QUOTES); ?>"
                   class="btn btn-outline-danger">
                    <i class="fas fa-file-pdf"></i> Xuất PDF
                </a>
                <a class="btn btn-outline-success"
                   href="xuat_danhmucsanpham_excel.php?keyword=<?php echo urlencode($keyword); ?>&status=<?php echo urlencode($status); ?>">
                    <i class="fas fa-file-excel"></i> Xuất XLSX
                </a>
            </div>
        </div>

        <!-- Filters -->
        <div class="filter-area mb-3">
            <form class="row g-3" method="GET" action="quanlydanhmucsp.php">
                <div class="col-md-6">
                    <label for="keyword" class="form-label">Tìm kiếm</label>
                    <input type="text" name="keyword" id="keyword" class="form-control"
                           placeholder="Tên danh mục / Mô tả..."
                           value="<?php echo htmlspecialchars($keyword, ENT_QUOTES); ?>">
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">Trạng thái</label>
                    <select name="status" id="status" class="form-select">
                        <option value="">Tất cả</option>
                        <option value="HoatDong"      <?php if($status==='HoatDong')      echo 'selected';?>>Hoạt động</option>
                        <option value="NgungHoatDong" <?php if($status==='NgungHoatDong') echo 'selected';?>>Ngừng hoạt động</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="w-100 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-50">Lọc</button>
                        <a href="quanlydanhmucsp.php" class="btn btn-light w-50">Xóa lọc</a>
                    </div>
                </div>
            </form>
            <div class="mt-2 text-muted">
                Tổng: <strong><?php echo number_format($totalRows); ?></strong> danh mục
                <?php if ($keyword || $status): ?>(đang áp dụng bộ lọc)<?php endif; ?>
            </div>
        </div>

        <!-- Table -->
        <div class="table-responsive">
            <table class="table table-bordered align-middle bg-white">
                <thead class="table-light">
                    <tr>
                        <th style="width: 70px;">STT</th>
                        <th>Tên danh mục</th>
                        <th>Mô tả</th>
                        <th style="width: 110px;">Số SP</th>
                        <th style="width: 160px;">Trạng thái</th>
                        <th style="width: 180px;">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($danhmucs): $stt = $offset + 1; foreach ($danhmucs as $dm): ?>
                    <tr data-id="<?php echo (int)$dm['MaDanhMucSanPham']; ?>">
                        <td class="cell-nowrap text-center"><?php echo $stt++; ?></td>
                        <td class="fw-semibold">
                            <?php echo htmlspecialchars($dm['TenDanhMucSanPham'], ENT_QUOTES); ?>
                        </td>
                        <td><?php echo nl2br(htmlspecialchars($dm['MoTa'] ?? '', ENT_QUOTES)); ?></td>
                        <td class="text-center">
                            <?php
                            $soSp = (int)($dm['SoSanPham'] ?? 0);
                            if ($soSp > 0): ?>
                                <a href="danhsachsanpham.php?category=<?php echo (int)$dm['MaDanhMucSanPham']; ?>"
                                   class="text-decoration-none">
                                    <span class="badge bg-info text-dark"><?php echo $soSp; ?></span>
                                </a>
                            <?php else: ?>
                                <span class="badge bg-light text-muted">0</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            echo ($dm['TrangThai'] === 'HoatDong')
                                ? '<span class="badge bg-success badge-status">Hoạt động</span>'
                                : '<span class="badge bg-secondary badge-status">Ngừng hoạt động</span>';
                            ?>
                        </td>
                        <td class="cell-nowrap">
                            <button class="btn btn-sm btn-warning"
                                    onclick='openEdit(<?php echo json_encode($dm, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT); ?>)'>
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" class="d-inline"
                                  onsubmit="return confirm('Xoá danh mục &quot;<?php echo htmlspecialchars($dm['TenDanhMucSanPham'], ENT_QUOTES); ?>&quot;?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int)$dm['MaDanhMucSanPham']; ?>">
                                <button class="btn btn-sm btn-danger">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="6" class="text-center text-muted">Không tìm thấy danh mục.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="mt-3">
            <?php echo renderPagination($totalPages, $page, $qsKeep); ?>
        </div>
    </div>
</div>

<!-- Modal Add/Edit -->
<div class="modal fade" id="dmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title" id="dmModalTitle">Thêm danh mục</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="MaDanhMucSanPham" id="MaDanhMucSanPham">
        <div class="mb-2">
            <label class="form-label">Tên danh mục *</label>
            <input type="text" name="TenDanhMucSanPham" id="TenDanhMucSanPham" required class="form-control">
        </div>
        <div class="mb-2">
            <label class="form-label">Mô tả</label>
            <textarea name="MoTa" id="MoTa" rows="3" class="form-control"></textarea>
        </div>
        <div>
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" id="TrangThai" class="form-select">
                <option value="HoatDong">Hoạt động</option>
                <option value="NgungHoatDong">Ngừng hoạt động</option>
            </select>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-primary">
            <i class="fas fa-save me-1"></i>Lưu
        </button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Huỷ</button>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openAdd(){
  document.getElementById('dmModalTitle').innerText = 'Thêm danh mục';
  document.getElementById('MaDanhMucSanPham').value = '';
  document.getElementById('TenDanhMucSanPham').value = '';
  document.getElementById('MoTa').value = '';
  document.getElementById('TrangThai').value = 'HoatDong';
}
function openEdit(dm){
  document.getElementById('dmModalTitle').innerText = 'Sửa danh mục';
  document.getElementById('MaDanhMucSanPham').value = dm.MaDanhMucSanPham || '';
  document.getElementById('TenDanhMucSanPham').value = dm.TenDanhMucSanPham || '';
  document.getElementById('MoTa').value = dm.MoTa || '';
  document.getElementById('TrangThai').value = dm.TrangThai || 'HoatDong';
  var modal = new bootstrap.Modal(document.getElementById('dmModal'));
  modal.show();
}
</script>
</body>
</html>
