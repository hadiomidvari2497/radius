-- =====================================================================
-- Seed Data: ساخت اولین کاربر ادمین سیستم
-- =====================================================================
-- این فایل را بعد از panel_schema.sql و migration_permission_groups.sql اجرا کن.
--
-- مرحله ۱: هش پسورد دلخواهت را با دستور زیر در ترمینال بساز (به‌جای YourPassword پسورد واقعی را بگذار):
--
--   php -r 'echo password_hash("YourPassword", PASSWORD_BCRYPT) . PHP_EOL;'
--
-- مرحله ۲: خروجی (یک رشته شروع‌شونده با $2y$10$...) را کپی کن و به‌جای
--          '__PASTE_HASH_HERE__' در خط پایین قرار بده.
--
-- این کاربر به‌طور خودکار:
--   - عضو گروه «مدیر کل (Super Admin)» می‌شود (دسترسی کامل به همه‌چیز)
--   - با is_protected=1 علامت‌گذاری می‌شود (هیچ‌وقت توسط هیچ‌کس قابل حذف نیست)
-- =====================================================================

USE radius_panel;

INSERT INTO panel_users
    (username, password_hash, full_name, email, role_id, permission_group_id, parent_id, user_quota, can_manage_plans, can_delete_accounts, is_active, is_protected)
VALUES
    ('admin', '__PASTE_HASH_HERE__', 'مدیر اصلی سیستم', 'admin@example.com',
     (SELECT id FROM roles WHERE name = 'admin'), 1, NULL, NULL, 1, 1, 1, 1);
