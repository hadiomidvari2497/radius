# HD Radius

پنل مدیریت RADIUS با قابلیت‌های:
- مدیریت اکانت‌های کاربری (با محدودیت زمان و حجم آپلود/دانلود)
- نقش‌های Admin و Reseller (با سهمیه‌ی تعداد اکانت برای هر Reseller)
- گروه‌بندی دلخواه اکانت‌ها
- تعریف و اختصاص پلن‌های اشتراک
- تاریخچه‌ی اتصالات و تاریخچه‌ی تخصیص پلن برای هر اکانت
- مشاهده‌ی کاربران آنلاین لحظه‌ای + قطع دستی اتصال (CoA/Disconnect)
- مدیریت دستگاه‌های NAS (فقط Admin)
- لاگ کامل فعالیت‌ها (Audit Log)
- تم Dark و طراحی ریسپانسیو (موبایل‌فرندلی)
- قطع خودکار اکانت در صورت اتمام حجم یا انقضای پلن (از طریق Cron)
- لوگو و آیکون اختصاصی (شامل favicon و آیکون مناسب Add to Home Screen در آیفون)

---

## پیش‌نیاز

این پروژه فرض می‌کند که از قبل موارد زیر را نصب و راه‌اندازی کرده‌اید:
- Ubuntu 24.04
- FreeRADIUS 3.x با ماژول SQL متصل به MariaDB (دیتابیس `radius` با schema استاندارد رادیوس شامل جدول‌های `radcheck`, `radreply`, `radacct`, `radusergroup`, `nas`)
- Apache2 + PHP 8.x + php-mysql/php-pdo-mysql
- MariaDB/MySQL

اگر هنوز این مراحل را انجام نداده‌اید، باید قبل از این پروژه تکمیل شوند.

---

## مراحل نصب پنل

### ۱) کپی فایل‌ها روی سرور

این پوشه (`radius-panel`) را داخل مسیر وب‌سرور کپی کنید:

```bash
sudo cp -r radius-panel /var/www/html/
sudo chown -R www-data:www-data /var/www/html/radius-panel
```

### ۲) ساخت دیتابیس پنل

```bash
sudo mysql -u root -p < /var/www/html/radius-panel/database/panel_schema.sql
```

این دستور دیتابیس `radius_panel` و تمام جدول‌های لازم را می‌سازد.

### ۳) ساخت اولین کاربر ادمین

اول هش پسورد دلخواهتان را بسازید:

```bash
php -r 'echo password_hash("YourStrongPassword123", PASSWORD_BCRYPT) . PHP_EOL;'
```

خروجی (رشته‌ای شروع‌شونده با `$2y$10$...`) را کپی کنید، فایل زیر را باز کنید:

```bash
sudo nano /var/www/html/radius-panel/database/seed_admin.sql
```

و به‌جای `__PASTE_HASH_HERE__` همان هش را قرار دهید. سپس اجرا کنید:

```bash
sudo mysql -u root -p < /var/www/html/radius-panel/database/seed_admin.sql
```

### ۴) تنظیم اطلاعات اتصال دیتابیس

```bash
sudo nano /var/www/html/radius-panel/config.php
```

مقادیر `PANEL_DB_PASS` و `RADIUS_DB_PASS` را با پسورد واقعی کاربر MySQL خودتان (همان کاربری که هنگام نصب FreeRADIUS ساختید) جایگزین کنید. اگر `APP_BASE_URL` با مسیر نصب شما فرق دارد (مثلاً پروژه را در ریشه‌ی دومین گذاشته‌اید)، آن را هم اصلاح کنید.

### ۵) تنظیم Apache (Virtual Host) — اختیاری

اگر می‌خواهید پنل را روی یک دومین/ساب‌دومین مجزا اجرا کنید:

```bash
sudo nano /etc/apache2/sites-available/radius-panel.conf
```

```apache
<VirtualHost *:80>
    ServerName panel.example.com
    DocumentRoot /var/www/html/radius-panel
    <Directory /var/www/html/radius-panel>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/radius-panel-error.log
    CustomLog ${APACHE_LOG_DIR}/radius-panel-access.log combined
</VirtualHost>
```

```bash
sudo a2ensite radius-panel.conf
sudo a2enmod rewrite
sudo systemctl reload apache2
```

