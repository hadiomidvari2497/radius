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
if (mfaHasPrimaryMethod($config)) {
    header('Location: ' . APP_BASE_URL . '/mfa_verify.php');
    exit;
}

$error = '';
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'prepare_totp') {
            $_SESSION['mfa_pending_totp_secret'] = mfaGenerateTotpSecret();
            $notice = 'کلید اختصاصی تولید شد. آن را در Google Authenticator به‌صورت دستی وارد کنید.';
        } elseif ($action === 'confirm_totp') {
            $secret = (string)($_SESSION['mfa_pending_totp_secret'] ?? '');
            $step = $secret !== '' ? mfaMatchTotpStep($secret, (string)($_POST['code'] ?? '')) : null;
            if ($step === null) {
                $error = 'کد Google Authenticator معتبر نیست. ساعت تلفن همراه را بررسی کنید.';
            } else {
                mfaEnableTotpSecret($userId, $secret, $step);
                unset($_SESSION['mfa_pending_totp_secret']);
                $_SESSION['mfa_recovery_codes_once'] = mfaGenerateRecoveryCodes($userId);
                logActivity($userId, (string)($_SESSION['mfa_pending_username'] ?? ''), 'mfa_totp_enabled', 'panel_user', $userId, 'TOTP enrolled.');
                if (!completeMfaLogin($userId)) {
                    $error = 'حساب کاربری دیگر فعال نیست؛ دوباره وارد شوید.';
                } else {
                    header('Location: ' . APP_BASE_URL . '/pages/security.php?show_recovery=1');
                    exit;
                }
            }
        } elseif ($action === 'send_telegram_link') {
            $result = mfaBeginTelegramLink($userId, (string)($_POST['chat_id'] ?? ''));
            if ($result['ok']) $notice = 'کد اتصال به تلگرام ارسال شد؛ کد را در همین صفحه وارد کنید.';
            else $error = (string)$result['error'];
        } elseif ($action === 'confirm_telegram_link') {
            if (mfaConfirmTelegramLink($userId, (string)($_POST['code'] ?? ''))) {
                $_SESSION['mfa_recovery_codes_once'] = mfaGenerateRecoveryCodes($userId);
                logActivity($userId, (string)($_SESSION['mfa_pending_username'] ?? ''), 'mfa_telegram_enabled', 'panel_user', $userId, 'Telegram enrolled.');
                if (!completeMfaLogin($userId)) {
                    $error = 'حساب کاربری دیگر فعال نیست؛ دوباره وارد شوید.';
                } else {
                    header('Location: ' . APP_BASE_URL . '/pages/security.php?show_recovery=1');
                    exit;
                }
            } else {
                $error = 'کد اتصال تلگرام نادرست، منقضی یا بیش از حد تلاش شده است.';
            }
        }
    }
}
$secret = (string)($_SESSION['mfa_pending_totp_secret'] ?? '');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>راه‌اندازی تأیید دومرحله‌ای | <?php echo e(APP_NAME); ?></title>
<link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/style.css">
</head>
<body><div class="login-screen"><div class="login-card" style="max-width:560px">
<div class="login-brand"><h1><?php echo e(APP_NAME); ?></h1><p>راه‌اندازی اجباری تأیید دومرحله‌ای</p></div>
<p>سلام <?php echo e($_SESSION['mfa_pending_username'] ?? ''); ?>؛ برای ورود به پنل باید حداقل یکی از روش‌های تأیید را فعال کنید. پس از فعال‌سازی، ۱۰ کد بازیابی یک‌بارمصرف دریافت می‌کنید.</p>
<?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
<?php if ($notice): ?><div class="alert success"><?php echo e($notice); ?></div><?php endif; ?>
<section style="border:1px solid var(--border);border-radius:12px;padding:16px;margin:16px 0">
<h3>۱. Google Authenticator</h3>
<?php if ($secret === ''): ?>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="prepare_totp"><button class="btn btn-primary" type="submit">ساخت کلید Google Authenticator</button></form>
<?php else: ?>
<p>در برنامه Google Authenticator گزینه واردکردن کلید تنظیم را انتخاب و اطلاعات زیر را ثبت کنید:</p>
<div class="form-group"><label class="form-label">نام حساب</label><input class="form-control" readonly value="<?php echo e(APP_NAME . ':' . ($_SESSION['mfa_pending_username'] ?? '')); ?>"></div>
<div class="form-group"><label class="form-label">کلید محرمانه (Secret Key)</label><input class="form-control" readonly value="<?php echo e($secret); ?>" onclick="this.select()"></div>
<p><a href="<?php echo e(mfaTotpProvisioningUri((string)($_SESSION['mfa_pending_username'] ?? ''), $secret)); ?>">باز کردن تنظیمات در Google Authenticator (در صورت پشتیبانی دستگاه)</a></p>
<p class="form-hint">نوع کلید: Time-based (TOTP)، طول کد: ۶ رقم، بازه: ۳۰ ثانیه.</p>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_totp"><div class="form-group"><label class="form-label">کد شش‌رقمی برنامه</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید و فعال‌سازی</button></form>
<?php endif; ?>
</section>
<section style="border:1px solid var(--border);border-radius:12px;padding:16px;margin:16px 0">
<h3>۲. ربات تلگرام</h3>
<p>ابتدا ربات تلگرام پنل را باز کنید و مطمئن شوید امکان دریافت پیام از آن را دارید. Chat ID شخصی خودتان را وارد کنید؛ از Chat ID عمومی یا گروه استفاده نکنید.</p>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="send_telegram_link"><div class="form-group"><label class="form-label">Telegram Chat ID</label><input class="form-control" name="chat_id" inputmode="numeric" required></div><button class="btn btn-secondary" type="submit">ارسال کد اتصال</button></form>
<form method="post" style="margin-top:12px"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_telegram_link"><div class="form-group"><label class="form-label">کد ارسال‌شده در تلگرام</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید و فعال‌سازی تلگرام</button></form>
</section>
<a href="<?php echo APP_BASE_URL; ?>/logout.php" class="btn btn-secondary" style="width:100%;justify-content:center">خروج</a>
</div></div></body></html>
