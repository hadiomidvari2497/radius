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
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#6366f1';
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

    if ($action === 'update') {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $color = (string) ($_POST['color'] ?? '');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#6366f1';
        if ($name === '') {
            redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('group_name_required'), 'error');
        }
        $own = $panelDb->prepare('SELECT id FROM account_groups WHERE id = :id AND owner_id = :owner_id');
        $own->execute(['id' => $groupId, 'owner_id' => $_SESSION['user_id']]);
        if (!$own->fetch()) {
            redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('forbidden'), 'error');
        }
        try {
            $panelDb->prepare('UPDATE account_groups SET name = :name, color = :color, description = :desc WHERE id = :id')
                ->execute(['name' => $name, 'color' => $color, 'desc' => trim($_POST['description'] ?? ''), 'id' => $groupId]);
        } catch (PDOException $e) {
            redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('group_duplicate'), 'error');
        }
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'group_updated', 'group', $groupId, $name);
        redirectWithMessage(APP_BASE_URL . '/pages/groups.php', __('ox_group_updated'), 'success');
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

$grouped = max(1, array_sum(array_map('intval', array_column($groups, 'account_count'))));
$asset = static function (string $path): string {
    return e(APP_BASE_URL . '/' . $path . '?v=' . (int) @filemtime(__DIR__ . '/../' . $path));
};

require_once __DIR__ . '/../includes/layout_header.php';
?>
<link rel="stylesheet" href="<?php echo $asset('assets/css/ops.css'); ?>">
<div class="ox">
    <div class="ox-bar">
        <p class="ox-sub"><?php echo __('groups_subtitle'); ?></p>
        <input type="search" class="form-control" data-search placeholder="<?php echo __e('search_placeholder'); ?>" aria-label="<?php echo __e('search_placeholder'); ?>">
        <button type="button" class="btn btn-primary" data-group-new data-modal-open="modal-group"><?php echo __('add_group'); ?></button>
    </div>

    <?php if (empty($groups)): ?>
        <div class="ox-panel ox-empty"><?php echo icon('folders'); ?><p><?php echo __('no_group_created'); ?></p></div>
    <?php endif; ?>

    <ul class="ox-grid">
        <?php foreach ($groups as $g): ?>
        <li class="ox-panel ox-group" style="--group: <?php echo e($g['color']); ?>" data-text="<?php echo e(mb_strtolower($g['name'] . ' ' . $g['description'])); ?>">
            <header><i></i><h3><?php echo e($g['name']); ?></h3></header>
            <p class="ox-sub"><?php echo e($g['description'] ?: '—'); ?></p>
            <div class="ox-number"><b><?php echo (int) $g['account_count']; ?></b> <?php echo __('account_suffix_plain'); ?></div>
            <div class="ox-meter"><i style="width: <?php echo (int) round($g['account_count'] / $grouped * 100); ?>%"></i></div>
            <footer class="ox-row">
                <a class="btn btn-secondary btn-sm" href="<?php echo e(APP_BASE_URL . '/pages/accounts.php?group=' . (int) $g['id']); ?>"><?php echo __('view_accounts'); ?></a>
                <button type="button" class="btn btn-secondary btn-sm" data-modal-open="modal-group" data-group="<?php echo (int) $g['id']; ?>"
                        data-name="<?php echo e($g['name']); ?>" data-color="<?php echo e($g['color']); ?>" data-desc="<?php echo e($g['description']); ?>"><?php echo __('edit'); ?></button>
                <form method="POST" data-confirm="<?php echo __e('confirm_delete_group', ['name' => $g['name']]); ?>">
                    <?php echo csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="group_id" value="<?php echo (int) $g['id']; ?>">
                    <button type="submit" class="btn btn-secondary btn-sm ox-danger"><?php echo __('delete'); ?></button>
                </form>
            </footer>
        </li>
        <?php endforeach; ?>
    </ul>
</div>

<div class="modal-overlay" id="modal-group">
    <div class="modal-box">
        <div class="modal-box-header"><h3 data-title-new="<?php echo __e('new_group'); ?>" data-title-edit="<?php echo __e('ox_edit_group'); ?>"><?php echo __('new_group'); ?></h3><button type="button" class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST" id="ox-group-form" data-save="<?php echo __e('save_changes'); ?>" data-create="<?php echo __e('create_group_label'); ?>">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="group_id" value="">
            <div class="form-group"><label class="form-label" for="ox-name"><?php echo __('group_name_req'); ?></label>
                <input type="text" id="ox-name" name="name" class="form-control" required placeholder="<?php echo __e('group_example'); ?>"></div>
            <div class="form-group"><span class="form-label"><?php echo __('color'); ?></span>
                <div class="ox-row">
                    <?php foreach (['#6366f1', '#06b6d4', '#10b981', '#f59e0b', '#ef4444', '#ec4899', '#8b5cf6', '#64748b'] as $swatch): ?>
                        <button type="button" class="ox-swatch" style="background: <?php echo $swatch; ?>" data-swatch="<?php echo $swatch; ?>" aria-label="<?php echo $swatch; ?>"></button>
                    <?php endforeach; ?>
                    <input type="color" name="color" value="#6366f1" aria-label="<?php echo __e('color'); ?>">
                </div></div>
            <div class="form-group"><label class="form-label" for="ox-desc"><?php echo __('description'); ?></label>
                <textarea id="ox-desc" name="description" class="form-control" rows="2"></textarea></div>
            <button type="submit" class="btn btn-primary" id="ox-group-submit" style="width:100%;justify-content:center;"><?php echo __('create_group_label'); ?></button>
        </form>
    </div>
</div>
<script src="<?php echo $asset('assets/js/ops.js'); ?>"></script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
