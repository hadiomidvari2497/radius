<?php
require_once __DIR__ . '/includes/account_helpers.php';

$pageTitle = __('dashboard');
$panelDb = getPanelDB();
$radiusDb = getRadiusDB();
$ownerFilter = ownershipFilter('a');

// داده‌های اولیه برای hydration سریع (قبل از JS fetch)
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
    if ($effStatus !== 'disabled' && !empty($acc['plan_expires_at']) && strtotime($acc['plan_expires_at']) < $now) {
        $effStatus = 'expired';
    } elseif ($effStatus !== 'disabled' && $effStatus !== 'expired') {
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

$warnThreshold = 0.85;
$sql = "SELECT a.username, a.used_upload_mb, a.used_download_mb, p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb, a.plan_expires_at
        FROM accounts a
        LEFT JOIN plans p ON p.id = a.plan_id
        WHERE {$ownerFilter['sql']} AND a.status = 'active' AND p.id IS NOT NULL
        ORDER BY a.updated_at DESC LIMIT 200";
$stmt = $panelDb->prepare($sql);
$stmt->execute($ownerFilter['params']);
$rows = $stmt->fetchAll();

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

// داده‌های ادمین
$adminData = [];
if (isAdmin()) {
    $resellerStats = $panelDb->query(
        "SELECT COUNT(*) AS total, SUM(is_active = 1) AS active_count
         FROM panel_users WHERE role_id = (SELECT id FROM roles WHERE name = 'reseller')"
    )->fetch();

    $nasCount = (int) $panelDb->query('SELECT COUNT(*) FROM nas_devices')->fetchColumn();
    $planCount = (int) $panelDb->query('SELECT COUNT(*) FROM plans WHERE is_active = 1')->fetchColumn();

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

    $topResellers = $panelDb->query(
        "SELECT pu.username, pu.full_name, COUNT(a.id) AS account_count, pu.user_quota
         FROM panel_users pu
         LEFT JOIN accounts a ON a.owner_id = pu.id
         WHERE pu.role_id = (SELECT id FROM roles WHERE name = 'reseller')
         GROUP BY pu.id ORDER BY account_count DESC LIMIT 5"
    )->fetchAll();

    $recentActivity = $panelDb->query(
        'SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 6'
    )->fetchAll();

    $adminData = [
        'reseller_stats' => $resellerStats,
        'nas_count' => $nasCount,
        'plan_count' => $planCount,
        'growth_days' => $growthDays,
        'max_growth' => $maxGrowth,
        'top_resellers' => $topResellers,
        'recent_activity' => $recentActivity,
    ];
}

require_once __DIR__ . '/includes/layout_header.php';

// Hydration data برای JS
$hydrate = [
    'stats' => $accountStats,
    'usage' => $usageStats,
    'online' => $onlineCount,
    'near_limit' => $nearLimitAccounts,
    'admin' => $adminData,
    'is_admin' => isAdmin(),
];
?>

<script>
window.__hydrate = <?php echo json_encode($hydrate, JSON_UNESCAPED_UNICODE); ?>;
</script>

<div class="dashboard animate-fade-in">
    <?php require __DIR__ . '/includes/dashboard_live.php'; ?>
    <!-- ===== آمار سریع ===== -->
    <div class="stats-grid">
        <div class="stat-card primary">
            <div class="stat-icon"><?php echo icon('users'); ?></div>
            <div class="stat-label"><?php echo isAdmin() ? __('total_accounts') : __('my_accounts'); ?></div>
            <div class="stat-value" id="stat-total"><?php echo (int) $accountStats['total']; ?></div>
            <div class="stat-trend up" id="stat-trend-total" style="display:none;"></div>
        </div>
        <div class="stat-card info">
            <div class="stat-icon"><?php echo icon('broadcast'); ?></div>
            <div class="stat-label"><?php echo __('online_now'); ?></div>
            <div class="stat-value accent" id="stat-online"><?php echo $onlineCount; ?></div>
        </div>
        <div class="stat-card success">
            <div class="stat-icon"><?php echo icon('arrow-up'); ?></div>
            <div class="stat-label"><?php echo __('total_upload'); ?></div>
            <div class="stat-value success" id="stat-upload"><?php echo formatMB((float) $usageStats['total_upload']); ?></div>
        </div>
        <div class="stat-card warning">
            <div class="stat-icon"><?php echo icon('arrow-down'); ?></div>
            <div class="stat-label"><?php echo __('total_download'); ?></div>
            <div class="stat-value warning" id="stat-download"><?php echo formatMB((float) $usageStats['total_download']); ?></div>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card success">
            <div class="stat-label"><?php echo __('active_label'); ?></div>
            <div class="stat-value success" id="stat-active"><?php echo (int) $accountStats['active_count']; ?></div>
        </div>
        <div class="stat-card" style="opacity:0.7;">
            <div class="stat-label"><?php echo __('disabled_label'); ?></div>
            <div class="stat-value" id="stat-disabled"><?php echo (int) $accountStats['disabled_count']; ?></div>
        </div>
        <div class="stat-card danger">
            <div class="stat-label"><?php echo __('expired_label2'); ?></div>
            <div class="stat-value danger" id="stat-expired"><?php echo (int) $accountStats['expired_count']; ?></div>
        </div>
        <div class="stat-card warning">
            <div class="stat-label"><?php echo __('suspended_no_volume'); ?></div>
            <div class="stat-value warning" id="stat-suspended"><?php echo (int) $accountStats['suspended_count']; ?></div>
        </div>
    </div>

    <?php if (isAdmin()): ?>
    <!-- ===== نمودارها (فقط ادمین) ===== -->
    <div class="dashboard-cols">
        <!-- نمودار رشد اکانت‌ها -->
        <div class="chart-card">
            <div class="card-header">
                <div>
                    <h2 class="card-title"><?php echo __('account_growth'); ?></h2>
                    <div class="card-subtitle"><?php echo __('new_accounts_per_day'); ?></div>
                </div>
            </div>
            <div class="bar-chart-container" id="growth-chart">
                <?php foreach ($adminData['growth_days'] as $g): ?>
                    <?php $h = max(3, ($g['count'] / $adminData['max_growth']) * 100); ?>
                    <div class="bar-chart-bar" style="height: <?php echo $h; ?>%;" title="<?php echo __e('title_account_count', ['count' => $g['count']]); ?>">
                        <div class="bar-chart-value"><?php echo $g['count']; ?></div>
                        <div class="bar-chart-label"><?php echo date('m/d', strtotime($g['day'])); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- نمودار توزیع وضعیت -->
        <div class="chart-card">
            <div class="card-header">
                <div>
                    <h2 class="card-title"><?php echo __('account_status_distribution'); ?></h2>
                    <div class="card-subtitle"><?php echo __('active_accounts'); ?></div>
                </div>
            </div>
            <div class="donut-chart-container">
                <canvas id="statusDonut" width="200" height="200"></canvas>
            </div>
            <div class="donut-legend" id="donut-legend">
                <div class="donut-legend-item"><div class="donut-legend-dot" style="background:var(--success);"></div><?php echo __('active_label'); ?>: <strong><?php echo $accountStats['active_count']; ?></strong></div>
                <div class="donut-legend-item"><div class="donut-legend-dot" style="background:var(--text-muted);"></div><?php echo __('disabled_label'); ?>: <strong><?php echo $accountStats['disabled_count']; ?></strong></div>
                <div class="donut-legend-item"><div class="donut-legend-dot" style="background:var(--danger);"></div><?php echo __('expired_label2'); ?>: <strong><?php echo $accountStats['expired_count']; ?></strong></div>
                <div class="donut-legend-item"><div class="donut-legend-dot" style="background:var(--warning);"></div><?php echo __('suspended_no_volume'); ?>: <strong><?php echo $accountStats['suspended_count']; ?></strong></div>
            </div>
        </div>
    </div>

    <!-- آمار کلی سیستم -->
    <div class="stats-grid" style="margin-top:20px;">
        <div class="stat-card purple">
            <div class="stat-icon"><?php echo icon('user-star'); ?></div>
            <div class="stat-label"><?php echo __('resellers'); ?></div>
            <div class="stat-value" style="color:var(--accent-2);"><?php echo (int) $adminData['reseller_stats']['total']; ?>
                <span class="text-muted" style="font-size:0.9rem; font-weight:400;">(<?php echo (int) $adminData['reseller_stats']['active_count']; ?> فعال)</span>
            </div>
        </div>
        <div class="stat-card info">
            <div class="stat-icon"><?php echo icon('package'); ?></div>
            <div class="stat-label"><?php echo __('active_plans'); ?></div>
            <div class="stat-value" style="color:var(--accent-3);"><?php echo $adminData['plan_count']; ?></div>
        </div>
        <div class="stat-card primary">
            <div class="stat-icon"><?php echo icon('router'); ?></div>
            <div class="stat-label"><?php echo __('nas_devices_label'); ?></div>
            <div class="stat-value" style="color:var(--accent-1);"><?php echo $adminData['nas_count']; ?></div>
        </div>
    </div>

    <div class="dashboard-cols">
        <!-- فعالیت‌های اخیر -->
        <div class="chart-card">
            <div class="card-header">
                <div>
                    <h2 class="card-title"><?php echo __('recent_activities'); ?></h2>
                    <div class="card-subtitle"><?php echo __('activity_log_label'); ?></div>
                </div>
                <a href="<?php echo APP_BASE_URL; ?>/pages/activity_log.php" class="btn btn-secondary btn-sm"><?php echo __('view_all'); ?></a>
            </div>
            <?php if (empty($adminData['recent_activity'])): ?>
                <div class="empty-state" style="padding:30px 10px;"><div class="icon"><?php echo icon('history'); ?></div><?php echo __('no_activity_yet'); ?></div>
            <?php else: ?>
                <div style="max-height:320px; overflow-y:auto;">
                <?php foreach ($adminData['recent_activity'] as $log): ?>
                    <div class="activity-item">
                        <div class="activity-dot"></div>
                        <div class="activity-content">
                            <div class="activity-title"><?php echo e($log['details']) ?: e($log['action']); ?></div>
                            <div class="activity-time"><?php echo formatDate($log['created_at']); ?> · <?php echo e($log['actor_username']) ?: __('system'); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- برترین ریسلرها -->
        <div class="chart-card">
            <div class="card-header">
                <div>
                    <h2 class="card-title"><?php echo __('top_resellers'); ?></h2>
                    <div class="card-subtitle"><?php echo __('account_count'); ?></div>
                </div>
                <a href="<?php echo APP_BASE_URL; ?>/pages/resellers.php" class="btn btn-secondary btn-sm"><?php echo __('manage_resellers_label'); ?></a>
            </div>
            <?php if (empty($adminData['top_resellers'])): ?>
                <div class="empty-state" style="padding:30px 10px;"><div class="icon"><?php echo icon('user-star'); ?></div><?php echo __('no_reseller_registered'); ?></div>
            <?php else: ?>
                <?php foreach ($adminData['top_resellers'] as $r): ?>
                    <div class="reseller-item">
                        <div class="reseller-header">
                            <span class="reseller-name"><?php echo e($r['username']); ?></span>
                            <span class="reseller-quota"><?php echo $r['account_count']; ?> / <?php echo $r['user_quota'] ?? '∞'; ?></span>
                        </div>
                        <?php if ($r['user_quota']): ?>
                            <div class="signal-bar">
                                <div class="signal-bar-fill" style="width: <?php echo usagePercent($r['account_count'], $r['user_quota']); ?>%"></div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php else: ?>
    <!-- ===== نمای مخصوص ریسلر ===== -->
    <?php $quota = checkUserQuota(); ?>
    <div class="chart-card">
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
                <div class="form-hint text-danger" style="margin-top:10px;"><?php echo __('quota_full_contact'); ?></div>
            <?php endif; ?>
        <?php else: ?>
            <div class="form-hint"><?php echo __('quota_unlimited'); ?></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- هشدارهای نزدیک به سقف -->
    <div class="chart-card" style="margin-top:20px;">
        <div class="card-header">
            <div>
                <h2 class="card-title"><?php echo __('near_limit_warnings'); ?></h2>
                <div class="card-subtitle"><?php echo __('dash_near_limit_subtitle'); ?></div>
            </div>
        </div>
        <?php if (empty($nearLimitAccounts)): ?>
            <div class="empty-state" style="padding:30px 10px;">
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
        fetch(baseUrl + '/api/dashboard_charts.php')
            .then(function (res) { return res.json(); })
            .then(function (data) {
                setText('stat-total', data.total);
                setText('stat-online', data.online_count);
                setText('stat-upload', data.total_upload);
                setText('stat-download', data.total_download);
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

                if (window.updateLiveDashboard && data.live) window.updateLiveDashboard(data.live);

                // بروزرسانی نمودار دونات
                if (isAdminUser && data.status_distribution && window.updateDonutChart) {
                    window.updateDonutChart(data.status_distribution);
                }
            })
            .catch(function (err) { console.error('Dashboard refresh error:', err); });
    }

    // نمودار دونات با Canvas
    function initDonutChart() {
        const canvas = document.getElementById('statusDonut');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        const data = window.__hydrate && window.__hydrate.admin ? {
            active: window.__hydrate.stats.active_count,
            disabled: window.__hydrate.stats.disabled_count,
            expired: window.__hydrate.stats.expired_count,
            suspended: window.__hydrate.stats.suspended_count
        } : { active: 0, disabled: 0, expired: 0, suspended: 0 };

        const colors = {
            active: '#10b981',
            disabled: '#64748b',
            expired: '#ef4444',
            suspended: '#f59e0b'
        };

        function drawChart(distribution) {
            const total = Object.values(distribution).reduce((a, b) => a + b, 0);
            if (total === 0) return;

            const dpr = window.devicePixelRatio || 1;
            const size = 200;
            canvas.width = size * dpr;
            canvas.height = size * dpr;
            canvas.style.width = size + 'px';
            canvas.style.height = size + 'px';
            ctx.scale(dpr, dpr);

            const centerX = size / 2;
            const centerY = size / 2;
            const outerRadius = 80;
            const innerRadius = 50;

            let startAngle = -Math.PI / 2;
            const entries = Object.entries(distribution).filter(([k, v]) => v > 0);

            entries.forEach(([key, value]) => {
                const sliceAngle = (value / total) * 2 * Math.PI;
                const endAngle = startAngle + sliceAngle;

                ctx.beginPath();
                ctx.arc(centerX, centerY, outerRadius, startAngle, endAngle);
                ctx.arc(centerX, centerY, innerRadius, endAngle, startAngle, true);
                ctx.closePath();
                ctx.fillStyle = colors[key] || '#6366f1';
                ctx.fill();

                startAngle = endAngle;
            });

            // متن مرکز
            ctx.fillStyle = '#f1f5f9';
            ctx.font = 'bold 28px Inter, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(total, centerX, centerY - 8);
            ctx.fillStyle = '#94a3b8';
            ctx.font = '12px Inter, sans-serif';
            ctx.fillText('<?php echo __('total_accounts'); ?>', centerX, centerY + 16);
        }

        drawChart(data);
        window.updateDonutChart = drawChart;
    }

    refreshStats();

    // رفرش خودکار هر ۱۵ ثانیه
    setInterval(function () {
        if (document.visibilityState === 'visible') {
            refreshStats();
        }
    }, 15000);

    // مقداردهی اولیه نمودار
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDonutChart);
    } else {
        initDonutChart();
    }
})();
</script>

<?php require_once __DIR__ . '/includes/layout_footer.php'; ?>
