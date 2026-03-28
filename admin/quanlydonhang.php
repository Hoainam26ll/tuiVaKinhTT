<?php
declare(strict_types=1);

/**
 * admin/quanlydonhang.php
 * - Quản lý đơn hàng + lọc + phân trang
 * - Kết hợp:
 *   + auth.php  -> bảo vệ quyền + CSRF + load connect.php (+ batloisql.php)
 *   + batloisql.php -> pdo_execute_or_errorpage + enable_pdo_global_handler_page
 */

// ===== 1) AUTH + DB + HANDLER LỖI =====
require_once __DIR__ . '/auth.php';   // session_start + require ../connect.php + CSRF helpers
require_staff_or_admin($pdo);         // chỉ cho Nhân viên / Quản trị viên

// BẬT TRANG LỖI TOÀN CỤC RIÊNG CHO TRANG NÀY (backUrl = URL hiện tại)
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = $_SERVER['PHP_SELF'] . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  HÀM PHỤ  */
function hasColumn(PDO $pdo, string $table, string $col): bool {
    static $cache = [];
    $key = $table . '|' . $col;
    if (isset($cache[$key])) return $cache[$key];

    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() 
          AND TABLE_NAME   = ? 
          AND COLUMN_NAME  = ?
    ");

    if (function_exists('pdo_execute_or_errorpage')) {
        pdo_execute_or_errorpage($stmt, [$table, $col], 'Kiểm tra cột', null, 15);
    } else {
        $stmt->execute([$table, $col]);
    }

    return $cache[$key] = ((int)$stmt->fetchColumn() > 0);
}

function fmt_money($n): string {
    return number_format((float)$n, 0, ',', '.') . '₫';
}

/*  TỪ ĐIỂN TRẠNG THÁI  */
$ORDER_STATUS = ['Cho Thanh Toan','Cho Xac Nhan', 'Dang Giao', 'Hoan Thanh', 'Huy'];
$SHIP_STATUS  = ['Chua Van Chuyen', 'Dang Van Chuyen', 'Da Giao Thanh Cong', 'Giao That Bai'];

/*  CỘT TUỲ CHỌN  */
$has_PhiVC   = hasColumn($pdo, 'donhang', 'PhiVanChuyen');
$has_GhiChu  = hasColumn($pdo, 'donhang', 'GhiChu');
$has_HTTT    = hasColumn($pdo, 'donhang', 'HinhThucThanhToan');
$has_MaDV    = hasColumn($pdo, 'donhang', 'MaDonVi');
$has_Voucher = hasColumn($pdo, 'donhang', 'MaVoucher');

/*  BỘ LỌC & PHÂN TRANG  */
$statusFilter  = trim($_GET['status']  ?? 'All');
$shipFilter    = trim($_GET['ship']    ?? 'All');
$carrierId     = (int)($_GET['carrier'] ?? 0);
$q             = trim($_GET['q']       ?? '');
$dateFrom      = trim($_GET['from']    ?? '');
$dateTo        = trim($_GET['to']      ?? '');
$addressFilter = trim($_GET['address'] ?? 'All');   // bộ lọc địa chỉ
$page          = max(1, (int)($_GET['page'] ?? 1));
$perPage       = 10;
$offset        = ($page - 1) * $perPage;

