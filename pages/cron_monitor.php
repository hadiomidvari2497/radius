<?php
// pages/cron_monitor.php — مانیتور و لاگ Cron
require_once __DIR__ . '/../includes/account_helpers.php';
requirePermission('server.view');

$pageTitle = __('cron_monitor');
$panelDb = getPanelDB();

// Get cron settings
$intervalMinutes = (int)(getSetting('usage_check_interval_minutes') ?: 5);
$lastRun = getSetting('cron_last_run');
$lastRunStatus = getSetting('cron_last_status');
$lastRunOutput = getSetting('cron_last_output');

// Read cron log file
$logFile = '/var/log/radius-panel-cron.log';
$logLines = [];
if (is_file($logFile) && is_readable($logFile)) {
    $logLines = array_slice(array_reverse(file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)), 0, 100);
}

// Calculate next run
$nextRun = $lastRun ? date('Y-m-d H:i:s', strtotime($lastRun) + $intervalMinutes * 60) : '—';
$isHealthy = $lastRun && (time() - strtotime($lastRun)) < ($intervalMinutes * 60 * 3); // 3 intervals grace

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card animate-fade-in">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo icon('refresh'); ?> <?php echo __('cron_monitor'); ?></h2>
            <div class="card-subtitle"><?php echo __('cron_monitor_subtitle'); ?></div>
        </div>
    </div>

    <!-- Status Cards -->
    <div class="stats-grid">
        <div class="stat-card <?php echo $isHealthy ? 'success' : 'danger'; ?>">
            <div class="stat-icon"><?php echo icon($isHealthy ? 'circle-check' : 'alert-triangle'); ?></div>
            <div class="stat-label"><?php echo __('cron_status'); ?></div>
            <div class="stat-value" style="font-size:1.2rem; color:<?php echo $isHealthy ? 'var(--success)' : 'var(--danger)'; ?>">
                <?php echo $isHealthy ? __('healthy') : __('unhealthy'); ?>
            </div>
        </div>
        <div class="stat-card info">
            <div class="stat-icon"><?php echo icon('clock'); ?></div>
            <div class="stat-label"><?php echo __('last_run'); ?></div>
            <div class="stat-value" style="font-size:1rem;"><?php echo $lastRun ? formatDate($lastRun) : '<span class="text-muted">—</span>'; ?></div>
        </div>
        <div class="stat-card primary">
            <div class="stat-icon"><?php echo icon('clock'); ?></div>
            <div class="stat-label"><?php echo __('next_run'); ?></div>
            <div class="stat-value" style="font-size:1rem;"><?php echo $nextRun; ?></div>
        </div>
        <div class="stat-card purple">
            <div class="stat-icon"><?php echo icon('settings'); ?></div>
            <div class="stat-label"><?php echo __('interval'); ?></div>
            <div class="stat-value"><?php echo $intervalMinutes; ?> <?php echo __('minutes'); ?></div>
        </div>
    </div>

    <!-- Last Run Details -->
    <div class="card" style="margin-top:20px;">
        <div class="card-header">
            <h2 class="card-title"><?php echo icon('history'); ?> <?php echo __('last_execution_details'); ?></h2>
        </div>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap:16px; padding:20px;">
            <div>
                <div class="text-muted" style="font-size:0.8rem;"><?php echo __('status'); ?></div>
                <div class="mono" style="font-size:1.1rem;">
                    <span class="badge status-<?php echo $lastRunStatus === 'success' ? 'active' : 'expired'; ?>">
                        <?php echo $lastRunStatus === 'success' ? __('success') : ($lastRunStatus ? __('failed') : __('unknown')); ?>
                    </span>
                </div>
            </div>
            <div>
                <div class="text-muted" style="font-size:0.8rem;"><?php echo __('executed_at'); ?></div>
                <div class="mono" style="font-size:1rem;"><?php echo $lastRun ? formatDate($lastRun) : '—'; ?></div>
            </div>
            <div>
                <div class="text-muted" style="font-size:0.8rem;"><?php echo __('duration_ms'); ?></div>
                <div class="mono" style="font-size:1rem;"><?php echo getSetting('cron_last_duration_ms') ?? '—'; ?> <?php echo __('cron_milliseconds'); ?></div>
            </div>
            <div>
                <div class="text-muted" style="font-size:0.8rem;"><?php echo __('accounts_processed'); ?></div>
                <div class="mono" style="font-size:1rem;"><?php echo getSetting('cron_accounts_processed') ?? '—'; ?></div>
            </div>
        </div>
    </div>

    <!-- Manual Trigger -->
    <div class="card" style="margin-top:20px;">
        <div class="card-header">
            <h2 class="card-title"><?php echo icon('play'); ?> <?php echo __('manual_trigger'); ?></h2>
        </div>
        <div style="padding:20px;">
            <p class="text-muted" style="margin-bottom:16px;"><?php echo __('manual_trigger_desc'); ?></p>
            <form method="POST" style="display:flex; gap:12px; flex-wrap:wrap; align-items:center;">
                <input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>">
                <input type="hidden" name="action" value="run_cron">
                <button type="submit" class="btn btn-primary">
                    <?php echo icon('play'); ?> <?php echo __('run_now'); ?>
                </button>
                <span id="trigger-result" class="text-muted"></span>
            </form>
        </div>
    </div>

    <!-- Cron Log -->
    <div class="card" style="margin-top:20px;">
        <div class="card-header">
            <div>
                <h2 class="card-title"><?php echo icon('file-text'); ?> <?php echo __('cron_log'); ?></h2>
                <div class="card-subtitle"><?php echo __('last_100_lines'); ?></div>
            </div>
            <a href="<?php echo APP_BASE_URL; ?>/api/cron_log.php?download=1" class="btn btn-secondary btn-sm" download><?php echo icon('download'); ?> <?php echo __('cron_download_full'); ?></a>
        </div>
        <div style="max-height:400px; overflow:auto; background:#0a0f1a; border-radius:var(--radius-md); border:1px solid var(--glass-border);">
            <?php if (empty($logLines)): ?>
                <div class="empty-state" style="padding:40px 20px; color:var(--text-muted);">
                    <div class="icon"><?php echo icon('file-text'); ?></div>
                    <?php echo __('no_logs_found'); ?>
                </div>
            <?php else: ?>
                <pre style="margin:0; padding:20px; font-family:var(--font-mono); font-size:0.8rem; line-height:1.6; color:var(--text-secondary); white-space:pre-wrap; word-break:break-word;">
