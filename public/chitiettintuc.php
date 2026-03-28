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

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$news = null;
$extraImages = [];

if ($id > 0) {
    // Lấy thông tin bài viết
    $sql = "
      SELECT 
        t.MaTin,
        t.TieuDe,
        t.TomTat,
        t.NoiDung,
        t.AnhDaiDien,
        t.NgayDang,
        COALESCE(nv.HoVaTen, kh.HoVaTen, tk.TenDangNhap) AS TenNguoiDang
      FROM tintuc t
      JOIN taikhoan tk 
        ON t.MaNguoiDang = tk.MaTaiKhoan
      LEFT JOIN nhanvien nv 
        ON nv.MaTaiKhoan = tk.MaTaiKhoan
      LEFT JOIN khachhang kh 
        ON kh.MaTaiKhoan = tk.MaTaiKhoan
      WHERE t.TrangThai = 'Dang_Hien_Thi'
        AND t.MaTin = :id
      LIMIT 1
    ";
    $st = $pdo->prepare($sql);
    $st->execute([':id' => $id]);
    $news = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($news) {
        // Lấy danh sách ảnh phụ của tin tức từ bảng tintuc_anh
        $sqlImg = "
          SELECT DuongDan, ChuThich
          FROM tintuc_anh
          WHERE MaTin = :id
          ORDER BY MaAnh ASC
        ";
        $stImg = $pdo->prepare($sqlImg);
        $stImg->execute([':id' => $id]);
        $extraImages = $stImg->fetchAll(PDO::FETCH_ASSOC);
    } else {
        http_response_code(404);
    }
} else {
    http_response_code(404);
}

$pageTitle = $news ? ($news['TieuDe'] . ' - Tin tức DreamBag') : 'Tin tức - DreamBag';

?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title><?= h($pageTitle) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Bootstrap & Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="css/index.css">
  <style>
    .article-header {
      border-bottom: 1px solid #eef0f2;
      padding-bottom: 1rem;
      margin-bottom: 1.5rem;
    }
    .article-cover {
      margin-bottom: 1.5rem;
    }
    .article-cover figure {
      margin: 0;
      border-radius: .75rem;
      overflow: hidden;
      background: #f3f4f6;
    }
    .article-cover img {
      width: 100%;
      height: auto;
      display: block;
      object-fit: cover;
    }
    .article-cover figcaption {
      font-size: .85rem;
      color: #6c757d;
      padding-top: .5rem;
    }
    .article-content p,
    .article-content ul,
    .article-content ol {
      line-height: 1.7;
      margin-bottom: 1rem;
      text-align: justify;
    }
    .article-content h2,
    .article-content h3 {
      margin-top: 1.5rem;
      margin-bottom: .75rem;
      font-weight: 600;
    }

    /* Gallery ảnh phụ */
    .article-gallery {
      margin-bottom: 2rem;
    }
    .article-thumb {
      border-radius: .5rem;
      overflow: hidden;
      background: #f3f4f6;
    }
    .article-thumb img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
      transition: transform .25s ease, filter .25s ease;
    }
    .article-thumb:hover img {
      transform: scale(1.03);
      filter: brightness(1.02);
    }
    .article-thumb-caption {
      font-size: .8rem;
      color: #6c757d;
      margin-top: .25rem;
    }
  </style>
</head>
<body class="d-flex flex-column min-vh-100">

<?php require_once __DIR__ . '/includes/header.php'; ?>

<main class="flex-grow-1 py-4 py-md-5">
  <div class="container">

    <?php if (!$news): ?>
      <div class="row justify-content-center">
        <div class="col-md-8">
          <div class="alert alert-warning border">
            <h1 class="h5 mb-2">
              <i class="bi bi-exclamation-circle me-1"></i> Bài viết không tồn tại
            </h1>
            <p class="mb-3">
              Bài tin tức bạn tìm có thể đã bị gỡ hoặc không tồn tại.
            </p>
            <a href="tintucvakhuyenmai.php#news" class="btn btn-sm btn-outline-primary">
              <i class="bi bi-arrow-left"></i> Quay lại Tin tức &amp; Khuyến mãi
            </a>
          </div>
        </div>
      </div>
    <?php else: ?>

      <!-- Breadcrumb -->
      <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb small mb-0">
          <li class="breadcrumb-item"><a href="index.php">Trang chủ</a></li>
          <li class="breadcrumb-item"><a href="tintucvakhuyenmai.php#news">Tin tức &amp; Khuyến mãi</a></li>
          <li class="breadcrumb-item active" aria-current="page">
            <?php
              $title = (string)$news['TieuDe'];
              $short = mb_substr($title, 0, 40, 'UTF-8');
              echo h($short . (mb_strlen($title, 'UTF-8') > 40 ? '…' : ''));
            ?>
          </li>
        </ol>
      </nav>

      <div class="row justify-content-center">
        <article class="col-lg-9 col-xl-8">

          <header class="article-header">
            <p class="text-uppercase text-muted small mb-1">
              <i class="bi bi-newspaper"></i> Bài viết từ DreamBag
            </p>
            <h1 class="h3 mb-2"><?= h((string)$news['TieuDe']) ?></h1>

            <?php if (!empty($news['TomTat'])): ?>
              <p class="text-muted mb-3">
                <?= nl2br(h((string)$news['TomTat'])) ?>
              </p>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-3 small text-muted">
              <span><i class="bi bi-person"></i> <?= h((string)$news['TenNguoiDang']) ?></span>
              <span><i class="bi bi-calendar-event"></i> <?= date('d/m/Y H:i', strtotime((string)$news['NgayDang'])) ?></span>
            </div>
          </header>

          <?php if (!empty($news['AnhDaiDien'])): ?>
            <div class="article-cover">
              <figure>
                <img src="<?= h((string)$news['AnhDaiDien']) ?>"
                     alt="<?= h((string)$news['TieuDe']) ?>">
              </figure>
            </div>
          <?php endif; ?>

          <?php if (!empty($extraImages)): ?>
            <section class="article-gallery">
              <h2 class="h6 mb-3">
                <i class="bi bi-images me-1"></i> Bộ sưu tập hình ảnh liên quan
              </h2>
              <div class="row g-2 g-sm-3">
                <?php foreach ($extraImages as $img): ?>
                  <div class="col-6 col-md-4">
                    <div class="article-thumb">
                      <img
                        src="<?= h((string)$img['DuongDan']) ?>"
                        alt="<?= h((string)($img['ChuThich'] ?: $news['TieuDe'])) ?>"
                      >
                    </div>
                    <?php if (!empty($img['ChuThich'])): ?>
                      <div class="article-thumb-caption">
                        <?= h((string)$img['ChuThich']) ?>
                      </div>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            </section>
          <?php endif; ?>

          <div class="article-content mb-4">
            <?php if (!empty($news['NoiDung'])): ?>
              <?= $news['NoiDung'] ?>
            <?php else: ?>
              <p class="text-muted fst-italic">
                Nội dung bài viết đang được cập nhật.
              </p>
            <?php endif; ?>
          </div>

          <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
            <a href="tintucvakhuyenmai.php#news" class="btn btn-sm btn-outline-secondary">
              <i class="bi bi-arrow-left"></i> Quay lại danh sách tin
            </a>
          </div>
        </article>
      </div>

    <?php endif; ?>

  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
