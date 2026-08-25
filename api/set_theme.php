<?php
/**
 * api/set_theme.php
 * ذخیره‌ی ترجیح تم (dark/light) هر کاربر در دیتابیس.
 * فراخوانی: POST با پارامتر theme=dark یا theme=light
 */

require_once __DIR__ . '/../includes/account_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed']);
    exit;
}

$theme = $_POST['theme'] ?? '';
if (!in_array($theme, ['dark', 'light'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => __('invalid_theme')]);
    exit;
}

try {
    getPanelDB()->prepare('UPDATE panel_users SET theme_pref = :theme WHERE id = :id')
        ->execute(['theme' => $theme, 'id' => $_SESSION['user_id']]);
    $_SESSION['theme_pref'] = $theme;
    echo json_encode(['ok' => true, 'theme' => $theme]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => __('save_error')]);
}
