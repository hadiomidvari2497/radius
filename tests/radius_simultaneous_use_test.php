<?php
/**
 * Regression checks for plan-enforced simultaneous connection limits.
 * These checks intentionally require no live panel or FreeRADIUS database.
 */

$root = dirname(__DIR__);
$attrs = file_get_contents($root . '/includes/radius_attrs.php');
$sync = file_get_contents($root . '/includes/radius_sync.php');
$repair = file_get_contents($root . '/cron/sync_simultaneous_use.php');

$checks = [
    'attribute sync protects Simultaneous-Use' =>
        is_string($attrs) && preg_match(
            "/NOT IN\s*\([^)]*'Simultaneous-Use'/s",
            $attrs
        ) === 1,
    'attribute sync reads the current plan limit' =>
        is_string($attrs) && strpos($attrs, 'COALESCE(p.simultaneous_use, 1)') !== false,
    'attribute sync restores the system-managed value' =>
        is_string($attrs) && strpos($attrs, "attribute = 'Simultaneous-Use'") !== false
            && strpos($attrs, "'Simultaneous-Use', ':=', ?") !== false,
    'custom attributes cannot override the plan limit' =>
        is_string($attrs) && strpos($attrs, '$table === \'radcheck\' && $attributeName === \'Simultaneous-Use\'') !== false,
    'setter clamps invalid limits and uses a transaction' =>
        is_string($sync) && strpos($sync, '$count = max(1, $count);') !== false
            && strpos($sync, '$radiusDb->beginTransaction();') !== false,
    'one-time repair is CLI-only and covers existing accounts' =>
        is_string($repair) && strpos($repair, "PHP_SAPI !== 'cli'") !== false
            && strpos($repair, 'setSimultaneousUse(') !== false,
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$passed) $failed++;
}

exit($failed === 0 ? 0 : 1);
