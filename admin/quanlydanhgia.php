<?php

declare(strict_types=1);

// 1. Kết nối & Auth
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// 2. Thư viện gửi mail
require_once __DIR__ . '/mail_helper.php';

// Bật trang lỗi toàn cục (nếu có cấu hình)
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = $_SERVER['PHP_SELF'] . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  CONSTANTS  */
$STATUS_LIST = ['ChoDuyet' => 'Chờ duyệt', 'DaDuyet' => 'Đã duyệt', 'TuChoi' => 'Từ chối', 'An' => 'Ẩn'];

/*  HELPER FUNCTIONS  */

// 1. Lấy thông tin nhân viên đang đăng nhập để ghi log
function current_staff_info_logger(PDO $pdo) {
    $id = $_SESSION['user']['MaTaiKhoan'] ?? 0;
    $stmt = $pdo->prepare("SELECT HoVaTen, Email FROM nhanvien WHERE MaTaiKhoan = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['HoVaTen' => 'Admin', 'Email' => 'admin@dream-bag.com'];
}

// 2. Hàm ghi log vào bảng phanhoi_thongbao (Giống quanlythongbao.php)
function log_phanhoi_action(PDO $pdo, $loai, $refId, $noiDung, $emailNhan, $tenNhan, $status = 'ThanhCong') {
    $staff = current_staff_info_logger($pdo);
    $maTaiKhoan = $_SESSION['user']['MaTaiKhoan'] ?? null;
    
    $sql = "INSERT INTO phanhoi_thongbao (Loai, ThamChieuID, MaTaiKhoan, TenNguoiTraLoi, HoTenNguoiNhan, EmailNguoiNhan, NoiDung, TrangThaiGui)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $pdo->prepare($sql)->execute([
        $loai, $refId, $maTaiKhoan, 
        $staff['HoVaTen'], $tenNhan, $emailNhan, $noiDung, $status
    ]);
}

// 3. Render Sao
function renderStars(int $stars): string {
    $html = '<div class="text-warning" style="font-size: 0.9rem;">';
    for ($i = 1; $i <= 5; $i++) {
        $html .= ($i <= $stars) ? '<i class="fa-solid fa-star"></i>' : '<i class="fa-regular fa-star"></i>';
    }
    $html .= '</div>';
    return $html;
}

// 4. Badge trạng thái
function badgeStatus($st): string {
    return match ($st) {
        'ChoDuyet' => '<span class="badge bg-warning text-dark">Chờ duyệt</span>',
        'DaDuyet'  => '<span class="badge bg-success">Đã duyệt</span>',
        'TuChoi'   => '<span class="badge bg-danger">Từ chối</span>',
        'An'       => '<span class="badge bg-secondary">Đã ẩn</span>',
        default    => '<span class="badge bg-light text-dark">' . htmlspecialchars($st) . '</span>',
    };
}

