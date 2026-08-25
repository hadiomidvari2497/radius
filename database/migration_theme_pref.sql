-- =====================================================================
-- Migration: اطمینان از وجود ستون theme_pref (برای سیستم تم لایت/دارک هر کاربر)
-- این فایل را روی دیتابیس موجود اجرا کنید (اگر panel_schema.sql را تازه اجرا کرده‌اید
-- و ستون از قبل وجود دارد، این migration کاری انجام نمی‌دهد و خطایی هم نمی‌دهد):
--   sudo mysql -u root -p radius_panel < database/migration_theme_pref.sql
-- =====================================================================

USE radius_panel;

ALTER TABLE panel_users
    ADD COLUMN IF NOT EXISTS theme_pref VARCHAR(20) NOT NULL DEFAULT 'dark' AFTER is_active;
