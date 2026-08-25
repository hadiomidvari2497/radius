-- =====================================================================
-- Migration: افزودن ستون lang_pref برای پشتیبانی از دو زبانگی (fa/en)
-- روی دیتابیس موجود اجرا کنید:
--   sudo mysql -u root -p radius_panel < database/migration_lang_pref.sql
-- =====================================================================

USE radius_panel;

ALTER TABLE panel_users
    ADD COLUMN IF NOT EXISTS lang_pref VARCHAR(5) NOT NULL DEFAULT 'fa' AFTER theme_pref;

-- در صورت نیاز به ایندکس (اختیاری - معمولاً لازم نیست چون مالکیت با id است)
