# Radius HD

> پنل مدیریت سرویس‌های اینترنت مبتنی بر **FreeRADIUS**، نوشته‌شده با **PHP 8.x بدون فریم‌ورک** و PDO، با پشتیبانی کامل از فارسی و انگلیسی و مدل امنیتی مبتنی بر Ownership.

**نسخه مستندات:** 1.1 · **آخرین به‌روزرسانی:** مرداد ۱۴۰۵

Radius HD یک پنل تحت‌وب برای مدیریت کامل کاربران و سرویس‌های اینترنت در بستر FreeRADIUS است. هدف پروژه ارائه یک رابط گرافیکی ساده، امن و دوزبانه برای مدیریت اکانت‌ها، پلن‌ها، Resellerها، کاربران آنلاین و عملیات خودکارسازی از طریق REST API است.

---

## ✨ قابلیت‌ها

### 👤 مدیریت اکانت‌ها

- ساخت، ویرایش، حذف و فعال/غیرفعال‌کردن اکانت
- نام کاربری، رمز عبور، نام کامل، موبایل، گروه، پلن و یادداشت
- جستجو، فیلتر و صفحه‌بندی زنده با AJAX
- عملیات گروهی (Batch): تمدید و ریست ترافیک، اختصاص پلن، فعال/غیرفعال و حذف
- انتقال اکانت بین Resellerها/پنل
- کنترل سهمیه ساخت اکانت برای Reseller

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

دو نقش اصلی وجود دارد:

- **Admin:** دسترسی کامل به همه بخش‌ها
- **Reseller:** دسترسی فقط به اکانت‌ها، گروه‌ها و پلن‌های خودش

مدل امنیتی پروژه بر پایه **Ownership Isolation** است و این محدودیت در UI، منطق برنامه و API اعمال می‌شود.

قابلیت‌های Reseller:

| قابلیت | توضیح |
|---|---|
| `user_quota` | حداکثر تعداد اکانت قابل ساخت |
| `can_manage_plans` | اجازه ساخت/ویرایش پلن |
| `can_delete_accounts` | اجازه حذف اکانت |

### 🔐 Permission Groups

برای ادمین‌های فرعی امکان تعریف گروه‌های دسترسی ریز وجود دارد، از جمله:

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
- توزیع وضعیت اکانت‌ها
- نمودار رشد اکانت در ۷ روز اخیر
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
- `api_access_log`: ثبت خودکار هر درخواست API، موفق یا ناموفق، با `register_shutdown_function`

### 🔔 اعلان‌ها

سیستم Notifications برای هشدارهای مصرف و انقضا دارد، از جمله:

- رسیدن مصرف کاربر به درصد مشخصی از سقف
- نزدیک شدن تاریخ انقضای پلن

این هشدارها توسط Cron و `checkAndCreateWarnings()` ایجاد می‌شوند.

### 🌐 بین‌المللی‌سازی

- فارسی و انگلیسی
- RTL / LTR
- Dark / Light Theme
- سیستم i18n داخلی بدون کتابخانه خارجی
- تغییر زبان از طریق Session و API
- تغییر خودکار `dir="rtl|ltr"`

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

---

## 🏗️ معماری

پروژه از معماری سه‌لایه استفاده می‌کند:

```text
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

سایر جداول مهم شامل `account_groups`، `account_plan_history`، `nas_devices`، `activity_log`، `api_tokens`، `api_access_log`، `settings`، `hotspot_users`، `notifications`، Permission Groups و جداول Dynamic RADIUS Attributes هستند.

---

## 🔄 چرخه وضعیت اکانت

چهار وضعیت اصلی:

| وضعیت | معنا |
|---|---|
| `active` | فعال |
| `disabled` | غیرفعال دستی |
| `suspended` | معلق به دلیل اتمام حجم |
| `expired` | منقضی به دلیل پایان زمان پلن |

تابع `computeEffectiveStatus()` وضعیت مؤثر را به‌صورت لحظه‌ای بر اساس تاریخ انقضا و مصرف محاسبه می‌کند؛ بنابراین حتی قبل از اجرای Cron نیز وضعیت واقعی قابل تشخیص است.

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

1. مصرف اکانت‌ها را از `radacct` محاسبه می‌کند.
2. در صورت عبور از سقف حجم، اکانت را `suspended` و دسترسی را Reject می‌کند.
3. در صورت پایان زمان پلن، اکانت را `expired` و دسترسی را قطع می‌کند.
4. هشدارهای نزدیک‌شدن به سقف را ایجاد می‌کند.

---

## 🔌 REST API

Base URL:

```text
https://your-domain.com/api/rest.php
```

نسخه مستندات API: **v1.1**

تمام درخواست‌ها به یک Endpoint ارسال می‌شوند و عملیات با پارامتر `action` مشخص می‌شود.

### احراز هویت

توکن از پنل **Tokens API** ساخته می‌شود. Token فقط در زمان ساخت نمایش داده شده و مقدار ذخیره‌شده در دیتابیس با **SHA-256** Hash می‌شود.

روش‌های ارسال Token به ترتیب اولویت:

```text
GET query string
Authorization: Bearer <TOKEN>
JSON body
```

ورودی Endpointها از این منابع خوانده می‌شود:

```text
JSON body → POST form → GET query string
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

