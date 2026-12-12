<?php
/**
 * includes/account_helpers.php
 * منطق مرکزی مربوط به دسترسی Reseller/Admin به اکانت‌ها، quota، و مالکیت
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/permissions.php';

// تمام صفحاتی که این فایل را include می‌کنند، باید قبل از هر کوئری دیتابیس
// مطمئن شوند کاربر لاگین کرده است. این چک اینجا (در ابتدای include) قرار گرفته
// تا قبل از رسیدن به layout_header.php (که requireLogin را هم صدا می‌زند) اجرا شود؛
// بدون این خط، کدهای پردازشی POST/GET قبل از layout_header با $_SESSION['user_id']
// خالی اجرا می‌شدند و باعث Notice/Error می‌شدند به‌جای ریدایرکت تمیز به صفحه‌ی لاگین.
requireLogin();

/**
 * آیا کاربر فعلی اجازه دارد یک اکانت خاص را ببیند/ویرایش کند؟
 * ادمین: همیشه true
 * ریسلر: فقط اگر owner_id همان حساب برابر با خودش باشد
 */
function canAccessAccount(array $account): bool
{
    if (isAdmin()) {
        return true;
    }
    return (int) $account['owner_id'] === (int) $_SESSION['user_id'];
}

/**
 * آیا کاربر فعلی اجازه‌ی حذف یک اکانت را دارد؟
 * ادمین: همیشه بله
 * ریسلر: فقط اگر can_delete_accounts برایش فعال شده باشد (پیش‌فرض غیرفعال)
 */
function canDeleteAccounts(): bool
{
    if (isAdmin()) {
        return true;
    }
    $user = currentUser();
    return (bool) ($user['can_delete_accounts'] ?? false);
}

/**
 * آیا کاربر فعلی اجازه‌ی ساخت/ویرایش پلن دارد؟
 */
function canManagePlans(): bool
{
    if (isAdmin()) {
        return hasPermission('plans.manage');
    }
    $user = currentUser();
    return (bool) ($user['can_manage_plans'] ?? false);
}

/**
 * آیا ریسلر هنوز سهمیه‌ی ساخت اکانت جدید دارد؟
 * @return array{allowed: bool, used: int, quota: int|null}
 */
function checkUserQuota(): array
{
    $user = currentUser();
    if (isAdmin()) {
        return ['allowed' => true, 'used' => 0, 'quota' => null];
    }

    $quota = $user['user_quota'] !== null ? (int) $user['user_quota'] : null;
    $used  = countAccountsByOwner((int) $user['id']);

    return [
        'allowed' => $quota === null || $used < $quota,
        'used'    => $used,
        'quota'   => $quota,
    ];
}

/**
 * اضافه کردن شرط WHERE مناسب برای فیلتر اکانت‌ها بر اساس مالکیت.
 * اگر ادمین باشد، آرایه‌ی خالی برمی‌گرداند (یعنی بدون فیلتر).
 * اگر ریسلر باشد، شرط owner_id را برمی‌گرداند.
 *
 * @return array{sql: string, params: array}
 */
function ownershipFilter(string $tableAlias = ''): array
{
    $prefix = $tableAlias ? $tableAlias . '.' : '';
    if (isAdmin()) {
        return ['sql' => '1=1', 'params' => []];
    }
    return [
        'sql'    => $prefix . 'owner_id = :current_owner_id',
        'params' => ['current_owner_id' => $_SESSION['user_id']],
    ];
}

/**
 * لیست گروه‌های قابل‌انتخاب برای کاربر فعلی (فقط گروه‌های خودش)
 */
function getOwnGroups(): array
{
    $stmt = getPanelDB()->prepare('SELECT * FROM account_groups WHERE owner_id = :owner_id ORDER BY name');
    $stmt->execute(['owner_id' => $_SESSION['user_id']]);
    return $stmt->fetchAll();
}

/**
 * لیست پلن‌های قابل‌انتخاب برای کاربر فعلی.
 * ادمین: همه پلن‌های فعال را می‌بیند.
 * ریسلر: پلن‌های خودش + پلن‌های ادمینی که دسترسی آن‌ها صراحتاً برایش فعال شده است.
 */
function getAssignablePlans(): array
{
    if (isAdmin()) {
        $stmt = getPanelDB()->query(
            "SELECT p.*, pu.username AS owner_username
             FROM plans p JOIN panel_users pu ON pu.id = p.owner_id
             WHERE p.is_active = 1 ORDER BY p.name"
        );
        return $stmt->fetchAll();
    }

    // ریسلر فقط پلن‌های خودش و پلن‌های ادمینی را می‌بیند که به او واگذار شده‌اند.
    $stmt = getPanelDB()->prepare(
        "SELECT p.*, pu.username AS owner_username FROM plans p
         JOIN panel_users pu ON pu.id = p.owner_id
         WHERE p.is_active = 1 AND (p.owner_id = :uid OR EXISTS (
             SELECT 1 FROM reseller_plan_access rpa WHERE rpa.reseller_id = :rid AND rpa.plan_id = p.id
         )) ORDER BY p.name"
    );
    $stmt->execute(['uid' => $_SESSION['user_id'], 'rid' => $_SESSION['user_id']]);
    return $stmt->fetchAll();
}

function canUsePlan(int $planId): bool
{
    if ($planId <= 0) return false;
    if (isAdmin()) {
        $stmt = getPanelDB()->prepare('SELECT id FROM plans WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $planId]);
        return (bool) $stmt->fetchColumn();
    }
    $stmt = getPanelDB()->prepare(
        "SELECT p.id FROM plans p JOIN panel_users owner ON owner.id=p.owner_id JOIN roles owner_role ON owner_role.id=owner.role_id
         WHERE p.id=:pid AND p.is_active=1 AND (p.owner_id=:uid OR (owner_role.name='admin' AND EXISTS (
             SELECT 1 FROM reseller_plan_access rpa WHERE rpa.reseller_id=:rid AND rpa.plan_id=p.id
         )))"
    );
    $stmt->execute(['pid'=>$planId,'uid'=>$_SESSION['user_id'],'rid'=>$_SESSION['user_id']]);
    return (bool) $stmt->fetchColumn();
}

/**
 * تعیین وضعیت یک اکانت بر اساس مصرف و تاریخ انقضا (بدون ذخیره؛ صرفا برای نمایش لحظه‌ای)
 * این برای نمایش realtime در صفحه است؛ به‌روزرسانی واقعی status در دیتابیس توسط cron انجام می‌شود.
 */
function computeEffectiveStatus(array $account): string
{
    if ($account['status'] === 'disabled') {
        return 'disabled';
    }
    if (!empty($account['plan_expires_at']) && strtotime($account['plan_expires_at']) < time()) {
        return 'expired';
    }

    $plan = $account['_plan'] ?? null;
    if ($plan) {
        $usedTotal = (float) $account['used_upload_mb'] + (float) $account['used_download_mb'];
        $limitTotal = $plan['total_limit_mb'] ?? null;
        if ($limitTotal !== null && $usedTotal >= $limitTotal) {
            return 'suspended'; // سقف حجم پر شده
        }
        if ($plan['upload_limit_mb'] !== null && $account['used_upload_mb'] >= $plan['upload_limit_mb']) {
            return 'suspended';
        }
        if ($plan['download_limit_mb'] !== null && $account['used_download_mb'] >= $plan['download_limit_mb']) {
            return 'suspended';
        }
    }

    return $account['status'];
}
