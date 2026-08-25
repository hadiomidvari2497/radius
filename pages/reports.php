<?php
require_once __DIR__ . '/../includes/account_helpers.php';

$pageTitle = __('advanced_reports');
$panelDb = getPanelDB();
$radiusDb = getRadiusDB();

$rangeDays = (int) ($_GET['range'] ?? 7);
$rangeDays = in_array($rangeDays, [1, 7, 30, 90]) ? $rangeDays : 7;
$sinceDate = date('Y-m-d 00:00:00', strtotime("-{$rangeDays} days"));

if (isAdmin()) {
    $usernames = array_column($panelDb->query('SELECT username FROM accounts')->fetchAll(), 'username');
} else {
    $stmt = $panelDb->prepare('SELECT username FROM accounts WHERE owner_id = :uid');
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    $usernames = array_column($stmt->fetchAll(), 'username');
}

$dailyUsage = [];
$topAccounts = [];
$chartLabels = [];
$chartUpload = [];
$chartDownload = [];

if (!empty($usernames)) {
    $placeholders = implode(',', array_fill(0, count($usernames), '?'));

    $sql = "SELECT DATE(acctstarttime) AS day,
                   SUM(acctinputoctets) AS upload_bytes,
                   SUM(acctoutputoctets) AS download_bytes
            FROM radacct
            WHERE username IN ($placeholders) AND acctstarttime >= ?
            GROUP BY DATE(acctstarttime)
            ORDER BY day ASC";
    $stmt = $radiusDb->prepare($sql);
    $stmt->execute([...$usernames, $sinceDate]);
    $dailyUsage = $stmt->fetchAll();

    // Top users
    $sql = "SELECT username,
                   SUM(acctinputoctets) AS upload_bytes,
                   SUM(acctoutputoctets) AS download_bytes,
                   COUNT(*) AS session_count
            FROM radacct
            WHERE username IN ($placeholders) AND acctstarttime >= ?
            GROUP BY username
            ORDER BY (SUM(acctinputoctets) + SUM(acctoutputoctets)) DESC
            LIMIT 15";
    $stmt = $radiusDb->prepare($sql);
    $stmt->execute([...$usernames, $sinceDate]);
    $topAccounts = $stmt->fetchAll();
}

foreach ($dailyUsage as $d) {
    $chartLabels[] = date('Y-m-d', strtotime($d['day']));
    $chartUpload[] = round(bytesToMB((float)$d['upload_bytes']), 2);
    $chartDownload[] = round(bytesToMB((float)$d['download_bytes']), 2);
}

// Totals
$totalUpload = array_sum($chartUpload);
$totalDownload = array_sum($chartDownload);

