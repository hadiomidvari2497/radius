<?php
/**
 * api/dashboard_stats.php
 * برمی‌گرداند آمار لحظه‌ای داشبورد (تعداد اکانت‌ها، آنلاین، مصرف، هشدارها) به‌صورت JSON.
 */

require_once __DIR__ . '/../includes/account_helpers.php';

header('Content-Type: application/json; charset=utf-8');

$panelDb = getPanelDB();
$radiusDb = getRadiusDB();
$ownerFilter = ownershipFilter('a');

// گرفتن همه اکانت‌ها با JOIN به plans برای محاسبه لحظه‌ای وضعیت (expired/suspended)
$sql = "SELECT a.status, a.plan_expires_at, a.used_upload_mb, a.used_download_mb,
               p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb
        FROM accounts a
        LEFT JOIN plans p ON p.id = a.plan_id
        WHERE {$ownerFilter['sql']}";
$stmt = $panelDb->prepare($sql);
$stmt->execute($ownerFilter['params']);
$allAccounts = $stmt->fetchAll();

$total = count($allAccounts);
$activeCount = 0;
$disabledCount = 0;
$expiredCount = 0;
$suspendedCount = 0;
$now = time();

foreach ($allAccounts as $acc) {
    $effStatus = $acc['status'];

    // محاسبه لحظه‌ای: اگر disabled نیست و تاریخ انقضا گذشته → expired
    if ($effStatus !== 'disabled' && !empty($acc['plan_expires_at']) && strtotime($acc['plan_expires_at']) < $now) {
        $effStatus = 'expired';
    }
    // محاسبه لحظه‌ای: اگر disabled/expired نیست و حجم مصرفی از سقف رد شده → suspended
    elseif ($effStatus !== 'disabled' && $effStatus !== 'expired') {
        $used = (float) $acc['used_upload_mb'] + (float) $acc['used_download_mb'];
        $limit = $acc['total_limit_mb'] ?? null;
        if ($limit === null && $acc['upload_limit_mb'] !== null && $acc['download_limit_mb'] !== null) {
            $limit = (float) $acc['upload_limit_mb'] + (float) $acc['download_limit_mb'];
        }
        if ($limit !== null && $limit > 0 && $used >= $limit) {
            $effStatus = 'suspended';
        }
    }

    switch ($effStatus) {
        case 'active':    $activeCount++; break;
        case 'disabled':  $disabledCount++; break;
        case 'expired':   $expiredCount++; break;
        case 'suspended': $suspendedCount++; break;
        default:          $activeCount++; break;
    }
}

$accountStats = [
    'total'           => $total,
    'active_count'    => $activeCount,
    'disabled_count'  => $disabledCount,
    'expired_count'   => $expiredCount,
    'suspended_count' => $suspendedCount,
];

$sql = "SELECT COALESCE(SUM(used_upload_mb), 0) AS total_upload, COALESCE(SUM(used_download_mb), 0) AS total_download
        FROM accounts a WHERE {$ownerFilter['sql']}";
$stmt = $panelDb->prepare($sql);
$stmt->execute($ownerFilter['params']);
$usageStats = $stmt->fetch();

if (isAdmin()) {
    $visibleUsernames = array_column($panelDb->query('SELECT username FROM accounts')->fetchAll(), 'username');
} else {
    $stmt = $panelDb->prepare('SELECT username FROM accounts WHERE owner_id = :uid');
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    $visibleUsernames = array_column($stmt->fetchAll(), 'username');
}

$onlineCount = 0;
if (!empty($visibleUsernames)) {
    $placeholders = implode(',', array_fill(0, count($visibleUsernames), '?'));
    $stmt = $radiusDb->prepare("SELECT COUNT(*) AS c FROM radacct WHERE acctstoptime IS NULL AND username IN ($placeholders)");
    $stmt->execute($visibleUsernames);
    $onlineCount = (int) $stmt->fetch()['c'];
}

$result = [
    'total'          => (int) $accountStats['total'],
    'active_count'   => (int) $accountStats['active_count'],
    'disabled_count' => (int) $accountStats['disabled_count'],
    'expired_count'  => (int) $accountStats['expired_count'],
    'suspended_count'=> (int) $accountStats['suspended_count'],
    'online_count'   => $onlineCount,
    'total_upload_label'   => formatMB((float) $usageStats['total_upload']),
    'total_download_label' => formatMB((float) $usageStats['total_download']),
];

if (!isAdmin()) {
    $quota = checkUserQuota();
    $result['quota_used']    = $quota['used'];
    $result['quota_total']   = $quota['quota'];
    $result['quota_percent'] = $quota['quota'] !== null ? usagePercent($quota['used'], $quota['quota']) : null;
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);
