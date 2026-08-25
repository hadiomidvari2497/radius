<?php
require_once __DIR__ . '/../includes/account_helpers.php';

$canView = canManagePlans() || (isAdmin() && hasPermission('plans.view'));
if (!$canView) {
    http_response_code(403);
    die(__('no_section_access'));
}

$pageTitle = __('subscription_plans');
$panelDb = getPanelDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!canManagePlans()) {
        http_response_code(403);
        die(__('no_plan_manage'));
    }
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('invalid_request'), 'error');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $durationDays = (int) ($_POST['duration_days'] ?? 30);
        $limitMode = $_POST['limit_mode'] ?? 'separate'; // separate | total | unlimited

        $uploadLimit = null;
        $downloadLimit = null;
        $totalLimit = null;

        if ($limitMode === 'separate') {
            $uploadLimit = $_POST['upload_limit_gb'] !== '' ? (float) $_POST['upload_limit_gb'] * 1024 : null;
            $downloadLimit = $_POST['download_limit_gb'] !== '' ? (float) $_POST['download_limit_gb'] * 1024 : null;
        } elseif ($limitMode === 'total') {
            $totalLimit = $_POST['total_limit_gb'] !== '' ? (float) $_POST['total_limit_gb'] * 1024 : null;
        }

        $simultaneous = max(1, (int) ($_POST['simultaneous_use'] ?? 1));

        if ($name === '') {
            redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('plan_name_required'), 'error');
        }

        if ($action === 'create') {
            $stmt = $panelDb->prepare(
                'INSERT INTO plans (owner_id, name, description, duration_days, upload_limit_mb, download_limit_mb, total_limit_mb, simultaneous_use)
                 VALUES (:owner_id, :name, :desc, :days, :ul, :dl, :tl, :su)'
            );
            $stmt->execute([
                'owner_id' => $_SESSION['user_id'], 'name' => $name, 'desc' => $description, 'days' => $durationDays,
                'ul' => $uploadLimit, 'dl' => $downloadLimit, 'tl' => $totalLimit, 'su' => $simultaneous,
            ]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_created', 'plan', (int) $panelDb->lastInsertId(), $name);
            redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('plan_created'), 'success');
        } else {
            $planId = (int) ($_POST['plan_id'] ?? 0);
            $check = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
            $check->execute(['id' => $planId]);
            $plan = $check->fetch();
            if (!$plan || (!isAdmin() && (int) $plan['owner_id'] !== (int) $_SESSION['user_id'])) {
                redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('forbidden'), 'error');
            }
            $stmt = $panelDb->prepare(
                'UPDATE plans SET name=:name, description=:desc, duration_days=:days,
                 upload_limit_mb=:ul, download_limit_mb=:dl, total_limit_mb=:tl, simultaneous_use=:su
                 WHERE id=:id'
            );
            $stmt->execute([
                'name' => $name, 'desc' => $description, 'days' => $durationDays,
                'ul' => $uploadLimit, 'dl' => $downloadLimit, 'tl' => $totalLimit, 'su' => $simultaneous, 'id' => $planId,
            ]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_updated', 'plan', $planId, $name);
            redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('plan_updated'), 'success');
        }
    }

    if ($action === 'toggle') {
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $check = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
        $check->execute(['id' => $planId]);
        $plan = $check->fetch();
        if ($plan && (isAdmin() || (int) $plan['owner_id'] === (int) $_SESSION['user_id'])) {
            $panelDb->prepare('UPDATE plans SET is_active = NOT is_active WHERE id = :id')->execute(['id' => $planId]);
        }
        redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('plan_toggled'), 'success');
    }

    if ($action === 'delete') {
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $check = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
        $check->execute(['id' => $planId]);
        $plan = $check->fetch();
        if ($plan && (isAdmin() || (int) $plan['owner_id'] === (int) $_SESSION['user_id'])) {
            $panelDb->prepare('DELETE FROM plans WHERE id = :id')->execute(['id' => $planId]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_deleted', 'plan', $planId, null);
            redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('plan_deleted'), 'success');
        }
        redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('forbidden'), 'error');
    }
}

