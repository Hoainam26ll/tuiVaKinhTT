<?php
session_start(); 

require_once 'vendor/autoload.php';
require_once 'connect.php'; 
use BotMan\BotMan\BotMan;
use BotMan\BotMan\BotManFactory;
use BotMan\BotMan\Drivers\DriverManager;
use GuzzleHttp\Client; 

DriverManager::loadDriver(\BotMan\Drivers\Web\WebDriver::class);
$botman = BotManFactory::create([]);


function extractSearchKeywords($text) {
    $text = mb_strtolower($text, 'UTF-8');
    $stopWords = [
        'giá', 'bao nhiêu', 'tiền', 'cái', 'con', 'shop', 'có', 'không', 
        'hàng', 'còn', 'hết', 'cho', 'tôi', 'xem', 'ảnh', 'về', 'là', 'ạ', '?', '.', 'có',
        'liệt', 'kê', 'sản', 'phẩm', 'mọi', 'tất', 'cả', 'hãy', 'mà', 'bạn', 'bán',
        'gì', 'chào', 'hello', 'hi', 'tư', 'vấn', 'địa', 'chỉ', 'ship', 'giao', 'vận', 'chuyển',
        'màu', 'chiếc', 'nào', 'và', 'với', 'mẫu', 'mô', 'tả', 'nó', 'đấy', 'kia'
    ];
    $words = preg_split('/[\s,\?\.!]+/', $text);
    $keywords = [];
    foreach ($words as $word) {
        if (!in_array($word, $stopWords) && mb_strlen($word, 'UTF-8') > 2) {
            $keywords[] = $word;
        }
    }
    return $keywords; 
}

function searchKnowledgeBase($pdo, $userMessage) {
    try {
        $text = mb_strtolower($userMessage, 'UTF-8');
        $sql = "SELECT CauTraLoi FROM chatbot_faq WHERE HieuLuc = 1 AND (";
        $keywords = explode(' ', preg_replace('/[^a-z0-9 ]/ui', '', $text));
        $conditions = []; $params = [];
        foreach ($keywords as $keyword) {
            if (mb_strlen($keyword, 'UTF-8') > 2) { 
                $conditions[] = "Tags LIKE ?";
                $params[] = '%' . $keyword . '%';
            }
        }
        $conditions[] = "CauHoi LIKE ?";
        $params[] = '%' . $text . '%';
        if (empty($conditions)) return null;
        $sql .= implode(' OR ', $conditions) . ") LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) return $result['CauTraLoi'];
    } catch (Throwable $e) {}
    return null;
}

function getOrCreateConversation($pdo) {
    if (isset($_SESSION['bot_conversation_id'])) {
        $conv_id = $_SESSION['bot_conversation_id'];
        $stmt = $pdo->prepare("SELECT TrangThai FROM chatbot_conversation WHERE MaConversation = ?");
        $stmt->execute([$conv_id]);
        $conversation = $stmt->fetch();
        if ($conversation && $conversation['TrangThai'] === 'Open') {
            return $conv_id; 
        }
    }
    $maTaiKhoan = $_SESSION['MaTaiKhoan'] ?? null; 
    $stmt = $pdo->prepare("INSERT INTO chatbot_conversation (MaTaiKhoan, TrangThai) VALUES (?, 'Open')");
    $stmt->execute([$maTaiKhoan]);
    $newConvId = $pdo->lastInsertId(); 
    $_SESSION['bot_conversation_id'] = $newConvId; 
    return $newConvId;
}

function saveMessage($pdo, $conv_id, $role, $content) {
    try {
        $stmt = $pdo->prepare("INSERT INTO chatbot_message (MaConversation, Role, NoiDung) VALUES (?, ?, ?)");
        $stmt->execute([$conv_id, $role, $content]);
    } catch (Throwable $e) {
        error_log("Lỗi khi lưu tin nhắn: " . $e->getMessage());
    }
}

$apiKey = 'AIzaSyAn5-2n9IU1SVfdWJ91jEDq07Wwy-Xucfc';

$botman->hears('liệt kê|bán gì|shop có gì|tất cả sản phẩm', function (BotMan $bot) {
    
    global $pdo, $apiKey; 
    $bot->typesAndWaits(1);
    
    $userMessage = $bot->getMessage()->getText();
    $ma_conv = getOrCreateConversation($pdo);
    saveMessage($pdo, $ma_conv, 'User', $userMessage);
    
    $history = $_SESSION['chat_history'] ?? [];
    
    try {
        $stmt = $pdo->query("SELECT TenSanPham, Gia, TrangThai FROM sanpham WHERE TrangThai = 'ConHang' ORDER BY MaSanPham DESC LIMIT 10");
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $contextData = $products ? "Dưới đây là 10 sản phẩm mới nhất: " . json_encode($products) : "Shop chưa có sản phẩm nào.";

        $systemPrompt = "Bạn là trợ lý shop DreamBag. Trả lời thân thiện, ngắn gọn. Chỉ dùng dữ liệu tham khảo để trả lời.";
        $promptUser = "Hãy liệt kê một số sản phẩm của shop cho tôi xem.";
        $fullPrompt = $systemPrompt . "\n\n" . $contextData . "\n\n" . "Câu hỏi của khách: " . $promptUser;

        $client = new Client();
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=' . $apiKey;
        
        $api_contents = $history; 
        $api_contents[] = ['role' => 'user', 'parts' => [['text' => $fullPrompt]]];

        $response = $client->post($url, [
            'json' => [
                'contents' => $api_contents, 
                'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 10000]
            ]
        ]);
        $result = json_decode($response->getBody()->getContents(), true);
        
        if (isset($result['candidates'][0]['content']['parts'][0]['text'])) {
            $aiReply = $result['candidates'][0]['content']['parts'][0]['text'];
        } else {
            $aiReply = 'Xin lỗi, tôi chưa thể xử lý yêu cầu liệt kê. (Lỗi: ' . ($result['error']['message'] ?? json_encode($result)) . ')';
        }
        
        $bot->reply($aiReply);
        saveMessage($pdo, $ma_conv, 'Bot', $aiReply);
        
        $_SESSION['chat_history'][] = ['role' => 'user', 'parts' => [['text' => $userMessage]]];
        $_SESSION['chat_history'][] = ['role' => 'model', 'parts' => [['text' => $aiReply]]];
        $_SESSION['chat_history'] = array_slice($_SESSION['chat_history'], -10);

    } catch (Throwable $e) {
        $errorMsg = 'Lỗi khi cố gắng liệt kê sản phẩm: ' . $e->getMessage();
        $bot->reply($errorMsg); 
        saveMessage($pdo, $ma_conv, 'Bot', $errorMsg);
        error_log($e->getMessage());
    }
});

