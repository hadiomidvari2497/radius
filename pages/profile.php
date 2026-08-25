<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';

$pageTitle = __('my_profile');
$panelDb = getPanelDB();
$user = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('invalid_request'), 'error');
    }
    $action = $_POST['action'] ?? '';

    // ---- ویرایش پروفایل شخصی ----
    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        $stmt = $panelDb->prepare('UPDATE panel_users SET full_name = :fn, email = :em WHERE id = :id');
        $stmt->execute(['fn' => $fullName, 'em' => $email, 'id' => $_SESSION['user_id']]);
        $_SESSION['full_name'] = $fullName;

        if ($newPassword !== '') {
            if (!password_verify($currentPassword, $user['password_hash'])) {
                redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('current_password_wrong'), 'error');
            } elseif (strlen($newPassword) < 6) {
                redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('password_too_short'), 'error');
            } elseif ($newPassword !== $confirmPassword) {
                redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('password_mismatch'), 'error');
            } else {
                $panelDb->prepare('UPDATE panel_users SET password_hash = :p WHERE id = :id')
                    ->execute(['p' => password_hash($newPassword, PASSWORD_BCRYPT), 'id' => $_SESSION['user_id']]);
                logActivity($_SESSION['user_id'], $_SESSION['username'], 'password_changed', 'panel_user', $_SESSION['user_id'], null);
                redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('profile_password_updated'), 'success');
            }
        }

        logActivity($_SESSION['user_id'], $_SESSION['username'], 'profile_updated', 'panel_user', $_SESSION['user_id'], null);
        redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('profile_updated'), 'success');
    }

    // ---- (نیازمند مجوز admins.manage) ساخت ادمین جدید ----
    if ($action === 'create_admin') {
        requirePermission('admins.manage');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $permissionGroupId = (int) ($_POST['permission_group_id'] ?? 0);

        if ($username === '' || strlen($password) < 6) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('username_password_min6'), 'error');
        }
        if ($permissionGroupId <= 0) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('permission_group_required'), 'error');
        }

        try {
            $roleId = $panelDb->query("SELECT id FROM roles WHERE name = 'admin'")->fetchColumn();
            $stmt = $panelDb->prepare(
                'INSERT INTO panel_users (username, password_hash, full_name, email, role_id, permission_group_id, parent_id, can_manage_plans, can_delete_accounts)
                 VALUES (:u, :p, :fn, :em, :rid, :pgid, NULL, 1, 1)'
            );
            $stmt->execute([
                'u' => $username, 'p' => password_hash($password, PASSWORD_BCRYPT),
                'fn' => $fullName, 'em' => $email, 'rid' => $roleId, 'pgid' => $permissionGroupId,
            ]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'admin_created', 'panel_user', (int) $panelDb->lastInsertId(), $username);
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('admin_created'), 'success');
        } catch (PDOException $e) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('username_taken'), 'error');
        }
    }

    // ---- (نیازمند مجوز admins.manage) ویرایش گروه دسترسی یک ادمین ----
    if ($action === 'update_admin') {
        requirePermission('admins.manage');
        $targetId = (int) ($_POST['admin_id'] ?? 0);
        $permissionGroupId = (int) ($_POST['permission_group_id'] ?? 0);
        $newPassword = $_POST['password'] ?? '';

        $targetStmt = $panelDb->prepare('SELECT * FROM panel_users WHERE id = :id');
        $targetStmt->execute(['id' => $targetId]);
        $target = $targetStmt->fetch();

        if (!$target) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('user_not_found'), 'error');
        }

        // ادمین محافظت‌شده همیشه باید در گروه Super Admin بماند، حتی توسط خودش قابل تغییر نیست
        if ((int) $target['is_protected'] === 1 && $permissionGroupId !== SUPER_ADMIN_GROUP_ID) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('admin_group_locked'), 'error');
        }

        if ($permissionGroupId > 0) {
            $panelDb->prepare('UPDATE panel_users SET permission_group_id = :pgid WHERE id = :id')
                ->execute(['pgid' => $permissionGroupId, 'id' => $targetId]);
        }

        if ($newPassword !== '' && strlen($newPassword) >= 6) {
            $panelDb->prepare('UPDATE panel_users SET password_hash = :p WHERE id = :id')
                ->execute(['p' => password_hash($newPassword, PASSWORD_BCRYPT), 'id' => $targetId]);
        }

        logActivity($_SESSION['user_id'], $_SESSION['username'], 'admin_updated', 'panel_user', $targetId, null);
        redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('changes_saved'), 'success');
    }

    // ---- (نیازمند مجوز admins.manage) حذف یک ادمین دیگر ----
    if ($action === 'delete_admin') {
        requirePermission('admins.manage');
        $targetId = (int) ($_POST['admin_id'] ?? 0);

        if ($targetId === (int) $_SESSION['user_id']) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('cannot_delete_self'), 'error');
        }

        $targetStmt = $panelDb->prepare('SELECT is_protected FROM panel_users WHERE id = :id');
        $targetStmt->execute(['id' => $targetId]);
        $target = $targetStmt->fetch();

        if (!$target) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('user_not_found'), 'error');
        }
        if ((int) $target['is_protected'] === 1) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('admin_protected'), 'error');
        }

        $adminCount = (int) $panelDb->query("SELECT COUNT(*) FROM panel_users WHERE role_id = (SELECT id FROM roles WHERE name = 'admin')")->fetchColumn();
        if ($adminCount <= 1) {
            redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('must_keep_admin'), 'error');
        }

        $panelDb->prepare("DELETE FROM panel_users WHERE id = :id AND role_id = (SELECT id FROM roles WHERE name = 'admin')")
            ->execute(['id' => $targetId]);
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'admin_deleted', 'panel_user', $targetId, null);
        redirectWithMessage(APP_BASE_URL . '/pages/profile.php', __('admin_deleted'), 'success');
    }
}