/*  HÀNH ĐỘNG POST  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    /* Thêm đơn vị vận chuyển nhanh */
    if ($act === 'add_carrier') {
        csrf_check();

        $descStmt = $pdo->query("DESCRIBE donvivanchuyen");
        $desc = $descStmt ? $descStmt->fetchAll(PDO::FETCH_COLUMN) : [];

        $input = [
            'TenDonVi' => trim($_POST['TenDonVi'] ?? ''),
            'SDT'      => trim($_POST['SDT']      ?? ''),
            'Email'    => trim($_POST['Email']    ?? ''),
            'DiaChi'   => trim($_POST['DiaChi']   ?? ''),
            'GhiChu'   => trim($_POST['GhiChu']   ?? ''),
        ];

        if ($input['TenDonVi'] === '') {
            die('Tên đơn vị vận chuyển là bắt buộc.');
        }

        $cols  = [];
        $vals  = [];
        $place = [];
        foreach ($input as $k => $v) {
            if (in_array($k, $desc, true)) {
                $cols[]  = $k;
                $vals[]  = $v;
                $place[] = '?';
            }
        }

        if ($cols) {
            $sql  = "INSERT INTO donvivanchuyen (" . implode(',', $cols) . ") VALUES (" . implode(',', $place) . ")";
            $stmt = $pdo->prepare($sql);
            if (function_exists('pdo_execute_or_errorpage')) {
                pdo_execute_or_errorpage($stmt, $vals, 'Thêm đơn vị vận chuyển');
            } else {
                $stmt->execute($vals);
            }
            $newId = (int)$pdo->lastInsertId();
            header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET) . '#addedCarrier=' . $newId);
            exit();
        }
    }

    /* Cập nhật trạng thái đơn */
    if ($act === 'update_status') {
        csrf_check();

        $id        = (int)($_POST['id'] ?? 0);
        $newStatus = trim($_POST['new_status'] ?? '');
        $newShip   = trim($_POST['new_ship']   ?? '');
        $newCarr   = (int)($_POST['new_carrier'] ?? 0);
        $ghiChu    = trim($_POST['ghi_chu'] ?? '');
        $httt      = trim($_POST['hinh_thuc_thanh_toan'] ?? '');
        $phiVC     = $_POST['phi_van_chuyen'] ?? null;
        $maVoucher = trim($_POST['ma_voucher'] ?? '');

        if ($id > 0) {
            $sets   = [];
            $params = [];

            if ($newStatus !== '' && in_array($newStatus, $ORDER_STATUS, true)) {
                $sets[]   = "TrangThai=?";
                $params[] = $newStatus;
            }
            if ($newShip !== '' && in_array($newShip, $SHIP_STATUS, true)) {
                $sets[]   = "TrangThaiGiaoHang=?";
                $params[] = $newShip;
            }
            if ($has_MaDV && $newCarr > 0) {
                $sets[]   = "MaDonVi=?";
                $params[] = $newCarr;
            }
            if ($has_GhiChu) {
                $sets[]   = "GhiChu=?";
                $params[] = $ghiChu;
            }
            if ($has_HTTT) {
                $sets[]   = "HinhThucThanhToan=?";
                $params[] = $httt;
            }
            if ($has_PhiVC && $phiVC !== '') {
                $sets[]   = "PhiVanChuyen=?";
                $params[] = (float)$phiVC;
            }
            if ($has_Voucher) {
                $sets[]   = "MaVoucher=?";
                $params[] = ($maVoucher === '' ? null : $maVoucher);
            }

            if ($sets) {
                $sql      = "UPDATE donhang SET " . implode(', ', $sets) . " WHERE MaDonHang=?";
                $params[] = $id;
                $stmt     = $pdo->prepare($sql);
                if (function_exists('pdo_execute_or_errorpage')) {
                    pdo_execute_or_errorpage($stmt, $params, 'Cập nhật trạng thái đơn');
                } else {
                    $stmt->execute($params);
                }
            }
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
        exit();
    }

    /* Xoá đơn */
    if ($act === 'delete') {
        csrf_check();

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("DELETE FROM chitiethoadon WHERE MaDonHang=?");
                pdo_execute_or_errorpage($stmt, [$id], 'Xoá chi tiết đơn');

                if (hasColumn($pdo, 'baohanh', 'MaDonHang')) {
                    $stmt = $pdo->prepare("DELETE FROM baohanh WHERE MaDonHang=?");
                    pdo_execute_or_errorpage($stmt, [$id], 'Xoá bảo hành');
                }
                if (hasColumn($pdo, 'doitrasanpham', 'MaDonHang')) {
                    $stmt = $pdo->prepare("DELETE FROM doitrasanpham WHERE MaDonHang=?");
                    pdo_execute_or_errorpage($stmt, [$id], 'Xoá đổi trả');
                }

                $stmt = $pdo->prepare("DELETE FROM donhang WHERE MaDonHang=?");
                pdo_execute_or_errorpage($stmt, [$id], 'Xoá đơn hàng');

                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                sql_error_page($e, 'Xoá đơn hàng', $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET), 15);
            }
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
        exit();
    }
}

