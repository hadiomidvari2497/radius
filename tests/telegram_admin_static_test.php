<?php
$checks = [
    'telegram_mfa_webhook.php' => [
        'webhook secret required' => "HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN",
        'admin handler receives verified update' => 'telegramAdminHandleUpdate($update)',
    ],
    'includes/telegram_admin.php' => [
        'private chat only' => 'private',
        'sender must own private chat' => '$chatId !== $fromId',
        'identity must have verified Telegram MFA' => 'm.telegram_enabled = 1',
        'identity must be active' => 'pu.is_active = 1',
        'ambiguous linked identities rejected' => 'count($matches) === 1',
        'reseller account ownership enforced' => 'a.owner_id=:uid',
        'reseller plan access enforced' => 'reseller_plan_access',
        'renewal requires explicit confirmation' => "adm:confirmrenew",
        'account creation does not persist password in conversation state' => "'create_password', ['username' => $state['data']['username'], 'plan_id' => $planId]",
        'account creation audited' => 'telegram.account_created',
        'renewal audited' => 'telegram.account_renewed',
    ],
    'api/telegram_admin.php' => [
        'Mini App signed initData verified' => 'telegramAdminVerifyWebAppInitData',
        'write action requires one-time request id' => "telegram_admin_action_requests",
        'renew requires confirmation' => "empty(\$input['confirmed'])",
    ],
    'telegram_miniapp.php' => [
        'Mini App uses Telegram WebApp SDK' => 'telegram-web-app.js',
        'Mini App sends signed initData' => 'initData',
        'Mini App asks before creating' => 'showConfirm',
    ],
    'includes/audit_log.php' => [
        'telegram audit source accepted' => "'telegram'",
    ],
    'database/migrations/202612260001_telegram_admin_state.sql' => [
        'short-lived conversation state' => 'expires_at DATETIME NOT NULL',
        'state keyed by private chat' => 'chat_id VARCHAR(64) NOT NULL PRIMARY KEY',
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
    fwrite(STDERR, "Telegram admin checks failed:\n - " . implode("\n - ", $failed) . "\n");
    exit(1);
}
echo "Telegram admin static checks passed.\n";
