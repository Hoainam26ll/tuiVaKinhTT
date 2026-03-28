<?php

declare(strict_types=1);

// 1. Kết nối & Auth
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// 2. Thư viện gửi mail
require_once __DIR__ . '/mail_helper.php';

// Cấu hình xử lý lỗi
if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = $_SERVER['PHP_SELF'] . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

$STATUS_LIST = [
    'Chưa xử lý'  => 'Chưa xử lý',
    'Đã phản hồi' => 'Đã phản hồi'
];

/* ========= HELPERS ========= */
function getCurrentStaffName(PDO $pdo) {
    $uid = $_SESSION['user']['MaTaiKhoan'] ?? 0;
    $stmt = $pdo->prepare("SELECT HoVaTen FROM nhanvien WHERE MaTaiKhoan = ?");
    $stmt->execute([$uid]);
    return $stmt->fetchColumn() ?: 'Admin';
}

/**
 * Escape an toàn cho HTML – tránh lỗi htmlspecialchars(null)
 */
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ========= XỬ LÝ POST (TRẢ LỜI & CẬP NHẬT) ========= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // A. Xử lý Trả lời & Gửi mail
    if (isset($_POST['action']) && $_POST['action'] === 'reply_contact') {
        csrf_check(); 
        
        $maLienHe   = (int)$_POST['ma_lien_he'];
        $noiDungRep = trim($_POST['noi_dung_hoi_dap']);
        $staffName  = getCurrentStaffName($pdo);
        $maTaiKhoan = $_SESSION['user']['MaTaiKhoan'] ?? null;

        // Lấy thông tin liên hệ gốc
        $stmt = $pdo->prepare("SELECT * FROM lienhe WHERE MaLienHe = ?");
        $stmt->execute([$maLienHe]);
        $contact = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($contact && !empty($noiDungRep)) {
            // 1. Gửi Email
            $emailStatus = 'ThatBai';
            try {
                $subject = "Phản hồi: " . ($contact['ChuDe'] ?? 'Hỗ trợ từ DreamBag');

                // escape nội dung user trước khi đưa vào HTML mail
                $hoTenKH      = e($contact['HoTen'] ?? '');
                $noiDungGoc   = e($contact['NoiDung'] ?? '');
                $noiDungReply = nl2br(e($noiDungRep));

                $body  = "<p>Xin chào <strong>{$hoTenKH}</strong>,</p>";
                $body .= "<p>Cảm ơn bạn đã liên hệ với DreamBag. Chúng tôi xin phản hồi về nội dung: <em>\"{$noiDungGoc}\"</em></p>";
                $body .= "<div style='background-color:#f3f4f6; padding:15px; border-left:4px solid #0d6efd; margin:10px 0;'>";
                $body .= "<strong>Trả lời:</strong><br>" . $noiDungReply;
                $body .= "</div>";
                $body .= "<p>Trân trọng,<br>Đội ngũ CSKH DreamBag</p>";

                if (guiEmailThongBao($contact['Email'], $subject, $body, $contact['HoTen'])) {
                    $emailStatus = 'ThanhCong';
                }
            } catch (Exception $e) {
                error_log("Mail Error: " . $e->getMessage());
            }

            // 2. Lưu log lịch sử (phanhoi_thongbao)
            $sqlLog = "INSERT INTO phanhoi_thongbao (Loai, ThamChieuID, MaTaiKhoan, TenNguoiTraLoi, HoTenNguoiNhan, EmailNguoiNhan, NoiDung, TrangThaiGui, ThoiGian)
                       VALUES ('LienHe', ?, ?, ?, ?, ?, ?, ?, NOW())";
            $pdo->prepare($sqlLog)->execute([
                $maLienHe,
                $maTaiKhoan,
                $staffName,
                $contact['HoTen'],
                $contact['Email'],
                $noiDungRep,
                $emailStatus
            ]);

            // 3. Cập nhật trạng thái
            $pdo->prepare("UPDATE lienhe SET TrangThai = 'Đã phản hồi' WHERE MaLienHe = ?")->execute([$maLienHe]);
            
            header("Location: quanlylienhe.php?msg=success");
            exit;
        } else {
            header("Location: quanlylienhe.php?msg=error");
            exit;
        }
    }

    // B. Cập nhật trạng thái nhanh
    if (isset($_POST['action']) && $_POST['action'] === 'update_status') {
        csrf_check();
        $id = (int)$_POST['id'];
        $st = $_POST['status'];
        $pdo->prepare("UPDATE lienhe SET TrangThai = ? WHERE MaLienHe = ?")->execute([$st, $id]);
        header("Location: quanlylienhe.php");
        exit;
    }
}