<?php foreach ($logLines as $line): ?>
<?php 
    // Colorize log lines
    $line = htmlspecialchars($line);
    if (strpos($line, 'ERROR') !== false || strpos($line, 'Failed') !== false) {
        $line = '<span style="color:#ef4444;">' . $line . '</span>';
    } elseif (strpos($line, 'WARNING') !== false) {
        $line = '<span style="color:#f59e0b;">' . $line . '</span>';
    } elseif (strpos($line, 'completed') !== false || strpos($line, 'success') !== false) {
        $line = '<span style="color:#10b981;">' . $line . '</span>';
    }
    echo $line . "\n";
?>
<?php endforeach; ?>
                </pre>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
const cronRunningText = <?php echo json_encode(__('cron_running'), JSON_UNESCAPED_UNICODE); ?>;
const cronManualRunText = <?php echo json_encode(__('cron_manual_run'), JSON_UNESCAPED_UNICODE); ?>;
const cronNetworkErrorText = <?php echo json_encode(__('cron_network_error'), JSON_UNESCAPED_UNICODE); ?>;

document.querySelector('form[action*="run_cron"]').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = this.querySelector('button[type="submit"]');
    const resultEl = document.getElementById('trigger-result');
    btn.disabled = true;
    btn.innerHTML = cronRunningText;
    resultEl.textContent = '';

    try {
        const formData = new FormData(this);
        const res = await fetch('<?php echo APP_BASE_URL; ?>/api/cron_trigger.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            resultEl.innerHTML = '<span style="color:var(--success);">✅ ' + data.message + '</span>';
            setTimeout(() => location.reload(), 2000);
        } else {
            resultEl.innerHTML = '<span style="color:var(--danger);">❌ ' + data.message + '</span>';
        }
    } catch (err) {
        resultEl.innerHTML = '<span style="color:var(--danger);">❌ ' + cronNetworkErrorText + ' ' + err.message + '</span>';
    } finally {
        btn.disabled = false;
        btn.innerHTML = cronManualRunText;
    }
});
</script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>