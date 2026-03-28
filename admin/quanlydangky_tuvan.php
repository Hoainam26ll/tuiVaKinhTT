<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

// Mail helper (PHPMailer)
require_once __DIR__ . '/mail_helper.php';

if (function_exists('enable_pdo_global_handler_page')) {
    $backUrl = 'quanlydangky_tuvan.php' . (empty($_SERVER['QUERY_STRING']) ? '' : ('?' . $_SERVER['QUERY_STRING']));
    enable_pdo_global_handler_page($backUrl, 15);
}

if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

/**
 * Lấy thông tin nhân viên hiện tại (dùng log phanhoi_thongbao)
 */
if (!function_exists('current_staff_identity')) {
    function current_staff_identity(PDO $pdo): array {
        $maTK  = $_SESSION['user']['MaTaiKhoan'] ?? null;
        $tenDN = $_SESSION['user']['TenDangNhap'] ?? 'Unknown';
        $hoTen = $tenDN;
        $email = $_SESSION['user']['Email'] ?? '';

        if ($maTK) {
            $stmt = $pdo->prepare("SELECT HoVaTen, Email FROM nhanvien WHERE MaTaiKhoan = ? LIMIT 1");
            $stmt->execute([$maTK]);
            if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($row['HoVaTen'])) $hoTen = $row['HoVaTen'];
                if (!empty($row['Email']))   $email = $row['Email'];
            }
        }

        return [
            'MaTaiKhoan'     => $maTK,
            'TenNguoiTraLoi' => $hoTen,
            'EmailNhanVien'  => $email,
        ];
    }
}

/**
 * Ghi log vào bảng phanhoi_thongbao
 *  - Loai: 'LienHe' / 'DoiTra' / 'BaoHanh' / 'TuVan'
 */
if (!function_exists('luu_lich_su_phanhoi')) {
    function luu_lich_su_phanhoi(
        PDO $pdo,
        string $loai,
        int $thamChieuID,
        string $noiDung,
        string $emailNguoiNhan,
        string $hoTenNguoiNhan,
        string $trangThaiGui = 'ThanhCong'
    ): void {
        $staff = current_staff_identity($pdo);

        $sql = "INSERT INTO phanhoi_thongbao
                (Loai, ThamChieuID, MaTaiKhoan, TenNguoiTraLoi, HoTenNguoiNhan, EmailNguoiNhan, NoiDung, TrangThaiGui)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $loai,
            $thamChieuID,
            $staff['MaTaiKhoan'],
            $staff['TenNguoiTraLoi'],
            $hoTenNguoiNhan,
            $emailNguoiNhan,
            $noiDung,
            $trangThaiGui
        ]);
    }
}