/*  DỮ LIỆU CHO COMBO  */
$carriers  = [];
$addresses = [];
try {
    $stc = $pdo->query("SELECT MaDonVi, TenDonVi FROM donvivanchuyen ORDER BY TenDonVi");
    if ($stc) {
        $carriers = $stc->fetchAll(PDO::FETCH_ASSOC);
    }

    // Lấy DISTINCT địa chỉ khách hàng để làm combo lọc
    $sta = $pdo->query("SELECT DISTINCT DiaChi FROM khachhang WHERE DiaChi IS NOT NULL AND DiaChi <> '' ORDER BY DiaChi ASC");
    if ($sta) {
        $addresses = $sta->fetchAll(PDO::FETCH_COLUMN);
    }
} catch (PDOException $e) {
    $carriers  = [];
    $addresses = [];
}

/*  XÂY DỰNG WHERE  */
$where = ["1=1"];
$bind  = [];

if ($statusFilter !== 'All' && $statusFilter !== '') {
    $where[] = "dh.TrangThai=?";
    $bind[]  = $statusFilter;
}
if ($shipFilter !== 'All' && $shipFilter !== '') {
    $where[] = "dh.TrangThaiGiaoHang=?";
    $bind[]  = $shipFilter;
}
if ($carrierId > 0 && $has_MaDV) {
    $where[] = "dh.MaDonVi=?";
    $bind[]  = $carrierId;
}
// Lọc địa chỉ cụ thể
if ($addressFilter !== 'All' && $addressFilter !== '') {
    $where[] = "kh.DiaChi = ?";
    $bind[]  = $addressFilter;
}

if ($q !== '') {
    $where[] = "(dh.MaDonHang=? OR kh.HoVaTen LIKE ? OR kh.SDT LIKE ? OR kh.DiaChi LIKE ?)";
    $bind[]  = ctype_digit($q) ? (int)$q : -999999;
    $like    = "%$q%";
    $bind[]  = $like;
    $bind[]  = $like;
    $bind[]  = $like;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = "DATE(dh.NgayMuaHang)>=?";
    $bind[]  = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = "DATE(dh.NgayMuaHang)<=?";
    $bind[]  = $dateTo;
}

/*  ĐẾM DÒNG  */
$sqlCount = "
    SELECT COUNT(*) 
    FROM donhang dh 
    LEFT JOIN khachhang kh ON kh.MaKhachHang = dh.MaKhachHang
    WHERE " . implode(' AND ', $where);

$st = $pdo->prepare($sqlCount);
pdo_execute_or_errorpage($st, $bind, 'Đếm đơn hàng');
$totalRows  = (int)$st->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

/*  TẢI DỮ LIỆU TRANG  */
$optCols = [];
if ($has_PhiVC)   $optCols[] = "dh.PhiVanChuyen";
if ($has_GhiChu)  $optCols[] = "dh.GhiChu";
if ($has_HTTT)    $optCols[] = "dh.HinhThucThanhToan";
if ($has_Voucher) $optCols[] = "dh.MaVoucher";

$sql = "
SELECT 
  dh.MaDonHang, dh.TongTien, dh.TrangThai, dh.TrangThaiGiaoHang, dh.NgayMuaHang,
  " . ($optCols ? implode(',', $optCols) . ',' : '') . "
  kh.HoVaTen AS TenKhachHang, kh.SDT, kh.DiaChi,
  " . ($has_MaDV ? "dv.TenDonVi," : "") . "
  COUNT(DISTINCT cthd.MaChiTietHoaDon) AS SoDongSP,
  GROUP_CONCAT(DISTINCT ncc.TenNhaCungCap ORDER BY ncc.TenNhaCungCap SEPARATOR ', ') AS NhaCungCap
