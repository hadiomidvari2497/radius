<?php
/**
 * pages/renew_plan.php
 * مدیریت اختصاصی و کامل پلن و تمدید دوره برای هر کاربر به صورت مجزا.
 */

require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/radius_sync.php';
require_once __DIR__ . '/../includes/account_view.php';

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

$summary = accountSummary($account);
$volume = static function (array $plan): string {
    if ($plan['total_limit_mb']) {
        return formatMB((float) $plan['total_limit_mb']);
    }
    if ($plan['upload_limit_mb'] || $plan['download_limit_mb']) {
        return '↑' . formatMB($plan['upload_limit_mb']) . ' ↓' . formatMB($plan['download_limit_mb']);
    }
    return __('unlimited');
};
$newDate = static fn(int $days): string => $days > 0 ? formatDate(date('Y-m-d H:i:s', strtotime("+{$days} days"))) : __('unlimited_no_expiry');
$losing = $summary['days_left'] !== null && $summary['days_left'] > 0 ? $summary['days_left'] : 0;

require_once __DIR__ . '/../includes/layout_header.php';
?>
<link rel="stylesheet" href="<?php echo e(APP_BASE_URL . '/assets/css/manage.css?v=' . (int) @filemtime(__DIR__ . '/../assets/css/manage.css')); ?>">
<div class="mx">
    <a class="mx-back" href="<?php echo APP_BASE_URL; ?>/pages/account_detail.php?id=<?php echo $accountId; ?>"><?php echo __('account_details') . e($account['username']); ?></a>

    <header class="mx-panel mx-hero">
        <span class="mx-avatar" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($account['username'], 0, 1))); ?></span>
        <div class="mx-id">
            <h2><span dir="ltr"><?php echo e($account['username']); ?></span> <?php echo accountStatusBadge($summary['status']); ?></h2>
            <p><?php echo e($account['full_name'] ?: __('no_full_name')); ?> · <?php echo e($account['plan_name'] ?: __('no_plan_label')); ?></p>
        </div>
    </header>

    <?php renderAccountMeters($account, $summary); ?>

    <?php if ($losing > 0): ?><p class="mx-warning"><?php echo __('mx_lose_days', ['n' => $losing]); ?></p><?php endif; ?>

    <?php if ($account['plan_id']): ?>
    <form method="POST" class="mx-panel mx-renew" data-confirm="<?php echo __e('mx_renew_ask'); ?>">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="renew">
        <input type="hidden" name="account_id" value="<?php echo $accountId; ?>">
        <div>
            <h3><?php echo __('renew_current_plan'); ?></h3>
            <p><?php echo e($account['plan_name']); ?> · <?php echo __('mx_new_expiry'); ?> <b><bdi dir="auto"><?php echo e($newDate((int) $account['duration_days'])); ?></bdi></b></p>
        </div>
        <label class="mx-check"><input type="checkbox" name="reset_traffic" value="1" checked> <?php echo __('reset_user_traffic'); ?></label>
        <button type="submit" class="btn btn-success"><?php echo __('confirm_renew_plan'); ?></button>
    </form>
    <?php endif; ?>

    <form method="POST" class="mx-panel" data-confirm="<?php echo __e('mx_change_ask'); ?>">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="change_plan">
        <input type="hidden" name="account_id" value="<?php echo $accountId; ?>">
        <h3><?php echo __('assign_change_plan'); ?></h3>
        <fieldset class="mx-options">
            <legend class="mx-sr"><?php echo __('select_new_plan'); ?></legend>
            <?php foreach ($plans as $p): ?>
                <?php $current = (int) $p['id'] === (int) $account['plan_id']; ?>
                <label class="mx-option">
                    <input type="radio" name="new_plan_id" value="<?php echo (int) $p['id']; ?>" required<?php echo $current ? ' disabled' : ''; ?>>
                    <span>
                        <strong><?php echo e($p['name']); ?><?php echo $current ? ' ' . e(__('current_plan_suffix')) : ''; ?></strong>
                        <b dir="ltr"><?php echo e($volume($p)); ?></b>
                        <small><?php echo $p['duration_days'] > 0 ? (int) $p['duration_days'] . __('days') : __('unlimited'); ?> · <?php echo __('simultaneous_use'); ?>: <?php echo (int) $p['simultaneous_use']; ?></small>
                        <small><?php echo __('mx_new_expiry'); ?> <bdi dir="auto"><?php echo e($newDate((int) $p['duration_days'])); ?></bdi></small>
                    </span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <div class="mx-submit">
            <label class="mx-check"><input type="checkbox" name="reset_traffic" value="1" checked> <?php echo __('reset_user_traffic'); ?></label>
            <button type="submit" class="btn btn-primary"><?php echo __('apply_new_plan'); ?></button>
        </div>
    </form>

    <section class="mx-panel mx-zone">
        <div>
            <h3><?php echo __('side_operations'); ?></h3>
            <p><?php echo __('side_operations_desc'); ?></p>
        </div>
        <div class="mx-actions">
            <form method="POST" data-confirm="<?php echo __e('reset_traffic_only_confirm'); ?>">
                <?php echo csrfField(); ?><input type="hidden" name="action" value="reset_only"><input type="hidden" name="account_id" value="<?php echo $accountId; ?>">
                <button type="submit" class="btn btn-warning"><?php echo __('reset_traffic_only'); ?></button>
            </form>
            <?php if ($account['plan_id']): ?>
            <form method="POST" data-confirm="<?php echo __e('clear_plan_confirm'); ?>">
                <?php echo csrfField(); ?><input type="hidden" name="action" value="clear_plan"><input type="hidden" name="account_id" value="<?php echo $accountId; ?>">
                <button type="submit" class="btn btn-danger"><?php echo __('cancel_clear_plan_full'); ?></button>
            </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<script src="<?php echo e(APP_BASE_URL . '/assets/js/manage.js?v=' . (int) @filemtime(__DIR__ . '/../assets/js/manage.js')); ?>"></script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
