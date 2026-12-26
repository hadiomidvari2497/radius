<?php
require_once __DIR__ . '/includes/telegram_admin.php';

$secret = (string)(getenv('TELEGRAM_MFA_WEBHOOK_SECRET') ?: '');
$provided = (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
if ($secret === '' || $provided === '' || !hash_equals($secret, $provided)) {
    http_response_code(403);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$update = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($update)) {
    http_response_code(400);
    exit;
}

try {
    telegramAdminHandleUpdate($update);
} catch (Throwable $e) {
    error_log('HD Radius Telegram webhook failed: ' . $e->getMessage());
    // Return 200 for a validly received update to avoid endless Telegram retries.
}
http_response_code(200);
echo 'ok';
