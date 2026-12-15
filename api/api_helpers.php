<?php
/**
 * api/api_helpers.php
 * توابع کمکی مشترک برای REST API که مستقل از session/requireLogin کار می‌کنند.
 *
 * هدف: رفع مشکل قبلی که چند تابع هسته (logActivity, checkUserQuota و ...)
 * به دلیل عدم include صحیح `auth.php` و `account_helpers.php` در rest.php
 * تعریف نمی‌شدند و باعث Fatal Error می‌شدند.
 *
 * این فایل فقط به config/db وابسته است و هیچ session یا ریدایرکتی ندارد.
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/audit_log.php';

/**
 * ثبت رویداد در activity_log (نسخه‌ی API). منطق مشابه auth.php::logActivity
 * اما مستقل تعریف شده تا include شدن auth.php (که requireLogin دارد) لازم نباشد.
 */
function apiLogActivity(?int $actorId, ?string $actorUsername, string $action, ?string $targetType = null, ?int $targetId = null, ?string $details = null, ?array $before = null, ?array $after = null): void
{
    try {
        $pdo = getPanelDB();
        $pdo->prepare(
            'INSERT INTO activity_log (actor_id, actor_username, action, target_type, target_id, details, ip_address)
             VALUES (:a, :au, :ac, :tt, :ti, :d, :ip)'
        )->execute([
            'a'   => $actorId,
            'au'  => $actorUsername,
            'ac'  => $action,
            'tt'  => $targetType,
            'ti'  => $targetId,
            'd'   => $details,
            'ip'  => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('apiLogActivity failed: ' . $e->getMessage());
    }
    writeAuditEvent([
        'actor_id' => $actorId, 'actor_username' => $actorUsername,
        'actor_role' => $_SESSION['role'] ?? null, 'action' => $action,
        'target_type' => $targetType, 'target_id' => $targetId,
        'result' => in_array($action, ['login_failed', 'login_locked'], true) ? 'failure' : (in_array($action, ['access_denied', 'permission_denied'], true) ? 'denied' : 'success'),
        'source' => 'api', 'details' => ['legacy_details' => $details],
        'before' => $before, 'after' => $after,
    ]);
}

/**
 * ثبت درخواست API در جدول api_access_log.
 * در پایان هر درخواست فراخوانی می‌شود (register_shutdown یا به صورت دستی).
 */
function apiAccessLog(
    ?int $tokenId, ?int $userId, ?string $username, string $action,
    string $method, int $httpCode, bool $success, ?int $responseMs = null
): void {
    try {
        $pdo = getPanelDB();
        $pdo->prepare(
            'INSERT INTO api_access_log
             (api_token_id, panel_user_id, username, action, method, http_code, success, ip_address, user_agent, response_time_ms)
             VALUES (:t, :u, :un, :a, :m, :c, :s, :ip, :ua, :ms)'
        )->execute([
            't'   => $tokenId,
            'u'   => $userId,
            'un'  => $username,
            'a'   => $action,
            'm'   => $method,
            'c'   => $httpCode,
            's'   => $success ? 1 : 0,
            'ip'  => $_SERVER['REMOTE_ADDR'] ?? null,
            'ua'  => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            'ms'  => $responseMs,
        ]);
    } catch (Throwable $e) {
        error_log('apiAccessLog legacy insert failed: ' . $e->getMessage());
    }

    // Keep the tamper-evident audit path independent from the legacy access-log insert.
    writeAuditEvent([
        'actor_id' => $userId, 'actor_username' => $username,
        'actor_role' => $_SESSION['role'] ?? null, 'action' => 'api.' . $action,
        'result' => $success ? 'success' : ($httpCode === 403 ? 'denied' : 'failure'),
        'source' => 'api',
        'details' => ['method' => $method, 'http_code' => $httpCode, 'response_time_ms' => $responseMs, 'api_token_id' => $tokenId],
    ]);
}

/**
 * آیا کاربر فعلی (با role از session) ادمین است؟
 * در context API session به صورت دستی ست می‌شود.
 */
function apiIsAdmin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

/**
 * فیلتر مالکیت برای کوئری‌های اکانت.
 * ادمین: بدون فیلتر (همه). ریسلر/سایر: فقط owner_id خودش.
 *
 * @return array{sql: string, params: array}
 */
function apiOwnershipFilter(string $tableAlias = ''): array
{
    $prefix = $tableAlias ? $tableAlias . '.' : '';
    if (apiIsAdmin()) {
        return ['sql' => '1=1', 'params' => []];
    }
    return [
        'sql'    => $prefix . 'owner_id = :current_owner_id',
        'params' => ['current_owner_id' => $_SESSION['user_id'] ?? 0],
    ];
}

/**
 * بررسی مالکیت یک رکورد (اکانت) برای کاربر فعلی.
 * برای ادمین همیشه true؛ برای ریسلر فقط اگر owner_id با user_id برابر باشد.
 *
 * @return bool
 */
function apiCanAccessRecord(?int $ownerId): bool
{
    if (apiIsAdmin()) {
        return true;
    }
    return $ownerId !== null && (int) $ownerId === (int) ($_SESSION['user_id'] ?? 0);
}

/**
 * واکشی اطلاعات یک اکانت با در نظر گرفتن مالکیت.
 * اگر اکانت موجود نباشد یا ریسلر مالک آن نباشد، null برمی‌گرداند.
 *
 * @return array<string,mixed>|null
 */
function apiFindAccount(?int $id = null, ?string $username = null): ?array
{
    $db = getPanelDB();
    if ($id !== null) {
        $stmt = $db->prepare('SELECT * FROM accounts WHERE id = :id');
        $stmt->execute(['id' => $id]);
    } elseif ($username !== null) {
        $stmt = $db->prepare('SELECT * FROM accounts WHERE username = :u');
        $stmt->execute(['u' => $username]);
    } else {
        return null;
    }
    $acc = $stmt->fetch();
    if (!$acc) {
        return null;
    }
    // چک مالکیت
    if (!apiCanAccessRecord((int) $acc['owner_id'])) {
        return null;
    }
    return $acc;
}

/**
 * آیا کاربر فعلی اجازه‌ی ساخت/ویرایش پلن دارد؟
 * ادمین: همیشه yes. ریسلر: فقط اگر can_manage_plans فعال باشد.
 */
function apiCanManagePlans(): bool
{
    if (apiIsAdmin()) {
        return true;
    }
    $db = getPanelDB();
    $stmt = $db->prepare('SELECT can_manage_plans FROM panel_users WHERE id = :id');
    $stmt->execute(['id' => $_SESSION['user_id'] ?? 0]);
    return (bool) $stmt->fetchColumn();
}

/**
 * آیا کاربر فعلی اجازه‌ی حذف اکانت دارد؟
 * ادمین: همیشه yes. ریسلر: فقط اگر can_delete_accounts فعال باشد.
 */
function apiCanDeleteAccounts(): bool
{
    if (apiIsAdmin()) {
        return true;
    }
    $db = getPanelDB();
    $stmt = $db->prepare('SELECT can_delete_accounts FROM panel_users WHERE id = :id');
    $stmt->execute(['id' => $_SESSION['user_id'] ?? 0]);
    return (bool) $stmt->fetchColumn();
}

/**
 * سهمیه‌ی ساخت اکانت کاربر فعلی (برای ریسلرها).
 *
 * @return array{allowed: bool, used: int, quota: int|null}
 */
function apiCheckQuota(): array
{
    if (apiIsAdmin()) {
        return ['allowed' => true, 'used' => 0, 'quota' => null];
    }
    $db = getPanelDB();
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $stmt = $db->prepare('SELECT user_quota FROM panel_users WHERE id = :id');
    $stmt->execute(['id' => $uid]);
    $quota = $stmt->fetchColumn();
    $quota = ($quota === null || $quota === '') ? null : (int) $quota;

    $c = $db->prepare('SELECT COUNT(*) FROM accounts WHERE owner_id = :id');
    $c->execute(['id' => $uid]);
    $used = (int) $c->fetchColumn();

    return [
        'allowed' => $quota === null || $used < $quota,
        'used'    => $used,
        'quota'   => $quota,
    ];
}
