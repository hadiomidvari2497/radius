<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/radius_sync.php';
require_once __DIR__ . '/../includes/radius_attrs.php';
require_once __DIR__ . '/../includes/account_view.php';

$panelDb = getPanelDB();
$radiusDb = getRadiusDB();

$accountId = (int) ($_GET['id'] ?? 0);

// ---- پردازش عملیات POST (ویرایش، تغییر وضعیت، حذف) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/account_detail.php?id=' . $accountId, __('invalid_request'), 'error');
    }

    $action = $_POST['action'] ?? '';

    // ---- ویرایش اکانت ----
    if ($action === 'update') {
        $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $accountId]);
        $acc = $stmt->fetch();

        if (!$acc || !canAccessAccount($acc)) {
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('forbidden'), 'error');
        }

        $fullName = trim($_POST['full_name'] ?? '');
        $mobile   = trim($_POST['mobile'] ?? '');
        $groupId  = !empty($_POST['group_id']) ? (int) $_POST['group_id'] : null;
        $note     = trim($_POST['note'] ?? '');
        $newPassword = $_POST['password'] ?? '';
        $newPlanId = !empty($_POST['plan_id']) ? (int) $_POST['plan_id'] : null;
        if ($newPlanId && $newPlanId !== (int) $acc['plan_id'] && !canUsePlan($newPlanId)) {
            redirectWithMessage(APP_BASE_URL . '/pages/account_detail.php?id=' . $accountId, __('plan_not_available'), 'error');
        }

        try {
            $panelDb->beginTransaction();

            if ($newPlanId !== (int) $acc['plan_id']) {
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

            // PHASE 1: Save dynamic RADIUS attributes
            $radiusAttrs = $_POST['radius_attr'] ?? [];
            if (!empty($radiusAttrs) && is_array($radiusAttrs)) {
                $attrRows = [];
                foreach ($radiusAttrs as $attrId => $attrVal) {
                    if ($attrVal !== '' && $attrVal !== null) {
                        $attrRows[] = ['attribute_id' => (int)$attrId, 'attr_value' => $attrVal];
                    }
                }
                saveAccountAttributes($accountId, $attrRows);
            }

            if ($newPassword !== '') {
                syncAccountToRadius($acc['username'], $newPassword);
            }

            // همگام‌سازی Expiration و Simultaneous-Use
            if ($newPlanId !== (int) $acc['plan_id']) {
                if ($newPlanId && isset($plan) && $plan) {
                    setSimultaneousUse($acc['username'], (int) $plan['simultaneous_use']);
                    setAccountExpiration($acc['username'], $planExpiresAt);
                } else {
                    setSimultaneousUse($acc['username'], 1);
                    setAccountExpiration($acc['username'], null);
                }
            } else {
                if ($acc['plan_id']) {
                    $currentPlanStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
                    $currentPlanStmt->execute(['id' => $acc['plan_id']]);
                    $currentPlan = $currentPlanStmt->fetch();
                    if ($currentPlan) {
                        setSimultaneousUse($acc['username'], (int) $currentPlan['simultaneous_use']);
                    }
                    $currentExpiresStmt = $panelDb->prepare('SELECT plan_expires_at FROM accounts WHERE id = :id');
                    $currentExpiresStmt->execute(['id' => $accountId]);
                    $currentExpires = $currentExpiresStmt->fetchColumn();
                    setAccountExpiration($acc['username'], $currentExpires ?: null);
                } else {
                    setSimultaneousUse($acc['username'], 1);
                    setAccountExpiration($acc['username'], null);
                }
            }

            logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_updated', 'account', $accountId, __('log_edit_account', ['username' => $acc['username']]));
            redirectWithMessage(APP_BASE_URL . '/pages/account_detail.php?id=' . $accountId, __('account_updated'), 'success');
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            error_log('Account update failed: ' . $e->getMessage());
            redirectWithMessage(APP_BASE_URL . '/pages/account_detail.php?id=' . $accountId, __('update_error'), 'error');
        }
    }

    // ---- تغییر وضعیت فعال/غیرفعال ----
    if ($action === 'toggle_status') {
        $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $accountId]);
        $acc = $stmt->fetch();

        if (!$acc || !canAccessAccount($acc)) {
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('forbidden'), 'error');
        }

        $newStatus = $acc['status'] === 'disabled' ? 'active' : 'disabled';
        $upd = $panelDb->prepare('UPDATE accounts SET status = :status WHERE id = :id');
        $upd->execute(['status' => $newStatus, 'id' => $accountId]);

        setAccountRadiusEnabled($acc['username'], $newStatus === 'active');

        logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_status_changed', 'account', $accountId, __('status_changed_to'));
        redirectWithMessage(APP_BASE_URL . '/pages/account_detail.php?id=' . $accountId, __('account_status_changed'), 'success');
    }

    // ---- حذف اکانت ----
    if ($action === 'delete' && canDeleteAccounts()) {
        $stmt = $panelDb->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $accountId]);
        $acc = $stmt->fetch();

        if (!$acc || !canAccessAccount($acc)) {
            redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('forbidden'), 'error');
        }

        $panelDb->prepare('DELETE FROM accounts WHERE id = :id')->execute(['id' => $accountId]);
        removeAccountFromRadius($acc['username']);

        logActivity($_SESSION['user_id'], $_SESSION['username'], 'account_deleted', 'account', $accountId, __('log_delete_account', ['username' => $acc['username']]));
        redirectWithMessage(APP_BASE_URL . '/pages/accounts.php', __('account_deleted'), 'success');
    }
}

