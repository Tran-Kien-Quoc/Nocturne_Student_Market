<?php
// auth.php - Đăng ký, đăng nhập, đăng xuất (thành viên 2: feature/auth)
declare(strict_types=1);
session_start();
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(bool $ok, string $msg, array $extra = []): void
{
    echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function csrf_check(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        json_out(false, 'Phiên không hợp lệ (CSRF). Tải lại trang.');
    }
}

$action = $_GET['action'] ?? '';

// Lấy CSRF token cho form
if ($action === 'csrf') {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    json_out(true, 'ok', ['token' => $_SESSION['csrf_token']]);
}

if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name     = trim((string)($_POST['name'] ?? ''));
    $email    = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($name === '' || $email === '' || strlen($password) < 6) {
        json_out(false, 'Thiếu thông tin hoặc mật khẩu dưới 6 ký tự.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_out(false, 'Email không hợp lệ.');
    }

    $pdo = get_pdo();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        json_out(false, 'Email đã được dùng.');
    }

    // Mã sinh viên tự động: 3 chữ số, không trùng
    $seq = str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
    while (true) {
        $check = $pdo->prepare('SELECT id FROM users WHERE seq_code = ? LIMIT 1');
        $check->execute([$seq]);
        if (!$check->fetch()) break;
        $seq = str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
    }

    $ins = $pdo->prepare('INSERT INTO users (seq_code, email, display_name, password_hash, role) VALUES (?, ?, ?, ?, "student")');
    $ins->execute([$seq, $email, mb_substr($name, 0, 100), password_hash($password, PASSWORD_DEFAULT)]);

    json_out(true, 'Đăng ký thành công. Tài khoản của bạn là: ' . $seq, ['seq_code' => $seq]);
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $stmt = get_pdo()->prepare('SELECT * FROM users WHERE seq_code = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_out(false, 'Sai tài khoản hoặc mật khẩu.');
    }

    session_regenerate_id(true);
    $_SESSION['user_id']  = $user['id'];
    $_SESSION['seq_code'] = $user['seq_code'];
    $_SESSION['role']     = $user['role'];
    json_out(true, 'Đăng nhập thành công.', ['seq_code' => $user['seq_code'], 'role' => $user['role']]);
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    json_out(true, 'Đã đăng xuất.');
}

if ($action === 'whoami') {
    json_out(isset($_SESSION['seq_code']), isset($_SESSION['seq_code']) ? 'Đang đăng nhập' : 'Chưa đăng nhập', [
        'seq_code' => $_SESSION['seq_code'] ?? null,
        'role'     => $_SESSION['role'] ?? null,
    ]);
}

json_out(false, 'Hành động không hợp lệ.');