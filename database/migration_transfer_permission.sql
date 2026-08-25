-- =====================================================================
-- Migration: افزودن permission انتقال اکانت بین ریسلرها
-- روی دیتابیس موجود اجرا کنید:
--   sudo mysql -u root -p radius_panel < database/migration_transfer_permission.sql
-- =====================================================================

USE radius_panel;

INSERT IGNORE INTO permissions (perm_key, label, category)
VALUES ('accounts.transfer', 'انتقال اکانت بین ریسلرها/پنل', 'مدیریت اکانت‌ها');

-- اضافه کردن به گروه Super Admin
INSERT IGNORE INTO permission_group_items (group_id, permission_id)
SELECT 1, id FROM permissions WHERE perm_key = 'accounts.transfer';
