<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/* Bật handler lỗi SQL toàn cục */
$backUrl = 'quanlykhuyenmai.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page($backUrl, 15);
}

if (isset($pdo) && $pdo instanceof PDO) {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
}

/*  Inputs & Paging  */
$keyword    = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$status     = isset($_GET['status'])  ? trim((string)$_GET['status'])  : ''; // HoatDong/TamDung/HetHan
$kieuApDung = isset($_GET['kieu'])    ? trim((string)$_GET['kieu'])    : ''; // TOAN_SHOP/PHAM_VI/MA_GIAM_GIA
$loai       = isset($_GET['loai'])    ? trim((string)$_GET['loai'])    : ''; // Phan_Tram/SoTien/MienPhiVanChuyen

$page    = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$offset  = ($page - 1) * $perPage;

/*  WHERE builder (toàn bộ dùng '?')  */
$where  = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (km.TenKhuyenMai LIKE ? OR km.MaVoucher LIKE ? OR COALESCE(km.MoTa,'') LIKE ?)";
    $kw = "%{$keyword}%";
    $params[] = $kw; $params[] = $kw; $params[] = $kw;
}
if ($status !== '') {
    $where .= " AND km.TrangThai = ?";
    $params[] = $status;
}
if ($kieuApDung !== '') {
    $where .= " AND km.KieuApDung = ?";
    $params[] = $kieuApDung;
}
if ($loai !== '') {
    $where .= " AND km.Loai = ?";
    $params[] = $loai;
}

/*  Count total  */
$sqlCount  = "SELECT COUNT(*) FROM khuyenmai km {$where}";
$stmtCount = $pdo->prepare($sqlCount);
pdo_execute_or_errorpage($stmtCount, $params, 'Đếm khuyến mãi', $backUrl);
$totalRows  = (int)$stmtCount->fetchColumn();
$totalPages = (int)ceil($totalRows / $perPage);

/*  Query list + số SP đang gắn  */
$sql = "
    SELECT
       km.MaKhuyenMai,
       km.TenKhuyenMai,
       km.KieuApDung,
       km.MaVoucher,
       km.ApDungToanCuaHang,
       km.ChoPhepCongDon,
       km.GioiHanTheoKhach,
       km.SoLanSuDungToiDa,
       km.SoLanSuDungToiDaMoiKhach,
       km.MoTa,
       km.Loai,
       km.GiaTri,
       km.DonToiThieu,
       km.GiamToiDa,
       km.NgayBatDau,
       km.NgayKetThuc,
       km.TrangThai,
       COALESCE(spc.so_sp, 0) AS SoSP
    FROM khuyenmai km
    LEFT JOIN (
        SELECT MaKhuyenMai, COUNT(*) AS so_sp
        FROM sanpham
        WHERE MaKhuyenMai IS NOT NULL
        GROUP BY MaKhuyenMai
    ) spc ON spc.MaKhuyenMai = km.MaKhuyenMai
    {$where}
    ORDER BY km.MaKhuyenMai DESC
";
$sql .= " LIMIT " . (int)$perPage . " OFFSET " . (int)$offset; // tránh HY093

$stmt = $pdo->prepare($sql);
pdo_execute_or_errorpage($stmt, $params, 'Tải danh sách khuyến mãi', $backUrl);
$promos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*  Helpers  */
if (!function_exists('safe_dt')) {
    function safe_dt(?string $s): string {
        if (!$s) return '—';
        $ts = @strtotime($s);
        return $ts ? date('d/m/Y H:i', $ts) : '—';
    }
}

