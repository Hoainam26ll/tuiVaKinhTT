<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';   
require_staff_or_admin($pdo);         // chỉ cho Nhân viên + Quản trị viên

/* ===== Global handler (tùy chọn) — override với backUrl riêng cho trang này ===== */
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'danhsachnhacungcap.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  Inputs  */
$keyword = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$status  = isset($_GET['status'])  ? trim((string)$_GET['status'])  : '';
$address = isset($_GET['address']) ? trim((string)$_GET['address']) : '';
$page    = isset($_GET['page'])    ? max(1, (int)$_GET['page'])     : 1;
$perPage = 10;
$offset  = ($page - 1) * $perPage;

/*  Combobox Địa chỉ  */
$addresses = [];
$addrSql  = "SELECT DISTINCT DiaChi
             FROM nhacungcap
             WHERE COALESCE(NULLIF(DiaChi,''), NULL) IS NOT NULL
             ORDER BY DiaChi ASC";
$addrStmt = $pdo->prepare($addrSql);
pdo_execute_or_errorpage($addrStmt, [], 'Nạp danh sách địa chỉ', 'danhsachnhacungcap.php');
$addresses = $addrStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

/*  WHERE  */
$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (ncc.TenNhaCungCap LIKE ? OR ncc.Email LIKE ? OR ncc.SDT LIKE ?)";
    $kw = "%{$keyword}%";
    $params[] = $kw; 
    $params[] = $kw; 
    $params[] = $kw;
}
if ($status !== '') {
    $where .= " AND ncc.TrangThai = ?";
    $params[] = $status;
}
if ($address !== '') {
    $where .= " AND ncc.DiaChi = ?";
    $params[] = $address;
}

/*  Count  */
$sqlCount  = "SELECT COUNT(*) AS total FROM nhacungcap ncc {$where}";
$stmtCount = $pdo->prepare($sqlCount);
pdo_execute_or_errorpage($stmtCount, $params, 'Đếm nhà cung cấp', 'danhsachnhacungcap.php');
$totalRows  = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

/*  Data  */
$sql = "
SELECT 
  ncc.MaNhaCungCap,
  ncc.TenNhaCungCap,
  ncc.Email,
  ncc.SDT,
  ncc.DiaChi,
  ncc.TrangThai,
  ncc.MoTa,
  ncc.HinhAnh,
  COALESCE(spc.total_sp, 0)   AS TongSP
FROM nhacungcap ncc
LEFT JOIN (
    SELECT 
      sp.MaNhaCungCap,
      COUNT(*) AS total_sp
    FROM sanpham sp
    GROUP BY sp.MaNhaCungCap
) spc ON spc.MaNhaCungCap = ncc.MaNhaCungCap
{$where}
ORDER BY ncc.MaNhaCungCap DESC
LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);

/* Gom params bộ lọc + limit/offset theo đúng thứ tự positional */
$execParams   = $params;
$execParams[] = (int)$perPage;
$execParams[] = (int)$offset;

pdo_execute_or_errorpage($stmt, $execParams, 'Tải danh sách nhà cung cấp', 'danhsachnhacungcap.php');
$suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

