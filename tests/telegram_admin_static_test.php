<?php
$checks = [
    'telegram_mfa_webhook.php' => [
        'webhook secret required' => "HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN",
        'admin handler receives verified update' => 'telegramAdminHandleUpdate($update)',
        'webhook handler failures audited' => 'telegram.webhook_handler_failed',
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
        'account creation password state exists' => 'create_password',
        'account creation audited' => 'telegram.account_created',
        'renewal audited' => 'telegram.account_renewed',
        'bot interactions audited without storing message text' => 'telegram.interaction',
    ],
    'includes/telegram_user_management.php' => [
        'account ownership is enforced for non-admins' => "AND a.owner_id=:uid",
        'account plan history uses its real timestamp column' => 'ORDER BY assigned_at DESC LIMIT 10',
        'groups are scoped to linked panel user' => 'account_groups WHERE owner_id=:uid',
        'reseller delete permission is enforced' => 'can_delete_accounts',
        'full account fields are supported' => 'full_name=:fn,mobile=:mobile,group_id=:gid,note=:note',
        'custom RADIUS attributes are validated' => 'telegramUserManagementValidateAttributes',
        'account create is synchronized to RADIUS' => 'syncAccountToRadius',
        'account delete is removed from RADIUS' => 'removeAccountFromRadius',
    ],
    'api/telegram_admin.php' => [
        'Mini App signed initData verified' => 'telegramAdminVerifyWebAppInitData',
        'Mini App opening audited' => 'telegram.miniapp_opened',
        'Mini App account reads audited' => 'telegram.account_viewed',
        'Mini App failed actions audited' => "'telegram.' . \$action . '.failed'",
        'write action requires one-time request id' => 'telegram_admin_action_requests',
        'bulk, reset and disconnect are confirmed' => "['reset_traffic', 'disconnect', 'bulk']",
        'account list action exists' => "\$action === 'list'",
        'account detail action exists' => "\$action === 'detail'",
        'account update action exists' => "\$action === 'update'",
        'status and delete are confirmed' => "['renew', 'set_status', 'delete']",
    ],
    'telegram_miniapp.php' => [
        'Mini App uses Telegram WebApp SDK' => 'telegram-web-app.js',
        'Mini App sends signed initData' => 'initData',
        'Mini App asks before creating' => 'showConfirm',
        'Mini App includes group selection' => 'groupId',
        'Mini App can renew subscriptions' => "write('renew'",
        'Mini App paginates the user list' => 'loadUsers(true)',
        'Mini App can disconnect sessions' => "write('disconnect'",
        'Mini App includes account editing' => 'openDetail',
        'Mini App includes account deletion' => 'deleteAccount',
        'Mini App supports RADIUS attributes' => 'attributes',
    ],
    'includes/telegram_admin.php' => [
        'Telegram list has account detail callbacks' => 'adm:account:',
        'Telegram opens scoped Mini App account editor' => 'telegram_miniapp.php?account_id=',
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
$subscriber = (string)file_get_contents(__DIR__ . '/../includes/telegram_subscriber.php');
foreach (['hash(\'sha256\', $token)', 'foreach (telegramSubscriberAccounts($chatId)', "status='pending'", 'hash_equals((string)$stored', 'by_chat'] as $needle) {
    if (!str_contains($subscriber, $needle)) {
        fwrite(STDERR, "FAIL: subscriber safeguard missing: {$needle}\n");
        exit(1);
    }
}

$extra = (string)file_get_contents(__DIR__ . '/../includes/telegram_subscriber_extra.php');
foreach (['telegramTasksAlive()', 'GET_LOCK', 'telegramUserManagementFindAccount($user', 'a.owner_id=:uid', 'deleteMessage'] as $needle) {
    if (!str_contains($extra, $needle)) {
        fwrite(STDERR, "FAIL: subscriber extras safeguard missing: {$needle}\n");
        exit(1);
    }
}

$delivery = (string)file_get_contents(__DIR__ . '/../includes/telegram_delivery.php');
foreach (['telegramTasksAlive()', 'telegram_scheduled_deletions', 'auth-user-pass', 'OVPN_ACCESS_SERVER_USERNAME'] as $needle) {
    if (!str_contains($delivery, $needle)) {
        fwrite(STDERR, "FAIL: delivery safeguard missing: {$needle}\n");
        exit(1);
    }
}

echo "Telegram admin static checks passed.\n";
