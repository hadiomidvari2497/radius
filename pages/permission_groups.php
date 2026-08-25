<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';

requirePermission('admins.manage');

$pageTitle = __('permission_groups');
$panelDb = getPanelDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('invalid_request'), 'error');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $selectedPerms = $_POST['permissions'] ?? [];

        if ($name === '') {
            redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('group_name_required'), 'error');
        }

        try {
            $panelDb->beginTransaction();
            $stmt = $panelDb->prepare(
                'INSERT INTO permission_groups (name, description, is_system, created_by) VALUES (:name, :desc, 0, :by)'
            );
            $stmt->execute(['name' => $name, 'desc' => $description, 'by' => $_SESSION['user_id']]);
            $groupId = (int) $panelDb->lastInsertId();

            if (!empty($selectedPerms)) {
                $permStmt = $panelDb->prepare(
                    'INSERT INTO permission_group_items (group_id, permission_id)
                     SELECT :gid, id FROM permissions WHERE perm_key = :key'
                );
                foreach ($selectedPerms as $permKey) {
                    $permStmt->execute(['gid' => $groupId, 'key' => $permKey]);
                }
            }

            $panelDb->commit();
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'permission_group_created', 'permission_group', $groupId, $name);
            redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('permission_group_created'), 'success');
        } catch (PDOException $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('group_duplicate'), 'error');
        }
    }

    if ($action === 'update') {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $selectedPerms = $_POST['permissions'] ?? [];

        if ($groupId === SUPER_ADMIN_GROUP_ID) {
            redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('super_admin_perms_locked'), 'error');
        }

        try {
            $panelDb->beginTransaction();

            $stmt = $panelDb->prepare('UPDATE permission_groups SET name = :name, description = :desc WHERE id = :id AND is_system = 0');
            $stmt->execute(['name' => $name, 'desc' => $description, 'id' => $groupId]);

            $panelDb->prepare('DELETE FROM permission_group_items WHERE group_id = :gid')->execute(['gid' => $groupId]);

            if (!empty($selectedPerms)) {
                $permStmt = $panelDb->prepare(
                    'INSERT INTO permission_group_items (group_id, permission_id)
                     SELECT :gid, id FROM permissions WHERE perm_key = :key'
                );
                foreach ($selectedPerms as $permKey) {
                    $permStmt->execute(['gid' => $groupId, 'key' => $permKey]);
                }
            }

            $panelDb->commit();
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'permission_group_updated', 'permission_group', $groupId, $name);
            redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('permission_group_updated'), 'success');
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('update_error'), 'error');
        }
    }

    if ($action === 'delete') {
        $groupId = (int) ($_POST['group_id'] ?? 0);

        if ($groupId === SUPER_ADMIN_GROUP_ID) {
            redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('super_admin_undeletable'), 'error');
        }

        $countStmt = $panelDb->prepare('SELECT COUNT(*) FROM panel_users WHERE permission_group_id = :gid');
        $countStmt->execute(['gid' => $groupId]);
        if ((int) $countStmt->fetchColumn() > 0) {
            redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('group_in_use'), 'error');
        }

        $panelDb->prepare('DELETE FROM permission_groups WHERE id = :id AND is_system = 0')->execute(['id' => $groupId]);
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'permission_group_deleted', 'permission_group', $groupId, null);
        redirectWithMessage(APP_BASE_URL . '/pages/permission_groups.php', __('permission_group_deleted'), 'success');
    }
}

$groups = $panelDb->query(
    "SELECT g.*, (SELECT COUNT(*) FROM panel_users WHERE permission_group_id = g.id) AS member_count
     FROM permission_groups g ORDER BY g.is_system DESC, g.name"
)->fetchAll();

