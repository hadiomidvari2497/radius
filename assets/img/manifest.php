<?php
/**
 * assets/img/manifest.php
 * نسخه‌ی داینامیک Web App Manifest. به‌جای manifest.json استاتیک از این فایل استفاده می‌شود
 * تا start_url و آیکون‌ها همیشه با APP_BASE_URL واقعی پروژه (هرجا نصب شده باشد) هماهنگ بمانند.
 */
require_once __DIR__ . '/../../config.php';

// i18n اختیاری: اگر سیستم زبان بارگذاری شده باشد از آن استفاده می‌کند،
// وگرنه مقدار پیش‌فرض استفاده می‌شود (تابع __() همیشه در دسترس نیست چون
// lang.php نیازمند اتصال دیتابیس است و برای یک درخواست manifest سبک لازم نیست).
$manifestDescription = 'پنل مدیریت RADIUS';
if (function_exists('__')) {
    $manifestDescription = __('radius_panel');
}

header('Content-Type: application/manifest+json; charset=utf-8');

$manifest = [
    'name'             => 'HD Radius',
    'short_name'       => 'HD Radius',
    'description'      => $manifestDescription,
    'start_url'        => APP_BASE_URL . '/index.php',
    'scope'            => APP_BASE_URL . '/',
    'display'          => 'standalone',
    'background_color' => '#0c1117',
    'theme_color'      => '#0c1117',
    'icons' => [
        ['src' => APP_BASE_URL . '/assets/img/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => APP_BASE_URL . '/assets/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
    ],
];

echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