/*  XỬ LÝ POST  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    //  A. CẬP NHẬT TRẠNG THÁI (Duyệt/Ẩn/Xóa) 
    if ($act === 'update_status') {
        csrf_check(); // Hàm này từ auth.php
        $id = (int)($_POST['id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';

        if ($id > 0 && array_key_exists($newStatus, $STATUS_LIST)) {
            $stmt = $pdo->prepare("UPDATE danhgia_sanpham SET TrangThai = ?, NgayCapNhat = NOW() WHERE MaDanhGia = ?");
            $stmt->execute([$newStatus, $id]);
        }
        // Refresh lại trang
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
        exit;
    }

    //  B. THÊM PHẢN HỒI & GỬI EMAIL 
    if ($act === 'add_reply') {
        csrf_check();
        $maDanhGia  = (int)($_POST['ma_danh_gia'] ?? 0);
        $noiDung    = trim($_POST['noi_dung'] ?? '');
        $maTaiKhoan = $_SESSION['user']['MaTaiKhoan'] ?? 0;
        
        // Lấy MaNhanVien từ MaTaiKhoan
        $stmtNv = $pdo->prepare("SELECT MaNhanVien FROM nhanvien WHERE MaTaiKhoan = ?");
        $stmtNv->execute([$maTaiKhoan]);
        $maNhanVien = $stmtNv->fetchColumn(); 

        if ($maDanhGia > 0 && $noiDung !== '') {
            // 1. Insert vào phanhoi_danhgia
            $stmt = $pdo->prepare("
                INSERT INTO phanhoi_danhgia (MaDanhGia, MaNhanVien, VaiTro, NoiDung, TrangThai, NgayPhanHoi) 
                VALUES (?, ?, 'NhanVien', ?, 'HienThi', NOW())
            ");
            $stmt->execute([$maDanhGia, $maNhanVien ?: null, $noiDung]);
            
            // 2. Tự động duyệt đánh giá (nếu đang chờ)
            $pdo->prepare("UPDATE danhgia_sanpham SET TrangThai='DaDuyet' WHERE MaDanhGia=?")->execute([$maDanhGia]);

            // 3. Gửi Email thông báo cho khách hàng
            try {
                // Lấy thông tin khách & sản phẩm
                $sqlInfo = "SELECT kh.Email, kh.HoVaTen, sp.TenSanPham 
                            FROM danhgia_sanpham dg
                            JOIN khachhang kh ON dg.MaKhachHang = kh.MaKhachHang
                            JOIN sanpham sp ON dg.MaSanPham = sp.MaSanPham
                            WHERE dg.MaDanhGia = ?";
                $stmtInfo = $pdo->prepare($sqlInfo);
                $stmtInfo->execute([$maDanhGia]);
                $info = $stmtInfo->fetch(PDO::FETCH_ASSOC);

                if ($info && !empty($info['Email'])) {
                    $subject = "Phản hồi đánh giá sản phẩm: " . $info['TenSanPham'];
                    
                    // Nội dung email
                    $body  = "<p>Chào <strong>{$info['HoVaTen']}</strong>,</p>";
                    $body .= "<p>Cảm ơn bạn đã đánh giá sản phẩm <strong>{$info['TenSanPham']}</strong> tại DreamBag.</p>";
                    $body .= "<p>Cửa hàng vừa phản hồi đánh giá của bạn:</p>";
                    $body .= "<blockquote style='border-left: 4px solid #0d6efd; padding-left: 10px; margin: 10px 0; color: #555;'>";
                    $body .= nl2br(htmlspecialchars($noiDung));
                    $body .= "</blockquote>";
                    $body .= "<p>Trân trọng,<br>Đội ngũ DreamBag</p>";

                    // Gửi mail
                    $ok = guiEmailThongBao($info['Email'], $subject, $body, $info['HoVaTen']);

                    // Ghi Log vào hệ thống thông báo
                    log_phanhoi_action($pdo, 'LienHe', $maDanhGia, "Reply đánh giá: $noiDung", $info['Email'], $info['HoVaTen'], $ok ? 'ThanhCong' : 'ThatBai');
                }
            } catch (Exception $e) {
                // Lỗi mail không chặn luồng chính, chỉ ghi log server
                error_log("Mail Error (Reply Review): " . $e->getMessage());
            }
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
        exit;
    }

    //  C. XÓA PHẢN HỒI 
    if ($act === 'delete_reply') {
        csrf_check();
        $maPhanHoi = (int)($_POST['ma_phan_hoi'] ?? 0);
        if ($maPhanHoi > 0) {
            $stmt = $pdo->prepare("DELETE FROM phanhoi_danhgia WHERE MaPhanHoi = ?");
            $stmt->execute([$maPhanHoi]);
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
        exit;
    }
}

/*  LỌC & PHÂN TRANG  */
$statusFilter = $_GET['status'] ?? 'All';
$starFilter   = (int)($_GET['star'] ?? 0);
$q            = trim($_GET['q'] ?? '');
$page         = max(1, (int)($_GET['page'] ?? 1));
$limit        = 10;
$offset       = ($page - 1) * $limit;

$where = ["1=1"];
$params = [];

if ($statusFilter !== 'All' && array_key_exists($statusFilter, $STATUS_LIST)) {
    $where[] = "dg.TrangThai = ?";
    $params[] = $statusFilter;
}

if ($starFilter > 0 && $starFilter <= 5) {
    $where[] = "dg.SoSao = ?";
    $params[] = $starFilter;
}

