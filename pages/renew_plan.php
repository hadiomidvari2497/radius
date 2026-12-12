<?php
/**
 * pages/renew_plan.php
 * مدیریت اختصاصی و کامل پلن و تمدید دوره برای هر کاربر به صورت مجزا.
 */

require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/radius_sync.php';

$panelDb = getPanelDB();

$accountId = (int) ($_GET['id'] ?? ($_POST['account_id'] ?? 0));
if (!$accountId) {
    redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('invalid_user_id'), 'error');
}

// خواندن اطلاعات کامل اکانت و پلن فعلی
$stmt = $panelDb->prepare(
    'SELECT a.*, p.name AS plan_name, p.duration_days, p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb,
            p.simultaneous_use, g.name AS group_name
     FROM accounts a
     LEFT JOIN plans p ON p.id = a.plan_id
     LEFT JOIN account_groups g ON g.id = a.group_id
     WHERE a.id = :id'
);
$stmt->execute(['id' => $accountId]);
$account = $stmt->fetch();

if (!$account || !canAccessAccount($account)) {
    redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('account_access_denied'), 'error');
}

$pageTitle = __('renew_manage_plan') . $account['username'];

// لیست پلن‌های قابل تخصیص
$plans = getAssignablePlans();

// پردازش فرم‌های تمدید، تغییر یا تخلیه پلن
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('csrf_expired'), 'error');
    }

    $action = $_POST['action'] ?? '';

    // ۱. عملیات تمدید دوره (تمدید پلن فعلی بدون تغییر خود پلن یا صفر کردن ترافیک)
    if ($action === 'renew') {
        if (!$account['plan_id']) {
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('no_plan_assign_first'), 'error');
        }

        // بررسی اینکه آیا پلن فعلی هنوز وجود دارد و فعال است
        $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
        $planStmt->execute(['id' => $account['plan_id']]);
        $plan = $planStmt->fetch();

        if (!$plan) {
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('current_plan_deleted'), 'error');
        }
        if (!canUsePlan((int)$account['plan_id'])) redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_not_available'), 'error');

        $resetTraffic = isset($_POST['reset_traffic']) && $_POST['reset_traffic'] == '1';
        $durationDays = $plan['duration_days'];

        // محاسبه تاریخ انقضای جدید
        $assignedAt = date('Y-m-d H:i:s');
        $newExpiresAt = null;
        if ($durationDays > 0) {
            $newExpiresAt = date('Y-m-d H:i:s', strtotime("+{$durationDays} days"));
        }

        try {
            $panelDb->beginTransaction();

            // بروزرسانی اکانت
            $sql = 'UPDATE accounts SET plan_assigned_at = :assigned_at, plan_expires_at = :expires_at, status = "active"';
            $params = [
                'assigned_at' => $assignedAt,
                'expires_at' => $newExpiresAt,
                'id' => $accountId
            ];

            if ($resetTraffic) {
                $sql .= ', used_upload_mb = 0, used_download_mb = 0';
            }
            $sql .= ' WHERE id = :id';

            $upd = $panelDb->prepare($sql);
            $upd->execute($params);

            // ثبت تاریخچه
            $hist = $panelDb->prepare(
                'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb, note)
                 VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl, :note)'
            );
            $noteText = __('renew_plan') . ($resetTraffic ? __('with_traffic_reset') : __('without_traffic_reset'));
            $hist->execute([
                'aid' => $accountId, 'pid' => $plan['id'], 'pname' => $plan['name'],
                'by' => $_SESSION['user_id'], 'exp' => $newExpiresAt,
                'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'],
                'note' => $noteText
            ]);

            $panelDb->commit();

            // همگام‌سازی با RADIUS
            setAccountRadiusEnabled($account['username'], true);
            setSimultaneousUse($account['username'], (int) $plan['simultaneous_use']);
            setAccountExpiration($account['username'], $newExpiresAt);

            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_renewed', 'account', $accountId, __('log_renew_plan', ['plan' => $plan['name'], 'username' => $account['username']]));
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_renewed'), 'success');
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            error_log('Account renew failed: ' . $e->getMessage());
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_renew_error'), 'error');
        }
    }

    // ۲. اختصاص یا تغییر پلن
    if ($action === 'change_plan') {
        $newPlanId = !empty($_POST['new_plan_id']) ? (int) $_POST['new_plan_id'] : null;
        $resetTraffic = isset($_POST['reset_traffic']) && $_POST['reset_traffic'] == '1';

        if (!$newPlanId) {
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('select_valid_plan'), 'error');
        }

        $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
        $planStmt->execute(['id' => $newPlanId]);
        $plan = $planStmt->fetch();

        if (!$plan) {
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_not_found_selected'), 'error');
        }
        if (!canUsePlan($newPlanId)) redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_not_available'), 'error');

        $assignedAt = date('Y-m-d H:i:s');
        $newExpiresAt = $plan['duration_days'] > 0
            ? date('Y-m-d H:i:s', strtotime("+{$plan['duration_days']} days"))
            : null;

        try {
            $panelDb->beginTransaction();

            $sql = 'UPDATE accounts SET plan_id = :pid, plan_assigned_at = :assigned_at, plan_expires_at = :expires_at, status = "active"';
            $params = [
                'pid' => $newPlanId,
                'assigned_at' => $assignedAt,
                'expires_at' => $newExpiresAt,
                'id' => $accountId
            ];

            if ($resetTraffic) {
                $sql .= ', used_upload_mb = 0, used_download_mb = 0';
            }
            $sql .= ' WHERE id = :id';

            $upd = $panelDb->prepare($sql);
            $upd->execute($params);

            // ثبت تاریخچه
            $hist = $panelDb->prepare(
                'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb, note)
                 VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl, :note)'
            );
            $noteText = __('change_plan_to') . $plan['name'] . ($resetTraffic ? __('with_traffic_reset') : __('without_traffic_reset'));
            $hist->execute([
                'aid' => $accountId, 'pid' => $plan['id'], 'pname' => $plan['name'],
                'by' => $_SESSION['user_id'], 'exp' => $newExpiresAt,
                'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'],
                'note' => $noteText
            ]);

            $panelDb->commit();

            // همگام‌سازی با RADIUS
            setAccountRadiusEnabled($account['username'], true);
            setSimultaneousUse($account['username'], (int) $plan['simultaneous_use']);
            setAccountExpiration($account['username'], $newExpiresAt);

            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_changed', 'account', $accountId, __('log_change_plan', ['plan' => $plan['name'], 'username' => $account['username']]));
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_changed'), 'success');
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            error_log('Account change plan failed: ' . $e->getMessage());
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_change_error'), 'error');
        }
    }

    // ۳. تخلیه پلن (بدون پلن کردن کاربر)
    if ($action === 'clear_plan') {
        try {
            $panelDb->beginTransaction();

            $upd = $panelDb->prepare(
                'UPDATE accounts SET plan_id = NULL, plan_assigned_at = NULL, plan_expires_at = NULL, used_upload_mb = 0, used_download_mb = 0 WHERE id = :id'
            );
            $upd->execute(['id' => $accountId]);

            // ثبت تاریخچه
            $hist = $panelDb->prepare(
                'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb, note)
                 VALUES (:aid, NULL, :pname, :by, NULL, NULL, NULL, NULL, :note)'
            );
            $hist->execute([
                'aid' => $accountId,
                'by' => $_SESSION['user_id'],
                'pname' => __('log_no_plan'),
                'note' => __('log_cancel_clear_plan')
            ]);

            $panelDb->commit();

            // همگام‌سازی با RADIUS (برداشتن محدودیت‌ها و برگرداندن به حالت دیفالت همزمان)
            setSimultaneousUse($account['username'], 1);
            setAccountExpiration($account['username'], null);

            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_cleared', 'account', $accountId, __('log_clear_plan', ['username' => $account['username']]));
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_cleared'), 'success');
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            error_log('Account clear plan failed: ' . $e->getMessage());
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('plan_clear_error'), 'error');
        }
    }

    // ۴. صفر کردن دستی ترافیک کاربر
    if ($action === 'reset_only') {
        try {
            $upd = $panelDb->prepare('UPDATE accounts SET used_upload_mb = 0, used_download_mb = 0 WHERE id = :id');
            $upd->execute(['id' => $accountId]);

            logActivity($_SESSION['user_id'], $_SESSION['username'], 'traffic_reset', 'account', $accountId, __('log_reset_traffic', ['username' => $account['username']]));
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('traffic_reset_success'), 'success');
        } catch (Throwable $e) {
            error_log('Account reset traffic failed: ' . $e->getMessage());
            redirectWithMessage(APP_BASE_URL . '/pages/renew_plan.php?id=' . $accountId, __('traffic_reset_error'), 'error');
        }
    }
}

