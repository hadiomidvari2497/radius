# HD Radius REST API v1

تمامی endpoint ها با **توکن API** احراز هویت می‌شوند.  
توکن را از پنل مدیریت → API Tokens بسازید.

## احراز هویت (۳ روش)

```
۱. Query string:  ?token=YOUR_API_TOKEN
۲. Header:        Authorization: Bearer YOUR_API_TOKEN
۳. JSON body:     { "token": "YOUR_API_TOKEN", "action": "..." }
```

## Endpoint ها

### اکانت‌ها (Accounts)

| action | method | توضیح |
|--------|--------|-------|
| `list_accounts` | GET/POST | لیست اکانت‌ها (با pagination و فیلتر) |
| `get_account` | GET/POST | جزئیات یک اکانت |
| `create_account` | POST | ساخت اکانت جدید |
| `update_account` | POST | ویرایش اکانت (نام، موبایل، رمز، گروه، وضعیت) |
| `toggle_account` | POST | فعال/غیرفعال کردن اکانت |
| `delete_account` | POST | حذف اکانت |
| `renew_account` | POST | تمدید اکانت با پلن جدید |

### پلن‌ها (Plans)

| action | method | توضیح |
|--------|--------|-------|
| `list_plans` | GET/POST | لیست پلن‌ها |
| `get_plan` | GET/POST | جزئیات یک پلن |
| `create_plan` | POST | ساخت پلن جدید |

### گروه‌ها (Groups)

| action | method | توضیح |
|--------|--------|-------|
| `list_groups` | GET/POST | لیست گروه‌های اکانت |
| `create_group` | POST | ساخت گروه جدید |

### گزارش‌ها و آمار

| action | method | توضیح |
|--------|--------|-------|
| `online_users` | GET/POST | کاربران آنلاین |
| `dashboard_stats` | GET/POST | آمار کلی (تعداد اکانت، فعال، آنلاین) |
| `traffic_report` | GET/POST | مصرف ترافیک یک کاربر |
| `my_quota` | GET/POST | سهمیه کاربر جاری |

---

## مثال‌ها (curl)

### ساخت اکانت
```bash
curl -X POST https://your-domain.com/api/rest.php \
  -H "Content-Type: application/json" \
  -d '{
    "action": "create_account",
    "token": "YOUR_TOKEN",
    "username": "testuser",
    "password": "123456",
    "full_name": "Test User",
    "plan_id": 1
  }'
```

### لیست اکانت‌ها
```bash
curl "https://your-domain.com/api/rest.php?action=list_accounts&token=YOUR_TOKEN&q=test&page=1&per_page=20"
```

### تمدید اکانت
```bash
curl -X POST https://your-domain.com/api/rest.php \
  -H "Content-Type: application/json" \
  -d '{
    "action": "renew_account",
    "token": "YOUR_TOKEN",
    "username": "testuser",
    "plan_id": 2
  }'
```

### تغییر وضعیت اکانت (فعال/غیرفعال)
```bash
curl -X POST https://your-domain.com/api/rest.php \
  -H "Content-Type: application/json" \
  -d '{
    "action": "toggle_account",
    "token": "YOUR_TOKEN",
    "username": "testuser"
  }'
```

### ویرایش اکانت
```bash
curl -X POST https://your-domain.com/api/rest.php \
  -H "Content-Type: application/json" \
  -d '{
    "action": "update_account",
    "token": "YOUR_TOKEN",
    "username": "testuser",
    "full_name": "New Name",
    "password": "newpassword",
    "mobile": "09121234567",
    "group_id": 2,
    "status": "active"
  }'
```

## پاسخ‌ها

همه پاسخ‌ها به فرمت JSON هستند:

```json
// موفقیت
{ "success": true, "account_id": 5, "username": "testuser" }

// خطا
{ "success": false, "error": "Username already exists." }
```