// ---- بارگذاری اطلاعات اکانت ----
$stmt = $panelDb->prepare(
    'SELECT a.*, g.name AS group_name, g.color AS group_color, p.name AS plan_name, p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb, p.simultaneous_use,
            pu.username AS owner_username
     FROM accounts a
     LEFT JOIN account_groups g ON g.id = a.group_id
     LEFT JOIN plans p ON p.id = a.plan_id
     LEFT JOIN panel_users pu ON pu.id = a.owner_id
     WHERE a.id = :id'
);
$stmt->execute(['id' => $accountId]);
$account = $stmt->fetch();

if (!$account || !canAccessAccount($account)) {
    http_response_code(404);
    die(__('account_not_found'));
}

$pageTitle = __('account_details') . $account['username'];

// تاریخچه اتصالات (از radacct)
$sessStmt = $radiusDb->prepare(
    'SELECT acctsessionid, acctstarttime, acctstoptime, acctsessiontime,
            acctinputoctets, acctoutputoctets, nasipaddress, callingstationid
     FROM radacct
     WHERE username = :username
     ORDER BY acctstarttime DESC
     LIMIT 50'
);
$sessStmt->execute(['username' => $account['username']]);
$sessions = $sessStmt->fetchAll();

// تاریخچه پلن‌ها
$histStmt = $panelDb->prepare(
    'SELECT h.*, pu.username AS assigned_by_username
     FROM account_plan_history h
     LEFT JOIN panel_users pu ON pu.id = h.assigned_by
     WHERE h.account_id = :id
     ORDER BY h.assigned_at DESC'
);
$histStmt->execute(['id' => $accountId]);
$planHistory = $histStmt->fetchAll();

// بارگذاری RADIUS Attributes فعلی اکانت
$accountAttrs = getAccountAttributes($accountId);
$defaultAttrs = getDefaultAttributes();

// مصرف کل دقیق از radacct
$liveUsage = calculateUsageFromRadacct($account['username']);

// گروه‌ها و پلن‌ها برای فرم ویرایش
$groups = getOwnGroups();
$plans = getAssignablePlans();

$summary = accountSummary($account);
$online = null;
foreach ($sessions as $session) {
    if (!$session['acctstoptime']) {
        $online = $session;
        break;
    }
}
// پلن فعلی حتی اگر دیگر قابل تخصیص نباشد باید در فرم بماند تا با ذخیره حذف نشود
if ($account['plan_id'] && !in_array((int) $account['plan_id'], array_map('intval', array_column($plans, 'id')), true)) {
    $plans[] = ['id' => $account['plan_id'], 'name' => $account['plan_name']];
}

require_once __DIR__ . '/../includes/layout_header.php';
?>