/* ========= LẤY DỮ LIỆU & LỌC ========= */
$filterStatus = $_GET['status'] ?? '';
$keyword      = trim($_GET['q'] ?? '');
$page         = max(1, (int)($_GET['page'] ?? 1));
$limit        = 10;
$offset       = ($page - 1) * $limit;

$where = ["1=1"];
$params = [];

if ($filterStatus && isset($STATUS_LIST[$filterStatus])) {
    $where[] = "TrangThai = ?";
    $params[] = $filterStatus;
}
if ($keyword) {
    $where[] = "(HoTen LIKE ? OR Email LIKE ? OR SoDienThoai LIKE ?)";
    $k = "%$keyword%";
    array_push($params, $k, $k, $k);
}

// 1. Đếm tổng số bản ghi
$sqlCount = "SELECT COUNT(*) FROM lienhe WHERE " . implode(' AND ', $where);
$stmt = $pdo->prepare($sqlCount);
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
$totalPages = (int)ceil($total / $limit);

// 2. Lấy danh sách phân trang
$sqlList = "SELECT * FROM lienhe WHERE " . implode(' AND ', $where) . " 
            ORDER BY FIELD(TrangThai, 'Chưa xử lý', 'Đã phản hồi'), NgayGui DESC 
            LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sqlList);
$stmt->execute($params);
$contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 3. Pre-load lịch sử phản hồi
$contactIds = array_column($contacts, 'MaLienHe');
$historyMap = [];

if (!empty($contactIds)) {
    $placeholders = implode(',', array_fill(0, count($contactIds), '?'));
    $sqlLog = "SELECT * FROM phanhoi_thongbao 
               WHERE Loai = 'LienHe' AND ThamChieuID IN ($placeholders) 
               ORDER BY ThoiGian ASC";
    $stmtLog = $pdo->prepare($sqlLog);
    $stmtLog->execute($contactIds);
    $logs = $stmtLog->fetchAll(PDO::FETCH_ASSOC);

    foreach ($logs as $log) {
        $historyMap[$log['ThamChieuID']][] = $log;
    }
}

