<?php
require_once __DIR__ . '/../includes/account_helpers.php';

$assignablePlans = getAssignablePlans();
$resellerOwnsPlans = false;
if (isReseller()) {
    $ownPlansStmt = getPanelDB()->prepare('SELECT 1 FROM plans WHERE owner_id = :owner_id LIMIT 1');
    $ownPlansStmt->execute(['owner_id' => (int) $_SESSION['user_id']]);
    $resellerOwnsPlans = (bool) $ownPlansStmt->fetchColumn();
}
$canView = canManagePlans()
    || (isAdmin() && hasPermission('plans.view'))
    || (isReseller() && (!empty($assignablePlans) || $resellerOwnsPlans));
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
            $newPlanId = (int) $panelDb->lastInsertId();
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_created', 'plan', $newPlanId, $name, null, [
                'name' => $name, 'description' => $description, 'duration_days' => $durationDays,
                'upload_limit_mb' => $uploadLimit, 'download_limit_mb' => $downloadLimit,
                'total_limit_mb' => $totalLimit, 'simultaneous_use' => $simultaneous, 'is_active' => 1,
            ]);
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
            $afterStmt = $panelDb->prepare('SELECT name, description, duration_days, upload_limit_mb, download_limit_mb, total_limit_mb, simultaneous_use, is_active FROM plans WHERE id = :id');
            $afterStmt->execute(['id' => $planId]);
            $after = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $before = array_intersect_key($plan, array_flip(['name', 'description', 'duration_days', 'upload_limit_mb', 'download_limit_mb', 'total_limit_mb', 'simultaneous_use', 'is_active']));
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_updated', 'plan', $planId, $name, $before, $after);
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
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_status_changed', 'plan', $planId, null,
                ['is_active' => (int) $plan['is_active']], ['is_active' => (int) !$plan['is_active']]);
        }
        redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('plan_toggled'), 'success');
    }

    if ($action === 'delete') {
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $check = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
        $check->execute(['id' => $planId]);
        $plan = $check->fetch();
        if ($plan && (isAdmin() || (int) $plan['owner_id'] === (int) $_SESSION['user_id'])) {
            $before = array_intersect_key($plan, array_flip(['name', 'description', 'duration_days', 'upload_limit_mb', 'download_limit_mb', 'total_limit_mb', 'simultaneous_use', 'is_active']));
            $panelDb->prepare('DELETE FROM plans WHERE id = :id')->execute(['id' => $planId]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_deleted', 'plan', $planId, null, $before, null);
            redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('plan_deleted'), 'success');
        }
        redirectWithMessage(APP_BASE_URL . '/pages/plans.php', __('forbidden'), 'error');
    }
}

$plansStmt = isAdmin()
    ? $panelDb->query(
        'SELECT p.*, pu.username AS owner_username
         FROM plans p JOIN panel_users pu ON pu.id = p.owner_id
         ORDER BY p.is_active DESC, p.name'
    )
    : $panelDb->prepare(
        'SELECT p.*, pu.username AS owner_username
         FROM plans p JOIN panel_users pu ON pu.id = p.owner_id
         WHERE p.owner_id = :uid OR (p.is_active = 1 AND EXISTS (
             SELECT 1 FROM reseller_plan_access rpa WHERE rpa.reseller_id = :rid AND rpa.plan_id = p.id
         ))
         ORDER BY p.is_active DESC, p.name'
    );
if (!isAdmin()) {
    $plansStmt->execute(['uid' => (int) $_SESSION['user_id'], 'rid' => (int) $_SESSION['user_id']]);
}
$plans = $plansStmt->fetchAll();

// فهرست اکانت‌های استفاده‌کننده؛ ریسلر فقط اکانت‌های خودش را می‌بیند.
$usageSql = 'SELECT a.id, a.username, a.full_name, a.mobile FROM accounts a WHERE a.plan_id = :plan_id';
if (!isAdmin()) $usageSql .= ' AND a.owner_id = :owner_id';
$usageSql .= ' ORDER BY a.username';
$usageStmt = $panelDb->prepare($usageSql);
foreach ($plans as &$p) {
    $params = ['plan_id'=>(int)$p['id']];
    if (!isAdmin()) $params['owner_id'] = (int)$_SESSION['user_id'];
    $usageStmt->execute($params);
    $p['usage_accounts'] = $usageStmt->fetchAll();
    $p['usage_count'] = count($p['usage_accounts']);
}
unset($p);

require_once __DIR__ . '/../includes/layout_header.php';
?>