/*  XỬ LÝ POST  */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action  = $_POST['action'] ?? '';
    $maTuVan = isset($_POST['MaTuVan']) ? (int)$_POST['MaTuVan'] : 0;

    // Dùng cho add
    $hoTen   = trim($_POST['HoTen']   ?? '');
    $sdt     = trim($_POST['SoDienThoai'] ?? '');
    $email   = trim($_POST['Email']   ?? '');
    $noiDung = trim($_POST['NoiDung'] ?? '');
    $kenh    = trim($_POST['Kenh']    ?? 'Website');
    $trangThai = trim($_POST['TrangThai'] ?? 'ChuaLienHe');

    // Dùng cho reply
    $trangThaiReply = trim($_POST['TrangThaiReply'] ?? '');
    $noiDungTraLoi  = trim($_POST['NoiDungTraLoi'] ?? '');

    $backUrl = 'quanlydangky_tuvan.php';

    /*  THÊM LEAD THỦ CÔNG  */
    if ($action === 'add') {
        if ($hoTen === '' || $sdt === '') {
            throw new PDOException('Họ tên và Số điện thoại là bắt buộc.');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new PDOException('Email không hợp lệ.');
        }
        if ($sdt !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $sdt)) {
            throw new PDOException('Số điện thoại không hợp lệ.');
        }
        if (!in_array($trangThai, ['ChuaLienHe','DaLienHe','KhongLienHeDuoc'], true)) {
            throw new PDOException('Trạng thái tư vấn không hợp lệ.');
        }

        $sql = "INSERT INTO dangky_tuvan
                    (HoTen, SoDienThoai, Email, NoiDung, Kenh, TrangThai)
                VALUES (:HoTen, :SoDienThoai, :Email, :NoiDung, :Kenh, :TrangThai)";
        $st = $pdo->prepare($sql);
        $params = [
            ':HoTen'        => $hoTen,
            ':SoDienThoai'  => $sdt,
            ':Email'        => $email !== '' ? $email : null,
            ':NoiDung'      => $noiDung !== '' ? $noiDung : null,
            ':Kenh'         => $kenh !== '' ? $kenh : 'Website',
            ':TrangThai'    => $trangThai,
        ];
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, $params, 'Thêm đăng ký tư vấn', $backUrl);
        } else {
            $st->execute($params);
        }

        header('Location: quanlydangky_tuvan.php');
        exit();
    }

    /*  TRẢ LỜI LEAD (KHÔNG CHO EDIT THÔNG TIN)  */
    if ($action === 'reply' && $maTuVan > 0) {
        // Lấy lại thông tin lead từ DB
        $stLead = $pdo->prepare("SELECT * FROM dangky_tuvan WHERE MaTuVan = :id LIMIT 1");
        $stLead->execute([':id' => $maTuVan]);
        $lead = $stLead->fetch(PDO::FETCH_ASSOC);

        if (!$lead) {
            header('Location: quanlydangky_tuvan.php');
            exit();
        }

        // Cập nhật trạng thái nếu hợp lệ
        if ($trangThaiReply !== '' && in_array($trangThaiReply, ['ChuaLienHe','DaLienHe','KhongLienHeDuoc'], true)) {
            $stUp = $pdo->prepare("UPDATE dangky_tuvan SET TrangThai = :st WHERE MaTuVan = :id");
            $params = [':st' => $trangThaiReply, ':id' => $maTuVan];
            if (function_exists('pdo_execute_or_errorpage')) {
                pdo_execute_or_errorpage($stUp, $params, 'Cập nhật trạng thái tư vấn', $backUrl);
            } else {
                $stUp->execute($params);
            }
        }

        // Gửi email + ghi lịch sử nếu có nội dung trả lời và khách có email
        $emailKH = trim((string)($lead['Email'] ?? ''));
        $hoTenKH = (string)($lead['HoTen'] ?? '');

        if ($noiDungTraLoi !== '' && $emailKH !== '') {
            $subject = 'Phản hồi đăng ký tư vấn - DreamBag';

            $body  = '<p>Chào ' . h($hoTenKH) . ',</p>';
            $body .= '<p>DreamBag đã xử lý yêu cầu tư vấn của bạn.</p>';
            $body .= '<p><strong>Nội dung bạn gửi:</strong><br>'
                  . nl2br(h((string)($lead['NoiDung'] ?? '[Không có ghi chú thêm]'))) . '</p>';
            if ($trangThaiReply !== '') {
                $body .= '<p><strong>Trạng thái xử lý:</strong> ' . h($trangThaiReply) . '</p>';
            }
            $body .= '<hr>';
            $body .= '<p><strong>Phản hồi từ DreamBag:</strong><br>'
                  . nl2br(h($noiDungTraLoi)) . '</p>';
            $body .= '<p>Trân trọng,<br>DreamBag</p>';

            $ok = guiEmailThongBao($emailKH, $subject, $body, $hoTenKH);

            luu_lich_su_phanhoi(
                $pdo,
                'TuVan',
                $maTuVan,
                $noiDungTraLoi,
                $emailKH,
                $hoTenKH,
                $ok ? 'ThanhCong' : 'ThatBai'
            );
        }

        header('Location: quanlydangky_tuvan.php');
        exit();
    }

    /*  XÓA LEAD  */
    if ($action === 'delete' && $maTuVan > 0) {
        $sql = "DELETE FROM dangky_tuvan WHERE MaTuVan = :id";
        $st = $pdo->prepare($sql);
        $params = [':id' => $maTuVan];
        if (function_exists('pdo_execute_or_errorpage')) {
            pdo_execute_or_errorpage($st, $params, 'Xóa đăng ký tư vấn', $backUrl);
        } else {
            $st->execute($params);
        }

        header('Location: quanlydangky_tuvan.php');
        exit();
    }

    header('Location: quanlydangky_tuvan.php');
    exit();
}

