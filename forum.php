<?php
// forum.php - Như (feature/forum)

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
error_reporting(0);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/db.php';

/**
 * Trả về phản hồi JSON chuẩn và kết thúc thực thi.
 */
function respond_json(bool $ok, string $msg, array $extra = [], int $statusCode = 200): never
{
    http_response_code($statusCode);
    echo json_encode(array_merge([
        'ok' => $ok,
        'msg' => $msg,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Lấy mã người dùng hiện tại từ session (nếu đã đăng nhập) hoặc tham số đầu vào.
 * Hỗ trợ linh hoạt nhiều key session phổ biến trong đồ án sinh viên.
 */
function resolve_current_user_code(array $input = []): string
{
    $sessionKeys = ['seq_code', 'user_code', 'student_code', 'code'];
    foreach ($sessionKeys as $k) {
        if (!empty($_SESSION[$k]) && is_string($_SESSION[$k])) {
            return trim($_SESSION[$k]);
        }
    }

    if (!empty($_SESSION['user']) && is_array($_SESSION['user'])) {
        foreach ($sessionKeys as $k) {
            if (!empty($_SESSION['user'][$k]) && is_string($_SESSION['user'][$k])) {
                return trim($_SESSION['user'][$k]);
            }
        }
    }

    $paramKeys = ['author_code', 'user_code', 'sender_code', 'seq_code'];
    foreach ($paramKeys as $k) {
        if (!empty($input[$k]) && is_string($input[$k])) {
            return trim($input[$k]);
        }
    }

    return '';
}

/**
 * Đọc dữ liệu đầu vào từ POST (JSON hoặc form-data) hoặc GET.
 */
function read_request_data(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($_GET, $_POST, $json);
}

/**
 * Xử lý dữ liệu ảnh từ base64 data URL hoặc file upload ($_FILES['image']).
 * Trả về chuỗi image_data an toàn hoặc null nếu không có ảnh.
 */
function extract_image_data(array $input): ?string
{
    // Trường hợp upload file qua multipart/form-data
    if (!empty($_FILES['image']) && is_array($_FILES['image'])) {
        $err = $_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_OK) {
            $tmpName = $_FILES['image']['tmp_name'] ?? '';
            $size = (int) ($_FILES['image']['size'] ?? 0);
            if ($size > 3 * 1024 * 1024) {
                respond_json(false, 'Ảnh tải lên vượt quá dung lượng tối đa 3MB.', [], 400);
            }
            if (!is_uploaded_file($tmpName)) {
                respond_json(false, 'Tệp ảnh tải lên không hợp lệ.', [], 400);
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($tmpName);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/gif'  => 'gif',
                'image/webp' => 'webp',
            ];
            if (!isset($allowedMimes[$mime])) {
                respond_json(false, 'Chỉ hỗ trợ ảnh định dạng JPG, PNG, GIF hoặc WEBP.', [], 400);
            }
            $bytes = file_get_contents($tmpName);
            if ($bytes === false) {
                respond_json(false, 'Không thể đọc dữ liệu ảnh tải lên.', [], 400);
            }
            return 'data:' . $mime . ';base64,' . base64_encode($bytes);
        } elseif ($err !== UPLOAD_ERR_NO_FILE) {
            respond_json(false, 'Lỗi khi tải ảnh lên máy chủ.', [], 400);
        }
    }

    // Trường hợp gửi chuỗi ảnh (data URL hoặc URL hợp lệ)
    if (isset($input['image_data']) && is_string($input['image_data'])) {
        $img = trim($input['image_data']);
        if ($img === '') {
            return null;
        }
        if (strlen($img) > 4 * 1024 * 1024) {
            respond_json(false, 'Dữ liệu ảnh quá lớn.', [], 400);
        }
        if (preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,[A-Za-z0-9+\/=]+$/i', $img) === 1) {
            return $img;
        }
        if (filter_var($img, FILTER_VALIDATE_URL) !== false) {
            $scheme = strtolower((string) parse_url($img, PHP_URL_SCHEME));
            if (in_array($scheme, ['http', 'https'], true)) {
                return $img;
            }
        }
        respond_json(false, 'Định dạng ảnh không hợp lệ.', [], 400);
    }

    return null;
}

/**
 * Kiểm tra mã người dùng có tồn tại trong bảng users hay không.
 */
function user_exists(PDO $pdo, string $code): bool
{
    if ($code === '') {
        return false;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE seq_code = :code LIMIT 1');
    $stmt->execute([':code' => $code]);
    return (bool) $stmt->fetchColumn();
}

try {
    $pdo = get_pdo();
    if (!$pdo instanceof PDO) {
        respond_json(false, 'Không thể kết nối cơ sở dữ liệu.', [], 500);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    $input = read_request_data();
    $action = isset($input['action']) && is_string($input['action'])
        ? trim($input['action'])
        : 'list_topics';

    switch ($action) {
        // 1. Lấy danh sách chủ đề diễn đàn
        case 'list_topics': {
            $keyword = isset($input['q']) && is_string($input['q']) ? trim($input['q']) : '';
            $limit = isset($input['limit']) ? max(1, min(100, (int) $input['limit'])) : 50;
            $offset = isset($input['offset']) ? max(0, (int) $input['offset']) : 0;

            $sql = '
                SELECT
                    t.id,
                    t.author_code,
                    COALESCE(u.display_name, t.author_code) AS author_name,
                    COALESCE(u.role, "student") AS author_role,
                    t.title,
                    t.body,
                    t.image_data,
                    t.created_at,
                    (SELECT COUNT(*) FROM forum_comments c WHERE c.topic_id = t.id) AS comment_count
                FROM forum_topics t
                LEFT JOIN users u ON u.seq_code = t.author_code
            ';
            $params = [];

            if ($keyword !== '') {
                $sql .= ' WHERE t.title LIKE :kw OR t.body LIKE :kw OR t.author_code LIKE :kw ';
                $params[':kw'] = '%' . $keyword . '%';
            }

            $sql .= ' ORDER BY t.created_at DESC, t.id DESC LIMIT :limit OFFSET :offset';

            $stmt = $pdo->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $topics = $stmt->fetchAll();
            respond_json(true, 'Lấy danh sách chủ đề thành công.', [
                'topics' => $topics,
                'count' => count($topics),
            ]);
        }

        // 2. Xem chi tiết 1 chủ đề kèm danh sách bình luận
        case 'get_topic': {
            $topicId = isset($input['topic_id']) ? (int) $input['topic_id'] : (int) ($input['id'] ?? 0);
            if ($topicId <= 0) {
                respond_json(false, 'Mã chủ đề không hợp lệ.', [], 400);
            }

            $stmtTopic = $pdo->prepare('
                SELECT
                    t.id,
                    t.author_code,
                    COALESCE(u.display_name, t.author_code) AS author_name,
                    COALESCE(u.role, "student") AS author_role,
                    t.title,
                    t.body,
                    t.image_data,
                    t.created_at
                FROM forum_topics t
                LEFT JOIN users u ON u.seq_code = t.author_code
                WHERE t.id = :id
                LIMIT 1
            ');
            $stmtTopic->execute([':id' => $topicId]);
            $topic = $stmtTopic->fetch();

            if (!$topic) {
                respond_json(false, 'Không tìm thấy chủ đề.', [], 404);
            }

            $stmtComments = $pdo->prepare('
                SELECT
                    c.id,
                    c.topic_id,
                    c.author_code,
                    COALESCE(u.display_name, c.author_code) AS author_name,
                    COALESCE(u.role, "student") AS author_role,
                    c.body,
                    c.created_at
                FROM forum_comments c
                LEFT JOIN users u ON u.seq_code = c.author_code
                WHERE c.topic_id = :topic_id
                ORDER BY c.created_at ASC, c.id ASC
            ');
            $stmtComments->execute([':topic_id' => $topicId]);
            $comments = $stmtComments->fetchAll();

            respond_json(true, 'Lấy chi tiết chủ đề thành công.', [
                'topic' => $topic,
                'comments' => $comments,
            ]);
        }

        // 3. Tạo chủ đề mới (tiêu đề, nội dung, ảnh)
        case 'create_topic': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                respond_json(false, 'Phương thức yêu cầu không hợp lệ.', [], 405);
            }

            $authorCode = resolve_current_user_code($input);
            $title = isset($input['title']) && is_string($input['title']) ? trim($input['title']) : '';
            $body = isset($input['body']) && is_string($input['body']) ? trim($input['body']) : '';
            $imageData = extract_image_data($input);

            if ($authorCode === '') {
                respond_json(false, 'Vui lòng đăng nhập hoặc cung cấp mã người đăng.', [], 401);
            }
            if (!user_exists($pdo, $authorCode)) {
                respond_json(false, 'Tài khoản người đăng không tồn tại.', [], 400);
            }
            if ($title === '' || mb_strlen($title) > 255) {
                respond_json(false, 'Tiêu đề chủ đề không được để trống và tối đa 255 ký tự.', [], 400);
            }
            if ($body === '') {
                respond_json(false, 'Nội dung chủ đề không được để trống.', [], 400);
            }

            $stmt = $pdo->prepare('
                INSERT INTO forum_topics (author_code, title, body, image_data, created_at)
                VALUES (:author_code, :title, :body, :image_data, NOW())
            ');
            $stmt->execute([
                ':author_code' => $authorCode,
                ':title'       => $title,
                ':body'        => $body,
                ':image_data'  => $imageData,
            ]);

            $newId = (int) $pdo->lastInsertId();

            respond_json(true, 'Đăng chủ đề mới thành công.', [
                'topic_id' => $newId,
                'id'       => $newId,
            ], 201);
        }

        // 4. Thêm bình luận vào chủ đề
        case 'add_comment': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                respond_json(false, 'Phương thức yêu cầu không hợp lệ.', [], 405);
            }

            $authorCode = resolve_current_user_code($input);
            $topicId = isset($input['topic_id']) ? (int) $input['topic_id'] : 0;
            $body = isset($input['body']) && is_string($input['body']) ? trim($input['body']) : '';

            if ($authorCode === '') {
                respond_json(false, 'Vui lòng đăng nhập hoặc cung cấp mã người bình luận.', [], 401);
            }
            if (!user_exists($pdo, $authorCode)) {
                respond_json(false, 'Tài khoản người bình luận không tồn tại.', [], 400);
            }
            if ($topicId <= 0) {
                respond_json(false, 'Chủ đề bình luận không hợp lệ.', [], 400);
            }
            if ($body === '') {
                respond_json(false, 'Nội dung bình luận không được để trống.', [], 400);
            }

            $checkTopic = $pdo->prepare('SELECT id FROM forum_topics WHERE id = :id LIMIT 1');
            $checkTopic->execute([':id' => $topicId]);
            if (!$checkTopic->fetchColumn()) {
                respond_json(false, 'Chủ đề không tồn tại.', [], 404);
            }

            $stmt = $pdo->prepare('
                INSERT INTO forum_comments (topic_id, author_code, body, created_at)
                VALUES (:topic_id, :author_code, :body, NOW())
            ');
            $stmt->execute([
                ':topic_id'    => $topicId,
                ':author_code' => $authorCode,
                ':body'        => $body,
            ]);

            $commentId = (int) $pdo->lastInsertId();

            respond_json(true, 'Gửi bình luận thành công.', [
                'comment_id' => $commentId,
                'id'         => $commentId,
                'topic_id'   => $topicId,
            ], 201);
        }

        // 5. Lấy danh sách bình luận của một chủ đề
        case 'list_comments': {
            $topicId = isset($input['topic_id']) ? (int) $input['topic_id'] : 0;
            if ($topicId <= 0) {
                respond_json(false, 'Mã chủ đề không hợp lệ.', [], 400);
            }

            $stmt = $pdo->prepare('
                SELECT
                    c.id,
                    c.topic_id,
                    c.author_code,
                    COALESCE(u.display_name, c.author_code) AS author_name,
                    COALESCE(u.role, "student") AS author_role,
                    c.body,
                    c.created_at
                FROM forum_comments c
                LEFT JOIN users u ON u.seq_code = c.author_code
                WHERE c.topic_id = :topic_id
                ORDER BY c.created_at ASC, c.id ASC
            ');
            $stmt->execute([':topic_id' => $topicId]);
            $comments = $stmt->fetchAll();

            respond_json(true, 'Lấy danh sách bình luận thành công.', [
                'comments' => $comments,
                'count' => count($comments),
            ]);
        }

        // 6. Gửi tin nhắn riêng giữa hai người
        case 'send_message': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                respond_json(false, 'Phương thức yêu cầu không hợp lệ.', [], 405);
            }

            $senderCode = resolve_current_user_code($input);
            $receiverCode = isset($input['receiver_code']) && is_string($input['receiver_code'])
                ? trim($input['receiver_code'])
                : '';
            $body = isset($input['body']) && is_string($input['body']) ? trim($input['body']) : '';

            if ($senderCode === '') {
                respond_json(false, 'Vui lòng đăng nhập hoặc cung cấp mã người gửi.', [], 401);
            }
            if ($receiverCode === '') {
                respond_json(false, 'Vui lòng chọn người nhận tin nhắn.', [], 400);
            }
            if ($senderCode === $receiverCode) {
                respond_json(false, 'Không thể tự gửi tin nhắn cho chính mình.', [], 400);
            }
            if ($body === '') {
                respond_json(false, 'Nội dung tin nhắn không được để trống.', [], 400);
            }
            if (!user_exists($pdo, $senderCode) || !user_exists($pdo, $receiverCode)) {
                respond_json(false, 'Người gửi hoặc người nhận không tồn tại trong hệ thống.', [], 400);
            }

            $stmt = $pdo->prepare('
                INSERT INTO private_messages (sender_code, receiver_code, body, created_at)
                VALUES (:sender_code, :receiver_code, :body, NOW())
            ');
            $stmt->execute([
                ':sender_code'   => $senderCode,
                ':receiver_code' => $receiverCode,
                ':body'          => $body,
            ]);

            $msgId = (int) $pdo->lastInsertId();

            respond_json(true, 'Gửi tin nhắn thành công.', [
                'message_id' => $msgId,
                'id'         => $msgId,
            ], 201);
        }

        // 7. Lấy lịch sử chat riêng giữa hai người
        case 'get_messages': {
            $currentCode = resolve_current_user_code($input);
            $otherCode = isset($input['with_code']) && is_string($input['with_code'])
                ? trim($input['with_code'])
                : (isset($input['receiver_code']) && is_string($input['receiver_code'])
                    ? trim($input['receiver_code'])
                    : '');

            if ($currentCode === '' || $otherCode === '') {
                respond_json(false, 'Thiếu thông tin người dùng để tải cuộc trò chuyện.', [], 400);
            }

            $stmt = $pdo->prepare('
                SELECT
                    pm.id,
                    pm.sender_code,
                    COALESCE(us.display_name, pm.sender_code) AS sender_name,
                    pm.receiver_code,
                    COALESCE(ur.display_name, pm.receiver_code) AS receiver_name,
                    pm.body,
                    pm.created_at
                FROM private_messages pm
                LEFT JOIN users us ON us.seq_code = pm.sender_code
                LEFT JOIN users ur ON ur.seq_code = pm.receiver_code
                WHERE (pm.sender_code = :u1 AND pm.receiver_code = :u2)
                   OR (pm.sender_code = :u2 AND pm.receiver_code = :u1)
                ORDER BY pm.created_at ASC, pm.id ASC
            ');
            $stmt->execute([
                ':u1' => $currentCode,
                ':u2' => $otherCode,
            ]);
            $messages = $stmt->fetchAll();

            respond_json(true, 'Lấy tin nhắn thành công.', [
                'messages' => $messages,
                'count' => count($messages),
            ]);
        }

        // 8. Lấy danh sách người dùng để bắt đầu chat riêng
        case 'list_chat_users': {
            $currentCode = resolve_current_user_code($input);

            $stmt = $pdo->prepare('
                SELECT seq_code, display_name, role
                FROM users
                WHERE (:current_code = "" OR seq_code <> :current_code)
                ORDER BY display_name ASC, seq_code ASC
            ');
            $stmt->execute([':current_code' => $currentCode]);
            $users = $stmt->fetchAll();

            respond_json(true, 'Lấy danh sách người dùng thành công.', [
                'users' => $users,
                'count' => count($users),
            ]);
        }

        default:
            respond_json(false, 'Action không được hỗ trợ.', [], 400);
    }
} catch (Throwable $e) {
    respond_json(false, 'Đã xảy ra lỗi hệ thống, vui lòng thử lại sau.', [], 500);
}
