<?php
require_once __DIR__ . '/../includes/account_helpers.php';

$pageTitle = __('group_accounts');
$panelDb = getPanelDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('invalid_request'), 'error');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $color = trim($_POST['color'] ?? '#6366f1');
        $desc = trim($_POST['description'] ?? '');

        if ($name === '') {
            redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('group_name_required'), 'error');
        }
        try {
            $stmt = $panelDb->prepare(
                'INSERT INTO account_groups (owner_id, name, color, description) VALUES (:owner_id, :name, :color, :desc)'
            );
            $stmt->execute(['owner_id' => $_SESSION['user_id'], 'name' => $name, 'color' => $color, 'desc' => $desc]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'group_created', 'group', (int) $panelDb->lastInsertId(), $name);
            redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('group_created'), 'success');
        } catch (PDOException $e) {
            redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('group_duplicate'), 'error');
        }
    }

    if ($action === 'delete') {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $stmt = $panelDb->prepare('SELECT * FROM account_groups WHERE id = :id AND owner_id = :owner_id');
        $stmt->execute(['id' => $groupId, 'owner_id' => $_SESSION['user_id']]);
        if ($stmt->fetch()) {
            $panelDb->prepare('DELETE FROM account_groups WHERE id = :id')->execute(['id' => $groupId]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'group_deleted', 'group', $groupId, null);
            redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('group_deleted'), 'success');
        }
        redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('forbidden'), 'error');
    }
}

$stmt = $panelDb->prepare(
    "SELECT g.*, (SELECT COUNT(*) FROM accounts WHERE group_id = g.id) AS account_count
     FROM account_groups g WHERE g.owner_id = :owner_id ORDER BY g.name"
);
$stmt->execute(['owner_id' => $_SESSION['user_id']]);
$groups = $stmt->fetchAll();

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('my_groups'); ?></h2>
            <div class="card-subtitle"><?php echo __('groups_subtitle'); ?></div>
        </div>
        <button class="btn btn-primary" data-modal-open="modal-create-group"><?php echo __('add_group'); ?></button>
    </div>

    <?php if (empty($groups)): ?>
        <div class="empty-state"><div class="icon"><?php echo icon('folders'); ?></div><?php echo __('no_group_created'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th><?php echo __('color'); ?></th><th><?php echo __('group_name'); ?></th><th><?php echo __('description'); ?></th><th><?php echo __('account_count'); ?></th><th><?php echo __('actions'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($groups as $g): ?>
                    <tr>
                        <td><span style="display:inline-block;width:16px;height:16px;border-radius:4px;background:<?php echo e($g['color']); ?>;"></span></td>
                        <td><?php echo e($g['name']); ?></td>
                        <td class="text-muted"><?php echo e($g['description']) ?: '-'; ?></td>
                        <td class="mono"><?php echo $g['account_count']; ?></td>
                        <td>
                            <form method="POST" data-confirm="<?php echo __e('confirm_delete_group', ['name' => e($g['name'])]); ?>">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="group_id" value="<?php echo $g['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-sm"><?php echo __('delete'); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="modal-overlay" id="modal-create-group">
    <div class="modal-box">
        <div class="modal-box-header"><h3><?php echo __('new_group'); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label class="form-label"><?php echo __('group_name_req'); ?></label>
                <input type="text" name="name" class="form-control" required placeholder="<?php echo __e('group_example'); ?>">
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('color'); ?></label>
                <input type="color" name="color" class="form-control" value="#6366f1" style="height:42px; cursor:pointer;">
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('description'); ?></label>
                <textarea name="description" class="form-control" rows="2"></textarea>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('create_group_label'); ?></button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
