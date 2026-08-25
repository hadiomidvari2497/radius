<?php
/**
 * includes/functions.php
 * توابع کمکی مشترک در کل پروژه
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lang.php'; // i18n (باید قبل از jdf.php باشد)
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/jdf.php';
require_once __DIR__ . '/settings_helper.php';

/**
 * تولید توکن CSRF و ذخیره در سشن
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * بررسی توکن CSRF ارسالی فرم
 */
function verifyCsrf(string $token): bool
{
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * چاپ input مخفی CSRF برای استفاده در فرم‌ها
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

/**
 * تبدیل مگابایت به رشته‌ی خوانا (مثل 12.4 GB)
 */
function formatMB(?float $mb): string
{
    if ($mb === null) {
        return __('unlimited');
    }
    if ($mb >= 1024 * 1024) {
        return number_format($mb / (1024 * 1024), 2) . ' TB';
    }
    if ($mb >= 1024) {
        return number_format($mb / 1024, 2) . ' GB';
    }
    return number_format($mb, 0) . ' MB';
}

/**
 * تبدیل بایت به مگابایت (برای داده‌های radacct که بر اساس بایت/اکتت هستند)
 */
function bytesToMB(float $bytes): float
{
    return $bytes / 1048576;
}

/**
 * درصد مصرف (برای نوار پیشرفت در UI)
 */
function usagePercent(float $used, ?float $limit): int
{
    if ($limit === null || $limit <= 0) {
        return 0; // نامحدود
    }
    $percent = ($used / $limit) * 100;
    return (int) min(100, round($percent));
}

/**
 * فرمت تاریخ شمسی‌نما ساده (در صورت نیاز به تاریخ جلالی واقعی باید کتابخونه jdf اضافه شود)
 * فعلاً تاریخ میلادی با فرمت خوانا برمی‌گرداند.
 */
/**
 * فرمت تاریخ بر اساس تنظیمات سیستم (شمسی یا میلادی)
 */
function formatDate(?string $datetime): string
{
    if (empty($datetime) || $datetime === '0000-00-00 00:00:00') {
        return '-';
    }
    $ts = strtotime($datetime);
    if (!$ts) return '-';

    $useJalali = (getSetting('date_format') ?: 'gregorian') === 'jalali';
    if ($useJalali && function_exists('jalali_date')) {
        return jalali_date('Y/m/d H:i', $ts);
    }
    return date('Y-m-d H:i', $ts);
}

/**
 * محاسبه‌ی مجموع مصرف آپلود/دانلود یک اکانت از جدول radacct
 * (acctinputoctets = آپلود از دید کاربر، acctoutputoctets = دانلود از دید کاربر)
 *
 * @return array{upload_mb: float, download_mb: float}
 */
function calculateUsageFromRadacct(string $username, ?string $sinceDatetime = null): array
{
    $sql = 'SELECT
                COALESCE(SUM(acctinputoctets), 0)  AS total_input,
                COALESCE(SUM(acctoutputoctets), 0) AS total_output
            FROM radacct
            WHERE username = :username';
    $params = ['username' => $username];

    if ($sinceDatetime) {
        $sql .= ' AND acctstarttime >= :since';
        $params['since'] = $sinceDatetime;
    }

    $stmt = getRadiusDB()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();

    return [
        'upload_mb'   => bytesToMB((float) $row['total_input']),
        'download_mb' => bytesToMB((float) $row['total_output']),
    ];
}

/**
 * تعداد اکانت‌های ساخته شده توسط یک panel_user (برای چک کردن user_quota ریسلر)
 */
function countAccountsByOwner(int $ownerId): int
{
    $stmt = getPanelDB()->prepare('SELECT COUNT(*) AS c FROM accounts WHERE owner_id = :owner_id');
    $stmt->execute(['owner_id' => $ownerId]);
    return (int) $stmt->fetch()['c'];
}

/**
 * escape ساده برای خروجی HTML (میانبر پرتکرار)
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * ریدایرکت ساده با پیام flash (یک‌بار مصرف، از طریق سشن)
 */
function redirectWithMessage(string $url, string $message, string $type = 'success'): void
{
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type']    = $type;
    header('Location: ' . $url);
    exit;
}

/**
 * گرفتن و خالی کردن پیام flash (برای نمایش یک‌بار در صفحه‌ی بعد)
 */
function getFlashMessage(): ?array
{
    if (empty($_SESSION['flash_message'])) {
        return null;
    }
    $msg = ['message' => $_SESSION['flash_message'], 'type' => $_SESSION['flash_type'] ?? 'success'];
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
    return $msg;
}