include 'sidebar.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Liên hệ - DreamBag</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; display: flex; min-height: 100vh; }
        .main-content { width: 100%; padding: 20px; }
        .wrapper { display: flex; width: 100%; }
        /* Style khung chat lịch sử */
        .history-container {
            background: #e9ecef; border-radius: 8px; padding: 15px; 
            max-height: 300px; overflow-y: auto; margin-bottom: 15px; border: 1px solid #ced4da;
        }
        .msg-item { margin-bottom: 10px; display: flex; flex-direction: column; }
        .msg-item.staff { align-items: flex-end; }
        .msg-bubble {
            max-width: 85%; padding: 8px 12px; border-radius: 12px; font-size: 0.9rem;
            background: #d1e7dd; color: #0f5132; position: relative;
        }
        .msg-meta { font-size: 0.75rem; color: #6c757d; margin-top: 2px; }
    </style>
</head>
<body>
<div class="wrapper">
    
    <div class="main-content">
        <div class="container-fluid">
            
            <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
                <h3 class="text-primary m-0"><i class="fa-solid fa-envelope-open-text"></i> Quản Lý Liên Hệ</h3>
                <div class="btn-group">
                    <?php $qs = http_build_query($_GET); ?>
                    <a href="xuat_lienhe_pdf.php?<?= $qs ?>" target="_blank" class="btn btn-danger">
                        <i class="fa-solid fa-file-pdf"></i> Xuất PDF
                    </a>
                    <a href="xuat_lienhe_excel.php?<?= $qs ?>" class="btn btn-success">
                        <i class="fa-solid fa-file-excel"></i> Xuất Excel
                    </a>
                </div>
            </div>

            <?php if(isset($_GET['msg']) && $_GET['msg']=='success'): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fa-solid fa-check-circle"></i> Đã gửi phản hồi thành công!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif(isset($_GET['msg']) && $_GET['msg']=='error'): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fa-solid fa-circle-exclamation"></i> Lỗi: Không gửi được phản hồi.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm mb-4">
                <div class="card-body py-2">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-3">
                            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="">-- Tất cả trạng thái --</option>
                                <?php foreach($STATUS_LIST as $k=>$v): ?>
                                    <option value="<?= e($k) ?>" <?= $filterStatus==$k?'selected':'' ?>><?= e($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <div class="input-group input-group-sm">
                                <input type="text" name="q" class="form-control" placeholder="Tìm tên, email, sđt..." value="<?= e($keyword) ?>">
                                <button class="btn btn-outline-secondary"><i class="fa-solid fa-search"></i></button>
                            </div>
                        </div>
                        <div class="col-md-5 text-end">
                            <a href="quanlylienhe.php" class="btn btn-sm btn-outline-dark"><i class="fa-solid fa-rotate"></i> Tải lại</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" width="60">STT</th>
                                <th>Khách Hàng</th>
                                <th width="35%">Nội Dung</th>
                                <th width="150">Ngày Gửi</th>
                                <th width="120" class="text-center">Trạng Thái</th>
                                <th width="100" class="text-center">Xử Lý</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($contacts)): ?>
                                <tr><td colspan="6" class="text-center py-4 text-muted">Không có dữ liệu liên hệ nào.</td></tr>
                            <?php else: ?>
                                <?php 
                                $stt = $offset; // Bắt đầu đếm STT dựa trên trang hiện tại
                                foreach($contacts as $row): 
                                    $stt++;
                                    $history = $historyMap[$row['MaLienHe']] ?? [];
                                ?>
                                <tr>
                                    <td class="text-center fw-bold text-secondary"><?= $stt ?></td>
                                    <td>
                                        <div class="fw-bold"><?= e($row['HoTen'] ?? '') ?></div>
                                        <div class="small text-muted"><?= e($row['Email'] ?? '') ?></div>
                                        <div class="small text-muted"><?= e($row['SoDienThoai'] ?? '') ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-primary mb-1"><?= e($row['ChuDe'] ?? '') ?></div>
                                        <div class="text-truncate small" style="max-width:300px;"><?= e($row['NoiDung'] ?? '') ?></div>
                                        <?php if(!empty($history)): ?>
                                            <div class="mt-1 badge bg-light text-dark border">
                                                <i class="fa-solid fa-reply"></i> Đã trả lời <?= count($history) ?> lần
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?php if(!empty($row['NgayGui'])): ?>
                                            <?= date('d/m/Y H:i', strtotime($row['NgayGui'])) ?>
                                        <?php else: ?>
                                            <span class="text-muted">Không rõ</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if($row['TrangThai']=='Chưa xử lý'): ?>
                                            <span class="badge bg-danger">Chưa xử lý</span>
                                        <?php else: ?>
                                            <span class="badge bg-success">Đã phản hồi</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalRep<?= (int)$row['MaLienHe'] ?>">
                                            <i class="fa-solid fa-paper-plane"></i> Rep
                                        </button>
                                    </td>
                                </tr>

                                <!-- MODAL PHẢN HỒI -->
                                <div class="modal fade" id="modalRep<?= (int)$row['MaLienHe'] ?>" tabindex="-1">
                                    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                                        <div class="modal-content">
                                            <div class="modal-header bg-light">
                                                <h5 class="modal-title">
                                                    <i class="fa-solid fa-comments text-primary"></i> Phản hồi: <?= e($row['HoTen'] ?? '') ?>
                                                </h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                
                                                <div class="alert alert-secondary">
                                                    <strong>Câu hỏi/Yêu cầu:</strong> 
                                                    <span class="fw-bold"><?= e($row['ChuDe'] ?? '(Không có chủ đề)') ?></span>
                                                    <p class="mb-0 mt-1">
                                                        <?= nl2br(e($row['NoiDung'] ?? '')) ?>
                                                    </p>
                                                    <?php if(!empty($row['NgayGui'])): ?>
                                                        <div class="text-end small text-muted fst-italic mt-1">
                                                            Gửi lúc: <?= date('d/m/Y H:i', strtotime($row['NgayGui'])) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>

                                                <h6 class="fw-bold border-bottom pb-1 mb-2">
                                                    <i class="fa-solid fa-clock-rotate-left"></i> Lịch sử phản hồi
                                                </h6>
                                                <div class="history-container">
                                                    <?php if(empty($history)): ?>
                                                        <div class="text-center text-muted py-5">
                                                            <i class="fa-regular fa-comment-dots fa-2x mb-2"></i><br>
                                                            Chưa có phản hồi nào cho yêu cầu này.
                                                        </div>
                                                    <?php else: ?>
                                                        <?php foreach($history as $log): ?>
                                                            <div class="msg-item staff">
                                                                <div class="msg-bubble shadow-sm">
                                                                    <?= nl2br(e($log['NoiDung'] ?? '')) ?>
                                                                </div>
                                                                <div class="msg-meta">
                                                                    <i class="fa-solid fa-user-shield"></i> <?= e($log['TenNguoiTraLoi'] ?? 'Hệ thống') ?> 
                                                                    &bull; 
                                                                    <?php if(!empty($log['ThoiGian'])): ?>
                                                                        <?= date('d/m H:i', strtotime($log['ThoiGian'])) ?>
                                                                    <?php else: ?>
                                                                        <span class="text-muted">N/A</span>
                                                                    <?php endif; ?>
                                                                    <?php if(($log['TrangThaiGui'] ?? '')=='ThanhCong'): ?>
                                                                        <span class="text-success ms-1"><i class="fa-solid fa-check-double"></i> Đã gửi mail</span>
                                                                    <?php else: ?>
                                                                        <span class="text-danger ms-1"><i class="fa-solid fa-circle-exclamation"></i> Lỗi gửi mail</span>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="card card-body border-primary-subtle bg-primary-subtle">
                                                    <form method="POST">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="reply_contact">
                                                        <input type="hidden" name="ma_lien_he" value="<?= (int)$row['MaLienHe'] ?>">
                                                        
                                                        <div class="mb-2">
                                                            <label class="fw-bold mb-1"><i class="fa-solid fa-pen"></i> Soạn phản hồi mới:</label>
                                                            <textarea name="noi_dung_hoi_dap" class="form-control" rows="3" placeholder="Nhập nội dung... (Hệ thống sẽ gửi email tự động cho khách)" required></textarea>
                                                        </div>
                                                        <div class="d-flex justify-content-end">
                                                            <button type="submit" class="btn btn-primary">
                                                                <i class="fa-solid fa-paper-plane"></i> Gửi & Hoàn tất
                                                            </button>
                                                        </div>
                                                    </form>
                                                </div>

                                                <div class="mt-3 pt-2 border-top d-flex justify-content-end align-items-center gap-2">
                                                    <form method="POST" class="d-flex align-items-center gap-2">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="id" value="<?= (int)$row['MaLienHe'] ?>">
                                                        <small class="fw-bold">Đổi trạng thái:</small>
                                                        <select name="status" class="form-select form-select-sm w-auto">
                                                            <?php foreach($STATUS_LIST as $k=>$v): ?>
                                                                <option value="<?= e($k) ?>" <?= $row['TrangThai']==$k?'selected':'' ?>>
                                                                    <?= e($v) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button class="btn btn-sm btn-secondary">Lưu</button>
                                                    </form>
                                                </div>

                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- HẾT MODAL -->
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if($totalPages > 1): ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php 
                        $qs = $_GET; 
                        unset($qs['page']); 
                        $baseLink = '?' . http_build_query($qs); 
                    ?>
                    <li class="page-item <?= $page<=1?'disabled':'' ?>">
                        <a class="page-link" href="<?= $page<=1 ? '#' : $baseLink . '&page=' . ($page-1) ?>">Trước</a>
                    </li>
                    <?php for($i=1; $i<=$totalPages; $i++): ?>
                        <li class="page-item <?= $i==$page?'active':'' ?>">
                            <a class="page-link" href="<?= $baseLink . '&page=' . $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page>=$totalPages?'disabled':'' ?>">
                        <a class="page-link" href="<?= $page>=$totalPages ? '#' : $baseLink . '&page=' . ($page+1) ?>">Sau</a>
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
