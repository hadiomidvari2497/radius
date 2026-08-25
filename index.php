<?php
require_once __DIR__ . '/includes/account_helpers.php';

$pageTitle = __('dashboard');
$panelDb = getPanelDB();
$radiusDb = getRadiusDB();
$ownerFilter = ownershipFilter('a');

// =====================================================================
// آمار مشترک (هم ادمین هم ریسلر می‌بینند، اما با scope متفاوت)
// =====================================================================

// گرفتن همه اکانت‌ها با JOIN به plans برای محاسبه لحظه‌ای وضعیت (expired/suspended)
$sql = "SELECT a.status, a.plan_expires_at, a.used_upload_mb, a.used_download_mb,
               p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb
        FROM accounts a
        LEFT JOIN plans p ON p.id = a.plan_id
        WHERE {$ownerFilter['sql']}";
$stmt = $panelDb->prepare($sql);
$stmt->execute($ownerFilter['params']);
$allAccounts = $stmt->fetchAll();

$total = count($allAccounts);
$activeCount = 0;
$disabledCount = 0;
$expiredCount = 0;
$suspendedCount = 0;
$now = time();

foreach ($allAccounts as $acc) {
    $effStatus = $acc['status'];

    // محاسبه لحظه‌ای: اگر disabled نیست و تاریخ انقضا گذشته → expired
    if ($effStatus !== 'disabled' && !empty($acc['plan_expires_at']) && strtotime($acc['plan_expires_at']) < $now) {
        $effStatus = 'expired';
    }
    // محاسبه لحظه‌ای: اگر disabled/expired نیست و حجم مصرفی از سقف رد شده → suspended
    elseif ($effStatus !== 'disabled' && $effStatus !== 'expired') {
        $used = (float) $acc['used_upload_mb'] + (float) $acc['used_download_mb'];
        $limit = $acc['total_limit_mb'] ?? null;
        if ($limit === null && $acc['upload_limit_mb'] !== null && $acc['download_limit_mb'] !== null) {
            $limit = (float) $acc['upload_limit_mb'] + (float) $acc['download_limit_mb'];
        }
        if ($limit !== null && $limit > 0 && $used >= $limit) {
            $effStatus = 'suspended';
        }
    }

    switch ($effStatus) {
        case 'active':    $activeCount++; break;
        case 'disabled':  $disabledCount++; break;
        case 'expired':   $expiredCount++; break;
        case 'suspended': $suspendedCount++; break;
        default:          $activeCount++; break;
    }
}

$accountStats = [
    'total'           => $total,
    'active_count'    => $activeCount,
    'disabled_count'  => $disabledCount,
    'expired_count'   => $expiredCount,
    'suspended_count' => $suspendedCount,
];

$sql = "SELECT COALESCE(SUM(used_upload_mb), 0) AS total_upload, COALESCE(SUM(used_download_mb), 0) AS total_download
        FROM accounts a WHERE {$ownerFilter['sql']}";
$stmt = $panelDb->prepare($sql);
$stmt->execute($ownerFilter['params']);
$usageStats = $stmt->fetch();

// یوزرنیم‌های قابل‌مشاهده برای کاربر فعلی (برای کوئری روی radacct که owner_id ندارد)
if (isAdmin()) {
    $visibleUsernames = array_column($panelDb->query('SELECT username FROM accounts')->fetchAll(), 'username');
} else {
    $stmt = $panelDb->prepare('SELECT username FROM accounts WHERE owner_id = :uid');
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    $visibleUsernames = array_column($stmt->fetchAll(), 'username');
}

$onlineCount = 0;
if (!empty($visibleUsernames)) {
    $placeholders = implode(',', array_fill(0, count($visibleUsernames), '?'));
    $stmt = $radiusDb->prepare("SELECT COUNT(*) AS c FROM radacct WHERE acctstoptime IS NULL AND username IN ($placeholders)");
    $stmt->execute($visibleUsernames);
    $onlineCount = (int) $stmt->fetch()['c'];
}

// هشدارهای نزدیک به سقف حجم/زمان (مشترک بین هر دو نقش، با scope مالکیت)
$sql = "SELECT a.username, a.used_upload_mb, a.used_download_mb, p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb, a.plan_expires_at
        FROM accounts a
        LEFT JOIN plans p ON p.id = a.plan_id
        WHERE {$ownerFilter['sql']} AND a.status = 'active' AND p.id IS NOT NULL
        ORDER BY a.updated_at DESC LIMIT 200";
