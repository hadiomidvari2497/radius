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
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('invalid_request'), 'error');
    }

    $action = $_POST['action'] ?? '';

    // ---- افزودن اکانت جدید ----
    if ($action === 'create') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $fullName = trim($_POST['full_name'] ?? '');
        $mobile   = trim($_POST['mobile'] ?? '');
        $groupId  = !empty($_POST['group_id']) ? (int) $_POST['group_id'] : null;
        $planId   = !empty($_POST['plan_id']) ? (int) $_POST['plan_id'] : null;
        $note     = trim($_POST['note'] ?? '');
        if ($planId && !canUsePlan($planId)) redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('plan_not_available'), 'error');

        $quota = checkUserQuota();

        if ($username === '' || $password === '') {
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('username_password_required'), 'error');
        } elseif (!preg_match('/^[a-zA-Z0-9_.\-]{3,64}$/', $username)) {
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('username_format'), 'error');
        } elseif (!$quota['allowed']) {
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('quota_exceeded'), 'error');
        } else {
            try {
                $check = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u');
                $check->execute(['u' => $username]);
                if ($check->fetch()) {
                    redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('username_taken'), 'error');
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

                logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_created', 'account', $accountId, __('create_account_log'), null, [
                    'username' => $username, 'full_name' => $fullName, 'group_id' => $groupId,
                    'plan_id' => $planId, 'status' => 'active', 'plan_expires_at' => $planExpiresAt,
                ]);

                redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('account_created'), 'success');
            } catch (Throwable $e) {
                if ($panelDb->inTransaction()) $panelDb->rollBack();
                error_log('Account create failed: ' . $e->getMessage());
                redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('account_create_error'), 'error');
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
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('forbidden'), 'error');
        }

        $fullName = trim($_POST['full_name'] ?? '');
        $mobile   = trim($_POST['mobile'] ?? '');
        $groupId  = !empty($_POST['group_id']) ? (int) $_POST['group_id'] : null;
        $note     = trim($_POST['note'] ?? '');
        $newPassword = $_POST['password'] ?? '';
        $newPlanId = !empty($_POST['plan_id']) ? (int) $_POST['plan_id'] : null;
        if ($newPlanId && $newPlanId !== (int)$account['plan_id'] && !canUsePlan($newPlanId)) redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('plan_not_available'), 'error');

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
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('account_updated'), 'success');
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            error_log('Account update failed: ' . $e->getMessage());
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('update_error'), 'error');
        }
    }

    // ---- تغییر وضعیت فعال/غیرفعال ----
    if ($action === 'toggle_status') {
        $accountId = (int) ($_POST['account_id'] ?? 0);
        $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $accountId]);
        $account = $stmt->fetch();

        if (!$account || !canAccessAccount($account)) {
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('forbidden'), 'error');
        }

        $newStatus = $account['status'] === 'disabled' ? 'active' : 'disabled';
        $upd = $panelDb->prepare('UPDATE accounts SET status = :status WHERE id = :id');
        $upd->execute(['status' => $newStatus, 'id' => $accountId]);

        setAccountRadiusEnabled($account['username'], $newStatus === 'active');

        logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_status_changed', 'account', $accountId, __('status_changed_to'),
            ['status' => $account['status']], ['status' => $newStatus]);
        redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('account_status_changed'), 'success');
    }

    // ---- حذف اکانت ----
    if ($action === 'delete') {
        $accountId = (int) ($_POST['account_id'] ?? 0);
        $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $accountId]);
        $account = $stmt->fetch();

        if (!$account || !canAccessAccount($account) || !canDeleteAccounts()) {
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('no_delete_permission'), 'error');
        }

        $panelDb->prepare('DELETE FROM accounts WHERE id = :id')->execute(['id' => $accountId]);
        removeAccountFromRadius($account['username']);

        $before = array_intersect_key($account, array_flip(['username', 'full_name', 'group_id', 'plan_id', 'status', 'plan_expires_at']));
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_deleted', 'account', $accountId, __('log_delete_account', ['username' => $account['username']]), $before, null);
        redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('account_deleted'), 'success');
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
        redirectWithMessage(APP_BASE_URL . '/pages/accounts.php',
            __('bulk_renewed_msg', ['success' => $counts['success'], 'fail' => $counts['fail']]),
            $counts['fail'] ? 'warning' : 'success');
    }

    if ($action === 'batch_toggle' && !empty($_POST['account_ids'] ?? [])) {
        $ids = array_map('intval', $_POST['account_ids']);
        $newStatus = $_POST['batch_status'] ?? 'active';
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
        redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('bulk_status_changed'), 'success');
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
        redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('bulk_deleted'), 'success');
    }

    if ($action === 'batch_assign_plan' && !empty($_POST['account_ids'] ?? [])) {
        $ids = array_map('intval', $_POST['account_ids']);
        $newPlanId = !empty($_POST['batch_plan_id']) ? (int)$_POST['batch_plan_id'] : null;
        if (!$newPlanId) { redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('no_plan_selected'), 'error'); }
        $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
        $planStmt->execute(['id' => $newPlanId]);
        $plan = $planStmt->fetch();
        if (!$plan) { redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('plan_not_found'), 'error'); }
        if (!canUsePlan($newPlanId)) redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('plan_not_available'), 'error');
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
        redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('bulk_assign_plan_msg', ['plan' => $plan['name'], 'count' => $count]), 'success');
    }
}

