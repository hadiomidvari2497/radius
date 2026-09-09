<?php
// api/cron_trigger.php — اجرای دستی cron
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'فقط ادمین می‌تواند cron را اجرا کند']);
    exit;
}

if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'توکن CSRF نامعتبر']);
    exit;
}

// مسیر ثابت cron
$cronScript = '/var/www/html/cron/check_usage.php';

if (!is_file($cronScript)) {
    echo json_encode([
        'success' => false,
        'message' => 'فایل cron یافت نشد: ' . $cronScript
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// اجرای cron در پس‌زمینه
$logFile = '/var/log/radius-panel-cron.log';
$cmd = 'php ' . escapeshellarg($cronScript) . ' >> ' . escapeshellarg($logFile) . ' 2>&1 &';
$output = shell_exec($cmd);

echo json_encode([
    'success' => true,
    'message' => 'Cron در پس‌زمینه آغاز شد. نتیجه در لاگ‌ها قابل مشاهده خواهد بود.',
    'script' => $cronScript
], JSON_UNESCAPED_UNICODE);