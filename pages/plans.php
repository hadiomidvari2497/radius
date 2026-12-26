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

<?php
$isFa = currentLang() === 'fa';
$planUi = $isFa ? [
    'eyebrow' => 'مرکز مدیریت بسته‌ها',
    'hero_copy' => 'پلن‌ها را با یک نگاه مدیریت کن؛ از محدودیت حجم و اعتبار تا تعداد اتصال و کاربران هر بسته.',
    'total' => 'کل پلن‌ها',
    'active_total' => 'پلن فعال',
    'inactive_total' => 'پلن غیرفعال',
    'accounts_total' => 'اکانت‌های متصل',
    'search' => 'جست‌وجوی نام، توضیحات یا سازنده پلن...',
    'all' => 'همه پلن‌ها',
    'search_empty' => 'پلنی با این مشخصات پیدا نشد',
    'search_empty_hint' => 'عبارت جست‌وجو یا فیلتر وضعیت را تغییر بده.',
    'empty_hint' => 'هنوز بسته‌ای نساخته‌ای. اولین پلن را بساز و محدودیت‌های اتصال را تعریف کن.',
    'duration' => 'اعتبار زمانی',
    'days' => 'روز',
    'volume' => 'سقف ترافیک',
    'connections' => 'اتصال هم‌زمان',
    'connection_unit' => 'دستگاه',
    'unlimited_volume' => 'بدون محدودیت حجم',
    'combined' => 'مجموع آپلود و دانلود',
    'upload' => 'آپلود',
    'download' => 'دانلود',
    'assigned' => 'اکانت متصل',
    'assigned_plural' => 'اکانت متصل',
    'created_by' => 'سازنده',
    'read_only' => 'فقط مشاهده',
    'status_hint_active' => 'برای غیرفعال‌کردن کلیک کنید',
    'status_hint_inactive' => 'برای فعال‌کردن کلیک کنید',
    'close' => 'بستن',
    'identity' => 'مشخصات بسته',
    'identity_hint' => 'نامی واضح و توضیحی کوتاه برای شناسایی سریع پلن.',
    'limits' => 'اعتبار و محدودیت‌ها',
    'limits_hint' => 'مدت سرویس، تعداد اتصال و نوع سقف ترافیک را تنظیم کنید.',
    'name' => 'نام پلن',
    'description' => 'توضیحات',
    'validity' => 'مدت اعتبار',
    'sessions' => 'تعداد اتصال هم‌زمان',
    'unlimited_duration' => 'عدد صفر یعنی بدون انقضا',
    'save_note' => 'تنظیمات جدید روی اکانت‌هایی که از این پلن استفاده می‌کنند نیز اثر می‌گذارد.',
    'create' => 'ساخت پلن',
    'save' => 'ذخیره تغییرات',
    'no_description' => 'بدون توضیحات تکمیلی',
    'showing' => 'نمایش',
    'of' => 'از'
] : [
    'eyebrow' => 'PLAN CONTROL CENTER',
    'hero_copy' => 'Manage every package at a glance — from data and validity limits to simultaneous sessions and assigned accounts.',
    'total' => 'Total plans',
    'active_total' => 'Active plans',
    'inactive_total' => 'Inactive plans',
    'accounts_total' => 'Assigned accounts',
    'search' => 'Search by plan name, description or owner...',
    'all' => 'All plans',
    'search_empty' => 'No plans match your search',
    'search_empty_hint' => 'Try another search term or change the status filter.',
    'empty_hint' => 'You have not created a package yet. Create your first plan and define its access limits.',
    'duration' => 'Validity',
    'days' => 'days',
    'volume' => 'Traffic quota',
    'connections' => 'Simultaneous sessions',
    'connection_unit' => 'devices',
    'unlimited_volume' => 'Unlimited traffic',
    'combined' => 'Upload + download combined',
    'upload' => 'Upload',
    'download' => 'Download',
    'assigned' => 'Assigned account',
    'assigned_plural' => 'Assigned accounts',
    'created_by' => 'Created by',
    'read_only' => 'View only',
    'status_hint_active' => 'Click to deactivate',
    'status_hint_inactive' => 'Click to activate',
    'close' => 'Close',
    'identity' => 'Package details',
    'identity_hint' => 'Choose a clear name and a short description for this plan.',
    'limits' => 'Validity & limits',
    'limits_hint' => 'Configure service duration, simultaneous sessions and traffic quota.',
    'name' => 'Plan name',
    'description' => 'Description',
    'validity' => 'Validity period',
    'sessions' => 'Simultaneous sessions',
    'unlimited_duration' => 'Set to zero for no expiry',
    'save_note' => 'Changes may also affect accounts currently assigned to this plan.',
    'create' => 'Create plan',
    'save' => 'Save changes',
    'no_description' => 'No additional description',
    'showing' => 'Showing',
    'of' => 'of'
];

