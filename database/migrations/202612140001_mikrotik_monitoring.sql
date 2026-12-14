-- MikroTik monitoring foundation. Run once against radius_panel.
ALTER TABLE nas_devices
 ADD COLUMN monitor_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER api_sync_enabled,
 ADD COLUMN snmp_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER monitor_enabled,
 ADD COLUMN snmp_version VARCHAR(8) NOT NULL DEFAULT '2c' AFTER snmp_enabled,
 ADD COLUMN snmp_community_enc TEXT NULL AFTER snmp_version,
 ADD COLUMN monitor_interval_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 60 AFTER snmp_community_enc,
 ADD COLUMN monitor_last_status VARCHAR(20) NULL AFTER monitor_interval_seconds,
 ADD COLUMN monitor_last_check DATETIME NULL AFTER monitor_last_status,
 ADD COLUMN monitor_last_error VARCHAR(500) NULL AFTER monitor_last_check;

CREATE TABLE mikrotik_monitor_samples (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nas_id INT NOT NULL, checked_at DATETIME NOT NULL,
 api_status ENUM('success','error','disabled') NOT NULL, snmp_status ENUM('success','error','disabled','unsupported') NOT NULL,
 router_identity VARCHAR(100) NULL, router_version VARCHAR(100) NULL, routerboard_model VARCHAR(100) NULL,
 uptime_seconds BIGINT UNSIGNED NULL, cpu_load TINYINT UNSIGNED NULL, total_memory BIGINT UNSIGNED NULL,
 free_memory BIGINT UNSIGNED NULL, temperature_c DECIMAL(6,2) NULL, interface_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 details JSON NULL, INDEX idx_mikrotik_sample_nas_time (nas_id, checked_at),
 CONSTRAINT fk_mikrotik_sample_nas FOREIGN KEY (nas_id) REFERENCES nas_devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mikrotik_interface_samples (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nas_id INT NOT NULL, if_index INT UNSIGNED NOT NULL,
 if_name VARCHAR(190) NOT NULL, checked_at DATETIME NOT NULL, in_octets BIGINT UNSIGNED NULL,
 out_octets BIGINT UNSIGNED NULL, in_bps BIGINT UNSIGNED NULL, out_bps BIGINT UNSIGNED NULL,
 INDEX idx_mikrotik_if_nas_time (nas_id, if_index, checked_at),
 CONSTRAINT fk_mikrotik_if_nas FOREIGN KEY (nas_id) REFERENCES nas_devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mikrotik_monitor_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nas_id INT NOT NULL, event_type VARCHAR(40) NOT NULL,
 severity ENUM('info','warning','critical') NOT NULL DEFAULT 'info', message VARCHAR(500) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_mikrotik_event_nas_time (nas_id, created_at),
 CONSTRAINT fk_mikrotik_event_nas FOREIGN KEY (nas_id) REFERENCES nas_devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
