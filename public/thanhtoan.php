<?php
declare(strict_types=1);

session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');

require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/vnpay_config.php';

if (!$pdo instanceof PDO) {
    http_response_code(500);
    exit('Không thể kết nối CSDL');
}
if (!isset($_SESSION['user'])) {
    header('Location: dangnhap.php?redirect=thanhtoan.php');
    exit;
}

function uid(): int { return (int)$_SESSION['user']['MaTaiKhoan']; }
function money($n) { return number_format((float)$n, 0, ',', '.'); }

function hasColumn(PDO $pdo, string $table, string $col): bool {
    $s = $pdo->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?"
    );
    $s->execute([$table, $col]);
    return (int)$s->fetchColumn() > 0;
}

function fetchActivePromos(PDO $pdo, string $extraWhere = '', array $params = []): array {
    $now = date('Y-m-d H:i:s');
    $sql = "SELECT * FROM khuyenmai
            WHERE (UPPER(TrangThai)='HOATDONG' OR UPPER(TrangThai)='ACTIVE')
              AND DATE(NgayBatDau) <= DATE(?) AND DATE(NgayKetThuc) >= DATE(?)
            $extraWhere";
    $st = $pdo->prepare($sql);
    $st->execute(array_merge([$now, $now], $params));
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function stackedUnitPrice(PDO $pdo, float $base, ?string $voucherCode, ?int $maKMsp): array {
    $isFreeShip = false;
    $applied = [];
    $price = max(0, (float)$base);

    $applyOne = function(array $km, float &$price, float $baseForMin) use (&$isFreeShip, &$applied) {
        $kieu = strtoupper($km['KieuApDung'] ?? '');
        $loai = $km['Loai'] ?? '';
        if (!empty($km['TenKhuyenMai'])) {
            $label = $km['TenKhuyenMai'];
        } else {
            if ($kieu === 'MA_GIAM_GIA' && !empty($km['MaVoucher'])) $label = $km['MaVoucher'];
            elseif ($kieu === 'PHAM_VI') $label = 'Ưu đãi theo sản phẩm';
            else $label = 'Ưu đãi toàn shop';
        }

        if ($loai === 'MienPhiVanChuyen') {
            $isFreeShip = true;
            $applied[] = [
                'kieu'        => $kieu,
                'loai'        => $loai,
                'label'       => $label,
                'delta'       => 0.0,
                'price_after' => $price,
                'is_freeship' => true,
                'ma_voucher'  => $km['MaVoucher'] ?? null
            ];
            return;
        }

        if (!is_null($km['DonToiThieu']) && $baseForMin < (float)$km['DonToiThieu']) {
            return;
        }

        $val = (float)($km['GiaTri'] ?? 0);
        $max = isset($km['GiamToiDa']) && $km['GiamToiDa'] !== null ? (float)$km['GiamToiDa'] : null;
        $giam = 0.0;

        if ($loai === 'Phan_Tram') {
            $val = max(0, min(100, $val));
            $giam = round($price * $val / 100, 2);
        } elseif ($loai === 'SoTien') {
            $giam = max(0, $val);
        }

        if ($max !== null) $giam = min($giam, $max);
        $giam = min($giam, $price);
        if ($giam <= 0) return;

        $price -= $giam;
        $price = max(0, round($price, 2));

        $applied[] = [
            'kieu'        => $kieu,
            'loai'        => $loai,
            'label'       => $label,
            'delta'       => $giam,
            'price_after' => $price,
            'is_freeship' => false,
            'ma_voucher'  => $km['MaVoucher'] ?? null
        ];
    };

    foreach (fetchActivePromos(
        $pdo,
        " AND (UPPER(KieuApDung)='TOAN_SHOP' OR COALESCE(ApDungToanCuaHang,0)=1)"
    ) as $km) {
        $applyOne($km, $price, $base);
    }

    if ($maKMsp) {
        foreach (fetchActivePromos(
            $pdo,
            " AND UPPER(KieuApDung)='PHAM_VI' AND MaKhuyenMai=?",
            [$maKMsp]
        ) as $km) {
            $applyOne($km, $price, $base);
        }
    }

    if ($voucherCode) {
        foreach (fetchActivePromos(
            $pdo,
            " AND UPPER(KieuApDung)='MA_GIAM_GIA' AND TRIM(MaVoucher)=?",
            [$voucherCode]
        ) as $km) {
            $applyOne($km, $price, $base);
        }
    }

    return [
        'best_price'   => $price,
        'discount'     => max(0, round($base - $price, 2)),
        'applied_list' => $applied,
        'is_freeship'  => $isFreeShip
    ];
}

function groupDiscounts(array $appliedList, int $qty): array {
    $sum = ['GLOBAL' => 0.0, 'SCOPED' => 0.0, 'VOUCHER' => 0.0];
    $labels = ['GLOBAL' => [], 'SCOPED' => [], 'VOUCHER' => []];

    foreach ($appliedList as $s) {
        $k = strtoupper($s['kieu'] ?? '');
        if (!isset($sum[$k])) continue;
        $sum[$k] += (float)$s['delta'] * $qty;
        if (!empty($s['label'])) $labels[$k][$s['label']] = true;
        if ($k === 'VOUCHER' && !empty($s['ma_voucher'])) $labels[$k][$s['ma_voucher']] = true;
    }

    foreach ($labels as $k => $set) {
        $labels[$k] = implode(', ', array_keys($set));
    }

    return [$sum, $labels];
}

$uid = uid();
$orderSuccess = false;
$successOrderId = null;

$cartId = (function(PDO $pdo, int $uid) {
    $s = $pdo->prepare("SELECT MaGioHang FROM giohang WHERE MaTaiKhoan=? AND TrangThai='DangMo' LIMIT 1");
    $s->execute([$uid]);
    $id = $s->fetchColumn();
    if ($id) return (int)$id;
    $i = $pdo->prepare("INSERT INTO giohang (MaTaiKhoan,TrangThai) VALUES (?, 'DangMo')");
    $i->execute([$uid]);
    return (int)$pdo->lastInsertId();
})($pdo, $uid);

$st = $pdo->prepare(
    "SELECT c.MaSanPham,c.SoLuong,COALESCE(c.DonGia,s.Gia) AS DonGiaBase,
            s.TenSanPham,s.HinhAnhChinh,s.SoLuong AS TonKho,s.MaKhuyenMai
     FROM giohang_chitiet c JOIN sanpham s ON s.MaSanPham=c.MaSanPham
     WHERE c.MaGioHang=?"
);
$st->execute([$cartId]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) {
    header('Location: giohang.php?flash=cleared');
    exit;
}

$voucherCode   = '';
$voucherError  = null;
$voucherNotice = null;
$error         = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['coupon_code'])) {
    $voucherCode = mb_strtoupper(trim((string)$_SESSION['coupon_code']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_voucher'])) {
    $raw = $_POST['coupon_code'] ?? '';
    $inputCode = mb_strtoupper(trim($raw));
    if ($inputCode === '') {
        $voucherError = 'Vui lòng nhập mã giảm giá.';
        $voucherCode = '';
        unset($_SESSION['coupon_code']);
    } else {
        $now = date('Y-m-d H:i:s');
        $sql = "SELECT * FROM khuyenmai
                WHERE TRIM(MaVoucher)=? AND (UPPER(KieuApDung)='MA_GIAM_GIA')
                  AND (UPPER(TrangThai)='HOATDONG' OR UPPER(TrangThai)='ACTIVE')
                  AND DATE(NgayBatDau) <= DATE(?) AND DATE(NgayKetThuc) >= DATE(?)
                LIMIT 1";
        $s = $pdo->prepare($sql);
        $s->execute([$inputCode, $now, $now]);
        $km = $s->fetch(PDO::FETCH_ASSOC);
        if (!$km) {
            $voucherError = 'Mã giảm giá không hợp lệ hoặc đã hết hạn.';
            $voucherCode = '';
            unset($_SESSION['coupon_code']);
        } else {
            unset($_SESSION['coupon_code']);
            $_SESSION['coupon_code'] = trim($km['MaVoucher']);
            $voucherCode   = mb_strtoupper(trim($km['MaVoucher']));
            $voucherNotice = 'Đã áp dụng mã ' . htmlspecialchars($voucherCode);
        }
    }
}

$kh = ($tmp = $pdo->prepare("SELECT * FROM khachhang WHERE MaTaiKhoan=? LIMIT 1")) && $tmp->execute([$uid])
    ? $tmp->fetch(PDO::FETCH_ASSOC)
    : null;

$nv = ($tmp = $pdo->prepare("SELECT HoVaTen,SDT,Email,DiaChi,NgaySinh,GioiTinh,AnhDaiDien FROM nhanvien WHERE MaTaiKhoan=? LIMIT 1")) && $tmp->execute([$uid])
    ? $tmp->fetch(PDO::FETCH_ASSOC)
    : null;

$tk = ($tmp = $pdo->prepare("SELECT Email,TenDangNhap FROM taikhoan WHERE MaTaiKhoan=? LIMIT 1")) && $tmp->execute([$uid])
    ? $tmp->fetch(PDO::FETCH_ASSOC)
    : null;

$preName  = $kh['HoVaTen'] ?? ($nv['HoVaTen'] ?? ($_SESSION['user']['HoVaTen'] ?? ($tk['TenDangNhap'] ?? '')));
$prePhone = $kh['SDT']     ?? ($nv['SDT']     ?? ($_SESSION['user']['SDT']     ?? ''));
$preAddr  = $kh['DiaChi']  ?? ($nv['DiaChi']  ?? ($_SESSION['user']['DiaChi']  ?? ''));
$preEmail = $kh['Email']   ?? ($nv['Email']   ?? ($_SESSION['user']['Email']   ?? ($tk['Email'] ?? '')));


$avatarUrl = 'https://ui-avatars.com/api/?name=' . urlencode($preName) . '&background=random';
if (is_array($kh) && !empty($kh['AnhDaiDien'])) {
    $avatarUrl = 'uploads/' . $kh['AnhDaiDien'];
} elseif (is_array($nv) && !empty($nv['AnhDaiDien'])) {
    $avatarUrl = 'uploads/' . $nv['AnhDaiDien'];
}

$items = [];
$subtotal = 0.0;
$discountTotal = 0.0;
$freeShip = false;
$sumGlobal = 0.0;
$sumScoped = 0.0;
$sumVoucher = 0.0;

foreach ($rows as $r) {
    $pid = (int)$r['MaSanPham'];
    $qty = (int)$r['SoLuong'];
    $base = (float)$r['DonGiaBase'];
    $maKMsp = $r['MaKhuyenMai'] ? (int)$r['MaKhuyenMai'] : null;
    $promo = stackedUnitPrice($pdo, $base, $voucherCode ?: null, $maKMsp);
    if ($promo['is_freeship']) $freeShip = true;
    $unit = $promo['best_price'];
    $line = $unit * $qty;
    $disc = ($base - $unit) * $qty;
    list($g, $labels) = groupDiscounts($promo['applied_list'], $qty);
    $sumGlobal += $g['GLOBAL'];
    $sumScoped += $g['SCOPED'];
    $sumVoucher += $g['VOUCHER'];

    $items[] = [
        'pid'          => $pid,
        'name'         => $r['TenSanPham'],
        'img'          => $r['HinhAnhChinh'],
        'qty'          => $qty,
        'base'         => $base,
        'unit'         => $unit,
        'line'         => $line,
        'disc'         => $disc,
        'applied_list' => $promo['applied_list'],
        'labels'       => [
            'global'  => $labels['GLOBAL'],
            'scoped'  => $labels['SCOPED'],
            'voucher' => $labels['VOUCHER'],
        ],
    ];
    $subtotal      += $line;
    $discountTotal += $disc;
}

$shipFee = $freeShip ? 0.0 : 30000.0;
$grand   = $subtotal + $shipFee;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['apply_voucher'])) {
    $name  = trim($_POST['HoVaTen'] ?? '');
    $phone = trim($_POST['SDT']     ?? '');
    $addr  = trim($_POST['DiaChi']  ?? '');
    $email = trim($_POST['Email']   ?? '');
    $pttt  = $_POST['PhuongThucThanhToan'] ?? 'cod';

    if ($name === '' || $phone === '' || $addr === '' || $email === '') {
        $error = 'Vui lòng điền đủ Họ tên / SĐT / Địa chỉ / Email.';
    } elseif (!in_array($pttt, ['cod', 'vnpay'], true)) {
        $error = 'Phương thức thanh toán không hợp lệ.';
    } else {
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                "SELECT MaKhachHang,HoVaTen,SDT,Email,DiaChi,NgaySinh,GioiTinh,AnhDaiDien
                 FROM khachhang WHERE MaTaiKhoan=? LIMIT 1"
            );
            $st->execute([$uid]);
            $khRow = $st->fetch(PDO::FETCH_ASSOC);

            if ($khRow) {
                $maKh = (int)$khRow['MaKhachHang'];
                $need = ($khRow['SDT'] === '' || $khRow['DiaChi'] === '' || $khRow['Email'] === '');
                if ($need) {
                    $upd = $pdo->prepare(
                        "UPDATE khachhang SET HoVaTen=?,SDT=?,Email=?,DiaChi=? WHERE MaKhachHang=?"
                    );
                    $upd->execute([$name, $phone, $email, $addr, $maKh]);
                }
            } else {
                $ngaySinh = '2000-01-01';
                $gioiTinh = 'Khac';
                $anhKH    = null;

                if (!empty($nv)) {
                    $ngaySinh = $nv['NgaySinh']   ?? $ngaySinh;
                    $gioiTinh = $nv['GioiTinh']   ?? $gioiTinh;
                    $anhKH    = $nv['AnhDaiDien'] ?? null;
                }

                $insKH = $pdo->prepare(
                    "INSERT INTO khachhang (MaTaiKhoan,HoVaTen,NgaySinh,GioiTinh,SDT,Email,DiaChi,AnhDaiDien)
                     VALUES (?,?,?,?,?,?,?,?)"
                );
                $insKH->execute([$uid, $name, $ngaySinh, $gioiTinh, $phone, $email, $addr, $anhKH]);
                $maKh = (int)$pdo->lastInsertId();
            }

            $orderStatus = ($pttt === 'vnpay') ? 'Cho Thanh Toan' : 'Cho Xac Nhan';

            $params = [$maKh, $orderStatus, 'Chua Van Chuyen'];
            $cols   = "(MaKhachHang,TrangThai,TrangThaiGiaoHang";
            $vals   = "?, ?, ?";

            if (hasColumn($pdo, 'donhang', 'TenNguoiNhan')) {
                $cols .= ", TenNguoiNhan";
                $vals .= ", ?";
                $params[] = $name;
            }
            if (hasColumn($pdo, 'donhang', 'SDTNguoiNhan')) {
                $cols .= ", SDTNguoiNhan";
                $vals .= ", ?";
                $params[] = $phone;
            }
            if (hasColumn($pdo, 'donhang', 'EmailNguoiNhan')) {
                $cols .= ", EmailNguoiNhan";
                $vals .= ", ?";
                $params[] = $email;
            }
            if (hasColumn($pdo, 'donhang', 'DiaChiNhan')) {
                $cols .= ", DiaChiNhan";
                $vals .= ", ?";
                $params[] = $addr;
            }

            $cols   .= ", TongTien";
            $vals   .= ", ?";
            $params[] = $grand;

            if (hasColumn($pdo, 'donhang', 'PhuongThucThanhToan')) {
                $cols   .= ", PhuongThucThanhToan";
                $vals   .= ", ?";
                $params[] = $pttt;
            }
            $cols .= ")";

            $ins = $pdo->prepare("INSERT INTO donhang $cols VALUES ($vals)");
            $ins->execute($params);
            $maDon = (int)$pdo->lastInsertId();

            $insCT = $pdo->prepare(
                "INSERT INTO chitiethoadon (MaDonHang,MaSanPham,SoLuong,DonGia) VALUES (?,?,?,?)"
            );
            foreach ($items as $it) {
                $ck = $pdo->prepare("SELECT SoLuong FROM sanpham WHERE MaSanPham=? FOR UPDATE");
                $ck->execute([$it['pid']]);
                $stock = $ck->fetchColumn();
                if ($stock === false || (int)$stock < (int)$it['qty']) {
                    throw new Exception("Sản phẩm #{$it['pid']} không đủ tồn kho.");
                }
                $insCT->execute([$maDon, $it['pid'], (int)$it['qty'], (float)$it['unit']]);
            }

            if ($pttt === 'cod') {
                if (!empty($_SESSION['coupon_code'])) $_SESSION['coupon_code'] = '';
                $pdo->prepare("UPDATE giohang SET TrangThai='ChotDon' WHERE MaGioHang=?")->execute([$cartId]);
                $pdo->prepare("DELETE FROM giohang_chitiet WHERE MaGioHang=?")->execute([$cartId]);

                $pdo->commit();
                $orderSuccess = true;
                $successOrderId = $maDon;
            } elseif ($pttt === 'vnpay') {
                $pdo->commit();

                $vnp_TxnRef    = $maDon;
                $vnp_OrderInfo = "Thanh toan don hang #" . $vnp_TxnRef;
                $vnp_Amount    = $grand * 100;
                $vnp_Locale    = 'vn';
                $vnp_BankCode  = '';
                $vnp_IpAddr    = $_SERVER['REMOTE_ADDR'];
                $expire        = date('YmdHis', strtotime('+15 minutes', strtotime(date("YmdHis"))));

                $inputData = array(
                    "vnp_Version"    => "2.1.0",
                    "vnp_TmnCode"    => $vnp_TmnCode,
                    "vnp_Amount"     => $vnp_Amount,
                    "vnp_Command"    => "pay",
                    "vnp_CreateDate" => date('YmdHis'),
                    "vnp_CurrCode"   => "VND",
                    "vnp_IpAddr"     => $vnp_IpAddr,
                    "vnp_Locale"     => $vnp_Locale,
                    "vnp_OrderInfo"  => $vnp_OrderInfo,
                    "vnp_OrderType"  => "other",
                    "vnp_ReturnUrl"  => $vnp_Returnurl,
                    "vnp_TxnRef"     => $vnp_TxnRef,
                    "vnp_ExpireDate" => $expire
                );

                if (isset($vnp_BankCode) && $vnp_BankCode !== "") {
                    $inputData['vnp_BankCode'] = $vnp_BankCode;
                }

                ksort($inputData);
                $query = "";
                $i = 0;
                $hashdata = "";
                foreach ($inputData as $key => $value) {
                    if ($i == 1) {
                        $hashdata .= '&' . urlencode($key) . "=" . urlencode((string)$value);
                    } else {
                        $hashdata .= urlencode($key) . "=" . urlencode((string)$value);
                        $i = 1;
                    }
                    $query .= urlencode($key) . "=" . urlencode((string)$value) . '&';
                }

                $vnp_Url = $vnp_Url . "?" . $query;
                if (isset($vnp_HashSecret)) {
                    $vnpSecureHash = hash_hmac('sha512', $hashdata, $vnp_HashSecret);
                    $vnp_Url .= 'vnp_SecureHash=' . $vnpSecureHash;
                }

                header('Location: ' . $vnp_Url);
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Đặt hàng thất bại: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Thanh toán - DreamBag</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100">
<?php include __DIR__ . '/includes/header.php'; ?>
<main class="flex-grow-1">
  <div class="container py-4" style="max-width:1000px;">
    <h3 class="fw-bold mb-4">Xác nhận &amp; Thanh toán</h3>

    <?php if (!empty($error)): ?>
      <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if (!empty($voucherError)): ?>
      <div class="alert alert-danger"><?php echo htmlspecialchars($voucherError); ?></div>
    <?php endif; ?>
    <?php if (!empty($voucherNotice)): ?>
      <div class="alert alert-success"><?php echo $voucherNotice; ?></div>
    <?php endif; ?>

    <div class="row g-4">
      <div class="col-lg-7">
        <div class="card">
          <div class="card-body">
            <form method="post">
              <h5 class="mb-3">Thông tin giao hàng</h5>

              <div class="d-flex align-items-center mb-3">
                <img src="<?php echo htmlspecialchars($avatarUrl); ?>"
                     alt="Avatar khách hàng"
                     style="width:48px;height:48px;border-radius:50%;object-fit:cover;margin-right:10px;">
                <div>
                    <div class="fw-semibold"><?php echo htmlspecialchars($preName); ?></div>
                    <div class="small text-muted">Khách hàng</div>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">Họ và tên</label>
                <input name="HoVaTen" class="form-control" value="<?php echo htmlspecialchars($preName); ?>" required>
              </div>
              <div class="mb-3">
                <label class="form-label">Số điện thoại</label>
                <input name="SDT" class="form-control" value="<?php echo htmlspecialchars($prePhone); ?>" required>
              </div>
              <div class="mb-3">
                <label class="form-label">Email</label>
                <input name="Email" type="email" class="form-control" value="<?php echo htmlspecialchars($preEmail); ?>" required>
              </div>
              <div class="mb-3">
                <label class="form-label">Địa chỉ giao hàng</label>
                <textarea name="DiaChi" class="form-control" rows="3" required><?php echo htmlspecialchars($preAddr); ?></textarea>
              </div>

              <h5 class="mt-4 mb-3">Phương thức thanh toán</h5>
              <div class="form-check border p-3 rounded mb-2">
                <input class="form-check-input" type="radio" name="PhuongThucThanhToan" id="pttt_cod" value="cod" checked>
                <label class="form-check-label fw-semibold" for="pttt_cod">
                  <i class="bi bi-cash-coin me-2"></i>Thanh toán khi nhận hàng (COD)
                </label>
                <div class="form-text ms-4">Bạn sẽ thanh toán bằng tiền mặt cho nhân viên giao hàng.</div>
              </div>
              
              <div class="form-check border p-3 rounded mb-2">
                <input class="form-check-input" type="radio" name="PhuongThucThanhToan" id="pttt_vnpay" value="vnpay">
                <label class="form-check-label fw-semibold" for="pttt_vnpay">
                  <img src="https://cdn.haitrieu.com/wp-content/uploads/2022/10/Icon-VNPAY-QR.png" alt="VNPAY" height="24" class="me-2">
                  Thanh toán qua VNPAY
                </label>
                <div class="form-text ms-4">Quét mã QR hoặc dùng thẻ ATM/Visa nội địa &amp; quốc tế.</div>
              </div>

              <div class="d-flex gap-2 mt-4">
                <a href="giohang.php" class="btn btn-outline-secondary">← Quay lại giỏ</a>
                <button class="btn btn-success" type="submit">
                  <i class="bi bi-check2-circle"></i> Xác nhận đặt hàng
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="card">
          <div class="card-body">
            <h5 class="mb-3">Đơn hàng của bạn</h5>

            <form method="post" class="mb-3">
              <div class="input-group">
                <input type="text" name="coupon_code" class="form-control" placeholder="Nhập mã giảm giá" value="<?php echo htmlspecialchars($voucherCode); ?>">
                <button class="btn btn-outline-primary" type="submit" name="apply_voucher" value="1">Áp dụng</button>
              </div>
              <?php if ($voucherCode): ?>
                <div class="small text-success mt-1">
                  Mã đang áp dụng: <strong><?php echo htmlspecialchars($voucherCode); ?></strong>
                </div>
              <?php endif; ?>
            </form>

            <div class="table-responsive">
              <table class="table align-middle">
                <thead>
                  <tr>
                    <th>Sản phẩm</th>
                    <th class="text-end">T.Tiền</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($items as $it): ?>
                    <tr>
                      <td>
                        <div class="d-flex gap-2">
                          <img src="images/<?php echo htmlspecialchars($it['img'] ?: 'noimage.jpg'); ?>" style="width:56px;height:56px;object-fit:cover;border-radius:10px;">
                          <div>
                            <div class="fw-semibold"><?php echo htmlspecialchars($it['name']); ?></div>
                            <div class="small text-muted">
                              x<?php echo (int)$it['qty']; ?> ·
                              <?php if ($it['disc'] > 0): ?>
                                <span class="text-decoration-line-through">
                                  <?php echo money($it['base']); ?> đ
                                </span>
                                <strong><?php echo money($it['unit']); ?> đ</strong>
                              <?php else: ?>
                                <strong><?php echo money($it['base']); ?> đ</strong>
                              <?php endif; ?>
                            </div>
                          </div>
                        </div>
                      </td>
                      <td class="text-end fw-semibold">
                        <?php echo money($it['line']); ?> đ
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <div class="d-flex justify-content-between mb-1">
              <span>Tạm tính</span>
              <strong><?php echo money($subtotal); ?> đ</strong>
            </div>

            <div class="d-flex justify-content-between text-muted small mb-1">
              <span>Mã voucher</span>
              <span>
                <?php
                  if ($sumVoucher > 0 && $voucherCode) {
                    echo '(' . htmlspecialchars($voucherCode) . ') - ' . money($sumVoucher) . ' đ';
                  } else {
                    echo '(chưa áp dụng)';
                  }
                ?>
              </span>
            </div>

            <?php if ($sumGlobal > 0): ?>
              <div class="d-flex justify-content-between text-muted small mb-1">
                <span>Ưu đãi toàn shop</span>
                <span>-<?php echo money($sumGlobal); ?> đ</span>
              </div>
            <?php endif; ?>

            <?php if ($sumScoped > 0): ?>
              <div class="d-flex justify-content-between text-muted small mb-1">
                <span>Ưu đãi theo sản phẩm</span>
                <span>-<?php echo money($sumScoped); ?> đ</span>
              </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between text-muted small mb-1 border-top pt-1">
              <span>Tổng ưu đãi</span>
              <span>-<?php echo money($discountTotal); ?> đ</span>
            </div>

            <div class="d-flex justify-content-between mb-2">
              <span>Phí vận chuyển</span>
              <strong><?php echo money($shipFee); ?> đ</strong>
            </div>

            <?php if ($freeShip): ?>
              <div class="small text-success mb-2">
                <i class="bi bi-truck"></i> Được miễn phí vận chuyển
              </div>
            <?php endif; ?>

            <hr class="my-2">
            <div class="d-flex justify-content-between fs-5">
              <span>Tổng thanh toán</span>
              <strong><?php echo money($grand); ?> đ</strong>
            </div>
            <div class="text-muted small mt-2">
              (*) Giá/khuyến mãi áp tại thời điểm đặt hàng.
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<?php if ($orderSuccess): ?>
<script>
const msg = <?php
    $htmlMsg = 'Cảm ơn bạn đã mua sắm tại <b>DreamBag</b>.';
    if ($successOrderId) {
        $htmlMsg .= '<br>Mã đơn của bạn: <b>#' . $successOrderId . '</b>';
    }
    echo json_encode($htmlMsg, JSON_UNESCAPED_UNICODE);
?>;

Swal.fire({
    title: 'Đặt hàng thành công! 🎉',
    html: msg,
    icon: 'success',
    confirmButtonText: 'Về trang chủ',
    confirmButtonColor: '#0d6efd',
    allowOutsideClick: false,
    timer: 3000,
    timerProgressBar: true
}).then(() => {
    window.location.href = 'tatcasanpham.php';
});
</script>
<?php endif; ?>
</body>
</html>