/*  LỌC DANH SÁCH LEAD  */
$keyword = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
$filterKenh = isset($_GET['kenh']) ? trim((string)$_GET['kenh']) : '';
$filterStatus = isset($_GET['status']) ? trim((string)$_GET['status']) : '';

$where = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $where .= " AND (HoTen LIKE :kw OR SoDienThoai LIKE :kw OR Email LIKE :kw OR NoiDung LIKE :kw)";
    $params[':kw'] = '%' . $keyword . '%';
}
if ($filterKenh !== '') {
    $where .= " AND Kenh LIKE :kenh";
    $params[':kenh'] = '%' . $filterKenh . '%';
}
if ($filterStatus !== '' && in_array($filterStatus, ['ChuaLienHe','DaLienHe','KhongLienHeDuoc'], true)) {
    $where .= " AND TrangThai = :st";
    $params[':st'] = $filterStatus;
}

$sqlList = "SELECT * FROM dangky_tuvan $where ORDER BY NgayDangKy DESC, MaTuVan DESC";
$stList = $pdo->prepare($sqlList);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stList, $params, 'Xem danh sách đăng ký tư vấn', 'quanlydangky_tuvan.php');
} else {
    $stList->execute($params);
}
$leads = $stList->fetchAll(PDO::FETCH_ASSOC) ?: [];

/*  LẤY LỊCH SỬ PHẢN HỒI TƯ VẤN (TỪ PHANHOI_THONGBAO)  */
$whereLog = "WHERE p.Loai = 'TuVan'";
$paramsLog = [];

if ($keyword !== '') {
    // tái sử dụng cùng keyword để lọc log
    $whereLog .= " AND (
        p.TenNguoiTraLoi LIKE :kw
        OR p.HoTenNguoiNhan LIKE :kw
        OR p.EmailNguoiNhan LIKE :kw
        OR p.NoiDung LIKE :kw
    )";
    $paramsLog[':kw'] = '%' . $keyword . '%';
}

$sqlLog = "
SELECT
    p.*,
    d.HoTen AS TenKhach,
    d.SoDienThoai,
    d.Email AS EmailKH,
    d.Kenh,
    d.TrangThai AS TrangThaiTuVan
FROM phanhoi_thongbao p
LEFT JOIN dangky_tuvan d ON p.ThamChieuID = d.MaTuVan
{$whereLog}
ORDER BY p.ThoiGian DESC, p.MaPhanHoi DESC
";

$stLog = $pdo->prepare($sqlLog);
if (function_exists('pdo_execute_or_errorpage')) {
    pdo_execute_or_errorpage($stLog, $paramsLog, 'Xem lịch sử phản hồi tư vấn', 'quanlydangky_tuvan.php');
} else {
    $stLog->execute($paramsLog);
}
$logTuVan = $stLog->fetchAll(PDO::FETCH_ASSOC) ?: [];

/*  SIDEBAR  */
require __DIR__ . '/sidebar.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý Đăng ký tư vấn</title>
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
    .main-content { flex:1; min-width:0; }
    .filter-area {
      background:#fff;
      padding:10px 15px;
      border-radius:5px;
    }
    .text-wrap-2 {
      display:-webkit-box;
      -webkit-box-orient:vertical;
      overflow:hidden;
    }

    /* Modal responsive + scroll tốt giống hero */
    #addLeadModal .modal-body,
    #replyLeadModal .modal-body {
      position: relative;
    }
    .modal-dialog.modal-lg.modal-dialog-scrollable .modal-body {
      max-height: calc(100vh - 180px);
      overflow-y: auto;
    }

    @media (max-width: 1199.98px) {
      .modal-dialog.modal-lg {
        max-width: 90%;
        margin: 0.75rem auto;
      }
    }

    @media (max-width: 991.98px) {
      body {
        flex-direction: column;
      }
      .modal-dialog.modal-lg {
        max-width: 95%;
        margin: 0.5rem auto;
      }
    }

    @media (max-width: 768px) {
      .modal-dialog.modal-lg {
        max-width: 100%;
        margin: 0.5rem;
      }
      .modal-dialog.modal-lg.modal-dialog-scrollable .modal-body {
        max-height: calc(100vh - 160px);
      }
    }

    @media (max-width: 575.98px) {
      .modal-dialog.modal-lg {
        margin: 0.25rem;
      }
      .modal-dialog.modal-lg.modal-dialog-scrollable .modal-body {
        max-height: calc(100vh - 140px);
      }
    }
  </style>
