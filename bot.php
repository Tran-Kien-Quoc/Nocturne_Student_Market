<?php
declare(strict_types=1);
ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
session_start();
require_once __DIR__ . '/config.php';

function out(bool $ok, string $msg, array $extra = [], int $code = 200): never
{
    http_response_code($code);
    echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['user'] ?? null;
if (!is_array($user) || empty($user['seq_code'])) {
    out(false, 'Bạn cần đăng nhập để dùng chatbot.', [], 401);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    out(false, 'Phương thức không hợp lệ.', [], 405);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '[]', true);
if (!is_array($data) || $data === []) {
    $data = $_POST;
}

$sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
$token = (string) ($data['csrf_token'] ?? '');
if ($sessionToken === '' || $token === '' || !hash_equals($sessionToken, $token)) {
    out(false, 'CSRF không hợp lệ.', [], 403);
}

$message = trim((string) ($data['message'] ?? ''));
if ($message === '' || mb_strlen($message) > 1000) {
    out(false, 'Tin nhắn phải từ 1 đến 1000 ký tự.', [], 400);
}

$dailyLimit = 20;
$today = date('Y-m-d');
if (!isset($_SESSION['bot_usage']) || ($_SESSION['bot_usage']['date'] ?? '') !== $today) {
    $_SESSION['bot_usage'] = ['date' => $today, 'count' => 0];
}
if ($_SESSION['bot_usage']['count'] >= $dailyLimit) {
    out(false, 'Bạn đã dùng hết lượt chatbot hôm nay.', [], 429);
}

if (!defined('AI_API_KEY') || AI_API_KEY === '') {
    out(false, 'Chatbot chưa được cấu hình.', [], 500);
}

$model = 'gemini-3.8-flash';
$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';

$payload = [
    'system_instruction' => [
        'parts' => [
            ['text' => 'Bạn là trợ lý của web mua bán sinh viên Nocturne Student Market. Trả lời ngắn gọn bằng tiếng Việt.'],
        ],
    ],
    'contents' => [
        [
            'role' => 'user',
            'parts' => [['text' => $message]],
        ],
    ],
    'generationConfig' => [
        'maxOutputTokens' => 400,
    ],
];

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-goog-api-key: ' . AI_API_KEY,
    ],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_TIMEOUT => 30,
]);
$resp = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

if ($resp === false || $status !== 200) {
    out(false, 'Chatbot tạm thời không phản hồi.', [], 502);
}

$body = json_decode($resp, true);
$reply = '';
foreach (($body['candidates'][0]['content']['parts'] ?? []) as $part) {
    $reply .= (string) ($part['text'] ?? '');
}
if ($reply === '') {
    out(false, 'Chatbot không trả lời được.', [], 502);
}

$_SESSION['bot_usage']['count']++;
out(true, 'OK', [
    'reply' => $reply,
    'remaining' => $dailyLimit - $_SESSION['bot_usage']['count'],
]);
