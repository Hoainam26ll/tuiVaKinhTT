<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/includes/hero_helper.php';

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

$today = date('Y-m-d');

$perPromo     = 10;
$promoPage    = isset($_GET['pp']) ? max(1, (int)$_GET['pp']) : 1;
$promoOffset  = ($promoPage - 1) * $perPromo;

$sqlPromoCount = "
    SELECT COUNT(*) 
    FROM khuyenmai
    WHERE TrangThai = 'HoatDong'
      AND NgayKetThuc >= :today
";
$stPromoCount = $pdo->prepare($sqlPromoCount);
$stPromoCount->execute([':today' => $today]);
$totalPromo   = (int)$stPromoCount->fetchColumn();
$totalPromoPages = max(1, (int)ceil($totalPromo / $perPromo));

$sqlPromoList = "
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
        NgayBatDau,
        NgayKetThuc,
        TrangThai
    FROM khuyenmai
    WHERE TrangThai IN ('HoatDong','TamDung')
      AND NgayKetThuc >= :today
    ORDER BY NgayBatDau DESC, MaKhuyenMai DESC
    LIMIT :limit OFFSET :offset
";
$stPromoList = $pdo->prepare($sqlPromoList);
$stPromoList->bindValue(':today',  $today);
$stPromoList->bindValue(':limit',  $perPromo,    PDO::PARAM_INT);
$stPromoList->bindValue(':offset', $promoOffset, PDO::PARAM_INT);
$stPromoList->execute();
$promos = $stPromoList->fetchAll(PDO::FETCH_ASSOC) ?: [];

$perNews    = 10;
$newsPage   = isset($_GET['pn']) ? max(1, (int)$_GET['pn']) : 1;
$newsOffset = ($newsPage - 1) * $perNews;

$sqlNewsCount = "SELECT COUNT(*) FROM tintuc WHERE TrangThai = 'Dang_Hien_Thi'";
$totalNews    = (int)$pdo->query($sqlNewsCount)->fetchColumn();
$totalNewsPages = max(1, (int)ceil($totalNews / $perNews));

$sqlNewsList = "
  SELECT 
    t.MaTin,
    t.TieuDe,
    t.TomTat,
    t.NgayDang,
    t.AnhDaiDien,
    COALESCE(nv.HoVaTen, kh.HoVaTen, tk.TenDangNhap) AS TenNguoiDang
  FROM tintuc t
  JOIN taikhoan tk 
    ON t.MaNguoiDang = tk.MaTaiKhoan
  LEFT JOIN nhanvien nv 
    ON nv.MaTaiKhoan = tk.MaTaiKhoan
  LEFT JOIN khachhang kh 
    ON kh.MaTaiKhoan = tk.MaTaiKhoan
  WHERE t.TrangThai = 'Dang_Hien_Thi'
  ORDER BY t.NgayDang DESC, t.MaTin DESC
  LIMIT :limit OFFSET :offset
";
$stNewsList = $pdo->prepare($sqlNewsList);
$stNewsList->bindValue(':limit',  $perNews,    PDO::PARAM_INT);
$stNewsList->bindValue(':offset', $newsOffset, PDO::PARAM_INT);
$stNewsList->execute();
$newsRows = $stNewsList->fetchAll(PDO::FETCH_ASSOC) ?: [];

