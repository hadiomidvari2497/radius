<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mfa.php';

if (isLoggedIn()) {
    header('Location: ' . APP_BASE_URL . '/index.php');
    exit;
}
$userId = (int)($_SESSION['mfa_pending_user_id'] ?? 0);
if ($userId <= 0 || empty($_SESSION['mfa_pending_started']) || time() - (int)$_SESSION['mfa_pending_started'] > 900) {
    unset($_SESSION['mfa_pending_user_id'], $_SESSION['mfa_pending_username'], $_SESSION['mfa_pending_started']);
    header('Location: ' . APP_BASE_URL . '/login.php');
    exit;
}

$activeCheck = getPanelDB()->prepare('SELECT id FROM panel_users WHERE id = :id AND is_active = 1');
$activeCheck->execute(['id' => $userId]);
if (!$activeCheck->fetchColumn()) {
    unset($_SESSION['mfa_pending_user_id'], $_SESSION['mfa_pending_username'], $_SESSION['mfa_pending_started']);
    header('Location: ' . APP_BASE_URL . '/login.php');
    exit;
}
$config = mfaGetUserConfig($userId);
if (!mfaHasPrimaryMethod($config)) {
    header('Location: ' . APP_BASE_URL . '/mfa_setup.php');
    exit;
}
$error = '';
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.';
    } elseif (!mfaLoginAttemptAllowed($userId)) {
        $error = 'به دلیل تلاش‌های ناموفق، ورود دومرحله‌ای موقتاً مسدود شده است.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'send_telegram') {
            $result = mfaSendLoginTelegramCode($userId);
            if ($result['ok']) $notice = 'کد ورود به تلگرام متصل‌شده ارسال شد.';
            else $error = (string)$result['error'];
        } elseif ($action === 'verify') {
            $method = (string)($_POST['method'] ?? '');
            $_SESSION['mfa_login_method'] = $method;
            $valid = mfaVerifyAndConsumeLoginFactor($userId, $method, (string)($_POST['code'] ?? ''));
            if ($valid && completeMfaLogin($userId)) {
                header('Location: ' . APP_BASE_URL . '/index.php');
                exit;
            }
            logActivity($userId, (string)($_SESSION['mfa_pending_username'] ?? ''), 'mfa_login_failed', 'panel_user', $userId, 'Failed method: ' . $method);
            $error = mfaLoginAttemptAllowed($userId)
                ? 'کد واردشده معتبر نیست یا قبلاً استفاده شده است.'
                : '۵ تلاش ناموفق انجام شد؛ ورود تا ۱۰ دقیقه مسدود شد.';
        }
    }
}
$remaining = mfaRecoveryCodesRemaining($userId);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>تأیید دومرحله‌ای | <?php echo e(APP_NAME); ?></title><link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/style.css"></head>
<body><div class="login-screen"><div class="login-card" style="max-width:500px">
<div class="login-brand"><h1><?php echo e(APP_NAME); ?></h1><p>تأیید دومرحله‌ای برای <?php echo e($_SESSION['mfa_pending_username'] ?? ''); ?></p></div>
<?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
<?php if ($notice): ?><div class="alert success"><?php echo e($notice); ?></div><?php endif; ?>
<p>برای تکمیل ورود یکی از روش‌های زیر را انتخاب کنید. کدهای بازیابی باقی‌مانده: <strong><?php echo $remaining; ?></strong></p>
<?php if (!empty($config['totp_enabled']) && !empty($config['totp_secret_enc'])): ?>
<form method="post" style="margin:16px 0"><?php echo csrfField(); ?><input type="hidden" name="action" value="verify"><input type="hidden" name="method" value="totp"><div class="form-group"><label class="form-label">کد Google Authenticator</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></div><button class="btn btn-primary" type="submit" style="width:100%;justify-content:center">تأیید با Google Authenticator</button></form>
<?php endif; ?>
<?php if (!empty($config['telegram_enabled']) && !empty($config['telegram_chat_id'])): ?>
<form method="post" style="margin:16px 0"><?php echo csrfField(); ?><input type="hidden" name="action" value="send_telegram"><button class="btn btn-secondary" type="submit" style="width:100%;justify-content:center">ارسال کد ورود به تلگرام</button></form>
<form method="post" style="margin:16px 0"><?php echo csrfField(); ?><input type="hidden" name="action" value="verify"><input type="hidden" name="method" value="telegram"><div class="form-group"><label class="form-label">کد تلگرام</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><button class="btn btn-primary" type="submit" style="width:100%;justify-content:center">تأیید کد تلگرام</button></form>
<?php endif; ?>
<?php if ($remaining > 0): ?>
<form method="post" style="margin:16px 0"><?php echo csrfField(); ?><input type="hidden" name="action" value="verify"><input type="hidden" name="method" value="recovery"><div class="form-group"><label class="form-label">کد بازیابی ۱۶ رقمی</label><input class="form-control" name="code" inputmode="numeric" maxlength="16" autocomplete="off" required></div><button class="btn btn-secondary" type="submit" style="width:100%;justify-content:center">استفاده از کد بازیابی</button></form>
<?php endif; ?>
<a href="<?php echo APP_BASE_URL; ?>/logout.php" class="btn btn-secondary" style="width:100%;justify-content:center">لغو و خروج</a>
</div></div></body></html>
