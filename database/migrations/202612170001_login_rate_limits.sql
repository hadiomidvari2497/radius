-- Persistent, shared panel-login throttling. Keys are SHA-256 hashes; no raw IPs or usernames are stored.
CREATE TABLE IF NOT EXISTS login_attempt_limits (
    bucket_type VARCHAR(16) NOT NULL,
    bucket_key CHAR(64) NOT NULL,
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    blocked_until DATETIME NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, bucket_key),
    KEY idx_login_attempt_limits_updated (updated_at),
    KEY idx_login_attempt_limits_blocked (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
