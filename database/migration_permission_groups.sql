-- =====================================================================
-- Migration: سیستم گروه‌های دسترسی برای ادمین‌ها (Permission Groups)
-- این فایل را بعد از panel_schema.sql و روی دیتابیس موجود اجرا کنید:
--   sudo mysql -u root -p radius_panel < database/migration_permission_groups.sql
-- =====================================================================

USE radius_panel;

-- ---------------------------------------------------------------------
-- جدول گروه‌های دسترسی
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS permission_groups (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL UNIQUE,
    description     VARCHAR(255),
    is_system       TINYINT(1) NOT NULL DEFAULT 0,  -- گروه سیستمی (Super Admin) غیرقابل حذف/ویرایش دسترسی‌هاست
    created_by      INT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (created_by) REFERENCES panel_users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- جدول تک‌تک مجوزها (Permission keys) - فهرست ثابت قابلیت‌های قابل‌کنترل
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS permissions (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    perm_key        VARCHAR(100) NOT NULL UNIQUE,
    label           VARCHAR(150) NOT NULL,
    category        VARCHAR(50)  NOT NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- جدول واسط: کدام گروه به کدام مجوز دسترسی دارد
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS permission_group_items (
    group_id        INT NOT NULL,
    permission_id   INT NOT NULL,
    PRIMARY KEY (group_id, permission_id),
    FOREIGN KEY (group_id) REFERENCES permission_groups(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- افزودن ستون permission_group_id به panel_users
-- (فقط برای role=admin معنا دارد؛ برای reseller همیشه NULL است چون ریسلرها
--  سیستم دسترسی جداگانه‌ی خودشان را دارند: user_quota / can_manage_plans / can_delete_accounts)
-- ---------------------------------------------------------------------
ALTER TABLE panel_users
    ADD COLUMN IF NOT EXISTS permission_group_id INT NULL AFTER role_id,
    ADD CONSTRAINT fk_panel_users_permission_group
        FOREIGN KEY (permission_group_id) REFERENCES permission_groups(id) ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- ستون محافظت دائمی: فقط روی همان یک ادمینی که ابتدا سیستم را راه‌اندازی کرده
-- ست می‌شود و هیچ‌وقت (حتی توسط ادمین‌های دیگر Super Admin) قابل حذف نخواهد بود.
-- ---------------------------------------------------------------------
ALTER TABLE panel_users
    ADD COLUMN IF NOT EXISTS is_protected TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

-- علامت‌گذاری قدیمی‌ترین ادمین موجود (اولین ادمینی که سیستم با آن راه‌اندازی شده) به‌عنوان protected،
-- فقط اگر هنوز هیچ ادمینی این فلگ را نداشته باشد (idempotent - اجرای دوباره مشکلی ایجاد نمی‌کند)
UPDATE panel_users
SET is_protected = 1
WHERE id = (
    SELECT id FROM (
        SELECT id FROM panel_users
        WHERE role_id = (SELECT id FROM roles WHERE name = 'admin')
        ORDER BY created_at ASC, id ASC
        LIMIT 1
    ) AS oldest_admin
)
AND NOT EXISTS (SELECT 1 FROM panel_users WHERE is_protected = 1);

-- ---------------------------------------------------------------------
-- درج گروه سیستمی Super Admin (همیشه id=1، غیرقابل حذف)
-- ---------------------------------------------------------------------
INSERT INTO permission_groups (id, name, description, is_system)
VALUES (1, 'مدیر کل (Super Admin)', 'دسترسی کامل و غیرقابل تغییر به تمام بخش‌های سیستم', 1)
ON DUPLICATE KEY UPDATE is_system = 1;

-- ---------------------------------------------------------------------
-- درج فهرست کامل مجوزهای قابل کنترل سیستم
-- ---------------------------------------------------------------------
INSERT IGNORE INTO permissions (perm_key, label, category) VALUES
    ('accounts.view',      'مشاهده اکانت‌ها',              'مدیریت اکانت‌ها'),
    ('accounts.create',    'ساخت اکانت جدید',              'مدیریت اکانت‌ها'),
    ('accounts.edit',      'ویرایش اکانت',                 'مدیریت اکانت‌ها'),
    ('accounts.delete',    'حذف اکانت',                    'مدیریت اکانت‌ها'),
    ('accounts.disconnect','قطع دستی اتصال کاربران آنلاین', 'مدیریت اکانت‌ها'),
    ('accounts.transfer',  'انتقال اکانت بین ریسلرها/پنل',   'مدیریت اکانت‌ها'),

    ('groups.manage',      'مدیریت گروه‌بندی اکانت‌ها',      'گروه‌بندی'),

    ('plans.view',         'مشاهده پلن‌ها',                 'پلن‌ها'),
    ('plans.manage',       'ساخت/ویرایش/حذف پلن',          'پلن‌ها'),

    ('reports.view',       'مشاهده گزارش مصرف',            'گزارش‌ها'),

    ('resellers.manage',   'مدیریت ریسلرها',               'مدیریت سیستم'),
    ('nas.manage',         'مدیریت دستگاه‌های NAS',         'مدیریت سیستم'),
    ('activity_log.view',  'مشاهده لاگ فعالیت‌ها',          'مدیریت سیستم'),
    ('admins.manage',      'مدیریت ادمین‌ها و گروه‌های دسترسی', 'مدیریت سیستم')
ON DUPLICATE KEY UPDATE label = VALUES(label);

-- ---------------------------------------------------------------------
-- اتصال همه‌ی مجوزها به گروه Super Admin (دسترسی کامل)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO permission_group_items (group_id, permission_id)
SELECT 1, id FROM permissions;

-- ---------------------------------------------------------------------
-- تمام ادمین‌های موجود (که از قبل ساخته شده‌اند) را به گروه Super Admin متصل کن
-- تا دسترسی فعلی‌شان حفظ شود و چیزی از کار نیفتد
-- ---------------------------------------------------------------------
UPDATE panel_users
SET permission_group_id = 1
WHERE role_id = (SELECT id FROM roles WHERE name = 'admin')
  AND permission_group_id IS NULL;

CREATE INDEX idx_permission_group_items_group ON permission_group_items(group_id);
CREATE INDEX idx_panel_users_permission_group ON panel_users(permission_group_id);
