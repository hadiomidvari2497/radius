<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/radius_attrs.php';
require_once __DIR__ . '/../includes/radius_sync.php';

$pageTitle = __('manage_accounts');
$panelDb = getPanelDB();
$ownerFilter = ownershipFilter('a');

// ---------------------------------------------------------------------
// پردازش فرم‌های POST (افزودن / ویرایش / حذف / تغییر وضعیت)
// ---------------------------------------------------------------------
// بعد از هر عملیات، فیلترهای فعلی حفظ می‌شوند
$query = (string) ($_SERVER['QUERY_STRING'] ?? '');
$self = APP_BASE_URL . '/pages/accounts.php' . ($query !== '' ? '?' . $query : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage($self, __('invalid_request'), 'error');
    }

    $action = $_POST['action'] ?? '';

    // شناسه‌های عملیات گروهی به‌صورت رشته‌ی جداشده با کاما ارسال می‌شوند
    $_POST['account_ids'] = array_values(array_filter(array_map('intval', explode(',', (string) ($_POST['account_ids'] ?? '')))));

    // ---- افزودن اکانت جدید ----
    if ($action === 'create') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $fullName = trim($_POST['full_name'] ?? '');
        $mobile   = trim($_POST['mobile'] ?? '');
        $groupId  = !empty($_POST['group_id']) ? (int) $_POST['group_id'] : null;
        $planId   = !empty($_POST['plan_id']) ? (int) $_POST['plan_id'] : null;
        $note     = trim($_POST['note'] ?? '');
        if ($planId && !canUsePlan($planId)) redirectWithMessage($self, __('plan_not_available'), 'error');

        $quota = checkUserQuota();

        if ($username === '' || $password === '') {
            redirectWithMessage($self, __('username_password_required'), 'error');
        } elseif (!preg_match('/^[a-zA-Z0-9_.\-]{3,64}$/', $username)) {
            redirectWithMessage($self, __('username_format'), 'error');
        } elseif (!$quota['allowed']) {
            redirectWithMessage($self, __('quota_exceeded'), 'error');
        } else {
            try {
                $check = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u');
                $check->execute(['u' => $username]);
                if ($check->fetch()) {
                    redirectWithMessage($self, __('username_taken'), 'error');
                }

                $panelDb->beginTransaction();

                $insert = $panelDb->prepare(
                    'INSERT INTO accounts (username, owner_id, group_id, plan_id, full_name, mobile, note, status, plan_assigned_at, plan_expires_at)
                     VALUES (:username, :owner_id, :group_id, :plan_id, :full_name, :mobile, :note, "active", :assigned_at, :expires_at)'
                );

                $planExpiresAt = null;
                $assignedAt = null;
                if ($planId) {
                    $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
                    $planStmt->execute(['id' => $planId]);
                    $plan = $planStmt->fetch();
                    if ($plan) {
                        $assignedAt = date('Y-m-d H:i:s');
                        $planExpiresAt = $plan['duration_days'] > 0
                            ? date('Y-m-d H:i:s', strtotime("+{$plan['duration_days']} days"))
                            : null;
                    }
                }

                $insert->execute([
                    'username'    => $username,
                    'owner_id'    => $_SESSION['user_id'],
                    'group_id'    => $groupId,
                    'plan_id'     => $planId,
                    'full_name'   => $fullName,
                    'mobile'      => $mobile,
                    'note'        => $note,
                    'assigned_at' => $assignedAt,
                    'expires_at'  => $planExpiresAt,
                ]);
                $accountId = (int) $panelDb->lastInsertId();

                if ($planId) {
                    $hist = $panelDb->prepare(
                        'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb)
                         VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl)'
                    );
                    $hist->execute([
                        'aid' => $accountId, 'pid' => $planId, 'pname' => $plan['name'],
                        'by' => $_SESSION['user_id'], 'exp' => $planExpiresAt,
                        'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'],
                    ]);
                }

                $panelDb->commit();

                // سینک با دیتابیس RADIUS
                syncAccountToRadius($username, $password);

                // اعمال محدودیت اتصال هم‌زمان طبق پلن
                if ($planId && $plan) {
                    setSimultaneousUse($username, (int) $plan['simultaneous_use']);
                }

                // اعمال تاریخ انقضا در radcheck (attribute Expiration)
                setAccountExpiration($username, $planExpiresAt);

                $attrRows = [];
                foreach ((array) ($_POST['radius_attr'] ?? []) as $attrId => $attrVal) {
                    if ($attrVal !== '') {
                        $attrRows[] = ['attribute_id' => (int) $attrId, 'attr_value' => $attrVal];
                    }
                }
                if ($attrRows) {
                    saveAccountAttributes($accountId, $attrRows);
                }

                logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_created', 'account', $accountId, __('create_account_log'), null, [
                    'username' => $username, 'full_name' => $fullName, 'group_id' => $groupId,
                    'plan_id' => $planId, 'status' => 'active', 'plan_expires_at' => $planExpiresAt,
                ]);

                redirectWithMessage($self, __('account_created'), 'success');
            } catch (Throwable $e) {
                if ($panelDb->inTransaction()) $panelDb->rollBack();
                error_log('Account create failed: ' . $e->getMessage());
                redirectWithMessage($self, __('account_create_error'), 'error');
            }
        }
    }

    // ---- ویرایش اکانت ----
    if ($action === 'update') {
        $accountId = (int) ($_POST['account_id'] ?? 0);
        $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $accountId]);
        $account = $stmt->fetch();

        if (!$account || !canAccessAccount($account)) {
            redirectWithMessage($self, __('forbidden'), 'error');
        }

        $fullName = trim($_POST['full_name'] ?? '');
        $mobile   = trim($_POST['mobile'] ?? '');
        $groupId  = !empty($_POST['group_id']) ? (int) $_POST['group_id'] : null;
        $note     = trim($_POST['note'] ?? '');
        $newPassword = $_POST['password'] ?? '';
        $newPlanId = !empty($_POST['plan_id']) ? (int) $_POST['plan_id'] : null;
        if ($newPlanId && $newPlanId !== (int)$account['plan_id'] && !canUsePlan($newPlanId)) redirectWithMessage($self, __('plan_not_available'), 'error');

        try {
            $panelDb->beginTransaction();

            // اگر پلن تغییر کرده، تاریخچه را ثبت کن
            if ($newPlanId !== (int) $account['plan_id']) {
                $planExpiresAt = null;
                $plan = null;
                if ($newPlanId) {
                    $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
                    $planStmt->execute(['id' => $newPlanId]);
                    $plan = $planStmt->fetch();
                    if ($plan) {
                        $planExpiresAt = $plan['duration_days'] > 0
                            ? date('Y-m-d H:i:s', strtotime("+{$plan['duration_days']} days"))
                            : null;
                    }
                }

                $upd = $panelDb->prepare(
                    'UPDATE accounts SET plan_id = :pid, plan_assigned_at = NOW(), plan_expires_at = :exp WHERE id = :id'
                );
                $upd->execute(['pid' => $newPlanId, 'exp' => $planExpiresAt, 'id' => $accountId]);

                if ($newPlanId && $plan) {
                    $hist = $panelDb->prepare(
                        'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb)
                         VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl)'
                    );
                    $hist->execute([
                        'aid' => $accountId, 'pid' => $newPlanId, 'pname' => $plan['name'],
                        'by' => $_SESSION['user_id'], 'exp' => $planExpiresAt,
                        'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'],
                    ]);
                }
            }

            $upd = $panelDb->prepare(
                'UPDATE accounts SET full_name = :fn, mobile = :mb, group_id = :gid, note = :nt WHERE id = :id'
            );
            $upd->execute(['fn' => $fullName, 'mb' => $mobile, 'gid' => $groupId, 'nt' => $note, 'id' => $accountId]);

            $panelDb->commit();

            if ($newPassword !== '') {
                syncAccountToRadius($account['username'], $newPassword);
            }

            // همیشه Expiration و Simultaneous-Use را sync کن (نه فقط وقتی پلن تغییر کرده)
            // دلیل: ممکن است پلن قبلاً sync نشده باشد، یا مستقیماً تنظیمات پلن عوض شده باشد.
            // برای پیدا کردن پلن فعلی: اگه پلن الان تغییر کرده از $plan استفاده کن، وگرنه از دیتابیس بخون.
            if ($newPlanId !== (int) $account['plan_id']) {
                // پلن عوض شده - از متغیرهای محاسبه‌شده بالا استفاده کن
                if ($newPlanId && isset($plan) && $plan) {
                    setSimultaneousUse($account['username'], (int) $plan['simultaneous_use']);
                    setAccountExpiration($account['username'], $planExpiresAt);
                } else {
                    // پلن حذف شده
                    setSimultaneousUse($account['username'], 1);
                    setAccountExpiration($account['username'], null);
                }
            } else {
                // پلن تغییر نکرده ولی باز هم sync می‌کنیم (برای اطمینان از یکپارچگی)
                if ($account['plan_id']) {
                    $currentPlanStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
                    $currentPlanStmt->execute(['id' => $account['plan_id']]);
                    $currentPlan = $currentPlanStmt->fetch();
                    if ($currentPlan) {
                        setSimultaneousUse($account['username'], (int) $currentPlan['simultaneous_use']);
                    }
                    // انقضا رو از دیتابیس پنل می‌خونیم (چون پلن عوض نشده پس همون قبلیه)
                    $currentExpiresStmt = $panelDb->prepare('SELECT plan_expires_at FROM accounts WHERE id = :id');
                    $currentExpiresStmt->execute(['id' => $accountId]);
                    $currentExpires = $currentExpiresStmt->fetchColumn();
                    setAccountExpiration($account['username'], $currentExpires ?: null);
                } else {
                    // اکانت اصلاً پلن ندارد
                    setSimultaneousUse($account['username'], 1);
                    setAccountExpiration($account['username'], null);
                }
            }

            $afterStmt = $panelDb->prepare('SELECT username, full_name, group_id, plan_id, status, plan_expires_at FROM accounts WHERE id = :id');
            $afterStmt->execute(['id' => $accountId]);
            $after = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $before = array_intersect_key($account, array_flip(['username', 'full_name', 'group_id', 'plan_id', 'status', 'plan_expires_at']));
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_updated', 'account', $accountId, __('log_edit_account', ['username' => $account['username']]), $before, $after);
            redirectWithMessage($self, __('account_updated'), 'success');
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            error_log('Account update failed: ' . $e->getMessage());
            redirectWithMessage($self, __('update_error'), 'error');
        }
    }

    // ---- تغییر وضعیت فعال/غیرفعال ----
    if ($action === 'toggle_status') {
        $accountId = (int) ($_POST['account_id'] ?? 0);
        $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $accountId]);
        $account = $stmt->fetch();

        if (!$account || !canAccessAccount($account)) {
            redirectWithMessage($self, __('forbidden'), 'error');
        }

        $newStatus = $account['status'] === 'disabled' ? 'active' : 'disabled';
        $upd = $panelDb->prepare('UPDATE accounts SET status = :status WHERE id = :id');
        $upd->execute(['status' => $newStatus, 'id' => $accountId]);

        setAccountRadiusEnabled($account['username'], $newStatus === 'active');

        logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_status_changed', 'account', $accountId, __('status_changed_to'),
            ['status' => $account['status']], ['status' => $newStatus]);
        redirectWithMessage($self, __('account_status_changed'), 'success');
    }

    // ---- حذف اکانت ----
    if ($action === 'delete') {
        $accountId = (int) ($_POST['account_id'] ?? 0);
        $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $accountId]);
        $account = $stmt->fetch();

        if (!$account || !canAccessAccount($account) || !canDeleteAccounts()) {
            redirectWithMessage($self, __('no_delete_permission'), 'error');
        }

        $panelDb->prepare('DELETE FROM accounts WHERE id = :id')->execute(['id' => $accountId]);
        removeAccountFromRadius($account['username']);

        $before = array_intersect_key($account, array_flip(['username', 'full_name', 'group_id', 'plan_id', 'status', 'plan_expires_at']));
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_deleted', 'account', $accountId, __('log_delete_account', ['username' => $account['username']]), $before, null);
        redirectWithMessage($self, __('account_deleted'), 'success');
    }

    // ---- عملیات گروهی (Batch Operations) ----
    if ($action === 'batch_renew' && !empty($_POST['account_ids'] ?? [])) {
        $ids = array_map('intval', $_POST['account_ids']);
        $counts = ['success' => 0, 'fail' => 0];
        foreach ($ids as $aid) {
            $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
            $stmt->execute(['id' => $aid]);
            $acc = $stmt->fetch();
            if (!$acc || !canAccessAccount($acc) || !$acc['plan_id']) { $counts['fail']++; continue; }

            $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
            $planStmt->execute(['id' => $acc['plan_id']]);
            $plan = $planStmt->fetch();
            if (!$plan || !canUsePlan((int)$acc['plan_id'])) { $counts['fail']++; continue; }

            $newExpiresAt = $plan['duration_days'] > 0
                ? date('Y-m-d H:i:s', strtotime("+{$plan['duration_days']} days")) : null;

            try {
                $panelDb->beginTransaction();
                $panelDb->prepare(
                    'UPDATE accounts SET plan_assigned_at = NOW(), plan_expires_at = :exp, status = "active", used_upload_mb = 0, used_download_mb = 0 WHERE id = :id'
                )->execute(['exp' => $newExpiresAt, 'id' => $aid]);
                $panelDb->prepare(
                    'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb, note)
                     VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl, :note)'
                )->execute(['aid' => $aid, 'pid' => $plan['id'], 'pname' => $plan['name'], 'by' => $_SESSION['user_id'],
                    'exp' => $newExpiresAt, 'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'], 'note' => __('log_bulk_renew')]);
                $panelDb->commit();
                setSimultaneousUse($acc['username'], (int)$plan['simultaneous_use']);
                setAccountExpiration($acc['username'], $newExpiresAt);
                setAccountRadiusEnabled($acc['username'], true);
                $counts['success']++;
            } catch (Throwable $e) {
                if ($panelDb->inTransaction()) $panelDb->rollBack();
                $counts['fail']++;
            }
        }
        redirectWithMessage($self,
            __('bulk_renewed_msg', ['success' => $counts['success'], 'fail' => $counts['fail']]),
            $counts['fail'] ? 'warning' : 'success');
    }

    if ($action === 'batch_toggle' && !empty($_POST['account_ids'] ?? [])) {
        $ids = array_map('intval', $_POST['account_ids']);
        $newStatus = ($_POST['batch_status'] ?? '') === 'disabled' ? 'disabled' : 'active';
        $count = 0;
        foreach ($ids as $aid) {
            $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
            $stmt->execute(['id' => $aid]);
            $acc = $stmt->fetch();
            if (!$acc || !canAccessAccount($acc)) continue;
            $panelDb->prepare('UPDATE accounts SET status = :s WHERE id = :id')->execute(['s' => $newStatus, 'id' => $aid]);
            setAccountRadiusEnabled($acc['username'], $newStatus === 'active');
            $count++;
        }
        redirectWithMessage($self, __('bulk_status_changed'), 'success');
    }

    if ($action === 'batch_delete' && !empty($_POST['account_ids'] ?? []) && canDeleteAccounts()) {
        $ids = array_map('intval', $_POST['account_ids']);
        $count = 0;
        foreach ($ids as $aid) {
            $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
            $stmt->execute(['id' => $aid]);
            $acc = $stmt->fetch();
            if (!$acc || !canAccessAccount($acc)) continue;
            $panelDb->prepare('DELETE FROM accounts WHERE id = :id')->execute(['id' => $aid]);
            removeAccountFromRadius($acc['username']);
            $count++;
        }
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'accounts_batch_deleted', 'account', null, __('bulk_delete_log'));
        redirectWithMessage($self, __('bulk_deleted'), 'success');
    }

    if ($action === 'batch_assign_plan' && !empty($_POST['account_ids'] ?? [])) {
        $ids = array_map('intval', $_POST['account_ids']);
        $newPlanId = !empty($_POST['batch_plan_id']) ? (int)$_POST['batch_plan_id'] : null;
        if (!$newPlanId) { redirectWithMessage($self, __('no_plan_selected'), 'error'); }
        $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
        $planStmt->execute(['id' => $newPlanId]);
        $plan = $planStmt->fetch();
        if (!$plan) { redirectWithMessage($self, __('plan_not_found'), 'error'); }
        if (!canUsePlan($newPlanId)) redirectWithMessage($self, __('plan_not_available'), 'error');
        $planExpiresAt = $plan['duration_days'] > 0 ? date('Y-m-d H:i:s', strtotime("+{$plan['duration_days']} days")) : null;
        $count = 0;
        foreach ($ids as $aid) {
            $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
            $stmt->execute(['id' => $aid]);
            $acc = $stmt->fetch();
            if (!$acc || !canAccessAccount($acc)) continue;
            try {
                $panelDb->beginTransaction();
                $panelDb->prepare(
                    'UPDATE accounts SET plan_id = :pid, plan_assigned_at = NOW(), plan_expires_at = :exp, status = "active", used_upload_mb = 0, used_download_mb = 0 WHERE id = :id'
                )->execute(['pid' => $newPlanId, 'exp' => $planExpiresAt, 'id' => $aid]);
                $panelDb->prepare(
                    'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb, note)
                     VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl, :note)'
                )->execute(['aid' => $aid, 'pid' => $plan['id'], 'pname' => $plan['name'], 'by' => $_SESSION['user_id'],
                    'exp' => $planExpiresAt, 'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'], 'note' => __('log_bulk_assign')]);
                $panelDb->commit();
                setSimultaneousUse($acc['username'], (int)$plan['simultaneous_use']);
                setAccountExpiration($acc['username'], $planExpiresAt);
                setAccountRadiusEnabled($acc['username'], true);
                $count++;
            } catch (Throwable $e) {
                if ($panelDb->inTransaction()) $panelDb->rollBack();
            }
        }
        redirectWithMessage($self, __('bulk_assign_plan_msg', ['plan' => $plan['name'], 'count' => $count]), 'success');
    }
}