/*  Hàm render phân trang  */
function renderPagination(int $totalPages, int $currentPage, array $query = []): string {
    if ($totalPages <= 1) return '';
    $html = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center">';
    $queryStrBase = $query;

    $prev = max(1, $currentPage - 1);
    $queryStrBase['page'] = $prev;
    $html .= '<li class="page-item'.($currentPage<=1?' disabled':'').'"><a class="page-link" href="?'.http_build_query($queryStrBase).'">&laquo;</a></li>';

    $start = max(1, $currentPage - 2);
    $end   = min($totalPages, $currentPage + 2);
    if ($start > 1) {
        $queryStrBase['page'] = 1;
        $html .= '<li class="page-item"><a class="page-link" href="?'.http_build_query($queryStrBase).'">1</a></li>';
        if ($start > 2) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
    }
    for ($i = $start; $i <= $end; $i++) {
        $queryStrBase['page'] = $i;
        $active = ($i == $currentPage) ? ' active' : '';
        $html .= '<li class="page-item'.$active.'"><a class="page-link" href="?'.http_build_query($queryStrBase).'">'.$i.'</a></li>';
    }
    if ($end < $totalPages) {
        if ($end < $totalPages - 1) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        $queryStrBase['page'] = $totalPages;
        $html .= '<li class="page-item"><a class="page-link" href="?'.http_build_query($queryStrBase).'">'.$totalPages.'</a></li>';
    }

    $next = min($totalPages, $currentPage + 1);
    $queryStrBase['page'] = $next;
    $html .= '<li class="page-item'.($currentPage>=$totalPages?' disabled':'').'"><a class="page-link" href="?'.http_build_query($queryStrBase).'">&raquo;</a></li>';

    $html .= '</ul></nav>';
    return $html;
}

