<?php
/**
 * config.php
 * تنظیمات اصلی پروژه. این فایل باید قبل از هر فایل دیگری include شود.
 */

// ---------------------------------------------------------------------
// بارگذاری فایل .env (در صورت وجود)
// ---------------------------------------------------------------------
$envFile = __DIR__ . '/.env';
if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $key = trim($parts[0]);
            $value = trim($parts[1]);
            if (!getenv($key)) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}

// ---------------------------------------------------------------------
// تنظیمات دیتابیس پنل (panel_users, accounts, plans, ...)
// ---------------------------------------------------------------------
define('PANEL_DB_HOST', 'localhost');
define('PANEL_DB_NAME', 'radius_panel');
define('PANEL_DB_USER', 'radius');
define('PANEL_DB_PASS', getenv('PANEL_DB_PASS') ?: 'Hadi@2497');

// ---------------------------------------------------------------------
// تنظیمات دیتابیس RADIUS (radcheck, radacct, radusergroup, nas, ...)
// ---------------------------------------------------------------------
define('RADIUS_DB_HOST', 'localhost');
define('RADIUS_DB_NAME', 'radius');
define('RADIUS_DB_USER', 'radius');
define('RADIUS_DB_PASS', getenv('RADIUS_DB_PASS') ?: 'Hadi@2497');

// ---------------------------------------------------------------------
// تنظیمات عمومی
// ---------------------------------------------------------------------
define('APP_NAME', 'HD Radius');
define('APP_TIMEZONE', 'Asia/Tehran');
define('APP_BASE_URL', ''); // اگر مسیر نصب فرق دارد تغییرش بده

$appEnv = getenv('APP_ENV') ?: 'production';
if ($appEnv === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

date_default_timezone_set(APP_TIMEZONE);

// شروع سشن با تنظیمات امن‌تر کوکی
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
