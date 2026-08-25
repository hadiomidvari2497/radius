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

        $msg = __('transfer_done');
        if ($failed > 0) $msg .= __('transfer_skipped');
        $type = $transferred > 0 ? 'success' : 'error';
        redirectWithMessage(APP_BASE_URL . '/pages/transfer_accounts.php', $msg, $type);
    }
}

// لیست همه‌ی کاربران پنل (ادمین‌ها و ریسلرها) برای منوی مبدأ و مقصد
$panelUsers = $panelDb->query(
    "SELECT pu.id, pu.username, pu.full_name, r.name AS role_name,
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
        "SELECT a.id, a.username, a.full_name, a.status, p.name AS plan_name
         FROM accounts a
         LEFT JOIN plans p ON p.id = a.plan_id
         WHERE a.owner_id = :owner_id
         ORDER BY a.username ASC"
    );
    $stmt->execute(['owner_id' => $filterOwner]);
    $accounts = $stmt->fetchAll();
}

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('transfer_accounts_title'); ?></h2>
            <div class="card-subtitle"><?php echo __e("transfer_desc"); ?></div>
        </div>
    </div>

    <!-- مرحله ۱: انتخاب مبدأ -->
    <div style="margin-bottom: 20px;">
        <label class="form-label"><?php echo __('step1_source'); ?></label>
        <form method="GET" style="display:flex; gap:10px; align-items:center;">
            <select name="owner" class="form-control" onchange="this.form.submit()">
                <option value=""><?php echo __('select_placeholder'); ?></option>
                <?php foreach ($panelUsers as $u): ?>
                    <option value="<?php echo $u['id']; ?>" <?php echo $filterOwner === (int) $u['id'] ? 'selected' : ''; ?>>
                        <?php echo e($u['username']); ?>
                        (<?php echo $u['role_name'] === 'admin' ? __('admin') : __('reseller'); ?> —
                        <?php echo $u['account_count']; ?> اکانت)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if ($filterOwner > 0): ?>
    <?php if (empty($accounts)): ?>
        <div class="empty-state">
            <div class="icon"><?php echo icon('users'); ?></div>
            <?php echo __e("user_no_accounts"); ?>
        </div>
    <?php else: ?>
    <!-- مرحله ۲: انتخاب اکانت‌ها و مقصد -->
    <form method="POST" id="transfer-form">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="transfer">

        <div style="margin-bottom: 16px;">
            <label class="form-label"><?php echo __('step2_accounts'); ?></label>
            <div style="margin-bottom: 10px;">
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer; color:var(--text-secondary); font-size:0.88rem;">
                    <input type="checkbox" id="select-all" style="width:17px;height:17px;accent-color:var(--accent);">
                    <?php echo __("select_all_of"); ?><?php echo count($accounts); ?> <?php echo __("account_suffix"); ?>)
                </label>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width:40px;"></th>
                            <th><?php echo __('username_label'); ?></th>
                            <th><?php echo __('full_name_label'); ?></th>
                            <th><?php echo __('plan'); ?></th>
                            <th><?php echo __('status_label'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($accounts as $acc): ?>
                        <tr>
                            <td>
                                <input type="checkbox" name="account_ids[]" value="<?php echo $acc['id']; ?>"
                                    class="account-checkbox"
                                    style="width:17px;height:17px;accent-color:var(--accent);">
                            </td>
                            <td class="mono"><?php echo e($acc['username']); ?></td>
                            <td><?php echo e($acc['full_name']) ?: '<span class="text-muted">-</span>'; ?></td>
                            <td><?php echo e($acc['plan_name']) ?: '<span class="text-muted">' . __('no_plan_label') . '</span>'; ?></td>
                            <td>
                                <?php $statusLabels = ['active'=>__('active'),'disabled'=>__('inactive'),'expired'=>__('expired'),'suspended'=>__('suspended')]; ?>
                                <span class="badge status-<?php echo e($acc['status']); ?>">
                                    <span class="dot"></span>
                                    <?php echo $statusLabels[$acc['status']] ?? $acc['status']; ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label"><?php echo __('step3_target'); ?></label>
            <select name="target_owner_id" class="form-control" required>
                <option value=""><?php echo __('transfer_where'); ?></option>
                <?php foreach ($panelUsers as $u): ?>
                    <?php if ((int) $u['id'] === $filterOwner) continue; ?>
                    <option value="<?php echo $u['id']; ?>">
                        <?php echo e($u['username']); ?>
                        (<?php echo $u['role_name'] === 'admin' ? __('admin') : __('reseller'); ?> —
                        <?php echo $u['account_count']; ?> اکانت)
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="form-hint"><?php echo __e("transfer_group_hint"); ?></div>
        </div>

        <button type="submit" class="btn btn-primary" id="transfer-btn" disabled>
            <?php echo __("transfer_selected"); ?>
        </button>
    </form>

    <script>
    (function () {
        var selectAll = document.getElementById('select-all');
        var checkboxes = document.querySelectorAll('.account-checkbox');
        var transferBtn = document.getElementById('transfer-btn');

        function updateBtn() {
            var checked = document.querySelectorAll('.account-checkbox:checked').length;
            transferBtn.disabled = checked === 0;
            transferBtn.textContent = checked > 0
                ? window.__t('transfer') + checked + window.__t('selected_accounts')
                : window.__t('transfer_selected_accounts');
            selectAll.indeterminate = checked > 0 && checked < checkboxes.length;
            selectAll.checked = checked === checkboxes.length;
        }

        selectAll.addEventListener('change', function () {
            checkboxes.forEach(function (cb) { cb.checked = selectAll.checked; });
            updateBtn();
        });

        checkboxes.forEach(function (cb) {
            cb.addEventListener('change', updateBtn);
        });

        document.getElementById('transfer-form').addEventListener('submit', function (e) {
            var count = document.querySelectorAll('.account-checkbox:checked').length;
            var target = document.querySelector('[name="target_owner_id"]');
            var targetText = target.options[target.selectedIndex].text.trim();
            if (!window.appConfirm) return;
            e.preventDefault();
            window.appConfirm(
                window.__t('transfer') + count + window.__t('account_to') + targetText + window.__t('reversible'),
                function () { document.getElementById('transfer-form').submit(); }
            );
        });
    })();
    </script>
    <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