$plans = getAssignablePlans();
// تعداد اکانت‌های فعال روی هر پلن
foreach ($plans as &$p) {
    $c = $panelDb->prepare('SELECT COUNT(*) AS c FROM accounts WHERE plan_id = :id');
    $c->execute(['id' => $p['id']]);
    $p['usage_count'] = (int) $c->fetch()['c'];
}
unset($p);

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('subscription_plans_label'); ?></h2>
            <div class="card-subtitle"><?php echo __('plans_subtitle'); ?></div>
        </div>
        <button class="btn btn-primary" data-modal-open="modal-create-plan"><?php echo __('add_plan'); ?></button>
    </div>

    <?php if (empty($plans)): ?>
        <div class="empty-state"><div class="icon"><?php echo icon('package'); ?></div><?php echo __('no_plan_created'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th><?php echo __('plan_name_label'); ?></th><th><?php echo __('duration'); ?></th><th><?php echo __('volume_limit'); ?></th><th><?php echo __('simultaneous_use'); ?></th><th><?php echo __('usage_count'); ?></th>
                        <?php if (isAdmin()): ?><th><?php echo __('creator'); ?></th><?php endif; ?>
                        <th><?php echo __('status_label'); ?></th><th><?php echo __('actions'); ?></th></tr>
                </thead>
                <tbody>
                <?php foreach ($plans as $p): ?>
                    <tr>
                        <td><?php echo e($p['name']); ?><?php if ($p['description']): ?><br><span class="text-muted" style="font-size:.78rem;"><?php echo e($p['description']); ?></span><?php endif; ?></td>
                        <td class="mono"><?php echo $p['duration_days'] > 0 ? $p['duration_days'] . __('days') : __('unlimited'); ?></td>
                        <td class="mono">
                            <?php
                                if ($p['total_limit_mb']) echo formatMB($p['total_limit_mb']) . __('combined');
                                elseif ($p['upload_limit_mb'] || $p['download_limit_mb']) echo '↑' . formatMB($p['upload_limit_mb']) . ' / ↓' . formatMB($p['download_limit_mb']);
                                else echo __('unlimited');
                            ?>
                        </td>
                        <td class="mono"><?php echo $p['simultaneous_use']; ?></td>
                        <td class="mono"><?php echo $p['usage_count']; ?></td>
                        <?php if (isAdmin()): ?><td class="text-muted"><?php echo e($p['owner_username']); ?></td><?php endif; ?>
                        <td>
                            <form method="POST" style="display:inline;">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="plan_id" value="<?php echo $p['id']; ?>">
                                <button type="submit" class="badge status-<?php echo $p['is_active'] ? 'active' : 'disabled'; ?>" style="border:none;cursor:pointer;">
                                    <span class="dot"></span><?php echo $p['is_active'] ? __('active') : __('inactive'); ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <div class="btn-group">
                                <button class="btn btn-secondary btn-sm" data-modal-open="edit-plan-<?php echo $p['id']; ?>"><?php echo __('edit'); ?></button>
                                <form method="POST" data-confirm="<?php echo __e('confirm_delete_plan', ['name' => e($p['name'])]); ?>">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="plan_id" value="<?php echo $p['id']; ?>">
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

<?php
// قالب فرم پلن (برای ساخت و ویرایش هر دو استفاده می‌شود)
function renderPlanForm(string $modalId, string $title, string $action, ?array $plan = null): void {
    $isEdit = $plan !== null;
    $limitMode = 'unlimited';
    if ($isEdit) {
        if ($plan['total_limit_mb']) $limitMode = 'total';
        elseif ($plan['upload_limit_mb'] || $plan['download_limit_mb']) $limitMode = 'separate';
    }
    ?>
    <div class="modal-overlay" id="<?php echo $modalId; ?>">
        <div class="modal-box">
            <div class="modal-box-header"><h3><?php echo e($title); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="<?php echo $action; ?>">
                <?php if ($isEdit): ?><input type="hidden" name="plan_id" value="<?php echo $plan['id']; ?>"><?php endif; ?>

                <div class="form-group">
                    <label class="form-label"><?php echo __('plan_name_req'); ?></label>
                    <input type="text" name="name" class="form-control" required value="<?php echo $isEdit ? e($plan['name']) : ''; ?>" placeholder="مثلاً: پلن ۱۰۰ گیگ ماهانه">
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('description'); ?></label>
                    <input type="text" name="description" class="form-control" value="<?php echo $isEdit ? e($plan['description']) : ''; ?>">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('validity_days'); ?></label>
                        <input type="number" name="duration_days" class="form-control" min="0" value="<?php echo $isEdit ? (int)$plan['duration_days'] : 30; ?>">
                        <div class="form-hint"><?php echo __('zero_means_unlimited'); ?></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label"><?php echo __('simultaneous_count'); ?></label>
                        <input type="number" name="simultaneous_use" class="form-control" min="1" value="<?php echo $isEdit ? (int)$plan['simultaneous_use'] : 1; ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label"><?php echo __('limit_mode_label'); ?></label>
                    <select name="limit_mode" class="form-control plan-limit-mode" data-target="<?php echo $modalId; ?>">
                        <option value="unlimited" <?php echo $limitMode === 'unlimited' ? 'selected' : ''; ?>><?php echo __('unlimited_label'); ?></option>
                        <option value="separate" <?php echo $limitMode === 'separate' ? 'selected' : ''; ?>><?php echo __('separate_mode'); ?></option>
                        <option value="total" <?php echo $limitMode === 'total' ? 'selected' : ''; ?>><?php echo __('combined_total'); ?></option>
                    </select>
                </div>

                <div class="form-row limit-fields-separate" style="<?php echo $limitMode === 'separate' ? '' : 'display:none;'; ?>">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('upload_limit_gb'); ?></label>
                        <input type="number" step="0.1" name="upload_limit_gb" class="form-control" value="<?php echo $isEdit && $plan['upload_limit_mb'] ? round($plan['upload_limit_mb']/1024, 2) : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><?php echo __('download_limit_gb'); ?></label>
                        <input type="number" step="0.1" name="download_limit_gb" class="form-control" value="<?php echo $isEdit && $plan['download_limit_mb'] ? round($plan['download_limit_mb']/1024, 2) : ''; ?>">
                    </div>
                </div>

                <div class="form-group limit-fields-total" style="<?php echo $limitMode === 'total' ? '' : 'display:none;'; ?>">
                    <label class="form-label"><?php echo __('total_limit_gb'); ?></label>
                    <input type="number" step="0.1" name="total_limit_gb" class="form-control" value="<?php echo $isEdit && $plan['total_limit_mb'] ? round($plan['total_limit_mb']/1024, 2) : ''; ?>">
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo $isEdit ? __('save_changes') : __('create_plan'); ?></button>
            </form>
        </div>
    </div>
    <?php
}

renderPlanForm('modal-create-plan', __('new_plan'), 'create');
foreach ($plans as $p) {
    renderPlanForm('edit-plan-' . $p['id'], __('edit_plan'), 'update', $p);
}
?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.plan-limit-mode').forEach(function (select) {
        select.addEventListener('change', function () {
            var modal = document.getElementById(select.getAttribute('data-target'));
            if (!modal) return;
            var sep = modal.querySelector('.limit-fields-separate');
            var tot = modal.querySelector('.limit-fields-total');
            sep.style.display = select.value === 'separate' ? '' : 'none';
            tot.style.display = select.value === 'total' ? '' : 'none';
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
