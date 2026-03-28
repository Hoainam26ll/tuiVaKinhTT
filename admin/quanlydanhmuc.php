<?php

declare(strict_types=1);


require_once __DIR__ . '/auth.php';

require_staff_or_admin($pdo);

$role    = $_SESSION['user']['PhanQuyen'] ?? 'KhachHang';
$isAdmin = ($role === 'QuanTriVien');

/*  Helpers thống kê đơn giản  */
function fetch_int(PDO $pdo, string $sql, array $params = []): int {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return (int)($v ?? 0);
}

/*  Lấy số liệu cho từng khối  */

// 1. Sản phẩm
$sanpham_total   = fetch_int($pdo, "SELECT COUNT(*) FROM sanpham");
$sanpham_dangban = fetch_int($pdo, "SELECT COUNT(*) FROM sanpham WHERE TrangThai='ConHang'");
$sanpham_hethang = fetch_int($pdo, "SELECT COUNT(*) FROM sanpham WHERE TrangThai='HetHang'");
$sanpham_low     = fetch_int($pdo, "SELECT COUNT(*) FROM sanpham WHERE SoLuong <= 5");

// 2. Danh mục sản phẩm
$dm_total    = fetch_int($pdo, "SELECT COUNT(*) FROM danhmucsanpham");
$dm_active   = fetch_int($pdo, "SELECT COUNT(*) FROM danhmucsanpham WHERE TrangThai='HoatDong'");
$dm_inactive = fetch_int($pdo, "SELECT COUNT(*) FROM danhmucsanpham WHERE TrangThai='NgungHoatDong'");

// 3. [MỚI] Yêu cầu dịch vụ (Thay cho Đổi trả cũ) - Bảng yeucau_dichvu
$yc_total   = fetch_int($pdo, "SELECT COUNT(*) FROM yeucau_dichvu");
$yc_moi     = fetch_int($pdo, "SELECT COUNT(*) FROM yeucau_dichvu WHERE TrangThai='MoiTiepNhan'");
$yc_xuly    = fetch_int($pdo, "SELECT COUNT(*) FROM yeucau_dichvu WHERE TrangThai='DangXuLy'");
$yc_xong    = fetch_int($pdo, "SELECT COUNT(*) FROM yeucau_dichvu WHERE TrangThai='DaHoanThanh'");

// 4. [CẬP NHẬT] Tra cứu Bảo hành - Bảng baohanh (Chỉ đếm phiếu, không đếm yêu cầu)
$bh_total  = fetch_int($pdo, "SELECT COUNT(*) FROM baohanh");
$bh_con    = fetch_int($pdo, "SELECT COUNT(*) FROM baohanh WHERE TrangThai='Con Bao Hanh'");
$bh_het    = fetch_int($pdo, "SELECT COUNT(*) FROM baohanh WHERE TrangThai='Het Bao Hanh'");
// Không còn cột YeuCauTuKhachHang ở bảng này nữa

// 5. Khuyến mãi
$km_total   = fetch_int($pdo, "SELECT COUNT(*) FROM khuyenmai");
$km_active  = fetch_int($pdo, "SELECT COUNT(*) FROM khuyenmai WHERE TrangThai='HoatDong'");
$km_pause   = fetch_int($pdo, "SELECT COUNT(*) FROM khuyenmai WHERE TrangThai='TamDung'");
$km_expired = fetch_int($pdo, "SELECT COUNT(*) FROM khuyenmai WHERE TrangThai='HetHan'"); // Lưu ý: SQL bạn dùng date check, ở đây giả định có status update

// 6. Nhà cung cấp
$ncc_total  = fetch_int($pdo, "SELECT COUNT(*) FROM nhacungcap");
$ncc_active = fetch_int($pdo, "SELECT COUNT(*) FROM nhacungcap WHERE TrangThai='HoatDong'");
$ncc_ngung  = fetch_int($pdo, "SELECT COUNT(*) FROM nhacungcap WHERE TrangThai='NgungHopTac'");

// 7. Đơn hàng
$dh_total = fetch_int($pdo, "SELECT COUNT(*) FROM donhang");
$dh_cho   = fetch_int($pdo, "SELECT COUNT(*) FROM donhang WHERE TrangThai='Cho Xac Nhan'");
$dh_giao  = fetch_int($pdo, "SELECT COUNT(*) FROM donhang WHERE TrangThai='Dang Giao'");
$dh_done  = fetch_int($pdo, "SELECT COUNT(*) FROM donhang WHERE TrangThai='Hoan Thanh'");

