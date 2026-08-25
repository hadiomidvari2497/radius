# HD Radius — مستندات کامل فنی و راهنمای نصب

**نسخه:** 1.1 · **به‌روزرسانی:** مرداد ۱۴۰۵

> پنل مدیریت سرویس‌های اینترنت مبتنی بر **FreeRADIUS**، نوشته‌شده با **PHP 8.x + PDO** (بدون فریم‌ورک) با پشتیبانی کامل از دو زبان فارسی و انگلیسی.

---

## فهرست

1. [معرفی کلی](#۱-معرفی-کلی)
2. [معماری و ساختار](#۲-معماری-و-ساختار)
3. [مدل داده (دیتابیس)](#۳-مدل-داده-دیتابیس)
4. [نقش‌ها و سیستم دسترسی](#۴-نقش‌ها-و-سیستم-دسترسی)
5. [ویژگی‌های پنل (جزئیات کامل)](#۵-ویژگی‌های-پنل)
6. [مدیریت اکانت و چرخه وضعیت](#۶-مدیریت-اکانت)
7. [پلن‌ها، گروه‌ها و RADIUS Attributes](#۷-پلن‌ها-و-گروه‌ها)
8. [REST API](#۸-rest-api)
9. [لاگ‌گیری و اعلان‌ها](#۹-لاگ‌گیری-و-اعلان‌ها)
10. [بین‌المللی‌سازی](#۱۰-بین‌المللی‌سازی)
11. [امنیت](#۱۱-امنیت)
12. [نصب و استقرار (گام‌به‌گام)](#۱۲-نصب-و-استقرار)
13. [پیکربندی و تنظیمات](#۱۳-پیکربندی-و-تنظیمات)
14. [محدودیت‌ها و نقشه راه](#۱۴-محدودیت‌ها)

---

# ۱) معرفی کلی

**HD Radius** یک پنل تحت‌وب برای مدیریت کامل کاربران و سرویس‌های اینترنت در بستر FreeRADIUS است. این پنل به‌جای کار مستقیم با دستورات `radclient` یا دیتابیس‌های پیچیده، یک رابط گرافیکی ساده، امن و دوزبانه فراهم می‌کند تا مدیر شبکه بتواند:

- اکانت‌های کاربری را با سقف زمان و حجم (آپلود/دانلود) مدیریت کند،
- پلن‌های اشتراک بسازد و به اکانت‌ها اختصاص دهد،
- فروشنده‌ها (Reseller) را با سهمیه‌ی مشخص تعریف کند،
- کاربران آنلاین را مشاهده و اتصالشان را قطع کند،
- از طریق REST API عملیات را خودکارسازی کند.

**تفاوت کلیدی با محصولات تجاری (DaloRADIUS/Splynx):** رابط مدرن، دوزبانه، و مدل امنیتی مالکیت (Ownership) سخت‌گیرانه که ایزوله‌سازی کامل بین ریسلرها را تضمین می‌کند.

---

# ۲) معماری و ساختار

## ۲.۱ معماری سه‌لایه

```
┌──────────────────────────────────────────────┐
│  لایه نمایش (Presentation)                    │
│  pages/*.php  +  assets/js + assets/css      │
└──────────────┬───────────────────────────────┘
               │
┌──────────────▼───────────────────────────────┐
│  لایه منطق (Business Logic)                  │
│  includes/*.php (auth, helpers, sync, attrs)  │
└──────────────┬───────────────────────────────┘
               │ PDO (Prepared Statements)
┌──────────────▼───────────────────────────────┐
│  لایه داده (Data)                            │
│  radius_panel (متادیتا)  +  radius (RADIUS)  │
└──────────────────────────────────────────────┘
```

## ۲.۲ دو دیتابیس مجزا

| دیتابیس | نقش | جداول کلیدی |
|---|---|---|
| `radius_panel` | متادیتای مدیریتی پنل (کاربران پنل، اکانت‌ها، پلن‌ها و...) | `panel_users`, `accounts`, `plans`, `account_groups`, `nas_devices`, `activity_log`, `api_tokens`, `api_access_log`, `settings`, `notifications`, `hotspot_users`, `permissions*`, `radius_*` |
| `radius` | دیتابیس استاندارد FreeRADIUS | `radcheck`, `radreply`, `radacct`, `radusergroup`, `nas` |

**نحوه سینک:** وقتی اکانتی ساخته/ویرایش می‌شود، پنل متادیتا را در `radius_panel` می‌نویسد و هم‌زمان رکوردهای مربوطه (پسورد، انقضا، وضعیت، attributeها) را در `radcheck`/`radreply`/`radusergroup` دیتابیس `radius` به‌روز می‌کند (ماژول `includes/radius_sync.php`).

## ۲.۳ پشته فنی

- **زبان:** PHP 8.x (بدون فریم‌ورک)
- **دیتابیس:** MariaDB/MySQL از طریق PDO
- **وب‌سرور:** Apache2 (+ mod_rewrite)
- **RADIUS:** FreeRADIUS 3.x با ماژول SQL
- **فرانت‌اند:** HTML5 + CSS3 (Dark/Light theme) + Vanilla JS (بدون jQuery)

## ۲.۴ ساختار کامل فایل‌ها

```
HD Radius/
├── config.php                   # تنظیمات دیتابیس/عمومی (BEFORE everything)
├── login.php / logout.php       # احراز هویت
├── index.php                    # داشبورد
│
├── includes/
│   ├── db.php                   # اتصال PDO به دو دیتابیس (getPanelDB/getRadiusDB)
│   ├── auth.php                 # سشن، isAdmin/isReseller، currentUser، logActivity
│   ├── functions.php            # CSRF، formatMB، formatDate، calculateUsage، ...
│   ├── account_helpers.php      # مالکیت، سهمیه، canManagePlans/canDeleteAccounts
│   ├── permissions.php          # سیستم گروه‌های دسترسی (permission groups)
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
├── pages/                       # ۲۲ صفحه
├── api/                         # REST + AJAX endpoints
├── cron/check_usage.php         # وظیفه خودکار
├── assets/                      # css/js/img
└── database/                    # schema + migration ها
```

---

# ۳) مدل داده (دیتابیس)

## ۳.۱ جدول `roles`

| ستون | نوع | توضیح |
|---|---|---|
| id | INT PK AI | |
| name | VARCHAR(50) UNIQUE | فقط `admin` یا `reseller` |
| description | VARCHAR | توضیح فارسی |

## ۳.۲ جدول `panel_users` (کاربران پنل)

| ستون | نوع | توضیح |
|---|---|---|
| id | INT PK AI | |
| username | VARCHAR(50) UNIQUE | |
| password_hash | VARCHAR(255) | هش BCrypt |
| full_name / email | VARCHAR | |
| role_id | INT FK→roles | |
| parent_id | INT NULL FK→panel_users | ادمین بالادستی (برای ریسلر) |
| user_quota | INT NULL | سهمیه تعداد اکانت (NULL=نامحدود) |
| can_manage_plans | TINYINT(1) DEFAULT 0 | اجازه ساخت/ویرایش پلن (ریسلر) |
| can_delete_accounts | TINYINT(1) DEFAULT 0 | اجازه حذف اکانت (ریسلر) |
| permission_group_id | INT NULL | گروه دسترسی (ادمین) |
| theme_pref | VARCHAR(20) 'dark' | تم |
| lang_pref | VARCHAR(5) 'fa' | زبان (fa/en) |
| is_active / is_protected | TINYINT | وضعیت / محافظت ضدحذف |

## ۳.۳ جدول `accounts` (اکانت‌های RADIUS)

| ستون | توضیح |
|---|---|
| username | نام کاربری (کلید سینک با radcheck) |
| owner_id | مالک (ادمین/ریسلر) |
| group_id | گروه‌بندی |
| plan_id | پلن اختصاص‌یافته |
| full_name / mobile / note | اطلاعات |
| status | `active` / `disabled` / `suspended` / `expired` |
| plan_assigned_at | زمان تخصیص پلن |
| plan_expires_at | زمان انقضا |
| used_upload_mb / used_download_mb | مصرف ثبت‌شده |

## ۳.۴ جدول `plans`

| ستون | توضیح |
|---|---|
| owner_id | سازنده |
| name / description | |
| duration_days | مدت (0=نامحدود) |
| upload_limit_mb / download_limit_mb / total_limit_mb | سقف حجم (NULL=نامحدود) |
| simultaneous_use | اتصال هم‌زمان |
| is_active | |

## ۳.۵ سایر جداول

| جدول | کاربرد |
|---|---|
| `account_groups` | گروه‌بندی (owner_id, name, color) |
| `account_plan_history` | تاریخچه تخصیص پلن به اکانت |
| `nas_devices` | دستگاه‌های NAS (name, ip, secret, type) |
| `activity_log` | لاگ فعالیت (actor, action, target, details, ip) |
| `api_tokens` | توکن‌های API (token_hash SHA-256) |
| `api_access_log` | لاگ هر درخواست API |
| `settings` | key-value تنظیمات |
| `hotspot_users` | کاربران Hotspot |
| `notifications` | اعلان‌ها |
| `permissions` / `permission_groups` / `permission_group_items` | سیستم دسترسی ریز |
| `radius_vendors` / `radius_attributes` / `account_radius_attrs` | RADIUS attributes داینامیک |

---

# ۴) نقش‌ها و سیستم دسترسی

## ۴.۱ دو نقش اصلی

| نقش | دسترسی |
|---|---|
| **admin (مدیر کل)** | دسترسی کامل به همه بخش‌ها |
| **reseller (فروشنده)** | فقط اکانت/گروه/پلن‌های خودش |

## ۴.۲ سیستم مالکیت (Ownership)

اصل بنیادین امنیت پنل:

- **ادمین:** بدون فیلتر، همه رکوردها را می‌بیند.
- **ریسلر:** فقط رکوردهایی که `owner_id = user_id` خودش است.

این اصل در **همه لایه‌ها** (UI و API) اعمال می‌شود. توابع کلیدی:

| تابع | محل | کار |
|---|---|---|
| `ownershipFilter()` | account_helpers.php | شرط WHERE مالکیت |
| `apiFindAccount()` | api_helpers.php | واکشی اکانت با چک مالکیت |
| `canAccessAccount()` | account_helpers.php | بررسی دسترسی به یک اکانت |

## ۴.۳ قابلیت‌های اختصاصی ریسلر

| فیلد (panel_users) | رفتار |
|---|---|
| `user_quota` | حداکثر تعداد اکانت قابل ساخت |
| `can_manage_plans` | اجازه ساخت/ویرایش پلن |
| `can_delete_accounts` | اجازه حذف اکانت (پیش‌فرض غیرفعال) |

## ۴.۴ گروه‌های دسترسی (Permission Groups) — برای ادمین‌های فرعی

سیستم `permissions.php` امکان تعریف گروه‌های دسترسی با مجوزهای ریز را می‌دهد:

| مجوز | شرح |
|---|---|
| `accounts.view` / `create` / `edit` / `delete` / `disconnect` / `transfer` | مدیریت اکانت |
| `groups.manage` | گروه‌بندی |
| `plans.view` / `manage` | پلن‌ها |
| `reports.view` | گزارش |
| `resellers.manage` / `nas.manage` / `activity_log.view` / `admins.manage` | مدیریت سیستم |
| `backup.export` / `backup.import` | بکاپ |
| `settings.view` / `settings.manage` | تنظیمات |

**گروه ویژه id=1 («Super Admin»)** سیستمی، غیرقابل حذف، همیشه همه دسترسی‌ها را دارد.

---

# ۵) ویژگی‌های پنل (جزئیات کامل)

## ۵.۱ داشبورد (index.php)

نمای متفاوت برای ادمین و ریسلر:

- **کارت‌های آماری:** کل اکانت‌ها، کاربران آنلاین، مجموع آپلود/دانلود، توزیع وضعیت (فعال/غیرفعال/منقضی/معلق)
- **نمودار رشد اکانت (۷ روز اخیر)**
- **فعالیت‌های اخیر** (از activity_log)
- **برترین ریسلرها** (فقط ادمین)
- **سهمیه ساخت اکانت + نوار پیشرفت** (فقط ریسلر)
- **هشدارهای نزدیک به سقف** (اکانت‌هایی که به اتمام حجم/زمان نزدیکند)

## ۵.۲ مدیریت اکانت‌ها (accounts.php)

- **لیست زنده (AJAX):** جستجو، فیلتر گروه/وضعیت/انقضا/مصرف، صفحه‌بندی
- **ساخت اکانت:** نام کاربری، رمز، نام کامل، موبایل، گروه، پلن، یادداشت + RADIUS Attributes
- **عملیات گروهی (Batch):** تمدید+ریست ترافیک، اختصاص پلن، فعال/غیرفعال، حذف
- **محک دسترسی:** ریسلر هنگام اتمام سهمیه، دکمه غیرفعال می‌شود

## ۵.۳ جزئیات اکانت (account_detail.php)

- اطلاعات کامل + وضعیت مصرف (نوار پیشرفت)
- **تاریخچه پلن‌ها** (account_plan_history)
- **تاریخچه اتصالات** (radacct — ۵۰ مورد اخیر)
- عملیات سریع: تمدید، ویرایش، فعال/غیرفعال، حذف

## ۵.۴ تمدید و مدیریت پلن (renew_plan.php)

- تمدید پلن فعلی (از لحظه اکنون + مدت کامل)
- تغییر/تخصیص پلن جدید
- **ریست ترافیک** (صفر کردن مصرف بدون تغییر انقضا)
- **لغو کامل پلن** (بدون پلن شدن + حذف محدودیت‌ها)
- نمایش لحظه‌ای مصرف آپلود/دانلود/درصد

## ۵.۵ کاربران آنلاین (online.php)

- لیست زنده کاربران متصل (radacct با acctstoptime IS NULL)
- نمایش آپلود/دانلود/زمان اتصال/IP/NAS
- **قطع دستی اتصال** از طریق CoA (Disconnect-Request روی پورت 3799 با `radclient`)

## ۵.۶ پلن‌های اشتراک (plans.php)

- سه نوع محدودیت حجم: **جدا** (آپلود/دانلود جدا)، **ترکیبی** (مجموع)، **نامحدود**
- مدت اعتبار به روز (0 = بدون محدودیت زمانی)
- تعداد اتصال هم‌زمان

## ۵.۷ گروه‌بندی (groups.php)

- ساخت گروه با نام و رنگ
- نمایش تعداد اکانت هر گروه
- حذف گروه (اکانت‌ها بدون گروه می‌شوند)

## ۵.۸ ریسلرها (resellers.php) — فقط ادمین

- ساخت/ویرایش/فعال/حذف ریسلر
- تنظیم سهمیه (`user_quota`)، `can_manage_plans`، `can_delete_accounts`

## ۵.۹ دستگاه‌های NAS (nas.php) — فقط ادمین

- نام نمایشی، IP، نوع (میکروتیک/سیسکو/سایر)، Secret
- وضعیت اتصال (متصل/قطع/نامشخص)

## ۵.۱۰ RADIUS Attributes (attributes.php)

- مدیریت داینامیک Vendorها و Attributeها بدون تغییر کد
- انواع داده: string، integer، ipaddr، ipv6prefix، octets، date
- اختصاص attribute به اکانت (در فرم ساخت)

## ۵.۱۱ لاگ فعالیت (activity_log.php)

- رویدادهای ثبت‌شده: ورود/خروج، ساخت/ویرایش/حذف اکانت، گروه، پلن، ریسلر، NAS، انتقال، قطع اتصال و...
- فیلتر بر اساس بازیگر، نوع، هدف

## ۵.۱۲ گزارش پیشرفته (reports.php)

- نمودار مصرف روزانه (آپلود/دانلود)
- توزیع وضعیت اکانت‌ها
- پراستفاده‌ترین اکانت‌ها
- بازه‌های زمانی: ۲۴ ساعت / ۷ روز / ۳۰ روز / ۹۰ روز

## ۵.۱۳ سایر بخش‌ها

| بخش | کارکرد |
|---|---|
| **profile.php** | پروفایل شخصی (تغییر نام/ایمیل/رمز) + مدیریت ادمین‌ها |
| **permission_groups.php** | ساخت/ویرایش گروه‌های دسترسی |
| **api_tokens.php** | ساخت/غیرفعال/حذف توکن API (توکن یک‌بار نمایش داده می‌شود) |
| **notifications.php** | اعلان‌ها (خوانده‌شده/نخوانده) |
| **settings.php** | نام پنل، بازه cron، آستانه هشدار، فرمت تاریخ |
| **server_status.php** | آپتایم، CPU، حافظه، دیسک، آمار RADIUS |
| **backup.php** | Export/Import JSON (فقط اکانت یا بکاپ کامل) |
| **transfer_accounts.php** | انتقال اکانت بین ریسلرها/پنل |
| **hotspot.php** | مدیریت کاربران Hotspot |
| **self_service.php** | پرتال سلف‌سرویس کاربر نهایی (ورود با username+password، مشاهده مصرف، تغییر رمز) |

---

# ۶) مدیریت اکانت و چرخه وضعیت

## ۶.۱ وضعیت‌های اکانت

| وضعیت | معنا |
|---|---|
| `active` | فعال |
| `disabled` | غیرفعال دستی (Auth-Type=Reject در radcheck) |
| `suspended` | معلق (اتمام حجم) |
| `expired` | منقضی (اتمام زمان پلن) |

## ۶.۲ محاسبه وضعیت مؤثر

تابع `computeEffectiveStatus()` به‌صورت لحظه‌ای وضعیت واقعی را بر اساس انقضا و مصرف محاسبه می‌کند (حتی اگر cron هنوز اجرا نشده باشد).

## ۶.۳ سینک با RADIUS

وقتی اکانتی ساخته/تغییر می‌کند، `radius_sync.php` این رکوردها را در دیتابیس `radius` مدیریت می‌کند:

| Attribute در radcheck | کاربرد |
|---|---|
| `Cleartext-Password` | پسورد |
| `Expiration` | تاریخ انقضا (با `:=` و فرمت `d M Y H:i:s`) |
| `Auth-Type := Reject` | غیرفعال کردن |
| `Simultaneous-Use` | محدودیت اتصال هم‌زمان |

حذف اکانت → پاک کردن از `radcheck` + `radreply` + `radusergroup`.

## ۶.۴ قطع خودکار (Cron)

اسکریپت `cron/check_usage.php` (هر ۵ دقیقه):

1. مصرف همه اکانت‌های active/suspended را از `radacct` محاسبه می‌کند.
2. اگر مصرف ≥ سقف → `suspended` + قطع (Auth-Type Reject).
3. اگر تاریخ انقضا گذشته → `expired` + قطع.
4. هشدارهای نزدیک به سقف را ایجاد می‌کند (`checkAndCreateWarnings`).

---

# ۷) پلن‌ها، گروه‌ها و RADIUS Attributes

(جزییات در بخش ۵ آمده است؛ این بخش ترکیب آن‌ها را نشان می‌دهد.)

## ۷.۱ محاسبه سقف حجم

```
اگر total_limit_mb ست شده → مجموع آپلود+دانلود مقایسه می‌شود.
در غیر این صورت → آپلود و دانلود جداگانه مقایسه می‌شوند.
NULL → نامحدود
```

## ۷.۲ RADIUS Attributes داینامیک

سیستم `radius_attrs.php` امکان تعریف attributeهای دلخواه RADIUS (مانند `Framed-IP-Address`, `Mikrotik-Rate-Limit` و...) و اختصاص آن‌ها به اکانت را بدون تغییر کد فراهم می‌کند. تابع `saveAccountAttributes()` پس از ذخیره، رکوردهای `radreply` را sync می‌کند.

---

# ضمیمه الف — مرجع کامل REST API

**نسخه:** v1.1 · **Base URL:** `https://your-domain.com/api/rest.php`

> راهنمای کامل و مرجع همه‌ی endpoint های API با جزئیات پارامترها، پاسخ‌ها، کدهای خطا و مثال‌های واقعی.

---

### فهرست

1. [مفاهیم پایه](#۱-مفاهیم-پایه)
2. [احراز هویت](#۲-احراز-هویت)
3. [قالب پاسخ](#۳-قالب-پاسخ)
4. [کدهای خطا](#۴-کدهای-خطا)
5. [Endpoint ها — اکانت‌ها](#۵-اکانت-ها)
6. [Endpoint ها — پلن‌ها](#۶-پلن-ها)
7. [Endpoint ها — گروه‌ها](#۷-گروه-ها)
8. [Endpoint ها — گزارش و آمار](#۸-گزارش-و-آمار)
9. [Endpoint ها — RADIUS Attributes](#۹-radius-attributes)
10. [مدل امنیتی و مالکیت](#۱۰-مدل-امنیتی)
11. [لاگ دسترسی](#۱۱-لاگ-دسترسی)

---

### ۱) مفاهیم پایه

همه درخواست‌ها به یک endpoint واحد ارسال می‌شوند و «اکشن» مورد نظر با پارامتر `action` مشخص می‌شود:

```
GET  /api/rest.php?action=<ACTION>&token=<TOKEN>&...
POST /api/rest.php   { "action": "<ACTION>", "token": "<TOKEN>", ... }
```

### پارامتر مشترک

| پارامتر | الزامی | توضیح |
|---|---|---|
| `action` | ✅ | نام اکشن (مثلاً `list_accounts`) |
| `token` | ✅ | توکن API (یا در header/body) |

---

### ۲) احراز هویت

توکن API از پنل مدیریت → **API Tokens** ساخته می‌شود. توکن یک‌بار در لحظه ساخت نمایش داده می‌شود و در دیتابیس به‌صورت هش SHA-256 ذخیره می‌شود.

### سه روش ارسال توکن (به ترتیب اولویت)

```bash
# ۱) Query string
curl "https://domain.com/api/rest.php?action=list_accounts&token=abc123..."

# ۲) Header
curl -H "Authorization: Bearer abc123..." "https://domain.com/api/rest.php?action=list_accounts"

# ۳) JSON body
curl -X POST -d '{"token":"abc123...","action":"list_accounts"}' https://domain.com/api/rest.php
```

### ورودی‌های پذیرفته‌شده

هر endpoint پارامترها را از سه منبع می‌خواند (به ترتیب): **JSON body** → **form-encoded POST** → **query string GET**.

---

### ۳) قالب پاسخ

### موفقیت (HTTP 200)

```json
{ "success": true, "...داده‌ها..." }
```

### خطا (HTTP 4xx/5xx)

```json
{ "success": false, "error": "پیام خطا" }
```

---

### ۴) کدهای خطا

| کد | معنا | پیام |
|---|---|---|
| 400 | پارامتر ناقص/نامعتبر | `username and password are required.` و مشابه |
| 401 | توکن ارائه نشده | `Token is required. ...` |
| 403 | توکن نامعتبر / دسترسی رد شد | `Invalid or inactive token.` / `You do not have permission to ...` |
| 404 | رکورد یافت نشد / اکشن ناشناخته | `Account not found or access denied.` / `Unknown action.` |
| 409 | تداخل (تکراری) | `Username already exists.` |
| 429 | رد شدن سهمیه | `Account creation quota exceeded. Contact admin.` |

> **نکته امنیتی:** برای جلوگیری از شمارش (enumeration)، وقتی کاربر به رکوردی دسترسی ندارد، پاسخ `404` برمی‌گردد نه `403` (از وجود یا عدم وجود رکورد اطلاعی نمی‌دهد).

---

### ۵) اکانت‌ها

### ۵.۱ `list_accounts` — لیست اکانت‌ها

| پارامتر | نوع | پیش‌فرض | توضیح |
|---|---|---|---|
| `q` | string | '' | جستجو در username و full_name |
| `status` | string | '' | فیلتر: `active` / `disabled` / `suspended` / `expired` |
| `group_id` | int | '' | فیلتر گروه |
| `page` | int | 1 | شماره صفحه |
| `per_page` | int | 50 (حداکثر 100) | تعداد در صفحه |

**پاسخ:**
```json
{
  "success": true,
  "accounts": [ { "id": 1, "username": "...", "status": "active", "group_name": "...", "plan_name": "...", ... } ],
  "total": 120,
  "page": 1,
  "per_page": 50
}
```

**مثال:**
```bash
curl "https://domain.com/api/rest.php?action=list_accounts&token=T&q=test&status=active&page=2&per_page=20"
```

### ۵.۲ `get_account` — جزئیات یک اکانت

| پارامتر | توضیح |
|---|---|
| `username` **یا** `id` | شناسایی اکانت (یکی کافی است) |

**پاسخ:** شیء کامل اکانت + `group_name`, `plan_name`, `upload_limit_mb`, `download_limit_mb`, `total_limit_mb`, `duration_days`, `simultaneous_use`.

### ۵.۳ `create_account` — ساخت اکانت

| پارامتر | الزامی | توضیح |
|---|---|---|
| `username` | ✅ | ۳-۶۴ کاراکتر (a-z، 0-9، `.` `_` `-`) |
| `password` | ✅ | پسورد (Cleartext، در radcheck ذخیره می‌شود) |
| `full_name` | | نام کامل |
| `mobile` | | موبایل |
| `group_id` | | گروه |
| `plan_id` | | پلن (مالکیت پلن چک می‌شود) |
| `note` | | یادداشت |

**پاسخ:**
```json
{ "success": true, "account_id": 5, "username": "testuser", "plan_expires_at": "2026-09-14 00:00:00" }
```

**مثال:**
```bash
curl -X POST https://domain.com/api/rest.php -H "Content-Type: application/json" -d '{
  "action": "create_account", "token": "T",
  "username": "testuser", "password": "123456",
  "full_name": "Test User", "mobile": "0912...", "plan_id": 1
}'
```

### ۵.۴ `update_account` — ویرایش اکانت

| پارامتر | توضیح |
|---|---|
| `username` **یا** `id` | شناسایی (الزامی) |
| `full_name`, `mobile`, `note`, `password`, `group_id` | فیلدهای قابل ویرایش |
| `status` | `active` / `disabled` / `suspended` / `expired` |

> تغییر `password` باعث sync مجدد `radcheck` می‌شود. تغییر `status` باعث فعال/غیرفعال شدن RADIUS می‌شود.

### ۵.۵ `toggle_account` — فعال/غیرفعال

| پارامتر | توضیح |
|---|---|
| `username` **یا** `id` | شناسایی |

وضعیت بین `active` و `disabled` جابه‌جا می‌شود.

**پاسخ:** `{ "username": "...", "status": "active" }`

### ۵.۶ `delete_account` — حذف اکانت

| پارامتر | توضیح |
|---|---|
| `username` **یا** `id` | شناسایی |

> نیازمند `can_delete_accounts` برای ریسلر. اکانت از `radcheck`/`radreply`/`radusergroup` هم پاک می‌شود.

### ۵.۷ `renew_account` — تمدید پلن + ریست ترافیک

| پارامتر | توضیح |
|---|---|
| `username` **یا** `id` | شناسایی |
| `plan_id` | ✅ پلن جدید |

اقدامات: به‌روزرسانی پلن → ریست `used_upload/download` → پاک کردن `radacct` → sync انقضا/Simultaneous-Use → وضعیت `active`.

**پاسخ:** `{ "username": "...", "plan": "پلن ۳۰", "expires_at": "2026-09-14 00:00:00" }`

---

### ۶) پلن‌ها

### ۶.۱ `list_plans`

بدون پارامتر. برای ریسلر: پلن‌های خودش + پلن‌های ادمین.

### ۶.۲ `get_plan`

| پارامتر | توضیح |
|---|---|
| `id` | ✅ شناسه پلن |

### ۶.۳ `create_plan`

| پارامتر | الزامی | توضیح |
|---|---|---|
| `name` | ✅ | |
| `description` | | |
| `duration_days` | | پیش‌فرض 30 (0 = نامحدود) |
| `limit_mode` | | `separate` (پیش‌فرض) / `total` / `unlimited` |
| `upload_limit_mb` | | برای `separate` |
| `download_limit_mb` | | برای `separate` |
| `total_limit_mb` | | برای `total` |
| `simultaneous_use` | | پیش‌فرض 1 |

> نیازمند `can_manage_plans` (برای ریسلر).

**مثال:**
```bash
curl -X POST https://domain.com/api/rest.php -H "Content-Type: application/json" -d '{
  "action": "create_plan", "token": "T",
  "name": "پلن ۳۰ روزه", "duration_days": 30,
  "limit_mode": "separate", "upload_limit_mb": 51200, "download_limit_mb": 102400,
  "simultaneous_use": 2
}'
```

### ۶.۴ `update_plan`

| پارامتر | توضیح |
|---|---|
| `id` | ✅ |
| `name`, `description`, `duration_days`, `simultaneous_use`, `upload_limit_mb`, `download_limit_mb`, `total_limit_mb` | هر کدام که ارسال شود به‌روزرسانی می‌شود (NULL/`''` برای نامحدود بودن حجم) |

### ۶.۵ `delete_plan`

| پارامتر | توضیح |
|---|---|
| `id` | ✅ |

---

### ۷) گروه‌ها

### ۷.۱ `list_groups`

بدون پارامتر. برای ریسلر فقط گروه‌های خودش.

### ۷.۲ `create_group`

| پارامتر | الزامی | توضیح |
|---|---|---|
| `name` | ✅ | |
| `color` | | پیش‌فرض `#6366f1` |

---

### ۸) گزارش و آمار

### ۸.۱ `online_users`

لیست کاربران متصل (از `radacct` با `acctstoptime IS NULL`). برای ریسلر فقط کاربران خودش.

### ۸.۲ `dashboard_stats`

```json
{ "success": true, "total_accounts": 100, "active_accounts": 85, "online_users": 12 }
```
برای ریسلر فقط آمار اکانت‌های خودش.

### ۸.۳ `traffic_report`

| پارامتر | توضیح |
|---|---|
| `username` | ✅ |

برای ریسلر فقط username تحت مالکیت خودش.

```json
{ "success": true, "username": "u", "upload_mb": 1024.5, "download_mb": 5120.2 }
```

### ۸.۴ `my_quota`

بدون پارامتر. سهمیه کاربر فعلی:

```json
{ "success": true, "quota": { "allowed": true, "used": 10, "quota": 50 } }
```

---

### ۹) RADIUS Attributes

### ۹.۱ `list_vendors`

لیست Vendorهای RADIUS.

### ۹.۲ `list_attributes`

| پارامتر | توضیح |
|---|---|
| `vendor_id` | اختیاری — فیلتر attributeها بر اساس vendor |

### ۹.۳ `get_account_attrs`

| پارامتر | توضیح |
|---|---|
| `username` **یا** `id` | شناسایی اکانت |

### ۹.۴ `save_account_attrs`

| پارامتر | توضیح |
|---|---|
| `username` **یا** `id` | شناسایی |
| `attrs` | آرایه JSON: `[{"attribute_id": 1, "attr_value": "192.168.1.1"}, ...]` |

**مثال:**
```bash
curl -X POST https://domain.com/api/rest.php -H "Content-Type: application/json" -d '{
  "action": "save_account_attrs", "token": "T", "username": "u",
  "attrs": [{"attribute_id": 3, "attr_value": "192.168.100.5"}]
}'
```

---

### ۱۰) مدل امنیتی و مالکیت

| اکشن | ادمین | ریسلر |
|---|---|---|
| `list_accounts` | همه اکانت‌ها | فقط اکانت خودش |
| `get_account` | همه | فقط اکانت خودش |
| `create_account` | ✓ | تا سقف `user_quota` |
| `update_account` / `toggle_account` | همه | فقط اکانت خودش |
| `delete_account` | ✓ | `can_delete_accounts=1` + اکانت خودش |
| `renew_account` | همه | اکانت خودش + پلن خودش |
| `list_plans` / `get_plan` | همه | پلن خودش + پلن ادمین |
| `create_plan` / `update_plan` / `delete_plan` | ✓ | `can_manage_plans=1` |
| `list_groups` | همه | فقط گروه خودش |
| `create_group` | ✓ | ✓ |
| `online_users` / `dashboard_stats` | آمار کل | فقط اکانت‌های خودش |
| `traffic_report` | هر user | فقط username خودش |
| `get/save_account_attrs` | همه | فقط اکانت خودش |

---

### ۱۱) لاگ دسترسی

هر درخواست API (موفق یا ناموفق) به‌صورت خودکار در جدول `api_access_log` ثبت می‌شود:

| ستون | محتوا |
|---|---|
| `api_token_id` / `panel_user_id` / `username` | شناسایی صاحب توکن |
| `action` | اکشن فراخوانی‌شده |
| `method` | GET/POST |
| `http_code` | کد پاسخ |
| `success` | 0/1 |
| `ip_address` / `user_agent` | |
| `response_time_ms` | مدت پردازش |

### نمونه کوئری مشاهده لاگ

```sql
SELECT u.username, a.action, a.http_code, a.success, a.created_at, a.response_time_ms
FROM api_access_log a
LEFT JOIN panel_users u ON u.id = a.panel_user_id
ORDER BY a.id DESC LIMIT 50;
```


---

# ۹) لاگ‌گیری و اعلان‌ها

## ۹.۱ دو لایه لاگ

| جدول | محتوا | ثبت |
|---|---|---|
| `activity_log` | رویدادهای تجاری | دستی در هر عملیات (`apiLogActivity`) |
| `api_access_log` | هر درخواست API | خودکار (`register_shutdown_function`) |

## ۹.۲ اعلان‌ها (notifications)

- هشدار مصرف حجم: «مصرف کاربر X به Y% سقف رسید»
- هشدار انقضا: «پلن کاربر X تا N روز دیگر منقضی می‌شود»
- ایجاد خودکار توسط `checkAndCreateWarnings()` در cron

---

# ۱۰) بین‌المللی‌سازی

- سیستم i18n سبک و خودنوشته (بدون کتابخانه خارجی)
- فایل زبان: `includes/lang/fa.php` + `includes/lang/en.php`
- توابع: `__($key, $params)`, `__e()`, `langTag()`, `langDir()`, `currentLang()`
- اولویت: Session → `lang_pref` → پیش‌فرض `fa`
- سوییچر: `api/set_lang.php` + `toggleLang()` در JS + `window.__t()` برای کلاینت
- تغییر خودکار `dir="rtl|ltr"`

---

# ۱۱) امنیت

| تهدید | راه‌کار |
|---|---|
| SQL Injection | PDO Prepared Statements (۱۰۰٪) |
| XSS | `htmlspecialchars` (تابع `e()`/`__e()`) |
| CSRF | توکن در فرم‌ها + `verifyCsrf()` |
| پسورد | `password_hash()` BCrypt |
| Session Hijacking | کوکی httponly + samesite=Lax |
| دسترسی غیرمجاز | مالکیت (ownership) + RBAC در همه لایه‌ها |
| API abuse | توکن SHA-256 + مالکیت + لاگ دسترسی |

> ⚠️ **هشدار حیاتی:** پسورد دیتابیس در `config.php` هاردکد شده است. حتماً قبل از انتشار تغییرش دهید و در Production خطوط `display_errors` را غیرفعال کنید.

---

# ۱۲) نصب و استقرار (گام‌به‌گام)

## ۱۲.۱ پیش‌نیاز

- Ubuntu 22.04/24.04
- **FreeRADIUS 3.x** + ماژول SQL (دیتابیس `radius` با schema استاندارد شامل `radcheck`, `radreply`, `radacct`, `radusergroup`, `nas`)
- **Apache2** + **PHP 8.x** + `php-mysql`/`php-pdo-mysql`
- **MariaDB/MySQL**

### نصب پیش‌نیازها

```bash
sudo apt update
sudo apt install -y apache2 php php-mysql php-cli php-mbstring mariadb-server freeradius freeradius-mysql freeradius-utils
```

> ساخت schema استاندارد RADIUS (فقط اگر از قبل ندارید):
> ```bash
> sudo mysql -e "CREATE DATABASE radius;"
> sudo mysql radius < /etc/freeradius/3.0/mods-config/sql/main/mysql/schema.sql
> ```

## ۱۲.۲ گام ۱ — کپی فایل‌ها

```bash
sudo cp -r "HD Radius" /var/www/html/radius-panel
sudo chown -R www-data:www-data /var/www/html/radius-panel
```

## ۱۲.۳ گام ۲ — ساخت کاربر MySQL

```bash
sudo mysql -u root -p <<'SQL'
CREATE DATABASE IF NOT EXISTS radius_panel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'radius'@'localhost' IDENTIFIED BY 'YOUR_STRONG_PASS';
GRANT ALL PRIVILEGES ON radius_panel.* TO 'radius'@'localhost';
GRANT ALL PRIVILEGES ON radius.* TO 'radius'@'localhost';
FLUSH PRIVILEGES;
SQL
```

## ۱۲.۴ گام ۳ — ساخت دیتابیس پنل + migrationها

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

> **ترتیب مهم است:** ابتدا `panel_schema.sql` سپس migrationها به ترتیب نسخه.

## ۱۲.۵ گام ۴ — ساخت ادمین

```bash
php -r 'echo password_hash("YourStrongPassword123", PASSWORD_BCRYPT) . PHP_EOL;'
```

هش خروجی را در `database/seed_admin.sql` به‌جای `__PASTE_HASH_HERE__` بگذار، سپس:

```bash
sudo mysql -u root -p radius_panel < seed_admin.sql
```

## ۱۲.۶ گام ۵ — تنظیم `config.php`

```bash
sudo nano /var/www/html/radius-panel/config.php
```

مقادیر `PANEL_DB_PASS` و `RADIUS_DB_PASS` را با پسورد واقعی جایگزین کن (همان `YOUR_STRONG_PASS`). در Production این خطوط را کامنت کن:

```php
// error_reporting(E_ALL);
// ini_set('display_errors', '1');
```

## ۱۲.۷ گام ۶ — Apache (اختیاری Virtual Host)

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
</VirtualHost>
```

```bash
sudo a2ensite radius-panel.conf
sudo a2enmod rewrite
sudo systemctl reload apache2
```

## ۱۲.۸ گام ۷ — Cron

```bash
sudo crontab -e
```

```cron
*/5 * * * * php /var/www/html/radius-panel/cron/check_usage.php >> /var/log/radius-panel-cron.log 2>&1
```

## ۱۲.۹ گام ۸ — ورود

آدرس `http://server-ip/radius-panel/login.php` را باز کن و با ادمین وارد شو.

---

# ۱۳) پیکربندی و تنظیمات

## ۱۳.۱ `config.php`

| ثابت | مقدار پیش‌فرض | توضیح |
|---|---|---|
| `PANEL_DB_HOST` | localhost | |
| `PANEL_DB_NAME` | radius_panel | |
| `PANEL_DB_USER` / `PASS` | radius / (تغییر!) | |
| `RADIUS_DB_NAME` | radius | |
| `APP_NAME` | HD Radius | |
| `APP_TIMEZONE` | Asia/Tehran | |
| `APP_BASE_URL` | '' | در subdir نصب ست کنید |

## ۱۳.۲ تنظیمات داخل پنل (جدول settings)

| کلید | پیش‌فرض | توضیح |
|---|---|---|
| `app_name` | پنل مدیریت RADIUS | |
| `usage_check_interval_minutes` | 5 | بازه بررسی cron |
| `warn_usage_threshold_percent` | 85 | آستانه هشدار مصرف |
| `date_format` | gregorian | `gregorian` یا `jalali` |

---

# ۱۴) محدودیت‌ها و نقشه راه

## محدودیت‌های فعلی

- قطع دستی (CoA) به پشتیبانی NAS از پورت 3799 و `radclient` وابسته است.
- پشتیبانی تاریخ شمسی فقط برای نام ماه‌ها (کامل‌سازی نیازمند کتابخانه).
- ذخیره پسورد در `radcheck` به‌صورت Cleartext (به‌خاطر FreeRADIUS؛ برای PAP/CHAP لازم است).

## نقشه راه پیشنهادی

- [ ] احراز دو مرحله‌ای (2FA)
- [ ] کیف پول / فاکتور / درگاه پرداخت برای ریسلرها
- [ ] Import/Export CSV
- [ ] Sub-Reseller (سلسله‌مراتب چندسطحی)
- [ ] Webhook رویدادهای API
- [ ] دیتابیس multi-tenant مجزا

---

> **پایان مستندات** — برای جزئیات API به `api/README.md` و `api/SECURITY_AND_LOGGING.md`، و برای i18n به `BILINGUAL_GUIDE.md` مراجعه کنید.
