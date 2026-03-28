<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/connect.php';

if (!$pdo instanceof PDO) {
    http_response_code(500);
    exit('Không thể kết nối CSDL');
}

function uid(): ?int {
    return isset($_SESSION['user']['MaTaiKhoan']) ? (int)$_SESSION['user']['MaTaiKhoan'] : null;
}
function clampQty(int $q): int { return max(1, min(999, $q)); }
function money($n){ return number_format((float)$n, 0, ',', '.'); }

function getOrCreateOpenCartId(PDO $pdo, int $maTK): int {
    $s = $pdo->prepare("SELECT MaGioHang FROM giohang WHERE MaTaiKhoan=? AND TrangThai='DangMo' LIMIT 1");
    $s->execute([$maTK]);
    $id = $s->fetchColumn();
    if ($id) return (int)$id;

    $i = $pdo->prepare("INSERT INTO giohang (MaTaiKhoan, TrangThai) VALUES (?, 'DangMo')");
    $i->execute([$maTK]);
    return (int)$pdo->lastInsertId();
}

function getProduct(PDO $pdo, int $pid): ?array {
    $st = $pdo->prepare("SELECT MaSanPham, TenSanPham, Gia, HinhAnhChinh, SoLuong, MaKhuyenMai, TrangThai
                         FROM sanpham WHERE MaSanPham=? AND TrangThai='ConHang' LIMIT 1");
    $st->execute([$pid]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function fetchActivePromos(PDO $pdo, string $extraWhere='', array $params=[]): array {
    $now = date('Y-m-d H:i:s');
    $sql = "SELECT * FROM khuyenmai
            WHERE TrangThai='HoatDong' AND NgayBatDau<=? AND NgayKetThuc>=? $extraWhere";
    $st  = $pdo->prepare($sql);
    $st->execute(array_merge([$now,$now], $params));
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function calcDiscountAmount(float $base, array $km): float {
    $type = $km['Loai'] ?? 'PERCENT';
    if ($type === 'FREESHIP') return 0.0;
    $val  = (float)($km['GiaTri'] ?? 0);
    $max  = isset($km['GiamToiDa']) && $km['GiamToiDa'] !== null ? (float)$km['GiamToiDa'] : null;

    if ($type === 'PERCENT') {
        $val = max(0, min(100, $val));
        $g = round($base * $val / 100, 2);
        if ($max !== null) $g = min($g, $max);
        return $g;
    }
    if ($type === 'AMOUNT') {
        $g = max(0, $val);
        if ($max !== null) $g = min($g, $max);
        return $g;
    }
    return 0.0;
}

function bestUnitPrice(PDO $pdo, float $base, ?string $voucherCode, ?int $maKMsp): array {
    $isFreeShip=false; $cands=[]; $pri=['GLOBAL'=>1,'SCOPED'=>2,'VOUCHER'=>3];

    $add=function(array $km, int $p) use ($base,&$cands,&$isFreeShip){
        if (($km['Loai'] ?? '') === 'FREESHIP') {
            $isFreeShip=true;
            return;
        }
        if (!is_null($km['DonToiThieu']) && $base < (float)$km['DonToiThieu']) return;
        $g=calcDiscountAmount($base,$km);
        if ($g>0) $cands[]=['km'=>$km,'g'=>$g,'pri'=>$p];
    };

    foreach (fetchActivePromos($pdo," AND (KieuApDung='GLOBAL' OR COALESCE(ApDungToanCuaHang,0)=1)") as $km) {
        $add($km,$pri['GLOBAL']);
    }
    if ($maKMsp) {
        foreach (fetchActivePromos($pdo," AND MaKhuyenMai=?",[$maKMsp]) as $km) {
            $add($km,$pri['SCOPED']);
        }
    }
    if ($voucherCode) {
        foreach (fetchActivePromos($pdo," AND KieuApDung='VOUCHER' AND MaVoucher=?",[$voucherCode]) as $km) {
            $add($km,$pri['VOUCHER']);
        }
    }

    usort($cands,function($a,$b){
        if ($a['g']===$b['g']) return $b['pri']<=>$a['pri'];
        return $b['g']<=>$a['g'];
    });

    $discount=0.0; $apply=null;
    if ($cands){
        $discount=$cands[0]['g'];
        $apply=$cands[0]['km'];
    }
    $best = max(0, round($base - min($discount,$base), 2));
    return [
        'best_price'=>$best,
        'discount'=>$discount,
        'apply'=>$apply,
        'is_freeship'=>$isFreeShip
    ];
}

if (!isset($_SESSION['cart'])) $_SESSION['cart']=[];

$action    = $_REQUEST['action'] ?? '';
$productId = isset($_REQUEST['product_id']) ? (int)$_REQUEST['product_id'] : 0;
$qtyReq    = isset($_REQUEST['qty']) ? clampQty((int)$_REQUEST['qty']) : 1;
$redirect  = !empty($_REQUEST['redirect']) ? (string)$_REQUEST['redirect'] : 'giohang.php';

if (!isset($_SESSION['coupon_code'])) $_SESSION['coupon_code'] = '';
if (isset($_POST['apply_coupon']))  $_SESSION['coupon_code'] = trim($_POST['coupon_code'] ?? '');
if (isset($_GET['remove_coupon']))  $_SESSION['coupon_code'] = '';
$voucherCode = $_SESSION['coupon_code'] ?: null;

$uid = uid();
$cartId = null;

if ($uid !== null) {
    $cartId = getOrCreateOpenCartId($pdo, $uid);
    if (!empty($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $pid=>$q) {
            $pid=(int)$pid; $q=clampQty((int)$q);
            $sp=getProduct($pdo,$pid); if(!$sp) continue;
            $q=min($q,(int)$sp['SoLuong']);
            $chk=$pdo->prepare("SELECT MaCT, SoLuong FROM giohang_chitiet WHERE MaGioHang=? AND MaSanPham=?");
            $chk->execute([$cartId,$pid]);
            $row=$chk->fetch(PDO::FETCH_ASSOC);
            if ($row){
                $new=min((int)$row['SoLuong']+$q,(int)$sp['SoLuong']);
                $pdo->prepare("UPDATE giohang_chitiet SET SoLuong=? WHERE MaCT=?")->execute([$new,(int)$row['MaCT']]);
            } else {
                if ($q>0) {
                    $pdo->prepare("INSERT INTO giohang_chitiet (MaGioHang,MaSanPham,SoLuong,DonGia) VALUES (?,?,?,?)")
                        ->execute([$cartId,$pid,$q,(float)$sp['Gia']]);
                }
            }
        }
        $_SESSION['cart'] = [];
        header('Location: giohang.php?flash=merged');
        exit;
    }
}

if ($action==='add' && $productId>0) {
    $sp=getProduct($pdo,$productId);
    if ($sp){
        if ($uid!==null){
            $cartId=$cartId ?: getOrCreateOpenCartId($pdo,$uid);
            $s=$pdo->prepare("SELECT MaCT,SoLuong FROM giohang_chitiet WHERE MaGioHang=? AND MaSanPham=?");
            $s->execute([$cartId,$productId]);
            $r=$s->fetch(PDO::FETCH_ASSOC);
            if ($r){
                $new=min((int)$r['SoLuong']+$qtyReq,(int)$sp['SoLuong']);
                $pdo->prepare("UPDATE giohang_chitiet SET SoLuong=? WHERE MaCT=?")->execute([$new,(int)$r['MaCT']]);
            } else {
                $add=min($qtyReq,(int)$sp['SoLuong']);
                if ($add>0) {
                    $pdo->prepare("INSERT INTO giohang_chitiet (MaGioHang,MaSanPham,SoLuong,DonGia) VALUES (?,?,?,?)")
                        ->execute([$cartId,$productId,$add,(float)$sp['Gia']]);
                }
            }
        } else {
            $_SESSION['cart'][$productId] = min(
                (int)($_SESSION['cart'][$productId]??0)+$qtyReq,
                (int)$sp['SoLuong']
            );
        }
    }
    $sep = (str_contains($redirect,'?') ? '&' : '?');
    header("Location: ".$redirect.$sep."flash=added");
    exit;
}

if ($action==='update' && $_SERVER['REQUEST_METHOD']==='POST') {
    if (isset($_POST['bulk_remove']) && !empty($_POST['selected'])) {
        $selected = array_map('intval', $_POST['selected']);
        if ($uid!==null) {
            $cartId = $cartId ?: getOrCreateOpenCartId($pdo, $uid);
            $in = implode(',', array_fill(0,count($selected),'?'));
            $params = array_merge([$cartId], $selected);
            $pdo->prepare("DELETE FROM giohang_chitiet WHERE MaGioHang=? AND MaSanPham IN ($in)")
                ->execute($params);
        } else {
            foreach ($selected as $pid) unset($_SESSION['cart'][$pid]);
        }
        header('Location: giohang.php?flash=removed');
        exit;
    }
    foreach (($_POST['items'] ?? []) as $pid=>$q) {
        $pid=(int)$pid; $q=clampQty((int)$q);
        $sp=getProduct($pdo,$pid); if(!$sp) continue;
        $q=min($q,(int)$sp['SoLuong']);
        if ($uid!==null) {
            $cartId = $cartId ?: getOrCreateOpenCartId($pdo, $uid);
            $pdo->prepare("UPDATE giohang_chitiet SET SoLuong=? WHERE MaGioHang=? AND MaSanPham=?")
                ->execute([$q,$cartId,$pid]);
        } else {
            if ($q>0) $_SESSION['cart'][$pid]=$q;
        }
    }
    header('Location: giohang.php?flash=updated');
    exit;
}

if ($action==='remove' && $productId>0) {
    if ($uid!==null) {
        $cartId = $cartId ?: getOrCreateOpenCartId($pdo, $uid);
        $pdo->prepare("DELETE FROM giohang_chitiet WHERE MaGioHang=? AND MaSanPham=?")
            ->execute([$cartId,$productId]);
    } else {
        unset($_SESSION['cart'][$productId]);
    }
    header('Location: giohang.php?flash=removed');
    exit;
}

if ($action==='clear') {
    if ($uid!==null) {
        $cartId = $cartId ?: getOrCreateOpenCartId($pdo, $uid);
        $pdo->prepare("DELETE FROM giohang_chitiet WHERE MaGioHang=?")->execute([$cartId]);
    } else {
        $_SESSION['cart'] = [];
    }
    header('Location: giohang.php?flash=cleared');
    exit;
}

$items=[]; $subtotal=0; $totalDiscount=0; $isFreeShip=false;

if ($uid!==null) {
    $cartId=$cartId ?: getOrCreateOpenCartId($pdo,$uid);
    $q=$pdo->prepare("SELECT c.MaSanPham, c.SoLuong, COALESCE(c.DonGia, s.Gia) AS DonGiaBase,
                             s.TenSanPham, s.HinhAnhChinh, s.SoLuong AS TonKho, s.MaKhuyenMai
                      FROM giohang_chitiet c JOIN sanpham s ON s.MaSanPham=c.MaSanPham
                      WHERE c.MaGioHang=? ORDER BY c.MaCT DESC");
    $q->execute([$cartId]);
    while($r=$q->fetch(PDO::FETCH_ASSOC)){
        $pid=(int)$r['MaSanPham']; $qty=(int)$r['SoLuong']; $base=(float)$r['DonGiaBase'];
        $maKMsp = $r['MaKhuyenMai'] ? (int)$r['MaKhuyenMai'] : null;
        $promo = bestUnitPrice($pdo,$base,$voucherCode,$maKMsp);
        if ($promo['is_freeship']) $isFreeShip=true;
        $unit=$promo['best_price']; $line=$unit*$qty; $disc=($base-$unit)*$qty;

        $items[]=[
            'MaSanPham'=>$pid,'TenSanPham'=>$r['TenSanPham'],'HinhAnhChinh'=>$r['HinhAnhChinh'],
            'DonGiaBase'=>$base,'DonGiaKM'=>$unit,'SoLuong'=>$qty,'ThanhTien'=>$line,'GiamTien'=>$disc,'TonKho'=>(int)$r['TonKho']
        ];
        $subtotal += $line; $totalDiscount += $disc;
    }
} else {
    if (!empty($_SESSION['cart'])) {
        $ids = array_map('intval', array_keys($_SESSION['cart']));

        $ph = implode(',', array_fill(0,count($ids),'?'));
        $st=$pdo->prepare("SELECT MaSanPham,TenSanPham,Gia,HinhAnhChinh,SoLuong AS TonKho,MaKhuyenMai
                           FROM sanpham WHERE MaSanPham IN ($ph) AND TrangThai='ConHang'");
        $st->execute($ids);
        $map=[]; while($sp=$st->fetch(PDO::FETCH_ASSOC)) $map[(int)$sp['MaSanPham']]=$sp;
        foreach ($_SESSION['cart'] as $pid=>$q) {
            $pid=(int)$pid; if (!isset($map[$pid])) continue;
            $sp=$map[$pid]; $qty=clampQty((int)$q); $base=(float)$sp['Gia'];
            $maKMsp = $sp['MaKhuyenMai'] ? (int)$sp['MaKhuyenMai'] : null;
            $promo=bestUnitPrice($pdo,$base,$voucherCode,$maKMsp);
            if ($promo['is_freeship']) $isFreeShip=true;
            $unit=$promo['best_price']; $line=$unit*$qty; $disc=($base-$unit)*$qty;

            $items[]=[
                'MaSanPham'=>$pid,'TenSanPham'=>$sp['TenSanPham'],'HinhAnhChinh'=>$sp['HinhAnhChinh'],
                'DonGiaBase'=>$base,'DonGiaKM'=>$unit,'SoLuong'=>$qty,'ThanhTien'=>$line,'GiamTien'=>$disc,'TonKho'=>(int)$sp['TonKho']
            ];
            $subtotal += $line; $totalDiscount += $disc;
        }
    }
}

$shipFee = $isFreeShip ? 0.0 : 30000.0;
$grand   = $subtotal + (count($items)?$shipFee:0.0);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Giỏ hàng - DreamBag</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body{background:#f6f8fb;}
    .cart-thumb{width:76px;height:76px;object-fit:cover;border-radius:14px;}
    .qty-input{width:82px;text-align:center;}
    .cart-card{border-radius:18px; box-shadow:0 8px 24px rgba(0,0,0,.07); border:0;}
    .sticky-summary{position:sticky; top:20px;}
    .row-hover:hover{background:#fffdf6;}
    .price-old{text-decoration:line-through; color:#999; margin-right:.25rem;}
    .badge-km{background:#ffe9b0;color:#8a5a00;border:1px dashed #e7c56c;}
  </style>
</head>
<body class="d-flex flex-column min-vh-100">

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="flex-grow-1">
  <div class="container py-4">
    <div class="d-flex align-items-center justify-content-between mb-3">
      <h3 class="m-0 fw-bold">🛒 Giỏ hàng</h3>
      <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="sanpham.php"><i class="bi bi-arrow-left"></i> Tiếp tục mua</a>
        <?php if ($items): ?>
          <a class="btn btn-outline-danger btn-sm" href="giohang.php?action=clear"><i class="bi bi-trash3"></i> Xóa hết</a>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!$items): ?>
      <div class="alert alert-info">Giỏ hàng trống. Hãy thêm vài món xinh từ trang sản phẩm nhé!</div>
    <?php else: ?>
      <div class="row g-4">
        <div class="col-lg-8">
          <div class="card cart-card">
            <div class="card-body">
              <form method="post" action="giohang.php?action=update" id="cartForm">
                <div class="table-responsive">
                  <table class="table align-middle">
                    <thead>
                      <tr>
                        <th></th><th>Sản phẩm</th><th>Đơn giá</th><th width="160">Số lượng</th><th class="text-end">Thành tiền</th><th></th>
                      </tr>
                    </thead>
                    <tbody>
                    <?php foreach($items as $it):
                      $pid=(int)$it['MaSanPham']; $ten=htmlspecialchars($it['TenSanPham'],ENT_QUOTES);
                      $img=htmlspecialchars($it['HinhAnhChinh'] ?: 'noimage.jpg',ENT_QUOTES);
                      $base=(float)$it['DonGiaBase']; $km=(float)$it['DonGiaKM']; $qty=(int)$it['SoLuong'];
                      $giam=(float)$it['GiamTien']; $sub=(float)$it['ThanhTien']; $ton=(int)$it['TonKho'];
                    ?>
                      <tr class="row-hover">
                        <td><input type="checkbox" class="row-check" name="selected[]" value="<?php echo $pid;?>"></td>
                        <td>
                          <div class="d-flex align-items-center gap-3">
                            <img class="cart-thumb" src="images/<?php echo $img;?>" alt="<?php echo $ten;?>">
                            <div>
                              <div class="fw-semibold"><?php echo $ten;?></div>
                              <div class="text-muted small">Mã #<?php echo $pid;?> · Tồn: <?php echo $ton;?></div>
                              <?php if ($giam>0): ?><span class="badge badge-km rounded-pill px-2 py-1 mt-1">Khuyến mãi</span><?php endif;?>
                            </div>
                          </div>
                        </td>
                        <td>
                          <?php if ($giam>0): ?>
                            <span class="price-old"><?php echo money($base);?> đ</span>
                            <strong><?php echo money($km);?> đ</strong>
                          <?php else: ?>
                            <strong><?php echo money($base);?> đ</strong>
                          <?php endif; ?>
                        </td>
                        <td>
                          <div class="input-group input-group-sm" style="max-width:150px;">
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-minus" data-pid="<?php echo $pid;?>">−</button>
                            <input type="number" min="1" max="999" class="form-control qty-input" name="items[<?php echo $pid;?>]" value="<?php echo $qty;?>">
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-plus" data-pid="<?php echo $pid;?>">+</button>
                          </div>
                        </td>
                        <td class="text-end">
                          <?php if ($giam>0): ?><div class="small text-muted">Giảm <?php echo money($giam);?> đ</div><?php endif;?>
                          <div class="fw-semibold"><?php echo money($sub);?> đ</div>
                        </td>
                        <td class="text-end">
                          <a class="btn btn-outline-danger btn-sm" href="giohang.php?action=remove&product_id=<?php echo $pid;?>"><i class="bi bi-x-lg"></i></a>
                        </td>
                      </tr>
                    <?php endforeach;?>
                    </tbody>
                  </table>
                </div>

                <div class="d-flex justify-content-between">
                  <a class="btn btn-outline-secondary" href="sanpham.php"><i class="bi bi-arrow-left"></i> Tiếp tục mua</a>
                  <div class="d-flex gap-2">
                    <button class="btn btn-outline-danger" name="bulk_remove" value="1" type="submit" onclick="return confirm('Xóa các mục đã chọn?')">
                      <i class="bi bi-trash"></i> Xóa đã chọn
                    </button>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-arrow-repeat"></i> Cập nhật giỏ</button>
                  </div>
                </div>
              </form>
            </div>
          </div>
        </div>

        <div class="col-lg-4">
          <div class="card cart-card sticky-summary">
            <div class="card-body">
              <h5 class="mb-3">Tổng kết</h5>

              <form method="post" class="input-group input-group-sm mb-2">
                <input type="text" name="coupon_code" class="form-control" placeholder="Nhập mã giảm giá"
                       value="<?php echo htmlspecialchars($_SESSION['coupon_code'] ?? '', ENT_QUOTES); ?>">
                <button class="btn btn-outline-secondary" name="apply_coupon" value="1" type="submit">Áp dụng</button>
                <?php if (!empty($_SESSION['coupon_code'])): ?>
                  <a class="btn btn-outline-danger" href="giohang.php?remove_coupon=1">Bỏ mã</a>
                <?php endif; ?>
              </form>

              <div class="d-flex justify-content-between mb-1">
                <span>Tạm tính (sau KM)</span><strong><?php echo money($subtotal);?> đ</strong>
              </div>
              <div class="d-flex justify-content-between text-muted small mb-1">
                <span>Tiết kiệm</span><span>-<?php echo money($totalDiscount);?> đ</span>
              </div>
              <div class="d-flex justify-content-between mb-2">
                <span>Phí vận chuyển</span><strong><?php echo money($items ? $shipFee : 0);?> đ</strong>
              </div>
              <?php if ($isFreeShip): ?><div class="small text-success mb-2"><i class="bi bi-truck"></i> Miễn phí vận chuyển</div><?php endif; ?>
              <hr class="my-2">
              <div class="d-flex justify-content-between fs-5">
                <span>Tổng thanh toán</span><strong><?php echo money($grand);?> đ</strong>
              </div>
              <hr class="my-3">
              <a href="<?php echo $uid!==null ? 'thanhtoan.php' : 'dangnhap.php?redirect=giohang.php';?>" class="btn btn-success w-100">
                <i class="bi bi-credit-card-2-front"></i> Tiến hành thanh toán
              </a>
              <div class="text-muted small mt-2">(*) Giá, khuyến mãi và tồn kho được áp dụng tại thời điểm thanh toán.</div>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function(){
  const form = document.getElementById('cartForm');
  if (!form) return;
  let timer=null;
  function queueSubmit(){ clearTimeout(timer); timer=setTimeout(()=>form.submit(), 250); }
  document.querySelectorAll('.btn-minus').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      const pid=btn.dataset.pid;
      const input=document.querySelector('input[name="items['+pid+']"]');
      if(!input) return;
      let v=parseInt(input.value||'1',10);
      v=Math.max(1,v-1);
      input.value=v;
      queueSubmit();
    });
  });
  document.querySelectorAll('.btn-plus').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      const pid=btn.dataset.pid;
      const input=document.querySelector('input[name="items['+pid+']"]');
      if(!input) return;
      let v=parseInt(input.value||'1',10);
      v=Math.min(999,v+1);
      input.value=v;
      queueSubmit();
    });
  });
})();
</script>
</body>
</html>
