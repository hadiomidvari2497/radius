<?php
/**
 * pages/self_service.php
 * پورتال کاربر نهایی - بدون نیاز به لاگین ادمین
 * کاربر با username و password خودش وارد می‌شود
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/radius_sync.php';
require_once __DIR__ . '/../includes/settings_helper.php';
require_once __DIR__ . '/../includes/settings_helper.php';

$panelDb = getPanelDB();
$radiusDb = getRadiusDB();

$error = null;
$loggedIn = false;
$account = null;
$liveUsage = null;
$sessions = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // Check if account exists in panel
    $stmt = $panelDb->prepare(
        'SELECT a.*, p.name AS plan_name, p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb,
                p.simultaneous_use, p.duration_days
         FROM accounts a
         LEFT JOIN plans p ON p.id = a.plan_id
         WHERE a.username = :u'
    );
    $stmt->execute(['u' => $username]);
    $account = $stmt->fetch();

    if ($account) {
        // Verify password against RADIUS radcheck
        $check = $radiusDb->prepare(
            "SELECT value FROM radcheck WHERE username = :u AND attribute = 'Cleartext-Password'"
        );
        $check->execute(['u' => $username]);
        $stored = $check->fetchColumn();

        if ($stored && $stored === $password) {
            $loggedIn = true;
            $liveUsage = calculateUsageFromRadacct($username);
        } else {
            $error = __('invalid_credentials');
        }
    } else {
        $error = __('invalid_credentials');
    }
}

if ($loggedIn && $account) {
    $liveUsage = $liveUsage ?? calculateUsageFromRadacct($account['username']);

    // Recent connections
    $stmt = $radiusDb->prepare(
        'SELECT acctstarttime, acctstoptime, acctsessiontime,
                acctinputoctets, acctoutputoctets, nasipaddress
         FROM radacct WHERE username = :u ORDER BY acctstarttime DESC LIMIT 10'
    );
    $stmt->execute(['u' => $account['username']]);
    $sessions = $stmt->fetchAll();
}

$usedTotal = $loggedIn ? ($liveUsage['upload_mb'] + $liveUsage['download_mb']) : 0;
$limit = $loggedIn ? ($account['total_limit_mb'] ?? (
    ($account['upload_limit_mb'] !== null && $account['download_limit_mb'] !== null)
        ? ((float)$account['upload_limit_mb'] + (float)$account['download_limit_mb']) : null
)) : null;
$percent = usagePercent($usedTotal, $limit);

// Change password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password' && $loggedIn) {
    $newPass = $_POST['new_password'] ?? '';
    if (strlen($newPass) < 3) {
        $error = __('password_min3');
    } else {
        syncAccountToRadius($account['username'], $newPass);
        $success = __('password_changed');
    }
}

?><!DOCTYPE html>
<html lang="<?php echo langTag(); ?>" dir="<?php echo langDir(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __("user_portal"); ?> | <?php echo e(APP_NAME); ?></title>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/light-theme.css">
    <style>
        body { display: flex; justify-content: center; align-items: center; min-height: 100vh; padding: 20px; }
        .login-card { width: 100%; max-width: 480px; background: var(--bg-card); border-radius: var(--radius-lg); padding: 32px; border: 1px solid var(--border-color); }
        .login-card h2 { text-align: center; margin-bottom: 24px; }
        .portal-card { width: 100%; max-width: 720px; background: var(--bg-card); border-radius: var(--radius-lg); padding: 24px; border: 1px solid var(--border-color); margin: 20px auto; }
        .alert { padding: 10px 16px; border-radius: var(--radius-md); margin-bottom: 16px; }
        .alert-error { background: rgba(239, 68, 68, 0.15); color: var(--danger); border: 1px solid var(--danger); }
        .alert-success { background: rgba(16, 185, 129, 0.15); color: var(--success); border: 1px solid var(--success); }
    </style>
</head>
<body>

<?php if (!$loggedIn): ?>
<div class="login-card">
    <h2><?php echo __('user_portal'); ?></h2>
    <?php if ($error): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>
    <form method="POST">
        <input type="hidden" name="action" value="login">
        <div class="form-group">
            <label class="form-label"><?php echo __('username_label'); ?></label>
            <input type="text" name="username" class="form-control" required>
        </div>
        <div class="form-group">
            <label class="form-label"><?php echo __('password_label'); ?></label>
            <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('login'); ?></button>
    </form>
</div>
<?php else: ?>

<div class="portal-card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __("welcome"); ?> <?php echo e($account['full_name'] ?: $account['username']); ?></h2>
            <div class="card-subtitle"><?php echo __('your_account_status'); ?></div>
        </div>
    </div>

    <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));">
        <div class="stat-card">
            <div class="stat-label"><?php echo __('current_plan'); ?></div>
            <div class="stat-value" style="font-size:1.1rem;"><?php echo e($account['plan_name']) ?: __('no_plan'); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('status_label'); ?></div>
            <div class="stat-value">
                <span class="badge status-<?php echo $account['status']; ?>"><span class="dot"></span>
                    <?php $sl = ['active'=>__('active'),'disabled'=>__('inactive'),'expired'=>__('expired'),'suspended'=>__('suspended')]; echo $sl[$account['status']]??$account['status']; ?>
                </span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('expiry'); ?></div>
            <div class="stat-value" style="font-size:1rem;"><?php echo $account['plan_expires_at'] ? formatDate($account['plan_expires_at']) : __('unlimited'); ?></div>
        </div>
    </div>

    <!-- Usage bar -->
    <div style="background: var(--bg-body); border-radius: var(--radius-md); padding: 16px; margin: 16px 0; border: 1px solid var(--border-color);">
        <h4 style="margin:0 0 12px; display:flex; justify-content:space-between;">
            <span><?php echo __('usage_this_period'); ?></span>
            <span class="mono" style="font-size:0.9rem; color: var(--text-muted);"><?php echo formatMB($usedTotal); ?> از <?php echo $limit ? formatMB($limit) : __('unlimited'); ?></span>
        </h4>
        <?php if ($limit): ?>
            <?php $bc = $percent>=100?'danger':($percent>=85?'warning':''); ?>
            <div class="signal-bar" style="height:10px;border-radius:5px;background:var(--border-color);overflow:hidden;margin-bottom:8px;">
                <div class="signal-bar-fill <?php echo $bc; ?>" style="width:<?php echo min(100,$percent); ?>%;height:100%;"></div>
            </div>
            <div style="display:flex;justify-content:space-between;font-size:0.8rem;color:var(--text-muted);">
                <span><?php echo __("upload_label"); ?> <?php echo formatMB($liveUsage['upload_mb']); ?></span>
                <span><?php echo __("download_label"); ?> <?php echo formatMB($liveUsage['download_mb']); ?></span>
                <span><?php echo round($percent,1); ?>%</span>
            </div>
        <?php else: ?>
            <div style="font-size:0.85rem;color:var(--text-muted);display:flex;gap:20px;">
                <span><?php echo __("upload_label"); ?> <strong><?php echo formatMB($liveUsage['upload_mb']); ?></strong></span>
                <span><?php echo __("download_label"); ?> <strong><?php echo formatMB($liveUsage['download_mb']); ?></strong></span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Change Password -->
    <div style="background: var(--bg-body); border-radius: var(--radius-md); padding: 16px; margin: 16px 0; border: 1px solid var(--border-color);">
        <h4 style="margin:0 0 12px;"><?php echo __('change_password_label'); ?></h4>
        <?php if (isset($success)): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>
        <form method="POST">
            <input type="hidden" name="action" value="change_password">
            <div style="display:flex; gap:8px; align-items:end;">
                <div class="form-group" style="flex:1; margin:0;">
                    <label class="form-label"><?php echo __('new_password'); ?></label>
                    <input type="text" name="new_password" class="form-control" required minlength="3">
                </div>
                <button type="submit" class="btn btn-primary btn-sm" style="height:38px; flex-shrink:0;"><?php echo __('change_password'); ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Connections history -->
<div class="portal-card">
    <div class="card-header"><h2 class="card-title"><?php echo __('last_connections'); ?></h2></div>
    <?php if (empty($sessions)): ?>
        <div class="empty-state"><div class="icon">📡</div><?php echo __('no_connection'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th><?php echo __('start_time'); ?></th><th><?php echo __('end'); ?></th><th><?php echo __('duration'); ?></th><th><?php echo __('upload'); ?></th><th><?php echo __('download'); ?></th><th>NAS</th></tr></thead>
                <tbody>
                <?php foreach ($sessions as $s): ?>
                    <tr>
                        <td><?php echo formatDate($s['acctstarttime']); ?></td>
                        <td><?php echo $s['acctstoptime'] ? formatDate($s['acctstoptime']) : __('connecting'); ?></td>
                        <td class="mono"><?php echo $s['acctsessiontime'] ? gmdate('H:i:s', (int)$s['acctsessiontime']) : '-'; ?></td>
                        <td class="mono"><?php echo formatMB(bytesToMB((float)$s['acctinputoctets'])); ?></td>
                        <td class="mono"><?php echo formatMB(bytesToMB((float)$s['acctoutputoctets'])); ?></td>
                        <td class="mono text-muted"><?php echo e($s['nasipaddress']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php endif; ?>
</body>
</html>
