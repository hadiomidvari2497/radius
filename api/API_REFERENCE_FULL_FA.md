# HD Radius — مرجع کامل REST API

**نسخه:** v1.1 · **Base URL:** `https://your-domain.com/api/rest.php`

> راهنمای کامل و مرجع همه‌ی endpoint های API با جزئیات پارامترها، پاسخ‌ها، کدهای خطا و مثال‌های واقعی.

---

## فهرست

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

## ۱) مفاهیم پایه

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

## ۲) احراز هویت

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

## ۳) قالب پاسخ

### موفقیت (HTTP 200)

```json
{ "success": true, "...داده‌ها..." }
```

### خطا (HTTP 4xx/5xx)

```json
{ "success": false, "error": "پیام خطا" }
```

---

## ۴) کدهای خطا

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

## ۵) اکانت‌ها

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

## ۶) پلن‌ها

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

## ۷) گروه‌ها

### ۷.۱ `list_groups`

بدون پارامتر. برای ریسلر فقط گروه‌های خودش.

### ۷.۲ `create_group`

| پارامتر | الزامی | توضیح |
|---|---|---|
| `name` | ✅ | |
| `color` | | پیش‌فرض `#6366f1` |

---

## ۸) گزارش و آمار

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

## ۹) RADIUS Attributes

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

## ۱۰) مدل امنیتی و مالکیت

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

## ۱۱) لاگ دسترسی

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
