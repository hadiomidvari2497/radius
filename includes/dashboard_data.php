<?php
/**
 * داده‌ی داشبورد؛ منبع مشترک index.php (رندر اولیه) و api/dashboard_charts.php (رفرش زنده).
 */
require_once __DIR__ . '/account_helpers.php';

function dashboardData(): array
{
    $panelDb = getPanelDB();
    $radiusDb = getRadiusDB();
    $ownerFilter = ownershipFilter('a');

    $response = [];

    // آمار کلی اکانت‌ها
    $sql = "SELECT a.id, a.username, a.status, a.plan_expires_at, a.used_upload_mb, a.used_download_mb,
                   p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb
            FROM accounts a
            LEFT JOIN plans p ON p.id = a.plan_id
            WHERE {$ownerFilter['sql']}";
    $stmt = $panelDb->prepare($sql);
    $stmt->execute($ownerFilter['params']);
    $allAccounts = $stmt->fetchAll();

    $total = count($allAccounts);
    $accountIds = array_column($allAccounts, 'id', 'username');
    $activeCount = 0;
    $disabledCount = 0;
    $expiredCount = 0;
    $suspendedCount = 0;
    $now = time();

    foreach ($allAccounts as $acc) {
        $effStatus = $acc['status'];
        if ($effStatus !== 'disabled' && !empty($acc['plan_expires_at']) && strtotime($acc['plan_expires_at']) < $now) {
            $effStatus = 'expired';
        } elseif ($effStatus !== 'disabled' && $effStatus !== 'expired') {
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

    $response['total'] = $total;
    $response['active_count'] = $activeCount;
    $response['disabled_count'] = $disabledCount;
    $response['expired_count'] = $expiredCount;
    $response['suspended_count'] = $suspendedCount;

    // آمار ترافیک
    $sql = "SELECT COALESCE(SUM(used_upload_mb), 0) AS total_upload, COALESCE(SUM(used_download_mb), 0) AS total_download
            FROM accounts a WHERE {$ownerFilter['sql']}";
    $stmt = $panelDb->prepare($sql);
    $stmt->execute($ownerFilter['params']);
    $usageStats = $stmt->fetch();

    $response['total_upload'] = formatMB((float) $usageStats['total_upload']);
    $response['total_download'] = formatMB((float) $usageStats['total_download']);
    $response['total_upload_mb'] = (float) $usageStats['total_upload'];
    $response['total_download_mb'] = (float) $usageStats['total_download'];

    // کاربران آنلاین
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

    $response['online_count'] = $onlineCount;

    /*
     * Live network snapshot. Reuse the account scope already loaded above so the
     * dashboard does not need a second endpoint or a second account lookup.
     */
    $liveNasRows = [];
    $liveSessionRows = [];
    $activeNasCount = 0;
    $activeUploadBytes = 0.0;
    $activeDownloadBytes = 0.0;

    if (!empty($visibleUsernames)) {
        $livePlaceholders = implode(',', array_fill(0, count($visibleUsernames), '?'));
        $liveWhere = " FROM radacct WHERE acctstoptime IS NULL AND username IN ($livePlaceholders)";

        $liveNasStmt = $radiusDb->prepare(
            "SELECT nasipaddress, COUNT(*) AS sessions,
                    COALESCE(SUM(acctinputoctets), 0) AS upload_bytes,
                    COALESCE(SUM(acctoutputoctets), 0) AS download_bytes"
            . $liveWhere . " GROUP BY nasipaddress ORDER BY sessions DESC LIMIT 10"
        );
        $liveNasStmt->execute($visibleUsernames);
        $liveNasRows = $liveNasStmt->fetchAll();

        $liveSessionStmt = $radiusDb->prepare(
            "SELECT username, nasipaddress, acctstarttime, acctinputoctets,
                    acctoutputoctets, callingstationid"
            . $liveWhere . " ORDER BY acctstarttime DESC LIMIT 8"
        );
        $liveSessionStmt->execute($visibleUsernames);
        $liveSessionRows = $liveSessionStmt->fetchAll();

        $liveNasCountStmt = $radiusDb->prepare(
            "SELECT COUNT(DISTINCT nasipaddress)" . $liveWhere
        );
        $liveNasCountStmt->execute($visibleUsernames);
        $activeNasCount = (int) $liveNasCountStmt->fetchColumn();

        $liveTotalsStmt = $radiusDb->prepare(
            "SELECT COALESCE(SUM(acctinputoctets), 0) AS upload_bytes,
                    COALESCE(SUM(acctoutputoctets), 0) AS download_bytes"
            . $liveWhere
        );
        $liveTotalsStmt->execute($visibleUsernames);
        $liveTotals = $liveTotalsStmt->fetch();
        $activeUploadBytes = (float) ($liveTotals['upload_bytes'] ?? 0);
        $activeDownloadBytes = (float) ($liveTotals['download_bytes'] ?? 0);
    }

    $formatLiveBytes = static function (float $bytes): string {
        $mb = $bytes / 1048576;
        if ($mb >= 1048576) return number_format($mb / 1048576, 2) . ' TB';
        if ($mb >= 1024) return number_format($mb / 1024, 2) . ' GB';
        return number_format($mb, 1) . ' MB';
    };

    $liveNas = [];
    foreach ($liveNasRows as $row) {
        $liveNas[] = [
            'ip' => (string) ($row['nasipaddress'] ?: 'Unknown'),
            'sessions' => (int) $row['sessions'],
            'upload' => $formatLiveBytes((float) $row['upload_bytes']),
            'download' => $formatLiveBytes((float) $row['download_bytes']),
        ];
    }

    $liveSessions = [];
    foreach ($liveSessionRows as $row) {
        $startedAt = strtotime((string) $row['acctstarttime']) ?: time();
        $seconds = max(0, time() - $startedAt);
        $hours = (int) floor($seconds / 3600);
        $duration = $hours > 0
            ? $hours . ':' . gmdate('i:s', $seconds % 3600)
            : gmdate('i:s', $seconds);
        $liveSessions[] = [
            'id' => (int) ($accountIds[$row['username']] ?? 0),
            'username' => (string) $row['username'],
            'nas_ip' => (string) ($row['nasipaddress'] ?? ''),
            'duration' => $duration,
            'upload' => $formatLiveBytes((float) $row['acctinputoctets']),
            'download' => $formatLiveBytes((float) $row['acctoutputoctets']),
        ];
    }

    $response['live'] = [
        'connection' => 'connected',
        'online_count' => $onlineCount,
        'active_nas_count' => $activeNasCount,
        'active_upload' => $formatLiveBytes($activeUploadBytes),
        'active_download' => $formatLiveBytes($activeDownloadBytes),
        'nas' => $liveNas,
        'sessions' => $liveSessions,
        'checked_at' => date(DATE_ATOM),
    ];


    // رشد اکانت‌ها در ۷ روز اخیر (فقط ادمین)
    if (isAdmin()) {
        $growthStmt = $panelDb->query(
            "SELECT DATE(created_at) AS day, COUNT(*) AS c
             FROM accounts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY DATE(created_at) ORDER BY day ASC"
        );
        $growthRaw = $growthStmt->fetchAll();
        $growthMap = [];
        foreach ($growthRaw as $g) $growthMap[$g['day']] = (int) $g['c'];
        $growthDays = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $growthDays[] = ['day' => $d, 'count' => $growthMap[$d] ?? 0];
        }
        $response['growth'] = $growthDays;
        $response['growth_max'] = max(1, max(array_column($growthDays, 'count')));

        // توزیع وضعیت برای نمودار دونات
        $response['status_distribution'] = [
            'active' => $activeCount,
            'disabled' => $disabledCount,
            'expired' => $expiredCount,
            'suspended' => $suspendedCount
        ];

        // آمار ریسلرها
        $resellerStats = $panelDb->query(
            "SELECT COUNT(*) AS total, SUM(is_active = 1) AS active_count
             FROM panel_users WHERE role_id = (SELECT id FROM roles WHERE name = 'reseller')"
        )->fetch();
        $response['reseller_total'] = (int) $resellerStats['total'];
        $response['reseller_active'] = (int) $resellerStats['active_count'];

        // آمار NAS و پلن
        $response['nas_count'] = (int) $panelDb->query('SELECT COUNT(*) FROM nas_devices')->fetchColumn();
        $response['plan_count'] = (int) $panelDb->query('SELECT COUNT(*) FROM plans WHERE is_active = 1')->fetchColumn();

        $response['recent_activity'] = array_map(static fn(array $log): array => [
            'text' => (string) ($log['details'] ?: $log['action']),
            'actor' => (string) ($log['actor_username'] ?: __('system')),
            'time' => formatDate($log['created_at']),
        ], $panelDb->query('SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 6')->fetchAll());

        $response['top_resellers'] = array_map(static fn(array $r): array => [
            'username' => (string) $r['username'],
            'accounts' => (int) $r['account_count'],
            'quota' => $r['user_quota'] !== null ? (int) $r['user_quota'] : null,
        ], $panelDb->query(
            "SELECT pu.username, COUNT(a.id) AS account_count, pu.user_quota
             FROM panel_users pu
             LEFT JOIN accounts a ON a.owner_id = pu.id
             WHERE pu.role_id = (SELECT id FROM roles WHERE name = 'reseller')
             GROUP BY pu.id ORDER BY account_count DESC LIMIT 5"
        )->fetchAll());
    }

    $quota = checkUserQuota();
    $response['quota_used'] = $quota['used'];
    $response['quota_total'] = $quota['quota'];
    $response['quota_percent'] = $quota['quota'] !== null ? usagePercent($quota['used'], $quota['quota']) : 0;

    // هشدارهای نزدیک به سقف
    $sql = "SELECT a.id, a.username, a.used_upload_mb, a.used_download_mb, p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb, a.plan_expires_at
            FROM accounts a
            LEFT JOIN plans p ON p.id = a.plan_id
            WHERE {$ownerFilter['sql']} AND a.status = 'active' AND p.id IS NOT NULL
            ORDER BY a.updated_at DESC LIMIT 200";
    $stmt = $panelDb->prepare($sql);
    $stmt->execute($ownerFilter['params']);
    $rows = $stmt->fetchAll();

    $warnThreshold = 0.85;
    $nearLimitAccounts = [];
    foreach ($rows as $row) {
        $used = (float) $row['used_upload_mb'] + (float) $row['used_download_mb'];
        $limit = $row['total_limit_mb'] ?? (
            ($row['upload_limit_mb'] !== null && $row['download_limit_mb'] !== null)
                ? ($row['upload_limit_mb'] + $row['download_limit_mb']) : null
        );
        $daysLeft = $row['plan_expires_at'] ? (strtotime($row['plan_expires_at']) - time()) / 86400 : null;

        if (($limit !== null && $used >= $limit * $warnThreshold) || ($daysLeft !== null && $daysLeft <= 3 && $daysLeft >= 0)) {
            $nearLimitAccounts[] = [
                'id' => (int) $row['id'],
                'username' => $row['username'],
                'percent' => $limit ? usagePercent($used, $limit) : null,
                'days_left' => $daysLeft !== null ? (int) floor($daysLeft) : null,
            ];
        }
    }

    // فوری‌ترین‌ها اول
    $urgency = static fn(array $a): float => max(
        (float) ($a['percent'] ?? 0),
        $a['days_left'] !== null && $a['days_left'] <= 3 ? 100 - $a['days_left'] * 5 : 0
    );
    usort($nearLimitAccounts, static fn(array $x, array $y): int => $urgency($y) <=> $urgency($x));

    $response['near_limit_count'] = count($nearLimitAccounts);
    $response['near_limit_accounts'] = array_slice($nearLimitAccounts, 0, 8);

    return $response;
}
