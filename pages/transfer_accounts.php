<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';

requirePermission('accounts.transfer');

$pageTitle = __('transfer_accounts');
$panelDb = getPanelDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/transfer_accounts.php', __('invalid_request'), 'error');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'transfer') {
        $accountIds = $_POST['account_ids'] ?? [];
        $targetOwnerId = (int) ($_POST['target_owner_id'] ?? 0);

        if (empty($accountIds)) {
            redirectWithMessage(APP_BASE_URL . '/pages/transfer_accounts.php', __('no_accounts_selected'), 'error');
        }
        if ($targetOwnerId <= 0) {
            redirectWithMessage(APP_BASE_URL . '/pages/transfer_accounts.php', __('no_transfer_target'), 'error');
        }

        // بررسی وجود مقصد
        $targetStmt = $panelDb->prepare('SELECT id, username, role_id FROM panel_users WHERE id = :id AND is_active = 1');
        $targetStmt->execute(['id' => $targetOwnerId]);
        $target = $targetStmt->fetch();

        if (!$target) {
            redirectWithMessage(APP_BASE_URL . '/pages/transfer_accounts.php', __('transfer_target_invalid'), 'error');
        }

        $transferred = 0;
        $failed = 0;

        foreach ($accountIds as $accountId) {
            $accountId = (int) $accountId;
            if ($accountId <= 0) continue;

            // بررسی وجود اکانت
            $accStmt = $panelDb->prepare('SELECT id, username, owner_id FROM accounts WHERE id = :id');
            $accStmt->execute(['id' => $accountId]);
            $account = $accStmt->fetch();

            if (!$account) {
                $failed++;
                continue;
            }

            // جلوگیری از انتقال به همان مالک
            if ((int) $account['owner_id'] === $targetOwnerId) {
                $failed++;
                continue;
            }

            $upd = $panelDb->prepare('UPDATE accounts SET owner_id = :owner_id, group_id = NULL WHERE id = :id');
            $upd->execute(['owner_id' => $targetOwnerId, 'id' => $accountId]);

            logActivity(
                $_SESSION['user_id'],
                $_SESSION['username'],
                'account_transferred',
                'account',
                $accountId,
                __('log_transfer', ['name' => $account['username'], 'target' => $target['username']])
            );

            $transferred++;
        }

        $msg = __('transfer_done', ['transferred' => $transferred]);
        if ($failed > 0) $msg .= __('transfer_skipped', ['failed' => $failed]);
        $type = $transferred > 0 ? 'success' : 'error';
        redirectWithMessage(APP_BASE_URL . '/pages/transfer_accounts.php', $msg, $type);
    }
}

// لیست همه‌ی کاربران پنل (ادمین‌ها و ریسلرها) برای منوی مبدأ و مقصد
$panelUsers = $panelDb->query(
    "SELECT pu.id, pu.username, pu.full_name, pu.user_quota, r.name AS role_name,
            (SELECT COUNT(*) FROM accounts WHERE owner_id = pu.id) AS account_count
     FROM panel_users pu
     JOIN roles r ON r.id = pu.role_id
     WHERE pu.is_active = 1
     ORDER BY r.name ASC, pu.username ASC"
)->fetchAll();

// لیست اکانت‌ها بر اساس فیلتر مالک
$filterOwner = (int) ($_GET['owner'] ?? 0);
$accounts = [];
if ($filterOwner > 0) {
    $stmt = $panelDb->prepare(
        "SELECT a.id, a.username, a.full_name, a.status, a.plan_id, a.plan_expires_at, a.used_upload_mb, a.used_download_mb,
                p.name AS plan_name, p.total_limit_mb, p.upload_limit_mb, p.download_limit_mb
         FROM accounts a
         LEFT JOIN plans p ON p.id = a.plan_id
         WHERE a.owner_id = :owner_id
         ORDER BY a.username ASC"
    );
    $stmt->execute(['owner_id' => $filterOwner]);
    $accounts = $stmt->fetchAll();
}

$labels = ['active' => __('active'), 'disabled' => __('inactive'), 'expired' => __('expired'), 'suspended' => __('suspended')];
$roleName = static fn(array $u): string => $u['role_name'] === 'admin' ? __('admin') : __('reseller');
$source = null;
foreach ($panelUsers as $u) {
    if ((int) $u['id'] === $filterOwner) $source = $u;
}
$asset = static function (string $path): string {
    return e(APP_BASE_URL . '/' . $path . '?v=' . (int) @filemtime(__DIR__ . '/../' . $path));
};

