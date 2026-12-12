-- =====================================================================
-- RADIUS Panel - Database Schema
-- دیتابیس مجزا برای پنل مدیریتی (جدا از دیتابیس radius که FreeRADIUS می‌خواند)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS radius_panel
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE radius_panel;

-- ---------------------------------------------------------------------
-- جدول نقش‌ها (Roles)
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(50)  NOT NULL UNIQUE,   -- admin | reseller
    description     VARCHAR(255)
) ENGINE=InnoDB;

INSERT INTO roles (name, description) VALUES
    ('admin',    'مدیر کل سیستم - دسترسی کامل به همه بخش‌ها'),
    ('reseller', 'فروشنده/نمایندہ - دسترسی محدود به اکانت‌های خودش');

-- ---------------------------------------------------------------------
-- جدول کاربران پنل (ادمین‌ها و ریسلرها)
-- ---------------------------------------------------------------------
CREATE TABLE panel_users (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    username            VARCHAR(50)  NOT NULL UNIQUE,
    password_hash       VARCHAR(255) NOT NULL,
    full_name           VARCHAR(100),
    email               VARCHAR(100),
    role_id             INT NOT NULL,
    parent_id           INT NULL,        -- ریسلر زیرمجموعه‌ی کدام ادمین/ریسلر است (NULL برای ادمین)

    -- محدودیت‌های مخصوص ریسلر (برای ادمین معمولاً NULL/0 = بی‌نهایت)
    user_quota          INT NULL,        -- حداکثر تعداد اکانتی که این ریسلر می‌تواند بسازد (NULL = بی‌نهایت)
    can_manage_plans    TINYINT(1) NOT NULL DEFAULT 0,  -- آیا اجازه‌ی ساخت/ویرایش پلن دارد (فقط برای reseller معنا دارد)
    can_delete_accounts TINYINT(1) NOT NULL DEFAULT 0,  -- پیش‌فرض ریسلر حق حذف ندارد؛ ادمین می‌تواند فعالش کند

    is_active           TINYINT(1) NOT NULL DEFAULT 1,
    theme_pref          VARCHAR(20) NOT NULL DEFAULT 'dark',

    last_login_at        TIMESTAMP NULL,
    last_login_ip         VARCHAR(45),
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (role_id)   REFERENCES roles(id),
    FOREIGN KEY (parent_id) REFERENCES panel_users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- گروه‌های دسته‌بندی اکانت‌ها (هر ادمین/ریسلر گروه‌های خودش را می‌سازد)
-- ---------------------------------------------------------------------
CREATE TABLE account_groups (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    owner_id        INT NOT NULL,           -- panel_users.id صاحب این گروه
    name            VARCHAR(100) NOT NULL,
    color           VARCHAR(20)  DEFAULT '#6366f1',
    description     VARCHAR(255),
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (owner_id) REFERENCES panel_users(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_owner_group (owner_id, name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- پلن‌ها (محدودیت زمان/حجم)
-- ---------------------------------------------------------------------
CREATE TABLE plans (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    owner_id            INT NOT NULL,        -- چه کسی این پلن را ساخته (ادمین یا ریسلر)
    name                VARCHAR(100) NOT NULL,
    description         VARCHAR(255),

    duration_days       INT NOT NULL DEFAULT 30,   -- مدت اعتبار پلن به روز (0 = بدون محدودیت زمانی)

    upload_limit_mb     BIGINT NULL,    -- سقف آپلود به مگابایت (NULL = بی‌نهایت)
    download_limit_mb    BIGINT NULL,    -- سقف دانلود به مگابایت (NULL = بی‌نهایت)
    total_limit_mb       BIGINT NULL,    -- سقف ترکیبی آپلود+دانلود (اگر استفاده شود، اولویت با این است)

    simultaneous_use     INT NOT NULL DEFAULT 1,    -- تعداد اتصال همزمان مجاز

    is_active           TINYINT(1) NOT NULL DEFAULT 1,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (owner_id) REFERENCES panel_users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- دسترسی انتخابی ریسلرها به پلن‌های ساخته‌شده توسط ادمین
-- ---------------------------------------------------------------------
CREATE TABLE reseller_plan_access (
    reseller_id INT NOT NULL,
    plan_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reseller_id, plan_id),
    KEY idx_reseller_plan_access_plan (plan_id),
    FOREIGN KEY (reseller_id) REFERENCES panel_users(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- اکانت‌های RADIUS (متادیتای مدیریتی؛ خود رکورد auth در radcheck دیتابیس radius است)
-- ---------------------------------------------------------------------
CREATE TABLE accounts (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    username            VARCHAR(64) NOT NULL UNIQUE,   -- باید دقیقا برابر username در radcheck باشد

    owner_id            INT NOT NULL,                  -- panel_users.id : چه کسی این اکانت را ساخته (مالک/سازنده)
    group_id            INT NULL,                      -- account_groups.id

    plan_id             INT NULL,                       -- پلن فعلی اختصاص یافته
    plan_assigned_at     TIMESTAMP NULL,
    plan_expires_at      TIMESTAMP NULL,

    full_name           VARCHAR(100),
    mobile              VARCHAR(20),
    note                TEXT,

    status              ENUM('active','disabled','expired','suspended') NOT NULL DEFAULT 'active',

    -- مصرف تجمعی (برای گزارش سریع بدون نیاز به جمع زدن کل radacct هر بار - cron به‌روزش می‌کند)
    used_upload_mb       BIGINT NOT NULL DEFAULT 0,
    used_download_mb     BIGINT NOT NULL DEFAULT 0,

    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (owner_id) REFERENCES panel_users(id) ON DELETE RESTRICT,
    FOREIGN KEY (group_id) REFERENCES account_groups(id) ON DELETE SET NULL,
    FOREIGN KEY (plan_id)  REFERENCES plans(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- تاریخچه‌ی تخصیص پلن به هر اکانت (هر بار که پلن عوض/تمدید شد، یک رکورد)
-- ---------------------------------------------------------------------
CREATE TABLE account_plan_history (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    account_id      INT NOT NULL,
    plan_id         INT NULL,             -- ممکن است پلن بعداً حذف شود، پس NULL هم مجاز
    plan_name_snapshot   VARCHAR(100),    -- نام پلن را هم ذخیره می‌کنیم تا اگر پلن حذف شد تاریخچه خوانا بماند

    assigned_by     INT NOT NULL,         -- panel_users.id کسی که این تخصیص را انجام داد
    assigned_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at      TIMESTAMP NULL,

    upload_limit_mb   BIGINT NULL,
    download_limit_mb BIGINT NULL,
    total_limit_mb    BIGINT NULL,

    note            VARCHAR(255),

    FOREIGN KEY (account_id)  REFERENCES accounts(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id)     REFERENCES plans(id) ON DELETE SET NULL,
    FOREIGN KEY (assigned_by) REFERENCES panel_users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- NAS Devices (فقط ادمین مدیریت می‌کند) - معادل جدول nas در radius
-- این جدول جدا نگه داشته می‌شود تا پنل بتواند توضیحات/برچسب اضافه بدهد
-- ---------------------------------------------------------------------
CREATE TABLE nas_devices (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,         -- نام نمایشی (مثلاً: میکروتیک شعبه مرکزی)
    nas_ip          VARCHAR(45)  NOT NULL UNIQUE,
    secret          VARCHAR(255) NOT NULL,
    nas_type        VARCHAR(50)  DEFAULT 'other',  -- mikrotik | cisco | other ...
    ports           INT,
    description     VARCHAR(255),
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_by      INT NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (created_by) REFERENCES panel_users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- لاگ فعالیت (Audit Log) - برای شفافیت کارهای ادمین/ریسلر
-- ---------------------------------------------------------------------
CREATE TABLE activity_log (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    actor_id        INT NULL,             -- panel_users.id (NULL اگر سیستم/cron باشد)
    actor_username  VARCHAR(50),          -- snapshot برای حفظ خوانایی بعد از حذف کاربر
    action          VARCHAR(100) NOT NULL,    -- مثل: account_created, account_disabled, plan_assigned, ...
    target_type     VARCHAR(50),          -- account | plan | nas | panel_user | group
    target_id       INT,
    details         TEXT,                 -- JSON یا متن توضیحی
    ip_address      VARCHAR(45),
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (actor_id) REFERENCES panel_users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- تنظیمات عمومی سیستم (key-value) برای مقادیری که از طریق پنل قابل تغییرند
-- ---------------------------------------------------------------------
CREATE TABLE settings (
    setting_key     VARCHAR(100) PRIMARY KEY,
    setting_value   TEXT,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO settings (setting_key, setting_value) VALUES
    ('app_name', 'پنل مدیریت RADIUS'),
    ('usage_check_interval_minutes', '5'),
    ('warn_usage_threshold_percent', '85');

-- ---------------------------------------------------------------------
-- ایندکس‌های مفید برای کارایی بهتر گزارش‌گیری
-- ---------------------------------------------------------------------
CREATE INDEX idx_accounts_owner       ON accounts(owner_id);
CREATE INDEX idx_accounts_group       ON accounts(group_id);
CREATE INDEX idx_accounts_plan        ON accounts(plan_id);
CREATE INDEX idx_accounts_status      ON accounts(status);
CREATE INDEX idx_plans_owner          ON plans(owner_id);
CREATE INDEX idx_panel_users_parent   ON panel_users(parent_id);
CREATE INDEX idx_activity_log_actor   ON activity_log(actor_id);
CREATE INDEX idx_activity_log_target  ON activity_log(target_type, target_id);
CREATE INDEX idx_plan_history_account ON account_plan_history(account_id);
