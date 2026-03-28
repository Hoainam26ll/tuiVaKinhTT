<?php

declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_staff_or_admin($pdo);

//  XỬ LÝ POST 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. ADMIN TỰ TẠO YÊU CẦU (Thay khách)
    if ($action === 'create_admin') {
        $maDonHang = (int)$_POST['MaDonHang'];
        $maSanPham = (int)$_POST['MaSanPham']; 
        $maKhach   = (int)$_POST['MaKhachHang'];
        $loai      = $_POST['LoaiYeuCau'];
        $lyDo      = $_POST['LyDo'];
        
        $sql = "INSERT INTO yeucau_dichvu (MaDonHang, MaSanPham, MaKhachHang, LoaiYeuCau, LyDo, TrangThai) 
                VALUES (?, ?, ?, ?, ?, 'MoiTiepNhan')";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$maDonHang, $maSanPham, $maKhach, $loai, $lyDo]);
        
        header("Location: quanlyyeucau.php?msg=added"); exit;
    }

    // 2. CẬP NHẬT TRẠNG THÁI (Xử lý)
    if ($action === 'update_status') {
        $maYC      = (int)$_POST['MaYeuCau'];
        $trangThai = $_POST['TrangThai'];
        $ketQua    = $_POST['KetQuaXuLy'];
        $ghiChu    = $_POST['GhiChuKyThuat'];
        $phi       = (float)$_POST['ChiPhiPhatSinh'];
        $hoanTien  = (float)$_POST['SoTienHoanLai'];
        
        $ngayHoanThanh = ($trangThai == 'DaHoanThanh' || $trangThai == 'TuChoi') ? date('Y-m-d H:i:s') : NULL;

        $sql = "UPDATE yeucau_dichvu 
                SET TrangThai=?, KetQuaXuLy=?, GhiChuKyThuat=?, ChiPhiPhatSinh=?, SoTienHoanLai=?, NgayHoanThanh=?
                WHERE MaYeuCau=?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$trangThai, $ketQua, $ghiChu, $phi, $hoanTien, $ngayHoanThanh, $maYC]);
        
        header("Location: quanlyyeucau.php?msg=updated"); exit;
    }
}

//  LẤY DỮ LIỆU 
$loaiLoc = $_GET['loai'] ?? ''; 
$where = [];
$params = [];

if ($loaiLoc) {
    $where[] = "yc.LoaiYeuCau = ?";
    $params[] = $loaiLoc;
}

// Giả sử bảng yeucau_dichvu có cột HinhAnhMinhHoa
$sql = "SELECT yc.*, sp.TenSanPham, kh.HoVaTen, kh.SDT 
        FROM yeucau_dichvu yc
        JOIN sanpham sp ON yc.MaSanPham = sp.MaSanPham
        JOIN khachhang kh ON yc.MaKhachHang = kh.MaKhachHang";
