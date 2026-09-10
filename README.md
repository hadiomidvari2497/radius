# HD Radius

![CI](https://github.com/hadiomidvari2497/radius/actions/workflows/ci.yml/badge.svg)
![PHP Version](https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green)

> پنل مدیریت سرویس‌های اینترنت مبتنی بر **FreeRADIUS**، نوشته‌شده با **PHP 8.x بدون فریم‌ورک** و PDO، با پشتیبانی کامل از فارسی و انگلیسی و مدل امنیتی مبتنی بر Ownership.

**نسخه:** 1.2 · **آخرین به‌روزرسانی:** شهریور ۱۴۰۵

---

## ✨ قابلیت‌ها

### 👤 مدیریت اکانت‌ها
- ساخت، ویرایش، حذف و فعال/غیرفعال‌کردن اکانت
- نام کاربری، رمز عبور، نام کامل، موبایل، گروه، پلن و یادداشت
- جستجو، فیلتر و صفحه‌بندی زنده با AJAX
- عملیات گروهی (Batch): تمدید و ریست ترافیک، اختصاص پلن، فعال/غیرفعال و حذف
- انتقال اکانت بین Resellerها/پنل
- کنترل سهمیه ساخت اکانت برای Reseller
- **ساخت دسته‌جمعی با دو حالت:**
  - **ورود لیست (CSV):** کپی/پیست لیست اکانت‌ها در فرمت `username,password,full_name,mobile,group_id,plan_id,note`
  - **تولید خودکار (پیش‌فرض):** تعریف الگوی نام کاربری (پیشوند + عدد خودکار با شروع و تعداد ارقام قابل تنظیم) و رمز عبور (نوع: ترکیبی/حروف/اعداد، طول قابل تنظیم) + پیش‌نمایش زنده

### 📦 پلن‌های اشتراک
- محدودیت جداگانه Upload و Download
- محدودیت ترکیبی مجموع Upload + Download
- پلن نامحدود
- مدت اعتبار بر اساس روز؛ `0` یعنی بدون محدودیت زمانی
- محدودیت تعداد اتصال همزمان با `Simultaneous-Use`
- تمدید پلن
- تغییر یا تخصیص پلن جدید
- ریست ترافیک بدون تغییر تاریخ انقضا
- لغو کامل پلن و حذف محدودیت‌های آن
- تاریخچه پلن‌های اختصاص‌یافته به اکانت

### 🧑‍💼 Admin / Reseller و Ownership
دو نقش اصلی:
- **Admin:** دسترسی کامل به همه بخش‌ها
- **Reseller:** دسترسی فقط به اکانت‌ها، گروه‌ها و پلن‌های خودش

مدل امنیتی پروژه بر پایه **Ownership Isolation** است:
- ادمین: بدون فیلتر، همه رکوردها را می‌بیند
- ریسلر: فقط رکوردهایی که `owner_id = user_id` خودش است

قابلیت‌های Reseller:
| قابلیت | توضیح |
|---|---|
| `user_quota` | حداکثر تعداد اکانت قابل ساخت |
| `can_manage_plans` | اجازه ساخت/ویرایش پلن |
| `can_delete_accounts` | اجازه حذف اکانت |

### 🔐 Permission Groups
برای ادمین‌های فرعی امکان تعریف گروه‌های دسترسی ریز وجود دارد:
- `accounts.view`, `create`, `edit`, `delete`, `disconnect`, `transfer`
- `groups.manage`
- `plans.view`, `plans.manage`
- `reports.view`
- `admins.manage`, `resellers.manage`, `nas.manage`
- `activity_log.view`
- `backup.import`, `backup.export`
- `settings.view`, `settings.manage`

گروه سیستمی **Admin Super** با شناسه `1` غیرقابل حذف است و همیشه تمام دسترسی‌ها را دارد.

### 📊 داشبورد و گزارش‌ها
- آمار کل اکانت‌ها
- کاربران آنلاین
- مجموع Upload / Download
- توزیع وضعیت اکانت‌ها (Donut chart)
- نمودار رشد اکانت در ۷ روز اخیر (Bar chart)
- فعالیت‌های اخیر
- برترین Resellerها برای Admin
- نمایش سهمیه و نوار پیشرفت برای Reseller
- هشدار اکانت‌های نزدیک به سقف حجم یا زمان
- گزارش مصرف روزانه Upload / Download
- پراستفاده‌ترین اکانت‌ها
- بازه‌های ۲۴ ساعت، ۷ روز، ۳۰ روز و ۹۰ روز

### 🟢 کاربران آنلاین و CoA
- نمایش کاربران متصل از `radacct`
- IP، NAS، زمان اتصال و مصرف Upload / Download
- قطع دستی اتصال با **Request-Disconnect / CoA** از طریق `radclient` روی UDP پورت `3799`

### 🖧 مدیریت NAS
فقط Admin می‌تواند NASها را مدیریت کند:
- نام نمایشی
- IP
- نوع دستگاه: MikroTik / Cisco / Other
- Secret
- وضعیت اتصال: متصل / قطع / نامشخص

### 🎛️ RADIUS Attributes داینامیک
Vendor و Attributeهای RADIUS را بدون تغییر کد تعریف کنید و به اکانت‌ها اختصاص دهید.

انواع داده پشتیبانی‌شده:
- `string`
- `integer`
- `ipaddr`
- `ipv6prefix`
- `octets`
- `date`

پس از ذخیره Attributeهای اکانت، رکوردهای `radreply` به‌صورت Sync به‌روزرسانی می‌شوند.

### 📝 Logging و Audit
دو لایه لاگ وجود دارد:
- `activity_log`: ثبت رویدادهای تجاری مانند ورود/خروج، ساخت/ویرایش/حذف اکانت، گروه، پلن، Reseller، NAS، انتقال و قطع اتصال
- `api_access_log`: ثبت خودکار هر درخواست API، موفق یا ناموفق، با `register_shutdown_function` (شامل Token owner، `panel_user_id`، `api_token_id`، Action، Method، HTTP Code، Success، User-Agent، IP و `response_time_ms`)

### 🔔 اعلان‌ها
سیستم Notifications برای هشدارهای مصرف و انقضا:
- رسیدن مصرف کاربر به درصد مشخصی از سقف
- نزدیک شدن تاریخ انقضای پلن
- این هشدارها توسط Cron و `checkAndCreateWarnings()` ایجاد می‌شوند

### 🌐 بین‌المللی‌سازی
- فارسی و انگلیسی
- RTL / LTR
- Dark / Light Theme
- سیستم i18n داخلی بدون کتابخانه خارجی
- تغییر زبان از طریق Session و API
- تغییر خودکار `dir="rtl|ltr"`
- زبان کاربر در `panel_users.lang_pref` ذخیره و در ورودهای بعدی حفظ می‌شود

### 💾 Backup و Self-Service
- Import / Export بکاپ با JSON
- بکاپ فقط اکانت یا بکاپ کامل
- پورتال Self-Service برای کاربر نهایی
- ورود با Username / Password
- مشاهده مصرف و وضعیت سرویس
- تغییر رمز عبور

### 🖥️ Server Status
نمایش:
- Uptime
- CPU
- RAM
- Disk
- آمار RADIUS

### ⏰ مانیتور Cron
- نمایش وضعیت آخرین اجرا (زمان، مدت، تعداد اکانت‌های پردازش‌شده)
- دکمه **اجرای دستی** cron در پس‌زمینه
- لاگ ۱۰۰ خط آخر با رنگ‌بندی (موفق/ناموفق/خطا)
- دانلود فایل لاگ

---

## 🏗️ معماری

پروژه از معماری سه‌لایه استفاده می‌کند:

```
┌──────────────────────────────────────────────┐
│ Presentation — لایه نمایش                    │
│ pages/*.php + assets/js + assets/css         │
└──────────────────────┬───────────────────────┘
                       │
┌──────────────────────▼───────────────────────┐
│ Business Logic — لایه منطق                  │
│ includes/*.php                               │
└──────────────────────┬───────────────────────┘
                       │ PDO / Prepared Statements
┌──────────────────────▼───────────────────────┐
│ Data — لایه داده                             │
│ radius_panel + radius                        │
└──────────────────────────────────────────────┘
```

### دو دیتابیس

| دیتابیس | کاربرد | جداول کلیدی |
|---|---|---|
| `radius_panel` | Metadata مدیریتی پنل | `panel_users`, `accounts`, `plans`, `account_groups`, `nas_devices`, `activity_log`, `notifications`, `settings`, `api_tokens`, `api_access_log`, `permission_groups`, `permission_group_items`, `radius_vendors`, `radius_attributes`, `account_radius_attrs` |
| `radius` | دیتابیس استاندارد FreeRADIUS | `radcheck`, `radreply`, `radacct`, `radusergroup`, `nas` |

هنگام ساخت یا ویرایش اکانت، Metadata در `radius_panel` ذخیره شده و اطلاعات لازم برای احراز هویت، انقضا، وضعیت، محدودیت اتصال و Attributeها در دیتابیس `radius` توسط `includes/radius_sync.php` به‌روزرسانی می‌شود.

---

## 🗃️ مدل داده

### `panel_users`
شامل Username، BCrypt password hash، نام/ایمیل، نقش، والد Reseller، سهمیه اکانت، مجوز مدیریت پلن، مجوز حذف اکانت، Permission Group، Theme، زبان و وضعیت فعال/محافظت‌شده است.

### `accounts`
اطلاعات اصلی اکانت شامل:
- `username`
- `owner_id`
- `group_id`
- `plan_id`
- `full_name`
- `mobile`
- `note`
- `status`
- `plan_assigned_at`
- `plan_expires_at`
- `used_upload_mb`
- `used_download_mb`

### `plans`
شامل Owner، نام/توضیح، مدت، محدودیت Upload/Download/Total، نوع محدودیت، Simultaneous Use و وضعیت فعال است.

سایر جداول مهم: `account_groups`، `account_plan_history`، `nas_devices`، `activity_log`، `api_tokens`، `api_access_log`، `settings`، `hotspot_users`، `notifications`، Permission Groups و جداول Dynamic RADIUS Attributes.

---

## 🔄 چرخه وضعیت اکانت

چهار وضعیت اصلی:

| وضعیت | معنا |
|---|---|
| `active` | فعال |
| `disabled` | غیرفعال دستی |
| `suspended` | معلق به دلیل اتمام حجم |
| `expired` | منقضی به دلیل پایان زمان پلن |

تابع `computeEffectiveStatus()` وضعیت مؤثر را به‌صورت لحظه‌ای بر اساس تاریخ انقضا و مصرف محاسبه می‌کند.

### Sync با FreeRADIUS
`includes/radius_sync.php` موارد زیر را مدیریت می‌کند:
- `Cleartext-Password` برای رمز عبور
- `Expiration` برای تاریخ انقضا
- `Auth-Type := Reject` برای غیرفعال‌سازی
- `Simultaneous-Use` برای محدودیت اتصال همزمان
- Dynamic RADIUS Attributes در `radreply`

با حذف اکانت، رکوردهای مربوط به آن از `radcheck`، `radreply` و `radusergroup` حذف می‌شوند.

### Cron
`cron/check_usage.php` به‌صورت پیش‌فرض هر **۵ دقیقه** اجرا می‌شود و:
1. مصرف اکانت‌ها را از `radacct` محاسبه می‌کند (با در نظر گرفتن `plan_assigned_at` به عنوان `sinceDate` برای ریست درست ترافیک در تمدید).
2. در صورت عبور از سقف حجم، اکانت را `suspended` و دسترسی را Reject می‌کند.
3. در صورت پایان زمان پلن، اکانت را `expired` و دسترسی را قطع می‌کند.
4. هشدارهای نزدیک‌شدن به سقف را ایجاد می‌کند.

---

## 🔌 REST API

**Base URL:**
```
https://your-domain.com/api/rest.php
```

**نسخه مستندات API:** v1.1

تمام درخواست‌ها به یک Endpoint ارسال می‌شوند و عملیات با پارامتر `action` مشخص می‌شود.

### احراز هویت
توکن از پنل **Tokens API** ساخته می‌شود. Token فقط در زمان ساخت نمایش داده شده و مقدار ذخیره‌شده در دیتابیس با **SHA-256** Hash می‌شود.

روش‌های ارسال Token (به ترتیب اولویت):
```
GET query string
Authorization: Bearer <TOKEN>
JSON body
```

### قالب پاسخ
موفقیت:
```json
{"success": true, "data": {}}
```
خطا:
```json
{"success": false, "error": "..."}
```

### Endpointهای اصلی

#### Accounts
- `accounts_list` — لیست با جستجو، فیلتر و pagination
- `account_get` — جزئیات یک اکانت
- `account_create` — ساخت اکانت جدید
- `account_update` — ویرایش اکانت
- `account_toggle` — فعال/غیرفعال
- `account_delete` — حذف اکانت
- `account_renew` — تمدید اکانت با پلن جدید

#### Plans
- `list_plans` — لیست پلن‌ها
- `get_plan` — جزئیات پلن
- `create_plan` — ساخت پلن (نیاز به permission)

#### Groups
- `list_groups` — لیست گروه‌ها
- `create_group` — ساخت گروه

#### Reports / Statistics
- `online_users` — کاربران آنلاین
- `dashboard_stats` — آمار کلی
- `traffic_report` — مصرف ترافیک کاربر
- `my_quota` — سهمیه کاربر جاری

#### RADIUS Attributes
- `list_vendors`
- `list_attributes`
- `get_account_attrs`
- `save_account_attrs`

### کدهای خطای HTTP
| کد | معنا |
|---:|---|
| `400` | پارامتر ناقص یا نامعتبر |
| `401` | Token ارائه نشده |
| `403` | Token نامعتبر/غیرفعال یا عدم دسترسی |
| `404` | Action ناشناخته یا رکورد یافت نشد/عدم دسترسی |
| `409` | تداخل یا Username تکراری |
| `429` | سهمیه ساخت اکانت تمام شده |

برای جلوگیری از **Enumeration**، در مواردی که کاربر به رکورد دسترسی ندارد، API پاسخ `404` می‌دهد.

---

## 🔒 امنیت

| تهدید | راهکار |
|---|---|
| SQL Injection | PDO Prepared Statements در کل پروژه |
| XSS | `e()` / `__e()` و `htmlspecialchars()` |
| CSRF | Tokenهای CSRF و `verifyCsrf()` |
| Password | `password_hash()` با BCrypt |
| Session Hijacking | Cookieهای `HttpOnly` و `SameSite=Lax` |
| دسترسی غیرمجاز | Ownership + RBAC در همه لایه‌ها |
| سوءاستفاده API | SHA-256 Token + Ownership + Access Log |

> ⚠️ **هشدار Production:** رمز دیتابیس در `config.php` هاردکد شده است. قبل از انتشار باید آن را تغییر دهید و `display_errors` را در Production غیرفعال کنید. پیشنهاد: از فایل `.env` استفاده کنید.

---

## 📁 ساختار پروژه

```
HD Radius/
├── config.php
├── login.php
├── logout.php
├── index.php
│
├── includes/
│   ├── db.php                   # اتصال PDO به دو دیتابیس
│   ├── auth.php                 # سشن، isAdmin/isReseller، currentUser، logActivity
│   ├── functions.php            # CSRF، formatMB، formatDate، calculateUsage، ...
│   ├── account_helpers.php      # مالکیت، سهمیه، canManagePlans/canDeleteAccounts
│   ├── permissions.php          # سیستم گروه‌های دسترسی
│   ├── radius_sync.php          # سینک با radcheck/radreply/radusergroup
│   ├── radius_attrs.php         # مدیریت RADIUS Vendors/Attributes داینامیک
│   ├── notification_helper.php  # اعلان‌ها + هشدارهای خودکار
│   ├── settings_helper.php      # خواندن/نوشتن جدول settings
│   ├── icons.php                # آیکون‌های SVG
│   ├── jdf.php                  # نام ماه‌های شمسی
│   ├── lang.php                 # هسته i18n (__(), langDir(), ...)
│   ├── lang/fa.php + en.php     # فایل‌های زبان
│   ├── layout_header.php        # هدر/سایدبار مشترک
│   └── layout_footer.php        # فوتر مشترک
│
├── pages/                       # ۲۲+ صفحه
│   ├── accounts.php             # لیست اکانت‌ها (AJAX، Batch actions)
│   ├── bulk_create.php          # ساخت دسته‌جمعی (CSV + Generator)
│   ├── create_account.php       # ساخت اکانت تک
│   ├── renew_plan.php           # تمدید/تغییر پلن
│   ├── cron_monitor.php         # مانیتور Cron
│   └── ...
│
├── api/
│   ├── rest.php                 # REST API endpoint واحد
│   ├── api_helpers.php          # توابع کمکی API مستقل
│   ├── accounts_list.php        # AJAX endpoint برای لیست اکانت‌ها
│   ├── cron_trigger.php         # اجرای دستی Cron
│   ├── dashboard_charts.php     # داده نمودار داشبورد
│   └── set_lang.php             # تغییر زبان
│
├── cron/
│   └── check_usage.php          # وظیفه خودکار (هر ۵ دقیقه)
│
├── assets/
│   ├── css/
│   │   ├── style.css            # تم اصلی Glassmorphism (Dark)
│   │   └── light-theme.css      # تم روشن
│   ├── js/
│   │   └── app.js               # JS اصلی (بدون jQuery)
│   └── img/
│
└── database/
    ├── panel_schema.sql         # Schema اولیه
    └── migrations/
        ├── migration_v3.sql
        ├── migration_theme_pref.sql
        ├── migration_permission_groups.sql
        ├── migration_phase1_attributes.sql
        ├── migration_transfer_permission.sql
        ├── migration_backup_permissions.sql
        ├── migration_lang_pref.sql
        └── migration_api_access_log.sql
```

---

## 🛠️ پشته فنی و پیش‌نیازها

- Ubuntu **22.04 / 24.04**
- **PHP 8.x** بدون Framework
- **MariaDB / MySQL**
- **Apache2** + `mod_rewrite`
- **FreeRADIUS 3.x** + SQL module
- FreeRADIUS standard schema شامل `nas`, `radusergroup`, `radacct`, `radreply`, `radcheck`
- PHP extensions: `php-pdo-mysql`, `php-mysql`, `php-cli`, `php-mbstring`
- `freeradius-utils` / `radclient` برای CoA

نصب پیش‌نیازها در Ubuntu:
```bash
sudo apt update
sudo apt install -y apache2 php php-mysql php-cli php-mbstring \
  mariadb-server freeradius freeradius-mysql freeradius-utils
```

---

## 🚀 نصب و استقرار

### ۱. ساخت دیتابیس RADIUS
```bash
sudo mysql -e "CREATE DATABASE radius;"
sudo mysql radius < /etc/freeradius/3.0/mods-config/sql/main/mysql/schema.sql
```

### ۲. کپی پروژه
```bash
sudo cp -r "HD Radius" /var/www/html/radius-panel
sudo chown -R www-data:www-data /var/www/html/radius-panel
```

### ۳. ساخت دیتابیس و کاربر پنل
```bash
sudo mysql -u root -p <<'SQL'
CREATE DATABASE IF NOT EXISTS radius_panel
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'radius'@'localhost'
  IDENTIFIED BY 'YOUR_STRONG_PASS';
GRANT ALL PRIVILEGES ON radius_panel.* TO 'radius'@'localhost';
GRANT ALL PRIVILEGES ON radius.* TO 'radius'@'localhost';
FLUSH PRIVILEGES;
SQL
```

### ۴. Schema و Migrationها (ترتیب مهم است)
```bash
cd /var/www/html/radius-panel/database
sudo mysql -u root -p radius_panel < panel_schema.sql
sudo mysql -u root -p radius_panel < migration_v3.sql
sudo mysql -u root -p radius_panel < migration_theme_pref.sql
sudo mysql -u root -p radius_panel < migration_permission_groups.sql
sudo mysql -u root -p radius_panel < migration_phase1_attributes.sql
sudo mysql -u root -p radius_panel < migration_transfer_permission.sql
sudo mysql -u root -p radius_panel < migration_backup_permissions.sql
sudo mysql -u root -p radius_panel < migration_lang_pref.sql
sudo mysql -u root -p radius_panel < migration_api_access_log.sql
```

### ۵. ساخت Admin
```bash
php -r 'echo password_hash("YourStrongPassword123", PASSWORD_BCRYPT) . PHP_EOL;'
```
Hash را در `database/seed_admin.sql` به‌جای `__PASTE_HASH_HERE__` قرار دهید و اجرا کنید:
```bash
sudo mysql -u root -p radius_panel < seed_admin.sql
```

### ۶. تنظیم `config.php`
```bash
sudo nano /var/www/html/radius-panel/config.php
```
مقادیر اتصال دیتابیس، به‌خصوص `PASS_DB_PANEL` و `PASS_DB_RADIUS` را با رمز واقعی جایگزین کنید.

در Production:
```php
// error_reporting(E_ALL);
// ini_set('display_errors', '1');
```

### ۷. Apache Virtual Host
```apache
<VirtualHost *:80>
    ServerName panel.example.com
    DocumentRoot /var/www/html/radius-panel

    <Directory /var/www/html/radius-panel>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```
```bash
sudo a2ensite radius-panel.conf
sudo a2enmod rewrite
sudo systemctl reload apache2
```

### ۸. Cron
```bash
sudo crontab -e
```
نمونه اجرای هر ۵ دقیقه:
```cron
*/5 * * * * php /var/www/html/radius-panel/cron/check_usage.php >> /var/log/radius-panel-cron.log 2>&1
```
اطمینان حاصل کنید فایل لاگ قابل نوشتن توسط `www-data` است:
```bash
sudo touch /var/log/radius-panel-cron.log
sudo chown www-data:www-data /var/log/radius-panel-cron.log
```

### ۹. ورود
```
http://SERVER-IP/radius-panel/login.php
```

---

## ⚙️ پیکربندی

### `config.php`
| ثابت | پیش‌فرض | توضیح |
|---|---|---|
| `PANEL_DB_HOST` | `localhost` | Host دیتابیس پنل |
| `PANEL_DB_NAME` | `radius_panel` | نام دیتابیس پنل |
| `PANEL_DB_USER` | `radius` | کاربر دیتابیس |
| `RADIUS_DB_NAME` | `radius` | نام دیتابیس RADIUS |
| `APP_NAME` | `Radius HD` | نام پنل |
| `APP_TIMEZONE` | `Asia/Tehran` | Timezone |
| `APP_BASE_URL` | خالی | هنگام نصب در Subdirectory تنظیم شود |

### تنظیمات داخل پنل (منوی تنظیمات)
| کلید | پیش‌فرض | توضیح |
|---|---|---|
| `app_name` | Radius | نام پنل |
| `usage_check_interval_minutes` | `5` | بازه اجرای بررسی مصرف |
| `warn_usage_threshold_percent` | `85` | آستانه هشدار مصرف |
| `date_format` | `gregorian` | `jalali` یا `gregorian` |

---

## ⚠️ محدودیت‌های فعلی
- قطع دستی **CoA / Disconnect** به پشتیبانی NAS از پورت `3799` و وجود `radclient` وابسته است.
- پشتیبانی تاریخ شمسی در وضعیت فعلی فقط برای نام ماه‌هاست.
- به دلیل نیاز FreeRADIUS، Password در `radcheck` به‌صورت **Cleartext** ذخیره می‌شود (موردنیاز PAP/CHAP).

---

## 🗺️ نقشه راه پیشنهادی
- احراز هویت دومرحله‌ای (2FA)
- کیف پول، فاکتور و درگاه پرداخت برای Resellerها
- Import / Export با CSV
- سلسله‌مراتب چندسطحی Reseller / Sub-Reseller
- Webhook برای رویدادهای API
- معماری Multi-Tenant با دیتابیس‌های مجزا

---

## 🔧 CI/CD Pipeline

پروژه شامل یک pipeline کامل GitHub Actions (`.github/workflows/ci.yml`) است:

### Jobها:
| Job | توضیح |
|---|---|
| **lint** | PHP Syntax Check، بررسی short tags، جستجوی debug statements |
| **code-style** | PHP-CS-Fixer (PSR-12 + custom rules) |
| **static-analysis** | PHPStan Level 5 |
| **security** | Security Checker (composer)، بررسی hardcoded secrets، SQL injection، XSS |
| **validate-config** | اعتبارسنجی JSON، config.php، وجود .env.example |
| **database** | اجرای schema و migrations روی MySQL 8.0 |
| **test** | اجرای PHPUnit (اگر وجود داشته باشد) |
| **build** | ساخت artifact ZIP برای deploy (فقط روی main/master) |

### اجرا کردن لوکال:
```bash
# PHP Syntax Check
find . -name "*.php" -not -path "./vendor/*" | xargs -n1 php -l

# Code Style
php-cs-fixer fix --dry-run --diff

# Static Analysis
phpstan analyse --level=5

# Security
composer global require sensiolabs/security-checker
php ~/.composer/vendor/bin/security-checker security:check composer.lock
```

---

## 📄 License
لایسنس پروژه مطابق وضعیت فعلی مخزن و سیاست صاحب پروژه تعیین می‌شود.

---

**مخزن:** https://github.com/hadiomidvari2497/radius  
**شاخه توسعه:** `session/agent_ca92c64d-b9ed-465b-b81c-0138192c211c`