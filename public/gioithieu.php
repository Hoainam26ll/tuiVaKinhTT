<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/connect.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Giới Thiệu & Chính Sách - DreamBag</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        body {
            background-color: #ffffff;
        }

        .intro-img {
            max-width: 100%;
            height: auto;
            margin-bottom: 15px;
            border-radius: 8px;
            object-fit: cover;
        }

        .accordion-body p,
        .accordion-body ul {
            line-height: 1.7;
            text-align: justify;
        }

        .accordion-body ul {
            padding-left: 1.5rem;
        }

        .page-intro {
            background: linear-gradient(120deg, #f5f9ff, #ffffff);
            border-bottom: 1px solid #e9edf5;
        }

        .page-intro h2 {
            font-weight: 600;
            margin-bottom: .75rem;
        }

        .page-intro p.lead {
            color: #555;
            max-width: 780px;
            margin: 0 auto;
        }

        .badge-soft {
            background-color: #eef2ff;
            color: #3b5bdb;
            font-size: .8rem;
            padding: .35rem .6rem;
            border-radius: 999px;
        }

        .policy-note {
            font-size: 0.9rem;
            color: #6c757d;
            border-left: 3px solid #dee2e6;
            padding-left: .75rem;
            margin-top: .75rem;
        }

        .page-wrapper {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        main {
            flex: 1 0 auto;
        }

        footer {
            flex-shrink: 0;
        }
    </style>
</head>
<body class="page-wrapper">

<?php require_once __DIR__ . '/includes/header.php'; ?>

<main>
    <section class="page-intro py-5">
        <div class="container text-center">
            <span class="badge-soft mb-2 d-inline-flex align-items-center gap-1">
                <i class="bi bi-bag-check"></i> DreamBag – Kính & Túi thời trang
            </span>
            <h2>Giới thiệu DreamBag & Hệ thống mua sắm trực tuyến</h2>
            <p class="lead">
                DreamBag là thương hiệu thời trang thuộc Công ty TNHH TM & DV Kỹ Thuật Toàn Phương,
                tập trung vào các dòng <strong>kính mắt</strong> và <strong>túi xách</strong> hiện đại, phù hợp
                với phong cách người tiêu dùng Việt Nam. Website được xây dựng như một nền tảng thương mại điện tử
                giúp khách hàng mua sắm dễ dàng, an toàn và minh bạch về chính sách.
            </p>
        </div>
    </section>

    <section class="py-5" style="background-color: #f8f9fa;">
        <div class="container">

            <div class="row mb-4 align-items-center">
                <div class="col-lg-6 mb-3 mb-lg-0">
                    <img src="images/logo_ToanPhuong.jpg"
                         alt="Logo Công ty Toàn Phương"
                         class="intro-img shadow-sm">
                </div>
                <div class="col-lg-6">
                    <h3 class="mb-3">Vì sao DreamBag ra đời?</h3>
                    <p>
                        Từ nền tảng nhiều năm kinh nghiệm trong lĩnh vực cơ khí – công nghiệp, Công ty TNHH TM & DV
                        Kỹ Thuật Toàn Phương mở rộng sang thị trường kính và túi thời trang nhằm đa dạng hóa sản phẩm
                        và tiếp cận gần hơn với người tiêu dùng qua kênh bán lẻ trực tuyến.
                    </p>
                    <p>
                        Website DreamBag được xây dựng như một giải pháp thương mại điện tử hoàn chỉnh:
                        quản lý sản phẩm, giỏ hàng, đơn hàng, khuyến mãi, bảo hành – đổi trả và hỗ trợ khách hàng,
                        giúp quá trình vận hành của doanh nghiệp hiệu quả hơn và mang lại trải nghiệm mua sắm trọn vẹn
                        cho khách hàng trên toàn quốc.
                    </p>
                </div>
            </div>

            <div class="accordion" id="accordionIntro">

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading1">
                        <button class="accordion-button" type="button"
                                data-bs-toggle="collapse" data-bs-target="#congty"
                                aria-expanded="true" aria-controls="congty">
                            <i class="bi bi-building me-2"></i>1. Giới thiệu về Công ty TNHH TM & DV Kỹ Thuật Toàn Phương
                        </button>
                    </h2>
                    <div id="congty" class="accordion-collapse collapse show"
                         data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <p>
                                Công ty TNHH Thương Mại & Dịch Vụ Kỹ Thuật Toàn Phương được thành lập từ năm 2008,
                                phát triển trên nền tảng kinh nghiệm lâu năm trong ngành cơ khí và công nghiệp nặng.
                                Doanh nghiệp sở hữu hệ thống nhà xưởng với diện tích lớn, năng lực gia công – chế tạo
                                thiết bị và kết cấu thép lên tới hàng chục nghìn tấn mỗi năm, cùng đội ngũ kỹ sư và
                                công nhân lành nghề.
                            </p>
                            <p>
                                Với phương châm hoạt động
                                <strong>“An toàn – Chất lượng – Tiến độ – Hiệu quả”</strong>,
                                Toàn Phương đã trở thành đối tác tin cậy trong nhiều dự án công nghiệp trọng điểm
                                và tiếp tục mở rộng sang các lĩnh vực kinh doanh mới, trong đó có mảng kính và túi thời trang
                                thông qua thương hiệu DreamBag.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading2">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#thongtincongty"
                                aria-expanded="false" aria-controls="thongtincongty">
                            <i class="bi bi-bag me-2"></i>2. Về thương hiệu & website DreamBag
                        </button>
                    </h2>
                    <div id="thongtincongty" class="accordion-collapse collapse"
                         data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <p>
                                DreamBag là thương hiệu chuyên về <strong>kính mắt</strong> và
                                <strong>túi xách thời trang</strong>, được phát triển như bước đi chiến lược để
                                đa dạng hóa hoạt động kinh doanh của Toàn Phương trong bối cảnh thương mại điện tử
                                ngày càng phát triển tại Việt Nam.
                            </p>
                            <p>
                                Website DreamBag được thiết kế theo hướng hiện đại, tối giản và tập trung vào trải nghiệm
                                người dùng. Khách hàng có thể dễ dàng:
                            </p>
                            <ul>
                                <li>Tìm kiếm, lọc và xem chi tiết sản phẩm kính – túi theo nhiều tiêu chí.</li>
                                <li>Thêm sản phẩm vào giỏ hàng, đặt hàng và theo dõi trạng thái đơn hàng.</li>
                                <li>Sử dụng mã giảm giá, khuyến mãi theo từng chương trình cụ thể.</li>
                                <li>Gửi yêu cầu bảo hành, đổi trả và nhận hỗ trợ trực tuyến nhanh chóng.</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading3">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#loiich"
                                aria-expanded="false" aria-controls="loiich">
                            <i class="bi bi-globe me-2"></i>3. Lợi ích khi mua sắm tại DreamBag
                        </button>
                    </h2>
                    <div id="loiich" class="accordion-collapse collapse"
                         data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <ul>
                                <li><strong>Giao diện thân thiện</strong>, hoạt động tốt trên cả điện thoại và máy tính.</li>
                                <li><strong>Thông tin sản phẩm rõ ràng</strong>: hình ảnh, mô tả, giá niêm yết, khuyến mãi.</li>
                                <li><strong>Giỏ hàng & thanh toán tiện lợi</strong>, hỗ trợ nhiều phương thức thanh toán.</li>
                                <li><strong>Theo dõi đơn hàng</strong>: cập nhật trạng thái xử lý, vận chuyển, hoàn tất.</li>
                                <li><strong>Chính sách bảo hành – đổi trả minh bạch</strong>, hỗ trợ khách hàng trước và sau bán.</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading4">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#lienhe"
                                aria-expanded="false" aria-controls="lienhe">
                            <i class="bi bi-telephone me-2"></i>4. Thông tin liên hệ & hỗ trợ
                        </button>
                    </h2>
                    <div id="lienhe" class="accordion-collapse collapse"
                         data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <p>
                                <strong>Đơn vị quản lý:</strong> Công ty TNHH TM & DV Kỹ Thuật Toàn Phương<br>
                                <strong>Địa chỉ:</strong> 1/115 Đường Máng Nước, An Đồng, An Dương, Hải Phòng<br>
                                <strong>Hotline:</strong> 0989.567.499 / 02253.593.816<br>
                                <strong>Email:</strong> tptecserco.ltd@gmail.com<br>
                                <strong>Facebook:</strong> fb.com/dreambag.vn (dự kiến)<br>
                            </p>
                            <p>
                                Bộ phận chăm sóc khách hàng DreamBag luôn sẵn sàng hỗ trợ trong suốt quá trình tham khảo,
                                đặt mua, bảo hành và đổi trả sản phẩm.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading5">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#chinhsachvanchuyen"
                                aria-expanded="false" aria-controls="chinhsachvanchuyen">
                            <i class="bi bi-truck me-2"></i>5. Chính sách vận chuyển & giao hàng
                        </button>
                    </h2>
                    <div id="chinhsachvanchuyen" class="accordion-collapse collapse"
                         data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <p>
                                Để đảm bảo sản phẩm đến tay khách hàng nhanh chóng và an toàn, DreamBag áp dụng chính sách
                                vận chuyển như sau (các mốc thời gian, chi phí có thể được điều chỉnh tùy chương trình):
                            </p>
                            <ul>
                                <li>
                                    <strong>Phạm vi giao hàng:</strong> Toàn quốc thông qua các đơn vị vận chuyển đối tác.
                                </li>
                                <li>
                                    <strong>Thời gian giao hàng dự kiến:</strong>
                                    <ul>
                                        <li>Nội thành Hải Phòng: khoảng 1–2 ngày làm việc.</li>
                                        <li>Các tỉnh/thành khác: khoảng 3–7 ngày làm việc tùy khu vực.</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Phí vận chuyển:</strong>
                                    <ul>
                                        <li>Hiển thị rõ tại bước đặt hàng, tùy khu vực và đơn vị vận chuyển.</li>
                                        <li>Có thể <strong>miễn phí vận chuyển</strong> với đơn hàng đạt giá trị tối thiểu hoặc theo chương trình khuyến mãi.</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Hình thức giao hàng:</strong>
                                    <ul>
                                        <li>Giao tận nơi theo địa chỉ khách hàng cung cấp.</li>
                                        <li>Khách hàng có thể được yêu cầu kiểm tra ngoại quan gói hàng trước khi nhận.</li>
                                    </ul>
                                </li>
                            </ul>
                            <div class="policy-note">
                                <strong>Lưu ý:</strong> Thời gian giao hàng có thể thay đổi do điều kiện thời tiết,
                                lễ Tết, hoặc các yếu tố khách quan từ đơn vị vận chuyển. Trong trường hợp phát sinh chậm
                                trễ, DreamBag sẽ phối hợp với đối tác vận chuyển để hỗ trợ khách hàng tốt nhất.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading6">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#chinhsachbaohanh"
                                aria-expanded="false" aria-controls="chinhsachbaohanh">
                            <i class="bi bi-shield-check me-2"></i>6. Chính sách bảo hành sản phẩm
                        </button>
                    </h2>
                    <div id="chinhsachbaohanh" class="accordion-collapse collapse"
                         data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <p>
                                DreamBag cam kết cung cấp sản phẩm chính hãng, chất lượng tốt và áp dụng
                                chính sách bảo hành đối với các lỗi kỹ thuật, lỗi từ nhà sản xuất trong thời hạn quy định.
                                Thông tin dưới đây mang tính tham khảo và sẽ được cụ thể hóa trên từng loại sản phẩm:
                            </p>
                            <ul>
                                <li>
                                    <strong>Đối tượng áp dụng:</strong> Sản phẩm kính và túi thời trang được mua tại
                                    DreamBag, còn trong thời gian bảo hành và có đầy đủ thông tin đơn hàng/hóa đơn.
                                </li>
                                <li>
                                    <strong>Thời hạn bảo hành:</strong>
                                    <ul>
                                        <li>Kính mắt: ví dụ 6 tháng đối với lỗi kỹ thuật khung, bản lề, tròng (tùy sản phẩm).</li>
                                        <li>Túi xách: ví dụ 6–12 tháng đối với lỗi đường may, khóa kéo, phụ kiện (tùy dòng sản phẩm).</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Trường hợp được bảo hành:</strong>
                                    <ul>
                                        <li>Lỗi kỹ thuật phát sinh do nhà sản xuất.</li>
                                        <li>Lỗi chất liệu, phụ kiện (khóa, móc, dây đeo…) trong điều kiện sử dụng bình thường.</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Trường hợp không áp dụng bảo hành:</strong>
                                    <ul>
                                        <li>Sản phẩm bị hư hỏng do va đập mạnh, rơi vỡ, trầy xước do sử dụng.</li>
                                        <li>Tự ý sửa chữa, thay đổi cấu trúc sản phẩm.</li>
                                        <li>Bị ảnh hưởng bởi nhiệt độ, hóa chất, môi trường bảo quản không phù hợp.</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Quy trình bảo hành:</strong>
                                    <ul>
                                        <li>Khách hàng liên hệ với DreamBag (qua hotline hoặc mục Liên hệ) và cung cấp mã đơn hàng, hình ảnh sản phẩm.</li>
                                        <li>Nhân viên kiểm tra thông tin và hướng dẫn gửi sản phẩm về trung tâm bảo hành (nếu cần).</li>
                                        <li>Sau khi tiếp nhận, DreamBag sẽ kiểm tra và thông báo phương án xử lý
                                            (sửa chữa, thay mới hoặc từ chối nếu không đủ điều kiện bảo hành).</li>
                                    </ul>
                                </li>
                            </ul>
                            <div class="policy-note">
                                <strong>Gợi ý triển khai trong hệ thống:</strong> Các yêu cầu bảo hành được ghi nhận vào
                                module <em>Quản lý Bảo Hành</em>, có trạng thái “Yêu cầu mới”, “Đang xử lý”, “Chờ duyệt”,
                                “Đã duyệt”, “Đang bảo hành”, “Hoàn tất”, “Từ chối” để tiện theo dõi nội bộ.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading7">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#chinhsachdoitravahoantien"
                                aria-expanded="false" aria-controls="chinhsachdoitravahoantien">
                            <i class="bi bi-arrow-left-right me-2"></i>7. Chính sách đổi trả & hoàn tiền
                        </button>
                    </h2>
                    <div id="chinhsachdoitravahoantien" class="accordion-collapse collapse"
                         data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <p>
                                DreamBag hiểu rằng trải nghiệm sau bán hàng rất quan trọng, vì vậy áp dụng chính sách
                                đổi/trả minh bạch, tạo cảm giác an tâm khi mua sắm trực tuyến:
                            </p>
                            <ul>
                                <li>
                                    <strong>Thời hạn đổi/trả dự kiến:</strong> ví dụ trong vòng 7 ngày kể từ khi khách
                                    nhận hàng (đối với lỗi nhà sản xuất) hoặc 3–5 ngày đối với nhu cầu đổi mẫu,
                                    đổi size (nếu sản phẩm/CTKM cho phép).
                                </li>
                                <li>
                                    <strong>Điều kiện đổi/trả:</strong>
                                    <ul>
                                        <li>Sản phẩm còn nguyên tem, nhãn, phụ kiện đi kèm, chưa qua sử dụng với trường hợp đổi mẫu.</li>
                                        <li>Đối với hàng lỗi: có hình ảnh/video chứng minh lỗi ngay khi mở hàng.</li>
                                        <li>Có mã đơn hàng / hóa đơn mua tại DreamBag.</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Trường hợp được đổi/trả:</strong>
                                    <ul>
                                        <li>Sản phẩm lỗi kỹ thuật, giao nhầm mẫu, sai số lượng, sai màu/size so với đơn đặt.</li>
                                        <li>Sản phẩm hư hỏng trong quá trình vận chuyển (có biên bản/ảnh hiện trạng).</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Trường hợp không áp dụng đổi/trả:</strong>
                                    <ul>
                                        <li>Sản phẩm đã qua sử dụng, dính bẩn, biến dạng so với ban đầu.</li>
                                        <li>Sản phẩm thuộc danh mục hạn chế đổi trả (nếu có, sẽ ghi rõ trên trang sản phẩm).</li>
                                        <li>Hết thời hạn đổi/trả theo quy định.</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Chi phí vận chuyển khi đổi/trả:</strong>
                                    <ul>
                                        <li>Nếu lỗi từ DreamBag hoặc nhà sản xuất: DreamBag chịu phí vận chuyển hai chiều.</li>
                                        <li>Nếu khách đổi do nhu cầu cá nhân (đổi màu, mẫu…): khách hàng có thể chịu một phần hoặc toàn bộ phí vận chuyển tùy quy định từng thời điểm.</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Hình thức hoàn tiền:</strong>
                                    <ul>
                                        <li>Hoàn về tài khoản ngân hàng của khách hàng.</li>
                                        <li>Hoặc quy đổi sang mã giảm giá/voucher cho lần mua tiếp theo (nếu khách đồng ý).</li>
                                    </ul>
                                </li>
                                <li>
                                    <strong>Quy trình thực hiện:</strong>
                                    <ul>
                                        <li>Khách gửi yêu cầu qua mục Đổi/Trả hoặc Liên hệ, kèm thông tin đơn hàng và hình ảnh.</li>
                                        <li>Nhân viên kiểm tra điều kiện và cập nhật trạng thái yêu cầu trên hệ thống.</li>
                                        <li>Quản trị viên duyệt yêu cầu, sau đó tiến hành đổi hàng/hoàn tiền theo thỏa thuận.</li>
                                    </ul>
                                </li>
                            </ul>
                            <div class="policy-note">
                                <strong>Gợi ý triển khai trong hệ thống:</strong> các yêu cầu đổi/trả được quản lý
                                trong module <em>Quản lý Đổi Trả</em> với các trạng thái “Yêu cầu mới”, “Đang xử lý”,
                                “Chờ duyệt”, “Đã duyệt”, “Hoàn tất”, “Từ chối” giúp bạn theo dõi tiến trình từng case.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading8">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#huongdanmuahang"
                                aria-expanded="false" aria-controls="huongdanmuahang">
                            <i class="bi bi-cart-check me-2"></i>8. Hướng dẫn mua hàng trên DreamBag
                        </button>
                    </h2>
                    <div id="huongdanmuahang" class="accordion-collapse collapse"
                        data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <p>
                                Để đặt mua kính và túi tại DreamBag, bạn có thể thực hiện lần lượt các bước sau:
                            </p>
                            <ul>
                                <li>
                                    <strong>Bước 1: Tìm kiếm sản phẩm</strong><br>
                                    Duyệt theo danh mục, dùng bộ lọc hoặc ô tìm kiếm để tìm sản phẩm kính/túi phù hợp
                                    với nhu cầu (màu sắc, chất liệu, kiểu dáng…).
                                </li>
                                <li>
                                    <strong>Bước 2: Xem chi tiết sản phẩm</strong><br>
                                    Nhấp vào sản phẩm để xem hình ảnh, mô tả, giá bán, chương trình khuyến mãi
                                    và các thông tin liên quan.
                                </li>
                                <li>
                                    <strong>Bước 3: Thêm vào giỏ hàng</strong><br>
                                    Chọn số lượng, phân loại (nếu có) rồi nhấn nút <em>“Thêm vào giỏ”</em>.
                                    Bạn có thể tiếp tục mua sắm hoặc chuyển sang xem giỏ hàng.
                                </li>
                                <li>
                                    <strong>Bước 4: Kiểm tra giỏ hàng</strong><br>
                                    Vào trang <em>Giỏ hàng</em> để kiểm tra lại danh sách sản phẩm, số lượng, giá tiền,
                                    phí vận chuyển dự kiến và nhập mã giảm giá (nếu có).
                                </li>
                                <li>
                                    <strong>Bước 5: Nhập thông tin nhận hàng</strong><br>
                                    Điền đầy đủ họ tên, số điện thoại, địa chỉ nhận hàng, ghi chú cho đơn vị vận chuyển
                                    (nếu cần).
                                </li>
                                <li>
                                    <strong>Bước 6: Chọn phương thức thanh toán</strong><br>
                                    Chọn hình thức thanh toán phù hợp (COD, chuyển khoản, hoặc các phương thức khác
                                    nếu hệ thống hỗ trợ).
                                </li>
                                <li>
                                    <strong>Bước 7: Xác nhận đặt hàng</strong><br>
                                    Kiểm tra lại toàn bộ thông tin và nhấn <em>“Đặt hàng”</em>. Hệ thống sẽ gửi thông báo
                                    xác nhận và mã đơn hàng qua màn hình hoặc email/SMS (nếu có).
                                </li>
                                <li>
                                    <strong>Bước 8: Theo dõi trạng thái đơn hàng</strong><br>
                                    Bạn có thể tra cứu tình trạng xử lý đơn hàng trong tài khoản cá nhân
                                    hoặc liên hệ hotline để được hỗ trợ.
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading9">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#uudai"
                                aria-expanded="false" aria-controls="uudai">
                            <i class="bi bi-info-circle me-2"></i>9. Thông tin thêm & ưu đãi tại DreamBag
                        </button>
                    </h2>
                    <div id="uudai" class="accordion-collapse collapse"
                        data-bs-parent="#accordionIntro">
                        <div class="accordion-body">
                            <p>
                                DreamBag thường xuyên cập nhật mẫu kính – túi mới và triển khai các chương trình
                                khuyến mãi theo mùa, theo bộ sưu tập hoặc dành riêng cho khách hàng thân thiết.
                                Khách hàng có thể:
                            </p>
                            <ul>
                                <li>Đăng ký tài khoản để lưu lại lịch sử mua hàng và nhận ưu đãi riêng.</li>
                                <li>Theo dõi thông tin khuyến mãi trên banner trang chủ, mục “Khuyến mãi”.</li>
                                <li>Nhận tư vấn nhanh qua chatbot hoặc form liên hệ trên website.</li>
                            </ul>
                            <img src="images/khuyenmai.jpg" alt="Chương trình khuyến mãi DreamBag"
                                class="intro-img d-block mx-auto">
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const hash = window.location.hash;
    if (!hash) return;

    const collapsible = document.querySelector(hash + '.accordion-collapse') || document.querySelector(hash);
    if (!collapsible) return;

    try {
        const bsCollapse = new bootstrap.Collapse(collapsible, { toggle: true });
    } catch (e) {
    }

    const yOffset = -80;
    const y = collapsible.getBoundingClientRect().top + window.pageYOffset + yOffset;
    window.scrollTo({ top: y, behavior: 'smooth' });
});
</script>
</body>
</html>
