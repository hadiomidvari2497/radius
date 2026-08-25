<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';

requirePermission('activity_log.view');

$pageTitle = __('activity_log');
$panelDb = getPanelDB();

$page = max(1, (int) ($_GET['p'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$total = (int) $panelDb->query('SELECT COUNT(*) FROM activity_log')->fetchColumn();
$stmt = $panelDb->prepare('SELECT * FROM activity_log ORDER BY created_at DESC LIMIT :limit OFFSET :offset');
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

$actionLabels = [
    'login_success' => __('login_success'), 'login_failed' => __('login_failed_short'), 'logout' => __('logout'),
    'account_created' => __('create_account'), 'account_updated' => __('edit_account'), 'account_deleted' => __('delete_account'),
    'account_status_changed' => __('toggle_account'), 'group_created' => __('create_group'), 'group_deleted' => __('delete_group'),
    'plan_created' => __('create_plan'), 'plan_updated' => __('edit_plan'), 'plan_deleted' => __('delete_plan'),
    'reseller_created' => __('create_reseller'), 'reseller_updated' => __('edit_reseller'), 'reseller_deleted' => __('delete_reseller'),
    'nas_created' => __('add_nas'), 'nas_updated' => __('edit_nas'), 'nas_deleted' => __('delete_nas'),
    'session_disconnect' => __('manual_disconnect'),
];

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('activity_log_label'); ?></h2>
            <div class="card-subtitle"><?php echo __('count_records', ['total' => $total]); ?></div>
        </div>
    </div>

    <?php if (empty($logs)): ?>
        <div class="empty-state"><div class="icon"><?php echo icon('history'); ?></div><?php echo __('no_activity_recorded'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th><?php echo __('time'); ?></th><th><?php echo __('user'); ?></th><th><?php echo __('actions'); ?></th><th><?php echo __('target'); ?></th><th><?php echo __('description'); ?></th><th>IP</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="mono text-muted"><?php echo formatDate($log['created_at']); ?></td>
                        <td class="mono"><?php echo e($log['actor_username']) ?: '<span class="text-muted">' . __('system_label') . '</span>'; ?></td>
                        <td><?php echo e($actionLabels[$log['action']] ?? $log['action']); ?></td>
                        <td class="text-muted"><?php echo e($log['target_type']) ? e($log['target_type']) . ' #' . $log['target_id'] : '-'; ?></td>
                        <td class="text-muted"><?php echo e($log['details']) ?: '-'; ?></td>
                        <td class="mono text-muted"><?php echo e($log['ip_address']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="flex gap-8" style="justify-content:center; margin-top:18px;">
            <?php $totalPages = (int) ceil($total / $perPage); ?>
            <?php for ($i = 1; $i <= min($totalPages, 10); $i++): ?>
                <a href="?p=<?php echo $i; ?>" class="btn btn-sm <?php echo $i==$page?'btn-primary':'btn-secondary'; ?>"><?php echo $i; ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