if (!function_exists('renderPagination')) {
    function renderPagination(int $totalPages, int $currentPage, array $query = []): string {
        if ($totalPages <= 1) return '';
        $html = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center">';
        $q = $query;

        $prev = max(1, $currentPage - 1);
        $q['page'] = $prev;
        $html .= '<li class="page-item'.($currentPage<=1?' disabled':'').'"><a class="page-link" href="?'.http_build_query($q).'">&laquo;</a></li>';

        $start = max(1, $currentPage - 2);
        $end   = min($totalPages, $currentPage + 2);

        if ($start > 1) {
            $q['page'] = 1;
            $html .= '<li class="page-item"><a class="page-link" href="?'.http_build_query($q).'">1</a></li>';
            if ($start > 2) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        }

        for ($i = $start; $i <= $end; $i++) {
            $q['page'] = $i;
            $active = ($i === $currentPage) ? ' active' : '';
            $html .= '<li class="page-item'.$active.'"><a class="page-link" href="?'.http_build_query($q).'">'.$i.'</a></li>';
        }

        if ($end < $totalPages) {
            if ($end < $totalPages - 1) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
            $q['page'] = $totalPages;
            $html .= '<li class="page-item"><a class="page-link" href="?'.http_build_query($q).'">'.$totalPages.'</a></li>';
        }

        $next = min($totalPages, $currentPage + 1);
        $q['page'] = $next;
        $html .= '<li class="page-item'.($currentPage>=$totalPages?' disabled':'').'"><a class="page-link" href="?'.http_build_query($q).'">&raquo;</a></li>';

        $html .= '</ul></nav>';
        return $html;
    }
}

if (!function_exists('badgeStatus')) {
    function badgeStatus(string $st): string {
        return match($st) {
            'HoatDong' => '<span class="badge bg-success">Hoạt động</span>',
            'TamDung'  => '<span class="badge bg-warning text-dark">Tạm dừng</span>',
            'HetHan'   => '<span class="badge bg-secondary">Hết hạn</span>',
            default    => '<span class="badge bg-light text-dark">—</span>'
        };
    }
}

if (!function_exists('badgeKieu')) {
    function badgeKieu(string $k): string {
        return match($k) {
            'TOAN_SHOP'   => '<span class="badge bg-primary">Toàn shop</span>',
            'PHAM_VI'     => '<span class="badge bg-info text-dark">Phạm vi</span>',
            'MA_GIAM_GIA' => '<span class="badge bg-dark">Mã giảm giá</span>',
            default       => '<span class="badge bg-light text-dark">—</span>'
        };
    }
}

if (!function_exists('formatLoaiGiaTri')) {
    function formatLoaiGiaTri(string $loai, float $gt): string {
        return match($loai) {
            'Phan_Tram'        => rtrim(rtrim(number_format($gt, 2), '0'), '.') . '%',
            'SoTien'           => number_format($gt, 0) . ' ₫',
            'MienPhiVanChuyen' => 'Miễn phí vận chuyển',
            default            => '—'
        };
    }
}