$permissionsByCategory = getAllPermissionsGrouped();

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('permission_groups_label'); ?></h2>
            <div class="card-subtitle"><?php echo __('perm_group_desc'); ?></div>
        </div>
        <button class="btn btn-primary" data-modal-open="modal-create-group"><?php echo __('add_group'); ?></button>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th><?php echo __('group_name'); ?></th><th><?php echo __('description'); ?></th><th><?php echo __('member_count'); ?></th><th><?php echo __('type'); ?></th><th><?php echo __('actions'); ?></th></tr></thead>
            <tbody>
            <?php foreach ($groups as $g): ?>
                <tr>
                    <td><?php echo e($g['name']); ?></td>
                    <td class="text-muted"><?php echo e($g['description']) ?: '-'; ?></td>
                    <td class="mono"><?php echo $g['member_count']; ?></td>
                    <td>
                        <?php if ($g['is_system']): ?>
                            <span class="badge status-active"><span class="dot"></span><?php echo __('systemic'); ?></span>
                        <?php else: ?>
                            <span class="text-muted"><?php echo __('custom'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="btn-group">
                            <?php if (!$g['is_system']): ?>
                                <button class="btn btn-secondary btn-sm" data-modal-open="edit-group-<?php echo $g['id']; ?>"><?php echo __('edit'); ?></button>
                                <?php if ((int) $g['member_count'] === 0): ?>
                                <form method="POST" data-confirm="<?php echo __e('confirm_delete_perm_group', ['name' => e($g['name'])]); ?>">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="group_id" value="<?php echo $g['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><?php echo __('delete'); ?></button>
                                </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:0.8rem;"><?php echo __('not_changeable'); ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
function renderPermissionCheckboxes(array $permissionsByCategory, array $checkedKeys): void {
    foreach ($permissionsByCategory as $category => $perms) {
        echo '<div style="margin-bottom:14px;">';
        echo '<div class="form-label" style="margin-bottom:8px;">' . e($category) . '</div>';
        echo '<div style="display:flex; flex-direction:column; gap:8px;">';
        foreach ($perms as $p) {
            $checked = in_array($p['perm_key'], $checkedKeys, true) ? 'checked' : '';
            $id = 'perm-' . md5($p['perm_key']) . '-' . uniqid();
            echo '<div class="form-check">
                    <input type="checkbox" name="permissions[]" value="' . e($p['perm_key']) . '" id="' . $id . '" ' . $checked . '>
                    <label for="' . $id . '">' . e($p['label']) . '</label>
                  </div>';
        }
        echo '</div></div>';
    }
}
?>

<div class="modal-overlay" id="modal-create-group">
    <div class="modal-box" style="max-width: 560px;">
        <div class="modal-box-header"><h3><?php echo __('new_permission_group'); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label class="form-label"><?php echo __('group_name_req'); ?></label>
                <input type="text" name="name" class="form-control" required placeholder="<?php echo __e('operator_example'); ?>">
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('description'); ?></label>
                <input type="text" name="description" class="form-control">
            </div>
            <hr style="border-color: var(--border-subtle); margin: 16px 0;">
            <div class="form-label" style="margin-bottom:10px;"><?php echo __('access_levels'); ?></div>
            <?php renderPermissionCheckboxes($permissionsByCategory, []); ?>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center; margin-top:10px;"><?php echo __('create_group_label'); ?></button>
        </form>
    </div>
</div>

<?php foreach ($groups as $g): if ($g['is_system']) continue; ?>
<?php $checkedKeys = getGroupPermissionKeys((int) $g['id']); ?>
<div class="modal-overlay" id="edit-group-<?php echo $g['id']; ?>">
    <div class="modal-box" style="max-width: 560px;">
        <div class="modal-box-header"><h3>ویرایش گروه: <?php echo e($g['name']); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="group_id" value="<?php echo $g['id']; ?>">
            <div class="form-group">
                <label class="form-label"><?php echo __('group_name_req'); ?></label>
                <input type="text" name="name" class="form-control" required value="<?php echo e($g['name']); ?>">
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('description'); ?></label>
                <input type="text" name="description" class="form-control" value="<?php echo e($g['description']); ?>">
            </div>
            <hr style="border-color: var(--border-subtle); margin: 16px 0;">
            <div class="form-label" style="margin-bottom:10px;"><?php echo __('access_levels'); ?></div>
            <?php renderPermissionCheckboxes($permissionsByCategory, $checkedKeys); ?>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center; margin-top:10px;"><?php echo __('save_changes'); ?></button>
        </form>
    </div>
</div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
