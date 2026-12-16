<?php
/**
 * includes/layout_header.php
 * این فایل ابتدای هر صفحه (بعد از requireLogin) include می‌شود.
 * متغیر $pageTitle قبل از include باید مقداردهی شده باشد.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/icons.php';
requireLogin();

// Initialize notification count early (used in sidebar + topbar)
$notifCount = 0;
if (function_exists('countUnreadNotifications')) {
    require_once __DIR__ . '/notification_helper.php';
    $notifCount = countUnreadNotifications();
}

$user = currentUser();
$flash = getFlashMessage();
$pageTitle = $pageTitle ?? APP_NAME;

// نام صفحه‌ی فعلی برای هایلایت کردن منو
$currentPage = basename($_SERVER['SCRIPT_NAME']);
$currentTheme = $user['theme_pref'] ?? 'dark';
?>
<!DOCTYPE html>
<html lang="<?php echo langTag(); ?>" dir="<?php echo langDir(); ?>" data-theme="<?php echo e($currentTheme); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <title><?php echo e($pageTitle); ?> | <?php echo e(APP_NAME); ?></title>
    <?php require __DIR__ . '/favicon_tags.php'; ?>
    <meta http-equiv="X-Content-Type-Options" content="nosniff">
    <meta http-equiv="X-Frame-Options" content="DENY">
    <?php header('X-XSS-Protection: 1; mode=block'); ?>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/vendor/toastr/toastr.min.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/vendor/toastr/toastr-theme-override.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/vendor/sweetalert/sweetalert.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/vendor/sweetalert/sweetalert-theme-override.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/light-theme.css">
    <script>
        window.APP_BASE_URL = <?php echo json_encode(APP_BASE_URL, JSON_UNESCAPED_UNICODE); ?>;
        window.__translations = <?php echo json_encode(loadLang(currentLang()), JSON_UNESCAPED_UNICODE); ?>;
        window.__t = function (key, params) {
            var t = (window.__translations && window.__translations[key]) || key;
            if (params) { for (var k in params) { t = t.split(':' + k).join(params[k]); } }
            return t;
        };
    </script>
</head>
<body>
<div class="app-shell">

    <div class="sidebar-overlay"></div>

    <aside class="sidebar">
        <div class="sidebar-brand">
            <img src="<?php echo APP_BASE_URL; ?>/assets/img/logo.png" alt="<?php echo e(APP_NAME); ?>" width="34" height="34">
            <span class="sidebar-brand-text"><?php echo e(APP_NAME); ?></span>
        </div>

        <nav class="sidebar-nav">
            <a href="<?php echo APP_BASE_URL; ?>/pages/security.php" class="nav-link <?php echo $currentPage === 'security.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('shield-check'); ?></span> امنیت و تأیید دومرحله‌ای
            </a>
            <a href="<?php echo APP_BASE_URL; ?>/index.php" class="nav-link <?php echo $currentPage === 'index.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('layout-dashboard'); ?></span> <?php echo __('dashboard'); ?>
            </a>

            <?php if (hasPermission('accounts.transfer')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/transfer_accounts.php" class="nav-link <?php echo $currentPage === 'transfer_accounts.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('logout'); ?></span> <?php echo __('transfer_accounts'); ?>
            </a>
            <?php endif; ?>

            <?php if (isReseller() || hasPermission('accounts.view')): ?>
            <div class="nav-section-label"><?php echo __('nav.section_accounts'); ?></div>
            <a href="<?php echo APP_BASE_URL; ?>/pages/accounts.php" class="nav-link <?php echo $currentPage === 'accounts.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('users'); ?></span> <?php echo __('nav.accounts'); ?>
            </a>
            <a href="<?php echo APP_BASE_URL; ?>/pages/bulk_create.php" class="nav-link <?php echo $currentPage === 'bulk_create.php' ? 'active' : ''; ?>">
                <span class="icon">📦</span> <?php echo __('bulk_create_accounts'); ?>
            </a>
            <a href="<?php echo APP_BASE_URL; ?>/pages/groups.php" class="nav-link <?php echo $currentPage === 'groups.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('folders'); ?></span> <?php echo __('nav.groups'); ?>
            </a>
            <a href="<?php echo APP_BASE_URL; ?>/pages/online.php" class="nav-link <?php echo $currentPage === 'online.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('broadcast'); ?></span> <?php echo __('nav.online'); ?>
            </a>
            <?php endif; ?>

            <?php if (isReseller() ? ($user['can_manage_plans'] ?? false) : hasPermission('plans.view')): ?>
            <div class="nav-section-label"><?php echo __('nav.section_plans'); ?></div>
            <a href="<?php echo APP_BASE_URL; ?>/pages/plans.php" class="nav-link <?php echo $currentPage === 'plans.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('package'); ?></span> <?php echo __('nav.plans'); ?>
            </a>
            <?php endif; ?>

            <?php if (isReseller() || hasPermission('reports.view')): ?>
            <div class="nav-section-label"><?php echo __('nav.section_reports'); ?></div>
            <a href="<?php echo APP_BASE_URL; ?>/pages/reports.php" class="nav-link <?php echo $currentPage === 'reports.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('chart-bar'); ?></span> <?php echo __('nav.reports'); ?>
            </a>
            <?php endif; ?>

            <?php if (hasPermission('notifications.view') || hasPermission('server.view') || hasPermission('hotspot.view') || hasPermission('api.manage')): ?>
            <div class="nav-section-label"><?php echo __('nav.section_tools'); ?></div>
            <?php if (hasPermission('notifications.view')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/notifications.php" class="nav-link <?php echo $currentPage === 'notifications.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('bell'); ?></span> <?php echo __('nav.notifications'); ?>
                <?php if ($notifCount > 0): ?><span class="badge" style="background:var(--danger);color:#fff;margin-right:auto;"><?php echo $notifCount; ?></span><?php endif; ?>
            </a>
            <?php endif; ?>
            <?php if (hasPermission('hotspot.view')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/hotspot.php" class="nav-link <?php echo $currentPage === 'hotspot.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('wifi'); ?></span> Hotspot
            </a>
            <?php endif; ?>
            <?php if (hasPermission('server.view')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/server_status.php" class="nav-link <?php echo $currentPage === 'server_status.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('server'); ?></span> <?php echo __('nav.server_status'); ?>
            </a>
            <a href="<?php echo APP_BASE_URL; ?>/pages/cron_monitor.php" class="nav-link <?php echo $currentPage === 'cron_monitor.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('refresh'); ?></span> <?php echo __('cron_monitor'); ?>
            </a>
            <?php endif; ?>
            <?php if (hasPermission('api.manage')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/api_tokens.php" class="nav-link <?php echo $currentPage === 'api_tokens.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('key'); ?></span> API Tokens
            </a>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (isAdmin() && (hasPermission('resellers.manage') || hasPermission('nas.manage') || hasPermission('activity_log.view') || hasPermission('admins.manage') || hasPermission('settings.manage'))): ?>
            <div class="nav-section-label"><?php echo __('nav.section_system'); ?></div>
            <?php if (hasPermission('resellers.manage')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/resellers.php" class="nav-link <?php echo $currentPage === 'resellers.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('user-star'); ?></span> <?php echo __('nav.resellers'); ?>
            </a>
            <?php endif; ?>
            <?php if (isAdmin()): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/attributes.php" class="nav-link <?php echo $currentPage === 'attributes.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('settings'); ?></span> RADIUS Attributes
            </a>
            <?php endif; ?>
            <?php if (hasPermission('nas.manage')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/nas.php" class="nav-link <?php echo $currentPage === 'nas.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('router'); ?></span> <?php echo __('nav.nas'); ?>
            </a>
            <?php endif; ?>
            <?php if (hasPermission('nas.manage')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/mikrotik_monitoring.php" class="nav-link <?php echo $currentPage === 'mikrotik_monitoring.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('activity'); ?></span> مانیتورینگ MikroTik
            </a>
            <?php endif; ?>
            <?php if (hasPermission('settings.manage')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/telegram_settings.php" class="nav-link <?php echo $currentPage === 'telegram_settings.php' ? 'active' : ''; ?>">
                <span class="icon">✈️</span> اعلان تلگرام
            </a>
            <?php endif; ?>
            <?php if (hasPermission('activity_log.view')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/audit_log.php" class="nav-link <?php echo in_array($currentPage, ['audit_log.php', 'activity_log.php'], true) ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('shield-check'); ?></span> Audit Log
            </a>
            <?php endif; ?>
            <?php if (hasPermission('admins.manage')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/permission_groups.php" class="nav-link <?php echo $currentPage === 'permission_groups.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('user-star'); ?></span> <?php echo __('nav.permission_groups'); ?>
            </a>
            <?php endif; ?>
            <?php if (hasPermission('backup.export') || hasPermission('backup.import')): ?>
            <?php if (hasPermission('settings.view')): ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/settings.php" class="nav-link <?php echo $currentPage === 'settings.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('settings'); ?></span> <?php echo __('nav.settings'); ?>
            </a>
            <?php endif; ?>
            <a href="<?php echo APP_BASE_URL; ?>/pages/backup.php" class="nav-link <?php echo $currentPage === 'backup.php' ? 'active' : ''; ?>">
                <span class="icon"><?php echo icon('history'); ?></span> <?php echo __('nav.backup'); ?>
            </a>
            <?php endif; ?>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <a href="<?php echo APP_BASE_URL; ?>/mfa.php" class="nav-link <?php echo $currentPage === 'mfa.php' ? 'active' : ''; ?>" style="margin-bottom:8px;">
                <span class="icon"><?php echo icon('shield-check'); ?></span> تأیید دومرحله‌ای
            </a>
            <a href="<?php echo APP_BASE_URL; ?>/pages/profile.php" class="user-chip" style="text-decoration:none; cursor:pointer;">
                <div class="user-avatar"><?php echo e(mb_substr($user['full_name'] ?? $user['username'], 0, 1)); ?></div>
                <div class="user-chip-info">
                    <div class="user-chip-name"><?php echo e($user['full_name'] ?? $user['username']); ?></div>
                    <span class="role-badge <?php echo e($user['role_name']); ?>">
                        <?php echo $user['role_name'] === 'admin' ? __('super_admin') : __('reseller'); ?>
                    </span>
                </div>
            </a>
            <div style="margin-top: 6px;">
                <button class="theme-toggle-btn" id="lang-toggle-btn" onclick="toggleLang()" title="<?php echo __e('switch_language'); ?>">
                    <span class="icon">🌐</span>
                    <span id="lang-toggle-label"><?php echo langLabel(); ?></span>
                </button>
            </div>
            <div style="margin-top: 6px;">
                <button class="theme-toggle-btn" id="theme-toggle-btn" onclick="toggleTheme()">
                    <span class="icon" id="theme-toggle-icon">
                        <?php echo $currentTheme === 'dark' ? icon('sun') : icon('moon'); ?>
                    </span>
                    <span id="theme-toggle-label"><?php echo $currentTheme === 'dark' ? __('theme_light') : __('theme_dark'); ?></span>
                </button>
            </div>
            <div style="margin-top: 4px;">
                <a href="<?php echo APP_BASE_URL; ?>/logout.php" class="nav-link" style="color: var(--danger);">
                    <span class="icon"><?php echo icon('logout'); ?></span> <?php echo __('logout_account'); ?>
                </a>
            </div>
        </div>
    </aside>

    <div class="main-content">
        <header class="topbar">
            <div class="flex gap-12" style="align-items:center;">
                <button class="menu-toggle" aria-label="<?php echo __('open_menu'); ?>"><?php echo icon('menu-2'); ?></button>
                <h1 class="topbar-title"><?php echo e($pageTitle); ?></h1>
            </div>
            <div style="display:flex; align-items:center; gap:12px;">
                <?php
                // Notification count
                $notifCount = 0;
                if (function_exists('countUnreadNotifications')) {
                    $notifCount = countUnreadNotifications();
                }
                ?>
                <?php if (hasPermission('notifications.view')): ?>
                <a href="<?php echo APP_BASE_URL; ?>/pages/notifications.php" style="position:relative; color:var(--text-muted);" title="<?php echo __e('notifications'); ?>">
                    <?php if ($notifCount > 0): ?>
                        <span style="position:absolute; top:-6px; right:-6px; background:var(--danger); color:#fff; border-radius:50%; width:18px; height:18px; font-size:0.65rem; display:flex; align-items:center; justify-content:center; font-weight:700;"><?php echo $notifCount > 99 ? '99+' : $notifCount; ?></span>
                    <?php endif; ?>
                    <?php echo icon('bell'); ?>
                </a>
                <?php endif; ?>
            </div>
        </header>


        <main class="page-body">
            <?php if ($flash): ?>
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        var msg = <?php echo json_encode($flash['message'], JSON_UNESCAPED_UNICODE); ?>;
                        var type = <?php echo json_encode($flash['type'], JSON_UNESCAPED_UNICODE); ?>;
                        if (typeof toastr !== 'undefined' && typeof toastr[type] === 'function') {
                            toastr[type](msg);
                        }
                    });
                </script>
            <?php endif; ?>
