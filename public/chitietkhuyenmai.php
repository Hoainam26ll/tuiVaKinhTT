<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/connect.php';

if (!$pdo instanceof PDO) {
    http_response_code(500);
    exit('Không thể kết nối CSDL');
}

if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
if (!function_exists('vnd')) {
    function vnd(int|float $n): string {
        return number_format((float)$n, 0, ',', '.') . '₫';
    }
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$today = date('Y-m-d');

if ($id <= 0) {
    http_response_code(404);
    $promo = null;
} else {
    $sql = "
      SELECT 
        MaKhuyenMai,
        TenKhuyenMai,
        Loai,
        GiaTri,
        GiamToiDa,
        DonToiThieu,
        MaVoucher,
        KieuApDung,
        ApDungToanCuaHang,
        GioiHanTheoKhach,
        SoLanSuDungToiDa,
        SoLanSuDungToiDaMoiKhach,
        MoTa,
        TrangThai,
        NgayBatDau,
        NgayKetThuc
      FROM khuyenmai
      WHERE MaKhuyenMai = :id
      LIMIT 1
    ";
    $st = $pdo->prepare($sql);
    $st->execute([':id' => $id]);
    $promo = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$promo) {
        http_response_code(404);
    }
}

$pageTitle = $promo ? ($promo['TenKhuyenMai'] . ' - Khuyến mãi DreamBag') : 'Khuyến mãi - DreamBag';

