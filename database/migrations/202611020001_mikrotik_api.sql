-- Run once against radius_panel.
ALTER TABLE nas_devices
 ADD COLUMN api_host VARCHAR(255) NULL AFTER nas_ip,
 ADD COLUMN api_port SMALLINT UNSIGNED NOT NULL DEFAULT 8729 AFTER api_host,
 ADD COLUMN api_username VARCHAR(100) NULL AFTER api_port,
 ADD COLUMN api_password_enc TEXT NULL AFTER api_username,
 ADD COLUMN api_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER api_password_enc,
 ADD COLUMN api_sync_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER api_enabled,
 ADD COLUMN api_last_check DATETIME NULL AFTER api_sync_enabled,
 ADD COLUMN api_last_status VARCHAR(20) NULL AFTER api_last_check,
 ADD COLUMN api_last_error VARCHAR(500) NULL AFTER api_last_status,
 ADD COLUMN api_last_reconciled INT UNSIGNED NOT NULL DEFAULT 0 AFTER api_last_error;

CREATE TABLE mikrotik_reconcile_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nas_id INT NOT NULL,
 status ENUM('success','error') NOT NULL,
 router_identity VARCHAR(100) NULL,
 router_active_ppp INT UNSIGNED NOT NULL DEFAULT 0,
 radacct_open_before INT UNSIGNED NOT NULL DEFAULT 0,
 closed_sessions INT UNSIGNED NOT NULL DEFAULT 0,
 preserved_ambiguous INT UNSIGNED NOT NULL DEFAULT 0,
 details TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_mikrotik_log_nas_created (nas_id,created_at),
 CONSTRAINT fk_mikrotik_log_nas FOREIGN KEY (nas_id) REFERENCES nas_devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
