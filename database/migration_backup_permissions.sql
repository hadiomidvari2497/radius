-- =====================================================================
-- Migration: افزودن permission های backup/import
-- روی دیتابیس موجود اجرا کنید:
--   sudo mysql -u root -p radius_panel < database/migration_backup_permissions.sql
-- =====================================================================

USE radius_panel;

INSERT IGNORE INTO permissions (perm_key, label, category) VALUES
    ('backup.export', 'Export و بکاپ‌گیری از سیستم', 'بکاپ و ایمپورت'),
    ('backup.import', 'Import و بازگردانی اطلاعات', 'بکاپ و ایمپورت');

-- اختصاص به گروه Super Admin
INSERT IGNORE INTO permission_group_items (group_id, permission_id)
SELECT 1, id FROM permissions WHERE perm_key IN ('backup.export', 'backup.import');
