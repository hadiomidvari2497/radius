<?php
// api/cron_trigger.php — اجرای دستی cron
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => __('cron_admin_required')], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => __('cron_csrf_invalid')], JSON_UNESCAPED_UNICODE);
    exit;
}

// مسیر ثابت cron
$cronScript = '/var/www/html/cron/check_usage.php';

if (!is_file($cronScript)) {
    echo json_encode([
        'success' => false,
        'message' => __('cron_file_not_found', ['path' => $cronScript])
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// اجرای cron در پس‌زمینه
$logFile = '/var/log/radius-panel-cron.log';
$cmd = 'php ' . escapeshellarg($cronScript) . ' >> ' . escapeshellarg($logFile) . ' 2>&1 &';
$output = shell_exec($cmd);

echo json_encode([
    'success' => true,
    'message' => __('cron_started'),
    'script' => $cronScript
], JSON_UNESCAPED_UNICODE);