<?php
/**  Bắt lỗi PDO (dịch TV) + Trang lỗi tự quay về trang trước (15s) */
declare(strict_types=1);

/*  Session guard (để đọc quyền hiển thị debug)  */
if (session_status() === PHP_SESSION_NONE) {
    // KHÔNG in ra gì trước khi header, tránh headers already sent
    session_start();
}
/*  Hàm hỗ trợ  */
if (!function_exists('h')) {
    function h(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('_extract_key_from_msg')) {
    function _extract_key_from_msg(string $m): ?string {
        // MySQL/MariaDB có thể trả: "for key 'UNIQUE_Email'", "for key `fk_something`", ...
        if (preg_match("/for key [`']([^`']+)[`']/i", $m, $x)) return $x[1];
        if (preg_match('/key\s+[`"]?([\w\-]+)[`"]?/i', $m, $x)) return $x[1];
        return null;
    }
}

if (!function_exists('_extract_field_from_msg')) {
    function _extract_field_from_msg(string $m): ?string {
        // "for column 'Ten'" hoặc "Column 'Ten' cannot be null" hoặc "Data too long for column 'Ten'"
        if (preg_match("/for column [`']([^`']+)[`']/i", $m, $x)) return $x[1];
        if (preg_match("/Column [`']([^`']+)[`'] cannot be null/i", $m, $x)) return $x[1];
        if (preg_match("/Data too long for column [`']([^`']+)[`']/i", $m, $x)) return $x[1];
        return null;
    }
}

/*  Chuẩn hoá thông tin lỗi thành TV  */
if (!function_exists('_sql_error_info')) {
    function _sql_error_info(PDOException $e, ?string $context = null): array {
        $rawMsg     = $e->getMessage();
        $errInfo    = $e->errorInfo ?? [null, null, null];
        $driverCode = (int)($errInfo[1] ?? 0);     // mã lỗi MySQL/MariaDB
        $sqlState   = (string)($errInfo[0] ?? $e->getCode());

        $keyGuess   = _extract_key_from_msg($rawMsg);
        $fieldGuess = _extract_field_from_msg($rawMsg);

        $title = 'Lỗi cơ sở dữ liệu';
        $msgVN = 'Đã xảy ra lỗi khi xử lý. Vui lòng kiểm tra lại thông tin.';
        $http  = 400;

        switch ($driverCode) {
            case 1062: // Duplicate entry for key
                $title = 'Trùng dữ liệu';
                $msgVN = 'Giá trị đã tồn tại'
                       . ($keyGuess ? ' cho khóa/trường <b>' . h($keyGuess) . '</b>' : '')
                       . '. Vui lòng nhập giá trị khác.';
                $http  = 409; // Conflict
                break;

            case 1048: // Column cannot be null
                $title = 'Thiếu dữ liệu';
                $msgVN = $fieldGuess
                    ? 'Trường <b>' . h($fieldGuess) . '</b> không được để trống.'
                    : 'Có trường bắt buộc bị bỏ trống. Vui lòng nhập đầy đủ.';
                $http  = 422; // Unprocessable Entity
                break;

            case 1451: // Cannot delete/update parent row: a foreign key constraint fails
                $title = 'Ràng buộc dữ liệu';
                $msgVN = 'Không thể xóa/cập nhật vì bản ghi đang được tham chiếu ở nơi khác.';
                $http  = 409;
                break;

            case 1452: // Cannot add or update a child row: a foreign key constraint fails
                $title = 'Khóa ngoại không hợp lệ';
                $msgVN = 'Giá trị bạn chọn/nhập không tồn tại trong bảng liên quan. Vui lòng chọn lại.';
                $http  = 422;
                break;

            case 1406: // Data too long for column
                $title = 'Vượt độ dài cho phép';
                $msgVN = $fieldGuess
                    ? 'Nội dung ở trường <b>' . h($fieldGuess) . '</b> quá dài.'
                    : 'Một trường dữ liệu vượt quá giới hạn cho phép.';
                $http  = 422;
                break;

            case 1292: // Incorrect datetime/number value
                $title = 'Sai định dạng';
                $msgVN = 'Định dạng ngày giờ hoặc số không hợp lệ. Vui lòng kiểm tra lại.';
                $http  = 422;
                break;

            case 3819: // CHECK constraint violated
                $title = 'Vi phạm quy tắc';
                $msgVN = 'Giá trị nhập vào không đạt yêu cầu của ràng buộc kiểm tra. Vui lòng nhập lại.';
                $http  = 422;
                break;

            default:
                // Nếu TRIGGER/PROC dùng SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='...'
                if ($sqlState === '45000') {
                    $title = 'Lỗi nghiệp vụ';
                    // Thường raw message là "SQLSTATE[45000]: xxx: MESSAGE"
                    $msgVN = h($rawMsg);
                    $http  = 400;
                } else {
                    $title = 'Lỗi cơ sở dữ liệu';
                    $msgVN = h($rawMsg);
                    $http  = 500;
                }
                break;
        }

        return [
            'title'      => $title,
            'message'    => $msgVN,
            'http'       => $http,
            'sqlstate'   => $sqlState,
            'driverCode' => $driverCode,
            'raw'        => $rawMsg,
            'context'    => $context,
        ];
    }
}

/*  Trang lỗi: tự quay về TRANG TRƯỚC sau N giây  */
if (!function_exists('sql_error_page')) {
    function sql_error_page(PDOException $e, ?string $context = null, ?string $backUrl = null, int $seconds = 15): void {
        $info = _sql_error_info($e, $context);

        if (!headers_sent()) {
            http_response_code((int)$info['http']);
        }

        // nơi quay lại: ưu tiên $backUrl → HTTP_REFERER → dùng JS history.back()
        $ref   = $backUrl ?: ($_SERVER['HTTP_REFERER'] ?? '');
        $title = h($info['title']);
        $msg   = $info['message']; // đã có thể chứa <b> an toàn

        echo '<!DOCTYPE html><html lang="vi"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>' . $title . '</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#f8f9fa}.card{margin-top:6vh;box-shadow:0 10px 25px rgba(0,0,0,.06)}</style>
</head><body>
<div class="container">
  <div class="row justify-content-center">
    <div class="col-lg-8">
      <div class="card border-danger">
        <div class="card-body">
          <h4 class="card-title text-danger mb-2">' . $title . '</h4>';

        if (!empty($info['context'])) {
            echo '<div><b>Thao tác:</b> ' . h((string)$info['context']) . '</div>';
        }

        echo '<div class="mt-2">' . $msg . '</div>';

        // Debug cho Admin
        if (!empty($_SESSION['user']['PhanQuyen']) && $_SESSION['user']['PhanQuyen'] === 'QuanTriVien') {
            echo '<details class="mt-3"><summary>Chi tiết kỹ thuật</summary>
<pre class="mb-0 small">SQLSTATE: ' . h((string)$info['sqlstate']) . "\n"
            . 'CODE: ' . h((string)$info['driverCode']) . "\n"
            . 'MSG: ' . h($info['raw']) . '</pre></details>';
        }

        echo '<hr class="my-3">
          <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-danger" id="btnBackNow">&#8592; Quay lại ngay</button>';

        if ($ref !== '') {
            echo '<a class="btn btn-primary" href="' . h($ref) . '">Thử lại</a>';
        }

        echo '  <span class="text-muted ms-auto">Tự động quay lại sau <b id="count">' . (int)$seconds . '</b>s</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  var s = ' . (int)$seconds . ';
  var el = document.getElementById("count");
  var btn = document.getElementById("btnBackNow");
  function goBack(){
    try {
      if (document.referrer) { history.back(); return; }
      ' . ($ref !== '' ? ('window.location.href = ' . json_encode($ref) . ';') : '') . '
    } catch(e) {
      ' . ($ref !== '' ? ('window.location.href = ' . json_encode($ref) . ';') : '') . '
    }
  }
  if (btn) btn.addEventListener("click", goBack);
  var t = setInterval(function(){
    if (s>0) { s--; if (el) el.textContent = s; }
    if (s===0) { clearInterval(t); goBack(); }
  }, 1000);
})();
</script>
</body></html>';

        exit; // Trang riêng -> kết thúc request
    }
}

