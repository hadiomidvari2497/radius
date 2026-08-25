# HD Radius

> پنل مدیریت حرفه‌ای سرویس‌های اینترنت مبتنی بر **FreeRADIUS** با PHP 8.x و PDO؛ دوزبانه، ریسپانسیو و مناسب مدیریت کاربران، پلن‌ها، ریسلرها، NAS و مصرف اینترنت.

**نسخه مستندات:** 1.1 · **آخرین به‌روزرسانی مستندات:** مرداد ۱۴۰۵

HD Radius یک پنل تحت‌وب برای مدیریت کاربران و سرویس‌های اینترنت در بستر FreeRADIUS است. پروژه با **PHP 8.x بدون فریم‌ورک**، **MariaDB/MySQL** و **Apache2** ساخته شده و رابط کاربری فارسی/انگلیسی، مدل دسترسی مبتنی بر مالکیت، REST API و مدیریت داینامیک RADIUS Attributes را ارائه می‌کند.

## ✨ قابلیت‌ها

- 👤 مدیریت کامل اکانت‌های RADIUS
  - ساخت، ویرایش، حذف، فعال/غیرفعال و انتقال اکانت
  - اطلاعات کامل کاربر شامل نام، موبایل و یادداشت
  - جستجو، فیلتر و صفحه‌بندی زنده با AJAX
- 📦 مدیریت پلن‌های اشتراک
  - محدودیت آپلود و دانلود به‌صورت جداگانه
  - محدودیت ترکیبی مجموع ترافیک
  - پلن نامحدود
  - مدت اعتبار بر حسب روز
  - محدودیت تعداد اتصال هم‌زمان
  - تمدید، تغییر پلن، ریست ترافیک و لغو پلن
- 🧑‍💼 سیستم **Admin / Reseller**
  - سهمیه تعداد اکانت برای هر Reseller
  - امکان مدیریت پلن و حذف اکانت بر اساس دسترسی
  - ایزوله‌سازی اطلاعات بر اساس `owner_id`
  - امکان تعریف گروه‌های دسترسی ریز برای ادمین‌ها
- 📊 داشبورد و گزارش‌های مدیریتی
  - آمار اکانت‌ها و کاربران آنلاین
  - مصرف آپلود/دانلود
  - نمودار رشد اکانت‌ها
  - گزارش مصرف ۲۴ ساعت، ۷ روز، ۳۰ روز و ۹۰ روز
  - پراستفاده‌ترین اکانت‌ها و توزیع وضعیت‌ها
- 🟢 مشاهده کاربران آنلاین
  - نمایش IP، NAS، زمان اتصال و مصرف
  - قطع اتصال با **CoA / Disconnect-Request** روی پورت 3799
- 🖧 مدیریت NAS توسط Admin
  - نام، IP، نوع، Secret و وضعیت دستگاه
- 🎛️ **RADIUS Attributes داینامیک**
  - تعریف Vendor و Attribute بدون تغییر کد
  - پشتیبانی از انواع `string`, `integer`, `ipaddr`, `ipv6prefix`, `octets`, `date`
  - اختصاص Attribute به هر اکانت و Sync خودکار با `radreply`
- 📝 Audit Log کامل
  - ورود/خروج، ساخت/ویرایش/حذف، تغییر پلن، انتقال، قطع اتصال و عملیات مدیریتی
- 🔔 اعلان و هشدار مصرف
  - هشدار نزدیک شدن به سقف حجم یا زمان
- 🌐 رابط کاربری دوزبانه
  - فارسی و انگلیسی
  - پشتیبانی از RTL/LTR
  - Dark / Light Theme
  - طراحی ریسپانسیو و Mobile-friendly
- 🔐 امنیت
  - Session regeneration پس از ورود
  - محدودسازی تلاش‌های ورود
  - CSRF protection
  - Prepared Statements با PDO
  - کنترل مالکیت در UI و API
  - نگهداری Hash توکن‌های API به‌صورت SHA-256
- 🔌 REST API
  - مدیریت اکانت‌ها، پلن‌ها، گروه‌ها، گزارش‌ها و RADIUS Attributes
  - احراز هویت با API Token
  - ثبت لاگ دسترسی API
- 💾 Backup / Restore
  - Export / Import به‌صورت JSON
  - بکاپ اکانت یا بکاپ کامل
- 👨‍💻 Self-Service Portal
  - ورود کاربر نهایی با Username/Password
  - مشاهده مصرف و وضعیت سرویس
  - تغییر رمز عبور
- 🖥️ وضعیت سرور
  - آپتایم، CPU، RAM، Disk و آمار RADIUS
- ⏱️ اعمال خودکار محدودیت‌ها با Cron
  - محاسبه مصرف از `radacct`
  - تعلیق خودکار پس از اتمام حجم
  - انقضای خودکار پس از پایان زمان
  - قطع دسترسی در RADIUS
  - ایجاد هشدارهای مصرف

---

## 🏗️ معماری

