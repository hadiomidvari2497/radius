<?php
/**
 * api/online_list.php
 * برمی‌گرداند لیست کاربران آنلاین لحظه‌ای به‌صورت JSON برای رفرش لایو بدون reload صفحه.
 */

require_once __DIR__ . '/../includes/account_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
}

$panelDb = getPanelDB();
$radiusDb = getRadiusDB();

if (isAdmin()) {
    $myAccounts = $panelDb->query('SELECT username, id AS account_id, full_name FROM accounts')->fetchAll();
} else {
    $stmt = $panelDb->prepare('SELECT username, id AS account_id, full_name FROM accounts WHERE owner_id = :uid');
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    $myAccounts = $stmt->fetchAll();
}

$usernameMap = [];
foreach ($myAccounts as $a) $usernameMap[$a['username']] = $a;

$rows = [];
if (!empty($usernameMap)) {
    $placeholders = implode(',', array_fill(0, count($usernameMap), '?'));
    $stmt = $radiusDb->prepare("SELECT * FROM radacct WHERE acctstoptime IS NULL AND username IN ($placeholders) ORDER BY acctstarttime DESC");
    $stmt->execute(array_keys($usernameMap));
    $rows = $stmt->fetchAll();
}

$result = [];
foreach ($rows as $r) {
    $durationSec = time() - strtotime($r['acctstarttime']);
    $result[] = [
        'username'         => $r['username'],
        'account_id'       => (int) ($usernameMap[$r['username']]['account_id'] ?? 0),
        'duration_sec'     => max(0, $durationSec),
        'bytes'            => (float) $r['acctinputoctets'] + (float) $r['acctoutputoctets'],
        'full_name'        => $usernameMap[$r['username']]['full_name'] ?? null,
        'acct_start_label' => formatDate($r['acctstarttime']),
        'duration_label'   => gmdate('H:i:s', max(0, $durationSec)),
        'upload_label'     => formatMB(bytesToMB((float) $r['acctinputoctets'])),
        'download_label'   => formatMB(bytesToMB((float) $r['acctoutputoctets'])),
        'nas_ip'           => $r['nasipaddress'],
        'calling_station'  => $r['callingstationid'],
        'session_id'       => $r['acctsessionid'],
    ];
}

echo json_encode(['rows' => $result, 'count' => count($result)], JSON_UNESCAPED_UNICODE);