اگر به‌جای دومین مجزا، پنل را زیرپوشه‌ی `http://server-ip/radius-panel` اجرا می‌کنید، نیازی به این مرحله نیست؛ همان تنظیمات پیش‌فرض Apache کافی است (فقط مطمئن شوید `mod_rewrite` فعال است: `sudo a2enmod rewrite && sudo systemctl reload apache2`).

### ۶) راه‌اندازی Cron برای اعمال محدودیت حجم/زمان

```bash
sudo crontab -e
```

این خط را اضافه کنید (هر ۵ دقیقه اجرا می‌شود):

```
*/5 * * * * php /var/www/html/radius-panel/cron/check_usage.php >> /var/log/radius-panel-cron.log 2>&1
```

### ۷) ورود به پنل

آدرس پنل را در مرورگر باز کنید (مثلاً `http://server-ip/radius-panel/login.php`) و با کاربری/پسوردی که در مرحله‌ی ۳ ساختید وارد شوید.

---

## نکات مهم امنیتی قبل از استفاده‌ی Production

1. در `config.php`، خطوط `error_reporting` و `display_errors` را غیرفعال کنید.
2. حتماً HTTPS را برای پنل فعال کنید (مثلاً با Let's Encrypt / Certbot)، چون پسوردهای اکانت‌ها بدون رمزنگاری بین مرورگر و سرور منتقل می‌شوند اگر HTTP باشد.
3. پسورد ادمین پیش‌فرض را فوراً بعد از اولین ورود تغییر دهید (بخش پروفایل کاربری در نسخه‌های بعدی اضافه خواهد شد؛ فعلاً از طریق دیتابیس قابل تغییر است).
4. دسترسی به پوشه‌های `database/`, `includes/`, `cron/` از طریق فایل‌های `.htaccess` مسدود شده؛ مطمئن شوید `AllowOverride All` در تنظیمات Apache فعال است تا این فایل‌ها واقعاً اعمال شوند.

---

## ساختار پروژه

```
radius-panel/
├── config.php              تنظیمات دیتابیس و عمومی
├── login.php / logout.php  احراز هویت
├── index.php               داشبورد اصلی
├── includes/
│   ├── db.php               اتصال PDO به دو دیتابیس
│   ├── auth.php              مدیریت سشن و نقش‌ها
│   ├── functions.php         توابع کمکی عمومی
│   ├── account_helpers.php   منطق دسترسی Reseller/Admin
│   ├── radius_sync.php       سینک با radcheck/radusergroup/nas
│   ├── layout_header.php     هدر/سایدبار مشترک
│   └── layout_footer.php     فوتر مشترک
├── pages/
│   ├── accounts.php          مدیریت اکانت‌ها
│   ├── account_detail.php    جزئیات + تاریخچه‌ی یک اکانت
│   ├── groups.php            گروه‌بندی
│   ├── plans.php              پلن‌های اشتراک
│   ├── online.php             کاربران آنلاین + قطع دستی
│   ├── resellers.php          مدیریت ریسلرها (Admin)
│   ├── nas.php                 مدیریت NAS (Admin)
│   ├── activity_log.php       لاگ فعالیت (Admin)
│   └── reports.php             گزارش مصرف
├── cron/
│   └── check_usage.php        اسکریپت دوره‌ای اعمال محدودیت
├── assets/css/style.css       استایل تم Dark
├── assets/js/app.js            رفتارهای UI
└── database/
    ├── panel_schema.sql        ساخت دیتابیس و جدول‌ها
    └── seed_admin.sql          ساخت اولین ادمین
```

---

## محدودیت‌های شناخته‌شده‌ی این نسخه (برای توسعه‌ی بعدی)

- قطع دستی اتصال (CoA Disconnect-Request) فرض می‌کند NAS از پورت استاندارد 3799 و دستور `radclient` پشتیبانی می‌کند؛ روی برخی تجهیزات نیاز به تنظیم اضافه دارد.
- تاریخ‌ها به‌صورت میلادی نمایش داده می‌شوند (افزودن تاریخ شمسی نیازمند کتابخانه‌ی جداگانه است).
- صفحه‌ی تغییر پسورد شخصی کاربر پنل (Admin/Reseller) هنوز اضافه نشده؛ فعلاً باید از طریق صفحه‌ی «ریسلرها» (برای ادمین) یا دیتابیس انجام شود.
