<?php
/**
 * Lightweight regression checks for security controls that do not require a database.
 */
$checks = [
    'includes/auth.php' => [
        'active-session revalidation' => 'currentUser();',
        'role refreshed from database' => "$"."_SESSION['role'] = $"."user['role_name'];",
        'CSRF token rotated after login' => "$"."_SESSION['csrf_token'] = bin2hex(random_bytes(32));",
        'session cookie expired on logout' => "'expires' => time() - 42000",
        'persistent limiter loaded' => "require_once __DIR__ . '/login_rate_limiter.php';",
        'persistent limiter checked before credentials' => 'loginRateLimitIsBlocked($ip, $username)',
    ],
    'includes/login_rate_limiter.php' => [
        'per-identity and per-IP limits' => "LOGIN_RATE_LIMIT_IDENTITY_MAX = 5",
        'IP-wide limit' => "LOGIN_RATE_LIMIT_IP_MAX = 20",
        'privacy-preserving identity hash' => 'hash(\\'sha256\\', "identity_ip',
        'persistent lockout timestamp' => 'DATE_ADD(NOW(), INTERVAL 15 MINUTE)',
        'bounded storage cleanup' => 'INTERVAL 2 DAY',
        'failed attempts are transactionally locked' => 'FOR UPDATE',
    ],
    'api/rest.php' => [
        'inactive API owners rejected' => 'AND pu.is_active = 1',
    ],
    'includes/security_headers.php' => [
        'anti-framing header' => 'X-Frame-Options: DENY',
        'no-store policy' => 'Cache-Control: no-store, private',
        'restrictive referrer policy' => 'Referrer-Policy: strict-origin-when-cross-origin',
    ],
    'login.php' => [
        'stale login sessions checked' => 'currentUser() !== null',
    ],
    'pages/backup.php' => [
        'full backup export limited to super admins' => "if ($"."action === 'export_full' && !$"."canExportFull)",
        'full backup import limited to super admins' => "if ($"."action === 'import_full' && !$"."canImportFull)",
        'full backup export permission derived from super admin role' => '$canExportFull = isSuperAdmin();',
        'full backup import permission derived from super admin role' => '$canImportFull = isSuperAdmin();',
    ],
];

$negativeChecks = [
    'includes/auth.php' => [
        'session-only login counters removed' => "$"."_SESSION['login_attempts']",
    ],
];

$failures = [];
foreach ($checks as $file => $needles) {
    $source = file_get_contents(__DIR__ . '/../' . $file);
    if ($source === false) {
        $failures[] = "Cannot read {$file}";
        continue;
    }
    foreach ($needles as $label => $needle) {
        if (strpos($source, $needle) === false) {
            $failures[] = "{$file}: {$label}";
        }
    }
}

foreach ($negativeChecks as $file => $needles) {
    $source = file_get_contents(__DIR__ . '/../' . $file);
    if ($source === false) {
        $failures[] = "Cannot read {$file}";
        continue;
    }
    foreach ($needles as $label => $needle) {
        if (strpos($source, $needle) !== false) {
            $failures[] = "{$file}: {$label}";
        }
    }
}

if ($failures) {
    fwrite(STDERR, "Security hardening checks failed:\\n - " . implode("\\n - ", $failures) . "\\n");
    exit(1);
}
echo "Security hardening checks passed.\\n";