// 8. Chatbot & FAQ
$faq_total    = fetch_int($pdo, "SELECT COUNT(*) FROM chatbot_faq");
$cb_conv_open = fetch_int($pdo, "SELECT COUNT(*) FROM chatbot_conversation WHERE TrangThai='Open'");

// 9. Đơn vị vận chuyển
$vc_total  = fetch_int($pdo, "SELECT COUNT(*) FROM donvivanchuyen");
$vc_active = fetch_int($pdo, "SELECT COUNT(*) FROM donvivanchuyen WHERE TrangThai='HoatDong'");

// 10. Khách hàng
$kh_total = fetch_int($pdo, "SELECT COUNT(*) FROM khachhang");

// 11. Phương thức thanh toán
$pttt_total = fetch_int($pdo, "SELECT COUNT(*) FROM phuongthucthanhtoan");
$pttt_on    = fetch_int($pdo, "SELECT COUNT(*) FROM phuongthucthanhtoan WHERE TrangThai='HoatDong'");

// 12. Hero Banner
$hero_total  = fetch_int($pdo, "SELECT COUNT(*) FROM hero_banner");
$hero_home   = fetch_int($pdo, "SELECT COUNT(*) FROM hero_banner WHERE Trang='TRANG_CHU'");

// 13. Liên hệ / góp ý
$lienhe_total = fetch_int($pdo, "SELECT COUNT(*) FROM lienhe");
$lienhe_moi   = fetch_int($pdo, "SELECT COUNT(*) FROM lienhe WHERE TrangThai='Chưa xử lý'");

// 14. Nhân viên
$nv_total   = fetch_int($pdo, "SELECT COUNT(*) FROM nhanvien");
$nv_admin   = fetch_int($pdo, "SELECT COUNT(*) FROM nhanvien WHERE ChucVu='QuanTriVien'");

// 15. Tài khoản hệ thống
$tk_total    = fetch_int($pdo, "SELECT COUNT(*) FROM taikhoan");
$tk_admin    = fetch_int($pdo, "SELECT COUNT(*) FROM taikhoan WHERE PhanQuyen='QuanTriVien'");

// 16. Phân quyền
$role_total       = fetch_int($pdo, "SELECT COUNT(*) FROM phanquyen");
$role_map_total   = fetch_int($pdo, "SELECT COUNT(*) FROM phanquyen_chucnang");

// 17. Đăng ký tư vấn
$lead_total = fetch_int($pdo, "SELECT COUNT(*) FROM dangky_tuvan");

// 18. Tin tức
$news_total = fetch_int($pdo, "SELECT COUNT(*) FROM tintuc");

/*  Bổ sung các thống kê còn thiếu  */

// 19. Đánh giá & Review sản phẩm
// TODO: Đổi 'danhgia' & cột 'TrangThai' cho đúng tên bảng/cột trong CSDL của bạn
$dg_total = fetch_int($pdo, "SELECT COUNT(*) FROM danhgia_sanpham");
$dg_cho   = fetch_int($pdo, "SELECT COUNT(*) FROM danhgia_sanpham  WHERE TrangThai='ChoDuyet'");
$dg_duyet = fetch_int($pdo, "SELECT COUNT(*) FROM danhgia_sanpham WHERE TrangThai='DaDuyet'");

// 20. Đăng ký tư vấn mới (chưa xử lý)
$lead_moi = fetch_int($pdo, "SELECT COUNT(*) FROM dangky_tuvan WHERE TrangThai='Moi'");

// 21. Doanh thu (tổng tiền các đơn đã hoàn thành) & số đơn đã hoàn thành
// TODO: Đổi 'TongTien' cho đúng cột tổng tiền trong bảng donhang của bạn
$st_doanhthu = $pdo->query("SELECT COALESCE(SUM(TongTien),0) FROM donhang WHERE TrangThai='Hoan Thanh'");
$doanhthu    = (float)($st_doanhthu->fetchColumn() ?? 0);
$dh_hoan     = $dh_done;

/*  Cấu hình các module  */