$stmt = $panelDb->prepare($sql);
$stmt->execute($ownerFilter['params']);
$rows = $stmt->fetchAll();

$warnThreshold = 0.85;
$nearLimitAccounts = [];
foreach ($rows as $row) {
    $used = (float) $row['used_upload_mb'] + (float) $row['used_download_mb'];
    $limit = $row['total_limit_mb'] ?? (
        ($row['upload_limit_mb'] !== null && $row['download_limit_mb'] !== null)
            ? ($row['upload_limit_mb'] + $row['download_limit_mb']) : null
    );
    $daysLeft = $row['plan_expires_at'] ? (strtotime($row['plan_expires_at']) - time()) / 86400 : null;

    if (($limit !== null && $used >= $limit * $warnThreshold) || ($daysLeft !== null && $daysLeft <= 3 && $daysLeft >= 0)) {
        $nearLimitAccounts[] = [
            'username'  => $row['username'],
            'percent'   => $limit ? usagePercent($used, $limit) : null,
            'days_left' => $daysLeft !== null ? (int) floor($daysLeft) : null,
        ];
    }
    if (count($nearLimitAccounts) >= 8) break;
}

// =====================================================================
// آمار مخصوص ادمین
// =====================================================================
if (isAdmin()) {
    $resellerStats = $panelDb->query(
        "SELECT COUNT(*) AS total, SUM(is_active = 1) AS active_count
         FROM panel_users WHERE role_id = (SELECT id FROM roles WHERE name = 'reseller')"
    )->fetch();

    $nasCount = (int) $panelDb->query('SELECT COUNT(*) FROM nas_devices')->fetchColumn();
    $planCount = (int) $panelDb->query('SELECT COUNT(*) FROM plans WHERE is_active = 1')->fetchColumn();

    // رشد اکانت در ۷ روز اخیر
    $growthStmt = $panelDb->query(
        "SELECT DATE(created_at) AS day, COUNT(*) AS c
         FROM accounts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         GROUP BY DATE(created_at) ORDER BY day ASC"
    );
    $growthRaw = $growthStmt->fetchAll();
    $growthMap = [];
    foreach ($growthRaw as $g) $growthMap[$g['day']] = (int) $g['c'];
    $growthDays = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $growthDays[] = ['day' => $d, 'count' => $growthMap[$d] ?? 0];
    }
    $maxGrowth = max(1, max(array_column($growthDays, 'count')));

    // برترین ریسلرها بر اساس تعداد اکانت
    $topResellers = $panelDb->query(
        "SELECT pu.username, pu.full_name, COUNT(a.id) AS account_count, pu.user_quota
         FROM panel_users pu
         LEFT JOIN accounts a ON a.owner_id = pu.id
         WHERE pu.role_id = (SELECT id FROM roles WHERE name = 'reseller')
         GROUP BY pu.id ORDER BY account_count DESC LIMIT 5"
    )->fetchAll();

    // آخرین فعالیت‌ها
    $recentActivity = $panelDb->query(
        'SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 6'
    )->fetchAll();
}

require_once __DIR__ . '/includes/layout_header.php';
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon"><?php echo icon('users'); ?></div>
        <div class="stat-label"><?php echo isAdmin() ? __('total_accounts') : __('my_accounts'); ?></div>
        <div class="stat-value" id="stat-total"><?php echo (int) $accountStats['total']; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?php echo icon('broadcast'); ?></div>
        <div class="stat-label"><?php echo __('online_now'); ?></div>
        <div class="stat-value accent" id="stat-online"><?php echo $onlineCount; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?php echo icon('arrow-up'); ?></div>
        <div class="stat-label"><?php echo __('total_upload'); ?></div>
        <div class="stat-value" id="stat-upload"><?php echo formatMB((float) $usageStats['total_upload']); ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?php echo icon('arrow-down'); ?></div>
        <div class="stat-label"><?php echo __('total_download'); ?></div>
        <div class="stat-value" id="stat-download"><?php echo formatMB((float) $usageStats['total_download']); ?></div>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label"><?php echo __('active_label'); ?></div>
        <div class="stat-value success" id="stat-active"><?php echo (int) $accountStats['active_count']; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label"><?php echo __('disabled_label'); ?></div>
        <div class="stat-value" id="stat-disabled"><?php echo (int) $accountStats['disabled_count']; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label"><?php echo __('expired_label2'); ?></div>
        <div class="stat-value danger" id="stat-expired"><?php echo (int) $accountStats['expired_count']; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label"><?php echo __('suspended_no_volume'); ?></div>
        <div class="stat-value warning" id="stat-suspended"><?php echo (int) $accountStats['suspended_count']; ?></div>
    </div>
