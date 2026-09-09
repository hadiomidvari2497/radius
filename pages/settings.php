<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/settings_helper.php';
requirePermission('settings.view');

$pageTitle = __('system_settings');
$panelDb = getPanelDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && hasPermission('settings.manage')) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/settings.php', __('invalid_request'), 'error');
    }
    $settings = [
        'app_name' => $_POST['app_name'] ?? 'HD Radius',
        'usage_check_interval_minutes' => $_POST['usage_check_interval_minutes'] ?? '5',
        'warn_usage_threshold_percent' => $_POST['warn_usage_threshold_percent'] ?? '85',
        'date_format' => $_POST['date_format'] ?? 'gregorian',
        'cron_script_path' => $_POST['cron_script_path'] ?? '',
    ];
    foreach ($settings as $k => $v) {
        setSetting($k, $v);
    }
    logActivity($_SESSION['user_id'], $_SESSION['username'], 'settings_updated', 'settings', null, null);
    redirectWithMessage(APP_BASE_URL . '/pages/settings.php', __('settings_saved'), 'success');
}

$cfg = getAllSettings();

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('system_settings_label'); ?></h2>
            <div class="card-subtitle"><?php echo __('settings_subtitle'); ?></div>
        </div>
    </div>

    <?php if (hasPermission('settings.manage')): ?>
    <form method="POST">
        <?php echo csrfField(); ?>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?php echo __('app_name'); ?></label>
                <input type="text" name="app_name" class="form-control" value="<?php echo e($cfg['app_name'] ?? 'HD Radius'); ?>">
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('cron_interval'); ?></label>
                <input type="number" name="usage_check_interval_minutes" class="form-control" min="1" max="60" value="<?php echo e($cfg['usage_check_interval_minutes'] ?? '5'); ?>">
                <div class="form-hint"><?php echo __('cron_hint'); ?></div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?php echo __('usage_warn_threshold'); ?></label>
                <input type="number" name="warn_usage_threshold_percent" class="form-control" min="50" max="99" value="<?php echo e($cfg['warn_usage_threshold_percent'] ?? '85'); ?>">
                <div class="form-hint"><?php echo __('warn_threshold_hint'); ?></div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?php echo __('date_display_format'); ?></label>
                <select name="date_format" class="form-control">
                    <option value="gregorian" <?php echo ($cfg['date_format'] ?? 'gregorian') === 'gregorian' ? 'selected' : ''; ?>><?php echo __('gregorian_date_fmt'); ?></option>
                    <option value="jalali" <?php echo ($cfg['date_format'] ?? '') === 'jalali' ? 'selected' : ''; ?>><?php echo __('jalali_date_fmt'); ?></option>
                </select>
                <div class="form-hint"><?php echo __('all_dates_note'); ?></div>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('cron_script_path'); ?></label>
                <input type="text" name="cron_script_path" class="form-control" value="<?php echo e($cfg['cron_script_path'] ?? ''); ?>" placeholder="/var/www/html/cron/check_usage.php">
                <div class="form-hint"><?php echo __('cron_script_path_hint'); ?></div>
            </div>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('save_settings'); ?></button>
    </form>
    <?php else: ?>
        <table class="data-table" style="margin: 0;">
            <thead><tr><th><?php echo __('key'); ?></th><th><?php echo __('value'); ?></th></tr></thead>
            <tbody>
                <?php foreach ($cfg as $k => $v): ?>
                <tr><td class="mono"><?php echo e($k); ?></td><td><?php echo e($v); ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
