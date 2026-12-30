<?php
/**
 * Deletes expired credential messages and sends subscription alerts.
 * Run every minute from CLI: php cron/telegram_bot_tasks.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/../includes/telegram_subscriber.php';

try {
    telegramProcessDeletions();
    setSetting('telegram_tasks_last_run', (string)time());
    telegramProcessUserAlerts();
    telegramProcessOutbox();
    // Registers the command list behind Telegram's "Menu" button; runs until it succeeds once.
    if (getSetting('telegram_commands_version', '') !== '1') {
        $r = telegramAdminApi('setMyCommands', ['commands' => [
            ['command' => 'start', 'description' => 'شروع'],
            ['command' => 'login', 'description' => 'ورود به حساب VPN'],
            ['command' => 'my', 'description' => 'حساب VPN من'],
            ['command' => 'cancel', 'description' => 'لغو'],
        ]]);
        if ($r['ok']) setSetting('telegram_commands_version', '1');
    }
} catch (Throwable $e) {
    error_log('Telegram bot tasks failed: ' . $e->getMessage());
    exit(1);
}