</div>

<?php if (isAdmin()): ?>
<!-- ============== نمای مخصوص ادمین ============== -->

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon"><?php echo icon('user-star'); ?></div>
        <div class="stat-label"><?php echo __('resellers'); ?></div>
        <div class="stat-value"><?php echo (int) $resellerStats['total']; ?>
            <span class="text-muted" style="font-size:0.9rem; font-weight:400;">(<?php echo (int) $resellerStats['active_count']; ?> فعال)</span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?php echo icon('package'); ?></div>
        <div class="stat-label"><?php echo __('active_plans'); ?></div>
        <div class="stat-value"><?php echo $planCount; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?php echo icon('router'); ?></div>
        <div class="stat-label"><?php echo __('nas_devices_label'); ?></div>
        <div class="stat-value"><?php echo $nasCount; ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('account_growth'); ?></h2>
            <div class="card-subtitle"><?php echo __('new_accounts_per_day'); ?></div>
        </div>
    </div>
    <div style="display:flex; align-items:flex-end; gap:10px; height:140px; padding-top:10px;">
        <?php foreach ($growthDays as $g): ?>
            <?php $h = max(3, ($g['count'] / $maxGrowth) * 100); ?>
            <div style="flex:1; display:flex; flex-direction:column; align-items:center; gap:8px;">
                <div style="height:100px; width:100%; display:flex; align-items:flex-end; justify-content:center;">
                    <div style="width:60%; height:<?php echo $h; ?>%; background: linear-gradient(180deg, var(--accent), var(--accent-dim)); border-radius:4px 4px 0 0;"
                         title="<?php echo __e('title_account_count', ['count' => $g['count']]); ?>"></div>
                </div>
                <span class="mono text-muted" style="font-size:0.7rem;"><?php echo $g['count']; ?></span>
                <span class="text-muted" style="font-size:0.7rem;"><?php echo date('m/d', strtotime($g['day'])); ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="form-row dashboard-cols" style="align-items:start;">
    <div class="card mt-0">
        <div class="card-header"><h2 class="card-title"><?php echo __('recent_activities'); ?></h2></div>
        <?php if (empty($recentActivity)): ?>
            <div class="empty-state"><div class="icon"><?php echo icon('history'); ?></div><?php echo __('no_activity_yet'); ?></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <tbody>
                    <?php foreach ($recentActivity as $log): ?>
                        <tr>
                            <td class="text-muted mono" style="font-size:0.78rem;"><?php echo formatDate($log['created_at']); ?></td>
                            <td class="mono"><?php echo e($log['actor_username']) ?: __('system'); ?></td>
                            <td class="text-secondary"><?php echo e($log['details']) ?: e($log['action']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div style="margin-top:12px;">
                <a href="<?php echo APP_BASE_URL; ?>/pages/activity_log.php" class="btn btn-secondary btn-sm"><?php echo __('view_all'); ?></a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card mt-0">
        <div class="card-header"><h2 class="card-title"><?php echo __('top_resellers'); ?></h2></div>
        <?php if (empty($topResellers)): ?>
            <div class="empty-state"><div class="icon"><?php echo icon('user-star'); ?></div><?php echo __('no_reseller_registered'); ?></div>
        <?php else: ?>
            <?php foreach ($topResellers as $r): ?>
                <div style="margin-bottom:14px;">
                    <div class="flex-between" style="margin-bottom:4px;">
                        <span class="mono" style="font-size:0.88rem;"><?php echo e($r['username']); ?></span>
                        <span class="text-muted mono" style="font-size:0.82rem;"><?php echo $r['account_count']; ?> / <?php echo $r['user_quota'] ?? '∞'; ?></span>
                    </div>
                    <?php if ($r['user_quota']): ?>
                        <div class="signal-bar" style="height:6px;">
                            <div class="signal-bar-fill" style="width:<?php echo usagePercent($r['account_count'], $r['user_quota']); ?>%"></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/resellers.php" class="btn btn-secondary btn-sm"><?php echo __('manage_resellers_label'); ?></a>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<!-- ============== نمای مخصوص ریسلر ============== -->

<?php $quota = checkUserQuota(); ?>
<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('account_creation_quota'); ?></h2>
            <div class="card-subtitle"><?php echo __('account_quota_hint'); ?></div>
        </div>
        <span class="mono" id="quota-label"><?php echo $quota['used']; ?> / <?php echo $quota['quota'] ?? '∞'; ?></span>
    </div>
    <?php if ($quota['quota'] !== null): ?>
        <div class="signal-bar">
            <div class="signal-bar-fill <?php echo $quota['used'] >= $quota['quota'] ? 'danger' : ''; ?>" id="quota-bar"
                 style="width: <?php echo usagePercent($quota['used'], $quota['quota']); ?>%"></div>
        </div>
        <?php if ($quota['used'] >= $quota['quota']): ?>
            <div class="form-hint text-danger" style="margin-top:8px;"><?php echo __('quota_full_contact'); ?></div>
        <?php endif; ?>
    <?php else: ?>
        <div class="form-hint"><?php echo __('quota_unlimited'); ?></div>
    <?php endif; ?>
</div>

<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('near_limit_warnings'); ?></h2>
            <div class="card-subtitle"><?php echo __('dash_near_limit_subtitle'); ?></div>
        </div>
    </div>

    <?php if (empty($nearLimitAccounts)): ?>
        <div class="empty-state">
            <div class="icon"><?php echo icon('circle-check'); ?></div>
            <?php echo __('dash_no_near_limit'); ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th><?php echo __('username_label'); ?></th><th><?php echo __('usage_percent'); ?></th><th><?php echo __('days_remaining'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($nearLimitAccounts as $acc): ?>
                    <tr>
                        <td class="cell-mono"><?php echo e($acc['username']); ?></td>
                        <td>
                            <?php if ($acc['percent'] !== null): ?>
                                <span class="<?php echo $acc['percent'] >= 100 ? 'text-danger' : 'text-warning'; ?>"><?php echo $acc['percent']; ?>٪</span>
                            <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($acc['days_left'] !== null): ?>
                                <span class="<?php echo $acc['days_left'] <= 1 ? 'text-danger' : 'text-warning'; ?>"><?php echo $acc['days_left']; ?> روز</span>
                            <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    const baseUrl = '<?php echo APP_BASE_URL; ?>';
    const isAdminUser = <?php echo isAdmin() ? 'true' : 'false'; ?>;

    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    }

    function refreshStats() {
        fetch(baseUrl + '/api/dashboard_stats.php')
            .then(function (res) { return res.json(); })
            .then(function (data) {
                setText('stat-total', data.total);
                setText('stat-online', data.online_count);
                setText('stat-upload', data.total_upload_label);
                setText('stat-download', data.total_download_label);
                setText('stat-active', data.active_count);
                setText('stat-disabled', data.disabled_count);
                setText('stat-expired', data.expired_count);
                setText('stat-suspended', data.suspended_count);

                if (!isAdminUser && data.quota_total !== null && data.quota_total !== undefined) {
                    setText('quota-label', data.quota_used + ' / ' + data.quota_total);
                    const bar = document.getElementById('quota-bar');
                    if (bar) {
                        bar.style.width = data.quota_percent + '%';
                        bar.classList.toggle('danger', data.quota_used >= data.quota_total);
                    }
                }
            })
            .catch(function (err) { console.error(__('dashboard_error'), err); });
    }

    // رفرش خودکار هر ۱۵ ثانیه — فقط وقتی تب فعال است
    setInterval(function () {
        if (document.visibilityState === 'visible') {
            refreshStats();
        }
    }, 15000);
})();
</script>

<?php require_once __DIR__ . '/includes/layout_footer.php'; ?>