// محاسبه مصرف فعلی مجددا برای نمایش در صفحه
$usedTotal = (float) $account['used_upload_mb'] + (float) $account['used_download_mb'];
$limit = $account['total_limit_mb'] ?? (
    ($account['upload_limit_mb'] !== null && $account['download_limit_mb'] !== null)
        ? ((float) $account['upload_limit_mb'] + (float) $account['download_limit_mb']) : null
);
$percent = usagePercent($usedTotal, $limit);

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('renew_title_prefix'); ?>: <span class="mono" style="color: var(--primary);"><?php echo e($account['username']); ?></span></h2>
            <div class="card-subtitle">
                <?php echo e($account['full_name']) ?: __('no_full_name'); ?> 
                <?php if ($account['group_name']): ?>
                    &middot; <?php echo __('group_middot'); ?><span class="badge" style="background: rgba(99, 102, 241, 0.15); color: var(--primary);"><?php echo e($account['group_name']); ?></span>
                <?php endif; ?>
            </div>
        </div>
        <a href="<?php echo APP_BASE_URL; ?>/pages/accounts.php" class="btn btn-secondary btn-sm"><?php echo __('back_to_accounts'); ?></a>
    </div>

    <!-- بخش اول: نمایش وضعیت فعلی پلن کاربر -->
    <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 24px;">
        <div class="stat-card">
            <div class="stat-label"><?php echo __('current_plan'); ?></div>
            <div class="stat-value" style="font-size: 1.2rem; color: var(--primary);"><?php echo e($account['plan_name']) ?: '<span class="text-muted">' . __('no_plan_label') . '</span>'; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('account_status'); ?></div>
            <div class="stat-value" style="font-size: 1.2rem;">
                <span class="badge status-<?php echo $account['status']; ?>"><span class="dot"></span>
                    <?php 
                    $statuses = ['active' => __('active'), 'disabled' => __('inactive'), 'expired' => __('expired'), 'suspended' => __('suspended')];
                    echo $statuses[$account['status']] ?? $account['status'];
                    ?>
                </span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('expiry_date'); ?></div>
            <div class="stat-value" style="font-size: 1.1rem; direction: ltr; text-align: <?php echo langDir() === 'rtl' ? 'right' : 'left'; ?>;">
                <?php echo $account['plan_expires_at'] ? formatDate($account['plan_expires_at']) : '<span class="text-muted">' . __('unlimited_no_expiry') . '</span>'; ?>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('simultaneous_allowed'); ?></div>
            <div class="stat-value"><?php echo $account['plan_id'] ? $account['simultaneous_use'] : '۱'; ?></div>
        </div>
    </div>

    <!-- نمایش نمودار و میزان مصرف ترافیک -->
    <div style="background: var(--bg-body); border-radius: var(--radius-md); padding: 16px; margin-bottom: 24px; border: 1px solid var(--border-color);">
        <h4 style="margin-top: 0; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center;">
            <span><?php echo __('this_period_usage'); ?></span>
            <span class="mono" style="font-size: 0.9rem; color: var(--text-muted);">
                <?php echo formatMB($usedTotal); ?> <?php echo __('from'); ?> <?php echo $limit ? formatMB($limit) : __('unlimited'); ?>
            </span>
        </h4>
        <?php if ($limit !== null): ?>
            <?php $barClass = $percent >= 100 ? 'danger' : ($percent >= 85 ? 'warning' : ''); ?>
            <div class="signal-bar" style="height: 12px; border-radius: 6px; background: var(--border-color); overflow: hidden; margin-bottom: 8px;">
                <div class="signal-bar-fill <?php echo $barClass; ?>" style="width: <?php echo min(100, $percent); ?>%; height: 100%;"></div>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 0.85rem; color: var(--text-muted);">
                <span><?php echo __('upload_label'); ?><?php echo formatMB($account['used_upload_mb']); ?></span>
                <span><?php echo __('download_label'); ?><?php echo formatMB($account['used_download_mb']); ?></span>
                <span><?php echo __('usage_pct'); ?><?php echo round($percent, 1); ?>%</span>
            </div>
        <?php else: ?>
            <div style="font-size: 0.88rem; color: var(--text-muted); display: flex; gap: 24px;">
                <span><?php echo __("upload_used_label"); ?> <strong class="mono"><?php echo formatMB($account['used_upload_mb']); ?></strong></span>
                <span><?php echo __("download_used_label"); ?> <strong class="mono"><?php echo formatMB($account['used_download_mb']); ?></strong></span>
            </div>
        <?php endif; ?>
    </div>

    <!-- فرم‌های مدیریت عملیات پلن -->
    <div class="form-row" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px; align-items: start;">
        
        <!-- کارت تمدید پلن فعلی -->
        <?php if ($account['plan_id']): ?>
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 12px; color: var(--success); display: flex; align-items: center; gap: 8px;">
                <?php echo icon('refresh'); ?> <?php echo __("renew_current_plan"); ?>
            </h3>
            <p style="font-size: 0.88rem; color: var(--text-muted); margin-bottom: 16px; line-height: 1.6;">
                با زدن دکمه زیر، مدت اعتبار پلن فعلی (<strong style="color: var(--text-body);"><?php echo e($account['plan_name']); ?></strong>) از همین لحظه مجدداً به مدت <strong style="color: var(--text-body);"><?php echo $account['duration_days'] > 0 ? $account['duration_days'] . __('days') : __('unlimited'); ?></strong> تمدید خواهد شد.
            </p>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="renew">
                <input type="hidden" name="account_id" value="<?php echo $accountId; ?>">
                
                <div class="form-group form-check" style="margin-bottom: 18px;">
                    <input type="checkbox" name="reset_traffic" id="reset_traffic_renew" value="1" checked>
                    <label for="reset_traffic_renew"><?php echo __('reset_user_traffic'); ?></label>
                    <div class="form-hint"><?php echo __('reset_traffic_hint'); ?></div>
                </div>

                <button type="submit" class="btn btn-success" style="width: 100%; justify-content: center; font-weight: bold;">
                    <?php echo __("confirm_renew_plan"); ?>
                </button>
            </form>
        </div>
        <?php endif; ?>

        <!-- کارت تغییر پلن کاربر -->
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 12px; color: var(--primary); display: flex; align-items: center; gap: 8px;">
                <?php echo icon('package'); ?> <?php echo __("assign_change_plan"); ?>
            </h3>
            <p style="font-size: 0.88rem; color: var(--text-muted); margin-bottom: 16px; line-height: 1.6;">
                <?php echo __e("change_plan_hint"); ?>
            </p>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="change_plan">
                <input type="hidden" name="account_id" value="<?php echo $accountId; ?>">

                <div class="form-group">
                    <label class="form-label"><?php echo __('select_new_plan'); ?></label>
                    <select name="new_plan_id" class="form-control" required>
                        <option value=""><?php echo __('select_plan_dash'); ?></option>
                        <?php foreach ($plans as $p): ?>
                            <option value="<?php echo $p['id']; ?>" <?php echo $p['id'] === (int)$account['plan_id'] ? 'disabled style="color: gray;"' : ''; ?>>
                                <?php echo e($p['name']); ?> 
                                (<?php echo $p['duration_days'] > 0 ? $p['duration_days'] . __('days') : __('unlimited'); ?> / 
                                <?php 
                                if ($p['total_limit_mb']) echo formatMB($p['total_limit_mb']) . __('total_volume');
                                elseif ($p['upload_limit_mb'] || $p['download_limit_mb']) echo '↑' . formatMB($p['upload_limit_mb']) . ' / ↓' . formatMB($p['download_limit_mb']);
                                else echo __('no_volume_limit');
                                ?>)
                                <?php echo $p['id'] === (int)$account['plan_id'] ? __('current_plan_suffix') : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group form-check" style="margin-bottom: 18px;">
                    <input type="checkbox" name="reset_traffic" id="reset_traffic_change" value="1" checked>
                    <label for="reset_traffic_change"><?php echo __('reset_user_traffic'); ?></label>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center; font-weight: bold;">
                    <?php echo __("apply_new_plan"); ?>
                </button>
            </form>
        </div>

        <!-- کارت عملیات ویژه و کمکی -->
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 12px; color: var(--danger); display: flex; align-items: center; gap: 8px;">
                <?php echo icon('alert-triangle'); ?> <?php echo __("side_operations"); ?>
            </h3>
            <p style="font-size: 0.88rem; color: var(--text-muted); margin-bottom: 20px; line-height: 1.6;">
                <?php echo __e("side_operations_desc"); ?>
            </p>

            <div class="btn-group" style="flex-direction: column; gap: 12px; width: 100%;">
                <!-- صفر کردن مصرف ترافیک به تنهایی -->
                <form method="POST" style="width: 100%;" data-confirm="<?php echo __e('reset_traffic_only_confirm'); ?>">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="reset_only">
                    <input type="hidden" name="account_id" value="<?php echo $accountId; ?>">
                    <button type="submit" class="btn btn-secondary" style="width: 100%; justify-content: center; border-color: var(--warning); color: var(--warning);">
                        <?php echo icon('refresh'); ?> <?php echo __("reset_traffic_only"); ?>
                    </button>
                </form>

                <!-- لغو پلن (بدون پلن کردن) -->
                <?php if ($account['plan_id']): ?>
                <form method="POST" style="width: 100%;" data-confirm="<?php echo __e('clear_plan_confirm'); ?>">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="clear_plan">
                    <input type="hidden" name="account_id" value="<?php echo $accountId; ?>">
                    <button type="submit" class="btn btn-danger" style="width: 100%; justify-content: center;">
                        <?php echo icon('logout'); ?> <?php echo __("cancel_clear_plan_full"); ?>
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