$groups = getOwnGroups();
$defaultAttrs = getDefaultAttributes();
$plans = getAssignablePlans();
$quotaInfo = checkUserQuota();

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('accounts_list'); ?></h2>
            <div class="card-subtitle">
                <span id="account-count">...</span> <?php echo __('account_suffix'); ?>
                <?php if (!isAdmin() && $quotaInfo['quota'] !== null): ?>
                    &middot; <?php echo __('quota_used_of', ['used' => $quotaInfo['used'], 'quota' => $quotaInfo['quota']]); ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="btn-group">
            <?php if (isAdmin() || $quotaInfo['allowed']): ?>
                <button class="btn btn-primary" data-modal-open="modal-create"><?php echo __('add_account'); ?></button>
            <?php else: ?>
                <button class="btn btn-secondary" disabled title="<?php echo __e('quota_full'); ?>"><?php echo __('add_account'); ?></button>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-row" style="margin-bottom: 18px; grid-template-columns: 2fr 1fr 1fr 1fr 1fr;">
        <input type="text" id="filter-search" class="form-control" placeholder="<?php echo __e('search_placeholder'); ?>" oninput="onSearchInput()">
        <select id="filter-group" class="form-control" onchange="onFilterChange()">
            <option value=""><?php echo __('all_groups'); ?></option>
            <?php foreach ($groups as $g): ?>
                <option value="<?php echo $g['id']; ?>"><?php echo e($g['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <select id="filter-status" class="form-control" onchange="onFilterChange()">
            <option value=""><?php echo __('all_statuses'); ?></option>
            <option value="active"><?php echo __('active_label'); ?></option>
            <option value="disabled"><?php echo __('disabled_label'); ?></option>
            <option value="expired"><?php echo __('expired_label'); ?></option>
            <option value="suspended"><?php echo __('suspended_label'); ?></option>
        </select>
        <select id="filter-expiry" class="form-control" onchange="onFilterChange()">
            <option value=""><?php echo __('expiry_all'); ?></option>
            <option value="3days"><?php echo __('in_3_days'); ?></option>
            <option value="7days"><?php echo __('in_7_days'); ?></option>
            <option value="expired"><?php echo __('expired_short'); ?></option>
        </select>
        <select id="filter-usage" class="form-control" onchange="onFilterChange()">
            <option value=""><?php echo __('usage_all'); ?></option>
            <option value="over50"><?php echo __('over_50'); ?></option>
            <option value="over85"><?php echo __('over_85'); ?></option>
            <option value="over100"><?php echo __('100_full'); ?></option>
        </select>
    </div>

    <div id="batch-actions" style="display:none; padding: 10px 16px; background: var(--bg-body); border-radius: var(--radius-md); margin-bottom: 12px; border: 1px solid var(--accent); align-items: center; gap: 10px; flex-wrap: wrap;">
        <span style="font-weight:600; color: var(--accent);"><span id="batch-count">0</span> <?php echo __('count_selected'); ?></span>
        <form method="POST" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;" id="batch-form">
            <?php echo csrfField(); ?>
            <input type="hidden" name="account_ids" id="batch-ids-input">
            <button type="submit" class="btn btn-success btn-sm" onclick="return confirm(__('bulk_renew_confirm'))"><?php echo __('renew_reset'); ?></button>

            <select name="batch_plan_id" style="width:150px; height:30px; font-size:0.8rem; border-radius:4px; border:1px solid var(--border-color); background:var(--bg-card); color:var(--text-body);">
                <option value=""><?php echo __('assign_plan'); ?></option>
                <?php foreach ($plans as $pp): ?>
                    <option value="<?php echo $pp['id']; ?>"><?php echo e($pp['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-primary btn-sm" onclick="var sel=this.form.querySelector('select[name=\"batch_plan_id\"]'); if(!sel.value){alert(__('please_select_plan'));return;} var f=document.getElementById('batch-form'); f.elements['action'].value='batch_assign_plan'; if(confirm(__('bulk_assign_confirm'))) f.submit();"><?php echo __('apply_plan'); ?></button>

            <button type="button" class="btn btn-warning btn-sm" onclick="if(confirm(__('bulk_disable_confirm'))) { var f=document.getElementById('batch-form'); f.elements['action'].value='batch_toggle'; var s=document.createElement('input'); s.type='hidden'; s.name='batch_status'; s.value='disabled'; f.appendChild(s); f.submit(); }"><?php echo __('disable_label'); ?></button>

            <button type="button" class="btn btn-secondary btn-sm" onclick="if(confirm(__('bulk_enable_confirm'))) { var f=document.getElementById('batch-form'); f.elements['action'].value='batch_toggle'; var s=document.createElement('input'); s.type='hidden'; s.name='batch_status'; s.value='active'; f.appendChild(s); f.submit(); }"><?php echo __('enable_label'); ?></button>

            <?php if (canDeleteAccounts()): ?>
            <button type="button" class="btn btn-danger btn-sm" onclick="if(confirm(__('bulk_delete_confirm'))) { var f=document.getElementById('batch-form'); f.elements['action'].value='batch_delete'; f.submit(); }"><?php echo __('bulk_delete'); ?></button>
            <?php endif; ?>
            <button type="button" class="btn btn-secondary btn-sm" onclick="uncheckAll();" style="margin-right:auto;"><?php echo __('deselect'); ?></button>
        </form>
    </div>
    <div id="accounts-table-container">
        <div class="empty-state"><div class="icon"><?php echo icon('users'); ?></div><?php echo __('loading'); ?></div>
    </div>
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
                    <button type="button" class="btn btn-secondary btn-sm" onclick="generateRandomUser()" title="تولید تصادفی">🎲</button>
                </div>
                <div class="form-hint"><?php echo __('username_charset'); ?></div>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('password_req'); ?></label>
                <div style="display:flex; gap:8px;">
                    <input type="text" name="password" id="create-password" class="form-control" required placeholder="<?php echo __e('internet_password'); ?>" style="flex:1;">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="generateRandomPass()" title="تولید تصادفی">🎲</button>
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


<script>
(function () {
    const isAdminUser = <?php echo isAdmin() ? 'true' : 'false'; ?>;
    const baseUrl = '<?php echo APP_BASE_URL; ?>';
    const csrfToken = '<?php echo e(csrfToken()); ?>';

    const statusLabels = { active: window.__t('active'), disabled: window.__t('inactive'), expired: window.__t('expired'), suspended: window.__t('suspended') };

    let accountsCache = [];

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }


    function renderTable(accounts) {
        document.getElementById('account-count').textContent = accounts.length;
        const container = document.getElementById('accounts-table-container');

        if (accounts.length === 0) {
            container.innerHTML = '<div class="empty-state"><div class="icon">' + iconUsers() + '</div>' + window.__t('no_account_found') + '</div>';
            return;
        }

        let html = '<div class="table-wrap"><table class="data-table"><thead><tr>' +
            window.__t('th_accounts_main') +
            (isAdminUser ? window.__t('th_owner') : '') +
            '<th style="width:30px;"><input type="checkbox" id="select-all" onchange="toggleSelectAll(this)" title="<?php echo __e('select_all'); ?>"></th><th>' + window.__t('actions') + '</th></tr></thead><tbody>';

        accounts.forEach(function (acc) {
            const barClass = acc.percent >= 100 ? 'danger' : (acc.percent >= 85 ? 'warning' : '');
            let usageCell;
            if (acc.limit_mb !== null) {
                usageCell = '<div class="signal-bar"><div class="signal-bar-fill ' + barClass + '" style="width:' + acc.percent + '%"></div></div>' +
                    '<div class="usage-row"><span>' + escapeHtml(acc.used_label) + '</span><span>' + escapeHtml(acc.limit_label) + '</span></div>';
            } else {
                usageCell = '<span class="text-muted mono">' + escapeHtml(acc.used_label) + '</span>';
            }

            html += '<tr>' +
                '<td class="cell-mono">' + escapeHtml(acc.username) + '</td>' +
                '<td>' + (acc.full_name ? escapeHtml(acc.full_name) : '<span class="text-muted">-</span>') +
                    (acc.mobile ? '<br><span class="text-muted cell-mono">' + escapeHtml(acc.mobile) + '</span>' : '') + '</td>' +
                '<td>' + (acc.group_name ? '<span class="badge" style="background:' + acc.group_color + '22; color:' + acc.group_color + ';">' + escapeHtml(acc.group_name) + '</span>' : '<span class="text-muted">-</span>') + '</td>' +
                '<td>' + (acc.plan_name ? escapeHtml(acc.plan_name) : '<span class="text-muted">' + window.__t('no_plan_label') + '</span>') + '</td>' +
                '<td style="min-width:140px;">' + usageCell + '</td>' +
                '<td>' + (acc.plan_expires_label ? escapeHtml(acc.plan_expires_label) : '<span class="text-muted">-</span>') + '</td>' +
                '<td><span class="badge status-' + acc.status + '"><span class="dot"></span>' + (statusLabels[acc.status] || acc.status) + '</span></td>' +
                (isAdminUser ? '<td class="text-muted">' + escapeHtml(acc.owner_username) + '</td>' : '') +
                '<td><div class="btn-group">' +
                    '<a href="' + baseUrl + '/pages/account_detail.php?id=' + acc.id + '" class="btn btn-primary btn-sm">' + window.__t('details') + '</a>' +
                    '<a href="' + baseUrl + '/pages/renew_plan.php?id=' + acc.id + '" class="btn btn-success btn-sm">' + window.__t('renew') + '</a>' +
                '</div></td>' +
            '<td><input type="checkbox" class="account-checkbox" value="' + acc.id + '" onchange="updateBatchUI()"></td>' +
            '</tr>';
        });

        html += '</tbody></table></div>';
        container.innerHTML = html;
    }

    function iconUsers() {
        return '<svg xmlns="http://www.w3.org/2000/svg" class="icon-svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 7a4 4 0 1 0 0 8a4 4 0 0 0 0 -8"/><path d="M3 21v-2a4 4 0 0 1 4 -4h4a4 4 0 0 1 4 4v2"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/><path d="M21 21v-2a4 4 0 0 0 -3 -3.85"/></svg>';
    }

    // عملیات ویرایش به صفحه جزئیات اکانت منتقل شده است

    function buildQuery() {
        const params = new URLSearchParams();
        const q = document.getElementById('filter-search').value.trim();
        const group = document.getElementById('filter-group').value;
        const status = document.getElementById('filter-status').value;
        const expiry = document.getElementById('filter-expiry') ? document.getElementById('filter-expiry').value : '';
        const usage = document.getElementById('filter-usage') ? document.getElementById('filter-usage').value : '';
        if (q) params.set('q', q);
        if (group) params.set('group', group);
        if (status) params.set('status', status);
        if (expiry) params.set('expiry', expiry);
        if (usage) params.set('usage', usage);
        return params.toString();
    }

    let currentRequest = null;
    function loadAccounts() {
        const query = buildQuery();
        const controller = new AbortController();
        if (currentRequest) currentRequest.abort();
        currentRequest = controller;

        fetch(baseUrl + '/api/accounts_list.php?' + query, { signal: controller.signal })
            .then(function (res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function (data) {
                accountsCache = data.accounts;
                renderTable(accountsCache);
            })
            .catch(function (err) {
                if (err.name === 'AbortError') return;
                console.error(window.__t('accounts_list_error'), err);
                const container = document.getElementById('accounts-table-container');
                if (container) {
                    container.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div>خطا در بارگذاری لیست: ' + escapeHtml(err.message) + '</div>';
                }
            });
    }

    // جستجوی لایو با debounce (برای کم کردن تعداد درخواست‌ها هنگام تایپ)
    // این تابع global است چون از طریق attribute "oninput" در HTML صدا زده می‌شود
    // (مطمئن‌تر از addEventListener که در صورت بروز خطای دیگری در اسکریپت ممکن است هیچ‌وقت attach نشود)
    let debounceTimer;
    window.onSearchInput = function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(loadAccounts, 350);
    };

    window.onFilterChange = function () {
        loadAccounts();
    };

    // بار اول
    // فیلترهای ارسالی از لینک‌های داشبورد
    const preset = new URLSearchParams(window.location.search);
    ['status', 'expiry', 'usage'].forEach(function (name) {
        const select = document.getElementById('filter-' + name);
        const value = preset.get(name);
        if (select && value && Array.from(select.options).some(function (o) { return o.value === value; })) select.value = value;
    });

    loadAccounts();

    // رفرش خودکار غیرفعال شد

    // ===== Batch Operations =====
    window.toggleSelectAll = function(el) {
        document.querySelectorAll('.account-checkbox').forEach(function(cb) { cb.checked = el.checked; });
        updateBatchUI();
    };

    window.updateBatchUI = function() {
        var checked = document.querySelectorAll('.account-checkbox:checked');
        var ids = [];
        checked.forEach(function(cb) { ids.push(cb.value); });
        document.getElementById('batch-count').textContent = ids.length;
        document.getElementById('batch-ids-input').value = ids.join(',');
        document.getElementById('batch-actions').style.display = ids.length > 0 ? 'flex' : 'none';
    };

    window.uncheckAll = function() {
        document.querySelectorAll('.account-checkbox').forEach(function(cb) { cb.checked = false; });
        document.getElementById('select-all').checked = false;
        updateBatchUI();
    };

    window.generateRandomUser = function() {
        const chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        let result = 'user';
        for (let i = 0; i < 6; i++) result += chars.charAt(Math.floor(Math.random() * chars.length));
        document.getElementById('create-username').value = result;
    };

    window.generateRandomPass = function() {
        const chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%';
        let result = '';
        for (let i = 0; i < 10; i++) result += chars.charAt(Math.floor(Math.random() * chars.length));
        document.getElementById('create-password').value = result;
    };

})();
</script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>