if ($q !== '') {
    $where[] = "(sp.TenSanPham LIKE ? OR kh.HoVaTen LIKE ? OR dg.NoiDung LIKE ?)";
    $like = "%$q%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

// 1. Đếm tổng
$sqlCount = "SELECT COUNT(*) 
             FROM danhgia_sanpham dg
             JOIN sanpham sp ON dg.MaSanPham = sp.MaSanPham
             JOIN khachhang kh ON dg.MaKhachHang = kh.MaKhachHang
             WHERE " . implode(' AND ', $where);
$stmt = $pdo->prepare($sqlCount);
$stmt->execute($params);
$totalRows = $stmt->fetchColumn();
$totalPages = ceil($totalRows / $limit);

// 2. Lấy dữ liệu (Bỏ cột LaAnDanh)
$sql = "SELECT dg.*, 
               sp.TenSanPham, sp.HinhAnhChinh, 
               kh.HoVaTen, kh.AnhDaiDien,
               (SELECT COUNT(*) FROM phanhoi_danhgia ph WHERE ph.MaDanhGia = dg.MaDanhGia) as TongPhanHoi
        FROM danhgia_sanpham dg
        JOIN sanpham sp ON dg.MaSanPham = sp.MaSanPham
        JOIN khachhang kh ON dg.MaKhachHang = kh.MaKhachHang
        WHERE " . implode(' AND ', $where) . "
        ORDER BY dg.NgayTao DESC
        LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* = LOAD REPLIES FOR MODALS  */
// Tải trước các phản hồi để hiển thị trong modal mà không cần AJAX phức tạp
$reviewIds = array_column($reviews, 'MaDanhGia');
$repliesMap = [];
if (!empty($reviewIds)) {
    $inQuery = implode(',', array_fill(0, count($reviewIds), '?'));
    $sqlRep = "SELECT ph.*, nv.HoVaTen as TenNhanVien 
               FROM phanhoi_danhgia ph
               LEFT JOIN nhanvien nv ON ph.MaNhanVien = nv.MaNhanVien
               WHERE ph.MaDanhGia IN ($inQuery)
               ORDER BY ph.NgayPhanHoi ASC";
    $stmtRep = $pdo->prepare($sqlRep);
    $stmtRep->execute($reviewIds);
    $allReps = $stmtRep->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($allReps as $r) {
        $repliesMap[$r['MaDanhGia']][] = $r;
    }
}

// Include Sidebar
include('sidebar.php');
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Quản lý đánh giá</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
  body { min-height: 100vh; display: flex; flex-direction: row; }
  .main-content { flex: 1; background-color: #f8f9fa; }
  .sidebar { width: 250px; background-color: #343a40; min-height: 100vh; color: #fff; }
  
  .filter-card { background: #fff; padding: 15px; border-radius: 8px; border: none; }
  .review-img-thumb { width: 50px; height: 50px; object-fit: cover; border-radius: 4px; border: 1px solid #ddd; }
  .user-avatar-sm { width: 32px; height: 32px; object-fit: cover; border-radius: 50%; margin-right: 8px; }
  .btn-square { width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center; }
  .reply-box { background: #f8f9fa; padding: 10px; border-radius: 6px; margin-bottom: 8px; border-left: 3px solid #0d6efd; }
</style>
</head>
<body>

<div class="wrapper w-100 d-flex">
    
    <div class="main-content">
        <div class="container-fluid py-4">

            <div class="d-flex justify-content-between align-items-center mb-4">
                <h4 class="mb-0 text-primary">
                    <i class="fa-solid fa-star-half-stroke me-2"></i>Quản lý Đánh giá
                </h4>
                <span class="badge bg-secondary fs-6">Tổng: <?= number_format($totalRows) ?></span>
            </div>

            <div class="card shadow-sm mb-4 filter-card">
                <form class="row g-3" method="GET">
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Trạng thái</label>
                        <select name="status" class="form-select">
                            <option value="All">Tất cả</option>
                            <?php foreach ($STATUS_LIST as $key => $val): ?>
                                <option value="<?= $key ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= $val ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold">Số sao</label>
                        <select name="star" class="form-select">
                            <option value="0">Tất cả</option>
                            <?php for($i=5; $i>=1; $i--): ?>
                                <option value="<?=$i?>" <?= $starFilter == $i ? 'selected' : '' ?>><?= $i ?> Sao</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Tìm kiếm</label>
                        <input type="text" name="q" class="form-control" value="<?= htmlspecialchars($q) ?>" placeholder="Tên khách, tên sản phẩm, nội dung...">
                    </div>
                    <div class="col-md-3 d-flex align-items-end gap-2">
                        <button class="btn btn-primary w-100"><i class="fa-solid fa-filter me-1"></i>Lọc</button>
                        <a href="quanlydanhgia.php" class="btn btn-light w-100">Reset</a>
                    </div>
                </form>
            </div>

            <div class="card shadow-sm border-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 50px;">#</th>
                                <th style="width: 250px;">Sản phẩm</th>
                                <th style="width: 200px;">Khách hàng</th>
                                <th>Nội dung & Sao</th>
                                <th class="text-center" style="width: 120px;">Trạng thái</th>
                                <th class="text-center" style="width: 100px;">Phản hồi</th>
                                <th class="text-center" style="width: 120px;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reviews)): ?>
                                <tr><td colspan="7" class="text-center py-5 text-muted">Không tìm thấy đánh giá nào.</td></tr>
                            <?php else: ?>
                                <?php 
                                $stt = $offset;
                                foreach ($reviews as $r): 
                                    $stt++;
                                    $replies = $repliesMap[$r['MaDanhGia']] ?? [];
                                ?>
                                <tr>
                                    <td class="text-center text-muted fw-bold"><?= $stt ?></td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <img src="<?= htmlspecialchars($r['HinhAnhChinh'] ? '../images/'.$r['HinhAnhChinh'] : 'assets/no-img.png') ?>" class="review-img-thumb me-2">
                                            <div>
                                                <div class="fw-bold text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($r['TenSanPham']) ?>">
                                                    <?= htmlspecialchars($r['TenSanPham']) ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <?php if(!empty($r['AnhDaiDien'])): ?>
                                                <img src="../uploads/<?= htmlspecialchars($r['AnhDaiDien']) ?>" class="user-avatar-sm">
                                            <?php else: ?>
                                                <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center user-avatar-sm" style="font-size: 12px;">
                                                    <?= strtoupper(substr($r['HoVaTen'], 0, 1)) ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <div>
                                                <div class="fw-bold small"><?= htmlspecialchars($r['HoVaTen']) ?></div>
                                                <div class="text-muted" style="font-size: 0.75rem;">
                                                    <?= date('d/m/Y H:i', strtotime($r['NgayTao'])) ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?= renderStars((int)$r['SoSao']) ?>
                                        <?php if($r['TieuDe']): ?>
                                            <div class="fw-bold small mt-1"><?= htmlspecialchars($r['TieuDe']) ?></div>
                                        <?php endif; ?>
                                        <div class="text-muted small text-truncate" style="max-width: 350px;">
                                            <?= htmlspecialchars($r['NoiDung']) ?>
                                        </div>
                                        <?php if($r['AnhDinhKem']): ?>
                                            <div class="mt-1"><i class="fa-solid fa-image text-primary"></i> <small class="text-primary">Có ảnh</small></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center"><?= badgeStatus($r['TrangThai']) ?></td>
                                    <td class="text-center">
                                        <?php if($r['TongPhanHoi'] > 0): ?>
                                            <span class="badge bg-info rounded-pill"><?= $r['TongPhanHoi'] ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex justify-content-center gap-1">
                                            <button class="btn btn-outline-primary btn-square btn-sm" data-bs-toggle="modal" data-bs-target="#modalDetail<?= $r['MaDanhGia'] ?>" title="Xem chi tiết">
                                                <i class="fa-solid fa-eye"></i>
                                            </button>
                                            
                                            <?php if($r['TrangThai'] === 'ChoDuyet'): ?>
                                                <form method="POST" onsubmit="return confirm('Duyệt đánh giá này?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="id" value="<?= $r['MaDanhGia'] ?>">
                                                    <input type="hidden" name="status" value="DaDuyet">
                                                    <button class="btn btn-success btn-square btn-sm" title="Duyệt nhanh">
                                                        <i class="fa-solid fa-check"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>

                                        <div class="modal fade" id="modalDetail<?= $r['MaDanhGia'] ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-lg modal-dialog-centered">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Chi tiết đánh giá #<?= $r['MaDanhGia'] ?></h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body text-start">
                                                        
                                                        <div class="row mb-3">
                                                            <div class="col-md-4 text-center border-end">
                                                                <img src="<?= htmlspecialchars($r['HinhAnhChinh'] ? '../images/'.$r['HinhAnhChinh'] : 'assets/no-img.png') ?>" class="img-fluid rounded mb-2" style="max-height: 150px;">
                                                                <div class="fw-bold small"><?= htmlspecialchars($r['TenSanPham']) ?></div>
                                                            </div>
                                                            <div class="col-md-8 ps-4">
                                                                <div class="d-flex justify-content-between">
                                                                    <div>
                                                                        <h6 class="fw-bold mb-0"><?= htmlspecialchars($r['HoVaTen']) ?></h6>
                                                                        <small class="text-muted"><?= $r['NgayTao'] ?></small>
                                                                    </div>
                                                                    <div><?= badgeStatus($r['TrangThai']) ?></div>
                                                                </div>
                                                                <div class="my-2 fs-5"><?= renderStars((int)$r['SoSao']) ?></div>
                                                                
                                                                <div class="bg-light p-3 rounded">
                                                                    <?php if($r['TieuDe']): ?>
                                                                        <strong class="d-block mb-1"><?= htmlspecialchars($r['TieuDe']) ?></strong>
                                                                    <?php endif; ?>
                                                                    <?= nl2br(htmlspecialchars($r['NoiDung'])) ?>
                                                                </div>

                                                                <?php if($r['AnhDinhKem']): ?>
                                                                    <div class="mt-3">
                                                                        <small class="text-muted d-block mb-1">Ảnh đính kèm:</small>
                                                                        <img src="<?= htmlspecialchars($r['AnhDinhKem']) ?>" class="img-fluid rounded border" style="max-height: 150px;">
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>

                                                        <hr>

                                                        <form method="POST" class="row g-2 align-items-center mb-4 p-2 border rounded bg-light">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="action" value="update_status">
                                                            <input type="hidden" name="id" value="<?= $r['MaDanhGia'] ?>">
                                                            <div class="col-auto fw-bold">Cập nhật trạng thái:</div>
                                                            <div class="col-auto">
                                                                <select name="status" class="form-select form-select-sm">
                                                                    <?php foreach ($STATUS_LIST as $key => $val): ?>
                                                                        <option value="<?= $key ?>" <?= $r['TrangThai'] === $key ? 'selected' : '' ?>><?= $val ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="col-auto">
                                                                <button class="btn btn-sm btn-primary">Lưu</button>
                                                            </div>
                                                        </form>

                                                        <h6 class="fw-bold text-primary"><i class="fa-solid fa-comments me-2"></i>Lịch sử phản hồi</h6>
                                                        <div class="mb-3">
                                                            <?php if(empty($replies)): ?>
                                                                <div class="text-muted small fst-italic">Chưa có phản hồi nào.</div>
                                                            <?php else: ?>
                                                                <?php foreach($replies as $rep): ?>
                                                                    <div class="reply-box position-relative">
                                                                        <div class="d-flex justify-content-between mb-1">
                                                                            <strong class="text-primary small">
                                                                                <i class="fa-solid fa-user-shield me-1"></i>
                                                                                <?= htmlspecialchars($rep['TenNhanVien'] ?: 'Quản trị viên') ?>
                                                                            </strong>
                                                                            <small class="text-muted"><?= date('d/m H:i', strtotime($rep['NgayPhanHoi'])) ?></small>
                                                                        </div>
                                                                        <div class="small text-dark"><?= nl2br(htmlspecialchars($rep['NoiDung'])) ?></div>
                                                                        
                                                                        <form method="POST" class="position-absolute top-0 end-0 mt-1 me-2" onsubmit="return confirm('Xóa phản hồi này?');">
                                                                            <?= csrf_field() ?>
                                                                            <input type="hidden" name="action" value="delete_reply">
                                                                            <input type="hidden" name="ma_phan_hoi" value="<?= $rep['MaPhanHoi'] ?>">
                                                                            <button class="btn btn-sm p-0 text-danger border-0"><i class="fa-solid fa-times"></i></button>
                                                                        </form>
                                                                    </div>
                                                                <?php endforeach; ?>
                                                            <?php endif; ?>
                                                        </div>

                                                        <form method="POST">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="action" value="add_reply">
                                                            <input type="hidden" name="ma_danh_gia" value="<?= $r['MaDanhGia'] ?>">
                                                            <div class="form-floating mb-2">
                                                                <textarea class="form-control" name="noi_dung" placeholder="Nội dung" style="height: 80px" required></textarea>
                                                                <label>Nhập nội dung phản hồi...</label>
                                                            </div>
                                                            <div class="d-flex justify-content-between align-items-center">
                                                                <small class="text-muted"><i class="fa-solid fa-envelope me-1"></i>Hệ thống sẽ gửi email thông báo cho khách.</small>
                                                                <button class="btn btn-sm btn-primary"><i class="fa-solid fa-paper-plane me-1"></i>Gửi phản hồi</button>
                                                            </div>
                                                        </form>

                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($totalPages > 1): ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php 
                        $qs = $_GET; 
                        unset($qs['page']);
                        $baseLink = '?' . http_build_query($qs);
                    ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $baseLink ?>&page=<?= $page - 1 ?>">Trước</a>
                    </li>
                    <?php for($i=1; $i<=$totalPages; $i++): ?>
                        <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= $baseLink ?>&page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $baseLink ?>&page=<?= $page + 1 ?>">Sau</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>