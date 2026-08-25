<?php
require_once __DIR__ . '/../includes/account_helpers.php';
requirePermission('server.view');
require_once __DIR__ . '/../includes/notification_helper.php';

$pageTitle = __('server_status');

// Server info
$uptime = @shell_exec('uptime 2>/dev/null') ?: __('no_access');
$load = @file_get_contents('/proc/loadavg') ?: '';
$memInfo = @file_get_contents('/proc/meminfo') ?: '';
$cpuInfo = @file_get_contents('/proc/cpuinfo') ?: '';
$diskFree = @shell_exec('df -h / 2>/dev/null | tail -1') ?: '';

// Parse memory
$memTotal = $memFree = $memAvail = 0;
if ($memInfo) {
    preg_match('/MemTotal:\s+(\d+)/', $memInfo, $m); $memTotal = (int)($m[1] ?? 0);
    preg_match('/MemAvailable:\s+(\d+)/', $memInfo, $m); $memAvail = (int)($m[1] ?? 0);
}

// Parse load
$load1 = $load5 = $load15 = 0;
if ($load) {
    $parts = explode(' ', trim($load));
    $load1 = (float)($parts[0] ?? 0);
    $load5 = (float)($parts[1] ?? 0);
    $load15 = (float)($parts[2] ?? 0);
}

// CPU cores
$cpuCores = 0;
if ($cpuInfo) {
    preg_match_all('/^processor\s*:/m', $cpuInfo, $m);
    $cpuCores = count($m[0]);
}

// DB stats
$panelDb = getPanelDB();
$radiusDb = getRadiusDB();
$totalAccounts = (int)$panelDb->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
$activeAccounts = (int)$panelDb->query("SELECT COUNT(*) FROM accounts WHERE status='active'")->fetchColumn();
$expiredAccounts = (int)$panelDb->query("SELECT COUNT(*) FROM accounts WHERE status='expired'")->fetchColumn();
$onlineCount = (int)$radiusDb->query("SELECT COUNT(*) FROM radacct WHERE acctstoptime IS NULL")->fetchColumn();

// Notifications
$unreadCount = countUnreadNotifications();

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('server_status_label'); ?></h2>
            <div class="card-subtitle"><?php echo __('realtime_info'); ?></div>
        </div>
    </div>

    <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
        <div class="stat-card">
            <div class="stat-label"><?php echo __('server_uptime'); ?></div>
            <div class="stat-value" style="font-size:0.9rem;"><?php echo e(trim($uptime)); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Load Average</div>
            <div class="stat-value"><?php echo $load1; ?> / <?php echo $load5; ?> / <?php echo $load15; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('cpu_cores'); ?></div>
            <div class="stat-value"><?php echo $cpuCores; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('memory_available'); ?></div>
            <div class="stat-value"><?php echo $memTotal > 0 ? round($memAvail/1024).__('mb_of').round($memTotal/1024).' MB' : 'N/A'; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('disk_space'); ?></div>
            <div class="stat-value" style="font-size:0.85rem;"><?php echo e(trim($diskFree)); ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title"><?php echo __('radius_stats'); ?></h2></div>
    <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));">
        <div class="stat-card">
            <div class="stat-label"><?php echo __('total_accounts_label'); ?></div>
            <div class="stat-value"><?php echo $totalAccounts; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('active_accounts'); ?></div>
            <div class="stat-value" style="color: var(--success);"><?php echo $activeAccounts; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('expired_label2'); ?></div>
            <div class="stat-value" style="color: var(--danger);"><?php echo $expiredAccounts; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('online_users_label'); ?></div>
            <div class="stat-value" style="color: var(--accent);"><?php echo $onlineCount; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('unread_notifications'); ?></div>
            <div class="stat-value" style="color: var(--warning);"><?php echo $unreadCount; ?></div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