// Account status distribution
$statusDist = [];
if (isAdmin()) {
    $s = $panelDb->query('SELECT status, COUNT(*) AS cnt FROM accounts GROUP BY status')->fetchAll();
} else {
    $stmt = $panelDb->prepare('SELECT status, COUNT(*) AS cnt FROM accounts WHERE owner_id=:uid GROUP BY status');
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    $s = $stmt->fetchAll();
}
foreach ($s as $r) { $statusDist[$r['status']] = (int)$r['cnt']; }

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('traffic_report'); ?></h2>
            <div class="card-subtitle"><?php echo __('reports_subtitle'); ?></div>
        </div>
        <div class="btn-group">
            <?php foreach ([1=>__('24_hours'),7=>__('7_days'),30=>__('30_days'),90=>__('90_days')] as $val=>$lbl): ?>
                <a href="?range=<?php echo $val; ?>" class="btn btn-sm <?php echo $rangeDays==$val?'btn-primary':'btn-secondary'; ?>"><?php echo $lbl; ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); margin-bottom: 24px;">
        <div class="stat-card">
            <div class="stat-label"><?php echo __('total_upload_label'); ?></div>
            <div class="stat-value"><?php echo formatMB($totalUpload); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('total_download_label'); ?></div>
            <div class="stat-value"><?php echo formatMB($totalDownload); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('total_traffic'); ?></div>
            <div class="stat-value" style="color: var(--accent);"><?php echo formatMB($totalUpload + $totalDownload); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label"><?php echo __('active_days'); ?></div>
            <div class="stat-value"><?php echo count($dailyUsage); ?></div>
        </div>
    </div>

    <?php if (!empty($chartLabels)): ?>
    <div style="background: var(--bg-body); border-radius: var(--radius-md); padding: 20px; margin-bottom: 16px;">
        <h4 style="margin:0 0 16px;"><?php echo __('daily_chart_mb'); ?></h4>
        <div style="display:flex; align-items:flex-end; gap:4px; height:160px; overflow-x:auto; padding-bottom: 8px;">
            <?php
            $maxVal = max(array_merge($chartUpload, $chartDownload)) ?: 1;
            foreach ($chartLabels as $i => $label):
                $up = $chartUpload[$i];
                $down = $chartDownload[$i];
                $hUp = max(2, ($up / $maxVal) * 140);
                $hDown = max(2, ($down / $maxVal) * 140);
            ?>
            <div style="flex:0 0 auto; min-width: 28px; display:flex; flex-direction:column; align-items:center; gap:4px;">
                <div style="height:140px; display:flex; flex-direction:column; justify-content:flex-end; gap:2px; width:100%;">
                    <div style="height:<?php echo $hDown; ?>px; background: var(--accent-dim); border-radius:2px 2px 0 0;" title="<?php echo __e('chart_download_title', ['val' => round($down,1)]); ?>"></div>
                    <div style="height:<?php echo $hUp; ?>px; background: var(--accent); border-radius:2px 2px 0 0;" title="<?php echo __e('chart_upload_title', ['val' => round($up,1)]); ?>"></div>
                </div>
                <span style="font-size:0.58rem; color:var(--text-muted); writing-mode:vertical-rl;"><?php echo date('m-d', strtotime($label)); ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <div style="display:flex; gap:16px; margin-top:8px; font-size:0.78rem; color:var(--text-muted);">
            <span><span style="display:inline-block;width:10px;height:10px;background:var(--accent);border-radius:2px;margin-left:4px;"></span> آپلود</span>
            <span><span style="display:inline-block;width:10px;height:10px;background:var(--accent-dim);border-radius:2px;margin-left:4px;"></span> دانلود</span>
        </div>
    </div>
    <?php else: ?>
        <div class="empty-state"><div class="icon"><?php echo icon('chart-bar'); ?></div><?php echo __('no_data_period'); ?></div>
    <?php endif; ?>
</div>

<!-- Status Distribution -->
<?php if (!empty($statusDist)): ?>
<div class="card">
    <div class="card-header"><h2 class="card-title"><?php echo __('account_status_distribution'); ?></h2></div>
    <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));">
        <?php
        $sl = ['active'=>__('active'),'disabled'=>__('inactive'),'expired'=>__('expired'),'suspended'=>__('suspended')];
        foreach ($statusDist as $st => $cnt):
        ?>
        <div class="stat-card" style="border-left: 3px solid <?php echo $st==='active'?'var(--success)':($st==='expired'?'var(--danger)':($st==='suspended'?'var(--warning)':'var(--text-muted)')); ?>;">
            <div class="stat-label"><?php echo $sl[$st]??$st; ?></div>
            <div class="stat-value"><?php echo $cnt; ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Top Users -->
<div class="card">
    <div class="card-header"><h2 class="card-title"><?php echo __('top_accounts'); ?></h2></div>
    <?php if (empty($topAccounts)): ?>
        <div class="empty-state"><div class="icon"><?php echo icon('trophy'); ?></div><?php echo __('no_data_to_show'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>#</th><th><?php echo __('username_label'); ?></th><th><?php echo __('upload'); ?></th><th><?php echo __('download'); ?></th><th><?php echo __('total'); ?></th><th><?php echo __('session_count'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($topAccounts as $i => $t): ?>
                    <?php $up = bytesToMB((float)$t['upload_bytes']); $down = bytesToMB((float)$t['download_bytes']); ?>
                    <tr>
                        <td class="text-muted"><?php echo $i+1; ?></td>
                        <td class="mono"><a href="<?php echo APP_BASE_URL; ?>/pages/account_detail.php?id=<?php echo e($t['username']); ?>"><?php echo e($t['username']); ?></a></td>
                        <td class="mono"><?php echo formatMB($up); ?></td>
                        <td class="mono"><?php echo formatMB($down); ?></td>
                        <td class="mono" style="color: var(--accent); font-weight:600;"><?php echo formatMB($up+$down); ?></td>
                        <td class="mono"><?php echo $t['session_count']; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