require_once __DIR__ . '/../includes/layout_header.php';
?>
<link rel="stylesheet" href="<?php echo $asset('assets/css/ops.css'); ?>">
<div class="ox">
    <p class="ox-sub"><?php echo __e('transfer_desc'); ?></p>

    <form method="GET" class="ox-panel">
        <label class="ox-step" for="ox-source"><?php echo __('step1_source'); ?></label>
        <select id="ox-source" name="owner" class="form-control">
            <option value=""><?php echo __('select_placeholder'); ?></option>
            <?php foreach ($panelUsers as $u): ?>
                <option value="<?php echo (int) $u['id']; ?>"<?php echo $filterOwner === (int) $u['id'] ? ' selected' : ''; ?>><?php echo e($u['username'] . ' — ' . $roleName($u) . ' (' . $u['account_count'] . ')'); ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-secondary">OK</button></noscript>
    </form>

    <?php if ($filterOwner > 0 && empty($accounts)): ?>
        <div class="ox-panel ox-empty"><?php echo icon('users'); ?><p><?php echo __e('user_no_accounts'); ?></p></div>
    <?php elseif ($filterOwner > 0): ?>
    <form method="POST" id="ox-transfer" class="ox-split" data-ask="<?php echo __e('ox_transfer_ask'); ?>">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="transfer">

        <section class="ox-panel">
            <span class="ox-step"><?php echo __('step2_accounts'); ?></span>
            <input type="search" class="form-control" data-search placeholder="<?php echo __e('search_placeholder'); ?>" aria-label="<?php echo __e('search_placeholder'); ?>">
            <label class="ox-check"><input type="checkbox" id="ox-all"> <?php echo __('ox_select_visible'); ?></label>
            <ul class="ox-picker">
                <?php foreach ($accounts as $acc): ?>
                    <?php $state = computeEffectiveStatus(array_merge($acc, ['_plan' => $acc['plan_id'] ? $acc : null])); ?>
                    <li data-text="<?php echo e(mb_strtolower($acc['username'] . ' ' . $acc['full_name'] . ' ' . $acc['plan_name'])); ?>">
                        <label>
                            <input type="checkbox" name="account_ids[]" value="<?php echo (int) $acc['id']; ?>">
                            <span class="ox-grow"><b><bdi dir="ltr"><?php echo e($acc['username']); ?></bdi></b><small><?php echo e(trim($acc['full_name'] . ' · ' . ($acc['plan_name'] ?: __('no_plan_label')), ' ·')); ?></small></span>
                            <span class="badge status-<?php echo e($state); ?>"><?php echo e($labels[$state] ?? $state); ?></span>
                        </label>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <aside class="ox-panel ox-sticky">
            <label class="ox-step" for="ox-target"><?php echo __('step3_target'); ?></label>
            <select id="ox-target" name="target_owner_id" class="form-control" required>
                <option value=""><?php echo __('transfer_where'); ?></option>
                <?php foreach ($panelUsers as $u): ?>
                    <?php if ((int) $u['id'] === $filterOwner) continue; ?>
                    <option value="<?php echo (int) $u['id']; ?>" data-name="<?php echo e($u['username']); ?>" data-count="<?php echo (int) $u['account_count']; ?>" data-quota="<?php echo $u['role_name'] === 'admin' ? '' : e((string) $u['user_quota']); ?>"><?php echo e($u['username'] . ' — ' . $roleName($u)); ?></option>
                <?php endforeach; ?>
            </select>
            <div class="ox-flow">
                <b dir="ltr"><?php echo e($source['username'] ?? ''); ?></b>
                <span><strong id="ox-selected">0</strong> <?php echo __('account_suffix_plain'); ?> ↓</span>
                <b dir="ltr" id="ox-target-name">—</b>
            </div>
            <p class="ox-warn" id="ox-quota" data-text="<?php echo __e('ox_over_quota'); ?>" role="status"></p>
            <p class="ox-sub"><?php echo __e('transfer_group_hint'); ?></p>
            <button type="submit" class="btn btn-primary" id="ox-go" disabled><?php echo __('transfer_selected'); ?></button>
        </aside>
    </form>
    <?php endif; ?>
</div>
<script src="<?php echo $asset('assets/js/ops.js'); ?>"></script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
