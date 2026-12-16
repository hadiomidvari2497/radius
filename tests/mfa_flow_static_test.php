<?php
$checks = [
    'includes/auth.php' => [
        'MFA session marker required' => "!empty(\$_SESSION['mfa_verified'])",
        'pending user does not receive authenticated user_id' => "'mfa_pending_user_id' => (int)\$user['id']",
        'login completion is a separate step' => 'function completeMfaLogin(int $userId): bool',
    ],
    'login.php' => [
        'password stage routes to enrollment' => "'/mfa_setup.php'",
    ],
    'includes/mfa.php' => [
        'recovery codes hashed' => "hash('sha256', \$code)",
        'recovery codes consumed once' => 'used_at IS NULL',
        'Telegram login challenge expires' => 'INTERVAL 2 MINUTE',
        'Telegram resend cooldown' => 'INTERVAL 30 SECOND',
        'TOTP replay state' => 'last_totp_step',
    ],
    'mfa_verify.php' => [
        'MFA completion after challenge' => 'completeMfaLogin($userId)',
        'recovery factor accepted' => "'value="recovery"'",
    ],
    'pages/security.php' => [
        'recovery codes shown once' => "unset(\$_SESSION['mfa_recovery_codes_once'])",
        'password required for sensitive changes' => 'password_verify($currentPassword',
    ],
];
$failed = [];
foreach ($checks as $file => $needles) {
    $source = file_get_contents(__DIR__ . '/../' . $file);
    if ($source === false) { $failed[] = "Cannot read {$file}"; continue; }
    foreach ($needles as $label => $needle) {
        if (strpos($source, $needle) === false) $failed[] = "{$file}: {$label}";
    }
}
if ($failed) {
    fwrite(STDERR, "MFA flow checks failed:\n - " . implode("\n - ", $failed) . "\n");
    exit(1);
}
echo "MFA flow static checks passed.\n";
