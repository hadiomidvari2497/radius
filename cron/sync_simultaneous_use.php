<?php
/**
 * One-time repair for existing accounts after deploying the Simultaneous-Use sync fix.
 *
 * Run from the project root:
 *   php cron/sync_simultaneous_use.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/radius_sync.php';

$panelDb = getPanelDB();
$stmt = $panelDb->query(
    'SELECT a.username, COALESCE(p.simultaneous_use, 1) AS simultaneous_use
     FROM accounts a
     LEFT JOIN plans p ON p.id = a.plan_id
     ORDER BY a.id'
);

$updated = 0;
$failed = 0;

while ($account = $stmt->fetch(PDO::FETCH_ASSOC)) {
    try {
        setSimultaneousUse(
            (string) $account['username'],
            max(1, (int) $account['simultaneous_use'])
        );
        $updated++;
    } catch (Throwable $e) {
        $failed++;
        error_log(
            'Simultaneous-Use repair failed for account ' .
            (string) $account['username'] . ': ' . $e->getMessage()
        );
    }
}

echo "Simultaneous-Use repair complete. Updated: {$updated}; Failed: {$failed}\n";

if ($failed > 0) {
    exit(1);
}
