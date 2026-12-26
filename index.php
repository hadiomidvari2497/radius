<?php
require_once __DIR__ . '/includes/dashboard_data.php';

$pageTitle = __('dashboard');
$data = dashboardData();

require_once __DIR__ . '/includes/layout_header.php';

$admin = isAdmin();
$canAccounts = isReseller() || hasPermission('accounts.view');
$url = static fn(string $path): string => e(APP_BASE_URL . '/' . $path);
$asset = static fn(string $path): string => e(APP_BASE_URL . '/' . $path . '?v=' . (int) @filemtime(__DIR__ . '/' . $path));
$link = static function (bool $allowed, string $path, string $label, string $class = 'dx-more') use ($url): void {
    if ($allowed) {
        echo '<a class="' . $class . '" href="' . $url($path) . '">' . e($label) . '</a>';
    }
};
?>
<link rel="stylesheet" href="<?php echo $asset('assets/css/dashboard.css'); ?>">
<div class="dx" id="dx" data-base="<?php echo $url(''); ?>" data-lang="<?php echo currentLang() === 'fa' ? 'fa-IR' : 'en-US'; ?>"
     data-accounts="<?php echo $canAccounts ? '1' : '0'; ?>">

    <div class="dx-bar">
        <div class="dx-live" id="dx-live" role="status">
            <i></i><span id="dx-state"><?php echo __('dash_connected'); ?></span><time id="dx-updated"></time>
        </div>
        <nav class="dx-actions">
            <?php
            $link($canAccounts, 'pages/accounts.php', __('dx_accounts'), 'btn btn-primary btn-sm');
            $link($canAccounts, 'pages/bulk_create.php', __('dx_bulk'), 'btn btn-secondary btn-sm');
            ?>
        </nav>
    </div>

    <section class="dx-panel dx-hero dx-wide">
        <div class="dx-online">
            <strong data-num="online_count">0</strong>
            <span><?php echo __('dx_online_now'); ?></span>
        </div>
        <figure class="dx-spark">
            <svg viewBox="0 0 300 80" preserveAspectRatio="none" aria-hidden="true"><path id="dx-area"/><polyline id="dx-line"/></svg>
            <figcaption id="dx-spark-note" dir="auto" data-ready="<?php echo __e('dx_trend'); ?>"><?php echo __('dx_collecting'); ?></figcaption>
        </figure>
        <dl class="dx-flow">
            <div><dt><?php echo __('dash_nas_with_sessions'); ?></dt><dd data-num="live.active_nas_count">0</dd></div>
            <div><dt><?php echo __('dash_active_upload'); ?></dt><dd dir="ltr" data-text="live.active_upload">—</dd></div>
            <div><dt><?php echo __('dash_active_download'); ?></dt><dd dir="ltr" data-text="live.active_download">—</dd></div>
        </dl>
    </section>

    <section class="dx-panel dx-side">
        <header><h2><?php echo __('dx_accounts_state'); ?></h2><b class="dx-total" data-num="total">0</b></header>
        <div class="dx-stack" id="dx-stack" aria-hidden="true"></div>
        <ul class="dx-legend">
            <?php
            $states = [
                'active' => [__('active_label'), 'status=active'],
                'suspended' => [__('suspended_no_volume'), 'status=suspended'],
                'expired' => [__('expired_label2'), 'expiry=expired'],
                'disabled' => [__('disabled_label'), 'status=disabled'],
            ];
            foreach ($states as $key => [$label, $query]):
                $tag = $canAccounts ? 'a href="' . $url('pages/accounts.php?' . $query) . '"' : 'span';
                ?>
                <li class="is-<?php echo $key; ?>"><<?php echo $tag; ?>><i></i><?php echo e($label); ?><b data-num="<?php echo $key; ?>_count">0</b></<?php echo $canAccounts ? 'a' : 'span'; ?>></li>
            <?php endforeach; ?>
        </ul>
        <footer>
            <span><?php echo __('dx_total_traffic'); ?></span>
            <span dir="ltr">↑ <b data-text="total_upload">—</b>&ensp;↓ <b data-text="total_download">—</b></span>
        </footer>
    </section>

    <section class="dx-panel <?php echo 'dx-wide'; ?>">
        <header><h2><?php echo __('dx_attention'); ?></h2><b class="dx-badge" data-num="near_limit_count">0</b></header>
        <p><?php echo __('dash_near_limit_subtitle'); ?></p>
        <ul class="dx-list dx-alerts" id="dx-alerts" data-empty="<?php echo __e('dash_no_near_limit'); ?>"></ul>
    </section>

    <?php if ($admin): ?>
    <section class="dx-panel dx-side">
        <header><h2><?php echo __('dx_week'); ?></h2></header>
        <div class="dx-bars" id="dx-growth"></div>
    </section>
    <?php else: ?>
    <section class="dx-panel dx-side">
        <header><h2><?php echo __('dx_quota'); ?></h2></header>
        <div class="dx-quota"><strong id="dx-quota-text" data-unlimited="<?php echo __e('dx_unlimited'); ?>"></strong></div>
        <div class="dx-meter" id="dx-quota-meter"><i></i></div>
        <p><?php echo __('account_quota_hint'); ?></p>
    </section>
    <?php endif; ?>

    <section class="dx-panel dx-wide">
        <header><h2><?php echo __('dash_latest_sessions'); ?></h2><?php $link(true, 'pages/online.php', __('dash_view_all')); ?></header>
        <ul class="dx-list dx-sessions" id="dx-sessions" data-empty="<?php echo __e('dash_no_online_users'); ?>"></ul>
    </section>

    <section class="dx-panel dx-side">
        <header><h2><?php echo __('dash_nas_distribution'); ?></h2><?php $link(hasPermission('nas.manage'), 'pages/nas.php', __('dash_manage_nas')); ?></header>
        <ul class="dx-list" id="dx-nas" data-empty="<?php echo __e('dash_no_active_sessions'); ?>"></ul>
        <p class="dx-note"><?php echo __('dash_accounting_note'); ?></p>
    </section>

    <?php if ($admin): ?>
    <section class="dx-panel dx-wide">
        <header><h2><?php echo __('recent_activities'); ?></h2><?php $link(hasPermission('activity_log.view'), 'pages/activity_log.php', __('view_all')); ?></header>
        <ul class="dx-list dx-activity" id="dx-activity" data-empty="<?php echo __e('no_activity_yet'); ?>"></ul>
    </section>

    <section class="dx-panel dx-side">
        <header><h2><?php echo __('top_resellers'); ?></h2><?php $link(hasPermission('resellers.manage'), 'pages/resellers.php', __('manage_resellers_label')); ?></header>
        <ul class="dx-list" id="dx-resellers" data-empty="<?php echo __e('no_reseller_registered'); ?>"></ul>
        <dl class="dx-flow">
            <div><dt><?php echo __('resellers'); ?></dt><dd data-num="reseller_total">0</dd></div>
            <div><dt><?php echo __('active_plans'); ?></dt><dd data-num="plan_count">0</dd></div>
            <div><dt><?php echo __('nas_devices_label'); ?></dt><dd data-num="nas_count">0</dd></div>
        </dl>
    </section>
    <?php endif; ?>
</div>

<script type="application/json" id="dx-data"><?php echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
<script src="<?php echo $asset('assets/js/dashboard.js'); ?>"></script>

<?php require_once __DIR__ . '/includes/layout_footer.php'; ?>
