<?php
// api/cron_trigger.php — اجرای دستی cron
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/settings_helper.php';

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

// مسیر اسکریپت cron را از تنظیمات بگیر یا به صورت پیش‌فرض تشخیص بده
$cronScript = getSetting('cron_script_path');
if (!$cronScript) {
    // پیش‌فرض: cron در کنار config.php قرار دارد (پروژه standard)
    $cronScript = __DIR__ . '/../cron/check_usage.php';
    // اگر فایل وجود نداشت، مسیرهای رایج دیگر را امتحان کن
    if (!is_file($cronScript)) {
        $altPaths = [
            __DIR__ . '/../../cron/check_usage.php',  // اگر در /var/www/html/radius-panel/api/
            __DIR__ . '/../../../cron/check_usage.php', // اگر در زیرپوشه عمیق‌تر
        ];
        foreach ($altPaths as $p) {
            if (is_file($p)) { $cronScript = $p; break; }
        }
    }
}

if (!is_file($cronScript)) {
    echo json_encode([
        'success' => false,
        'message' => 'فایل cron یافت نشد: ' . $cronScript . ' — لطفاً در تنظیمات مسیر صحیح را تنظیم کنید.'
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