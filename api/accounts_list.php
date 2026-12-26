<?php
/**
 * api/accounts_list.php
 * برمی‌گرداند لیست اکانت‌ها (با همان فیلترهای q/group/status) به‌صورت JSON.
 * مصرف‌کننده: pages/accounts.php از طریق fetch() برای جستجوی لایو و رفرش خودکار جدول.
 */

require_once __DIR__ . '/../includes/account_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
}

$panelDb = getPanelDB();
$ownerFilter = ownershipFilter('a');

$search = trim($_GET['q'] ?? '');
$filterGroup = $_GET['group'] ?? '';
$filterStatus = $_GET['status'] ?? '';

$where = [$ownerFilter['sql']];
$params = $ownerFilter['params'];

if ($search !== '') {
    $where[] = '(a.username LIKE :search1 OR a.full_name LIKE :search2 OR a.mobile LIKE :search3)';
    $params['search1'] = "%{$search}%";
    $params['search2'] = "%{$search}%";
    $params['search3'] = "%{$search}%";
}
if ($filterGroup !== '') {
    $where[] = 'a.group_id = :group_id';
    $params['group_id'] = (int) $filterGroup;
}

$filterExpiry = $_GET['expiry'] ?? '';
$filterUsage = $_GET['usage'] ?? '';

if ($filterExpiry === '3days') {
    $where[] = 'a.plan_expires_at IS NOT NULL AND a.plan_expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 3 DAY)';
} elseif ($filterExpiry === '7days') {
    $where[] = 'a.plan_expires_at IS NOT NULL AND a.plan_expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)';
} elseif ($filterExpiry === 'expired') {
    $where[] = 'a.plan_expires_at IS NOT NULL AND a.plan_expires_at < NOW()';
}

if ($filterUsage === 'over100') {
    $where[] = '(a.used_upload_mb + a.used_download_mb) >= COALESCE(p.total_limit_mb, COALESCE(p.upload_limit_mb,0)+COALESCE(p.download_limit_mb,0)) AND COALESCE(p.total_limit_mb, COALESCE(p.upload_limit_mb,0)+COALESCE(p.download_limit_mb,0)) > 0';
} elseif ($filterUsage === 'over85') {
    $where[] = '(a.used_upload_mb + a.used_download_mb) >= 0.85 * COALESCE(p.total_limit_mb, COALESCE(p.upload_limit_mb,0)+COALESCE(p.download_limit_mb,0)) AND COALESCE(p.total_limit_mb, COALESCE(p.upload_limit_mb,0)+COALESCE(p.download_limit_mb,0)) > 0';
} elseif ($filterUsage === 'over50') {
    $where[] = '(a.used_upload_mb + a.used_download_mb) >= 0.5 * COALESCE(p.total_limit_mb, COALESCE(p.upload_limit_mb,0)+COALESCE(p.download_limit_mb,0)) AND COALESCE(p.total_limit_mb, COALESCE(p.upload_limit_mb,0)+COALESCE(p.download_limit_mb,0)) > 0';
}

$whereSql = implode(' AND ', $where);

$sql = "SELECT a.*, g.name AS group_name, g.color AS group_color, p.name AS plan_name,
               p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb,
               pu.username AS owner_username
        FROM accounts a
        LEFT JOIN account_groups g ON g.id = a.group_id
        LEFT JOIN plans p ON p.id = a.plan_id
        LEFT JOIN panel_users pu ON pu.id = a.owner_id
        WHERE {$whereSql}
        ORDER BY a.created_at DESC";
$stmt = $panelDb->prepare($sql);
$stmt->execute($params);
$accounts = $stmt->fetchAll();

// NOTICE: Auto-sync removed - it was overwriting manual traffic resets on every page load.
// Usage is now updated ONLY by cron job (cron/check_usage.php) which respects plan_assigned_at.
// If you need real-time usage, use the "Refresh" button or wait for cron (every 5 min by default).



$result = [];
foreach ($accounts as $acc) {
    $used = (float) $acc['used_upload_mb'] + (float) $acc['used_download_mb'];
    $limit = $acc['total_limit_mb'] ?? (
        ($acc['upload_limit_mb'] !== null && $acc['download_limit_mb'] !== null)
            ? ((float) $acc['upload_limit_mb'] + (float) $acc['download_limit_mb']) : null
    );
    $percent = usagePercent($used, $limit);
    $status = computeEffectiveStatus(array_merge($acc, ['_plan' => $acc['plan_id'] ? $acc : null]));

    $result[] = [
        'id'             => (int) $acc['id'],
        'username'       => $acc['username'],
        'full_name'      => $acc['full_name'],
        'mobile'         => $acc['mobile'],
        'group_name'     => $acc['group_name'],
        'group_color'    => $acc['group_color'],
        'plan_name'      => $acc['plan_name'],
        'used_mb'        => $used,
        'used_label'     => formatMB($used),
        'limit_mb'       => $limit,
        'limit_label'    => $limit !== null ? formatMB($limit) : null,
        'percent'        => $percent,
        'plan_expires_at'    => $acc['plan_expires_at'],
        'days_left'          => $acc['plan_expires_at'] ? (int) floor((strtotime($acc['plan_expires_at']) - time()) / 86400) : null,
        'plan_expires_label' => $acc['plan_expires_at'] ? formatDate($acc['plan_expires_at']) : null,
        'status'         => $status,
        'owner_username' => $acc['owner_username'],
        'note'           => $acc['note'],
        'group_id'       => $acc['group_id'],
        'plan_id'        => $acc['plan_id'],
    ];
}

// وضعیت مؤثر فقط بعد از محاسبه مشخص است؛ پس شمارش و فیلتر وضعیت همین‌جا انجام می‌شود.
$counts = ['all' => count($result), 'active' => 0, 'suspended' => 0, 'expired' => 0, 'disabled' => 0];
foreach ($result as $row) {
    if (isset($counts[$row['status']])) {
        $counts[$row['status']]++;
    }
}
if ($filterStatus !== '') {
    $result = array_values(array_filter($result, static fn(array $r): bool => $r['status'] === $filterStatus));
}

$sort = (string) ($_GET['sort'] ?? '');
if ($sort === 'username') {
    usort($result, static fn(array $x, array $y): int => strnatcasecmp($x['username'], $y['username']));
} elseif ($sort === 'expiry') {
    usort($result, static fn(array $x, array $y): int => ($x['plan_expires_at'] ?? '9999') <=> ($y['plan_expires_at'] ?? '9999'));
} elseif ($sort === 'usage') {
    usort($result, static fn(array $x, array $y): int => $y['percent'] <=> $x['percent']);
}

$perPage = 50;
$count = count($result);
$pages = max(1, (int) ceil($count / $perPage));
$page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

echo json_encode([
    'accounts' => array_slice($result, ($page - 1) * $perPage, $perPage),
    'count' => $count,
    'counts' => $counts,
    'page' => $page,
    'pages' => $pages,
], JSON_UNESCAPED_UNICODE);
