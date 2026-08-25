<?php
/**
 * includes/lang.php
 * سیستم بین‌المللی‌سازی (i18n) — پشتیبانی از زبان فارسی (fa) و انگلیسی (en).
 *
 * این فایل یک لایه‌ی ترجمه‌ی سبک اما کامل فراهم می‌کند:
 *   - تعیین زبان جاری: Session → تنظیمات کاربر (lang_pref) → پیش‌فرض (fa).
 *   - تابع __() برای ترجمه‌ی رشته‌ها با پشتیبانی از placeholder.
 *   - توابع langDir() و langTag() و langLabel() برای جهت و برچسب HTML.
 *
 * فایل‌های زبان در includes/lang/{fa,en}.php قرار دارند و یک آرایه‌ی
 * `return [...]` برمی‌گردانند.
 */

const SUPPORTED_LANGS = ['fa', 'en'];
const DEFAULT_LANG = 'fa';

$GLOBALS['__lang_cache'] = [];

/**
 * زبان ترجیحی ذخیره‌شده در دیتابیس برای کاربر لاگین‌شده (اگر ستون lang_pref موجود باشد).
 * این تابع فقط در صورت لاگین بودن و وجود جدول/ستون، مقدار برمی‌گرداند.
 */
function userLangPref(): ?string
{
    static $pref = false; // false = هنوز نخوانده‌ایم
    if ($pref !== false) {
        return $pref;
    }
    $pref = null;
    if (!empty($_SESSION['user_id'])) {
        try {
            // تشخیص امن وجود ستون lang_pref
            $pdo = getPanelDB();
            $cols = $pdo->query("SHOW COLUMNS FROM panel_users LIKE 'lang_pref'")->fetchAll();
            if ($cols) {
                $stmt = $pdo->prepare('SELECT lang_pref FROM panel_users WHERE id = :id');
                $stmt->execute(['id' => $_SESSION['user_id']]);
                $v = $stmt->fetchColumn();
                if ($v && in_array($v, SUPPORTED_LANGS, true)) {
                    $pref = $v;
                }
            }
        } catch (Throwable $e) {
            // در صورت نبود جدول/ستون، بی‌صدا نادیده بگیر
            $pref = null;
        }
    }
    return $pref;
}

/**
 * تعیین زبان جاری.
 * اولویت: Session → کاربر لاگین‌شده (lang_pref) → پیش‌فرض (fa).
 */
function currentLang(): string
{
    if (!empty($_SESSION['lang']) && in_array($_SESSION['lang'], SUPPORTED_LANGS, true)) {
        return $_SESSION['lang'];
    }
    $pref = userLangPref();
    if ($pref) {
        return $pref;
    }
    return DEFAULT_LANG;
}

/**
 * تنظیم/تغییر زبان جاری و ذخیره در Session (و در صورت لاگین، دیتابیس).
 */
function setCurrentLang(string $lang): string
{
    $lang = in_array($lang, SUPPORTED_LANGS, true) ? $lang : DEFAULT_LANG;
    $_SESSION['lang'] = $lang;

    // در صورت لاگین، در دیتابیس هم ذخیره می‌کنیم (در صورت وجود ستون)
    if (!empty($_SESSION['user_id'])) {
        try {
            $pdo = getPanelDB();
            $cols = $pdo->query("SHOW COLUMNS FROM panel_users LIKE 'lang_pref'")->fetchAll();
            if ($cols) {
                $pdo->prepare('UPDATE panel_users SET lang_pref = :l WHERE id = :id')
                    ->execute(['l' => $lang, 'id' => $_SESSION['user_id']]);
            }
        } catch (Throwable $e) {
            // نادیده بگیر
        }
    }

    return $lang;
}

/**
 * بارگذاری فایل زبان (یک‌بار در هر درخواست، با کش).
 *
 * @return array<string,string>
 */
function loadLang(string $lang): array
{
    if (isset($GLOBALS['__lang_cache'][$lang])) {
        return $GLOBALS['__lang_cache'][$lang];
    }

    $file = __DIR__ . '/lang/' . $lang . '.php';
    $translations = is_file($file) ? (require $file) : [];

    // fallback: کلیدهای ناقص از فارسی پر می‌شوند.
    if ($lang !== DEFAULT_LANG) {
        $baseFile = __DIR__ . '/lang/' . DEFAULT_LANG . '.php';
        $base = is_file($baseFile) ? (require $baseFile) : [];
        $translations = array_merge($base, $translations);
    }

    $GLOBALS['__lang_cache'][$lang] = $translations;
    return $translations;
}

/**
 * تابع ترجمه‌ی اصلی.
 *   __('key')                → متن ترجمه‌شده
 *   __('key', ['a' => 1])    → جایگزینی :a
 *
 * @param string              $key
 * @param array<string,mixed> $params
 * @param string|null         $lang
 */
function __(string $key, array $params = [], ?string $lang = null): string
{
    $lang = $lang ?: currentLang();
    $translations = loadLang($lang);
    $text = $translations[$key] ?? $key; // کلید ناشناخته: خود کلید برگردانده می‌شود

    if ($params !== []) {
        foreach ($params as $name => $value) {
            $text = str_replace(':' . $name, (string) $value, $text);
        }
    }

    return $text;
}

/**
 * میانبر: ترجمه + escape امن برای HTML.
 */
function __e(string $key, array $params = [], ?string $lang = null): string
{
    return htmlspecialchars(__($key, $params, $lang), ENT_QUOTES, 'UTF-8');
}

/**
 * برچسب زبان برای تگ <html lang="...">.
 */
function langTag(): string
{
    return currentLang() === 'fa' ? 'fa' : 'en';
}

/**
 * جهت متن برای تگ <html dir="...">.
 */
function langDir(): string
{
    return currentLang() === 'fa' ? 'rtl' : 'ltr';
}

/**
 * برچسب نمایشی زبان جاری (برای سوییچر).
 */
function langLabel(): string
{
    return currentLang() === 'fa' ? 'فارسی' : 'English';
}
