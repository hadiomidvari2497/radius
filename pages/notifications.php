<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/notification_helper.php';
requirePermission('notifications.view');

$pageTitle = __('notifications');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/notifications.php', __('invalid_request'), 'error');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_read' && ($_POST['id'] ?? 0)) {
        markNotificationRead((int)$_POST['id']);
    }
    if ($action === 'mark_all_read') {
        markAllNotificationsRead();
    }
    redirectWithMessage(APP_BASE_URL . '/pages/notifications.php', __('done'), 'success');
}

$notifications = getNotifications(100, false);
$unreadCount = countUnreadNotifications();

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('notifications_alerts'); ?></h2>
            <div class="card-subtitle"><?php echo __('count_unread_notif', ['count' => $unreadCount]); ?></div>
        </div>
        <?php if ($unreadCount > 0): ?>
        <form method="POST" style="display:inline;">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-secondary btn-sm"><?php echo __('mark_all_read'); ?></button>
        </form>
        <?php endif; ?>
    </div>

    <?php if (empty($notifications)): ?>
        <div class="empty-state"><div class="icon">🔔</div><?php echo __('no_notifications'); ?></div>
    <?php else: ?>
        <div style="display:flex; flex-direction:column; gap: 8px;">
        <?php foreach ($notifications as $n): ?>
            <div style="display:flex; align-items:start; padding: 12px 16px; background: <?php echo $n['is_read'] ? 'var(--bg-body)' : 'var(--bg-card)'; ?>; border-radius: var(--radius-md); border: 1px solid var(--border-color); gap:12px;">
                <div style="flex:1;">
                    <div style="font-weight:600; <?php echo !$n['is_read'] ? 'color: var(--accent);' : ''; ?>">
                        <?php if (!$n['is_read']): ?><span style="display:inline-block; width:8px;height:8px;background:var(--accent);border-radius:50%;margin-left:6px;"></span><?php endif; ?>
                        <?php echo e($n['title']); ?>
                    </div>
                    <div style="font-size:0.85rem; color: var(--text-muted); margin-top:4px;"><?php echo e($n['message']); ?></div>
                    <div style="font-size:0.72rem; color: var(--text-muted); margin-top:6px;">
                        <?php echo formatDate($n['created_at']); ?>
                        <?php if ($n['account_username']): ?> &middot; <?php echo e($n['account_username']); ?><?php endif; ?>
                    </div>
                </div>
                <?php if (!$n['is_read']): ?>
                <form method="POST" style="flex-shrink:0;">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="mark_read">
                    <input type="hidden" name="id" value="<?php echo $n['id']; ?>">
                    <button type="submit" class="btn btn-secondary btn-sm"><?php echo __('mark_read'); ?></button>
                </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