- `accounts_list`
- `account_get`
- `account_create`
- `account_update`
- `account_toggle`
- `account_delete`
- `account_renew`

`accounts_list` از جستجوی نام کاربری/نام کامل، فیلتر وضعیت و گروه و Pagination پشتیبانی می‌کند.

#### Plans

- `list_plans`
- `get_plan`
- `create_plan`
- `update_plan`
- `delete_plan`

Reseller پلن‌های خودش و پلن‌های Admin را مشاهده می‌کند و برای ساخت/ویرایش/حذف پلن نیازمند `plans_manage_can` است.

#### Groups

- `list_groups`
- `create_group`

Reseller فقط گروه‌های خودش را مشاهده می‌کند.

#### Reports / Statistics

- `online_users`
- `dashboard_stats`
- `traffic_report`
- `my_quota`

#### RADIUS Attributes

- `list_vendors`
- `list_attributes`
- `get_account_attrs`
- `save_account_attrs`

### HTTP Error Codes

| کد | معنا |
|---:|---|
| `400` | پارامتر ناقص یا نامعتبر |
| `401` | Token ارائه نشده |
| `403` | Token نامعتبر/غیرفعال یا عدم دسترسی |
| `404` | Action ناشناخته یا رکورد یافت نشد/عدم دسترسی |
| `409` | تداخل یا Username تکراری |
| `429` | سهمیه ساخت اکانت تمام شده |

برای جلوگیری از **Enumeration**، در مواردی که کاربر به رکورد دسترسی ندارد، API پاسخ `404` می‌دهد تا وجود یا عدم وجود رکورد افشا نشود.

### API Access Log

هر درخواست موفق یا ناموفق در `api_access_log` ثبت می‌شود و شامل Token owner، `panel_user_id`، `api_token_id`، Action، Method، HTTP Code، Success، User-Agent، IP و `response_time_ms` است.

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

> ⚠️ **هشدار Production:** مستندات پروژه اعلام می‌کند که Password دیتابیس در `config.php` هاردکد شده است. قبل از انتشار باید آن را تغییر دهید و `display_errors` را در Production غیرفعال کنید.

---

## 📁 ساختار پروژه

```text
HD Radius/
├── config.php
├── login.php
├── logout.php
├── index.php
│
├── includes/
│   ├── db.php
│   ├── auth.php
│   ├── functions.php
│   ├── account_helpers.php
│   ├── permissions.php
│   ├── radius_sync.php
│   ├── radius_attrs.php
│   ├── notification_helper.php
│   ├── settings_helper.php
│   ├── icons.php
│   ├── jdf.php
│   ├── lang.php
│   ├── lang/fa.php
│   ├── lang/en.php
│   ├── layout_header.php
│   └── layout_footer.php
│
├── pages/
├── api/
├── cron/
│   └── check_usage.php
├── assets/
│   ├── css/
│   ├── js/
│   └── img/
└── database/
    ├── panel_schema.sql
    └── migrations/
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

نصب نمونه پیش‌نیازها در Ubuntu:

```bash
sudo apt update
sudo apt install -y apache2 php php-mysql php-cli php-mbstring \
  mariadb-server freeradius freeradius-mysql freeradius-utils