include __DIR__ . '/sidebar.php';
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Nhà cung cấp - Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css"/>
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/danhsach.css">
</head>
<body>
    <!-- Main content -->
    <div class="main-content">
        <div class="container-fluid py-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="mb-0">Danh sách nhà cung cấp</h4>
                <div class="d-flex gap-2">
                    <a href="dashboard.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Quay lại Dashboard
                    </a>
                    <a href="themnhacungcap.php" class="btn btn-primary btn-new">
                        <i class="fas fa-plus"></i> Thêm Nhà Cung Cấp
                    </a>
                    <!-- Export: giữ đầy đủ bộ lọc -->
                    <a href="xuat_nhacungcap_pdf.php?<?php
                        echo htmlspecialchars(http_build_query([
                            'keyword'=>$keyword, 'status'=>$status, 'address'=>$address
                        ]), ENT_QUOTES, 'UTF-8');
                    ?>" class="btn btn-outline-danger">
                        <i class="fas fa-file-pdf"></i> Xuất PDF
                    </a>
                    <a href="xuat_nhacungcap_excel.php?<?php
                        echo htmlspecialchars(http_build_query([
                            'keyword'=>$keyword, 'status'=>$status, 'address'=>$address
                        ]), ENT_QUOTES, 'UTF-8');
                    ?>" class="btn btn-outline-success">
                        <i class="fas fa-file-excel"></i> Xuất XLSX
                    </a>
                </div>
            </div>

            <!-- Filters -->
            <div class="filter-area mb-3">
                <form class="row g-3" method="GET" action="danhsachnhacungcap.php">
                    <div class="col-md-4">
                        <label for="keyword" class="form-label">Tìm kiếm (Tên / Email / SĐT)</label>
                        <input type="text" name="keyword" id="keyword" class="form-control"
                               placeholder="VD: Công ty Hoa Sen / abc@mail.com / 0909..."
                               value="<?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>

                    <div class="col-md-3">
                        <label for="address" class="form-label">Địa chỉ </label>
                        <select name="address" id="address" class="form-select">
                            <option value="">Tất cả</option>
                            <?php foreach ($addresses as $addr): ?>
                                <option value="<?php echo htmlspecialchars((string)$addr, ENT_QUOTES, 'UTF-8'); ?>"
                                    <?php echo ($address === (string)$addr) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string)$addr, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label for="status" class="form-label">Trạng thái</label>
                        <select name="status" id="status" class="form-select">
                            <option value="">Tất cả</option>
                            <option value="HoatDong"    <?php if($status==='HoatDong') echo 'selected';?>>Hoạt động</option>
                            <option value="NgungHopTac" <?php if($status==='NgungHopTac') echo 'selected';?>>Ngừng hợp tác</option>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <div class="w-100 d-flex gap-2">
                            <button type="submit" class="btn btn-primary w-50">
                                <i class="fa-solid fa-filter"></i> Lọc
                            </button>
                            <a href="danhsachnhacungcap.php" class="btn btn-light w-50">Xóa lọc</a>
                        </div>
                    </div>
                </form>
                <div class="mt-2 text-muted-small">
                    Tổng: <strong><?php echo number_format($totalRows); ?></strong> nhà cung cấp
                    <?php if ($keyword || $status || $address): ?> (đang áp dụng bộ lọc) <?php endif; ?>
                </div>
            </div>

            <!-- Table -->
            <div class="table-responsive">
                <table class="table table-bordered align-middle bg-white">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 70px;">STT</th>
                            <th style="width: 80px;">Logo</th>
                            <th>Tên nhà cung cấp</th>
                            <th style="width: 220px;">Liên hệ</th>
                            <th>Địa chỉ</th>
                            <th style="width: 140px;">Sản phẩm</th>
                            <th style="width: 120px;">Trạng thái</th>
                            <th style="width: 160px;">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($suppliers)): ?>
                        <?php
                        $sttStart = $offset + 1;
                        foreach ($suppliers as $idx => $row):
                            $stt = $sttStart + $idx;
                            $logo = (string)($row['HinhAnh'] ?? '');
                            $logoPath = '../images/nhacungcap/' . $logo;
                        ?>
                            <tr>
                                <td class="cell-nowrap"><?php echo (int)$stt; ?></td>
                                <td class="text-center">
                                    <?php if ($logo !== ''): ?>
                                        <img src="<?php echo htmlspecialchars($logoPath, ENT_QUOTES, 'UTF-8'); ?>" 
                                             alt="Logo NCC" class="logo-ncc">
                                    <?php else: ?>
                                        <img src="../images/nhacungcap/no-logo.png" 
                                             alt="No logo" class="logo-ncc">
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        <?php echo htmlspecialchars((string)$row['TenNhaCungCap'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                    <?php if (!empty($row['MoTa'])): ?>
                                        <div class="text-muted-small">
                                            <?php echo nl2br(htmlspecialchars((string)$row['MoTa'], ENT_QUOTES, 'UTF-8')); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><i class="fas fa-envelope me-1"></i>
                                        <?php echo htmlspecialchars((string)($row['Email'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                    <div><i class="fas fa-phone me-1"></i>
                                        <?php echo htmlspecialchars((string)($row['SDT'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($row['DiaChi'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="text-center">
                                    <div class="fw-semibold">
                                        <?php echo number_format((int)$row['TongSP']); ?> sản phẩm
                                    </div>
                                    <a class="small"
                                       href="danhsachsanpham.php?keyword=&category=&status=&supplier=<?php echo (int)$row['MaNhaCungCap']; ?>">
                                        Xem sản phẩm
                                    </a>
                                </td>
                                <td>
                                    <?php
                                    $st = (string)$row['TrangThai'];
                                    if ($st === 'HoatDong') {
                                        echo '<span class="badge bg-success badge-status">Hoạt động</span>';
                                    } elseif ($st === 'NgungHopTac') {
                                        echo '<span class="badge bg-secondary badge-status">Ngừng hợp tác</span>';
                                    } else {
                                        echo '<span class="badge bg-light text-dark badge-status">—</span>';
                                    }
                                    ?>
                                </td>
                                <td class="cell-nowrap">
                                    <a href="suanhacungcap.php?id=<?php echo (int)$row['MaNhaCungCap']; ?>" class="btn btn-sm btn-warning">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="xoanhacungcap.php?id=<?php echo (int)$row['MaNhaCungCap']; ?>" class="btn btn-sm btn-danger"
                                       onclick="return confirm('Xóa nhà cung cấp này? (Lưu ý: các ràng buộc duy nhất Email/SDT có thể dùng lại sau khi xóa)');">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="text-center">Không tìm thấy nhà cung cấp.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="mt-3">
                <?php
                echo renderPagination(
                    $totalPages,
                    $page,
                    ['keyword'=>$keyword, 'status'=>$status, 'address'=>$address]
                );
                ?>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
