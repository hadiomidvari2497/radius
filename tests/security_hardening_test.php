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

if ($failures) {
    fwrite(STDERR, "Security hardening checks failed:\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "Security hardening checks passed.\n";