$groups = getOwnGroups();
$defaultAttrs = getDefaultAttributes();
$plans = getAssignablePlans();
$quotaInfo = checkUserQuota();

require_once __DIR__ . '/../includes/layout_header.php';
?>

<?php
$canCreate = isAdmin() || $quotaInfo['allowed'];
$asset = static function (string $path): string {
    return e(APP_BASE_URL . '/' . $path . '?v=' . (int) @filemtime(__DIR__ . '/../' . $path));
};
?>
<link rel="stylesheet" href="<?php echo $asset('assets/css/accounts.css'); ?>">
<div class="acx" id="acx" data-base="<?php echo e(APP_BASE_URL); ?>" data-admin="<?php echo isAdmin() ? '1' : '0'; ?>"
     data-delete="<?php echo canDeleteAccounts() ? '1' : '0'; ?>" data-lang="<?php echo currentLang() === 'fa' ? 'fa-IR' : 'en-US'; ?>">
    <div class="acx-top">
        <p>
            <?php if (!isAdmin() && $quotaInfo['quota'] !== null): ?>
                <?php echo __('quota_used_of', ['used' => $quotaInfo['used'], 'quota' => $quotaInfo['quota']]); ?>
            <?php endif; ?>
        </p>
        <div class="acx-row">
            <a class="btn btn-secondary" href="<?php echo e(APP_BASE_URL); ?>/pages/bulk_create.php"><?php echo __('dx_bulk'); ?></a>
            <?php if ($canCreate): ?>
                <button class="btn btn-primary" data-modal-open="modal-create"><?php echo __('add_account'); ?></button>
            <?php else: ?>
                <button class="btn btn-secondary" disabled title="<?php echo __e('quota_full'); ?>"><?php echo __('add_account'); ?></button>
            <?php endif; ?>
        </div>
    </div>

    <div class="acx-chips" role="group" aria-label="<?php echo __e('all_statuses'); ?>">
        <?php foreach (['' => __('all_statuses'), 'active' => __('active_label'), 'suspended' => __('suspended_label'), 'expired' => __('expired_label'), 'disabled' => __('disabled_label')] as $key => $label): ?>
            <button type="button" class="acx-chip is-<?php echo $key ?: 'all'; ?>" data-status="<?php echo $key; ?>" aria-pressed="false">
                <span><?php echo e($label); ?></span><b data-count="<?php echo $key ?: 'all'; ?>">–</b>
            </button>
        <?php endforeach; ?>
    </div>

    <section class="acx-panel">
        <div class="acx-filters">
            <input type="search" id="filter-search" class="form-control" placeholder="<?php echo __e('search_placeholder'); ?>  ( / )" aria-label="<?php echo __e('search_placeholder'); ?>">
            <select id="filter-group" class="form-control">
                <option value=""><?php echo __('all_groups'); ?></option>
                <?php foreach ($groups as $g): ?><option value="<?php echo (int) $g['id']; ?>"><?php echo e($g['name']); ?></option><?php endforeach; ?>
            </select>
            <select id="filter-expiry" class="form-control">
                <option value=""><?php echo __('expiry_all'); ?></option>
                <option value="3days"><?php echo __('in_3_days'); ?></option>
                <option value="7days"><?php echo __('in_7_days'); ?></option>
                <option value="expired"><?php echo __('expired_short'); ?></option>
            </select>
            <select id="filter-usage" class="form-control">
                <option value=""><?php echo __('usage_all'); ?></option>
                <option value="over50"><?php echo __('over_50'); ?></option>
                <option value="over85"><?php echo __('over_85'); ?></option>
                <option value="over100"><?php echo __('100_full'); ?></option>
            </select>
            <select id="filter-sort" class="form-control">
                <option value=""><?php echo __('acx_sort_new'); ?></option>
                <option value="expiry"><?php echo __('acx_sort_expiry'); ?></option>
                <option value="usage"><?php echo __('acx_sort_usage'); ?></option>
                <option value="username"><?php echo __('acx_sort_name'); ?></option>
            </select>
            <button type="button" class="btn btn-secondary btn-sm" id="acx-reset" hidden><?php echo __('acx_reset'); ?></button>
        </div>

        <div class="acx-head">
            <label><input type="checkbox" id="select-all"> <?php echo __('acx_select_page'); ?></label>
            <span id="acx-found"></span>
        </div>
        <ul class="acx-list" id="acx-list" aria-busy="true"><li class="acx-empty"><?php echo __('loading'); ?></li></ul>
        <nav class="acx-pager" id="acx-pager" hidden>
            <button type="button" class="btn btn-secondary btn-sm" data-page="-1"><?php echo __('acx_prev'); ?></button>
            <span></span>
            <button type="button" class="btn btn-secondary btn-sm" data-page="1"><?php echo __('acx_next'); ?></button>
        </nav>
    </section>

    <div class="acx-bulk" id="acx-bulk" hidden>
        <strong><span id="batch-count">0</span> <?php echo __('count_selected'); ?></strong>
        <button type="button" class="btn btn-success btn-sm" data-batch="batch_renew" data-ask="bulk_renew_confirm"><?php echo __('renew_reset'); ?></button>
        <span class="acx-row">
            <select id="acx-plan" class="form-control" aria-label="<?php echo __e('assign_plan'); ?>">
                <option value=""><?php echo __('assign_plan'); ?></option>
                <?php foreach ($plans as $pp): ?><option value="<?php echo (int) $pp['id']; ?>"><?php echo e($pp['name']); ?></option><?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-primary btn-sm" data-batch="batch_assign_plan" data-ask="bulk_assign_confirm"><?php echo __('apply_plan'); ?></button>
        </span>
        <button type="button" class="btn btn-secondary btn-sm" data-batch="batch_toggle" data-status="active" data-ask="bulk_enable_confirm"><?php echo __('enable_label'); ?></button>
        <button type="button" class="btn btn-warning btn-sm" data-batch="batch_toggle" data-status="disabled" data-ask="bulk_disable_confirm"><?php echo __('disable_label'); ?></button>
        <?php if (canDeleteAccounts()): ?>
            <button type="button" class="btn btn-danger btn-sm" data-batch="batch_delete" data-ask="bulk_delete_confirm"><?php echo __('bulk_delete'); ?></button>
        <?php endif; ?>
        <button type="button" class="btn btn-secondary btn-sm" id="acx-clear"><?php echo __('deselect'); ?></button>
    </div>

    <form method="POST" id="acx-form" hidden>
        <?php echo csrfField(); ?>
        <input type="hidden" name="action">
        <input type="hidden" name="account_id">
        <input type="hidden" name="account_ids">
        <input type="hidden" name="batch_status">
        <input type="hidden" name="batch_plan_id">
    </form>
