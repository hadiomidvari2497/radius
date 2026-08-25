<?php
require_once __DIR__ . '/../includes/account_helpers.php';
requirePermission('hotspot.view');

$pageTitle = __('hotspot');
$panelDb = getPanelDB();

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && hasPermission('hotspot.manage')) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/hotspot.php', __('invalid_request'), 'error');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $user = trim($_POST['username'] ?? '');
        $pass = $_POST['password'] ?? '';
        $profile = $_POST['profile_name'] ?? 'default';
        $rateUp = $_POST['rate_limit_up'] ?? '';
        $rateDown = $_POST['rate_limit_down'] ?? '';
        $mac = $_POST['mac_address'] ?? '';
        $validUntil = $_POST['valid_until'] ?? '';
        $note = trim($_POST['note'] ?? '');

        if ($user === '' || $pass === '') {
            redirectWithMessage(APP_BASE_URL . '/pages/hotspot.php', __('username_password_required'), 'error');
        }

        try {
            $panelDb->prepare(
                'INSERT INTO hotspot_users (username, password, owner_id, profile_name, rate_limit_up, rate_limit_down, mac_address, valid_until, note)
                 VALUES (:u, :p, :oid, :pn, :ru, :rd, :mac, :vu, :nt)'
            )->execute([
                'u' => $user, 'p' => $pass, 'oid' => $_SESSION['user_id'],
                'pn' => $profile, 'ru' => $rateUp ?: null, 'rd' => $rateDown ?: null,
                'mac' => $mac ?: null, 'vu' => $validUntil ?: null, 'nt' => $note
            ]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'hotspot_created', 'hotspot', (int)$panelDb->lastInsertId(), $user);
            redirectWithMessage(APP_BASE_URL . '/pages/hotspot.php', __('hotspot_created'), 'success');
        } catch (PDOException $e) {
            redirectWithMessage(APP_BASE_URL . '/pages/hotspot.php', __('hotspot_duplicate'), 'error');
        }
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $panelDb->prepare('UPDATE hotspot_users SET is_active = NOT is_active WHERE id = :id AND owner_id = :oid')
            ->execute(['id' => $id, 'oid' => $_SESSION['user_id']]);
        redirectWithMessage(APP_BASE_URL . '/pages/hotspot.php', __('status_changed'), 'success');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $panelDb->prepare('DELETE FROM hotspot_users WHERE id = :id AND owner_id = :oid')
            ->execute(['id' => $id, 'oid' => $_SESSION['user_id']]);
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'hotspot_deleted', 'hotspot', $id, null);
        redirectWithMessage(APP_BASE_URL . '/pages/hotspot.php', __('user_deleted'), 'success');
    }
}

// Load hotspot users
if (isAdmin()) {
    $users = $panelDb->query(
        'SELECT h.*, pu.username AS owner_name FROM hotspot_users h
         LEFT JOIN panel_users pu ON pu.id = h.owner_id ORDER BY h.created_at DESC'
    )->fetchAll();
} else {
    $stmt = $panelDb->prepare(
        'SELECT h.*, pu.username AS owner_name FROM hotspot_users h
         LEFT JOIN panel_users pu ON pu.id = h.owner_id
         WHERE h.owner_id = :uid ORDER BY h.created_at DESC'
    );
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    $users = $stmt->fetchAll();
}

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('hotspot_users'); ?></h2>
            <div class="card-subtitle"><?php echo __('hotspot_subtitle'); ?></div>
        </div>
        <?php if (hasPermission('hotspot.manage')): ?>
        <button class="btn btn-primary" data-modal-open="modal-create-hotspot"><?php echo __('add_user'); ?></button>
        <?php endif; ?>
    </div>

    <?php if (empty($users)): ?>
        <div class="empty-state"><div class="icon">📶</div><?php echo __('no_hotspot_user'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th><?php echo __('username_label'); ?></th>
                        <th><?php echo __('profile'); ?></th>
                        <th><?php echo __('rate_limit'); ?></th>
                        <th>MAC</th>
                        <th><?php echo __('expiry'); ?></th>
                        <th><?php echo __('status_label'); ?></th>
                        <?php if (isAdmin()): ?><th><?php echo __('owner'); ?></th><?php endif; ?>
                        <th><?php echo __('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td class="mono"><?php echo e($u['username']); ?></td>
                        <td><?php echo e($u['profile_name']); ?></td>
                        <td class="mono">
                            <?php if ($u['rate_limit_up'] || $u['rate_limit_down']): ?>
                                ↑<?php echo e($u['rate_limit_up']); ?> / ↓<?php echo e($u['rate_limit_down']); ?>
                            <?php else: ?>
                                <span class="text-muted"><?php echo __('unlimited_label'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="mono"><?php echo e($u['mac_address']) ?: '-'; ?></td>
                        <td><?php echo $u['valid_until'] ? formatDate($u['valid_until']) : __('unlimited'); ?></td>
                        <td>
                            <form method="POST" style="display:inline;">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?php echo $u['id']; ?>">
                                <button type="submit" class="badge status-<?php echo $u['is_active'] ? 'active' : 'disabled'; ?>" style="border:none;cursor:pointer;">
                                    <span class="dot"></span><?php echo $u['is_active'] ? __('active') : __('inactive'); ?>
                                </button>
                            </form>
                        </td>
                        <?php if (isAdmin()): ?><td class="text-muted"><?php echo e($u['owner_name']); ?></td><?php endif; ?>
                        <td>
                            <?php if (hasPermission('hotspot.manage')): ?>
                            <form method="POST" style="display:inline;" data-confirm="<?php echo __e('confirm_delete_user', ['name' => e($u['username'])]); ?>">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo $u['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-sm"><?php echo __('delete'); ?></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if (hasPermission('hotspot.manage')): ?>
<!-- Modal Create -->
<div class="modal-overlay" id="modal-create-hotspot">
    <div class="modal-box">
        <div class="modal-box-header"><h3><?php echo __('new_hotspot_user'); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create">
            <div class="form-row">
                <div class="form-group"><label class="form-label"><?php echo __('username_req'); ?></label><input type="text" name="username" class="form-control" required></div>
                <div class="form-group"><label class="form-label"><?php echo __('password_req'); ?></label><input type="text" name="password" class="form-control" required></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label"><?php echo __('profile'); ?></label><input type="text" name="profile_name" class="form-control" value="default"></div>
                <div class="form-group"><label class="form-label">MAC Address</label><input type="text" name="mac_address" class="form-control" placeholder="<?php echo __e('optional'); ?>"></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Rate Limit Up</label><input type="text" name="rate_limit_up" class="form-control" placeholder="<?php echo __e('rate_example'); ?>"></div>
                <div class="form-group"><label class="form-label">Rate Limit Down</label><input type="text" name="rate_limit_down" class="form-control" placeholder="<?php echo __e('rate_example_down'); ?>"></div>
            </div>
            <div class="form-group"><label class="form-label"><?php echo __('expiry_date'); ?></label><input type="datetime-local" name="valid_until" class="form-control"></div>
            <div class="form-group"><label class="form-label"><?php echo __('note'); ?></label><input type="text" name="note" class="form-control"></div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('create_user'); ?></button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
