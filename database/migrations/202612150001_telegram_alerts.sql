-- Telegram alert delivery state. Bot credentials are stored encrypted in settings.
CREATE TABLE IF NOT EXISTS telegram_alert_state (
    alert_key VARCHAR(120) NOT NULL PRIMARY KEY,
    last_sent_at DATETIME NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