$botman->fallback(function (BotMan $bot) {
    
    global $pdo, $apiKey; 
    
    $userMessage = $bot->getMessage()->getText();
    $ma_conv = getOrCreateConversation($pdo);
    saveMessage($pdo, $ma_conv, 'User', $userMessage);
    $history = $_SESSION['chat_history'] ?? [];
    
    $bot->typesAndWaits(1); 

    try {
        $productContext = ""; 
        $faqContext = "";     

        $faqAnswer = searchKnowledgeBase($pdo, $userMessage); 
        if ($faqAnswer === '[ACTION:LIST_PRODUCTS]') {
            $stmt = $pdo->query("SELECT TenSanPham, Gia, TrangThai FROM sanpham WHERE TrangThai = 'ConHang' ORDER BY MaSanPham DESC LIMIT 10");
            $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $productContext = $products ? "Dưới đây là 10 sản phẩm mới nhất: " . json_encode($products) : "Shop chưa có sản phẩm nào.";
        } else if ($faqAnswer !== null) {
            $faqContext = "Dữ liệu tham khảo (Hỏi chung): " . $faqAnswer;
        } else {
            $keywords = extractSearchKeywords($userMessage);
            if (!empty($keywords)) {
                $sql_sp = "SELECT TenSanPham, Gia, TrangThai, MauSac, MoTa FROM sanpham WHERE "; 
                $conditions_sp = []; $params_sp = [];
                foreach ($keywords as $keyword) {
                    $conditions_sp[] = "(TenSanPham LIKE ? OR MauSac LIKE ?)";
                    $params_sp[] = '%' . $keyword . '%';
                    $params_sp[] = '%' . $keyword . '%';
                }
                $sql_sp .= implode(' OR ', $conditions_sp) . " LIMIT 5";
                $stmt_sp = $pdo->prepare($sql_sp);
                $stmt_sp->execute($params_sp);
                $products = $stmt_sp->fetchAll(PDO::FETCH_ASSOC);
                if ($products) {
                    $productContext = "Dữ liệu sản phẩm tham khảo (Sản phẩm): " . json_encode($products, JSON_UNESCAPED_UNICODE);
                }
            }
        }
        
        $contextData = $faqContext . "\n" . $productContext;
        if (trim($contextData) === "" && empty($history)) {
             $contextData = "Không có thông tin bổ sung từ CSDL.";
        } else if (trim($contextData) === "") {
             $contextData = "Không tìm thấy dữ liệu CSDL nào mới cho câu hỏi này, hãy dựa vào lịch sử chat.";
        }

        $systemPrompt = "Bạn là trợ lý bán hàng của shop DreamBag. Trả lời thân thiện, ngắn gọn bằng tiếng Việt. 
                         Sử dụng dữ liệu tham khảo VÀ LỊCH SỬ CHAT (nếu có) để trả lời câu hỏi của khách.
                         Khi khách dùng từ 'nó', 'mẫu đấy', 'cái đó', hãy hiểu là họ đang nói về sản phẩm ở lượt chat ngay trước đó.";

        $fullPrompt = $systemPrompt . "\n\n" . $contextData . "\n\n" . "Câu hỏi của khách: " . $userMessage;

        $client = new Client();
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . $apiKey;
        
        $api_contents = $history;
        $api_contents[] = ['role' => 'user', 'parts' => [['text' => $fullPrompt]]];

        $response = $client->post($url, [
            'json' => [
                'contents' => $api_contents,
                'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 1024]
            ]
        ]);

        $result = json_decode($response->getBody()->getContents(), true);
        
        if (isset($result['candidates'][0]['content']['parts'][0]['text'])) {
            $aiReply = $result['candidates'][0]['content']['parts'][0]['text'];
        } else {
            $aiReply = 'Xin lỗi, tôi chưa thể xử lý câu hỏi này. (Lỗi: ' . ($result['error']['message'] ?? json_encode($result)) . ')';
        }
        
        $bot->reply($aiReply);
        saveMessage($pdo, $ma_conv, 'Bot', $aiReply);
        
        $_SESSION['chat_history'][] = ['role' => 'user', 'parts' => [['text' => $userMessage]]];
        $_SESSION['chat_history'][] = ['role' => 'model', 'parts' => [['text' => $aiReply]]];
        $_SESSION['chat_history'] = array_slice($_SESSION['chat_history'], -10);

    } catch (Throwable $e) {
        $errorMsg = 'Lỗi: ' . $e->getMessage();
        $bot->reply($errorMsg); 
        saveMessage($pdo, $ma_conv, 'Bot', $errorMsg);
        error_log($e->getMessage());
    }
});

$botman->listen();
?>