?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title><?= h($pageTitle) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="css/index.css">
  <style>
    :root{
      --promo-bg: #f8fafc;
      --promo-grad: linear-gradient(135deg,#ffecd2,#fcb69f);
      --promo-chip-bg: #fff7ed;
      --promo-chip-bd: #fed7aa;
    }
    body {
      background-color: #f3f4f6;
    }
    .promo-page-hero{
      background: linear-gradient(90deg,#f8fbff,#fff);
      border-bottom:1px solid #e5e7eb;
    }
    .promo-page-hero .title{
      font-weight:700;
    }
    .promo-card{
      border-radius: 18px;
      border: 0;
      overflow: hidden;
    }
    .promo-header{
      background: var(--promo-grad);
      color: #3f1f0f;
      padding: 1.25rem 1.5rem;
      display:flex;
      flex-wrap:wrap;
      justify-content:space-between;
      gap:1rem;
      align-items:flex-start;
    }
    .promo-header-title{
      max-width: 100%;
    }
    .promo-header-title h1{
      font-size:1.4rem;
      font-weight:700;
      margin-bottom: .25rem;
    }
    .promo-header-title .sub{
      font-size:.9rem;
      opacity:.85;
    }
    .promo-header-right{
      text-align:right;
      min-width: 180px;
    }
    .promo-status-badge{
      font-size:.8rem;
      padding:.3rem .6rem;
      border-radius:999px;
    }
    .promo-time{
      font-size:.85rem;
      opacity:.9;
    }
    .promo-body{
      padding: 1.25rem 1.5rem 1.5rem 1.5rem;
      background: #fff;
    }
    .promo-section-title{
      font-size:.9rem;
      font-weight:700;
      text-transform:uppercase;
      color:#6b7280;
      letter-spacing:.04em;
      margin-bottom:.5rem;
    }
    .promo-chip-group{
      display:flex;
      flex-wrap:wrap;
      gap:.4rem;
      margin-bottom:1rem;
    }
    .promo-chip{
      font-size:.78rem;
      padding:.25rem .6rem;
      border-radius:999px;
      background:var(--promo-chip-bg);
      border:1px dashed var(--promo-chip-bd);
      display:inline-flex;
      align-items:center;
      gap:.25rem;
      color:#7c2d12;
    }
    .promo-chip i{
      font-size:.85em;
    }
    .promo-dl dt{
      font-size:.85rem;
      font-weight:600;
      color:#374151;
    }
    .promo-dl dd{
      font-size:.9rem;
      color:#111827;
    }
    .promo-dl dd + dt{
      margin-top:.4rem;
    }
    .promo-voucher-box{
      display:inline-flex;
      align-items:center;
      gap:.5rem;
      background:#0f172a;
      color:#f9fafb;
      padding:.4rem .9rem;
      border-radius:.75rem;
      font-size:.9rem;
    }
    .promo-voucher-code{
      font-weight:700;
      letter-spacing:.08em;
      text-transform:uppercase;
    }
    .promo-voucher-copy{
      border:none;
      background:transparent;
      color:#e5e7eb;
      padding:0;
      cursor:pointer;
      font-size:.9rem;
    }
    .promo-voucher-copy:hover{
      color:#fff;
    }
    .promo-content p{
      line-height:1.7;
      margin-bottom:1rem;
      text-align:justify;
      font-size:.95rem;
      color:#111827;
    }
    .promo-content ul,
    .promo-content ol{
      font-size:.95rem;
      color:#111827;
      margin-bottom:1rem;
    }
    .promo-footer{
      border-top:1px dashed #e5e7eb;
      margin-top:1.25rem;
      padding-top:1rem;
    }
    @media (max-width: 575.98px){
      .promo-header{
        padding:1rem 1rem 1.1rem 1rem;
      }
      .promo-body{
        padding:1rem 1rem 1.2rem 1rem;
      }
      .promo-header-right{
        text-align:left;
      }
    }
  </style>
</head>
<body class="d-flex flex-column min-vh-100">

<?php require_once __DIR__ . '/includes/header.php'; ?>

<main class="flex-grow-1">

  <div class="promo-page-hero">
    <div class="container py-3">
      <div class="d-flex flex-wrap align-items-center gap-3">
        <i class="bi bi-gift-fill fs-2 text-danger"></i>
        <div>
          <div class="title h5 mb-0">Chi tiết khuyến mãi</div>
          <small class="text-muted">Ưu đãi từ DreamBag – áp dụng tại giỏ hàng &amp; thanh toán</small>
        </div>
      </div>
    </div>
  </div>

  <div class="container my-4 my-md-5">

    <?php if (!$promo): ?>
      <div class="row justify-content-center">
        <div class="col-md-8 col-lg-7">
          <div class="alert alert-warning border">
            <h1 class="h5 mb-2">
              <i class="bi bi-exclamation-circle me-1"></i> Chương trình khuyến mãi không tồn tại
            </h1>
            <p class="mb-3">
              Chương trình bạn tìm có thể đã bị gỡ hoặc không tồn tại.
            </p>
            <a href="tintucvakhuyenmai.php#promos" class="btn btn-sm btn-outline-primary">
              <i class="bi bi-arrow-left"></i> Quay lại Tin tức &amp; Khuyến mãi
            </a>
          </div>
        </div>
      </div>
    <?php else: ?>

      <?php
      $start = (string)$promo['NgayBatDau'];
      $end   = (string)$promo['NgayKetThuc'];

      if ($promo['TrangThai'] !== 'HoatDong') {
          $statusLabel = 'Tạm dừng';
          $statusClass = 'bg-secondary text-light';
      } elseif ($end < $today) {
          $statusLabel = 'Đã kết thúc';
          $statusClass = 'bg-secondary text-light';
      } elseif ($start > $today) {
          $statusLabel = 'Sắp diễn ra';
          $statusClass = 'bg-warning text-dark';
      } else {
          $statusLabel = 'Đang diễn ra';
          $statusClass = 'bg-success text-light';
      }

      $loai   = $promo['Loai'] ?? '';
      $giaTri = $promo['GiaTri'] ?? null;
      $giamToiDa = $promo['GiamToiDa'] ?? null;
      $donToiThieu = $promo['DonToiThieu'] ?? null;

      if ($loai === 'Phan_Tram') {
          $moTaGiam = 'Giảm ' . (float)$giaTri . '%';
          if (!empty($giamToiDa)) {
              $moTaGiam .= ' (tối đa ' . vnd((float)$giamToiDa) . ')';
          }
      } elseif ($loai === 'SoTien') {
          $moTaGiam = 'Giảm ' . vnd((float)$giaTri);
      } elseif ($loai === 'MienPhiVanChuyen') {
          $moTaGiam = 'Miễn phí vận chuyển';
      } else {
          $moTaGiam = 'Ưu đãi đặc biệt';
      }

      $timeText = 'Từ ' . date('d/m/Y', strtotime($start)) . ' đến ' . date('d/m/Y', strtotime($end));

      $chips = [];
      if (!empty($donToiThieu)) {
          $chips[] = 'Đơn từ ' . vnd((float)$donToiThieu);
      }

      $kieu = $promo['KieuApDung'] ?? '';
      if ((int)($promo['ApDungToanCuaHang'] ?? 0) === 1 || $kieu === 'TOAN_SHOP') {
          $chips[] = 'Toàn cửa hàng';
      } elseif ($kieu === 'PHAM_VI') {
          $chips[] = 'Một số sản phẩm/danh mục';
      } elseif ($kieu === 'MA_GIAM_GIA') {
          $chips[] = 'Mã giảm giá';
      }

      if (!empty($promo['MaVoucher']) && $kieu === 'MA_GIAM_GIA') {
          $chips[] = 'Mã: ' . (string)$promo['MaVoucher'];
      }

      if ((int)($promo['GioiHanTheoKhach'] ?? 0) === 1 && !empty($promo['SoLanSuDungToiDaMoiKhach'])) {
          $chips[] = 'Mỗi khách tối đa ' . (int)$promo['SoLanSuDungToiDaMoiKhach'] . ' lần';
      }

      if (!empty($promo['SoLanSuDungToiDa'])) {
          $chips[] = 'Tổng số lượt tối đa: ' . (int)$promo['SoLanSuDungToiDa'];
      }
      ?>

      <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb small mb-0">
          <li class="breadcrumb-item"><a href="index.php">Trang chủ</a></li>
          <li class="breadcrumb-item"><a href="tintucvakhuyenmai.php#promos">Tin tức &amp; Khuyến mãi</a></li>
          <li class="breadcrumb-item active" aria-current="page">
            <?php
              $t = (string)$promo['TenKhuyenMai'];
              $short = mb_substr($t, 0, 40, 'UTF-8');
              echo h($short . (mb_strlen($t, 'UTF-8') > 40 ? '…' : ''));
            ?>
          </li>
        </ol>
      </nav>

      <div class="row justify-content-center">
        <div class="col-lg-9 col-xl-8">
          <article class="card promo-card shadow-sm">
            <header class="promo-header">
              <div class="promo-header-title">
                <div class="text-uppercase small fw-semibold mb-1">
                  <i class="bi bi-gift-fill me-1"></i> Chương trình khuyến mãi DreamBag
                </div>
                <h1><?= h((string)$promo['TenKhuyenMai']) ?></h1>
                <div class="sub">
                  <i class="bi bi-percent"></i>
                  <?= h($moTaGiam) ?>
                </div>
              </div>
              <div class="promo-header-right">
                <span class="promo-status-badge <?= $statusClass ?>">
                  <?= h($statusLabel) ?>
                </span>
                <div class="promo-time mt-1">
                  <i class="bi bi-calendar-event"></i>
                  <?= h($timeText) ?>
                </div>
              </div>
            </header>

            <div class="promo-body">
              <?php if (!empty($chips)): ?>
                <div class="promo-section-title">Điều kiện &amp; phạm vi áp dụng nhanh</div>
                <div class="promo-chip-group">
                  <?php foreach ($chips as $chip): ?>
                    <span class="promo-chip">
                      <i class="bi bi-check2-circle"></i><?= h($chip) ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <section class="mb-3">
                <div class="promo-section-title">Thông tin áp dụng chi tiết</div>
                <dl class="row small promo-dl mb-0">
                  <dt class="col-sm-4 col-md-3">Hình thức</dt>
                  <dd class="col-sm-8 col-md-9"><?= h($moTaGiam) ?></dd>

                  <dt class="col-sm-4 col-md-3">Thời gian</dt>
                  <dd class="col-sm-8 col-md-9"><?= h($timeText) ?></dd>

                  <?php if (!empty($donToiThieu)): ?>
                    <dt class="col-sm-4 col-md-3">Đơn tối thiểu</dt>
                    <dd class="col-sm-8 col-md-9"><?= vnd((float)$donToiThieu) ?></dd>
                  <?php endif; ?>

                  <?php if (!empty($promo['MaVoucher']) && $kieu === 'MA_GIAM_GIA'): ?>
                    <dt class="col-sm-4 col-md-3">Mã áp dụng</dt>
                    <dd class="col-sm-8 col-md-9">
                      <span class="promo-voucher-box">
                        <span class="promo-voucher-code"><?= h((string)$promo['MaVoucher']) ?></span>
                        <button type="button" class="promo-voucher-copy" data-code="<?= h((string)$promo['MaVoucher']) ?>">
                          <i class="bi bi-clipboard"></i> Sao chép
                        </button>
                      </span>
                    </dd>
                  <?php endif; ?>

                  <?php if (!empty($promo['SoLanSuDungToiDa'])): ?>
                    <dt class="col-sm-4 col-md-3">Tổng lượt</dt>
                    <dd class="col-sm-8 col-md-9">
                      Tối đa <?= (int)$promo['SoLanSuDungToiDa'] ?> lượt cho toàn chương trình
                    </dd>
                  <?php endif; ?>

                  <?php if ((int)($promo['GioiHanTheoKhach'] ?? 0) === 1 && !empty($promo['SoLanSuDungToiDaMoiKhach'])): ?>
                    <dt class="col-sm-4 col-md-3">Mỗi khách</dt>
                    <dd class="col-sm-8 col-md-9">
                      Tối đa <?= (int)$promo['SoLanSuDungToiDaMoiKhach'] ?> lần/khách
                    </dd>
                  <?php endif; ?>

                  <dt class="col-sm-4 col-md-3">Phạm vi</dt>
                  <dd class="col-sm-8 col-md-9">
                    <?php if ((int)($promo['ApDungToanCuaHang'] ?? 0) === 1 || $kieu === 'TOAN_SHOP'): ?>
                      Áp dụng cho toàn bộ sản phẩm trong cửa hàng (trừ một số sản phẩm loại trừ – nếu có).
                    <?php elseif ($kieu === 'PHAM_VI'): ?>
                      Áp dụng cho một số sản phẩm hoặc danh mục nhất định (chi tiết xem tại giỏ hàng/thanh toán).
                    <?php else: ?>
                      Áp dụng theo điều kiện mã giảm giá khi nhập tại giỏ hàng/thanh toán.
                    <?php endif; ?>
                  </dd>
                </dl>
              </section>

              <section class="promo-content">
                <div class="promo-section-title">Chi tiết &amp; điều khoản</div>
                <?php if (!empty($promo['MoTa'])): ?>
                  <?= nl2br(h((string)$promo['MoTa'])) ?>
                <?php else: ?>
                  <p class="text-muted fst-italic mb-0">
                    Nội dung chi tiết chương trình đang được cập nhật. Vui lòng xem điều kiện tại bước giỏ hàng/thanh toán.
                  </p>
                <?php endif; ?>
              </section>

              <div class="promo-footer d-flex justify-content-between align-items-center">
                <a href="tintucvakhuyenmai.php#promos" class="btn btn-sm btn-outline-secondary">
                  <i class="bi bi-arrow-left"></i> Quay lại danh sách khuyến mãi
                </a>
              </div>
            </div>
          </article>
        </div>
      </div>

    <?php endif; ?>

  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.promo-voucher-copy').forEach(function(btn){
    btn.addEventListener('click', function(){
      var code = this.getAttribute('data-code') || '';
      if (!code) return;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(code).then(() => {
          this.innerHTML = '<i class="bi bi-check2"></i> Đã sao chép';
          setTimeout(() => {
            this.innerHTML = '<i class="bi bi-clipboard"></i> Sao chép';
          }, 1500);
        });
      }
    });
  });
});
</script>
</body>
</html>