<link rel="stylesheet" href="<?php echo e(APP_BASE_URL . '/assets/css/manage.css?v=' . (int) @filemtime(__DIR__ . '/../assets/css/manage.css')); ?>">
<div class="mx">
    <a class="mx-back" href="<?php echo APP_BASE_URL; ?>/pages/accounts.php"><?php echo __('back_to_list'); ?></a>

    <header class="mx-panel mx-hero">
        <span class="mx-avatar" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($account['username'], 0, 1))); ?></span>
        <div class="mx-id">
            <h2><span dir="ltr"><?php echo e($account['username']); ?></span>
                <button type="button" class="mx-copy" data-copy="<?php echo e($account['username']); ?>" title="<?php echo __e('acx_copy'); ?>">⧉</button>
                <?php echo accountStatusBadge($summary['status']); ?>
                <?php if ($online): ?><span class="mx-online"><?php echo __('online_now'); ?> · <span dir="ltr"><?php echo e($online['nasipaddress']); ?></span></span><?php endif; ?>
            </h2>
            <p><?php echo e($account['full_name'] ?: __('no_name')); ?><?php if ($account['mobile']): ?> · <a dir="ltr" href="tel:<?php echo e($account['mobile']); ?>"><?php echo e($account['mobile']); ?></a><?php endif; ?></p>
        </div>
        <div class="mx-actions">
            <a class="btn btn-success" href="<?php echo APP_BASE_URL; ?>/pages/renew_plan.php?id=<?php echo $accountId; ?>"><?php echo __('renew_plan_label'); ?></a>
            <button class="btn btn-primary" data-modal-open="modal-edit-detail"><?php echo __('edit_account_label'); ?></button>
            <form method="POST" data-confirm="<?php echo __e('confirm_toggle_account', ['action' => $account['status'] === 'disabled' ? __('enable') : __('disable'), 'name' => $account['username']]); ?>">
                <?php echo csrfField(); ?><input type="hidden" name="action" value="toggle_status">
                <button type="submit" class="btn btn-secondary"><?php echo $account['status'] === 'disabled' ? __('enable_account') : __('disable_account'); ?></button>
            </form>
            <?php if (canDeleteAccounts()): ?>
            <form method="POST" data-confirm="<?php echo __e('confirm_delete_account', ['name' => $account['username']]); ?>">
                <?php echo csrfField(); ?><input type="hidden" name="action" value="delete">
                <button type="submit" class="btn btn-secondary mx-danger-text"><?php echo __('delete_account_label'); ?></button>
            </form>
            <?php endif; ?>
        </div>
    </header>

    <?php renderAccountMeters($account, $summary); ?>

    <dl class="mx-panel mx-facts">
        <div><dt><?php echo __('current_plan'); ?></dt><dd><?php echo e($account['plan_name'] ?: __('no_plan')); ?></dd></div>
        <div><dt><?php echo __('simultaneous_use'); ?></dt><dd><?php echo (int) ($account['simultaneous_use'] ?? 1); ?></dd></div>
        <div><dt><?php echo __('group'); ?></dt><dd><?php echo e($account['group_name'] ?: '—'); ?></dd></div>
        <div><dt><?php echo __('by'); ?></dt><dd><?php echo e($account['owner_username'] ?: '—'); ?></dd></div>
        <div><dt><?php echo __('mx_lifetime'); ?></dt><dd dir="ltr">↑ <?php echo formatMB($liveUsage['upload_mb']); ?> &ensp; ↓ <?php echo formatMB($liveUsage['download_mb']); ?></dd></div>
        <?php if ($account['note']): ?><div class="mx-full"><dt><?php echo __('note'); ?></dt><dd><?php echo nl2br(e($account['note'])); ?></dd></div><?php endif; ?>
    </dl>
</div>