</head>
<body>
<div class="main-content">
  <div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <h4 class="mb-0">Quản lý Đăng ký tư vấn</h4>
      <div class="d-flex gap-2">
        <a href="javascript:void(0);" class="btn btn-primary btn-sm" onclick="openAddLeadModal()">
          <i class="fa-solid fa-user-plus me-1"></i> Thêm lead tư vấn
        </a>
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">
          <i class="fas fa-arrow-left"></i> Quay lại Dashboard
        </a>
      </div>
    </div>

    <!-- Lọc -->
    <div class="filter-area mb-3">
      <form class="row g-3 align-items-end" method="GET" action="quanlydangky_tuvan.php">
        <div class="col-md-5">
          <label class="form-label" for="keyword">Từ khóa</label>
          <input type="text" id="keyword" name="keyword" class="form-control"
                 placeholder="Tên, SĐT, email hoặc nội dung..."
                 value="<?= h($keyword) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label" for="kenh">Kênh</label>
          <input type="text" id="kenh" name="kenh" class="form-control"
                 placeholder="Website, Facebook, Zalo..."
                 value="<?= h($filterKenh) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label" for="status">Trạng thái</label>
          <select id="status" name="status" class="form-select">
            <option value="">-- Tất cả --</option>
            <option value="ChuaLienHe" <?= $filterStatus==='ChuaLienHe'?'selected':'' ?>>Chưa liên hệ</option>
            <option value="DaLienHe" <?= $filterStatus==='DaLienHe'?'selected':'' ?>>Đã liên hệ</option>
            <option value="KhongLienHeDuoc" <?= $filterStatus==='KhongLienHeDuoc'?'selected':'' ?>>Không liên hệ được</option>
          </select>
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-primary mt-3 mt-md-0">
            <i class="fa-solid fa-magnifying-glass"></i> Lọc
          </button>
          <a href="quanlydangky_tuvan.php" class="btn btn-outline-secondary mt-3 mt-md-0 ms-1">
            Đặt lại
          </a>
        </div>
      </form>
    </div>

    <!-- Bảng LEAD -->
    <div class="table-responsive mb-4">
      <table class="table table-bordered table-hover bg-white align-middle">
        <thead class="table-light">
          <tr>
            <th>STT</th>
            <th>Thời gian</th>
            <th>Khách hàng</th>
            <th>Liên hệ</th>
            <th>Kênh</th>
            <th>Nội dung</th>
            <th>Trạng thái</th>
            <th width="180">Thao tác</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$leads): ?>
          <tr>
            <td colspan="8" class="text-center text-muted py-3">Chưa có đăng ký tư vấn nào.</td>
          </tr>
        <?php else: ?>
          <?php $stt = 1; ?>
          <?php foreach ($leads as $row): ?>
            <tr>
              <td><?= $stt++ ?></td>
              <td><small><?= h($row['NgayDangKy'] ?? '') ?></small></td>
              <td><strong><?= h($row['HoTen']) ?></strong></td>
              <td>
                <div><i class="fa-solid fa-phone"></i> <?= h($row['SoDienThoai']) ?></div>
                <?php if (!empty($row['Email'])): ?>
                  <div><i class="fa-solid fa-envelope"></i> <?= h($row['Email']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= h($row['Kenh'] ?? 'Website') ?></td>
              <td>
                <span class="text-wrap-2"><?= nl2br(h((string)$row['NoiDung'])) ?></span>
              </td>
              <td>
                <?php
                  $st = $row['TrangThai'] ?? 'ChuaLienHe';
                  if ($st === 'DaLienHe') {
                    echo '<span class="badge bg-success-subtle text-success">Đã liên hệ</span>';
                  } elseif ($st === 'KhongLienHeDuoc') {
                    echo '<span class="badge bg-danger-subtle text-danger">Không liên hệ được</span>';
                  } else {
                    echo '<span class="badge bg-warning-subtle text-warning">Chưa liên hệ</span>';
                  }
                ?>
              </td>
              <td>
                <!-- NÚT TRẢ LỜI -->
                <button class="btn btn-sm btn-info text-white mb-1"
                        onclick='openReplyLeadModal(<?= json_encode($row, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>)'>
                  <i class="fa-solid fa-reply"></i> Trả lời
                </button>

                <!-- Xóa lead -->
                <form method="POST" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="MaTuVan" value="<?= (int)$row['MaTuVan'] ?>">
                  <button class="btn btn-sm btn-danger"
                          onclick="return confirm('Xóa đăng ký tư vấn này?');">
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

    <!-- LỊCH SỬ PHẢN HỒI TƯ VẤN -->
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
          <i class="fa-solid fa-list-check me-1"></i> Lịch sử phản hồi tư vấn
        </h5>
        <small class="text-muted">
          Tự động lọc theo cùng <strong>Từ khóa</strong> bên trên.
        </small>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered table-hover mb-0 bg-white align-middle">
            <thead class="table-light">
            <tr>
              <th>STT</th>
              <th>Thời gian</th>
              <th>Nhân viên trả lời</th>
              <th>Khách hàng</th>
              <th>Email KH</th>
              <th>Nội dung phản hồi</th>
              <th>Trạng thái gửi</th>
              <th>Lead liên quan</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$logTuVan): ?>
              <tr>
                <td colspan="8" class="text-center text-muted py-3">
                  Chưa có phản hồi tư vấn nào.
                </td>
              </tr>
            <?php else: ?>
              <?php $i = 1; ?>
              <?php foreach ($logTuVan as $row): ?>
                <tr>
                  <td><?= $i++ ?></td>
                  <td><small><?= h($row['ThoiGian'] ?? '') ?></small></td>
                  <td>
                    <strong><?= h($row['TenNguoiTraLoi'] ?? '') ?></strong><br>
                    <small class="text-muted">#TK: <?= (int)($row['MaTaiKhoan'] ?? 0) ?></small>
                  </td>
                  <td>
                    <?= h($row['HoTenNguoiNhan'] ?? ($row['TenKhach'] ?? '')) ?><br>
                    <?php if (!empty($row['SoDienThoai'])): ?>
                      <small><i class="fa-solid fa-phone"></i> <?= h($row['SoDienThoai']) ?></small>
                    <?php endif; ?>
                  </td>
                  <td><?= h($row['EmailNguoiNhan'] ?? $row['EmailKH'] ?? '') ?></td>
                  <td style="max-width:320px;">
                    <div style="max-height:100px;overflow:auto;">
                      <?= nl2br(h((string)$row['NoiDung'])) ?>
                    </div>
                  </td>
                  <td>
                    <?php if (($row['TrangThaiGui'] ?? '') === 'ThanhCong'): ?>
                      <span class="badge bg-success-subtle text-success">
                        <i class="fa-solid fa-check-circle me-1"></i>Thành công
                      </span>
                    <?php else: ?>
                      <span class="badge bg-danger-subtle text-danger">
                        <i class="fa-solid fa-xmark-circle me-1"></i>Thất bại
                      </span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!empty($row['ThamChieuID'])): ?>
                      <div>Lead #<?= (int)$row['ThamChieuID'] ?></div>
                      <?php if (!empty($row['TenKhach'])): ?>
                        <small class="text-muted"><?= h($row['TenKhach']) ?></small>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="text-muted">Không có</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- Modal Thêm lead tư vấn -->