$modules = [
    //  NHÓM 1: SẢN PHẨM & KHO 
    [
        'title' => 'Sản phẩm',
        'desc'  => 'Quản lý kho hàng, giá bán',
        'icon'  => 'fas fa-box-open',
        'color' => 'primary',
        'view'  => 'danhsachsanpham.php',
        'add'   => 'themsanpham.php',
        'metrics' => [
            ['icon'=>'bi-box', 'label'=>'Tổng SP', 'value'=>$sanpham_total],
            ['icon'=>'bi-exclamation-triangle', 'label'=>'Hết hàng', 'value'=>$sanpham_hethang, 'highlight'=>true],
        ],
        'exports' => [
            ['href'=>'xuat_sanpham_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_sanpham_pdf.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Danh mục',
        'desc'  => 'Phân loại sản phẩm',
        'icon'  => 'fas fa-layer-group',
        'color' => 'info',
        'view'  => 'quanlydanhmucsp.php',
        'add'   => 'themdanhmucsp.php',
        'metrics' => [
            ['icon'=>'bi-list-ul', 'label'=>'Tổng DM', 'value'=>$dm_total],
        ],
            
        'exports' => [  ['href'=>'xuat_danhmucsanpham_pdf.php', 'label'=>'PDF', 'type'=>'pdf'],
            ['href'=>'xuat_danhmucsanpham_excel.php', 'label'=>'Excel', 'type'=>'excel']
        ]
    ],
    [
        'title' => 'Đánh giá & Review',
        'desc'  => 'Duyệt bình luận khách hàng',
        'icon'  => 'fas fa-star',
        'color' => 'warning',
        'view'  => 'quanlydanhgia.php',
        'metrics' => [
            ['icon'=>'bi-chat-left-text', 'label'=>'Tổng', 'value'=>$dg_total],
            ['icon'=>'bi-hourglass-split', 'label'=>'Chờ duyệt', 'value'=>$dg_cho, 'highlight'=>true],
            ['icon'=>'bi-check-all', 'label'=>'Đã duyệt', 'value'=>$dg_duyet],
        ]
    ],

    //  NHÓM 2: BÁN HÀNG & DỊCH VỤ 
    [
        'title' => 'Đơn hàng',
        'desc'  => 'Xử lý đơn đặt hàng',
        'icon'  => 'fas fa-shopping-cart',
        'color' => 'success',
        'view'  => 'quanlydonhang.php',
        'metrics' => [
            ['icon'=>'bi-receipt', 'label'=>'Tổng', 'value'=>$dh_total],
            ['icon'=>'bi-hourglass', 'label'=>'Chờ XN', 'value'=>$dh_cho, 'highlight'=>true],
            ['icon'=>'bi-truck', 'label'=>'Đang giao', 'value'=>$dh_giao],
        ],
        'exports' => [
            ['href'=>'xuat_donhang_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_donhang_pdf.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Yêu cầu dịch vụ',
        'desc'  => 'Đổi trả / Khiếu nại',
        'icon'  => 'fas fa-headset',
        'color' => 'danger',
        'view'  => 'quanlyyeucau.php',
        'metrics' => [
            ['icon'=>'bi-inbox', 'label'=>'Tiếp nhận', 'value'=>$yc_moi, 'highlight'=>true],
            ['icon'=>'bi-collection', 'label'=>'Tổng YC', 'value'=>$yc_total],
        ]
    ],
    [
        'title' => 'Bảo hành',
        'desc'  => 'Tra cứu & kích hoạt BH',
        'icon'  => 'fas fa-shield-alt',
        'color' => 'secondary',
        'view'  => 'quanlybaohanh.php',
        'metrics' => [
            ['icon'=>'bi-check-circle', 'label'=>'Còn hạn', 'value'=>$bh_con],
            ['icon'=>'bi-archive', 'label'=>'Tổng phiếu', 'value'=>$bh_total],
        ],
        'exports' => [
            ['href'=>'xuat_baohanh_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_baohanh_pdf.php', 'label'=>'PDF', 'type'=>'pdf']

        ]
    ],

    //  NHÓM 3: MARKETING & BÁO CÁO 
    [
        'title' => 'Khuyến mãi',
        'desc'  => 'Voucher & Giảm giá',
        'icon'  => 'fas fa-tags',
        'color' => 'pink',
        'view'  => 'quanlykhuyenmai.php',
        'add'   => 'themkhuyenmai.php',
        'metrics' => [
            ['icon'=>'bi-ticket-perforated', 'label'=>'Đang chạy', 'value'=>$km_active],
            ['icon'=>'bi-collection', 'label'=>'Tổng', 'value'=>$km_total],
        ],
        'exports' => [
            ['href'=>'xuat_khuyenmai_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_khuyenmai_pdf.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Báo cáo thống kê',
        'desc'  => 'Doanh thu & Hiệu quả',
        'icon'  => 'fas fa-chart-line',
        'color' => 'purple',
        'view'  => 'baocaothongke.php',
        'metrics' => [
            ['icon'=>'bi-currency-dollar', 'label'=>'Doanh thu', 'value'=> number_format($doanhthu,0,',','.') . 'đ'],
            ['icon'=>'bi-bag-check', 'label'=>'Đơn xong', 'value'=>$dh_hoan],
        ],
        'exports' => [
            ['href'=>'xuat_baocaothongke_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_baocaothongke_pdf.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Đăng ký tư vấn',
        'desc'  => 'Khách để lại SĐT',
        'icon'  => 'fas fa-phone-volume',
        'color' => 'teal',
        'view'  => 'quanlydangky_tuvan.php',
        'metrics' => [
            ['icon'=>'bi-bell', 'label'=>'Cần gọi', 'value'=>$lead_moi, 'highlight'=>true],
            ['icon'=>'bi-people', 'label'=>'Tổng lead', 'value'=>$lead_total],
        ]
    ],

    //  NHÓM 4: KHÁCH HÀNG & NỘI DUNG 
    [
        'title' => 'Khách hàng',
        'desc'  => 'Hồ sơ người dùng',
        'icon'  => 'fas fa-users',
        'color' => 'primary',
        'view'  => 'quanlykhachhang.php',
        'metrics' => [
            ['icon'=>'bi-person', 'label'=>'Tổng KH', 'value'=>$kh_total],
        ],
        'exports' => [
            ['href'=>'xuat_khachhang_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_khachhang_pdf.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Tin tức & Blog',
        'desc'  => 'Bài viết, SEO',
        'icon'  => 'fas fa-newspaper',
        'color' => 'info',
        'view'  => 'quanlytintuc.php',
        'metrics' => [
            ['icon'=>'bi-file-text', 'label'=>'Bài viết', 'value'=>$news_total],
        ]
    ],
    [
        'title' => 'Hero Banner',
        'desc'  => 'Banner trang chủ',
        'icon'  => 'fas fa-images',
        'color' => 'warning',
        'view'  => 'quanlyhero_banner.php',
        'metrics' => [
            ['icon'=>'bi-image', 'label'=>'Banner', 'value'=>$hero_total],
        ]
    ],
    [
        'title' => 'Liên hệ khách hàng',
        'desc'  => 'Hộp thư góp ý',
        'icon'  => 'fas fa-envelope',
        'color' => 'danger',
        'view'  => 'quanlylienhe.php',
        'metrics' => [
            ['icon'=>'bi-envelope', 'label'=>'Mới', 'value'=>$lienhe_moi, 'highlight'=>true],
            ['icon'=>'bi-archive', 'label'=>'Tổng', 'value'=>$lienhe_total],
        ],
        'exports' => [
            ['href'=>'xuat_lienhe_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_lienhe_pdf.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Thông báo hệ thống',
        'desc'  => 'Cấu hình thông báo',
        'icon'  => 'fas fa-bell',
        'color' => 'secondary',
        'view'  => 'quanlythongbao.php',
        'metrics' => [
             ['icon'=>'bi-gear', 'label'=>'Cấu hình', 'value'=>null],
        ]
    ],

    //  NHÓM 5: HỆ THỐNG (ADMIN) 
    [
        'title' => 'Nhà cung cấp',
        'desc'  => 'Đối tác nguồn hàng',
        'icon'  => 'fas fa-warehouse',
        'color' => 'dark',
        'view'  => 'danhsachnhacungcap.php',
        'metrics' => [
            ['icon'=>'bi-building', 'label'=>'Tổng NCC', 'value'=>$ncc_total],
        ],
        'exports' => [
            ['href'=>'xuat_nhacungcap_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_nhacungcap_pdf.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Đơn vị vận chuyển',
        'desc'  => 'Đối tác giao hàng',
        'icon'  => 'fas fa-shipping-fast',
        'color' => 'primary',
        'view'  => 'quanlydonvivanchuyen.php',
        'metrics' => [
            ['icon'=>'bi-truck', 'label'=>'ĐVVC', 'value'=>$vc_total],
        ]
    ],
    [
        'title' => 'Nhân viên',
        'desc'  => 'Quản lý nội bộ',
        'icon'  => 'fas fa-user-tie',
        'color' => 'purple',
        'view'  => 'quanlynhanvien.php',
        'admin_only' => true,
        'metrics' => [
            ['icon'=>'bi-people', 'label'=>'Nhân sự', 'value'=>$nv_total],
        ],
        'exports' => [
            ['href'=>'xuat_nhanvien_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_nhanvien_pdf.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Tài khoản',
        'desc'  => 'Tài khoản đăng nhập',
        'icon'  => 'fas fa-users-cog',
        'color' => 'teal',
        'view'  => 'quanlytaikhoan.php',
        'admin_only' => true,
        'metrics' => [
            ['icon'=>'bi-person-badge', 'label'=>'User', 'value'=>$tk_total],
        ],'exports' => [
            ['href'=>'xuat_taikhoan_excel.php', 'label'=>'Excel', 'type'=>'excel'],
            ['href'=>'xuat_taikhoan_excel.php', 'label'=>'PDF', 'type'=>'pdf']
        ]
    ],
    [
        'title' => 'Phân quyền',
        'desc'  => 'Nhóm quyền & chức năng',
        'icon'  => 'fas fa-user-lock',
        'color' => 'dark',
        'view'  => 'quanlyphanquyen.php',
        'admin_only' => true,
        'metrics' => [
            ['icon'=>'bi-shield-lock', 'label'=>'Setup', 'value'=>null],
        ]
    ],
    [
        'title' => 'Phương thức TT',
        'desc'  => 'Cổng thanh toán',
        'icon'  => 'fas fa-credit-card',
        'color' => 'success',
        'view'  => 'quanlyphuongthucthanhtoan.php',
        'admin_only' => true,
        'metrics' => []
    ]
];


/* ===== Quyền xem module ===== */
function canViewModule(array $m, bool $isAdmin): bool {
    if (!empty($m['admin_only']) && !$isAdmin) {
        return false;
    }
    return true;
}

/* ===== Sidebar trái (admin shell) ===== */
require_once __DIR__ . '/sidebar.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quản lý & Danh mục - DreamBag Panel</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root{
      --bg:#f6f8fb;
      --surface:#ffffff;
      --ink:#0f172a;
      --muted:#667085;
      --ring:#e5e7eb;
      --shadow:0 10px 30px rgba(15,23,42,.06);
      --shadow-hover:0 18px 40px rgba(15,23,42,.12);
      --primary:#4f46e5;
      --primary-soft:#eef2ff;
    }
    body{min-height:100vh;background:var(--bg);color:var(--ink);}
    .container-fluid{padding:18px;}
    .dm-grid{
      display:grid;
      grid-template-columns:repeat(auto-fill, minmax(260px, 1fr));
      gap:18px;
      align-items:stretch;
    }
    .dm-module{
      background:var(--surface);
      border-radius:18px;
      padding:14px 16px 12px;
      box-shadow:var(--shadow);
      border:1px solid var(--ring);
      display:flex;
      flex-direction:column;
      justify-content:space-between;
      min-height:230px;
    }
    .dm-module:hover{
      box-shadow:var(--shadow-hover);
      border-color:#d1d5db;
      transform:translateY(-2px);
      transition:.16s ease;
    }
    .dm-header{
      display:flex;gap:10px;align-items:flex-start;
    }
    .dm-icon{
      width:42px;height:42px;border-radius:14px;
      display:flex;align-items:center;justify-content:center;
      background:linear-gradient(135deg,var(--primary-soft),#f5f3ff);
      color:var(--primary);flex-shrink:0;font-size:18px;
    }
    .dm-title h3{font-size:15px;font-weight:700;margin:0 0 2px;}
    .dm-title p{font-size:12px;margin:0;color:var(--muted);}
    .dm-metrics{
      margin-top:10px;
      display:grid;
      grid-template-columns:repeat(2,minmax(0,1fr));
      gap:6px;
    }
    .dm-metric{
      background:#f9fafb;
      border-radius:10px;
      padding:6px 8px;
      font-size:11.5px;
      display:flex;align-items:center;justify-content:space-between;
    }
    .dm-metric-label{
      display:flex;align-items:center;gap:4px;color:#6b7280;
    }
    .dm-metric-value{
      font-weight:600;color:#4f46e5;
    }
    .dm-footer{
      margin-top:12px;
      display:flex;
      flex-wrap:wrap;
      gap:6px;
    }
    .btn-xs{
      padding:.2rem .6rem;
      font-size:.75rem;
      border-radius:999px;
    }
    .btn-export-pdf{
      border-color:#dc2626;color:#b91c1c;
      background:#fef2f2;
    }
    .btn-export-pdf:hover{
      background:#fee2e2;color:#991b1b;
    }
    .btn-export-excel{
      border-color:#16a34a;color:#166534;
      background:#ecfdf3;
    }
    .btn-export-excel:hover{
      background:#bbf7d0;color:#14532d;
    }
    @media (max-width:575.98px){
      .container-fluid{padding:12px;}
      .dm-module{min-height:unset;}
    }
  </style>
</head>
<body>

<div class="container-fluid px-0">
  <div class="dm-grid">
    <?php foreach ($modules as $m): ?>
      <?php if (!canViewModule($m, $isAdmin)) continue; ?>
      <form class="dm-module" action="<?= htmlspecialchars($m['view'], ENT_QUOTES, 'UTF-8') ?>" method="get">
        <div>
          <div class="dm-header">
            <div class="dm-icon">
              <i class="<?= htmlspecialchars($m['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
            </div>
            <div class="dm-title">
              <h3><?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?></h3>
              <p><?= htmlspecialchars($m['desc'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
          </div>

          <div class="dm-metrics" aria-label="Chỉ số nhanh">
            <?php foreach ($m['metrics'] as $mt): ?>
              <div class="dm-metric">
                <div class="dm-metric-label">
                  <i class="bi <?= htmlspecialchars($mt['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                  <span><?= htmlspecialchars($mt['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="dm-metric-value">
                  <?php
                    if ($mt['value'] === null) {
                      echo '<span class="text-muted">—</span>';
                    } elseif (is_numeric($mt['value'])) {
                      // Nếu là số -> format cho đẹp
                      echo number_format((float)$mt['value']);
                    } else {
                      // Nếu đã format sẵn (vd: "1.000.000đ") -> in nguyên
                      echo htmlspecialchars((string)$mt['value'], ENT_QUOTES, 'UTF-8');
                    }
                  ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="dm-footer">
          <a href="<?= htmlspecialchars($m['view'], ENT_QUOTES, 'UTF-8') ?>"
             class="btn btn-sm btn-primary btn-xs">
            <i class="bi bi-box-arrow-in-right me-1"></i>Truy cập
          </a>

          <?php if (!empty($m['add'])): ?>
            <a href="<?= htmlspecialchars($m['add'], ENT_QUOTES, 'UTF-8') ?>"
               class="btn btn-sm btn-outline-secondary btn-xs">
              <i class="bi bi-plus-circle me-1"></i>Thêm mới
            </a>
          <?php endif; ?>

          <?php if (!empty($m['exports']) && is_array($m['exports'])): ?>
            <?php foreach ($m['exports'] as $ex): ?>
              <?php
                $href = htmlspecialchars($ex['href'], ENT_QUOTES, 'UTF-8');
                $label = htmlspecialchars($ex['label'], ENT_QUOTES, 'UTF-8');
                $type = $ex['type'] ?? '';
                $cls  = $type === 'pdf' ? 'btn-export-pdf' : 'btn-export-excel';
                $icon = $type === 'pdf' ? 'bi-filetype-pdf' : 'bi-filetype-xlsx';
              ?>
              <a href="<?= $href ?>" class="btn btn-sm btn-outline-secondary btn-xs <?= $cls ?>">
                <i class="bi <?= $icon ?> me-1"></i><?= $label ?>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </form>
    <?php endforeach; ?>
  </div>

  <div class="mt-4">
    <div class="card border-0 shadow-sm" style="border-radius:16px;">
      <div class="card-body py-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <span class="fw-semibold me-2">
            <i class="bi bi-lightning-charge me-1"></i>Gợi ý thao tác nhanh:
          </span>
          <a class="btn btn-sm btn-outline-primary" href="themsanpham.php">
            <i class="bi bi-plus-circle me-1"></i>Thêm sản phẩm
          </a>
          <a class="btn btn-sm btn-outline-primary" href="themkhuyenmai.php">
            <i class="bi bi-ticket-perforated me-1"></i>Tạo khuyến mãi
          </a>
          <a class="btn btn-sm btn-outline-primary" href="quanlyyeucau.php">
            <i class="bi bi-headset me-1"></i>Xử lý yêu cầu
          </a>
          <?php if ($isAdmin): ?>
            <a class="btn btn-sm btn-outline-danger" href="quanlytaikhoan.php">
              <i class="bi bi-people-fill me-1"></i>Quản lý tài khoản
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
