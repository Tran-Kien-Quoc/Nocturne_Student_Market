<?php // auth.php - Vũ Nguyễn Thiên Lâm (feature/auth)

declare(strict_types=1);

// Tắt hiển thị lỗi PHP ra màn hình để tránh lộ thông tin hệ thống
ini_set('display_errors', '0');
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db.php';

// Khởi tạo session an toàn
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Trả về phản hồi JSON chuẩn và kết thúc chương trình.
 */
function json_response(bool $ok, string $msg, array $extra = []): never
{
    echo json_encode(
        array_merge(['ok' => $ok, 'msg' => $msg], $extra),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

/**
 * Lấy dữ liệu đầu vào từ $_POST hoặc JSON body.
 */
function get_request_data(): array
{
    if (!empty($_POST)) {
        return $_POST;
    }

    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return [];
}

/**
 * Tạo hoặc lấy CSRF token hiện tại trong session.
 */
function get_csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Kiểm tra tính hợp lệ của CSRF token từ request.
 */
function verify_csrf_token(array $data): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $requestToken = $data['csrf_token']
        ?? $_POST['csrf_token']
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? '';

    if (!is_string($sessionToken) || $sessionToken === '' || !is_string($requestToken) || $requestToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $requestToken);
}

/**
 * Sinh mã sinh viên 3 chữ số chưa tồn tại trong bảng users.
 */
function generate_unique_seq_code(PDO $pdo): string
{
    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE seq_code = :seq_code LIMIT 1');

    for ($i = 0; $i < 50; $i++) {
        $candidate = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
        $stmt->execute([':seq_code' => $candidate]);
        if ($stmt->fetchColumn() === false) {
            return $candidate;
        }
    }

    throw new RuntimeException('Không thể tạo mã sinh viên mới.');
}

try {
    $data = get_request_data();
    $action = trim((string) ($_GET['action'] ?? $data['action'] ?? ''));

    switch ($action) {
        // Lấy CSRF token để frontend gửi kèm trong các yêu cầu thay đổi dữ liệu
        case 'csrf':
            $token = get_csrf_token();
            json_response(true, 'Lấy CSRF token thành công.', [
                'csrf_token' => $token,
            ]);

        // Đăng ký tài khoản sinh viên mới
        case 'register':
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                json_response(false, 'Phương thức không hợp lệ. Vui lòng dùng POST.');
            }

            if (!verify_csrf_token($data)) {
                json_response(false, 'Phiên làm việc không hợp lệ hoặc đã hết hạn (CSRF).');
            }

            $email = trim((string) ($data['email'] ?? ''));
            // index.html gửi trường 'name', hỗ trợ thêm 'display_name' nếu gọi trực tiếp
            $displayName = trim((string) ($data['name'] ?? $data['display_name'] ?? ''));
            $password = (string) ($data['password'] ?? '');
            $seqCodeInput = trim((string) ($data['seq_code'] ?? ''));

            if ($displayName === '' || mb_strlen($displayName) < 2 || mb_strlen($displayName) > 100) {
                json_response(false, 'Họ và tên phải từ 2 đến 100 ký tự.');
            }

            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                json_response(false, 'Email không hợp lệ.');
            }

            if (strlen($password) < 6) {
                json_response(false, 'Mật khẩu phải có ít nhất 6 ký tự.');
            }

            $pdo = get_pdo();

            // Kiểm tra mã sinh viên 3 chữ số (nếu có nhập) hoặc tự sinh 3 chữ số
            if ($seqCodeInput !== '') {
                if (!preg_match('/^\d{3}$/', $seqCodeInput)) {
                    json_response(false, 'Mã sinh viên phải gồm đúng 3 chữ số (ví dụ: 001).');
                }
                $seqCode = $seqCodeInput;
            } else {
                $seqCode = generate_unique_seq_code($pdo);
            }

            // Kiểm tra trùng email hoặc mã sinh viên
            $checkStmt = $pdo->prepare(
                'SELECT email, seq_code FROM users WHERE email = :email OR seq_code = :seq_code LIMIT 1'
            );
            $checkStmt->execute([
                ':email' => $email,
                ':seq_code' => $seqCode,
            ]);
            $existing = $checkStmt->fetch();

            if ($existing !== false) {
                if (($existing['email'] ?? '') === $email) {
                    json_response(false, 'Email này đã được đăng ký.');
                }
                json_response(false, 'Mã sinh viên này đã tồn tại.');
            }

            // Băm mật khẩu bằng password_hash và gán quyền mặc định là student
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $role = 'student';

            $insertStmt = $pdo->prepare(
                'INSERT INTO users (seq_code, email, display_name, password_hash, role)
                 VALUES (:seq_code, :email, :display_name, :password_hash, :role)'
            );
            $insertStmt->execute([
                ':seq_code' => $seqCode,
                ':email' => $email,
                ':display_name' => $displayName,
                ':password_hash' => $passwordHash,
                ':role' => $role,
            ]);

            $newUserId = (int) $pdo->lastInsertId();

            json_response(true, 'Đăng ký tài khoản thành công.', [
                'seq_code' => $seqCode,
                'role' => $role,
                'user' => [
                    'id' => $newUserId,
                    'seq_code' => $seqCode,
                    'email' => $email,
                    'display_name' => $displayName,
                    'role' => $role,
                ],
            ]);

        // Đăng nhập bằng email hoặc mã sinh viên (trường username từ index.html)
        case 'login':
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                json_response(false, 'Phương thức không hợp lệ. Vui lòng dùng POST.');
            }

            if (!verify_csrf_token($data)) {
                json_response(false, 'Phiên làm việc không hợp lệ hoặc đã hết hạn (CSRF).');
            }

            // index.html gửi trường 'username', hỗ trợ thêm 'email', 'seq_code', 'identifier'
            $identifier = trim((string) (
                $data['username']
                ?? $data['email']
                ?? $data['seq_code']
                ?? $data['identifier']
                ?? ''
            ));
            $password = (string) ($data['password'] ?? '');

            if ($identifier === '' || $password === '') {
                json_response(false, 'Vui lòng nhập đầy đủ thông tin đăng nhập và mật khẩu.');
            }

            $pdo = get_pdo();
            // Dùng 2 placeholder riêng biệt vì db.php bật PDO::ATTR_EMULATE_PREPARES => false
            $stmt = $pdo->prepare(
                'SELECT id, seq_code, email, display_name, password_hash, role
                 FROM users
                 WHERE email = :email OR seq_code = :seq_code
                 LIMIT 1'
            );
            $stmt->execute([
                ':email' => $identifier,
                ':seq_code' => $identifier,
            ]);
            $user = $stmt->fetch();

            if ($user === false || !password_verify($password, (string) $user['password_hash'])) {
                json_response(false, 'Thông tin đăng nhập hoặc mật khẩu không chính xác.');
            }

            // Tạo lại session ID để chống tấn công session fixation
            session_regenerate_id(true);

            $sessionUser = [
                'id' => (int) $user['id'],
                'seq_code' => (string) $user['seq_code'],
                'email' => (string) $user['email'],
                'display_name' => (string) $user['display_name'],
                'role' => (string) $user['role'],
            ];

            $_SESSION['user'] = $sessionUser;

            json_response(true, 'Đăng nhập thành công.', [
                'seq_code' => $sessionUser['seq_code'],
                'role' => $sessionUser['role'],
                'display_name' => $sessionUser['display_name'],
                'is_admin' => $sessionUser['role'] === 'admin',
                'user' => $sessionUser,
            ]);

        // Đăng xuất và hủy session hiện tại
        case 'logout':
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !verify_csrf_token($data)) {
                json_response(false, 'Phiên làm việc không hợp lệ hoặc đã hết hạn (CSRF).');
            }

            $_SESSION = [];

            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    (bool) $params['secure'],
                    (bool) $params['httponly']
                );
            }

            session_destroy();

            json_response(true, 'Đăng xuất thành công.');

        // Kiểm tra trạng thái đăng nhập và quyền hiện tại của người dùng
        case 'whoami':
            $csrfToken = get_csrf_token();
            $sessionUser = $_SESSION['user'] ?? null;

            if (!is_array($sessionUser) || empty($sessionUser['id'])) {
                json_response(true, 'Người dùng chưa đăng nhập.', [
                    'logged_in' => false,
                    'seq_code' => null,
                    'role' => null,
                    'is_admin' => false,
                    'user' => null,
                    'csrf_token' => $csrfToken,
                ]);
            }

            $pdo = get_pdo();
            $stmt = $pdo->prepare(
                'SELECT id, seq_code, email, display_name, role
                 FROM users
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => (int) $sessionUser['id']]);
            $dbUser = $stmt->fetch();

            if ($dbUser === false) {
                unset($_SESSION['user']);
                json_response(true, 'Phiên đăng nhập không còn hợp lệ.', [
                    'logged_in' => false,
                    'seq_code' => null,
                    'role' => null,
                    'is_admin' => false,
                    'user' => null,
                    'csrf_token' => $csrfToken,
                ]);
            }

            $currentUser = [
                'id' => (int) $dbUser['id'],
                'seq_code' => (string) $dbUser['seq_code'],
                'email' => (string) $dbUser['email'],
                'display_name' => (string) $dbUser['display_name'],
                'role' => (string) $dbUser['role'],
            ];
            $_SESSION['user'] = $currentUser;

            json_response(true, 'Đã đăng nhập.', [
                'logged_in' => true,
                'seq_code' => $currentUser['seq_code'],
                'role' => $currentUser['role'],
                'display_name' => $currentUser['display_name'],
                'is_admin' => $currentUser['role'] === 'admin',
                'user' => $currentUser,
                'csrf_token' => $csrfToken,
            ]);

        default:
            json_response(false, 'Hành động không hợp lệ.');
    }
} catch (Throwable $e) {
    // Bắt mọi ngoại lệ và trả về thông báo chung, không in lỗi hệ thống
    json_response(false, 'Đã xảy ra lỗi hệ thống. Vui lòng thử lại sau.');
}