</div>

<!-- ---- Modal: ساخت اکانت جدید ---- -->
<div class="modal-overlay" id="modal-create">
    <div class="modal-box">
        <div class="modal-box-header">
            <h3><?php echo __('create_new_account'); ?></h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create">

            <div class="form-tabs">
                <button type="button" class="form-tab-btn active" data-tab-group="create" data-tab="tab-create-main" onclick="switchFormTab('tab-create-main','create')"><?php echo __('basic_info'); ?></button>
                <button type="button" class="form-tab-btn" data-tab-group="create" data-tab="tab-create-attrs" onclick="switchFormTab('tab-create-attrs','create')"><?php echo __('radius_attributes'); ?></button>
            </div>

            <div class="form-tab-panel active" data-tab-group="create" id="tab-create-main">

            <div class="form-group">
                <label class="form-label"><?php echo __('username_req'); ?></label>
                <div style="display:flex; gap:8px;">
                    <input type="text" name="username" id="create-username" class="form-control" required pattern="[a-zA-Z0-9_.\-]{3,64}" placeholder="<?php echo __e('username_example'); ?>" style="flex:1;">
                    <button type="button" class="btn btn-secondary btn-sm" data-random="user" title="<?php echo __e('acx_random'); ?>">🎲</button>
                </div>
                <div class="form-hint"><?php echo __('username_charset'); ?></div>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('password_req'); ?></label>
                <div style="display:flex; gap:8px;">
                    <input type="text" name="password" id="create-password" class="form-control" required placeholder="<?php echo __e('internet_password'); ?>" style="flex:1;">
                    <button type="button" class="btn btn-secondary btn-sm" data-random="pass" title="<?php echo __e('acx_random'); ?>">🎲</button>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label"><?php echo __('full_name_label'); ?></label>
                    <input type="text" name="full_name" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('mobile_label'); ?></label>
                    <input type="text" name="mobile" class="form-control">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label"><?php echo __('group'); ?></label>
                    <select name="group_id" class="form-control">
                        <option value=""><?php echo __('no_group'); ?></option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?php echo $g['id']; ?>"><?php echo e($g['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('plan'); ?></label>
                    <select name="plan_id" class="form-control">
                        <option value=""><?php echo __('no_plan_label'); ?></option>
                        <?php foreach ($plans as $p): ?>
                            <option value="<?php echo $p['id']; ?>"><?php echo e($p['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            </div>

            <div class="form-tab-panel" data-tab-group="create" id="tab-create-attrs">
                <div class="form-group">
                    <label class="form-label"><?php echo __('radius_attributes'); ?></label>
                    <div id="create-radius-attrs" style="border:1px solid var(--border-color); border-radius:8px; padding:10px;">
                        <?php if (empty($defaultAttrs)): ?>
                            <div class="form-hint"><?php echo __('no_attributes_defined'); ?></div>
                        <?php else: ?>
                        <?php foreach ($defaultAttrs as $attr): ?>
                        <div class="attr-row" style="display:flex; gap:8px; margin-bottom:6px; align-items:center;">
                            <span style="min-width:150px; font-size:0.8rem; font-weight:600;" title="<?php echo e($attr['description'] ?? ''); ?>"><?php echo e($attr['name']); ?></span>
                            <input type="<?php echo attrTypeToInputType($attr['attr_type']); ?>" name="radius_attr[<?php echo $attr['id']; ?>]" class="form-control" style="flex:1;" placeholder="<?php echo e($attr['description'] ?? $attr['attr_type']); ?>">
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="form-hint" style="margin-top:4px;">می‌توانید attributeهای بیشتر را از صفحه <a href="attributes.php" target="_blank"><?php echo __('manage_attributes'); ?></a> اضافه کنید.</div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label"><?php echo __('note'); ?></label>
                <textarea name="note" class="form-control" rows="2"></textarea>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('create_account_label'); ?></button>
        </form>
    </div>
</div>


<script src="<?php echo $asset('assets/js/accounts.js'); ?>"></script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>

