# راهنمای امنیت و لاگ‌گیری API (v1.1)

این سند خلاصه‌ی تغییرات امنیتی و لاگ‌گیری REST API را توضیح می‌دهد.

---

## 🔴 مشکلاتی که قبلاً وجود داشت (و حالا رفع شده است)

### ۱) باگ بحرانی: توابع تعریف‌نشده (Fatal Error)

`rest.php` تابع `logActivity()` و `checkUserQuota()` را صدا می‌زد، اما فایل‌هایی که این توابع را تعریف می‌کنند (`auth.php` و `account_helpers.php`) را include نمی‌کرد (چون آن‌ها `requireLogin` دارند).

**نتیجه:** همه‌ی اکشن‌های mutation مثل `create_account` به‌صورت پنهانی با `Fatal error: Call to undefined function` خطا می‌دادند.

**رفع:** یک فایل جدید `api/api_helpers.php` ساخته شد که نسخه‌های مستقل این توابع (`apiLogActivity`, `apiCheckQuota`, و...) را بدون وابستگی به `requireLogin` تعریف می‌کند.

### ۲) باگ امنیتی: بدون چک مالکیت (Ownership)

قبلاً فقط `list_accounts` فیلتر مالکیت داشت. بقیه‌ی اکشن‌ها **بدون هیچ چک مالکیتی** بودند:

- یک **ریسلر** می‌توانست با `get_account` اطلاعات کامل اکانت هر کاربر دیگر (یا ادمین) را ببیند.
- با `update_account` / `toggle_account` / `delete_account` / `renew_account` اکانت دیگران را دستکاری کند.
- با `traffic_report` مصرف ترافیک هر username دلخواه را ببیند.
- با `get_account_attrs` / `save_account_attrs` attribute های دیگران را ببیند/تغییر دهد.

**رفع:** همه‌ی این اکشن‌ها حالا از `apiFindAccount()` استفاده می‌کنند که مالکیت را چک می‌کند. اگر ریسلر به اکانتی دسترسی نداشته باشد، پاسخ `404 Account not found or access denied` می‌گیرد.

### ۳) نبودن RBAC (permission)

`create_plan` اصلاً چک نمی‌کرد که کاربر اجازه‌ی ساخت پلن دارد یا نه. هر ریسلری می‌توانست پلن بسازد.

**رفع:** 
- `create_plan` حالا `apiCanManagePlans()` را چک می‌کند.
- `delete_account` حالا `apiCanDeleteAccounts()` را چک می‌کند.
- `create_account` / `renew_account` هنگام اختصاص پلن، مالکیت پلن را چک می‌کنند.

### ۴) لاگ‌گیری ناقص

**رفع:**
- اکنون **هر درخواست API** (موفق یا ناموفق) در جدول `api_access_log` ثبت می‌شود (زمان، توکن، کاربر، اکشن، متد، کد HTTP، IP، زمان پاسخ).
- رویدادهای تجاری (create/update/delete account/plan/group) در `activity_log` ثبت می‌شوند.

---

## 🗄️ Migration لازم

```bash
sudo mysql -u root -p radius_panel < database/migration_api_access_log.sql
```

جدول جدید `api_access_log` را می‌سازد.

---

## 🔑 منطق دسترسی بر اساس نقش

| اکشن | ادمین | ریسلر |
|---|---|---|
| `list_accounts` | همه | فقط اکانت‌های خودش |
| `get_account` | همه | فقط اکانت خودش |
| `create_account` | ✓ | فقط تا سقف سهمیه (`user_quota`) |
| `update_account` | همه | فقط اکانت خودش |
| `toggle_account` | همه | فقط اکانت خودش |
| `delete_account` | ✓ | فقط اگر `can_delete_accounts=1` **و** اکانت خودش |
| `renew_account` | همه | فقط اکانت خودش + پلن خودش/عمومی |
| `list_plans` | همه | پلن خودش + پلن‌های ادمین |
| `create_plan` | ✓ | فقط اگر `can_manage_plans=1` |
| `list_groups` | همه | فقط گروه‌های خودش |
| `create_group` | ✓ | ✓ |
| `online_users` | همه | فقط کاربران تحت مالکیت خودش |
| `dashboard_stats` | آمار کل | آمار فقط اکانت‌های خودش |
| `traffic_report` | هر username | فقط username تحت مالکیت خودش |
| `get/save_account_attrs` | همه | فقط اکانت خودش |

---

## 🧪 نحوه تست

### ۱) لاگ دسترسی
```sql
SELECT u.username, a.action, a.method, a.http_code, a.success, a.created_at
FROM api_access_log a LEFT JOIN panel_users u ON u.id = a.panel_user_id
ORDER BY a.id DESC LIMIT 20;
```

### ۲) سناریوی ریسلر (تست ایزوله‌سازی)
با توکن یک ریسلر:
```bash
# باید فقط اکانت‌های خودش را ببیند
curl "http://server/api/rest.php?action=list_accounts&token=RESELLER_TOKEN"

# نباید بتواند اکانت دیگران را ببیند (باید 404 بدهد)
curl "http://server/api/rest.php?action=get_account&token=RESELLER_TOKEN&username=ADMIN_ACCOUNT"
```

### ۳) چک permission
ریسلری که `can_delete_accounts=0` دارد، با `delete_account` باید `403` بگیرد.

---

## 📦 فایل‌های تغییر یافته

| فایل | توضیح |
|---|---|
| `api/rest.php` | بازنویسی با چک مالکیت + RBAC + لاگ دسترسی |
| `api/api_helpers.php` | **جدید** — توابع کمکی API مستقل از session |
| `database/migration_api_access_log.sql` | **جدید** — جدول لاگ دسترسی |

(فایل قدیمی `api/rest.php.bak` فقط در نسخه‌ی sandbox بود و به خروجی اصلی اضافه نشده است.)
