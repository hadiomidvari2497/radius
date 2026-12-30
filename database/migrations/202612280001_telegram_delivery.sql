-- Self-destructing credential messages and one-time subscription alerts. No passwords are stored.
CREATE TABLE IF NOT EXISTS telegram_scheduled_deletions (
    chat_id VARCHAR(64) NOT NULL,
    message_id BIGINT NOT NULL,
    delete_at DATETIME NOT NULL,
    PRIMARY KEY (chat_id, message_id),
    KEY idx_telegram_deletions_due (delete_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS telegram_user_alert_log (
    account_id INT NOT NULL,
    chat_id VARCHAR(64) NOT NULL,
    kind VARCHAR(16) NOT NULL,
    cycle_key CHAR(40) NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (account_id, chat_id, kind, cycle_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
