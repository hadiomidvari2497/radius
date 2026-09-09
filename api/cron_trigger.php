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

// اجرای cron در پس‌زمینه
$cmd = 'php ' . __DIR__ . '/../cron/check_usage.php >> /var/log/radius-panel-cron.log 2>&1 &';
$output = shell_exec($cmd);

echo json_encode([
    'success' => true,
    'message' => 'Cron در پس‌زمینه آغاز شد. نتیجه در لاگ‌ها قابل مشاهده خواهد بود.'
], JSON_UNESCAPED_UNICODE);