<!-- Modal ویرایش اکانت (کامل) -->
<div class="modal-overlay" id="modal-edit-detail">
    <div class="modal-box">
        <div class="modal-box-header">
            <h3>ویرایش اکانت: <span class="mono"><?php echo e($account['username']); ?></span></h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="update">

            <div class="form-tabs">
                <button type="button" class="form-tab-btn active" data-tab-group="edit" data-tab="tab-edit-main" onclick="switchFormTab('tab-edit-main','edit')"><?php echo __('basic_info'); ?></button>
                <button type="button" class="form-tab-btn" data-tab-group="edit" data-tab="tab-edit-attrs" onclick="switchFormTab('tab-edit-attrs','edit')"><?php echo __('radius_attributes'); ?></button>
            </div>

            <div class="form-tab-panel active" data-tab-group="edit" id="tab-edit-main">

            <div class="form-group">
                <label class="form-label"><?php echo __('new_password'); ?></label>
                <input type="text" name="password" class="form-control" placeholder="<?php echo __e('leave_empty_to_keep'); ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label"><?php echo __('full_name_label'); ?></label>
                    <input type="text" name="full_name" class="form-control" value="<?php echo e($account['full_name']); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('mobile_label'); ?></label>
                    <input type="text" name="mobile" class="form-control" value="<?php echo e($account['mobile']); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label"><?php echo __('group'); ?></label>
                    <select name="group_id" class="form-control">
                        <option value=""><?php echo __('no_group'); ?></option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?php echo $g['id']; ?>" <?php echo (int)$g['id'] === (int)$account['group_id'] ? 'selected' : ''; ?>><?php echo e($g['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('plan'); ?></label>
                    <select name="plan_id" class="form-control">
                        <option value=""><?php echo __('no_plan_label'); ?></option>
                        <?php foreach ($plans as $p): ?>
                            <option value="<?php echo $p['id']; ?>" <?php echo (int)$p['id'] === (int)$account['plan_id'] ? 'selected' : ''; ?>><?php echo e($p['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            </div>

            <div class="form-tab-panel" data-tab-group="edit" id="tab-edit-attrs">
                <div class="form-group">
                    <label class="form-label"><?php echo __('radius_attributes'); ?></label>
                    <div style="border:1px solid var(--border-color); border-radius:8px; padding:10px;">
                        <?php
                        // Build lookup from saved attrs
                        $savedAttrValues = [];
                        foreach ($accountAttrs as $aa) {
                            $savedAttrValues[$aa['attribute_id']] = $aa['attr_value'];
                        }
                        if (empty($defaultAttrs)): ?>
                            <div class="form-hint"><?php echo __('no_attributes_defined'); ?></div>
                        <?php else:
                        foreach ($defaultAttrs as $attr):
                            $currentVal = $savedAttrValues[$attr['id']] ?? '';
                        ?>
                        <div style="display:flex; gap:8px; margin-bottom:6px; align-items:center;">
                            <span style="min-width:150px; font-size:0.8rem; font-weight:600;" title="<?php echo e($attr['description'] ?? ''); ?>"><?php echo e($attr['name']); ?></span>
                            <input type="<?php echo attrTypeToInputType($attr['attr_type']); ?>" name="radius_attr[<?php echo $attr['id']; ?>]" class="form-control" style="flex:1;" value="<?php echo e($currentVal); ?>" placeholder="<?php echo e($attr['description'] ?? $attr['attr_type']); ?>">
                        </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label"><?php echo __('note'); ?></label>
                <textarea name="note" class="form-control" rows="2"><?php echo e($account['note']); ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('save_changes'); ?></button>
        </form>
    </div>
</div>

<div class="mx mx-history">
    <div class="mx-tabs" role="tablist">
        <button type="button" role="tab" aria-selected="true" aria-controls="mx-sessions"><?php echo __('connection_history'); ?> <b><?php echo count($sessions); ?></b></button>
        <button type="button" role="tab" aria-selected="false" aria-controls="mx-plans"><?php echo __('plan_history'); ?> <b><?php echo count($planHistory); ?></b></button>
    </div>

<div class="card" id="mx-plans" role="tabpanel">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('plan_history'); ?></h2>
    </div>
    <?php if (empty($planHistory)): ?>
        <div class="empty-state"><div class="icon"><?php echo icon('package'); ?></div><?php echo __('no_plan_assigned'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th><?php echo __('plan'); ?></th><th><?php echo __('assigned_date'); ?></th><th><?php echo __('expiry'); ?></th><th><?php echo __('volume_limit'); ?></th><th><?php echo __('by'); ?></th></tr>
                </thead>
                <tbody>
                <?php foreach ($planHistory as $h): ?>
                    <tr>
                        <td><?php echo e($h['plan_name_snapshot']); ?></td>
                        <td><?php echo formatDate($h['assigned_at']); ?></td>
                        <td><?php echo $h['expires_at'] ? formatDate($h['expires_at']) : __('unlimited'); ?></td>
                        <td class="mono">
                            <?php
                                if ($h['total_limit_mb']) echo formatMB($h['total_limit_mb']);
                                elseif ($h['upload_limit_mb'] || $h['download_limit_mb']) echo formatMB($h['upload_limit_mb']) . ' / ' . formatMB($h['download_limit_mb']);
                                else echo __('unlimited');
                            ?>
                        </td>
                        <td class="text-muted"><?php echo e($h['assigned_by_username']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card" id="mx-sessions" role="tabpanel">
    <div class="card-header">
        <h2 class="card-title"><?php echo __('connection_history'); ?></h2>
    </div>
    <?php if (empty($sessions)): ?>
        <div class="empty-state"><div class="icon"><?php echo icon('broadcast'); ?></div><?php echo __('account_no_history'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th><?php echo __('start_time'); ?></th><th><?php echo __('end_time'); ?></th><th><?php echo __('duration'); ?></th><th><?php echo __('upload'); ?></th><th><?php echo __('download'); ?></th><th>NAS</th><th><?php echo __('user_ip'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($sessions as $s): ?>
                    <tr>
                        <td><?php echo formatDate($s['acctstarttime']); ?></td>
                        <td><?php echo $s['acctstoptime'] ? formatDate($s['acctstoptime']) : '<span class="badge status-active"><span class="dot"></span>' . __('connecting') . '</span>'; ?></td>
                        <td class="mono"><?php echo $s['acctsessiontime'] ? gmdate('H:i:s', (int) $s['acctsessiontime']) : '-'; ?></td>
                        <td class="mono"><?php echo formatMB(bytesToMB((float) $s['acctinputoctets'])); ?></td>
                        <td class="mono"><?php echo formatMB(bytesToMB((float) $s['acctoutputoctets'])); ?></td>
                        <td class="mono text-muted"><?php echo e($s['nasipaddress']); ?></td>
                        <td class="mono text-muted"><?php echo e($s['callingstationid']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

</div>
<script src="<?php echo e(APP_BASE_URL . '/assets/js/manage.js?v=' . (int) @filemtime(__DIR__ . '/../assets/js/manage.js')); ?>"></script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>