/*  Wrapper: execute -> nếu lỗi thì sang TRANG LỖI  */
if (!function_exists('pdo_execute_or_errorpage')) {
    function pdo_execute_or_errorpage(PDOStatement $stmt, array $params = [], ?string $context = null, ?string $backUrl = null, int $seconds = 15): bool {
        try {
            return $stmt->execute($params);
        } catch (PDOException $e) {
            sql_error_page($e, $context, $backUrl, $seconds);
            return false; // không tới đây, nhưng để cho đủ kiểu trả về
        }
    }
}

/*  (Tuỳ chọn) Handler toàn cục: mọi PDOException -> TRANG LỖI  */
if (!function_exists('enable_pdo_global_handler_page')) {
    function enable_pdo_global_handler_page(?string $backUrl = null, int $seconds = 15): void {
        set_exception_handler(function($ex) use ($backUrl, $seconds) {
            if ($ex instanceof PDOException) {
                sql_error_page($ex, 'Hệ thống', $backUrl, $seconds);
            } else {
                if (!headers_sent()) http_response_code(500);
                echo '<!DOCTYPE html><meta charset="utf-8"><div class="container py-5"><div class="alert alert-danger">Lỗi hệ thống khác: '
                    . h($ex->getMessage()) . '</div></div>';
                exit;
            }
        });
    }
}

/*  Alias cũ (back-compat)  */
if (!function_exists('enable_pdo_global_handler')) {
    // Nếu connect.php đang gọi enable_pdo_global_handler(); sẽ dùng handler trang lỗi này
    function enable_pdo_global_handler(?string $backUrl = null, int $seconds = 15): void {
        enable_pdo_global_handler_page($backUrl, $seconds);
    }
}
