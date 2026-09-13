<?php
// api/cron_log.php — دانلود/مشاهده لاگ cron
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    die(__('cron_log_access_denied'));
}

$logFile = '/var/log/radius-panel-cron.log';

if (!is_file($logFile)) {
    http_response_code(404);
    die(__('cron_log_not_found'));
}

if (isset($_GET['download'])) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="cron-log-' . date('Y-m-d') . '.log"');
    header('Content-Length: ' . filesize($logFile));
    readfile($logFile);
    exit;
}

// Return last 100 lines as JSON for AJAX
$lines = array_slice(array_reverse(file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)), 0, 100);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['lines' => $lines], JSON_UNESCAPED_UNICODE);