FROM donhang dh
LEFT JOIN khachhang kh ON kh.MaKhachHang = dh.MaKhachHang
" . ($has_MaDV ? "LEFT JOIN donvivanchuyen dv ON dv.MaDonVi = dh.MaDonVi" : "") . "
LEFT JOIN chitiethoadon cthd ON cthd.MaDonHang = dh.MaDonHang
LEFT JOIN sanpham sp ON sp.MaSanPham = cthd.MaSanPham
LEFT JOIN nhacungcap ncc ON ncc.MaNhaCungCap = sp.MaNhaCungCap
WHERE " . implode(' AND ', $where) . "
GROUP BY dh.MaDonHang
ORDER BY dh.NgayMuaHang DESC
LIMIT $perPage OFFSET $offset";

$st = $pdo->prepare($sql);
pdo_execute_or_errorpage($st, $bind, 'Tải trang đơn hàng');
$orders = $st->fetchAll(PDO::FETCH_ASSOC);

/*  HUY HIỆU (BADGE)  */
function badgeOrder($st) {
    return match ($st) {
        'Cho Thanh Toan' => '<span class="badge bg-info text-dark">Chờ thanh toán</span>',
        'Cho Xac Nhan' => '<span class="badge bg-warning text-dark">Chờ xác nhận</span>',
        'Dang Giao'    => '<span class="badge bg-primary">Đang giao</span>',
        'Hoan Thanh'   => '<span class="badge bg-success">Hoàn thành</span>',
        'Huy'          => '<span class="badge bg-danger">Đã hủy</span>',
        default        => '<span class="badge bg-secondary">Không rõ</span>',
    };
}
function badgeShip($st) {
    return match ($st) {
        'Chua Van Chuyen'    => '<span class="badge bg-secondary">Chưa vận chuyển</span>',
        'Dang Van Chuyen'    => '<span class="badge bg-info text-dark">Đang vận chuyển</span>',
        'Da Giao Thanh Cong' => '<span class="badge bg-success">Đã giao thành công</span>',
        'Giao That Bai'      => '<span class="badge bg-danger">Giao thất bại</span>',
        default              => '<span class="badge bg-light text-dark">Không rõ</span>',
    };
}

/*  GIỮ THAM SỐ TRÊN URL  */
$qsKeep    = $_GET;
unset($qsKeep['page']);
$qsCurrent = http_build_query($qsKeep);

