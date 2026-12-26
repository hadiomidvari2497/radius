-- Telegram administration: short-lived conversational state for the linked panel identity.
-- No credentials or raw bot tokens are stored in this table.
CREATE TABLE IF NOT EXISTS telegram_admin_state (
    chat_id VARCHAR(64) NOT NULL PRIMARY KEY,
    user_id INT NOT NULL,
    state_key VARCHAR(40) NOT NULL,
    state_data JSON NULL,
    expires_at DATETIME NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_telegram_admin_state_user (user_id),
    KEY idx_telegram_admin_state_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