<div class="modal fade" id="addLeadModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <form method="POST" action="quanlydangky_tuvan.php">
        <?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title">Thêm lead tư vấn</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="action" value="add">

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Họ tên <span class="text-danger">*</span></label>
              <input type="text" name="HoTen" id="Add_HoTen" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Số điện thoại <span class="text-danger">*</span></label>
              <input type="tel" name="SoDienThoai" id="Add_SDT" class="form-control"
                     required inputmode="numeric" placeholder="Ví dụ: 0912345678">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" name="Email" id="Add_Email" class="form-control">
            </div>
            <div class="col-md-3">
              <label class="form-label">Kênh</label>
              <input type="text" name="Kenh" id="Add_Kenh" class="form-control" placeholder="Website / Facebook / Zalo">
            </div>
            <div class="col-md-3">
              <label class="form-label">Trạng thái</label>
              <select name="TrangThai" id="Add_TrangThai" class="form-select">
                <option value="ChuaLienHe">Chưa liên hệ</option>
                <option value="DaLienHe">Đã liên hệ</option>
                <option value="KhongLienHeDuoc">Không liên hệ được</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label">Nội dung / Ghi chú</label>
              <textarea name="NoiDung" id="Add_NoiDung" class="form-control" rows="4"></textarea>
            </div>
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

