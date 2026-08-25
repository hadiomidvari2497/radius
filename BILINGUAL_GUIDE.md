# راهنمای دو زبانه شدن HD Radius (فارسی + انگلیسی)

## چه چیزی اضافه شده؟

این نسخه یک سیستم i18n سبک به پنل اضافه می‌کند تا رابط کاربری به دو زبان فارسی و انگلیسی در دسترس باشد.

### فایل‌ها و ساختار جدید

```
includes/
├── lang.php              ← هسته سیستم ترجمه (توابع __() ، currentLang() ، langDir() ...)
└── lang/
    ├── fa.php            ← فایل زبان فارسی (پیش‌فرض)
    └── en.php            ← فایل زبان انگلیسی

api/
└── set_lang.php          ← endpoint تغییر زبان

database/
└── migration_lang_pref.sql  ← افزودن ستون lang_pref به panel_users
```

### فایل‌های تغییر یافته

- `includes/functions.php` — افزودن `require lang.php`
- `includes/layout_header.php` — `<html lang dir>` داینامیک + دکمه سوییچ زبان + nav ترجمه شده
- `login.php` — دوزبانه + دکمه سوییچ
- `assets/js/app.js` — تابع `toggleLang()`
- تمام فایل‌های `pages/*.php` و `index.php` — متن‌ها به `__()` تبدیل شدند

---

## مراحل نصب و به‌روزرسانی

### ۱) اعمال migration (یک بار)

```bash
sudo mysql -u root -p radius_panel < database/migration_lang_pref.sql
```

این دستور ستون `lang_pref` (پیش‌فرض `'fa'`) را به جدول `panel_users` اضافه می‌کند.

> ⚠️ اگر ستون از قبل وجود داشت، به دلیل `ADD COLUMN IF NOT EXISTS` خطایی نمی‌دهد.

### ۲) جایگزینی فایل‌ها

فایل‌های پروژه را روی سرور کپی کنید (همان مسیر قبلی):
```bash
sudo cp -r "HD Radius" /var/www/html/radius-panel
sudo chown -R www-data:www-data /var/www/html/radius-panel
```

### ۳) بررسی

- صفحه لاگین را باز کنید → دکمه 🌐 در پایین کارت ورود، زبان را عوض می‌کند.
- بعد از ورود → دکمه 🌐 در سایدبار (کنار سوییچ تم) قرار دارد.
- زبان انتخابی در دیتابیس (ستون `lang_pref`) ذخیره شده و در ورودهای بعدی حفظ می‌شود.

---

## نحوه کار فنی

- تابع `__('key')` رشته را از فایل زبان جاری برمی‌گرداند.
- `__('key', ['name' => 'value'])` از placeholder با فرمت `:name` پشتیبانی می‌کند.
- `currentLang()` ترتیب اولویت: Session → `lang_pref` کاربر → پیش‌فرض `fa`.
- `langDir()` برای `dir="rtl|ltr"` و `langTag()` برای `<html lang>`.
- `__e()` معادل `__()` + `htmlspecialchars` برای خروجی امن.

### افزودن زبان جدید

1. فایل `includes/lang/xx.php` بسازید (کپی از `en.php`).
2. در `lang.php` مقدار `SUPPORTED_LANGS` را به‌روزرسانی کنید.

---

## نکات امنیتی و نگهداری

- پسورد دیتابیس در `config.php` هاردکد شده است → حتماً آن را تغییر دهید.
- در Production خطوط `display_errors` و `error_reporting` را غیرفعال کنید.
