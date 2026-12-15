<?php
/**
 * includes/permissions.php
 * مدیریت سیستم گروه‌های دسترسی (Permission Groups) برای ادمین‌ها.
 *
 * نکته‌ی مهم: این سیستم فقط برای role=admin معناداره. ریسلرها سیستم دسترسی
 * جداگانه‌ی خودشان را دارند (user_quota / can_manage_plans / can_delete_accounts
 * در account_helpers.php) که دست‌نخورده باقی مانده.
 *
 * گروه id=1 همیشه «Super Admin» است: سیستمی، غیرقابل‌حذف، همیشه همه‌ی دسترسی‌ها را دارد.
 */

require_once __DIR__ . '/auth.php';

const SUPER_ADMIN_GROUP_ID = 1;

/**
 * آیا کاربر فعلی عضو گروه Super Admin است؟
 * (این افراد محدودیتی ندارند و همیشه true برمی‌گردد، چه ریسلر باشند چه ادمین معمولی -
 *  هرچند در عمل فقط ادمین‌ها permission_group_id دارند)
 */
function isSuperAdmin(): bool
{
    if (!isAdmin()) {
        return false;
    }
    $user = currentUser();
    return (int) ($user['permission_group_id'] ?? 0) === SUPER_ADMIN_GROUP_ID;
}

/**
 * آیا کاربر فعلی یک مجوز خاص را دارد؟
 * ریسلرها از این تابع استفاده نمی‌کنند (آن‌ها سیستم دسترسی جدای خودشان را دارند)؛
 * برای آن‌ها این تابع همیشه false برمی‌گرداند مگر این‌که صراحتاً admin باشند.
 */
function hasPermission(string $permKey): bool
{
    if (!isAdmin()) {
        return false;
    }
    if (isSuperAdmin()) {
        return true;
    }

    static $cache = null;
    if ($cache === null) {
        $user = currentUser();
        $groupId = (int) ($user['permission_group_id'] ?? 0);
        if ($groupId <= 0) {
            $cache = [];
        } else {
            $stmt = getPanelDB()->prepare(
                'SELECT p.perm_key
                 FROM permission_group_items gi
                 JOIN permissions p ON p.id = gi.permission_id
                 WHERE gi.group_id = :gid'
            );
            $stmt->execute(['gid' => $groupId]);
            $cache = array_column($stmt->fetchAll(), 'perm_key');
        }
    }

    return in_array($permKey, $cache, true);
}

/**
 * اگر کاربر فعلی مجوز مشخصی را ندارد، دسترسی را با خطای 403 رد کن.
 */
function requirePermission(string $permKey): void
{
    requireLogin();
    if (!hasPermission($permKey)) {
        writeAuditEvent([
            'actor_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
            'actor_username' => $_SESSION['username'] ?? null,
            'actor_role' => $_SESSION['role'] ?? null,
            'action' => 'permission_denied',
            'target_type' => 'permission',
            'target_id' => $permKey,
            'result' => 'denied',
            'source' => 'panel',
            'details' => [
                'path' => mb_substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 500),
                'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            ],
        ]);
        http_response_code(403);
        die(__('forbidden_permission'));
    }
}

/**
 * لیست تمام مجوزهای تعریف‌شده در سیستم، دسته‌بندی‌شده بر اساس category
 */
function getAllPermissionsGrouped(): array
{
    $rows = getPanelDB()->query('SELECT * FROM permissions ORDER BY category, id')->fetchAll();
    $grouped = [];
    foreach ($rows as $row) {
        $grouped[$row['category']][] = $row;
    }
    return $grouped;
}

/**
 * لیست permission_key هایی که یک گروه خاص دارد (برای پر کردن چک‌باکس‌ها هنگام ویرایش)
 */
function getGroupPermissionKeys(int $groupId): array
{
    $stmt = getPanelDB()->prepare(
        'SELECT p.perm_key FROM permission_group_items gi
         JOIN permissions p ON p.id = gi.permission_id
         WHERE gi.group_id = :gid'
    );
    $stmt->execute(['gid' => $groupId]);
    return array_column($stmt->fetchAll(), 'perm_key');
}
