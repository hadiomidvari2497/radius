<?php
/**
 * includes/auth.php
 * مدیریت لاگین، سشن، و کنترل دسترسی بر اساس نقش (admin / reseller)
 */

require_once __DIR__ . '/db.php';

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
    return isLoggedIn() && $_SESSION['role'] === 'admin';
}

/**
 * آیا کاربر فعلی ریسلر است؟
 */
function isReseller(): bool
{
    return isLoggedIn() && $_SESSION['role'] === 'reseller';
}

/**
 * تلاش برای لاگین. در صورت موفقیت true برمی‌گرداند و سشن را می‌سازد.
 */
function attemptLogin(string $username, string $password): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if (empty($_SESSION['login_attempts'][$ip])) {
        $_SESSION['login_attempts'][$ip] = ['count' => 0, 'first_attempt' => time()];
    }

    $attempts = &$_SESSION['login_attempts'][$ip];

    if ($attempts['count'] >= 5 && (time() - $attempts['first_attempt']) < 300) {
        logActivity(null, $username, 'login_locked', 'panel_user', null, __('login_locked'));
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
        $attempts['count']++;
        logActivity(null, $username, 'login_failed', 'panel_user', null, __('login_failed'));
        return false;
    }

    unset($_SESSION['login_attempts'][$ip]);

    session_regenerate_id(true);

    $_SESSION['user_id']  = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role']     = $user['role_name'];
    $_SESSION['full_name'] = $user['full_name'];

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
    session_destroy();
}

/**
 * ثبت یک رکورد در activity_log
 */
function logActivity(
    ?int $actorId,
    ?string $actorUsername,
    string $action,
    ?string $targetType = null,
    ?int $targetId = null,
    ?string $details = null,
    array $metadata = [],
    ?string $severity = null,
    ?string $outcome = null
): void {
    try {
        static $requestId = null;
        if ($requestId === null) {
            $requestId = bin2hex(random_bytes(16));
        }

        $sensitiveKey = static function (string $key): bool {
            return (bool) preg_match('/password|passwd|token|secret|authorization|cookie|credential|community|private.?key|api.?key/i', $key);
        };
        $sanitize = static function ($value, int $depth = 0) use (&$sanitize, $sensitiveKey) {
            if ($depth > 5) {
                return '[depth-limited]';
            }
            if (!is_array($value)) {
                if (is_string($value)) {
                    return mb_substr($value, 0, 1000);
                }
                if (is_scalar($value) || $value === null) {
                    return $value;
                }
                return gettype($value);
            }
            $clean = [];
            foreach ($value as $key => $item) {
                $name = (string) $key;
                $clean[$name] = $sensitiveKey($name) ? '[redacted]' : $sanitize($item, $depth + 1);
            }
            return $clean;
        };

        $metadataJson = $metadata !== []
            ? json_encode($sanitize($metadata), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        $requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $requestUri = is_string($requestUri) ? mb_substr($requestUri, 0, 255) : null;
        $method = mb_substr((string) ($_SERVER['REQUEST_METHOD'] ?? 'CLI'), 0, 10);
        $userAgent = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $ip = mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $role = mb_substr((string) ($_SESSION['role'] ?? 'system'), 0, 30);

        if ($outcome === null) {
            $outcome = in_array($action, ['login_failed', 'login_locked', 'login_denied', 'permission_denied'], true)
                ? 'failure' : 'success';
        }
        if ($severity === null) {
            $severity = $outcome === 'failure' ? 'warning' : 'info';
        }
        if (!in_array($outcome, ['success', 'failure'], true)) {
            $outcome = 'success';
        }
        if (!in_array($severity, ['info', 'warning', 'critical'], true)) {
            $severity = 'info';
        }

        $stmt = getPanelDB()->prepare(
            'INSERT INTO activity_log
                (actor_id, actor_username, actor_role, action, target_type, target_id, details,
                 metadata_json, ip_address, request_method, request_uri, user_agent, severity, outcome, request_id)
             VALUES
                (:actor_id, :actor_username, :actor_role, :action, :target_type, :target_id, :details,
                 :metadata_json, :ip, :request_method, :request_uri, :user_agent, :severity, :outcome, :request_id)'
        );
        $stmt->execute([
            'actor_id' => $actorId,
            'actor_username' => $actorUsername,
            'actor_role' => $role,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'details' => $details !== null ? mb_substr($details, 0, 4000) : null,
            'metadata_json' => $metadataJson,
            'ip' => $ip !== '' ? $ip : null,
            'request_method' => $method,
            'request_uri' => $requestUri,
            'user_agent' => $userAgent !== '' ? $userAgent : null,
            'severity' => $severity,
            'outcome' => $outcome,
            'request_id' => $requestId,
        ]);
    } catch (PDOException $e) {
        // Keep legacy logging operational if the enrichment migration has not run yet.
        try {
            $stmt = getPanelDB()->prepare(
                'INSERT INTO activity_log (actor_id, actor_username, action, target_type, target_id, details, ip_address)
                 VALUES (:actor_id, :actor_username, :action, :target_type, :target_id, :details, :ip)'
            );
            $stmt->execute([
                'actor_id' => $actorId,
                'actor_username' => $actorUsername,
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'details' => $details,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        } catch (PDOException $fallbackError) {
            error_log('Activity log insert failed: ' . $fallbackError->getMessage());
        }
        error_log('Enhanced activity log insert failed: ' . $e->getMessage());
    }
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
