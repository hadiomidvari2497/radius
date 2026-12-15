<?php
/**
 * includes/auth.php
 * مدیریت لاگین، سشن، و کنترل دسترسی بر اساس نقش (admin / reseller)
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/audit_log.php';
require_once __DIR__ . '/security_headers.php';
require_once __DIR__ . '/login_rate_limiter.php';

/**
 * آیا کاربر لاگین کرده است؟
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * اگر لاگین نکرده، به صفحه‌ی لاگین هدایت کن
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: ' . APP_BASE_URL . '/login.php');
        exit;
    }

    // Revalidate the session against the active database account on every protected request.
    $user = currentUser();
    if ($user === null) {
        logoutUser();
        header('Location: ' . APP_BASE_URL . '/login.php');
        exit;
    }

    // Do not trust role/name values cached in the session after an administrator changes them.
    $_SESSION['role'] = $user['role_name'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['full_name'] = $user['full_name'];
}

/**
 * اگر کاربر ادمین نیست، دسترسی را رد کن (403)
 */
function requireAdmin(): void
{
    requireLogin();
    if ($_SESSION['role'] !== 'admin') {
        http_response_code(403);
        die(__('forbidden_admin_only'));
    }
}

/**
 * دریافت اطلاعات کامل کاربر فعلی پنل (از دیتابیس، نه فقط سشن)
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }
    static $user = null;
    if ($user === null) {
        $stmt = getPanelDB()->prepare(
            'SELECT pu.*, r.name AS role_name
             FROM panel_users pu
             JOIN roles r ON r.id = pu.role_id
             WHERE pu.id = :id AND pu.is_active = 1'
        );
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
    }
    return $user;
}

/**
 * آیا کاربر فعلی ادمین است؟
 */
function isAdmin(): bool
{
    $user = currentUser();
    return $user !== null && ($user['role_name'] ?? '') === 'admin';
}

/**
 * آیا کاربر فعلی ریسلر است؟
 */
function isReseller(): bool
{
    $user = currentUser();
    return $user !== null && ($user['role_name'] ?? '') === 'reseller';
}

/**
 * تلاش برای لاگین. در صورت موفقیت true برمی‌گرداند و سشن را می‌سازد.
 */
function attemptLogin(string $username, string $password): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    // The persistent limiter is shared across browser sessions and PHP workers.
    // If its storage is unavailable, fail closed rather than silently disabling throttling.
    try {
        if (loginRateLimitIsBlocked($ip, $username)) {
            logActivity(null, $username, 'login_locked', 'panel_user', null, __('login_locked'));
            return false;
        }
    } catch (Throwable $e) {
        error_log('Login rate-limit check failed: ' . $e->getMessage());
        return false;
    }

    $stmt = getPanelDB()->prepare(
        'SELECT pu.*, r.name AS role_name
         FROM panel_users pu
         JOIN roles r ON r.id = pu.role_id
         WHERE pu.username = :username AND pu.is_active = 1'
    );
    $stmt->execute(['username' => $username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        try {
            loginRateLimitRecordFailure($ip, $username);
        } catch (Throwable $e) {
            error_log('Login rate-limit update failed: ' . $e->getMessage());
        }
        logActivity(null, $username, 'login_failed', 'panel_user', null, __('login_failed'));
        return false;
    }

    try {
        loginRateLimitClearIdentity($ip, $username);
    } catch (Throwable $e) {
        error_log('Login rate-limit cleanup failed: ' . $e->getMessage());
    }

    session_regenerate_id(true);

    $_SESSION['user_id']  = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role']     = $user['role_name'];
    $_SESSION['full_name'] = $user['full_name'];

    // Rotate the pre-authentication CSRF token along with the session identifier.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $update = getPanelDB()->prepare(
        'UPDATE panel_users SET last_login_at = NOW(), last_login_ip = :ip WHERE id = :id'
    );
    $update->execute([
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        'id' => $user['id'],
    ]);

    logActivity($user['id'], $user['username'], 'login_success', 'panel_user', $user['id'], null);

    return true;
}

/**
 * خروج از سیستم
 */
function logoutUser(): void
{
    if (isLoggedIn()) {
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'logout', 'panel_user', $_SESSION['user_id'], null);
    }
    $_SESSION = [];

    // Expire the browser cookie as well as destroying the server-side session.
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $cookie['path'] ?: '/',
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'] ?? 'Lax',
    ]);

    session_destroy();
}

/**
 * ثبت یک رکورد در activity_log
 */
function logActivity(?int $actorId, ?string $actorUsername, string $action, ?string $targetType = null, ?int $targetId = null, ?string $details = null, ?array $before = null, ?array $after = null): void
{
    try {
        $stmt = getPanelDB()->prepare(
            'INSERT INTO activity_log (actor_id, actor_username, action, target_type, target_id, details, ip_address)
             VALUES (:actor_id, :actor_username, :action, :target_type, :target_id, :details, :ip)'
        );
        $stmt->execute([
            'actor_id'       => $actorId,
            'actor_username' => $actorUsername,
            'action'         => $action,
            'target_type'    => $targetType,
            'target_id'      => $targetId,
            'details'        => $details,
            'ip'             => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (PDOException $e) {
        error_log('Activity log insert failed: ' . $e->getMessage());
    }
    writeAuditEvent([
        'actor_id' => $actorId, 'actor_username' => $actorUsername,
        'actor_role' => $_SESSION['role'] ?? null, 'action' => $action,
        'target_type' => $targetType, 'target_id' => $targetId,
        'result' => in_array($action, ['login_failed', 'login_locked'], true) ? 'failure' : (in_array($action, ['access_denied', 'permission_denied'], true) ? 'denied' : 'success'),
        'source' => 'panel', 'details' => ['legacy_details' => $details],
        'before' => $before, 'after' => $after,
    ]);
}

/**
 * لیست شناسه‌ی (id) خود کاربر فعلی + همه‌ی زیرمجموعه‌هایش (در صورت ادمین بودن لازم نیست،
 * چون ادمین به همه دسترسی دارد). برای ریسلر معمولاً فقط خودش است (ریسلرها زیرمجموعه ندارند
 * در نسخه فعلی) اما این تابع برای توسعه‌ی آینده (مثل sub-reseller) از الان آماده نگه داشته شده.
 */
function ownedPanelUserIds(): array
{
    if (isAdmin()) {
        return []; // یعنی بدون فیلتر owner - همه چیز دیده می‌شود
    }
    return [$_SESSION['user_id']];
}