<link rel="stylesheet" href="<?php echo e(APP_BASE_URL . '/assets/css/manage.css?v=' . (int) @filemtime(__DIR__ . '/../assets/css/manage.css')); ?>">
<div class="mx">
    <div class="mx-toolbar">
        <input type="search" class="form-control" id="mx-plan-search" placeholder="<?php echo __e('mx_search_plan'); ?>" aria-label="<?php echo __e('mx_search_plan'); ?>">
        <div class="mx-tabs" role="group">
            <button type="button" data-filter="" aria-pressed="true"><?php echo __('all_statuses'); ?> <b><?php echo count($plans); ?></b></button>
            <button type="button" data-filter="1" aria-pressed="false"><?php echo __('active'); ?></button>
            <button type="button" data-filter="0" aria-pressed="false"><?php echo __('inactive'); ?></button>
        </div>
        <?php if (canManagePlans()): ?><button class="btn btn-primary" data-modal-open="modal-create-plan"><?php echo __('add_plan'); ?></button><?php endif; ?>
    </div>

    <?php if (empty($plans)): ?>
        <div class="mx-panel empty-state"><div class="icon"><?php echo icon('package'); ?></div><?php echo __('no_plan_created'); ?></div>
    <?php endif; ?>

    <div class="mx-plans">
        <?php foreach ($plans as $p): ?>
            <?php $mine = canManagePlans() && (isAdmin() || (int) $p['owner_id'] === (int) $_SESSION['user_id']); ?>
            <article class="mx-panel mx-plan<?php echo $p['is_active'] ? '' : ' is-off'; ?>" data-active="<?php echo $p['is_active'] ? '1' : '0'; ?>" data-name="<?php echo e(mb_strtolower($p['name'] . ' ' . $p['description'])); ?>">
                <header>
                    <h3><?php echo e($p['name']); ?></h3>
                    <span class="badge status-<?php echo $p['is_active'] ? 'active' : 'disabled'; ?>"><span class="dot"></span><?php echo $p['is_active'] ? __('active') : __('inactive'); ?></span>
                </header>
                <?php if ($p['description']): ?><p><?php echo e($p['description']); ?></p><?php endif; ?>
                <div class="mx-volume" dir="ltr">
                    <?php
                    if ($p['total_limit_mb']) {
                        echo formatMB($p['total_limit_mb']);
                    } elseif ($p['upload_limit_mb'] || $p['download_limit_mb']) {
                        echo '↓ ' . formatMB($p['download_limit_mb']) . '<small>↑ ' . formatMB($p['upload_limit_mb']) . '</small>';
                    } else {
                        echo '∞';
                    }
                    ?>
                </div>
                <dl class="mx-facts">
                    <div><dt><?php echo __('duration'); ?></dt><dd><?php echo $p['duration_days'] > 0 ? (int) $p['duration_days'] . __('days') : __('unlimited'); ?></dd></div>
                    <div><dt><?php echo __('simultaneous_use'); ?></dt><dd><?php echo (int) $p['simultaneous_use']; ?></dd></div>
                    <?php if (isAdmin()): ?><div><dt><?php echo __('creator'); ?></dt><dd><?php echo e($p['owner_username']); ?></dd></div><?php endif; ?>
                </dl>
                <details class="mx-users">
                    <summary><?php echo __('usage_count'); ?>: <b><?php echo number_format($p['usage_count']); ?></b></summary>
                    <ul>
                        <?php if (empty($p['usage_accounts'])): ?><li><?php echo __('no_accounts_for_plan'); ?></li><?php endif; ?>
                        <?php foreach ($p['usage_accounts'] as $u): ?>
                            <li><a dir="ltr" href="<?php echo APP_BASE_URL; ?>/pages/account_detail.php?id=<?php echo (int) $u['id']; ?>"><?php echo e($u['username']); ?></a> <span><?php echo e($u['full_name']); ?></span><?php if (!empty($u['mobile'])): ?> <small dir="ltr"><?php echo e($u['mobile']); ?></small><?php endif; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
                <?php if ($mine): ?>
                <footer class="mx-actions">
                    <button class="btn btn-secondary btn-sm" data-modal-open="edit-plan-<?php echo (int) $p['id']; ?>"><?php echo __('edit'); ?></button>
                    <button type="button" class="btn btn-secondary btn-sm" data-clone="edit-plan-<?php echo (int) $p['id']; ?>" data-suffix="<?php echo __e('mx_copy_suffix'); ?>"><?php echo __('mx_clone'); ?></button>
                    <form method="POST">
                        <?php echo csrfField(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="plan_id" value="<?php echo (int) $p['id']; ?>">
                        <button type="submit" class="btn btn-secondary btn-sm"><?php echo $p['is_active'] ? __('disable_label') : __('enable_label'); ?></button>
                    </form>
                    <form method="POST" data-confirm="<?php echo __e('confirm_delete_plan', ['name' => $p['name']]) . ($p['usage_count'] ? ' ' . __e('mx_plan_in_use', ['n' => $p['usage_count']]) : ''); ?>">
                        <?php echo csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="plan_id" value="<?php echo (int) $p['id']; ?>">
                        <button type="submit" class="btn btn-secondary btn-sm mx-danger-text"><?php echo __('delete'); ?></button>
                    </form>
                </footer>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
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

if (canManagePlans()) {
    renderPlanForm('modal-create-plan', __('new_plan'), 'create');
    foreach ($plans as $p) if (isAdmin() || (int)$p['owner_id'] === (int)$_SESSION['user_id']) renderPlanForm('edit-plan-' . $p['id'], __('edit_plan'), 'update', $p);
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

<script src="<?php echo e(APP_BASE_URL . '/assets/js/manage.js?v=' . (int) @filemtime(__DIR__ . '/../assets/js/manage.js')); ?>"></script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
