-- Queued bot messages (broadcast, profile re-issue) and support reply routing.
CREATE TABLE IF NOT EXISTS telegram_outbox (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chat_id VARCHAR(64) NOT NULL,
    account_id INT NULL,
    kind VARCHAR(8) NOT NULL,
    body TEXT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS telegram_support_messages (
    operator_chat VARCHAR(64) NOT NULL,
    message_id BIGINT NOT NULL,
    chat_id VARCHAR(64) NOT NULL,
    account_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (operator_chat, message_id),
    KEY idx_telegram_support_sender (chat_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