<!-- Modal TRẢ LỜI tư vấn -->
<div class="modal fade" id="replyLeadModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <form method="POST" action="quanlydangky_tuvan.php">
        <?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title" id="replyLeadModalTitle">Trả lời tư vấn</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="action" value="reply">
          <input type="hidden" name="MaTuVan" id="Reply_MaTuVan">

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Khách hàng</label>
              <input type="text" id="Reply_HoTen" class="form-control" readonly>
            </div>
            <div class="col-md-6">
              <label class="form-label">Số điện thoại</label>
              <input type="text" id="Reply_SDT" class="form-control" readonly>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="text" id="Reply_Email" class="form-control" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label">Kênh</label>
              <input type="text" id="Reply_Kenh" class="form-control" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label">Trạng thái</label>
              <select name="TrangThaiReply" id="Reply_TrangThai" class="form-select">
                <option value="">(Giữ nguyên)</option>
                <option value="ChuaLienHe">Chưa liên hệ</option>
                <option value="DaLienHe">Đã liên hệ</option>
                <option value="KhongLienHeDuoc">Không liên hệ được</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label">Nội dung khách đã gửi</label>
              <textarea id="Reply_NoiDungKH" class="form-control" rows="3" readonly></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">Nội dung phản hồi (gửi email cho khách)</label>
              <textarea name="NoiDungTraLoi" id="Reply_NoiDungTraLoi" class="form-control" rows="4"
                        placeholder="Ghi lại nội dung tư vấn / trao đổi với khách..."></textarea>
              <div class="form-text">
                Nếu để trống hoặc khách không có email, hệ thống chỉ cập nhật trạng thái (nếu chọn), KH sẽ không nhận email.
              </div>
            </div>
          </div>

        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-success">Gửi phản hồi</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// helper: khống chế modal không bị new 2 lần
function getAddLeadModalInstance() {
  const el = document.getElementById('addLeadModal');
  if (!el) return null;
  return bootstrap.Modal.getOrCreateInstance(el);
}
function getReplyLeadModalInstance() {
  const el = document.getElementById('replyLeadModal');
  if (!el) return null;
  return bootstrap.Modal.getOrCreateInstance(el);
}

function resetAddLeadForm() {
  const f = {
    hoTen: document.getElementById('Add_HoTen'),
    sdt: document.getElementById('Add_SDT'),
    email: document.getElementById('Add_Email'),
    kenh: document.getElementById('Add_Kenh'),
    trangThai: document.getElementById('Add_TrangThai'),
    noiDung: document.getElementById('Add_NoiDung'),
  };
  if (f.hoTen) f.hoTen.value = '';
  if (f.sdt) f.sdt.value = '';
  if (f.email) f.email.value = '';
  if (f.kenh) f.kenh.value = '';
  if (f.trangThai) f.trangThai.value = 'ChuaLienHe';
  if (f.noiDung) f.noiDung.value = '';

  const body = document.querySelector('#addLeadModal .modal-body');
  if (body) body.scrollTop = 0;
}

function openAddLeadModal() {
  const modal = getAddLeadModalInstance();
  if (!modal) return;
  resetAddLeadForm();
  modal.show();
}

function openReplyLeadModal(data) {
  const modal = getReplyLeadModalInstance();
  if (!modal) return;

  document.getElementById('Reply_MaTuVan').value    = data.MaTuVan;
  document.getElementById('Reply_HoTen').value      = data.HoTen || '';
  document.getElementById('Reply_SDT').value       = data.SoDienThoai || '';
  document.getElementById('Reply_Email').value     = data.Email || '';
  document.getElementById('Reply_Kenh').value      = data.Kenh || 'Website';
  document.getElementById('Reply_TrangThai').value = ''; // mặc định: giữ nguyên
  document.getElementById('Reply_NoiDungKH').value = data.NoiDung || '';
  document.getElementById('Reply_NoiDungTraLoi').value = '';

  const body = document.querySelector('#replyLeadModal .modal-body');
  if (body) body.scrollTop = 0;

  modal.show();
}
</script>
</body>
</html>
