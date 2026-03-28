<?php
// includes/footer.php
declare(strict_types=1);

// --- PHẦN 1: CODE LẤY LỊCH SỬ CHAT (GIỮ NGUYÊN) ---
$current_convo_id = $_SESSION['bot_conversation_id'] ?? null;
$message_history_json = "[]"; 

if ($current_convo_id && isset($pdo)) {
    try {
        $stmt = $pdo->prepare(
            "SELECT * FROM (
                SELECT Role, NoiDung, ThoiGian FROM chatbot_message 
                 WHERE MaConversation = ? 
                 ORDER BY ThoiGian DESC 
                 LIMIT 10
            ) AS sub
             ORDER BY ThoiGian ASC"
        );
        $stmt->execute([$current_convo_id]);
        $messages_from_db = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $botman_history = [];
        foreach ($messages_from_db as $msg) {
            $type = ($msg['Role'] === 'User') ? 'human' : 'bot';
            $botman_history[] = [
                'type' => $type,
                'text' => $msg['NoiDung']
            ];
        }
        $message_history_json = json_encode($botman_history, JSON_UNESCAPED_UNICODE);

    } catch (Throwable $e) {
        $message_history_json = "[]";
    }
}
?>

<style>
    .footer-heading {
        font-weight: 700;
        text-transform: uppercase;
        font-size: 0.95rem;
        letter-spacing: 0.5px;
        margin-bottom: 1.2rem;
        position: relative;
        padding-bottom: 10px;
    }
    .footer-heading::after {
        content: '';
        position: absolute;
        left: 0;
        bottom: 0;
        width: 40px;
        height: 2px;
        background-color: #0dcaf0; /* Màu điểm nhấn (Cyan) */
    }
    .footer-link {
        color: #adb5bd; /* Màu xám nhạt */
        text-decoration: none;
        transition: all 0.3s ease;
        display: inline-block;
    }
    .footer-link:hover {
        color: #ffffff;
        transform: translateX(5px); /* Hiệu ứng đẩy nhẹ sang phải */
    }
    .footer-contact-item {
        color: #adb5bd;
        margin-bottom: 0.8rem;
        display: flex;
        align-items: flex-start;
    }
    .footer-contact-item i {
        margin-right: 10px;
        color: #0dcaf0;
        margin-top: 3px;
    }
    .social-btn {
        transition: transform 0.2s;
    }
    .social-btn:hover {
        transform: translateY(-3px);
    }
</style>

<footer class="bg-dark text-white pt-5 mt-5 border-top border-secondary">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4 col-md-6">
                <h5 class="footer-heading">Về DreamBag</h5>
                <p class="text-secondary small text-justify" style="line-height: 1.6;">
                    DreamBag là thương hiệu thời trang trực thuộc <strong>Công ty TNHH TM & DV Kỹ Thuật Toàn Phương</strong>. Chúng tôi tự hào mang đến những bộ sưu tập túi xách và kính mắt thời thượng, kết hợp hoàn hảo giữa phong cách hiện đại và chất lượng cao cấp.
                </p>
                <div class="mt-4">
                    <img src="images/logo_ToanPhuong.jpg" alt="DreamBag Logo" style="height: 50px; opacity: 0.8; filter: grayscale(100%);" class="me-2">
                </div>
            </div>

            <div class="col-lg-4 col-md-6">
                <h5 class="footer-heading">Hỗ trợ khách hàng</h5>
                <ul class="list-unstyled">
                    <li class="mb-2"><a href="gioithieu.php#huongdanmuahang" class="footer-link"><i class="bi bi-chevron-right small me-1"></i> Hướng dẫn mua hàng</a></li>
                    <li class="mb-2"><a href="gioithieu.php#chinhsachdoitravahoantien" class="footer-link"><i class="bi bi-chevron-right small me-1"></i> Chính sách đổi trả</a></li>
                    <li class="mb-2"><a href="gioithieu.php#chinhsachbaohanh" class="footer-link"><i class="bi bi-chevron-right small me-1"></i> Chính sách bảo hành</a></li>
                    <li class="mb-2"><a href="lienhe.php" class="footer-link"><i class="bi bi-chevron-right small me-1"></i> Liên hệ & Góp ý</a></li>
                    <li class="mb-2"><a href="tintucvakhuyenmai.php" class="footer-link"><i class="bi bi-chevron-right small me-1"></i> Tin tức khuyến mãi</a></li>
                </ul>
            </div>

            <div class="col-lg-4 col-md-12">
                <h5 class="footer-heading">Liên hệ với chúng tôi</h5>
                <div class="footer-contact-item">
                    <i class="bi bi-geo-alt-fill"></i>
                    <span>1/115 Đường Máng Nước, An Dương, Hải Phòng</span>
                </div>
                <div class="footer-contact-item">
                    <i class="bi bi-telephone-fill"></i>
                    <span>0989.567.499 / 02253.593.816</span>
                </div>
                <div class="footer-contact-item">
                    <i class="bi bi-envelope-fill"></i>
                    <span>tptecserco.ltd@gmail.com</span>
                </div>
                
                <div class="mt-4">
                    <a href="https://facebook.com/dreambag.vn" target="_blank" class="btn btn-outline-light btn-sm social-btn">
                        <i class="bi bi-facebook me-1"></i> Fanpage DreamBag
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="text-center py-3 mt-4" style="background-color: rgba(0,0,0,0.2);">
        <div class="container">
            <p class="mb-0 small text-secondary">
                &copy; <?php echo date("Y"); ?> <strong>DreamBag</strong> - Công Ty TNHH TM & DV Kỹ Thuật Toàn Phương. 
                <span class="d-none d-sm-inline">| Thiết kế bởi FWA.</span>
            </p>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    var botmanWidget = {
        // ĐƯỜNG DẪN QUAN TRỌNG: Trỏ về chính thư mục tuiVaKinhTT
        frameEndpoint: '/tuiVaKinhTT/chat.html', 
        chatServer: '/tuiVaKinhTT/botman.php', 
        
        title: 'Trợ lý ảo DreamBag',
        introMessage: 'Chào bạn! DreamBag có thể giúp gì cho bạn về túi xách và kính mắt hôm nay?',
        placeholderText: 'Nhập tin nhắn của bạn...',
        mainColor: '#408591',
        bubbleBackground: '#408591',
        aboutText: 'Powered by DreamBag',
        bubbleAvatarUrl: '', // Có thể thêm link icon robot nếu muốn
        
        // Dòng này giúp hiển thị lại lịch sử chat từ PHP
        messageHistory: <?php echo $message_history_json; ?>
    };
</script>
<script src='https://cdn.jsdelivr.net/npm/botman-web-widget@0/build/js/widget.js'></script>