if ($where) $sql .= " WHERE " . implode(' AND ', $where);
$sql .= " ORDER BY yc.MaYeuCau DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Quản Lý Yêu Cầu Dịch Vụ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        body{background:#f8f9fa; display:flex;}
        .noi-dung {flex:1; padding: 20px;}
        /* Style cho ảnh thumbnail trong bảng */
        .thumb-img {
            width: 60px; height: 60px; 
            object-fit: cover; 
            border-radius: 6px; 
            border: 1px solid #dee2e6;
            transition: transform 0.2s;
        }
        .thumb-img:hover { transform: scale(1.5); z-index: 10; cursor: zoom-in; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="noi-dung">
        <h3 class="mb-4">🛎️ Trung Tâm Xử Lý Yêu Cầu</h3>

        <div class="d-flex justify-content-between mb-3">
            <div class="btn-group">
                <a href="quanlyyeucau.php" class="btn btn-outline-dark <?= $loaiLoc==''?'active':''?>">Tất cả</a>
                <a href="quanlyyeucau.php?loai=BaoHanh" class="btn btn-outline-warning <?= $loaiLoc=='BaoHanh'?'active':''?>">Bảo Hành</a>
                <a href="quanlyyeucau.php?loai=DoiHang" class="btn btn-outline-info <?= $loaiLoc=='DoiHang'?'active':''?>">Đổi Hàng</a>
                <a href="quanlyyeucau.php?loai=TraHang" class="btn btn-outline-danger <?= $loaiLoc=='TraHang'?'active':''?>">Trả Hàng</a>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalAddAdmin">
                <i class="fa-solid fa-plus"></i> Tạo yêu cầu mới
            </button>
        </div>

        <div class="card shadow-sm">
            <div class="card-body p-0">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>#ID</th>
                            <th>Ảnh lỗi</th> <th>Loại</th>
                            <th>Khách / Sản Phẩm</th>
                            <th>Lý Do</th>
                            <th>Trạng Thái</th>
                            <th>Xử Lý</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= $r['MaYeuCau'] ?></td>
                            
                            <td>
                                <?php if (!empty($r['HinhAnhMinhHoa'])): ?>
                                    <a href="../uploads/yeucau/<?= htmlspecialchars($r['HinhAnhMinhHoa']) ?>" target="_blank">
                                        <img src="../uploads/yeucau/<?= htmlspecialchars($r['HinhAnhMinhHoa']) ?>" class="thumb-img" alt="Ảnh lỗi">
                                    </a>
                                <?php else: ?>
                                    <span class="badge bg-light text-secondary border">No Image</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php 
                                $badges = ['BaoHanh'=>'warning', 'DoiHang'=>'info', 'TraHang'=>'danger'];
                                $txt = ['BaoHanh'=>'Bảo Hành', 'DoiHang'=>'Đổi Hàng', 'TraHang'=>'Trả Hàng'];
                                ?>
                                <span class="badge bg-<?= $badges[$r['LoaiYeuCau']] ?>"><?= $txt[$r['LoaiYeuCau']] ?></span>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($r['HoVaTen']) ?></strong> <small>(<?= $r['SDT'] ?>)</small><br>
                                <small class="text-muted"><?= htmlspecialchars($r['TenSanPham']) ?> (Đơn #<?= $r['MaDonHang'] ?>)</small>
                            </td>
                            <td style="max-width: 200px;" class="text-truncate" title="<?= htmlspecialchars($r['LyDo']) ?>">
                                <?= htmlspecialchars($r['LyDo']) ?>
                            </td>
                            <td>
                                <?php if($r['TrangThai']=='MoiTiepNhan'): ?>
                                    <span class="badge bg-primary">Mới tiếp nhận</span>
                                <?php elseif($r['TrangThai']=='DangXuLy'): ?>
                                    <span class="badge bg-warning text-dark">Đang xử lý</span>
                                <?php elseif($r['TrangThai']=='DaHoanThanh'): ?>
                                    <span class="badge bg-success">Hoàn thành</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Từ chối</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-success" onclick='openProcess(<?= json_encode($r) ?>)'>
                                    <i class="fa-solid fa-pen-to-square"></i> Xử lý
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalProcess" tabindex="-1">
        <div class="modal-dialog modal-lg"> <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="MaYeuCau" id="p_MaYeuCau">
                    <div class="modal-header">
                        <h5 class="modal-title">Cập nhật tiến độ xử lý</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-5 border-end text-center">
                                <label class="fw-bold mb-2">Hình ảnh khách gửi:</label>
                                <div class="bg-light p-2 rounded border" style="min-height: 200px; display: flex; align-items: center; justify-content: center;">
                                    <img id="p_HinhAnh_Preview" src="" class="img-fluid rounded shadow-sm" style="max-height: 300px; display: none;">
                                    <span id="p_HinhAnh_None" class="text-muted fst-italic">Khách hàng không gửi kèm ảnh minh họa.</span>
                                </div>
                                <div class="mt-2">
                                    <a id="p_LinkAnhGoc" href="#" target="_blank" class="btn btn-sm btn-outline-secondary" style="display: none;">
                                        <i class="fa-solid fa-expand"></i> Xem ảnh gốc
                                    </a>
                                </div>
                            </div>

                            <div class="col-md-7">
                                <div class="mb-3">
                                    <label class="fw-bold">Trạng thái hiện tại</label>
                                    <select name="TrangThai" id="p_TrangThai" class="form-select">
                                        <option value="MoiTiepNhan">Mới tiếp nhận</option>
                                        <option value="DangXuLy">Đang xử lý (Đang sửa/Chờ kho)</option>
                                        <option value="DaHoanThanh">Đã hoàn thành</option>
                                        <option value="TuChoi">Từ chối</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="fw-bold">Kết quả xử lý</label>
                                    <select name="KetQuaXuLy" id="p_KetQuaXuLy" class="form-select">
                                        <option value="">-- Chưa có kết quả --</option>
                                        <option value="SuaChuaXong">Sửa chữa xong (Bảo hành)</option>
                                        <option value="DoiMoi">Đổi mới sản phẩm (Đổi hàng)</option>
                                        <option value="HoanTien">Hoàn tiền (Trả hàng)</option>
                                        <option value="KhongLoi">Sản phẩm không lỗi</option>
                                    </select>
                                </div>
                                <div class="row">
                                    <div class="col-6 mb-3">
                                        <label class="fw-bold">Phí phát sinh (VNĐ)</label>
                                        <input type="number" name="ChiPhiPhatSinh" id="p_ChiPhi" class="form-control" value="0">
                                    </div>
                                    <div class="col-6 mb-3">
                                        <label class="fw-bold">Hoàn tiền lại (VNĐ)</label>
                                        <input type="number" name="SoTienHoanLai" id="p_HoanTien" class="form-control" value="0">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="fw-bold">Ghi chú kỹ thuật / Admin</label>
                                    <textarea name="GhiChuKyThuat" id="p_GhiChu" class="form-control" rows="3" placeholder="Nhập ghi chú nội bộ..."></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary">Lưu cập nhật</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalAddAdmin" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="action" value="create_admin">
                    <div class="modal-header"><h5 class="modal-title">Tạo yêu cầu (Thay khách)</h5></div>
                    <div class="modal-body">
                        <div class="alert alert-info fs-6">
                             Vui lòng nhập chính xác Mã đơn hàng và ID Sản phẩm từ trang <a href="quanlydonhang.php">Đơn hàng</a>.
                        </div>
                        <div class="row g-2">
                            <div class="col-4">
                                <label>Mã Đơn Hàng</label>
                                <input type="number" name="MaDonHang" class="form-control" required>
                            </div>
                            <div class="col-4">
                                <label>ID Sản Phẩm</label>
                                <input type="number" name="MaSanPham" class="form-control" required>
                            </div>
                            <div class="col-4">
                                <label>ID Khách Hàng</label>
                                <input type="number" name="MaKhachHang" class="form-control" required>
                            </div>
                        </div>
                        <div class="mt-3">
                            <label>Loại yêu cầu</label>
                            <select name="LoaiYeuCau" class="form-select">
                                <option value="BaoHanh">Bảo Hành</option>
                                <option value="DoiHang">Đổi Hàng</option>
                                <option value="TraHang">Trả Hàng</option>
                            </select>
                        </div>
                        <div class="mt-3">
                            <label>Lý do / Mô tả lỗi</label>
                            <textarea name="LyDo" class="form-control" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary">Tạo ngay</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function openProcess(data) {
            const m = new bootstrap.Modal(document.getElementById('modalProcess'));
            
            // Fill dữ liệu cũ
            document.getElementById('p_MaYeuCau').value = data.MaYeuCau;
            document.getElementById('p_TrangThai').value = data.TrangThai;
            document.getElementById('p_KetQuaXuLy').value = data.KetQuaXuLy || '';
            document.getElementById('p_ChiPhi').value = data.ChiPhiPhatSinh;
            document.getElementById('p_HoanTien').value = data.SoTienHoanLai;
            document.getElementById('p_GhiChu').value = data.GhiChuKyThuat || '';

            // [MỚI] Xử lý hiển thị ảnh trong Modal
            const imgPreview = document.getElementById('p_HinhAnh_Preview');
            const imgNone = document.getElementById('p_HinhAnh_None');
            const linkGoc = document.getElementById('p_LinkAnhGoc');

            if (data.HinhAnhMinhHoa && data.HinhAnhMinhHoa.trim() !== '') {
                // Đường dẫn ảnh (Lưu ý đường dẫn ../uploads/yeucau/)
                const imagePath = '../uploads/yeucau/' + data.HinhAnhMinhHoa;
                
                imgPreview.src = imagePath;
                imgPreview.style.display = 'block';
                
                linkGoc.href = imagePath;
                linkGoc.style.display = 'inline-block';
                
                imgNone.style.display = 'none';
            } else {
                imgPreview.style.display = 'none';
                linkGoc.style.display = 'none';
                imgNone.style.display = 'inline';
            }

            m.show();
        }
    </script>
</body>
</html>