```

---

## 🚀 نصب و استقرار

### 1. ساخت دیتابیس RADIUS

اگر دیتابیس استاندارد FreeRADIUS را ندارید:

```bash
sudo mysql -e "CREATE DATABASE radius;"
sudo mysql radius < /etc/freeradius/3.0/mods-config/sql/main/mysql/schema.sql
```

### 2. کپی پروژه

```bash
sudo cp -r "HD Radius" /var/www/html/radius-panel
sudo chown -R www-data:www-data /var/www/html/radius-panel
```

### 3. ساخت دیتابیس و کاربر پنل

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

### 4. Schema و Migrationها

ترتیب اجرای Migrationها مهم است. ابتدا `panel_schema.sql` و سپس Migrationها را به ترتیب نسخه اجرا کنید:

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

### 5. ساخت Admin

Hash رمز را تولید کنید:

```bash
php -r 'echo password_hash("YourStrongPassword123", PASSWORD_BCRYPT) . PHP_EOL;'
```

Hash را در `database/seed_admin.sql` به‌جای `__PASTE_HASH_HERE__` قرار دهید و اجرا کنید:

```bash
sudo mysql -u root -p radius_panel < seed_admin.sql
```

### 6. تنظیم `config.php`

```bash
sudo nano /var/www/html/radius-panel/config.php
```

مقادیر اتصال دیتابیس، به‌خصوص `PASS_DB_PANEL` و `PASS_DB_RADIUS` را با رمز واقعی جایگزین کنید.

در Production این تنظیمات را غیرفعال کنید:

```php
// error_reporting(E_ALL);
// ini_set('display_errors', '1');
```

### 7. Apache Virtual Host

نمونه:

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

سپس:

```bash
sudo a2ensite radius-panel.conf
sudo a2enmod rewrite
sudo systemctl reload apache2
```

### 8. Cron

```bash
sudo crontab -e
```

نمونه اجرای هر ۵ دقیقه:

```cron
*/5 * * * * php /var/www/html/radius-panel/cron/check_usage.php >> /var/log/radius-panel-cron.log 2>&1
```

### 9. ورود

پس از نصب، آدرس زیر را باز کنید:

```text
http://SERVER-IP/radius-panel/login.php
```

و با Admin ساخته‌شده وارد شوید.

---

## ⚙️ پیکربندی

### `config.php`

| ثابت | مقدار پیش‌فرض | توضیح |
|---|---|---|
| `PANEL_DB_HOST` | `localhost` | Host دیتابیس پنل |
| `PANEL_DB_NAME` | `radius_panel` | نام دیتابیس پنل |
| `PANEL_DB_USER` | `radius` | کاربر دیتابیس |
| `RADIUS_DB_NAME` | `radius` | نام دیتابیس RADIUS |
| `APP_NAME` | `Radius HD` | نام پنل |
| `APP_TIMEZONE` | `Asia/Tehran` | Timezone |
| `APP_BASE_URL` | خالی | هنگام نصب در Subdirectory تنظیم شود |

### تنظیمات داخل پنل

| کلید | مقدار پیش‌فرض | توضیح |
|---|---|---|
| `app_name` | Radius | نام پنل |
| `usage_check_interval_minutes` | `5` | بازه اجرای بررسی مصرف |
| `warn_usage_threshold_percent` | `85` | آستانه هشدار مصرف |
| `date_format` | `gregorian` | `jalali` یا `gregorian` |

---

## ⚠️ محدودیت‌های فعلی

- قطع دستی **CoA / Disconnect** به پشتیبانی NAS از پورت `3799` و وجود `radclient` وابسته است.
- پشتیبانی تاریخ شمسی در وضعیت فعلی فقط برای نام ماه‌هاست و تکمیل آن نیازمند کتابخانه است.
- به دلیل نیاز FreeRADIUS، Password در `radcheck` به‌صورت **Cleartext** ذخیره می‌شود؛ این موضوع برای PAP/CHAP موردنیاز معماری فعلی است.

---

## 🗺️ نقشه راه پیشنهادی

- احراز هویت دومرحله‌ای (2FA)
- کیف پول، فاکتور و درگاه پرداخت برای Resellerها
- Import / Export با CSV
- سلسله‌مراتب چندسطحی Reseller / Sub-Reseller
- Webhook برای رویدادهای API
- معماری Multi-Tenant با دیتابیس‌های مجزا

---

## 📚 مستندات مرتبط

- `PROJECT_DOCUMENTATION_FULL_FA.md` — مستندات کامل فنی و راهنمای نصب
- `api/README.md` — راهنمای API
- `api/SECURITY_AND_LOGGING.md` — امنیت و Logging API
- `BILINGUAL_GUIDE.md` — راهنمای i18n و دوزبانه‌سازی

---

## 📄 License

لایسنس پروژه مطابق وضعیت فعلی مخزن و سیاست صاحب پروژه تعیین می‌شود.