/*  Sidebar chỉ include sau khi không còn khả năng redirect  */
include __DIR__ . '/sidebar.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Khuyến mãi - Admin</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Bootstrap & Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    body{min-height:100vh;display:flex;flex-direction:row;}
    .main-content{flex:1;background:#f8f9fa;}
    .filter-area{background:#fff;padding:12px;border-radius:8px}
    .cell-nowrap{white-space:nowrap}
    .small-muted{font-size:.875rem;color:#6c757d}
    .table>thead th{vertical-align:middle}
  </style>
</head>
<body>

<div class="main-content">
  <div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
      <h4 class="mb-0">Danh sách khuyến mãi</h4>
      <div class="d-flex gap-2">
        <a href="dashboard.php" class="btn btn-outline-secondary">
          <i class="fas fa-arrow-left"></i> Quay lại
        </a>
        <a href="themkhuyenmai.php" class="btn btn-primary">
          <i class="fas fa-plus"></i> Thêm Khuyến Mãi
        </a>
        <a
          href="xuat_khuyenmai_EXCEL.php?<?php
              echo htmlspecialchars(http_build_query([
                  'keyword'=>$keyword,'status'=>$status,'kieu'=>$kieuApDung,'loai'=>$loai
              ]), ENT_QUOTES,'UTF-8');
          ?>"
          class="btn btn-outline-success btn-new-window"
        >
          <i class="fas fa-file-export"></i> XUẤT EXCEL
        </a>
        <a
          href="xuat_khuyenmai_pdf.php?<?php
              echo htmlspecialchars(http_build_query([
                  'keyword'=>$keyword,'status'=>$status,'kieu'=>$kieuApDung,'loai'=>$loai
              ]), ENT_QUOTES,'UTF-8');
          ?>"
          class="btn btn-outline-danger btn-new-window"
        >
          <i class="fas fa-file-pdf"></i> XUẤT PDF
        </a>
      </div>
    </div>

    <!-- Filters -->
    <div class="filter-area mb-3">
      <form class="row g-3" method="GET" action="quanlykhuyenmai.php">
        <div class="col-md-3">
          <label for="keyword" class="form-label">Tìm kiếm</label>
          <input type="text" name="keyword" id="keyword" class="form-control"
                 placeholder="Tên KM / Mã voucher / Mô tả..."
                 value="<?php echo htmlspecialchars($keyword, ENT_QUOTES,'UTF-8'); ?>">
        </div>

        <div class="col-md-3">
          <label for="status" class="form-label">Trạng thái</label>
          <select name="status" id="status" class="form-select">
            <option value="">Tất cả</option>
            <option value="HoatDong" <?php if($status==='HoatDong') echo 'selected';?>>Hoạt động</option>
            <option value="TamDung"  <?php if($status==='TamDung')  echo 'selected';?>>Tạm dừng</option>
            <option value="HetHan"   <?php if($status==='HetHan')   echo 'selected';?>>Hết hạn</option>
          </select>
        </div>

        <div class="col-md-3">
          <label for="kieu" class="form-label">Kiểu áp dụng</label>
          <select name="kieu" id="kieu" class="form-select">
            <option value="">Tất cả</option>
            <option value="TOAN_SHOP"   <?php if($kieuApDung==='TOAN_SHOP')   echo 'selected';?>>Toàn shop</option>
            <option value="PHAM_VI"     <?php if($kieuApDung==='PHAM_VI')     echo 'selected';?>>Phạm vi</option>
            <option value="MA_GIAM_GIA" <?php if($kieuApDung==='MA_GIAM_GIA') echo 'selected';?>>Mã giảm giá</option>
          </select>
        </div>

        <div class="col-md-3">
          <label for="loai" class="form-label">Loại giảm</label>
          <select name="loai" id="loai" class="form-select">
            <option value="">Tất cả</option>
            <option value="Phan_Tram"        <?php if($loai==='Phan_Tram')        echo 'selected';?>>Giảm %</option>
            <option value="SoTien"           <?php if($loai==='SoTien')           echo 'selected';?>>Giảm tiền</option>
            <option value="MienPhiVanChuyen" <?php if($loai==='MienPhiVanChuyen') echo 'selected';?>>Miễn phí vận chuyển</option>
          </select>
        </div>

        <div class="col-12 d-flex align-items-end">
          <div class="w-100 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-50">Lọc</button>
            <a href="quanlykhuyenmai.php" class="btn btn-light w-50">Xóa lọc</a>
          </div>
        </div>
      </form>

      <div class="mt-2 small-muted">
        Tổng: <strong><?php echo number_format($totalRows); ?></strong> khuyến mãi
        <?php if ($keyword || $status || $kieuApDung || $loai): ?>
          (đang áp dụng bộ lọc)
        <?php endif; ?>
      </div>
    </div>

    <!-- Table -->
    <div class="table-responsive">
      <table class="table table-bordered align-middle bg-white">
        <thead class="table-light">
          <tr>
            <th style="width:70px;">STT</th>
            <th>Tên khuyến mãi</th>
            <th style="width:130px;">Kiểu</th>
            <th style="width:160px;">Giá trị</th>
            <th style="width:160px;">Thời gian</th>
            <th style="width:120px;">Trạng thái</th>
            <th style="width:180px;">Phạm vi</th>
            <th style="width:120px;">SP đang áp</th>
            <th style="width:180px;">Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!empty($promos)): ?>
          <?php foreach ($promos as $idx => $row): ?>
            <tr>
              <td class="cell-nowrap"><?php echo (int)($offset + $idx + 1); ?></td>
              <td>
                <div class="fw-semibold"><?php echo htmlspecialchars((string)$row['TenKhuyenMai'], ENT_QUOTES,'UTF-8'); ?></div>
                <?php if (!empty($row['MaVoucher'])): ?>
                  <div class="small-muted">Voucher: <?php echo htmlspecialchars((string)$row['MaVoucher'], ENT_QUOTES,'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if (!empty($row['MoTa'])): ?>
                  <div class="small-muted"><?php echo nl2br(htmlspecialchars((string)$row['MoTa'], ENT_QUOTES,'UTF-8')); ?></div>
                <?php endif; ?>
              </td>

              <td><?php echo badgeKieu((string)$row['KieuApDung']); ?></td>

              <td>
                <div class="fw-semibold">
                  <?php echo formatLoaiGiaTri((string)$row['Loai'], (float)$row['GiaTri']); ?>
                </div>
                <?php if ($row['GiamToiDa'] !== null && (float)$row['GiamToiDa'] > 0): ?>
                  <div class="small-muted">Giảm tối đa: <?php echo number_format((float)$row['GiamToiDa'], 0); ?> ₫</div>
                <?php endif; ?>
                <?php if ($row['DonToiThieu'] !== null && (float)$row['DonToiThieu'] > 0): ?>
                  <div class="small-muted">Đơn tối thiểu: <?php echo number_format((float)$row['DonToiThieu'], 0); ?> ₫</div>
                <?php endif; ?>
              </td>

              <td class="cell-nowrap">
                <div><?php echo htmlspecialchars(safe_dt($row['NgayBatDau']), ENT_QUOTES,'UTF-8'); ?></div>
                <div>→ <?php echo htmlspecialchars(safe_dt($row['NgayKetThuc']), ENT_QUOTES,'UTF-8'); ?></div>
              </td>

              <td><?php echo badgeStatus((string)$row['TrangThai']); ?></td>

              <td>
                <?php
                  $scope = [];
                  if ((int)$row['ApDungToanCuaHang'] === 1) $scope[] = 'Toàn shop';
                  if ((int)$row['ChoPhepCongDon'] === 1)   $scope[] = 'Cho phép cộng dồn';
                  if (!empty($row['SoLanSuDungToiDa']) && (int)$row['SoLanSuDungToiDa'] > 0) {
                      $scope[] = 'Tổng lượt tối đa: '.(int)$row['SoLanSuDungToiDa'];
                  }
                  if ((int)$row['GioiHanTheoKhach'] === 1) {
                      $scope[] = 'Giới hạn theo KH'
                          . (!empty($row['SoLanSuDungToiDaMoiKhach']) ? ' ('.(int)$row['SoLanSuDungToiDaMoiKhach'].' lần/KH)' : '');
                  }
                  echo !empty($scope) ? implode('<br>', $scope) : '—';
                ?>
              </td>

              <td class="text-center">
                <div class="fw-semibold"><?php echo (int)$row['SoSP']; ?> SP</div>
                <a class="small" href="danhsachsanpham.php?promo=<?php echo (int)$row['MaKhuyenMai']; ?>">
                  Xem sản phẩm
                </a>
              </td>

              <td class="cell-nowrap">
                <a href="suakhuyenmai.php?id=<?php echo (int)$row['MaKhuyenMai']; ?>" class="btn btn-sm btn-warning" title="Sửa">
                  <i class="fas fa-edit"></i>
                </a>
                <a href="gan_khuyenmai_sanpham.php?id=<?php echo (int)$row['MaKhuyenMai']; ?>" class="btn btn-sm btn-info text-white" title="Gán SP">
                  <i class="fas fa-link"></i>
                </a>
                <a href="xoakhuyenmai.php?id=<?php echo (int)$row['MaKhuyenMai']; ?>" class="btn btn-sm btn-danger"
                   onclick="return confirm('Xóa khuyến mãi này? (Lưu ý: các sản phẩm đang gắn MaKhuyenMai sẽ cần bỏ liên kết)');" title="Xóa">
                  <i class="fas fa-trash-alt"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="9" class="text-center">Không tìm thấy khuyến mãi.</td></tr>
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
          ['keyword'=>$keyword, 'status'=>$status, 'kieu'=>$kieuApDung, 'loai'=>$loai]
        );
      ?>
    </div>

  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
