-- =====================================================================
-- Migration: جدول لاگ دسترسی REST API (api_access_log)
-- برای رصد کامل هر درخواست API: زمان، توکن، اکشن، کاربر، IP، نتیجه.
--
-- اجرا:
--   sudo mysql -u root -p radius_panel < database/migration_api_access_log.sql
-- =====================================================================

USE radius_panel;

CREATE TABLE IF NOT EXISTS api_access_log (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    api_token_id    INT NULL,               -- api_tokens.id (NULL اگر auth ناموفق)
    panel_user_id   INT NULL,               -- panel_users.id صاحب توکن
    username        VARCHAR(50),            -- snapshot username
    action          VARCHAR(100) NOT NULL,  -- اکشن فراخوانی‌شده (list_accounts، ...)
    method          VARCHAR(10) NOT NULL,   -- GET / POST
    http_code       SMALLINT NOT NULL,      -- کد پاسخ (200/401/403/404/500)
    success         TINYINT(1) NOT NULL DEFAULT 0,
    ip_address      VARCHAR(45),
    user_agent      VARCHAR(255),
    response_time_ms INT NULL,              -- مدت زمان پردازش درخواست
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_api_log_user   (panel_user_id),
    INDEX idx_api_log_token  (api_token_id),
    INDEX idx_api_log_action (action),
    INDEX idx_api_log_created (created_at),

    FOREIGN KEY (api_token_id)  REFERENCES api_tokens(id) ON DELETE SET NULL,
    FOREIGN KEY (panel_user_id) REFERENCES panel_users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
