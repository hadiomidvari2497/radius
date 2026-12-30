-- Brute-force limiting for subscriber password login in the bot. No passwords are stored.
CREATE TABLE IF NOT EXISTS telegram_subscriber_login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chat_id VARCHAR(64) NOT NULL,
    username_hash CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_subscriber_login_chat (chat_id, created_at),
    KEY idx_subscriber_login_user (username_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
