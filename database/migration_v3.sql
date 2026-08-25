-- =====================================================================
-- HDRadius v3 - Migration for new features
-- =====================================================================

-- ---------------------------------------------------------------------
-- جدول اعلان‌ها و هشدارها (Notifications)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    account_id      INT NULL,
    owner_id        INT NULL,
    type            VARCHAR(50) NOT NULL,       -- usage_warning | expiry_warning | traffic_reset | plan_expired
    title           VARCHAR(255) NOT NULL,
    message         TEXT,
    is_read         TINYINT(1) NOT NULL DEFAULT 0,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE,
    FOREIGN KEY (owner_id) REFERENCES panel_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE INDEX idx_notifications_read ON notifications(is_read, owner_id);

-- ---------------------------------------------------------------------
-- جدول توکن‌های API (REST API auth)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS api_tokens (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    panel_user_id   INT NOT NULL,
    token_hash      VARCHAR(255) NOT NULL UNIQUE,
    name            VARCHAR(100),
    last_used_at    TIMESTAMP NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (panel_user_id) REFERENCES panel_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- جدول کاربران Hotspot
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hotspot_users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(64) NOT NULL UNIQUE,
    password        VARCHAR(255) NOT NULL,
    owner_id        INT NOT NULL,
    profile_name    VARCHAR(50) DEFAULT 'default',
    rate_limit_up   VARCHAR(20),          -- e.g. '5M'
    rate_limit_down VARCHAR(20),          -- e.g. '20M'
    mac_address     VARCHAR(20),
    valid_until     DATETIME NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    note            VARCHAR(255),
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES panel_users(id)
) ENGINE=InnoDB;
CREATE INDEX idx_hotspot_owner ON hotspot_users(owner_id);
CREATE INDEX idx_hotspot_valid ON hotspot_users(valid_until);

-- ---------------------------------------------------------------------
-- آبجکت‌های مجوز (Permissions) جدید
-- ---------------------------------------------------------------------
INSERT IGNORE INTO permissions (perm_key, category, description) VALUES
    ('notifications.view',    'notifications', 'مشاهده اعلان‌ها'),
    ('notifications.manage',  'notifications', 'مدیریت اعلان‌ها'),
    ('settings.view',         'settings',      'مشاهده تنظیمات سیستم'),
    ('settings.manage',       'settings',      'ویرایش تنظیمات سیستم'),
    ('server.view',           'server',        'مشاهده وضعیت سرور'),
    ('api.manage',            'api',           'مدیریت توکن‌های API'),
    ('hotspot.view',          'hotspot',       'مشاهده کاربران Hotspot'),
    ('hotspot.manage',        'hotspot',       'مدیریت کاربران Hotspot'),
    ('reports.advanced',      'reports',       'گزارش‌های پیشرفته')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- تنظیم پیش‌فرض فرمت تاریخ
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('date_format', 'gregorian');
