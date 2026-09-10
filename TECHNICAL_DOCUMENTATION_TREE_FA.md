# مستندات فنی کامل پروژه HD Radius

> **مخزن:** https://github.com/hadiomidvari2497/radius
> **نسخه فعلی:** 1.2 · **آخرین به‌روزرسانی:** شهریور ۱۴۰۵
> این سند بر اساس بررسی مستقیم کد منبع پروژه (کلون‌شده از مخزن گیت‌هاب) و فایل `README.md` تهیه شده و شامل ارجاع به فایل و شماره خط توابع کلیدی است.

---

## فهرست مطالب

1. [معرفی کلی](#۱-معرفی-کلی)
2. [معماری سه‌لایه](#۲-معماری-سه‌لایه)
3. [ساختار درختی کامل پروژه](#۳-ساختار-درختی-کامل-پروژه)
4. [توضیح فایل‌به‌فایل لایه `includes/`](#۴-توضیح-فایل‌به‌فایل-لایه-includes)
5. [لایه `pages/` — صفحات پنل](#۵-لایه-pages--صفحات-پنل)
6. [لایه `api/` — REST API و AJAX](#۶-لایه-api--rest-api-و-ajax)
7. [مدل داده و دو دیتابیس](#۷-مدل-داده-و-دو-دیتابیس)
8. [چرخه وضعیت اکانت و Sync با FreeRADIUS](#۸-چرخه-وضعیت-اکانت-و-sync-با-freeradius)
9. [Cron و پردازش دوره‌ای مصرف](#۹-cron-و-پردازش-دوره‌ای-مصرف)
10. [احراز هویت، نقش‌ها و Permission Groups](#۱۰-احراز-هویت-نقش‌ها-و-permission-groups)
11. [بین‌المللی‌سازی (i18n)](#۱۱-بین‌المللی‌سازی-i18n)
12. [امنیت](#۱۲-امنیت)
13. [پیکربندی (`config.php`)](#۱۳-پیکربندی-configphp)
14. [نصب و استقرار — خلاصه](#۱۴-نصب-و-استقرار--خلاصه)
15. [محدودیت‌های فعلی و ریسک‌ها](#۱۵-محدودیت‌های-فعلی-و-ریسک‌ها)
16. [جدول ارجاعات توابع کلیدی (فایل:خط)](#۱۶-جدول-ارجاعات-توابع-کلیدی-فایلخط)

---

## ۱. معرفی کلی

**HD Radius** یک پنل مدیریت سرویس‌های اینترنتی مبتنی بر **FreeRADIUS** است که کاملاً با **PHP 8.x خام (بدون فریم‌ورک)** و PDO نوشته شده. پروژه دو زبان (فارسی/انگلیسی)، تم روشن/تاریک، و یک مدل امنیتی مبتنی بر **Ownership Isolation** بین Admin و Resellerها را پیاده‌سازی می‌کند [منبع: `README.md`].

هدف اصلی پروژه، جایگزینی مدیریت دستی جداول استاندارد FreeRADIUS (`radcheck`, `radreply`, `radacct`, ...) با یک پنل گرافیکی کامل برای فروش، مانیتورینگ و کنترل اکانت‌های اینترنتی است.

---

## ۲. معماری سه‌لایه

```
┌──────────────────────────────────────────────┐
│  Presentation (نمایش)                         │
│  pages/*.php  +  assets/js/app.js  +  assets/css │
└──────────────────────┬───────────────────────┘
                        │  include/require مستقیم PHP (بدون MVC رسمی)
┌──────────────────────▼───────────────────────┐
│  Business Logic (منطق کسب‌وکار)               │
│  includes/*.php                               │
└──────────────────────┬───────────────────────┘
                        │  PDO / Prepared Statements
┌──────────────────────▼───────────────────────┐
│  Data (داده)                                  │
│  radius_panel  (Metadata پنل)                 │
│  radius        (استاندارد FreeRADIUS)         │
└──────────────────────────────────────────────┘
```

نکتهٔ مهم معماری: پروژه فاقد یک Router یا Front-Controller مرکزی است؛ هر صفحه در `pages/` مستقیماً از طریق `index.php` یا به‌صورت include فراخوانی می‌شود و منطق دسترسی/مجوز در ابتدای هر فایل به‌صورت دستی بررسی می‌گردد (با `requireLogin()`, `requireAdmin()`, `requirePermission()`).

---

## ۳. ساختار درختی کامل پروژه

ساختار زیر از خروجی واقعی دستور `find` روی مخزن کلون‌شده استخراج شده (نه صرفاً از روی README):

```
radius/
├── README.md                              # مستندات فارسی اصلی پروژه
├── BILINGUAL_GUIDE.md                     # راهنمای دوزبانه بودن پروژه
├── PROJECT_DOCUMENTATION_FULL_FA.md/.pdf  # مستندات فنی کامل (نسخه قبلی)
├── config.php                             # پیکربندی مرکزی (DB، APP_*)
├── index.php                              # هاب اصلی و روتینگ ساده صفحات پنل
├── login.php / logout.php                 # صفحات احراز هویت
│
├── includes/                              # لایه منطق مشترک (۱۸ فایل)
│   ├── db.php                    (59 خط)  # اتصال PDO به دو دیتابیس
│   ├── auth.php                  (180 خط) # سشن، نقش‌ها، لاگین، activity log
│   ├── functions.php             (169 خط) # CSRF، فرمت‌دهی، محاسبه مصرف
│   ├── account_helpers.php       (165 خط) # Ownership، سهمیه، وضعیت مؤثر
│   ├── permissions.php           (103 خط) # سیستم Permission Groups
│   ├── radius_sync.php           (64 خط)  # Sync دوطرفه با radcheck/radreply
│   ├── radius_attrs.php          (150 خط) # RADIUS Attributes داینامیک
│   ├── notification_helper.php   (98 خط)  # اعلان‌ها و هشدارهای خودکار
│   ├── settings_helper.php       (31 خط)  # خواندن/نوشتن جدول settings
│   ├── icons.php                          # آیکون‌های SVG داخلی
│   ├── jdf.php                            # تبدیل و نام ماه‌های شمسی
│   ├── lang.php                  (172 خط) # هسته i18n
│   ├── lang/fa.php , lang/en.php          # رشته‌های ترجمه
│   ├── layout_header.php / layout_footer.php  # قالب مشترک UI
│   └── .htaccess                          # جلوگیری از دسترسی مستقیم وب
│
├── pages/                                 # ۲۳ صفحه پنل
│   ├── accounts.php               # لیست/CRUD اکانت‌ها (AJAX + Batch)
│   ├── account_detail.php         # جزئیات یک اکانت
│   ├── bulk_create.php            # ساخت دسته‌جمعی (CSV یا Generator)
│   ├── renew_plan.php             # تمدید/تغییر پلن
│   ├── plans.php                  # مدیریت پلن‌های اشتراک
│   ├── groups.php                 # گروه‌های اکانت
│   ├── permission_groups.php      # گروه‌های دسترسی ادمین‌های فرعی
│   ├── resellers.php              # مدیریت Resellerها
│   ├── transfer_accounts.php      # انتقال اکانت بین Resellerها
│   ├── nas.php                    # مدیریت دستگاه‌های NAS
│   ├── attributes.php             # RADIUS Attributes داینامیک (UI)
│   ├── online.php                 # کاربران آنلاین + قطع اتصال (CoA)
│   ├── hotspot.php                # کاربران Hotspot
│   ├── reports.php                # گزارش‌های مصرف
│   ├── activity_log.php           # لاگ رویدادهای تجاری
│   ├── api_tokens.php             # مدیریت توکن‌های API
│   ├── backup.php                 # Import/Export بکاپ JSON
│   ├── self_service.php           # پورتال کاربر نهایی
│   ├── profile.php                # پروفایل کاربر پنل
│   ├── settings.php               # تنظیمات عمومی پنل
│   ├── server_status.php          # وضعیت سرور (CPU/RAM/Disk/Uptime)
│   ├── cron_monitor.php           # مانیتور اجرای Cron
│   └── notifications.php          # مرکز اعلان‌ها
│
├── api/                                   # REST API + AJAX endpoints
│   ├── rest.php                  (650 خط) # Endpoint واحد REST (action-based)
│   ├── api_helpers.php           (197 خط) # توابع کمکی مستقل API (auth، ownership، log)
│   ├── accounts_list.php                  # AJAX داخلی لیست اکانت‌ها
│   ├── dashboard_stats.php                # آمار کارت‌های داشبورد
│   ├── dashboard_charts.php               # داده نمودارهای داشبورد
│   ├── online_list.php                    # AJAX لیست کاربران آنلاین
│   ├── cron_trigger.php                   # اجرای دستی Cron از UI
│   ├── cron_log.php                       # واکشی لاگ Cron برای UI
│   ├── set_lang.php / set_theme.php       # تغییر زبان/تم از طریق Session
│   ├── README.md                          # مستندات مختصر API
│   ├── SECURITY_AND_LOGGING.md            # یادداشت امنیت و لاگینگ API
│   └── API_REFERENCE_FULL_FA.md/.pdf      # مرجع کامل API (فارسی)
│
├── cron/
│   ├── check_usage.php           (70 خط)  # وظیفه دوره‌ای محاسبه مصرف/انقضا
│   └── .htaccess                          # مسدودسازی دسترسی مستقیم وب
│
├── database/
│   ├── panel_schema.sql                   # Schema اولیه دیتابیس radius_panel
│   ├── seed_admin.sql                     # ساخت اولین کاربر Admin
│   ├── .htaccess                          # مسدودسازی دسترسی وب به SQLها
│   └── migration_*.sql  (۸ فایل)          # migrationهای افزایشی، به ترتیب:
│       v3 → theme_pref → permission_groups → phase1_attributes
│       → transfer_permission → backup_permissions → lang_pref → api_access_log
│
└── assets/
    ├── css/style.css                      # تم اصلی Glassmorphism (Dark)
    ├── css/light-theme.css                # تم روشن
    ├── js/app.js                          # منطق فرانت‌اند (بدون jQuery)
    ├── img/                               # آیکون‌ها، لوگو، فاویکون‌ها، manifest.php (PWA)
    └── vendor/toastr/ , vendor/sweetalert/ # کتابخانه‌های محلی (بدون CDN)
```

---

## ۴. توضیح فایل‌به‌فایل لایه `includes/`

| فایل | نقش | توابع کلیدی |
|---|---|---|
| `db.php` | ساخت دو اتصال PDO جدا برای `radius_panel` و `radius` | `getPanelDB()`, `getRadiusDB()` |
| `auth.php` | مدیریت سشن، ورود/خروج، تشخیص نقش، لاگ فعالیت | `attemptLogin()`, `isAdmin()`, `isReseller()`, `requireLogin()`, `requireAdmin()`, `currentUser()`, `logActivity()`, `ownedPanelUserIds()` |
| `functions.php` | ابزارهای عمومی: CSRF، فرمت‌دهی، محاسبه مصرف از `radacct` | `csrfToken()`, `verifyCsrf()`, `calculateUsageFromRadacct()`, `formatMB()`, `usagePercent()`, `e()` (خروجی امن HTML) |
| `account_helpers.php` | منطق Ownership، سهمیه Reseller، وضعیت مؤثر اکانت | `ownershipFilter()`, `checkUserQuota()`, `canManagePlans()`, `canDeleteAccounts()`, `computeEffectiveStatus()` |
| `permissions.php` | سیستم گروه‌های دسترسی ریزدانه برای ادمین‌های فرعی | `isSuperAdmin()`, `hasPermission()`, `requirePermission()`, `getAllPermissionsGrouped()` |
| `radius_sync.php` | پل بین دیتابیس پنل و جداول استاندارد FreeRADIUS | `syncAccountToRadius()`, `syncFullAccount()`, `setAccountExpiration()`, `setSimultaneousUse()`, `disconnectActiveSession()` (CoA/UDP 3799), `removeAccountFromRadius()` |
| `radius_attrs.php` | تعریف پویای Vendor/Attribute RADIUS و اعمال روی `radreply` | `addRadiusAttribute()`, `syncAccountRadiusAttrs()`, `validateAttributeValue()` |
| `notification_helper.php` | ساخت و مدیریت اعلان‌های هشدار مصرف/انقضا | `createNotification()`, `checkAndCreateWarnings()`, `countUnreadNotifications()` |
| `settings_helper.php` | لایهٔ دسترسی به جدول `settings` (Key-Value) | `getSetting()`, `setSetting()`, `getAllSettings()` |
| `lang.php` | هسته i18n داخلی (بدون کتابخانه خارجی) | `__()`, `__e()`, `currentLang()`, `setCurrentLang()`, `langDir()` (rtl/ltr) |
| `jdf.php` | تبدیل تاریخ میلادی به شمسی (فقط نام ماه‌ها) | `gregorian_to_jalali()`, `jalali_date()`, `jalali_month_name()` |
| `icons.php` | مجموعه آیکون‌های SVG به‌صورت تابع PHP | `icon()` |
| `layout_header.php` / `layout_footer.php` | قالب مشترک HTML (هدر، سایدبار، فوتر) شامل منوی داینامیک بر اساس نقش/دسترسی | — |

---

## ۵. لایه `pages/` — صفحات پنل

صفحات به سه دستهٔ کارکردی تقسیم می‌شوند:

**۱) عملیات اصلی اکانت/پلن:** `accounts.php`, `account_detail.php`, `bulk_create.php`, `renew_plan.php`, `plans.php`, `groups.php`

**۲) مدیریت و دسترسی:** `resellers.php`, `permission_groups.php`, `transfer_accounts.php`, `nas.php`, `attributes.php`, `settings.php`, `profile.php`

**۳) مانیتورینگ و گزارش:** `online.php` (لیست آنلاین + دکمه Disconnect)، `reports.php`، `activity_log.php`، `server_status.php`، `cron_monitor.php`، `notifications.php`، `hotspot.php`، `backup.php`، `api_tokens.php`، `self_service.php` (تنها صفحهٔ عمومی خارج از پنل ادمین، برای کاربر نهایی)

هر صفحه معمولاً با دو بلوک شروع می‌شود: بررسی نشست/دسترسی (`requireLogin()` / `requirePermission()`) و سپس واکشی داده‌ها با فیلتر `ownershipFilter()` تا Resellerها فقط رکوردهای خودشان را ببینند.

---

## ۶. لایه `api/` — REST API و AJAX

### ۶.۱. REST API عمومی (`api/rest.php`، ۶۵۰ خط)

- **Base URL:** `https://your-domain.com/api/rest.php`
- تمام عملیات از طریق پارامتر `action` روی یک Endpoint واحد انجام می‌شود (نه REST به سبک مسیرهای جدا).
- توابع کمکی پاسخ‌دهی: `apiError()` (خط ۴۹)، `apiSuccess()` (خط ۵۴)، `apiParam()` (خط ۵۸) [منبع: `api/rest.php`].
- احراز هویت با **توکن API** (نه سشن کوکی) — منطق آن در `api/api_helpers.php` است.

### ۶.۲. `api_helpers.php` (۱۹۷ خط) — مستقل از `includes/auth.php`

توابع کلیدی: `apiIsAdmin()`، `apiOwnershipFilter()`، `apiCanAccessRecord()`، `apiFindAccount()`، `apiCheckQuota()`، و دو تابع لاگینگ مجزا:
- `apiLogActivity()` — ثبت رویداد تجاری مشابه `logActivity()` پنل
- `apiAccessLog()` — ثبت خودکار **هر** درخواست API (موفق/ناموفق) با `register_shutdown_function`، شامل Token owner، `api_token_id`، Method، HTTP Code، User-Agent، IP و `response_time_ms` [منبع: `api/SECURITY_AND_LOGGING.md`, `README.md`].

### ۶.۳. AJAX داخلی پنل (نه بخشی از REST API عمومی)

`accounts_list.php`, `dashboard_stats.php`, `dashboard_charts.php`, `online_list.php`, `cron_trigger.php`, `cron_log.php`, `set_lang.php`, `set_theme.php` — این‌ها Endpointهای سبک برای خودِ UI پنل هستند و با سشن (نه توکن) کار می‌کنند.

---

## ۷. مدل داده و دو دیتابیس

پروژه از **دو دیتابیس جدا** استفاده می‌کند تا داده‌های مدیریتی پنل از استاندارد FreeRADIUS تفکیک بماند:

| دیتابیس | نقش | جداول کلیدی |
|---|---|---|
| `radius_panel` | Metadata مدیریتی پنل | `panel_users`, `accounts`, `plans`, `account_groups`, `account_plan_history`, `nas_devices`, `activity_log`, `notifications`, `settings`, `api_tokens`, `api_access_log`, `permission_groups`, `permission_group_items`, `radius_vendors`, `radius_attributes`, `account_radius_attrs`, `hotspot_users` |
| `radius` | استاندارد FreeRADIUS (schema رسمی) | `radcheck`, `radreply`, `radacct`, `radusergroup`, `nas` |

### جدول‌های اصلی

- **`panel_users`**: کاربران پنل (Admin/Reseller) — یوزرنیم، هش BCrypt، نقش، والد Reseller، سهمیه، مجوزها، Permission Group، Theme، زبان، وضعیت فعال/محافظت‌شده.
- **`accounts`**: `username`, `owner_id`, `group_id`, `plan_id`, `full_name`, `mobile`, `note`, `status`, `plan_assigned_at`, `plan_expires_at`, `used_upload_mb`, `used_download_mb`.
- **`plans`**: مالک، نام/توضیح، مدت، محدودیت Upload/Download/Total، نوع محدودیت، `Simultaneous-Use`، وضعیت فعال.

مدیریت schema به‌صورت **افزایشی** انجام می‌شود: `panel_schema.sql` (پایه) + ۸ فایل migration که باید به ترتیب زمانی اجرا شوند (بخش ۳).

---

## ۸. چرخه وضعیت اکانت و Sync با FreeRADIUS

چهار وضعیت اصلی هر اکانت که به‌صورت لحظه‌ای توسط `computeEffectiveStatus()` (در `account_helpers.php`) محاسبه می‌شود:

| وضعیت | معنا |
|---|---|
| `active` | فعال |
| `disabled` | غیرفعال‌شده دستی توسط ادمین/ریسلر |
| `suspended` | معلق به‌دلیل اتمام سقف حجم |
| `expired` | منقضی به‌دلیل پایان زمان پلن |

`includes/radius_sync.php` پل یک‌طرفه از `radius_panel` به `radius` است و موارد زیر را مدیریت می‌کند:

- `Cleartext-Password` در `radcheck` (رمز عبور)
- `Expiration` برای تاریخ انقضا
- `Auth-Type := Reject` برای غیرفعال‌سازی
- `Simultaneous-Use` برای محدودیت اتصال همزمان
- نوشتن Dynamic RADIUS Attributes در `radreply` (از طریق `radius_attrs.php::syncAccountRadiusAttrs()`)

با حذف اکانت، رکوردهای مرتبط از `radcheck`، `radreply` و `radusergroup` نیز حذف می‌شوند (`removeAccountFromRadius()`).

---

## ۹. Cron و پردازش دوره‌ای مصرف

`cron/check_usage.php` (۷۰ خط) به‌طور پیش‌فرض هر **۵ دقیقه** اجرا می‌شود:

1. مصرف هر اکانت را از `radacct` محاسبه می‌کند — با `plan_assigned_at` به‌عنوان `sinceDate` تا تمدید پلن باعث ریست درست ترافیک شود (`calculateUsageFromRadacct()` در `functions.php`).
2. در صورت عبور از سقف حجم → وضعیت `suspended` + `Auth-Type := Reject`.
3. در صورت پایان زمان پلن → وضعیت `expired` + قطع دسترسی.
4. هشدارهای نزدیک‌شدن به سقف را از طریق `checkAndCreateWarnings()` می‌سازد.

اجرای دستی این فایل از UI پنل نیز از طریق `api/cron_trigger.php` (صفحهٔ `pages/cron_monitor.php`) ممکن است، که وضعیت آخرین اجرا، مدت زمان، تعداد اکانت پردازش‌شده و ۱۰۰ خط آخر لاگ را نمایش می‌دهد.

---

## ۱۰. احراز هویت، نقش‌ها و Permission Groups

- دو نقش پایه: **Admin** (دسترسی کامل) و **Reseller** (فقط رکوردهای خودش، بر پایه `owner_id = user_id`).
- ورود با `attemptLogin()` که رمز را با BCrypt (`password_hash`) بررسی می‌کند و سشن را با `HttpOnly` + `SameSite=Lax` می‌سازد.
- برای Resellerها سه محدودیت قابل تنظیم: `user_quota` (سهمیهٔ ساخت اکانت)، `can_manage_plans`، `can_delete_accounts`.
- برای ادمین‌های فرعی، **Permission Groups** دسترسی ریزدانه تعریف می‌کند (مثل `accounts.create`, `plans.manage`, `nas.manage`, `backup.export`, ...)؛ گروه سیستمی **Admin Super** (`id=1`) غیرقابل حذف است و همیشه تمام دسترسی‌ها را دارد (`isSuperAdmin()`).
- بررسی مجوز در هر صفحه با `requirePermission('permission.key')` انجام می‌شود که در `includes/permissions.php` تعریف شده.

---

## ۱۱. بین‌المللی‌سازی (i18n)

سیستم i18n داخلی (بدون کتابخانهٔ خارجی) در `includes/lang.php`:

- فایل‌های ترجمه جدا: `includes/lang/fa.php` و `includes/lang/en.php`.
- توابع `__()` و `__e()` (نسخهٔ escape‌شده) برای واکشی رشته‌ها.
- `langDir()` جهت صفحه (`rtl`/`ltr`) را بر اساس زبان فعال تعیین می‌کند.
- ترجیح زبان کاربر در ستون `panel_users.lang_pref` ذخیره و در ورودهای بعدی بازیابی می‌شود؛ تغییر لحظه‌ای از طریق `api/set_lang.php`.
- جزئیات بیشتر در فایل اختصاصی `BILINGUAL_GUIDE.md` مستند شده است.

---

## ۱۲. امنیت

| تهدید | مکانیزم دفاعی |
|---|---|
| SQL Injection | PDO Prepared Statements در کل پروژه |
| XSS | توابع `e()` / `__e()` مبتنی بر `htmlspecialchars()` |
| CSRF | توکن CSRF در فرم‌ها + `verifyCsrf()` |
| ذخیره رمز عبور پنل | `password_hash()` با BCrypt |
| Session Hijacking | کوکی‌های `HttpOnly` و `SameSite=Lax` |
| دسترسی غیرمجاز به داده | لایهٔ Ownership + RBAC در `account_helpers.php` و `permissions.php` |
| سوءاستفاده از API | توکن SHA-256 + بررسی Ownership + `api_access_log` کامل |

### ⚠️ نکات امنیتی حیاتی که پیش از Production باید اصلاح شوند

بر اساس بررسی مستقیم `config.php` و هشدار صریح `README.md`:

1. **رمز دیتابیس در `config.php` هاردکد شده است** — باید پیش از استقرار عوض شود؛ استفاده از `.env` توصیه شده اما هنوز پیاده‌سازی نشده.
2. `display_errors` باید در Production غیرفعال شود (در حال حاضر به‌صورت کامنت در راهنما ذکر شده، نه اجرای خودکار).
3. به‌دلیل نیاز پروتکل‌های PAP/CHAP در FreeRADIUS، رمز عبور اکانت‌های اینترنتی در `radcheck` به‌صورت **Cleartext** ذخیره می‌شود — این یک محدودیت ساختاری FreeRADIUS است، نه باگ پروژه، اما باید در طراحی امنیتی کلی (دسترسی به دیتابیس `radius`) در نظر گرفته شود.

---

## ۱۳. پیکربندی (`config.php`)

| ثابت | پیش‌فرض | توضیح |
|---|---|---|
| `PANEL_DB_HOST` | `localhost` | Host دیتابیس پنل |
| `PANEL_DB_NAME` | `radius_panel` | نام دیتابیس پنل |
| `PANEL_DB_USER` | `radius` | کاربر دیتابیس |
| `RADIUS_DB_NAME` | `radius` | نام دیتابیس FreeRADIUS |
| `APP_NAME` | `Radius HD` | نام پنل |
| `APP_TIMEZONE` | `Asia/Tehran` | Timezone برنامه |
| `APP_BASE_URL` | خالی | برای نصب در Subdirectory |

تنظیمات داخل پنل (جدول `settings`، از طریق `settings_helper.php`): `app_name`، `usage_check_interval_minutes` (پیش‌فرض ۵)، `warn_usage_threshold_percent` (پیش‌فرض ۸۵٪)، `date_format` (`jalali`/`gregorian`).

---

## ۱۴. نصب و استقرار — خلاصه

مراحل کامل با دستورات در `README.md` موجود است؛ خلاصهٔ توالی صحیح:

1. ساخت دیتابیس `radius` با schema رسمی FreeRADIUS.
2. کپی پروژه در `/var/www/html/radius-panel` + مالکیت `www-data`.
3. ساخت دیتابیس/کاربر `radius_panel`.
4. اجرای `panel_schema.sql` سپس migrationها **به ترتیب** (بخش ۷).
5. ساخت هش BCrypt برای ادمین و اجرای `seed_admin.sql`.
6. ویرایش `config.php` (رمزهای واقعی دیتابیس).
7. تنظیم Virtual Host آپاچی + `mod_rewrite`.
8. افزودن Cron هر ۵ دقیقه برای `cron/check_usage.php` با لاگ قابل‌نوشتن توسط `www-data`.
9. ورود از مسیر `login.php`.

پیش‌نیازها: Ubuntu 22.04/24.04، PHP 8.x، MariaDB/MySQL، Apache2 + mod_rewrite، FreeRADIUS 3.x + ماژول SQL، و `freeradius-utils` برای قابلیت CoA.

---

## ۱۵. محدودیت‌های فعلی و ریسک‌ها

مطابق بخش «محدودیت‌های فعلی» در `README.md`، به‌علاوهٔ مشاهدات این بررسی:

- قطع دستی اتصال (**CoA/Disconnect**) به پشتیبانی NAS از پورت UDP `3799` و نصب‌بودن `radclient` وابسته است؛ در صورت عدم پشتیبانی NAS، این قابلیت کار نمی‌کند.
- پشتیبانی تقویم شمسی (`jdf.php`) در وضعیت فعلی فقط شامل **نام ماه‌ها**ست، نه یک تبدیل تاریخ کامل و دوطرفه.
- رمز عبور اکانت‌ها به‌صورت Cleartext در `radcheck` (محدودیت ساختاری FreeRADIUS، بخش ۱۲).
- رمز دیتابیس هاردکد در `config.php` (ریسک امنیتی عملیاتی، بخش ۱۲).
- معماری فاقد Router/Front-Controller و فاقد یک لایهٔ ORM است؛ هر صفحه مستقل منطق دسترسی خود را تکرار می‌کند که نگهداری بلندمدت را دشوارتر می‌کند.
- نقشهٔ راه رسمی پروژه (طبق README) شامل مواردی است که هنوز پیاده‌سازی نشده‌اند: احراز هویت دومرحله‌ای (2FA)، کیف‌پول/فاکتور/درگاه پرداخت، Import/Export CSV، سلسله‌مراتب چندسطحی Reseller، Webhook، و معماری Multi-Tenant.

---

## ۱۶. جدول ارجاعات توابع کلیدی (فایل:خط)

این جدول مستقیماً از خروجی جست‌وجوی الگوی `function` در کد منبع استخراج شده تا هر ادعای این سند قابل ردیابی به خط دقیق کد باشد:

| تابع | فایل:خط |
|---|---|
| `getPanelDB()` / `getRadiusDB()` | `includes/db.php:12` / `includes/db.php:38` |
| `attemptLogin()` | `includes/auth.php:81` |
| `isAdmin()` / `isReseller()` | `includes/auth.php:65` / `includes/auth.php:73` |
| `requireLogin()` / `requireAdmin()` | `includes/auth.php:20` / `includes/auth.php:31` |
| `logActivity()` | `includes/auth.php:148` |
| `csrfToken()` / `verifyCsrf()` | `includes/functions.php:16` / `includes/functions.php:27` |
| `calculateUsageFromRadacct()` | `includes/functions.php:105` |
| `ownershipFilter()` | `includes/account_helpers.php:85` |
| `computeEffectiveStatus()` | `includes/account_helpers.php:140` |
| `checkUserQuota()` | `includes/account_helpers.php:61` |
| `isSuperAdmin()` / `hasPermission()` | `includes/permissions.php:22` / `includes/permissions.php:36` |
| `syncAccountToRadius()` / `syncFullAccount()` | `includes/radius_sync.php:9` / `includes/radius_sync.php:35` |
| `disconnectActiveSession()` (CoA) | `includes/radius_sync.php:49` |
| `syncAccountRadiusAttrs()` | `includes/radius_attrs.php:111` |
| `checkAndCreateWarnings()` | `includes/notification_helper.php:58` |
| `getSetting()` / `setSetting()` | `includes/settings_helper.php:7` / `includes/settings_helper.php:15` |
| `__()` / `langDir()` | `includes/lang.php:127` / `includes/lang.php:161` |
| `apiIsAdmin()` / `apiOwnershipFilter()` | `api/api_helpers.php:75` / `api/api_helpers.php:86` |
| `apiAccessLog()` | `api/api_helpers.php:44` |
| `apiCheckQuota()` | `api/api_helpers.php:176` |
| `apiError()` / `apiSuccess()` | `api/rest.php:49` / `api/rest.php:54` |

---

## منابع این سند

- `README.md` (ریشهٔ مخزن) — شرح کامل قابلیت‌ها، معماری، نصب و REST API.
- `api/README.md`, `api/SECURITY_AND_LOGGING.md`, `api/API_REFERENCE_FULL_FA.md` — مستندات اختصاصی API.
- `BILINGUAL_GUIDE.md` — جزئیات پیاده‌سازی دوزبانگی.
- بررسی مستقیم کد منبع در `includes/`, `api/`, `pages/`, `cron/`, `database/` (خروجی `find` و `grep` روی مخزن کلون‌شده در تاریخ تهیهٔ این سند).