// لیست ادمین‌ها و گروه‌های دسترسی (فقط برای کسانی که مجوز admins.manage دارند)
$admins = [];
$permissionGroups = [];
if (hasPermission('admins.manage')) {
    $admins = $panelDb->query(
        "SELECT pu.*, pg.name AS group_name
         FROM panel_users pu
         LEFT JOIN permission_groups pg ON pg.id = pu.permission_group_id
         WHERE pu.role_id = (SELECT id FROM roles WHERE name = 'admin')
         ORDER BY pu.created_at ASC"
    )->fetchAll();
    $permissionGroups = $panelDb->query('SELECT * FROM permission_groups ORDER BY is_system DESC, name')->fetchAll();
}

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('account_info'); ?></h2>
            <div class="card-subtitle"><?php echo __('edit_name_email_password'); ?></div>
        </div>
    </div>

    <form method="POST">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="update_profile">

        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?php echo __('username_label'); ?></label>
                <input type="text" class="form-control" value="<?php echo e($user['username']); ?>" disabled>
                <div class="form-hint"><?php echo __('username_immutable'); ?></div>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('role'); ?></label>
                <input type="text" class="form-control" value="<?php echo $user['role_name'] === 'admin' ? __('super_admin') : __('reseller'); ?>" disabled>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?php echo __('full_name_label'); ?></label>
                <input type="text" name="full_name" class="form-control" value="<?php echo e($user['full_name']); ?>">
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('email'); ?></label>
                <input type="email" name="email" class="form-control" value="<?php echo e($user['email']); ?>">
            </div>
        </div>

        <hr style="border-color: var(--border-subtle); margin: 20px 0;">
        <h3 style="font-size: 0.95rem; margin-bottom: 14px;"><?php echo __('change_password_optional'); ?></h3>

        <div class="form-group">
            <label class="form-label"><?php echo __('current_password'); ?></label>
            <input type="password" name="current_password" class="form-control" placeholder="<?php echo __e('enter_current_password'); ?>" autocomplete="current-password">
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?php echo __('new_password'); ?></label>
                <input type="password" name="new_password" class="form-control" placeholder="<?php echo __e('min6_chars'); ?>" autocomplete="new-password">
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('repeat_new_password'); ?></label>
                <input type="password" name="confirm_password" class="form-control" autocomplete="new-password">
            </div>
        </div>

        <button type="submit" class="btn btn-primary"><?php echo __('save_changes'); ?></button>
    </form>
</div>

