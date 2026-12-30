<?php
/**
 * Deletes expired credential messages and sends subscription alerts.
 * Run every minute from CLI: php cron/telegram_bot_tasks.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/../includes/telegram_delivery.php';

try {
    telegramProcessDeletions();
    setSetting('telegram_tasks_last_run', (string)time());
    telegramProcessUserAlerts();
} catch (Throwable $e) {
    error_log('Telegram bot tasks failed: ' . $e->getMessage());
    exit(1);
}
