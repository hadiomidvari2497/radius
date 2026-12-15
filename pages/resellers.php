<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';

requirePermission('resellers.manage');

$pageTitle = __('manage_resellers');
$panelDb = getPanelDB();

$adminPlans = $panelDb->query(
    "SELECT p.id, p.name FROM plans p
     JOIN panel_users owner ON owner.id = p.owner_id
     JOIN roles owner_role ON owner_role.id = owner.role_id
     WHERE owner_role.name = 'admin' AND p.is_active = 1 ORDER BY p.name"
)->fetchAll();
$saveResellerPlanAccess = static function (PDO $db, int $resellerId, array $planIds): void {
    $db->prepare('DELETE FROM reseller_plan_access WHERE reseller_id = :id')->execute(['id' => $resellerId]);
    $planIds = array_values(array_unique(array_filter(array_map('intval', $planIds), static fn($id) => $id > 0)));
    if (!$planIds) return;
    $placeholders = implode(',', array_fill(0, count($planIds), '?'));
    $valid = $db->prepare("SELECT p.id FROM plans p JOIN panel_users owner ON owner.id=p.owner_id JOIN roles owner_role ON owner_role.id=owner.role_id WHERE owner_role.name='admin' AND p.id IN ($placeholders)");
    $valid->execute($planIds);
    $insert = $db->prepare('INSERT IGNORE INTO reseller_plan_access (reseller_id, plan_id) VALUES (:rid, :pid)');
    foreach ($valid->fetchAll(PDO::FETCH_COLUMN) as $planId) $insert->execute(['rid'=>$resellerId,'pid'=>(int)$planId]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/resellers.php', __('invalid_request'), 'error');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $userQuota = $_POST['user_quota'] !== '' ? (int) $_POST['user_quota'] : null;
        $canManagePlans = isset($_POST['can_manage_plans']) ? 1 : 0;
        $canDelete = isset($_POST['can_delete_accounts']) ? 1 : 0;

        if ($username === '' || $password === '' || strlen($password) < 6) {
            redirectWithMessage(APP_BASE_URL . '/pages/resellers.php', __('username_password_min6'), 'error');
        }

        try {
            $roleId = $panelDb->query("SELECT id FROM roles WHERE name = 'reseller'")->fetchColumn();
            $stmt = $panelDb->prepare(
                'INSERT INTO panel_users (username, password_hash, full_name, email, role_id, parent_id, user_quota, can_manage_plans, can_delete_accounts)
                 VALUES (:u, :p, :fn, :em, :rid, :pid, :quota, :cmp, :cda)'
            );
            $stmt->execute([
                'u' => $username, 'p' => password_hash($password, PASSWORD_BCRYPT), 'fn' => $fullName, 'em' => $email,
                'rid' => $roleId, 'pid' => $_SESSION['user_id'], 'quota' => $userQuota, 'cmp' => $canManagePlans, 'cda' => $canDelete,
            ]);
            $newResellerId = (int) $panelDb->lastInsertId();
            $saveResellerPlanAccess($panelDb, $newResellerId, $_POST['admin_plan_ids'] ?? []);
            $grantsStmt = $panelDb->prepare('SELECT plan_id FROM reseller_plan_access WHERE reseller_id = :id ORDER BY plan_id');
            $grantsStmt->execute(['id' => $newResellerId]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'reseller_created', 'panel_user', $newResellerId, $username, null, [
                'username' => $username, 'full_name' => $fullName, 'email' => $email,
                'user_quota' => $userQuota, 'can_manage_plans' => $canManagePlans,
                'can_delete_accounts' => $canDelete, 'admin_plan_ids' => $grantsStmt->fetchAll(PDO::FETCH_COLUMN),
            ]);
            redirectWithMessage(APP_BASE_URL . '/pages/resellers.php', __('reseller_created'), 'success');
        } catch (PDOException $e) {
            redirectWithMessage(APP_BASE_URL . '/pages/resellers.php', __('username_taken'), 'error');
        }
    }

    if ($action === 'update') {
        $resellerId = (int) ($_POST['reseller_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $userQuota = $_POST['user_quota'] !== '' ? (int) $_POST['user_quota'] : null;
        $canManagePlans = isset($_POST['can_manage_plans']) ? 1 : 0;
        $canDelete = isset($_POST['can_delete_accounts']) ? 1 : 0;
        $newPassword = $_POST['password'] ?? '';

        $beforeStmt = $panelDb->prepare('SELECT username, full_name, email, user_quota, can_manage_plans, can_delete_accounts, is_active FROM panel_users WHERE id = :id');
        $beforeStmt->execute(['id' => $resellerId]);
        $before = $beforeStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $beforeGrantsStmt = $panelDb->prepare('SELECT plan_id FROM reseller_plan_access WHERE reseller_id = :id ORDER BY plan_id');
        $beforeGrantsStmt->execute(['id' => $resellerId]);
        $before['admin_plan_ids'] = $beforeGrantsStmt->fetchAll(PDO::FETCH_COLUMN);

        $stmt = $panelDb->prepare(
            'UPDATE panel_users SET full_name=:fn, email=:em, user_quota=:quota, can_manage_plans=:cmp, can_delete_accounts=:cda
             WHERE id=:id AND role_id = (SELECT id FROM roles WHERE name = "reseller")'
        );
        $stmt->execute(['fn'=>$fullName,'em'=>$email,'quota'=>$userQuota,'cmp'=>$canManagePlans,'cda'=>$canDelete,'id'=>$resellerId]);
        $saveResellerPlanAccess($panelDb, $resellerId, $_POST['admin_plan_ids'] ?? []);

        if ($newPassword !== '' && strlen($newPassword) >= 6) {
            $panelDb->prepare('UPDATE panel_users SET password_hash=:p WHERE id=:id')
                ->execute(['p'=>password_hash($newPassword, PASSWORD_BCRYPT), 'id'=>$resellerId]);
        }

        $afterStmt = $panelDb->prepare('SELECT username, full_name, email, user_quota, can_manage_plans, can_delete_accounts, is_active FROM panel_users WHERE id = :id');
        $afterStmt->execute(['id' => $resellerId]);
        $after = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $afterGrantsStmt = $panelDb->prepare('SELECT plan_id FROM reseller_plan_access WHERE reseller_id = :id ORDER BY plan_id');
        $afterGrantsStmt->execute(['id' => $resellerId]);
        $after['admin_plan_ids'] = $afterGrantsStmt->fetchAll(PDO::FETCH_COLUMN);
        $after['password_changed'] = ($newPassword !== '' && strlen($newPassword) >= 6);
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'reseller_updated', 'panel_user', $resellerId, null, $before, $after);
        redirectWithMessage(APP_BASE_URL . '/pages/resellers.php', __('changes_saved'), 'success');
    }

    if ($action === 'toggle_active') {
        $resellerId = (int) ($_POST['reseller_id'] ?? 0);
        $statusStmt = $panelDb->prepare('SELECT username, is_active FROM panel_users WHERE id = :id');
        $statusStmt->execute(['id' => $resellerId]);
        $beforeStatus = $statusStmt->fetch(PDO::FETCH_ASSOC);
        if ($beforeStatus) {
            $panelDb->prepare('UPDATE panel_users SET is_active = NOT is_active WHERE id = :id')->execute(['id' => $resellerId]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'reseller_status_changed', 'panel_user', $resellerId, null,
                ['username' => $beforeStatus['username'], 'is_active' => (int) $beforeStatus['is_active']],
                ['username' => $beforeStatus['username'], 'is_active' => (int) !$beforeStatus['is_active']]);
        }
        redirectWithMessage(APP_BASE_URL . '/pages/resellers.php', __('reseller_toggled'), 'success');
    }

    if ($action === 'delete') {
        $resellerId = (int) ($_POST['reseller_id'] ?? 0);
        $countStmt = $panelDb->prepare('SELECT COUNT(*) FROM accounts WHERE owner_id = :id');
        $countStmt->execute(['id' => $resellerId]);
        if ((int) $countStmt->fetchColumn() > 0) {
            redirectWithMessage(APP_BASE_URL . '/pages/resellers.php', __('reseller_has_accounts'), 'error');
        }
        $beforeStmt = $panelDb->prepare('SELECT username, full_name, email, user_quota, can_manage_plans, can_delete_accounts, is_active FROM panel_users WHERE id = :id');
        $beforeStmt->execute(['id' => $resellerId]);
        $before = $beforeStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $panelDb->prepare('DELETE FROM panel_users WHERE id = :id')->execute(['id' => $resellerId]);
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'reseller_deleted', 'panel_user', $resellerId, null, $before, null);
        redirectWithMessage(APP_BASE_URL . '/pages/resellers.php', __('reseller_deleted'), 'success');
    }
}

