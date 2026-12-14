<?php
/**
 * Live operational snapshot for the dashboard.
 * Scope is restricted to the signed-in user's accounts.
 */
require_once __DIR__ . '/../includes/account_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $panelDb = getPanelDB();
    $radiusDb = getRadiusDB();

    if (isAdmin()) {
        $accounts = $panelDb->query('SELECT username, full_name FROM accounts')->fetchAll();
    } else {
        $stmt = $panelDb->prepare('SELECT username, full_name FROM accounts WHERE owner_id = :owner_id');
        $stmt->execute(['owner_id' => (int) $_SESSION['user_id']]);
        $accounts = $stmt->fetchAll();
    }

    $accountMap = [];
    foreach ($accounts as $account) {
        $accountMap[(string) $account['username']] = $account['full_name'];
    }

    $nasRows = [];
    $sessionRows = [];
    $onlineCount = 0;
    $activeNasCount = 0;
    $uploadBytes = 0.0;
    $downloadBytes = 0.0;

    if ($accountMap) {
        $placeholders = implode(',', array_fill(0, count($accountMap), '?'));
        $scopeSql = " FROM radacct WHERE acctstoptime IS NULL AND username IN ($placeholders)";

        $stmt = $radiusDb->prepare(
            "SELECT nasipaddress, COUNT(*) AS sessions,
                    COALESCE(SUM(acctinputoctets), 0) AS upload_bytes,
                    COALESCE(SUM(acctoutputoctets), 0) AS download_bytes"
            . $scopeSql . " GROUP BY nasipaddress ORDER BY sessions DESC LIMIT 10"
        );
        $stmt->execute(array_keys($accountMap));
        $nasRows = $stmt->fetchAll();

        $stmt = $radiusDb->prepare(
            "SELECT username, nasipaddress, acctstarttime, acctinputoctets,
                    acctoutputoctets, callingstationid"
            . $scopeSql . " ORDER BY acctstarttime DESC LIMIT 8"
        );
        $stmt->execute(array_keys($accountMap));
        $sessionRows = $stmt->fetchAll();

        $nasCountStmt = $radiusDb->prepare("SELECT COUNT(DISTINCT nasipaddress) FROM radacct WHERE acctstoptime IS NULL AND username IN ($placeholders)");
        $nasCountStmt->execute(array_keys($accountMap));
        $activeNasCount = (int) $nasCountStmt->fetchColumn();

        $stmt = $radiusDb->prepare(
            "SELECT COUNT(*) AS sessions,
                    COALESCE(SUM(acctinputoctets), 0) AS upload_bytes,
                    COALESCE(SUM(acctoutputoctets), 0) AS download_bytes"
            . $scopeSql
        );
        $stmt->execute(array_keys($accountMap));
        $totals = $stmt->fetch();
        $onlineCount = (int) ($totals['sessions'] ?? 0);
        $uploadBytes = (float) ($totals['upload_bytes'] ?? 0);
        $downloadBytes = (float) ($totals['download_bytes'] ?? 0);
    }

    $formatBytes = static function (float $bytes): string {
        $mb = $bytes / 1048576;
        if ($mb >= 1048576) return number_format($mb / 1048576, 2) . ' TB';
        if ($mb >= 1024) return number_format($mb / 1024, 2) . ' GB';
        return number_format($mb, 1) . ' MB';
    };

    $nas = [];
    foreach ($nasRows as $row) {
        $nas[] = [
            'ip' => (string) ($row['nasipaddress'] ?: 'Unknown'),
            'sessions' => (int) $row['sessions'],
            'upload' => $formatBytes((float) $row['upload_bytes']),
            'download' => $formatBytes((float) $row['download_bytes']),
        ];
    }

    $sessions = [];
    foreach ($sessionRows as $row) {
        $startedAt = strtotime((string) $row['acctstarttime']) ?: time();
        $seconds = max(0, time() - $startedAt);
        $hours = (int) floor($seconds / 3600);
        $duration = $hours > 0
            ? $hours . ':' . gmdate('i:s', $seconds % 3600)
            : gmdate('i:s', $seconds);
        $username = (string) $row['username'];
        $sessions[] = [
            'username' => $username,
            'full_name' => (string) ($accountMap[$username] ?? ''),
            'nas_ip' => (string) ($row['nasipaddress'] ?? ''),
            'duration' => $duration,
            'upload' => $formatBytes((float) $row['acctinputoctets']),
            'download' => $formatBytes((float) $row['acctoutputoctets']),
            'calling_station' => (string) ($row['callingstationid'] ?? ''),
        ];
    }

    echo json_encode([
        'ok' => true,
        'database' => ['panel' => 'connected', 'radius' => 'connected'],
        'online_count' => $onlineCount,
        'active_nas_count' => $activeNasCount ?? 0,
        'active_upload' => $formatBytes($uploadBytes),
        'active_download' => $formatBytes($downloadBytes),
        'nas' => $nas,
        'sessions' => $sessions,
        'checked_at' => date(DATE_ATOM),
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    error_log('Dashboard live snapshot failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'dashboard_snapshot_unavailable'], JSON_UNESCAPED_UNICODE);
}