پروژه از معماری سه‌لایه استفاده می‌کند:

```text
┌──────────────────────────────────────────────┐
│ Presentation                                 │
│ pages/*.php + assets/js + assets/css         │
└──────────────────────┬───────────────────────┘
                       │
┌──────────────────────▼───────────────────────┐
│ Business Logic                               │
│ includes/*.php                               │
└──────────────────────┬───────────────────────┘
                       │ PDO / Prepared Queries
┌──────────────────────▼───────────────────────┐
│ Data                                         │
│ radius_panel + radius                        │
└──────────────────────────────────────────────┘
```

### دو دیتابیس

| دیتابیس | کاربرد |
|---|---|
| `radius_panel` | کاربران پنل، اکانت‌ها، پلن‌ها، گروه‌ها، NAS، لاگ‌ها، API، اعلان‌ها، تنظیمات و Metadata |
| `radius` | دیتابیس استاندارد FreeRADIUS شامل `radcheck`, `radreply`, `radacct`, `radusergroup`, `nas` |

هنگام ساخت یا ویرایش اکانت، اطلاعات مدیریتی در `radius_panel` ذخیره شده و اطلاعات لازم برای احراز هویت و محدودیت‌ها در دیتابیس `radius` Sync می‌شود.

---

## 🔒 مدل دسترسی و مالکیت

اصل امنیتی پروژه **Ownership Isolation** است:

- **Admin:** دسترسی کامل به اطلاعات و امکانات مجاز سیستم.
- **Reseller:** فقط اطلاعاتی را می‌بیند و مدیریت می‌کند که `owner_id` آن متعلق به خودش باشد.
- این محدودیت در رابط کاربری، منطق برنامه و REST API اعمال می‌شود.

قابلیت‌های اختصاصی Reseller:

| قابلیت | توضیح |
|---|---|
| `user_quota` | حداکثر تعداد اکانت قابل ساخت |
| `can_manage_plans` | اجازه ساخت/ویرایش پلن |
| `can_delete_accounts` | اجازه حذف اکانت |

سیستم Permission Group نیز برای تعریف دسترسی‌های ریز مانند `accounts.view`, `accounts.edit`, `plans.manage`, `reports.view`, `backup.export` و ... وجود دارد.

---

## 🔄 چرخه وضعیت اکانت

اکانت‌ها چهار وضعیت اصلی دارند:

- `active` — فعال
- `disabled` — غیرفعال دستی
- `suspended` — معلق به دلیل اتمام حجم
- `expired` — منقضی به دلیل پایان زمان

وضعیت مؤثر اکانت حتی قبل از اجرای Cron نیز می‌تواند به‌صورت لحظه‌ای از روی تاریخ انقضا و مصرف محاسبه شود.

### Sync با FreeRADIUS

ماژول `includes/radius_sync.php` موارد زیر را مدیریت می‌کند:

- `Cleartext-Password` برای رمز عبور
- `Expiration` برای تاریخ انقضا
- `Auth-Type := Reject` برای غیرفعال‌سازی
- `Simultaneous-Use` برای محدودیت اتصال هم‌زمان
- RADIUS Attributes داینامیک در `radreply`

با حذف اکانت، رکوردهای مربوط به آن از `radcheck`، `radreply` و `radusergroup` حذف می‌شوند.

---

## 📁 ساختار پروژه

```text
HD Radius/
├── config.php
├── login.php / logout.php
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
│   ├── lang/fa.php + en.php
│   ├── layout_header.php
│   └── layout_footer.php
│
├── pages/                 # صفحات مدیریتی و عملیاتی
├── api/                   # REST + AJAX endpoints
├── cron/
│   └── check_usage.php
├── assets/
│   ├── css/
│   ├── js/
│   ├── img/
│   └── vendor/
└── database/
    ├── panel_schema.sql
    ├── seed_admin.sql
    └── migrations/
```

---

## 🛠️ پیش‌نیازها

برای اجرای پروژه، زیرساخت زیر مورد انتظار است:

- **Ubuntu 24.04**
- **FreeRADIUS 3.x** با ماژول SQL
- **MariaDB / MySQL**
- دیتابیس `radius` با Schema استاندارد FreeRADIUS
- **Apache2** با `mod_rewrite`
- **PHP 8.x**
- افزونه‌های PHP برای MySQL/PDO مانند `php-mysql` و `php-pdo-mysql`
- دسترسی به `radclient` برای قابلیت Disconnect/CoA

---

## 🚀 نصب و راه‌اندازی

### 1. کپی پروژه روی وب‌سرور

```bash
sudo cp -r radius-panel /var/www/html/
sudo chown -R www-data:www-data /var/www/html/radius-panel
```

### 2. ساخت دیتابیس پنل

```bash
sudo mysql -u root -p < /var/www/html/radius-panel/database/panel_schema.sql
```

این دستور دیتابیس `radius_panel` و جداول مورد نیاز را ایجاد می‌کند.

### 3. ساخت اولین Admin

ابتدا Hash رمز عبور را بسازید:

```bash
php -r 'echo password_hash("YourStrongPassword123", PASSWORD_BCRYPT) . PHP_EOL;'
```

Hash تولیدشده را داخل `database/seed_admin.sql` به‌جای `__PASTE_HASH_HERE__` قرار دهید و سپس اجرا کنید:

```bash
sudo mysql -u root -p < /var/www/html/radius-panel/database/seed_admin.sql
```

### 4. تنظیم دیتابیس‌ها

فایل زیر را ویرایش کنید:

```bash
sudo nano /var/www/html/radius-panel/config.php
```

مقادیر اتصال `radius_panel` و `radius`، همچنین `APP_BASE_URL` را متناسب با سرور خود تنظیم کنید.

### 5. تنظیم Apache

برای اجرای پنل روی Subdomain می‌توانید Virtual Host تعریف کنید:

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

سپس:

```bash
sudo a2ensite radius-panel.conf
sudo a2enmod rewrite
sudo systemctl reload apache2
```

اگر پروژه زیر یک Subdirectory مانند `/radius-panel` اجرا می‌شود، کافی است `mod_rewrite` فعال باشد.

### 6. فعال‌سازی Cron

```bash
sudo crontab -e
```

نمونه اجرای هر ۵ دقیقه:

```cron
*/5 * * * * php /var/www/html/radius-panel/cron/check_usage.php >> /var/log/radius-panel-cron.log 2>&1
```

بازه Cron و آستانه هشدار مصرف نیز از تنظیمات پنل قابل مدیریت هستند.

### 7. ورود

پس از نصب، پنل را در آدرس نصب‌شده باز کنید و با Admin ایجادشده وارد شوید.

---

## 🔌 REST API

API پروژه از یک endpoint اصلی استفاده می‌کند:

```text
/api/rest.php
```

احراز هویت با API Token انجام می‌شود و Token خام فقط هنگام ساخت نمایش داده می‌شود؛ مقدار ذخیره‌شده در دیتابیس به‌صورت SHA-256 نگهداری می‌شود.

دسته‌های اصلی API شامل:

- Accounts
- Plans
- Groups
- Reports / Statistics
- RADIUS Attributes

همچنین تمام درخواست‌های API در `api_access_log` ثبت می‌شوند و مدل Ownership برای Resellerها در API نیز رعایت می‌شود.

برای مرجع کامل endpointها و نمونه درخواست‌ها، فایل زیر را ببینید:

`api/API_REFERENCE_FULL_FA.md`

---

## 🛡️ نکات امنیتی Production

قبل از استفاده عملیاتی:

1. `display_errors` و تنظیمات Debug را در محیط Production غیرفعال کنید.
2. پنل را حتماً پشت **HTTPS** اجرا کنید.
3. رمز Admin را پس از نصب تغییر دهید.
4. مطمئن شوید `.htaccess`های مسیرهای حساس مانند `database/`, `includes/` و `cron/` توسط Apache اعمال می‌شوند.
5. دسترسی فایل‌های تنظیمات و Secretهای NAS را محدود کنید.
6. برای API Tokenها و Secretهای NAS از مقادیر قوی و غیرقابل حدس استفاده کنید.
7. دسترسی CoA/Disconnect روی NAS و پورت UDP `3799` را فقط برای سرور مجاز کنید.

---

## ⚠️ نکات و محدودیت‌ها

- قابلیت Disconnect/CoA به پشتیبانی NAS و تنظیم صحیح `radclient` روی پورت 3799 وابسته است.
- وضعیت مصرف به داده‌های `radacct` وابسته است و Cron مسئول به‌روزرسانی و اعمال محدودیت‌های خودکار است.
- پشتیبانی از تاریخ شمسی در پروژه وجود دارد و از `jdf.php` برای بخش‌های مربوط به نمایش/فرمت تاریخ استفاده می‌شود.
- برای محیط Production باید HTTPS، دسترسی‌های فایل، Secretهای NAS و تنظیمات Debug به‌درستی پیکربندی شوند.

---

## 📚 مستندات

- **مستندات کامل فنی و راهنمای نصب:** `PROJECT_DOCUMENTATION_FULL_FA.md`
- **مرجع کامل REST API:** `api/API_REFERENCE_FULL_FA.md`
- **راهنمای امنیت و Logging API:** `api/SECURITY_AND_LOGGING.md`
- **راهنمای دوزبانه‌سازی:** `BILINGUAL_GUIDE.md`

---

## 📌 وضعیت پروژه

HD Radius یک پنل مدیریتی FreeRADIUS با تمرکز بر مدیریت متمرکز کاربران، محدودیت مصرف، پلن‌ها، Resellerها، NAS، API و کنترل دسترسی است و مستندات کامل پروژه در `PROJECT_DOCUMENTATION_FULL_FA.md` نگهداری می‌شود.

---

## 📄 License

لایسنس پروژه مطابق وضعیت فعلی مخزن و سیاست صاحب پروژه تعیین می‌شود.
