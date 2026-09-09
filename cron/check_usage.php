<?php
/**
 * cron/check_usage.php
 * بررسی وضعیت مصرف و انقضای اکانت‌ها + ایجاد اعلان‌های هشدار
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/notification_helper.php';
require_once __DIR__ . '/../includes/radius_sync.php';
require_once __DIR__ . '/../includes/settings_helper.php';

$startTime = microtime(true);
$memStart = memory_get_usage();

$db = getPanelDB();
$interval = (int)(getSetting('usage_check_interval_minutes') ?: 5);
$since = date('Y-m-d H:i:s', strtotime("-{$interval} minutes"));

$accounts = $db->query(
    'SELECT a.*, p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb
     FROM accounts a
     LEFT JOIN plans p ON p.id = a.plan_id
     WHERE a.status IN ("active","suspended")'
)->fetchAll();

$suspendedCount = 0;
$expiredCount = 0;

foreach ($accounts as $acc) {
    $sinceDate = $acc['plan_assigned_at'] ?? date('Y-m-d H:i:s', strtotime('-30 days'));
    $usage = calculateUsageFromRadacct($acc['username'], $sinceDate);
    $upd = $db->prepare('UPDATE accounts SET used_upload_mb = :up, used_download_mb = :down WHERE id = :id');
    $upd->execute(['up' => $usage['upload_mb'], 'down' => $usage['download_mb'], 'id' => $acc['id']]);

    $used = $usage['upload_mb'] + $usage['download_mb'];
    $limit = $acc['total_limit_mb'] ?? (
        ($acc['upload_limit_mb'] !== null && $acc['download_limit_mb'] !== null)
            ? ((float)$acc['upload_limit_mb'] + (float)$acc['download_limit_mb']) : null
    );

    if ($limit && $limit > 0 && $used >= $limit && $acc['status'] === 'active') {
        $db->prepare('UPDATE accounts SET status = "suspended" WHERE id = :id')->execute(['id' => $acc['id']]);
        setAccountRadiusEnabled($acc['username'], false);
        $suspendedCount++;
    }

    if ($acc['plan_expires_at'] && strtotime($acc['plan_expires_at']) < time() && $acc['status'] === 'active') {
        $db->prepare('UPDATE accounts SET status = "expired" WHERE id = :id')->execute(['id' => $acc['id']]);
        setAccountRadiusEnabled($acc['username'], false);
        $expiredCount++;
    }
}

// Check and create warnings
checkAndCreateWarnings();

$durationMs = (int) round((microtime(true) - $startTime) * 1000);
$memUsed = (int) round((memory_get_usage() - $memStart) / 1024 / 1024, 2);

// Save cron execution stats
$now = date('Y-m-d H:i:s');
setSetting('cron_last_run', $now);
setSetting('cron_last_status', 'success');
setSetting('cron_last_duration_ms', (string)$durationMs);
setSetting('cron_accounts_processed', (string)count($accounts));
setSetting('cron_suspended_count', (string)$suspendedCount);
setSetting('cron_expired_count', (string)$expiredCount);
setSetting('cron_memory_mb', (string)$memUsed);

echo $now . " - Usage check completed. Accounts: " . count($accounts) . ", Suspended: $suspendedCount, Expired: $expiredCount, Duration: ${durationMs}ms, Memory: ${memUsed}MB\n";