?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Tin tức &amp; Khuyến mãi - DreamBag</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="css/index.css">
  <style>
    .page-header-chip {
      font-size: .75rem;
      letter-spacing: .08em;
    }
    .news-item + .news-item {
      border-top: 1px solid #eef0f2;
      padding-top: 1rem;
      margin-top: 1rem;
    }
    .line-clamp-3 {
      display: -webkit-box;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
    .line-clamp-2 {
      display: -webkit-box;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
    .news-thumb-wrapper {
      border-radius: .5rem;
      overflow: hidden;
      background: #f3f4f6;
      position: relative;
      padding-top: 65%;
    }
    .news-thumb-wrapper img {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .news-meta {
      font-size: .8rem;
    }
  </style>
</head>
<body class="d-flex flex-column min-vh-100">

<?php require_once __DIR__ . '/includes/header.php'; ?>

<main class="flex-grow-1 py-4 py-md-5">
  <div class="container">

    <header class="mb-4 mb-md-5">
      <p class="text-uppercase text-muted small mb-1 page-header-chip">
        <i class="bi bi-megaphone"></i> CẬP NHẬT TỪ DREAMBAG
      </p>
      <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
        <div>
          <h1 class="h3 mb-1">Tin tức &amp; Chương trình khuyến mãi</h1>
          <p class="text-muted mb-0">
            Tổng hợp ưu đãi, mẹo chọn túi/kính và các hoạt động mới nhất từ DreamBag.
          </p>
        </div>
        <div class="text-muted small">
          <i class="bi bi-calendar-event"></i>
          <?= date('d/m/Y') ?>
        </div>
      </div>
    </header>

    <div class="row g-4">

      <div class="row-lg" id="news">
        <section class="card border-0 shadow-sm h-100">
          <div class="card-header bg-white border-0 pb-0">
            <div class="d-flex justify-content-between align-items-center">
              <div>
                <h2 class="h5 mb-0">
                  <i class="bi bi-newspaper me-1 text-primary"></i> Tin tức mới nhất
                </h2>
                <p class="text-muted small mb-0 mt-1">
                  Câu chuyện thương hiệu, chia sẻ tips sử dụng túi &amp; kính hiệu quả.
                </p>
              </div>
              <?php if ($totalNews > 0): ?>
                <span class="badge bg-light text-muted border small">
                  <?= (int)$totalNews ?> bài viết
                </span>
              <?php endif; ?>
            </div>
          </div>

          <div class="card-body">
            <?php if (empty($newsRows)): ?>
              <div class="alert alert-light border small mb-0">
                Hiện chưa có bài tin tức nào được đăng. Bạn quay lại sau nhé!
              </div>
            <?php else: ?>
              <?php foreach ($newsRows as $n): 
                $thumb = !empty($n['AnhDaiDien']) 
                    ? (string)$n['AnhDaiDien'] 
                    : 'images/news-placeholder.jpg';
              ?>
                <article class="news-item">
                  <div class="row g-3">
                    <div class="col-sm-4 col-md-3">
                      <a href="chitiettintuc.php?id=<?= (int)$n['MaTin'] ?>" class="d-block text-decoration-none">
                        <div class="news-thumb-wrapper">
                          <img src="<?= h($thumb) ?>"
                               alt="<?= h((string)$n['TieuDe']) ?>">
                        </div>
                      </a>
                    </div>

                    <div class="col-sm-8 col-md-9 d-flex flex-column justify-content-between">
                      <div>
                        <a href="chitiettintuc.php?id=<?= (int)$n['MaTin'] ?>"
                           class="fw-semibold text-decoration-none text-dark">
                          <?= h((string)$n['TieuDe']) ?>
                        </a>

                        <?php if (!empty($n['TomTat'])): ?>
                          <p class="small text-muted mt-1 mb-2 line-clamp-3">
                            <?= nl2br(h(mb_substr((string)$n['TomTat'], 0, 220))) ?>
                            <?= (mb_strlen((string)$n['TomTat']) > 220) ? '…' : '' ?>
                          </p>
                        <?php endif; ?>
                      </div>

                      <div class="d-flex flex-wrap justify-content-between align-items-center mt-1">
                        <div class="news-meta text-muted small">
                          <span class="me-3">
                            <i class="bi bi-person"></i>
                            <?= h((string)$n['TenNguoiDang']) ?>
                          </span>
                          <span>
                            <i class="bi bi-calendar-event"></i>
                            <?= date('d/m/Y H:i', strtotime((string)$n['NgayDang'])) ?>
                          </span>
                        </div>
                        <div class="mt-2 mt-sm-0">
                          <a href="chitiettintuc.php?id=<?= (int)$n['MaTin'] ?>"
                             class="btn btn-sm btn-outline-primary">
                            Đọc chi tiết
                          </a>
                        </div>
                      </div>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>

              <?php if ($totalNewsPages > 1): ?>
                <nav class="mt-3">
                  <ul class="pagination pagination-sm justify-content-center mb-0">
                    <?php for ($p = 1; $p <= $totalNewsPages; $p++): ?>
                      <li class="page-item <?= $p === $newsPage ? 'active' : '' ?>">
                        <a class="page-link" href="?pn=<?= $p ?>&pp=<?= $promoPage ?>#news"><?= $p ?></a>
                      </li>
                    <?php endfor; ?>
                  </ul>
                </nav>
              <?php endif; ?>

            <?php endif; ?>
          </div>
        </section>
      </div>

      <div class="row-lg" id="promos">
        <section class="card border-0 shadow-sm h-100">
          <div class="card-header bg-white border-0 pb-0">
            <div class="d-flex justify-content-between align-items-center">
              <div>
                <h2 class="h5 mb-0">
                  <i class="bi bi-gift me-1 text-danger"></i> Chương trình khuyến mãi
                </h2>
                <p class="text-muted small mb-0 mt-1">
                  Ưu đãi hiện hành cho túi xách &amp; kính thời trang tại DreamBag.
                </p>
              </div>
              <?php if ($totalPromo > 0): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle small">
                  <?= (int)$totalPromo ?> CT
                </span>
              <?php endif; ?>
            </div>
          </div>

          <div class="card-body">
            <?php if (empty($promos)): ?>
              <div class="alert alert-light border small mb-0">
                Hiện chưa có chương trình khuyến mãi nào đang áp dụng.<br>
                Bạn hãy ghé lại trang này thường xuyên để không bỏ lỡ ưu đãi.
              </div>
            <?php else: ?>
              <ol class="list-group list-group-numbered list-group-flush">
                <?php foreach ($promos as $p): 
                  $start = (string)$p['NgayBatDau'];
                  $end   = (string)$p['NgayKetThuc'];

                  if ($p['TrangThai'] !== 'HoatDong') {
                      $statusLabel = 'Tạm dừng';
                      $statusClass = 'badge bg-secondary';
                  } elseif ($end < $today) {
                      $statusLabel = 'Đã kết thúc';
                      $statusClass = 'badge bg-secondary';
                  } elseif ($start > $today) {
                      $statusLabel = 'Sắp diễn ra';
                      $statusClass = 'badge bg-warning text-dark';
                  } else {
                      $statusLabel = 'Đang diễn ra';
                      $statusClass = 'badge bg-success';
                  }

                  $loai   = $p['Loai'] ?? '';
                  $giaTri = $p['GiaTri'] ?? null;
                  $giamToiDa = $p['GiamToiDa'] ?? null;
                  $donToiThieu = $p['DonToiThieu'] ?? null;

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

                  $chips = [];
                  if (!empty($donToiThieu)) {
                      $chips[] = 'Đơn từ ' . vnd((float)$donToiThieu);
                  }

                  $kieu = $p['KieuApDung'] ?? '';
                  if ((int)($p['ApDungToanCuaHang'] ?? 0) === 1 || $kieu === 'TOAN_SHOP') {
                      $chips[] = 'Toàn cửa hàng';
                  } elseif ($kieu === 'PHAM_VI') {
                      $chips[] = 'Một số SP/Danh mục';
                  } elseif ($kieu === 'MA_GIAM_GIA') {
                      $chips[] = 'Mã giảm giá';
                  }

                  if (!empty($p['MaVoucher']) && $kieu === 'MA_GIAM_GIA') {
                      $chips[] = 'Mã: ' . (string)$p['MaVoucher'];
                  }

                  if ((int)($p['GioiHanTheoKhach'] ?? 0) === 1 && !empty($p['SoLanSuDungToiDaMoiKhach'])) {
                      $chips[] = 'Mỗi khách tối đa ' . (int)$p['SoLanSuDungToiDaMoiKhach'] . ' lần';
                  }

                  $timeText = 'Từ ' . date('d/m/Y', strtotime($start)) . ' đến ' . date('d/m/Y', strtotime($end));
                ?>
                  <li class="list-group-item px-0">
                    <div class="d-flex justify-content-between align-items-start">
                      <div class="me-2">
                        <a href="chitietkhuyenmai.php?id=<?= (int)$p['MaKhuyenMai'] ?>" 
                           class="fw-semibold text-decoration-none text-dark line-clamp-2">
                          <?= h((string)$p['TenKhuyenMai']) ?>
                        </a>

                        <div class="small text-muted mt-1">
                          <i class="bi bi-percent"></i>
                          <?= h($moTaGiam) ?>
                        </div>
                        <div class="small text-muted mt-1">
                          <i class="bi bi-calendar-event"></i>
                          <?= h($timeText) ?>
                        </div>

                        <?php if ($chips): ?>
                          <div class="mt-2 d-flex flex-wrap gap-1">
                            <?php foreach ($chips as $chip): ?>
                              <span class="badge rounded-pill bg-light text-muted border small">
                                <?= h($chip) ?>
                              </span>
                            <?php endforeach; ?>
                          </div>
                        <?php endif; ?>

                        <?php if (!empty($p['MoTa'])): ?>
                          <div class="small text-muted mt-2 line-clamp-2">
                            <?= nl2br(h(mb_substr((string)$p['MoTa'], 0, 150))) ?>
                            <?= (mb_strlen((string)$p['MoTa']) > 150) ? '…' : '' ?>
                          </div>
                        <?php endif; ?>

                        <div class="mt-2">
                          <a href="chitietkhuyenmai.php?id=<?= (int)$p['MaKhuyenMai'] ?>" 
                             class="btn btn-sm btn-outline-primary">
                            Xem chi tiết khuyến mãi
                          </a>
                        </div>
                      </div>

                      <span class="<?= $statusClass ?>">
                        <?= h($statusLabel) ?>
                      </span>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ol>

              <?php if ($totalPromoPages > 1): ?>
                <nav class="mt-3">
                  <ul class="pagination pagination-sm justify-content-center mb-0">
                    <?php for ($p = 1; $p <= $totalPromoPages; $p++): ?>
                      <li class="page-item <?= $p === $promoPage ? 'active' : '' ?>">
                        <a class="page-link" href="?pp=<?= $p ?>&pn=<?= $newsPage ?>#promos"><?= $p ?></a>
                      </li>
                    <?php endfor; ?>
                  </ul>
                </nav>
              <?php endif; ?>

            <?php endif; ?>
          </div>
        </section>
      </div>

    </div>

  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