$activePlanCount = 0;
$inactivePlanCount = 0;
$assignedAccountCount = 0;
foreach ($plans as $planSummary) {
    if ((int) $planSummary['is_active'] === 1) $activePlanCount++;
    else $inactivePlanCount++;
    $assignedAccountCount += (int) ($planSummary['usage_count'] ?? 0);
}
?>

<div class="plans-page">
    <section class="plans-hero">
        <div class="plans-hero-orb plans-hero-orb-one"></div>
        <div class="plans-hero-orb plans-hero-orb-two"></div>
        <div class="plans-hero-copy">
            <div class="plans-eyebrow"><span class="plans-eyebrow-dot"></span><?php echo e($planUi['eyebrow']); ?></div>
            <h2><?php echo __('subscription_plans_label'); ?></h2>
            <p><?php echo e($planUi['hero_copy']); ?></p>
        </div>
        <div class="plans-hero-actions">
            <div class="plans-total">
                <strong><?php echo number_format(count($plans)); ?></strong>
                <span><?php echo e($planUi['total']); ?></span>
            </div>
            <?php if (canManagePlans()): ?>
                <button class="btn btn-primary plans-create-btn" type="button" data-modal-open="modal-create-plan">
                    <span class="plans-create-icon"><span class="plans-plus-symbol">＋</span></span>
                    <?php echo __('add_plan'); ?>
                </button>
            <?php endif; ?>
        </div>
        <div class="plans-hero-watermark"><?php echo icon('package'); ?></div>
    </section>

    <section class="plans-stats" aria-label="<?php echo e($planUi['total']); ?>">
        <div class="plans-stat">
            <span class="plans-stat-icon plans-stat-icon-indigo"><?php echo icon('package'); ?></span>
            <div><small><?php echo e($planUi['total']); ?></small><strong><?php echo number_format(count($plans)); ?></strong></div>
        </div>
        <div class="plans-stat">
            <span class="plans-stat-icon plans-stat-icon-green"><?php echo icon('circle-check'); ?></span>
            <div><small><?php echo e($planUi['active_total']); ?></small><strong><?php echo number_format($activePlanCount); ?></strong></div>
        </div>
        <div class="plans-stat">
            <span class="plans-stat-icon plans-stat-icon-slate"><?php echo icon('alert-triangle'); ?></span>
            <div><small><?php echo e($planUi['inactive_total']); ?></small><strong><?php echo number_format($inactivePlanCount); ?></strong></div>
        </div>
        <div class="plans-stat">
            <span class="plans-stat-icon plans-stat-icon-cyan"><?php echo icon('users'); ?></span>
            <div><small><?php echo e($planUi['accounts_total']); ?></small><strong><?php echo number_format($assignedAccountCount); ?></strong></div>
        </div>
    </section>

    <section class="plans-workspace">
        <div class="plans-toolbar">
            <label class="plans-search">
                <span class="plans-search-icon"><?php echo icon('search'); ?></span>
                <input type="search" id="plans-search" autocomplete="off" placeholder="<?php echo e($planUi['search']); ?>" aria-label="<?php echo e($planUi['search']); ?>">
                <kbd><?php echo $isFa ? 'جست‌وجو' : 'SEARCH'; ?></kbd>
            </label>
            <div class="plans-toolbar-side">
                <div class="plans-filters" role="group" aria-label="<?php echo e(__('status_label')); ?>">
                    <button type="button" class="plans-filter is-current" data-plan-filter="all" aria-pressed="true"><?php echo e($planUi['all']); ?><span><?php echo number_format(count($plans)); ?></span></button>
                    <button type="button" class="plans-filter" data-plan-filter="active" aria-pressed="false"><?php echo e(__('active')); ?><span><?php echo number_format($activePlanCount); ?></span></button>
                    <button type="button" class="plans-filter" data-plan-filter="inactive" aria-pressed="false"><?php echo e(__('inactive')); ?><span><?php echo number_format($inactivePlanCount); ?></span></button>
                </div>
            </div>
        </div>

        <div class="plans-results-line">
            <span><?php echo e(__('subscription_plans_label')); ?></span>
            <span id="plans-result-count"><?php echo e($planUi['showing']); ?> <?php echo number_format(count($plans)); ?> <?php echo e($planUi['of']); ?> <?php echo number_format(count($plans)); ?></span>
        </div>

        <?php if (empty($plans)): ?>
            <div class="plans-empty">
                <div class="plans-empty-art"><span><?php echo icon('package'); ?></span><i></i><b></b></div>
                <h3><?php echo __('no_plan_created'); ?></h3>
                <p><?php echo e($planUi['empty_hint']); ?></p>
                <?php if (canManagePlans()): ?>
                    <button class="btn btn-primary" type="button" data-modal-open="modal-create-plan"><?php echo __('create_plan'); ?></button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="plans-grid" id="plans-grid">
                <?php foreach ($plans as $p):
                    $isActive = (int) $p['is_active'] === 1;
                    $canEditPlan = canManagePlans() && (isAdmin() || (int) $p['owner_id'] === (int) $_SESSION['user_id']);
                    $hasTotalLimit = !empty($p['total_limit_mb']);
                    $hasSeparateLimit = !empty($p['upload_limit_mb']) || !empty($p['download_limit_mb']);
                    $searchValue = trim(($p['name'] ?? '') . ' ' . ($p['description'] ?? '') . ' ' . ($p['owner_username'] ?? ''));
                ?>
                    <article class="plan-card <?php echo $isActive ? 'plan-card-active' : 'plan-card-inactive'; ?>"
                             data-plan-card
                             data-plan-status="<?php echo $isActive ? 'active' : 'inactive'; ?>"
                             data-plan-search="<?php echo e(function_exists('mb_strtolower') ? mb_strtolower($searchValue, 'UTF-8') : strtolower($searchValue)); ?>">
                        <div class="plan-card-top">
                            <div class="plan-card-symbol"><?php echo icon('package'); ?></div>
                            <div class="plan-card-state">
                                <?php if ($canEditPlan): ?>
                                    <form method="POST" class="plan-status-form">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="plan_id" value="<?php echo (int) $p['id']; ?>">
                                        <button type="submit" class="plan-status-pill <?php echo $isActive ? 'is-active' : 'is-inactive'; ?>"
                                                aria-label="<?php echo e($isActive ? $planUi['status_hint_active'] : $planUi['status_hint_inactive']); ?>"
                                                title="<?php echo e($isActive ? $planUi['status_hint_active'] : $planUi['status_hint_inactive']); ?>">
                                            <span class="dot"></span><?php echo $isActive ? __('active') : __('inactive'); ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="plan-status-pill <?php echo $isActive ? 'is-active' : 'is-inactive'; ?>"><span class="dot"></span><?php echo $isActive ? __('active') : __('inactive'); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="plan-card-heading">
                            <h3><?php echo e($p['name']); ?></h3>
                            <p><?php echo !empty($p['description']) ? e($p['description']) : e($planUi['no_description']); ?></p>
                        </div>

                        <div class="plan-metrics">
                            <div class="plan-metric">
                                <span class="plan-metric-icon"><?php echo icon('history'); ?></span>
                                <div><small><?php echo e($planUi['duration']); ?></small><strong><?php echo $p['duration_days'] > 0 ? number_format((int) $p['duration_days']) : '∞'; ?></strong><em><?php echo $p['duration_days'] > 0 ? e($planUi['days']) : e(__('unlimited')); ?></em></div>
                            </div>
                            <div class="plan-metric">
                                <span class="plan-metric-icon"><?php echo icon('wifi'); ?></span>
                                <div><small><?php echo e($planUi['connections']); ?></small><strong><?php echo number_format((int) $p['simultaneous_use']); ?></strong><em><?php echo e($planUi['connection_unit']); ?></em></div>
                            </div>
                        </div>

                        <div class="plan-volume">
                            <div class="plan-volume-head"><span><?php echo e($planUi['volume']); ?></span><span class="plan-volume-icon"><?php echo icon('chart-line'); ?></span></div>
                            <?php if ($hasTotalLimit): ?>
                                <div class="plan-volume-total"><strong><?php echo formatMB((float) $p['total_limit_mb']); ?></strong><small><?php echo e($planUi['combined']); ?></small></div>
                            <?php elseif ($hasSeparateLimit): ?>
                                <div class="plan-volume-split">
                                    <div><span class="plan-volume-arrow plan-upload">↑</span><small><?php echo e($planUi['upload']); ?></small><strong><?php echo formatMB($p['upload_limit_mb'] !== null ? (float) $p['upload_limit_mb'] : null); ?></strong></div>
                                    <div><span class="plan-volume-arrow plan-download">↓</span><small><?php echo e($planUi['download']); ?></small><strong><?php echo formatMB($p['download_limit_mb'] !== null ? (float) $p['download_limit_mb'] : null); ?></strong></div>
                                </div>
                            <?php else: ?>
                                <div class="plan-volume-unlimited"><strong>∞</strong><span><?php echo e($planUi['unlimited_volume']); ?></span></div>
                            <?php endif; ?>
                        </div>

                        <div class="plan-usage">
                            <div class="plan-usage-summary">
                                <span class="plan-usage-icon"><?php echo icon('users'); ?></span>
                                <div><strong><?php echo number_format((int) $p['usage_count']); ?></strong><small><?php echo e($planUi['assigned_plural']); ?></small></div>
                                <?php if (!empty($p['usage_accounts'])): ?>
                                    <details class="plan-usage-details">
                                        <summary><?php echo e(__('view_accounts')); ?><span class="plan-details-chevron">⌄</span></summary>
                                        <div class="plan-accounts-popover">
                                            <?php foreach ($p['usage_accounts'] as $usedAccount): ?>
                                                <a class="plan-account-link" href="<?php echo APP_BASE_URL; ?>/pages/account_detail.php?id=<?php echo (int) $usedAccount['id']; ?>">
                                                    <span class="plan-account-avatar"><?php echo e(mb_substr($usedAccount['username'], 0, 1)); ?></span>
                                                    <span class="plan-account-copy"><strong><?php echo e($usedAccount['username']); ?></strong><?php if (!empty($usedAccount['full_name'])): ?><small><?php echo e($usedAccount['full_name']); ?></small><?php endif; ?><?php if (!empty($usedAccount['mobile'])): ?><small><?php echo e($usedAccount['mobile']); ?></small><?php endif; ?></span>
                                                    <span class="plan-account-arrow">↗</span>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                <?php else: ?>
                                    <span class="plan-no-accounts"><?php echo $isFa ? 'هنوز اکانتی ندارد' : 'No accounts yet'; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="plan-card-footer">
                            <div class="plan-owner">
                                <?php if (isAdmin()): ?><small><?php echo e($planUi['created_by']); ?></small><strong><?php echo e($p['owner_username']); ?></strong><?php else: ?><span><?php echo e(__('subscription_plans_label')); ?></span><?php endif; ?>
                            </div>
                            <div class="plan-actions">
                                <?php if ($canEditPlan): ?>
                                    <button class="btn btn-secondary btn-sm plan-edit-btn" type="button" data-modal-open="edit-plan-<?php echo (int) $p['id']; ?>"><?php echo icon('settings'); ?><?php echo __('edit'); ?></button>
                                    <form method="POST" class="plan-delete-form" data-confirm="<?php echo __e('confirm_delete_plan', ['name' => e($p['name'])]); ?>">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="plan_id" value="<?php echo (int) $p['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" aria-label="<?php echo e(__('delete')); ?>" title="<?php echo e(__('delete')); ?>"><span class="plan-delete-symbol">×</span></button>
                                    </form>
                                <?php else: ?>
                                    <span class="plan-read-only"><?php echo e($planUi['read_only']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="plans-no-results" id="plans-no-results" hidden>
                <span><?php echo icon('search'); ?></span>
                <strong><?php echo e($planUi['search_empty']); ?></strong>
                <small><?php echo e($planUi['search_empty_hint']); ?></small>
            </div>
        <?php endif; ?>
    </section>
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
    $isFa = currentLang() === 'fa';
    $formText = $isFa ? [
        'step_one' => 'اطلاعات پایه',
        'step_two' => 'تنظیمات سرویس',
        'step_one_hint' => 'نام و توضیحات بسته را مشخص کنید.',
        'step_two_hint' => 'اعتبار زمانی، اتصال‌ها و سهمیه‌ی ترافیک را تنظیم کنید.',
        'unlimited_hint' => 'برای باز گذاشتن هر محدودیت، مقدار را خالی بگذارید.',
    ] : [
        'step_one' => 'Plan identity',
        'step_two' => 'Service limits',
        'step_one_hint' => 'Give this package a clear name and description.',
        'step_two_hint' => 'Set the validity period, sessions and traffic quota.',
        'unlimited_hint' => 'Leave a quota field empty to make that limit unlimited.',
    ];
    ?>
    <div class="modal-overlay" id="<?php echo e($modalId); ?>">
        <div class="modal-box plan-modal" role="dialog" aria-modal="true" aria-labelledby="<?php echo e($modalId); ?>-title">
            <div class="plan-modal-header">
                <div class="plan-modal-icon"><?php echo icon('package'); ?></div>
                <div class="plan-modal-heading">
                    <small><?php echo $isEdit ? ($isFa ? 'ویرایش بسته' : 'EDIT PACKAGE') : ($isFa ? 'بسته جدید' : 'NEW PACKAGE'); ?></small>
                    <h3 id="<?php echo e($modalId); ?>-title"><?php echo e($title); ?></h3>
                </div>
                <button class="modal-close plan-modal-close" type="button" data-modal-close aria-label="<?php echo e($isFa ? 'بستن' : 'Close'); ?>">&times;</button>
            </div>
            <form method="POST" class="plan-editor-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="<?php echo e($action); ?>">
                <?php if ($isEdit): ?><input type="hidden" name="plan_id" value="<?php echo (int) $plan['id']; ?>"><?php endif; ?>

                <div class="plan-modal-body">
                    <section class="plan-form-section">
                        <div class="plan-form-section-heading">
                            <span class="plan-form-step">01</span>
                            <div><h4><?php echo e($formText['step_one']); ?></h4><p><?php echo e($formText['step_one_hint']); ?></p></div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="<?php echo e($modalId); ?>-name"><?php echo e(__('plan_name_req')); ?></label>
                            <input id="<?php echo e($modalId); ?>-name" type="text" name="name" class="form-control" required value="<?php echo $isEdit ? e($plan['name']) : ''; ?>" placeholder="<?php echo e($isFa ? 'مثلاً: اینترنت پرسرعت ۱۰۰ گیگ' : 'e.g. High-speed 100 GB'); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="<?php echo e($modalId); ?>-description"><?php echo e(__('description')); ?></label>
                            <input id="<?php echo e($modalId); ?>-description" type="text" name="description" class="form-control" value="<?php echo $isEdit ? e($plan['description']) : ''; ?>" placeholder="<?php echo e($isFa ? 'توضیح کوتاه درباره‌ی این بسته (اختیاری)' : 'A short description (optional)'); ?>">
                        </div>
                    </section>

                    <section class="plan-form-section">
                        <div class="plan-form-section-heading">
                            <span class="plan-form-step">02</span>
                            <div><h4><?php echo e($formText['step_two']); ?></h4><p><?php echo e($formText['step_two_hint']); ?></p></div>
                        </div>
                        <div class="plan-form-grid">
                            <div class="form-group">
                                <label class="form-label" for="<?php echo e($modalId); ?>-duration"><?php echo e(__('validity_days')); ?></label>
                                <div class="plan-input-with-unit"><input id="<?php echo e($modalId); ?>-duration" type="number" name="duration_days" class="form-control" min="0" step="1" value="<?php echo $isEdit ? (int) $plan['duration_days'] : 30; ?>"><span><?php echo e($isFa ? 'روز' : 'days'); ?></span></div>
                                <div class="form-hint"><?php echo e(__('zero_means_unlimited')); ?></div>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="<?php echo e($modalId); ?>-simultaneous"><?php echo e(__('simultaneous_count')); ?></label>
                                <div class="plan-input-with-unit"><input id="<?php echo e($modalId); ?>-simultaneous" type="number" name="simultaneous_use" class="form-control" min="1" step="1" value="<?php echo $isEdit ? (int) $plan['simultaneous_use'] : 1; ?>"><span><?php echo e($isFa ? 'دستگاه' : 'devices'); ?></span></div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="<?php echo e($modalId); ?>-limit-mode"><?php echo e(__('limit_mode_label')); ?></label>
                            <select id="<?php echo e($modalId); ?>-limit-mode" name="limit_mode" class="form-control plan-limit-mode" data-target="<?php echo e($modalId); ?>">
                                <option value="unlimited" <?php echo $limitMode === 'unlimited' ? 'selected' : ''; ?>><?php echo e(__('unlimited_label')); ?></option>
                                <option value="separate" <?php echo $limitMode === 'separate' ? 'selected' : ''; ?>><?php echo e(__('separate_mode')); ?></option>
                                <option value="total" <?php echo $limitMode === 'total' ? 'selected' : ''; ?>><?php echo e(__('combined_total')); ?></option>
                            </select>
                        </div>

                        <div class="plan-limit-fields limit-fields-separate" style="<?php echo $limitMode === 'separate' ? '' : 'display:none;'; ?>">
                            <div class="form-group">
                                <label class="form-label"><?php echo e(__('upload_limit_gb')); ?></label>
                                <div class="plan-input-with-unit"><input type="number" min="0" step="0.1" name="upload_limit_gb" class="form-control" value="<?php echo $isEdit && $plan['upload_limit_mb'] ? round($plan['upload_limit_mb'] / 1024, 2) : ''; ?>"><span>GB</span></div>
                            </div>
                            <div class="form-group">
                                <label class="form-label"><?php echo e(__('download_limit_gb')); ?></label>
                                <div class="plan-input-with-unit"><input type="number" min="0" step="0.1" name="download_limit_gb" class="form-control" value="<?php echo $isEdit && $plan['download_limit_mb'] ? round($plan['download_limit_mb'] / 1024, 2) : ''; ?>"><span>GB</span></div>
                            </div>
                        </div>

                        <div class="form-group limit-fields-total" style="<?php echo $limitMode === 'total' ? '' : 'display:none;'; ?>">
                            <label class="form-label"><?php echo e(__('total_limit_gb')); ?></label>
                            <div class="plan-input-with-unit"><input type="number" min="0" step="0.1" name="total_limit_gb" class="form-control" value="<?php echo $isEdit && $plan['total_limit_mb'] ? round($plan['total_limit_mb'] / 1024, 2) : ''; ?>"><span>GB</span></div>
                        </div>
                        <div class="plan-form-note"><span class="plan-info-symbol">i</span><?php echo e($formText['unlimited_hint']); ?></div>
                    </section>
                </div>

                <div class="plan-modal-footer">
                    <span><?php echo e($isFa ? 'HD Radius · مدیریت حرفه‌ای سرویس‌ها' : 'HD Radius · Service configuration'); ?></span>
                    <button type="submit" class="btn btn-primary plan-save-btn"><?php echo $isEdit ? e(__('save_changes')) : e(__('create_plan')); ?></button>
                </div>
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
            var separate = modal.querySelector('.limit-fields-separate');
            var total = modal.querySelector('.limit-fields-total');
            if (separate) separate.style.display = select.value === 'separate' ? '' : 'none';
            if (total) total.style.display = select.value === 'total' ? '' : 'none';
        });
    });

    var search = document.getElementById('plans-search');
    var grid = document.getElementById('plans-grid');
    var resultCount = document.getElementById('plans-result-count');
    var noResults = document.getElementById('plans-no-results');
    var filters = Array.prototype.slice.call(document.querySelectorAll('[data-plan-filter]'));
    var cards = grid ? Array.prototype.slice.call(grid.querySelectorAll('[data-plan-card]')) : [];
    var activeFilter = 'all';

    function applyPlanFilters() {
        var query = search ? search.value.trim().toLocaleLowerCase() : '';
        var visible = 0;
        cards.forEach(function (card) {
            var matchesText = !query || (card.getAttribute('data-plan-search') || '').toLocaleLowerCase().indexOf(query) !== -1;
            var matchesStatus = activeFilter === 'all' || card.getAttribute('data-plan-status') === activeFilter;
            var show = matchesText && matchesStatus;
            card.hidden = !show;
            if (show) visible++;
        });
        if (resultCount) {
            var fa = document.documentElement.lang === 'fa';
            resultCount.textContent = (fa ? 'نمایش ' : 'Showing ') + visible + (fa ? ' از ' : ' of ') + cards.length;
        }
        if (noResults) noResults.hidden = visible !== 0;
    }

    if (search) search.addEventListener('input', applyPlanFilters);
    filters.forEach(function (filter) {
        filter.addEventListener('click', function () {
            activeFilter = filter.getAttribute('data-plan-filter') || 'all';
            filters.forEach(function (item) {
                var current = item === filter;
                item.classList.toggle('is-current', current);
                item.setAttribute('aria-pressed', current ? 'true' : 'false');
            });
            applyPlanFilters();
        });
    });

    applyPlanFilters();
});
</script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
