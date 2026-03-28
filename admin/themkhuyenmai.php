<?php

declare(strict_types=1);

/*  AUTH + DB + handler mặc định  */
require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

/*  (Tuỳ chọn) override handler với backUrl về trang list  */
$backUrl = 'quanlykhuyenmai.php';
if (function_exists('enable_pdo_global_handler_page')) {
    enable_pdo_global_handler_page($backUrl, 15);
}

/*  PDO mode an toàn (idempotent)  */
if (isset($pdo) && $pdo instanceof PDO) {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
}

/*  Nạp danh mục SP & NCC cho Checkbox Grid  */
$categories = $suppliers = [];
try {
    $st = $pdo->query("SELECT MaDanhMucSanPham, TenDanhMucSanPham FROM danhmucsanpham ORDER BY TenDanhMucSanPham ASC");
    if ($st) $categories = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
try {
    $st = $pdo->query("SELECT MaNhaCungCap, TenNhaCungCap FROM nhacungcap ORDER BY TenNhaCungCap ASC");
    if ($st) $suppliers = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    //  Lấy input 
    $Ten         = trim($_POST['TenKhuyenMai'] ?? '');
    $Kieu        = $_POST['KieuApDung'] ?? 'PHAM_VI';               // TOAN_SHOP / PHAM_VI / MA_GIAM_GIA
    $MaVoucher   = trim($_POST['MaVoucher'] ?? '');
    $Loai        = $_POST['Loai'] ?? 'Phan_Tram';                   // Phan_Tram / SoTien / MienPhiVanChuyen

    // Giá trị giảm & ngưỡng
    $GiaTri      = isset($_POST['GiaTri']) ? (float)$_POST['GiaTri'] : 0.0;
    $DonMin      = ($_POST['DonToiThieu'] ?? '') !== '' ? (float)$_POST['DonToiThieu'] : null;
    $GiamMax     = ($_POST['GiamToiDa']    ?? '') !== '' ? (float)$_POST['GiamToiDa']    : null;

    // Thời gian (datetime-local -> Y-m-d H:i:s → lưu xuống cột DATE, MySQL tự cắt giờ)
    $BatDauRaw   = $_POST['NgayBatDau'] ?? '';
    $KetThucRaw  = $_POST['NgayKetThuc'] ?? '';
    $BatDauTs    = $BatDauRaw  ? strtotime($BatDauRaw)  : 0;
    $KetThucTs   = $KetThucRaw ? strtotime($KetThucRaw) : 0;
    $BatDau      = $BatDauTs  ? date('Y-m-d H:i:s', $BatDauTs)  : '';
    $KetThuc     = $KetThucTs ? date('Y-m-d H:i:s', $KetThucTs) : '';
    $TrangThai   = $_POST['TrangThai'] ?? 'HoatDong';

    // Cờ bổ sung (đã chỉnh lại cho đúng nghiệp vụ)
    if ($Kieu === 'TOAN_SHOP') {
        $ApToan = 1;                      // luôn toàn shop
    } elseif ($Kieu === 'MA_GIAM_GIA') {
        $ApToan = 0;                      // voucher không phải kiểu "toàn shop"
    } else { // PHAM_VI
        $ApToan = 0;                      // hiện tại để 0, sau cần có thể mở rộng
    }

    $CongDon     = (int)($_POST['ChoPhepCongDon'] ?? 0);
    $GioiHanKH   = (int)($_POST['GioiHanTheoKhach'] ?? 0);
    $MaxAll      = ($_POST['SoLanSuDungToiDa']         ?? '') !== '' ? (int)$_POST['SoLanSuDungToiDa']         : null;
    $MaxPer      = ($_POST['SoLanSuDungToiDaMoiKhach'] ?? '') !== '' ? (int)$_POST['SoLanSuDungToiDaMoiKhach'] : null;
    $MoTa        = trim($_POST['MoTa'] ?? '') ?: null;

    // Tuỳ chọn gắn ngay
    $AttachAll         = ($Kieu === 'TOAN_SHOP') ? 1 : (int)($_POST['AttachAll'] ?? 0);
    $OverrideExisting1 = isset($_POST['OverrideAll']) ? (int)$_POST['OverrideAll'] : 0;

    // Phạm vi (Danh mục SP / Nhà cung cấp)
    $SelCats = isset($_POST['DanhMuc']) && is_array($_POST['DanhMuc'])
        ? array_values(array_unique(array_map('intval', $_POST['DanhMuc']))) : [];
    $SelSupp = isset($_POST['NhaCungCap']) && is_array($_POST['NhaCungCap'])
        ? array_values(array_unique(array_map('intval', $_POST['NhaCungCap']))) : [];
    $AttachScope       = isset($_POST['AttachScope']) ? (int)$_POST['AttachScope'] : 0;
    $OverrideExisting2 = isset($_POST['OverrideScope']) ? (int)$_POST['OverrideScope'] : 0;

    //  Chuẩn ENUM theo DB (đồng bộ với trang list) 
    $AllowedKieu = ['TOAN_SHOP','PHAM_VI','MA_GIAM_GIA'];
    $AllowedLoai = ['Phan_Tram','SoTien','MienPhiVanChuyen'];
    if (!in_array($Kieu, $AllowedKieu, true)) $Kieu = 'PHAM_VI';
    if (!in_array($Loai, $AllowedLoai, true)) $Loai = 'Phan_Tram';

    //  Validate 
    if ($Ten === '') $err = 'Vui lòng nhập Tên khuyến mãi.';
    elseif (!$BatDau || !$KetThuc) $err = 'Vui lòng nhập thời gian áp dụng.';
    elseif ($KetThucTs <= $BatDauTs) $err = 'Ngày kết thúc phải sau ngày bắt đầu.';

    if (!$err && $Kieu === 'MA_GIAM_GIA' && $MaVoucher === '') {
        $err = 'Vui lòng nhập Mã voucher cho kiểu “Mã giảm giá”.';
    }

    if (!$err) {
        if ($Loai === 'Phan_Tram') {
            if ($GiaTri <= 0 || $GiaTri > 100) $err = 'Giảm % phải trong (0,100].';
        } elseif ($Loai === 'SoTien') {
            if ($GiaTri <= 0) $err = 'Giảm tiền phải > 0.';
        } else { // MienPhiVanChuyen
            $GiaTri = 0.0; // không cần giá trị
        }
    }

    if (!$err && $Kieu === 'PHAM_VI' && $AttachScope === 1 && empty($SelCats) && empty($SelSupp)) {
        $err = 'Bạn bật gắn PHẠM VI ngay. Hãy chọn ít nhất 1 Danh mục sản phẩm hoặc 1 Nhà cung cấp.';
    }

    if (!$err) {
        // Chuẩn hoá MaVoucher
        $MaVoucherDB = ($Kieu === 'MA_GIAM_GIA') ? $MaVoucher : null;

        //  Insert KM 
        $sql = "INSERT INTO khuyenmai
          (TenKhuyenMai,KieuApDung,MaVoucher,ApDungToanCuaHang,ChoPhepCongDon,GioiHanTheoKhach,
           SoLanSuDungToiDa,SoLanSuDungToiDaMoiKhach,MoTa,Loai,GiaTri,DonToiThieu,GiamToiDa,NgayBatDau,NgayKetThuc,TrangThai)
          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $st = $pdo->prepare($sql);
        pdo_execute_or_errorpage($st, [
            $Ten, $Kieu, $MaVoucherDB, $ApToan, $CongDon, $GioiHanKH,
            $MaxAll, $MaxPer, $MoTa, $Loai, $GiaTri, $DonMin, $GiamMax, $BatDau, $KetThuc, $TrangThai
        ], 'Tạo khuyến mãi', $backUrl);

        $kmId = (int)$pdo->lastInsertId();

        //  1) TOÀN SHOP: gắn ngay
        if ($Kieu === 'TOAN_SHOP' && $AttachAll === 1) {
            if ($OverrideExisting1 === 1) {
                $u = $pdo->prepare("UPDATE sanpham SET MaKhuyenMai = ?");
                pdo_execute_or_errorpage($u, [$kmId], 'Gắn KM toàn shop (ghi đè)', $backUrl);
            } else {
                $u = $pdo->prepare("UPDATE sanpham SET MaKhuyenMai = ? WHERE MaKhuyenMai IS NULL");
                pdo_execute_or_errorpage($u, [$kmId], 'Gắn KM toàn shop (không ghi đè)', $backUrl);
            }
        }

        //  2) PHẠM VI: gắn theo DM/NCC
        if ($Kieu === 'PHAM_VI' && $AttachScope === 1 && (!empty($SelCats) || !empty($SelSupp))) {
            $whereParts = []; $bind = [];
            if (!empty($SelCats)) {
                $in = implode(',', array_fill(0, count($SelCats), '?'));
                $whereParts[] = "MaDanhMucSanPham IN ($in)";
                $bind = array_merge($bind, $SelCats);
            }
            if (!empty($SelSupp)) {
                $in2 = implode(',', array_fill(0, count($SelSupp), '?'));
                $whereParts[] = "MaNhaCungCap IN ($in2)";
                $bind = array_merge($bind, $SelSupp);
            }
            $whereSP = implode(' OR ', $whereParts);

            if ($whereSP !== '') {
                if ($OverrideExisting2 === 1) {
                    $sqlU = "UPDATE sanpham SET MaKhuyenMai = ? WHERE ($whereSP)";
                    $stmtU = $pdo->prepare($sqlU);
                    pdo_execute_or_errorpage($stmtU, array_merge([$kmId], $bind), 'Gắn KM phạm vi (ghi đè)', $backUrl);
                } else {
                    $sqlU = "UPDATE sanpham SET MaKhuyenMai = ? WHERE MaKhuyenMai IS NULL AND ($whereSP)";
                    $stmtU = $pdo->prepare($sqlU);
                    pdo_execute_or_errorpage($stmtU, array_merge([$kmId], $bind), 'Gắn KM phạm vi (không ghi đè)', $backUrl);
                }
            }
        }

        header("Location: quanlykhuyenmai.php?msg=created");
        exit();
    }
}

include __DIR__ . '/sidebar.php';
?>

<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Thêm khuyến mãi</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    .card{ box-shadow:0 8px 24px rgba(0,0,0,.06) }
    .hidden{ display:none !important }
    .grid-cols{ display:grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap:.25rem .75rem; }
    @media (min-width: 768px){ .grid-cols{ grid-template-columns: repeat(3, minmax(0,1fr)); } }
    .section-title{ font-weight:600; margin-bottom:.25rem }
  </style>
</head>
<body class="bg-light">
<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Thêm khuyến mãi</h4>
    <a href="quanlykhuyenmai.php" class="btn btn-outline-secondary">← Quay lại</a>
  </div>

  <?php if(!empty($err)): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>

  <form id="kmForm" method="post" class="row g-3">
    <?= csrf_field() ?>
    <div class="col-12">
      <div class="card p-3">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Tên khuyến mãi *</label>
            <input name="TenKhuyenMai" class="form-control" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Kiểu áp dụng</label>
            <select name="KieuApDung" id="KieuApDung" class="form-select">
              <option value="PHAM_VI">Phạm vi</option>
              <option value="TOAN_SHOP">Toàn shop</option>
              <option value="MA_GIAM_GIA">Mã giảm giá</option>
            </select>
          </div>

          <div class="col-md-3 hidden" id="BoxVoucher">
            <label class="form-label">Mã voucher *</label>
            <input name="MaVoucher" id="MaVoucher" class="form-control" placeholder="Ví dụ: SALE10">
            <div class="form-text">Bắt buộc khi chọn “Mã giảm giá”.</div>
          </div>

          <div class="col-md-3">
            <label class="form-label">Loại giảm</label>
            <select name="Loai" id="Loai" class="form-select">
              <option value="Phan_Tram">Giảm %</option>
              <option value="SoTien">Giảm tiền</option>
              <option value="MienPhiVanChuyen">Miễn phí vận chuyển</option>
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label">Giá trị</label>
            <input type="number" step="0.01" name="GiaTri" id="GiaTri" class="form-control" value="10">
            <div class="form-text" id="GiaTriHelp">% cho “Giảm %”, số tiền cho “Giảm tiền”.</div>
          </div>

          <div class="col-md-3">
            <label class="form-label">Đơn tối thiểu (₫)</label>
            <input type="number" step="1" name="DonToiThieu" class="form-control">
          </div>
          <div class="col-md-3">
            <label class="form-label">Giảm tối đa (₫)</label>
            <input type="number" step="1" name="GiamToiDa" class="form-control">
          </div>

          <div class="col-md-3">
            <label class="form-label">Cho phép cộng dồn</label>
            <select name="ChoPhepCongDon" class="form-select">
              <option value="0">Không</option>
              <option value="1">Có</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Giới hạn theo KH</label>
            <select name="GioiHanTheoKhach" class="form-select">
              <option value="0">Không</option>
              <option value="1">Có</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Tổng lượt tối đa</label>
            <input type="number" name="SoLanSuDungToiDa" class="form-control">
          </div>
          <div class="col-md-3">
            <label class="form-label">Lượt tối đa/KH</label>
            <input type="number" name="SoLanSuDungToiDaMoiKhach" class="form-control">
          </div>

          <div class="col-md-3">
            <label class="form-label">Bắt đầu *</label>
            <input type="datetime-local" name="NgayBatDau" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label class="form-label">Kết thúc *</label>
            <input type="datetime-local" name="NgayKetThuc" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label class="form-label">Trạng thái</label>
            <select name="TrangThai" class="form-select">
              <option value="HoatDong">Hoạt động</option>
              <option value="TamDung">Tạm dừng</option>
              <option value="HetHan">Hết hạn</option>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label">Mô tả</label>
            <textarea name="MoTa" class="form-control" rows="3"></textarea>
          </div>
        </div>
      </div>
    </div>

    <!-- TOÀN SHOP -->
    <div class="col-12 hidden" id="BoxToanShop">
      <div class="card p-3">
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label">Áp dụng toàn shop</label>
            <select name="ApDungToanCuaHang" id="ApToan" class="form-select" disabled>
              <option value="1" selected>Có</option>
            </select>
            <div class="form-text">“Toàn shop” sẽ tự gắn vào tất cả sản phẩm ngay.</div>
          </div>
          <div class="col-md-9 d-flex align-items-end gap-3 flex-wrap">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="AttachAll" name="AttachAll" value="1" checked>
              <label for="AttachAll" class="form-check-label">Gắn vào tất cả SP ngay</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="OverrideAll" name="OverrideAll" value="1">
              <label for="OverrideAll" class="form-check-label">Ghi đè KM cũ của SP</label>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- PHẠM VI -->
    <div class="col-12 hidden" id="BoxPhamVi">
      <div class="card p-3">
        <div class="row g-3">
          <!-- Danh mục SẢN PHẨM -->
          <div class="col-12 col-md-6">
            <div class="d-flex justify-content-between align-items-center">
              <div class="section-title">Danh mục <u>sản phẩm</u> áp dụng</div>
              <div class="d-flex align-items-center gap-3">
                <div class="form-check m-0">
                  <input class="form-check-input" type="checkbox" id="dmSelectAll">
                  <label class="form-check-label" for="dmSelectAll">Chọn tất cả</label>
                </div>
                <div class="form-check form-switch m-0">
                  <input class="form-check-input" type="checkbox" id="dmRadioMode">
                  <label class="form-check-label" for="dmRadioMode">Chế độ chọn một</label>
                </div>
              </div>
            </div>
            <div class="grid-cols mt-2" id="dmGrid">
              <?php foreach($categories as $c): ?>
                <div class="form-check">
                  <input class="form-check-input dmItem" type="checkbox" name="DanhMuc[]" value="<?= (int)$c['MaDanhMucSanPham'] ?>" id="dm<?= (int)$c['MaDanhMucSanPham'] ?>">
                  <label class="form-check-label" for="dm<?= (int)$c['MaDanhMucSanPham'] ?>">
                    <?= htmlspecialchars((string)$c['TenDanhMucSanPham'], ENT_QUOTES, 'UTF-8') ?>
                  </label>
                </div>
              <?php endforeach; ?>
              <?php if (empty($categories)): ?>
                <div class="text-muted">Chưa có danh mục sản phẩm.</div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Nhà cung cấp -->
          <div class="col-12 col-md-6">
            <div class="d-flex justify-content-between align-items-center">
              <div class="section-title">Nhà cung cấp áp dụng</div>
              <div class="d-flex align-items-center gap-3">
                <div class="form-check m-0">
                  <input class="form-check-input" type="checkbox" id="nccSelectAll">
                  <label class="form-check-label" for="nccSelectAll">Chọn tất cả</label>
                </div>
                <div class="form-check form-switch m-0">
                  <input class="form-check-input" type="checkbox" id="nccRadioMode">
                  <label class="form-check-label" for="nccRadioMode">Chế độ chọn một</label>
                </div>
              </div>
            </div>
            <div class="grid-cols mt-2" id="nccGrid">
              <?php foreach($suppliers as $s): ?>
                <div class="form-check">
                  <input class="form-check-input nccItem" type="checkbox" name="NhaCungCap[]" value="<?= (int)$s['MaNhaCungCap'] ?>" id="ncc<?= (int)$s['MaNhaCungCap'] ?>">
                  <label class="form-check-label" for="ncc<?= (int)$s['MaNhaCungCap'] ?>">
                    <?= htmlspecialchars((string)$s['TenNhaCungCap'], ENT_QUOTES, 'UTF-8') ?>
                  </label>
                </div>
              <?php endforeach; ?>
              <?php if (empty($suppliers)): ?>
                <div class="text-muted">Chưa có nhà cung cấp.</div>
              <?php endif; ?>
            </div>
          </div>

          <div class="col-12 d-flex align-items-center gap-3">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="AttachScope" name="AttachScope" value="1">
              <label for="AttachScope" class="form-check-label">Gắn SP theo phạm vi ngay sau khi tạo</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="OverrideScope" name="OverrideScope" value="1">
              <label for="OverrideScope" class="form-check-label">Ghi đè KM cũ của SP</label>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Nút -->
    <div class="col-12 d-flex gap-2">
      <button class="btn btn-primary">Lưu</button>
      <a class="btn btn-light" href="quanlykhuyenmai.php">Danh Sách Khuyến Mãi</a>
      <a href="quanlydanhmuc.php" class="btn btn-secondary px-3">
        <i class="fa-solid fa-xmark me-2"></i> Hủy
    </a>
<button type="reset" class="btn btn-light">Làm lại</button>

    </div>
  </form>
</div>

<script>
(function(){
  const form        = document.getElementById('kmForm');
  const elKieu      = document.getElementById('KieuApDung');
  const boxVoucher  = document.getElementById('BoxVoucher');
  const boxToan     = document.getElementById('BoxToanShop');
  const boxPhamVi   = document.getElementById('BoxPhamVi');
  const elLoai      = document.getElementById('Loai');
  const elGiaTri    = document.getElementById('GiaTri');
  const elHelp      = document.getElementById('GiaTriHelp');
  const elAttachAll = document.getElementById('AttachAll');
  const elOverrideAll= document.getElementById('OverrideAll');
  const elAttachScope= document.getElementById('AttachScope');

  function anyChecked(selector){
    return Array.from(document.querySelectorAll(selector)).some(i => i.checked);
  }

  function toggleByType(){
    const k = elKieu.value; // 'TOAN_SHOP' | 'PHAM_VI' | 'MA_GIAM_GIA'
    boxVoucher.classList.toggle('hidden', k !== 'MA_GIAM_GIA');
    boxToan.classList.toggle('hidden',   k !== 'TOAN_SHOP');
    boxPhamVi.classList.toggle('hidden', k !== 'PHAM_VI');

    if (k === 'TOAN_SHOP') {
      elAttachAll.checked = true;
      elAttachAll.disabled = true;
      elOverrideAll.disabled = false;
    } else {
      elAttachAll.disabled = false;
    }
  }

  function onLoaiChange(){
    const v = elLoai.value; // 'Phan_Tram' | 'SoTien' | 'MienPhiVanChuyen'
    if (v === 'Phan_Tram') {
      elHelp.textContent = '% cho “Giảm %”, số tiền cho “Giảm tiền”.';
      elGiaTri.disabled = false;
      if (!elGiaTri.value) elGiaTri.value = 10;
    } else if (v === 'SoTien') {
      elHelp.textContent = '% cho “Giảm %”, số tiền cho “Giảm tiền”.';
      elGiaTri.disabled = false;
      if (!elGiaTri.value) elGiaTri.value = 10000;
    } else { // MienPhiVanChuyen
      elHelp.textContent = 'Miễn phí vận chuyển: không cần giá trị.';
      elGiaTri.value = 0;
      elGiaTri.disabled = true;
    }
  }

  function setupGroup(selectAllId, radioModeId, itemClass){
    const chkAll   = document.getElementById(selectAllId);
    const mode     = document.getElementById(radioModeId);
    const items    = () => Array.from(document.querySelectorAll('.' + itemClass));
    if (chkAll) {
      chkAll.addEventListener('change', function(){ items().forEach(i => i.checked = chkAll.checked); });
    }
    if (mode) {
      const onItemChange = (e) => { if (e.target.checked) items().forEach(i => { if (i !== e.target) i.checked = false; }); };
      mode.addEventListener('change', function(){
        const list = items();
        if (mode.checked) list.forEach(i => i.addEventListener('change', onItemChange));
        else list.forEach(i => i.removeEventListener('change', onItemChange));
      });
    }
  }
  setupGroup('dmSelectAll',  'dmRadioMode',  'dmItem');
  setupGroup('nccSelectAll', 'nccRadioMode', 'nccItem');

  // Guard client-side cho PHẠM VI khi bật gắn ngay
  form.addEventListener('submit', function(e){
    const type = elKieu.value;
    if (type === 'PHAM_VI' && elAttachScope && elAttachScope.checked) {
      const chosenDM  = anyChecked('.dmItem');
      const chosenNCC = anyChecked('.nccItem');
      if (!chosenDM && !chosenNCC) {
        e.preventDefault();
        alert('Bạn bật gắn PHẠM VI ngay. Hãy tick ít nhất 1 Danh mục sản phẩm hoặc 1 Nhà cung cấp.');
        return false;
      }
    }
  });

  elKieu.addEventListener('change', toggleByType);
  elLoai.addEventListener('change', onLoaiChange);
  toggleByType();
  onLoaiChange();
})();
</script>
</body>
</html>