<?php if (hasPermission('admins.manage')): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('system_admins'); ?></h2>
            <div class="card-subtitle"><?php echo __('perm_group_desc2'); ?></div>
        </div>
        <div class="btn-group">
            <a href="<?php echo APP_BASE_URL; ?>/pages/permission_groups.php" class="btn btn-secondary"><?php echo __('permission_groups_label'); ?></a>
            <button class="btn btn-primary" data-modal-open="modal-create-admin"><?php echo __('add_admin'); ?></button>
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th><?php echo __('username_label'); ?></th><th><?php echo __('name_email'); ?></th><th><?php echo __('permission_group'); ?></th><th><?php echo __('last_login'); ?></th><th><?php echo __('actions'); ?></th></tr></thead>
            <tbody>
            <?php foreach ($admins as $a): ?>
                <tr>
                    <td class="mono">
                        <?php echo e($a['username']); ?>
                        <?php if ((int) $a['id'] === (int) $_SESSION['user_id']): ?>
                            <span class="text-muted" style="font-size:0.78rem;"><?php echo __('yourself'); ?></span>
                        <?php endif; ?>
                        <?php if ((int) $a['is_protected'] === 1): ?>
                            <span class="badge status-active" style="margin-right:4px;" title="<?php echo __e('admin_protected_short'); ?>"><?php echo __('protected'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e($a['full_name']) ?: '-'; ?><br><span class="text-muted" style="font-size:.78rem;"><?php echo e($a['email']); ?></span></td>
                    <td><?php echo e($a['group_name']) ?: '<span class="text-muted">' . __('no_group') . '</span>'; ?></td>
                    <td class="text-muted mono"><?php echo $a['last_login_at'] ? formatDate($a['last_login_at']) : __('not_logged_in'); ?></td>
                    <td>
                        <div class="btn-group">
                            <button class="btn btn-secondary btn-sm" data-modal-open="edit-admin-<?php echo $a['id']; ?>"><?php echo __('edit'); ?></button>
                            <?php if ((int) $a['id'] !== (int) $_SESSION['user_id'] && (int) $a['is_protected'] !== 1): ?>
                            <form method="POST" data-confirm="<?php echo __e('confirm_delete_admin', ['name' => e($a['username'])]); ?>">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="delete_admin">
                                <input type="hidden" name="admin_id" value="<?php echo $a['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-sm"><?php echo __('delete'); ?></button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-overlay" id="modal-create-admin">
    <div class="modal-box">
        <div class="modal-box-header"><h3><?php echo __('new_admin'); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create_admin">
            <div class="form-row">
                <div class="form-group"><label class="form-label"><?php echo __('username_req'); ?></label><input type="text" name="username" class="form-control" required></div>
                <div class="form-group"><label class="form-label"><?php echo __('password_req'); ?></label><input type="text" name="password" class="form-control" required></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label"><?php echo __('full_name_label'); ?></label><input type="text" name="full_name" class="form-control"></div>
                <div class="form-group"><label class="form-label"><?php echo __('email'); ?></label><input type="email" name="email" class="form-control"></div>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('permission_group_req'); ?></label>
                <select name="permission_group_id" class="form-control" required>
                    <option value=""><?php echo __('select_placeholder2'); ?></option>
                    <?php foreach ($permissionGroups as $pg): ?>
                        <option value="<?php echo $pg['id']; ?>"><?php echo e($pg['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('create_admin'); ?></button>
        </form>
    </div>
</div>

<?php foreach ($admins as $a): ?>
<div class="modal-overlay" id="edit-admin-<?php echo $a['id']; ?>">
    <div class="modal-box">
        <div class="modal-box-header"><h3>ویرایش <span class="mono"><?php echo e($a['username']); ?></span></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="update_admin">
            <input type="hidden" name="admin_id" value="<?php echo $a['id']; ?>">
            <div class="form-group">
                <label class="form-label"><?php echo __('permission_group'); ?></label>
                <select name="permission_group_id" class="form-control" <?php echo (int) $a['is_protected'] === 1 ? 'disabled' : ''; ?>>
                    <?php foreach ($permissionGroups as $pg): ?>
                        <option value="<?php echo $pg['id']; ?>" <?php echo (int) $a['permission_group_id'] === (int) $pg['id'] ? 'selected' : ''; ?>><?php echo e($pg['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ((int) $a['is_protected'] === 1): ?>
                    <div class="form-hint"><?php echo __('admin_stays_super'); ?></div>
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('new_password'); ?></label>
                <input type="text" name="password" class="form-control" placeholder="<?php echo __e('leave_empty_to_keep'); ?>">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('save_changes'); ?></button>
        </form>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
