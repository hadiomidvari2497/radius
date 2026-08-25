<?php
/**
 * api/set_lang.php
 * تغییر زبان جاری کاربر (fa/en) — هم برای صفحه لاگین و هم برای کاربر لاگین‌شده.
 *
 * فراخوانی:
 *   POST /api/set_lang.php  { "lang": "en" }   (JSON body)
 *   GET  /api/set_lang.php?lang=en
 *
 * پاسخ JSON: { "success": true, "lang": "en" }
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/lang.php';

header('Content-Type: application/json; charset=utf-8');

$input = json_decode(file_get_contents('php://input'), true);
$lang = $_GET['lang'] ?? ($_POST['lang'] ?? ($input['lang'] ?? ''));

$lang = setCurrentLang((string) $lang);

echo json_encode(['success' => true, 'lang' => $lang, 'dir' => langDir()], JSON_UNESCAPED_UNICODE);
exit;