$resellers = $panelDb->query(
    "SELECT pu.*, (SELECT COUNT(*) FROM accounts WHERE owner_id = pu.id) AS account_count
     FROM panel_users pu
     WHERE pu.role_id = (SELECT id FROM roles WHERE name = 'reseller')
     ORDER BY pu.created_at DESC"
)->fetchAll();
$resellerPlanAccess = [];
foreach ($panelDb->query('SELECT reseller_id, plan_id FROM reseller_plan_access')->fetchAll() as $accessRow) $resellerPlanAccess[(int)$accessRow['reseller_id']][] = (int)$accessRow['plan_id'];

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('resellers'); ?></h2>
            <div class="card-subtitle"><?php echo count($resellers); ?> <?php echo __("resellers_registered"); ?></div>
        </div>
        <button class="btn btn-primary" data-modal-open="modal-create-reseller"><?php echo __('add_reseller'); ?></button>
    </div>

    <?php if (empty($resellers)): ?>
        <div class="empty-state"><div class="icon"><?php echo icon('user-star'); ?></div><?php echo __('no_reseller_yet'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th><?php echo __('username_label'); ?></th><th><?php echo __('name_email'); ?></th><th><?php echo __('account_quota'); ?></th><th><?php echo __('plan_access'); ?></th><th><?php echo __('delete_account_label'); ?></th><th><?php echo __('status_label'); ?></th><th><?php echo __('actions'); ?></th></tr>
                </thead>
                <tbody>
                <?php foreach ($resellers as $r): ?>
                    <tr>
                        <td class="mono"><?php echo e($r['username']); ?></td>
                        <td><?php echo e($r['full_name']) ?: '-'; ?><br><span class="text-muted" style="font-size:.78rem;"><?php echo e($r['email']); ?></span></td>
                        <td class="mono"><?php echo $r['account_count']; ?> / <?php echo $r['user_quota'] ?? '∞'; ?></td>
                        <td><?php echo $r['can_manage_plans'] ? '<span class="text-success">' . __('has') . '</span>' : '<span class="text-muted">' . __('has_not') . '</span>'; ?></td>
                        <td><?php echo $r['can_delete_accounts'] ? '<span class="text-success">' . __('has') . '</span>' : '<span class="text-muted">' . __('has_not') . '</span>'; ?></td>
                        <td>
                            <form method="POST" style="display:inline;">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="reseller_id" value="<?php echo $r['id']; ?>">
                                <button type="submit" class="badge status-<?php echo $r['is_active'] ? 'active' : 'disabled'; ?>" style="border:none;cursor:pointer;">
                                    <span class="dot"></span><?php echo $r['is_active'] ? __('active') : __('inactive'); ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <div class="btn-group">
                                <button class="btn btn-secondary btn-sm" data-modal-open="edit-reseller-<?php echo $r['id']; ?>"><?php echo __('edit'); ?></button>
                                <form method="POST" data-confirm="<?php echo __e('confirm_delete_reseller', ['name' => e($r['username'])]); ?>">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="reseller_id" value="<?php echo $r['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><?php echo __('delete'); ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="modal-overlay" id="modal-create-reseller">
    <div class="modal-box">
        <div class="modal-box-header"><h3><?php echo __('new_reseller'); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create">
            <div class="form-row">
                <div class="form-group"><label class="form-label"><?php echo __('username_req'); ?></label><input type="text" name="username" class="form-control" required></div>
                <div class="form-group"><label class="form-label"><?php echo __('password_req'); ?></label><input type="text" name="password" class="form-control" required></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label"><?php echo __('full_name_label'); ?></label><input type="text" name="full_name" class="form-control"></div>
                <div class="form-group"><label class="form-label"><?php echo __('email'); ?></label><input type="email" name="email" class="form-control"></div>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('account_quota_count'); ?></label>
                <input type="number" name="user_quota" class="form-control" min="0" placeholder="<?php echo __e('empty_unlimited'); ?>">
            </div>
            <div class="form-group form-check"><input type="checkbox" name="can_manage_plans" id="cmp-new"><label for="cmp-new"><?php echo __('can_manage_plans_label'); ?></label></div>
<div class="form-group"><label class="form-label"><?php echo __('admin_plan_access'); ?></label><div class="form-hint"><?php echo __('admin_plan_access_hint'); ?></div><div style="max-height:180px;overflow:auto;border:1px solid var(--border);border-radius:8px;padding:10px;"><?php if (empty($adminPlans)): ?><span class="text-muted"><?php echo __('no_admin_plans_available'); ?></span><?php endif; ?><?php foreach ($adminPlans as $adminPlan): ?><label class="form-check" style="display:flex;gap:8px;align-items:center;margin:6px 0;"><input type="checkbox" name="admin_plan_ids[]" value="<?php echo (int)$adminPlan['id']; ?>"><span><?php echo e($adminPlan['name']); ?></span></label><?php endforeach; ?></div></div>
            <div class="form-group form-check"><input type="checkbox" name="can_delete_accounts" id="cda-new"><label for="cda-new"><?php echo __('can_delete_accounts'); ?></label></div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('create_reseller_label'); ?></button>
        </form>
    </div>
</div>

<?php foreach ($resellers as $r): ?>
<div class="modal-overlay" id="edit-reseller-<?php echo $r['id']; ?>">
    <div class="modal-box">
        <div class="modal-box-header"><h3>ویرایش <span class="mono"><?php echo e($r['username']); ?></span></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="reseller_id" value="<?php echo $r['id']; ?>">
            <div class="form-group"><label class="form-label"><?php echo __('new_password'); ?></label><input type="text" name="password" class="form-control" placeholder="<?php echo __e('leave_empty_to_keep'); ?>"></div>
            <div class="form-row">
                <div class="form-group"><label class="form-label"><?php echo __('full_name_label'); ?></label><input type="text" name="full_name" class="form-control" value="<?php echo e($r['full_name']); ?>"></div>
                <div class="form-group"><label class="form-label"><?php echo __('email'); ?></label><input type="email" name="email" class="form-control" value="<?php echo e($r['email']); ?>"></div>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('account_quota_count'); ?></label>
                <input type="number" name="user_quota" class="form-control" min="0" value="<?php echo e((string) $r['user_quota']); ?>" placeholder="<?php echo __e('empty_unlimited'); ?>">
            </div>
            <div class="form-group form-check"><input type="checkbox" name="can_manage_plans" id="cmp-<?php echo $r['id']; ?>" <?php echo $r['can_manage_plans']?'checked':''; ?>><label for="cmp-<?php echo $r['id']; ?>"><?php echo __('can_manage_plans_label'); ?></label></div>
<div class="form-group"><label class="form-label"><?php echo __('admin_plan_access'); ?></label><div class="form-hint"><?php echo __('admin_plan_access_hint'); ?></div><div style="max-height:180px;overflow:auto;border:1px solid var(--border);border-radius:8px;padding:10px;"><?php if (empty($adminPlans)): ?><span class="text-muted"><?php echo __('no_admin_plans_available'); ?></span><?php endif; ?><?php foreach ($adminPlans as $adminPlan): ?><label class="form-check" style="display:flex;gap:8px;align-items:center;margin:6px 0;"><input type="checkbox" name="admin_plan_ids[]" value="<?php echo (int)$adminPlan['id']; ?>" <?php echo in_array((int)$adminPlan['id'], $resellerPlanAccess[(int)$r['id']] ?? [], true) ? 'checked' : ''; ?>><span><?php echo e($adminPlan['name']); ?></span></label><?php endforeach; ?></div></div>
            <div class="form-group form-check"><input type="checkbox" name="can_delete_accounts" id="cda-<?php echo $r['id']; ?>" <?php echo $r['can_delete_accounts']?'checked':''; ?>><label for="cda-<?php echo $r['id']; ?>"><?php echo __('can_delete_accounts'); ?></label></div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('save_changes'); ?></button>
        </form>
    </div>
</div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