// Sidebar admin
include('sidebar.php');
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Quản lý đơn hàng</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
  .main-content{min-height:100vh;background:#f8f9fa}
  .filter-card{background:#fff;padding:10px;border-radius:5px;}
  .btn-icon{padding:.25rem .5rem}
  .text-nowrap{white-space:nowrap}
  .btn-square{ width:36px;height:36px;padding:0;display:inline-flex;align-items:center;justify-content:center;border-radius:.5rem;border-width:1.5px;}
  .btn-square i{ font-size:14px; line-height:1; }
  .btn-square:focus{ box-shadow:none; }
  .btn-square:hover{ transform: translateY(-1px); }
  .btn-square:active{ transform: translateY(0); }
  .actions .btn-square{ margin-right:.25rem; }
  .actions .btn-square:last-child{ margin-right:0; }
  @media print { .filter-card, .actions, .export-toolbar, .pagination, .btn, a[href], form[action], .modal { display:none !important; } }
  body { min-height: 100vh; display: flex; flex-direction: row; }
  .sidebar { width: 250px; background-color: #343a40; min-height: 100vh; }
  .sidebar .nav-link { color: #fff; }
  .sidebar .nav-link:hover { background-color: #495057; }
  .main-content { flex: 1; background-color: #f8f9fa; }
  .navbar-brand { font-size: 1.1rem; }
</style>
</head>
<body>
<div class="main-content">
  <div class="container-fluid py-4">

    <!-- Tiêu đề + Xuất -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
      <div class="d-flex align-items-center gap-2">
        <h4 class="mb-0"><i class="fa-solid fa-receipt me-2"></i>Danh sách đơn hàng</h4>
        <span class="badge bg-secondary">Tổng: <?= number_format($totalRows) ?></span>
      </div>

      <div class="export-toolbar d-flex gap-2">
        <a class="btn btn-outline-success"
           href="xuat_donhang_excel.php?<?= $qsCurrent ?>&scope=all">
          <i class="fa-solid fa-file-excel me-1"></i>Xuất XLSX
        </a>

        <a class="btn btn-outline-danger"
           href="xuat_donhang_pdf.php?<?= $qsCurrent ?>&scope=all"
           target="_blank" rel="noopener">
          <i class="fa-solid fa-file-pdf me-1"></i>Xuất PDF
        </a>
      </div>
    </div>

    <!-- Bộ lọc -->
    <div class="card shadow-sm mb-3 filter-card">
      <div class="card-body">
        <form class="row g-3" method="GET">

          <!-- Trạng thái đơn -->
          <div class="col-md-3">
            <label class="form-label">Trạng thái đơn hàng</label>
            <select name="status" class="form-select">
              <option value="All"<?= $statusFilter==='All'?' selected':'';?>>Tất cả</option>
              <?php foreach($ORDER_STATUS as $v): ?>
                <option value="<?=htmlspecialchars($v)?>"<?= $statusFilter===$v?' selected':'';?>>
                  <?= htmlspecialchars($v) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Trạng thái giao -->
          <div class="col-md-3">
            <label class="form-label">Trạng thái giao hàng</label>
            <select name="ship" class="form-select">
              <option value="All"<?= $shipFilter==='All'?' selected':'';?>>Tất cả</option>
              <?php foreach($SHIP_STATUS as $v): ?>
                <option value="<?=htmlspecialchars($v)?>"<?= $shipFilter===$v?' selected':'';?>>
                  <?= htmlspecialchars($v) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Đơn vị vận chuyển -->
          <div class="col-md-3">
            <label class="form-label">Đơn vị vận chuyển</label>
            <select name="carrier" class="form-select" <?= $has_MaDV ? '' : 'disabled' ?>>
              <option value="0"<?= $carrierId===0?' selected':'';?>>Tất cả</option>
              <?php foreach($carriers as $c): ?>
                <option value="<?=$c['MaDonVi']?>" <?= $carrierId==$c['MaDonVi']?' selected':''; ?>>
                  <?= htmlspecialchars($c['TenDonVi']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if(!$has_MaDV): ?>
              <div class="form-text text-danger">Bảng đơn hàng chưa có cột MaDonVi.</div>
            <?php endif; ?>
          </div>

          <!-- Từ khóa -->
          <div class="col-md-3">
            <label class="form-label">Từ khóa tìm kiếm</label>
            <input type="text" name="q" class="form-control"
                   value="<?= htmlspecialchars($q) ?>"
                   placeholder="Mã đơn / Tên khách / SĐT / Địa chỉ">
          </div>

          <!-- Từ ngày -->
          <div class="col-md-3">
            <label class="form-label">Từ ngày</label>
            <input type="date" name="from" class="form-control"
                   value="<?= htmlspecialchars($dateFrom) ?>">
          </div>

          <!-- Đến ngày -->
          <div class="col-md-3">
            <label class="form-label">Đến ngày</label>
            <input type="date" name="to" class="form-control"
                   value="<?= htmlspecialchars($dateTo) ?>">
          </div>

          <!-- Địa chỉ khách hàng (lấy từ SQL) -->
          <div class="col-md-3">
            <label class="form-label">Địa chỉ khách hàng</label>
            <select name="address" class="form-select">
              <option value="All"<?= $addressFilter==='All'?' selected':''; ?>>Tất cả</option>
              <?php foreach ($addresses as $addr): ?>
                <option value="<?= htmlspecialchars($addr) ?>"
                        <?= $addressFilter === $addr ? 'selected' : '' ?>>
                  <?= htmlspecialchars($addr) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Nút -->
          <div class="col-md-3 d-flex align-items-end gap-2">
            <button class="btn btn-primary w-100">
              <i class="fa-solid fa-filter me-1"></i>Lọc
            </button>
            <a class="btn btn-light w-100" href="quanlydonhang.php" title="Xóa bộ lọc">
              Xóa lọc
            </a>
          </div>

        </form>
      </div>
    </div>

    <!-- Bảng -->
    <div class="table-responsive shadow-sm">
      <table class="table table-hover align-middle bg-white">
        <thead class="table-light">
          <tr>
            <th class="text-center text-nowrap" style="width:70px">STT</th>
            <th>Khách hàng</th>
            <th>Liên hệ</th>
            <th>Nhà cung cấp</th>
            <th class="text-end" style="width:140px">Giá trị</th>
            <?php if($has_PhiVC): ?><th class="text-end text-nowrap" style="width:140px">Phí vận chuyển</th><?php endif; ?>
            <?php if($has_HTTT): ?><th class="text-nowrap" style="width:160px">Hình thức thanh toán</th><?php endif; ?>
            <?php if($has_Voucher): ?><th class="text-nowrap" style="width:120px">Mã voucher</th><?php endif; ?>
            <th style="width:160px">Trạng thái đơn</th>
            <th style="width:180px">Trạng thái giao</th>
            <th>Đơn vị vận chuyển</th>
            <th class="text-nowrap" style="width:160px">Ngày đặt</th>
            <th style="width:260px">Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php
        $stt = $offset;
        if ($orders):
          foreach($orders as $o):
        ?>
          <tr>
            <td class="text-center fw-semibold"><?= ++$stt ?></td>
            <td>
              <?= htmlspecialchars($o['TenKhachHang'] ?: 'Khách vãng lai') ?><br>
              <span class="text-muted small">
                Đơn #<?= (int)$o['MaDonHang'] ?> · SP dòng: <?= (int)$o['SoDongSP'] ?>
              </span>
            </td>
            <td class="small">
              <div><i class="fa-solid fa-phone me-1"></i><?= htmlspecialchars($o['SDT'] ?? '-') ?></div>
              <div class="text-truncate" style="max-width:220px">
                <i class="fa-solid fa-location-dot me-1"></i><?= htmlspecialchars($o['DiaChi'] ?? '-') ?>
              </div>
            </td>
            <td class="small"><?= htmlspecialchars($o['NhaCungCap'] ?: '-') ?></td>
            <td class="text-end fw-semibold"><?= fmt_money($o['TongTien']) ?></td>
            <?php if($has_PhiVC): ?>
              <td class="text-end">
                <?= isset($o['PhiVanChuyen']) ? fmt_money($o['PhiVanChuyen']) : '—' ?>
              </td>
            <?php endif; ?>
            <?php if($has_HTTT): ?>
              <td><?= htmlspecialchars($o['HinhThucThanhToan'] ?? '—') ?></td>
            <?php endif; ?>
            <?php if($has_Voucher): ?>
              <td><?= htmlspecialchars($o['MaVoucher'] ?? '—') ?></td>
            <?php endif; ?>
            <td><?= badgeOrder($o['TrangThai']) ?></td>
            <td><?= badgeShip($o['TrangThaiGiaoHang']) ?></td>
            <td class="small"><?= htmlspecialchars(($o['TenDonVi'] ?? '-') ) ?></td>
            <td><?= htmlspecialchars($o['NgayMuaHang']) ?></td>
            <td>
              <div class="d-flex flex-wrap gap-1 actions">
                <button class="btn btn-secondary btn-square"
                        onclick="openDetailModal(<?= (int)$o['MaDonHang'] ?>)"
                        title="Xem chi tiết đơn #<?= (int)$o['MaDonHang'] ?>">
                  <i class="fa-solid fa-table-list"></i>
                </button>
                <a class="btn btn-outline-dark btn-square"
                   href="hoadon_pdf.php?mode=view&id=<?= (int)$o['MaDonHang'] ?>"
                   target="_blank"
                   title="Xem hoá đơn PDF #<?= (int)$o['MaDonHang'] ?>">
                  <i class="fa-solid fa-file-invoice"></i>
                </a>
                <button class="btn btn-outline-primary btn-square"
                        data-bs-toggle="modal"
                        data-bs-target="#mdStatus<?= (int)$o['MaDonHang'] ?>"
                        title="Cập nhật đơn #<?= (int)$o['MaDonHang'] ?>">
                  <i class="fa-solid fa-pen-to-square"></i>
                </button>
                <form method="POST" class="d-inline"
                      onsubmit="return confirm('Xoá đơn #<?= (int)$o['MaDonHang'] ?>?');">
                  <?= csrf_field(); ?>
                  <input type="hidden" name="id" value="<?= (int)$o['MaDonHang'] ?>">
                  <input type="hidden" name="action" value="delete">
                  <button class="btn btn-outline-danger btn-square"
                          title="Xoá đơn #<?= (int)$o['MaDonHang'] ?>">
                    <i class="fa-solid fa-trash"></i>
                  </button>
                </form>
              </div>

              <!-- Modal cập nhật -->
              <div class="modal fade" id="mdStatus<?= (int)$o['MaDonHang'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                  <div class="modal-content">
                    <form method="POST">
                      <div class="modal-header">
                        <h6 class="modal-title">Cập nhật đơn #<?= (int)$o['MaDonHang'] ?></h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                      </div>
                      <div class="modal-body">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="id" value="<?= (int)$o['MaDonHang'] ?>">
                        <input type="hidden" name="action" value="update_status">
                        <div class="mb-2">
                          <label class="form-label">Trạng thái đơn</label>
                          <select name="new_status" class="form-select">
                            <option value="">— Không đổi —</option>
                            <?php foreach($ORDER_STATUS as $st): ?>
                              <option value="<?=htmlspecialchars($st)?>" <?= $st===$o['TrangThai']?'selected':''; ?>>
                                <?=htmlspecialchars($st)?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                        <div class="mb-2">
                          <label class="form-label">Trạng thái giao</label>
                          <select name="new_ship" class="form-select">
                            <option value="">— Không đổi —</option>
                            <?php foreach($SHIP_STATUS as $st): ?>
                              <option value="<?=htmlspecialchars($st)?>" <?= $st===$o['TrangThaiGiaoHang']?'selected':''; ?>>
                                <?=htmlspecialchars($st)?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                        <?php if ($has_MaDV): ?>
                          <div class="mb-2">
                            <label class="form-label">Đơn vị vận chuyển</label>
                            <div class="input-group">
                              <select name="new_carrier" class="form-select">
                                <option value="0">— Không đổi —</option>
                                <?php foreach($carriers as $c): ?>
                                  <option value="<?=$c['MaDonVi']?>"
                                    <?= (($o['TenDonVi']??'')===$c['TenDonVi']?'selected':''); ?>>
                                    <?=htmlspecialchars($c['TenDonVi'])?>
                                  </option>
                                <?php endforeach; ?>
                              </select>
                              <button class="btn btn-outline-success" type="button"
                                      data-bs-target="#mdAddCarrier" data-bs-toggle="modal">
                                <i class="fa-solid fa-plus"></i>
                              </button>
                            </div>
                          </div>
                        <?php endif; ?>
                        <?php if($has_HTTT): ?>
                          <div class="mb-2">
                            <label class="form-label">Hình thức thanh toán</label>
                            <input type="text" name="hinh_thuc_thanh_toan" class="form-control"
                                   value="<?= htmlspecialchars($o['HinhThucThanhToan'] ?? '') ?>">
                          </div>
                        <?php endif; ?>
                        <?php if($has_PhiVC): ?>
                          <div class="mb-2">
                            <label class="form-label">Phí vận chuyển</label>
                            <input type="number" step="0.01" name="phi_van_chuyen" class="form-control"
                                   value="<?= htmlspecialchars($o['PhiVanChuyen'] ?? '') ?>">
                          </div>
                        <?php endif; ?>
                        <?php if($has_Voucher): ?>
                          <div class="mb-2">
                            <label class="form-label">Mã voucher</label>
                            <input type="text" name="ma_voucher" class="form-control"
                                   value="<?= htmlspecialchars($o['MaVoucher'] ?? '') ?>">
                          </div>
                        <?php endif; ?>
                        <?php if($has_GhiChu): ?>
                          <div class="mb-2">
                            <label class="form-label">Ghi chú</label>
                            <textarea name="ghi_chu" rows="2" class="form-control">
<?= htmlspecialchars($o['GhiChu'] ?? '') ?></textarea>
                          </div>
                        <?php endif; ?>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Huỷ</button>
                        <button class="btn btn-primary">
                          <i class="fa-solid fa-floppy-disk me-1"></i>Lưu
                        </button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
            </td>
          </tr>
        <?php
          endforeach;
        else: ?>
          <tr>
            <td colspan="15" class="text-center py-4 text-muted">
              Không có đơn hàng nào.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Phân trang -->
    <?php if ($totalPages > 1): ?>
      <nav class="mt-3">
        <ul class="pagination justify-content-center">
          <?php $qs=$qsKeep; $qs['page']=max(1,$page-1); ?>
          <li class="page-item <?= $page<=1?'disabled':'' ?>">
            <a class="page-link" href="?<?=http_build_query($qs)?>">«</a>
          </li>
          <?php
          $start=max(1,$page-2); $end=min($totalPages,$page+2);
          for($i=$start;$i<=$end;$i++):
            $qs['page']=$i;
          ?>
            <li class="page-item <?= $i===$page?'active':'' ?>">
              <a class="page-link" href="?<?=http_build_query($qs)?>"><?= $i ?></a>
            </li>
          <?php endfor;
          $qs['page']=min($totalPages,$page+1); ?>
          <li class="page-item <?= $page>=$totalPages?'disabled':'' ?>">
            <a class="page-link" href="?<?=http_build_query($qs)?>">»</a>
          </li>
        </ul>
      </nav>
    <?php endif; ?>

  </div>
</div>

<!-- Modal: Chi tiết đơn (AJAX) -->
<div class="modal fade" id="orderDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title">Chi tiết đơn hàng</h6>
        <button type="button" class="btn-close ms-2" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="orderDetailBody">Đang tải...</div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-light" data-bs-dismiss="modal">Đóng</button>
        <button type="button" class="btn btn-sm btn-outline-danger"
                id="btnExportInvoicePdf" style="display:none">
          <i class="fa-solid fa-file-pdf me-1"></i>In hoá đơn PDF
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Modal: Thêm Đơn vị vận chuyển -->
<div class="modal fade" id="mdAddCarrier" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <div class="modal-header">
          <h6 class="modal-title">
            <i class="fa-solid fa-truck me-2"></i>Thêm đơn vị vận chuyển
          </h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <?= csrf_field(); ?>
          <input type="hidden" name="action" value="add_carrier">
          <div class="mb-2">
            <label class="form-label">Tên đơn vị *</label>
            <input type="text" name="TenDonVi" class="form-control" required>
          </div>
          <div class="row g-2">
            <div class="col-md-6">
              <label class="form-label">SĐT</label>
              <input type="text" name="SDT" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" name="Email" class="form-control">
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label">Địa chỉ</label>
            <input type="text" name="DiaChi" class="form-control">
          </div>
          <div>
            <label class="form-label">Ghi chú</label>
            <textarea name="GhiChu" rows="2" class="form-control"></textarea>
          </div>
          <div class="form-text">
            Hệ thống chỉ lưu các cột có sẵn trong bảng <code>donvivanchuyen</code>.
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Huỷ</button>
          <button class="btn btn-success">
            <i class="fa-solid fa-plus me-1"></i>Thêm
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
async function openDetailModal(orderId){
  const modalEl = document.getElementById('orderDetailModal');
  const bodyEl  = document.getElementById('orderDetailBody');
  const btnPdf  = document.getElementById('btnExportInvoicePdf');
  bodyEl.innerHTML = 'Đang tải...';
  btnPdf.style.display = 'none';
  btnPdf.onclick = () => window.open('hoadon_pdf.php?mode=view&id='+orderId, '_blank');

  try{
    const res = await fetch('chitietdonhang.php?id='+orderId, {cache:'no-store'});
    bodyEl.innerHTML = await res.text();
    btnPdf.style.display = 'inline-block';
  }catch(e){
    bodyEl.innerHTML = '<div class="text-danger">Không tải được chi tiết đơn.</div>';
  }
  new bootstrap.Modal(modalEl).show();
}

// Sau khi thêm đơn vị VC thì tự chọn vào combo lọc
(() => {
  const hash = location.hash;
  if (hash.startsWith('#addedCarrier=')) {
    const id = hash.split('=')[1];
    const sel = document.querySelector('select[name="carrier"]');
    if (sel && id) { sel.value = id; }
    history.replaceState({}, '', location.pathname + location.search);
  }
})();
</script>
</body>
</html>
