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
            if ($result['ok']) {
                $_SESSION['mfa_tg_sent'] = ['user' => $userId, 'at' => time()];
                $notice = 'کد به تلگرام شما ارسال شد. تا ۲ دقیقه معتبر است.';
            }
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
$throttle = mfaLoginThrottleState($userId);
$locked = $throttle['blocked_seconds'] > 0;

$methods = [];
if (!empty($config['totp_enabled']) && !empty($config['totp_secret_enc'])) {
    $methods['totp'] = 'Authenticator';
}
if (!empty($config['telegram_enabled']) && !empty($config['telegram_chat_id'])) {
    $methods['telegram'] = 'تلگرام';
}
if ($remaining > 0) {
    $methods['recovery'] = 'کد بازیابی';
}

// زمان ارسال آخرین کد تلگرام در همین تلاش ورود (فقط برای شمارش معکوس)
$tgSent = $_SESSION['mfa_tg_sent'] ?? null;
$tgAge = (is_array($tgSent) && $tgSent['user'] === $userId && $tgSent['at'] >= (int)$_SESSION['mfa_pending_started'])
    ? time() - (int)$tgSent['at']
    : null;
$tgExpiresIn = $tgAge === null ? 0 : max(0, 120 - $tgAge);
$tgResendIn = $tgAge === null ? 0 : max(0, 30 - $tgAge);

// بعد از ارسال فرم، کاربر روی همان روشی می‌ماند که استفاده کرده است
$postedAction = (string)($_POST['action'] ?? '');
$requested = $postedAction === 'send_telegram' ? 'telegram' : (string)($_POST['method'] ?? '');
if (!isset($methods[$requested])) {
    $requested = ($tgExpiresIn > 0 && isset($methods['telegram'])) ? 'telegram' : (string)array_key_first($methods);
}
$activeMethod = $requested;

$username = (string)($_SESSION['mfa_pending_username'] ?? '');
$asset = static function (string $path): string {
    return e(APP_BASE_URL . '/' . $path . '?v=' . (int)@filemtime(__DIR__ . '/' . $path));
};
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>تأیید دومرحله‌ای | <?php echo e(APP_NAME); ?></title>
    <?php require __DIR__ . '/includes/favicon_tags.php'; ?>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Vazirmatn:wght@400;500;700;800&display=swap">
    <link rel="stylesheet" href="<?php echo $asset('assets/css/style.css'); ?>">
    <link rel="stylesheet" href="<?php echo $asset('assets/css/mfa-verify.css'); ?>">
    <script>document.documentElement.classList.add('js');</script>
    <script src="<?php echo $asset('assets/js/mfa-verify.js'); ?>" defer></script>
</head>
<body class="mfa-page">
<main class="mfa-shell">
    <aside class="mfa-side">
        <div class="mfa-brand">
            <img src="<?php echo APP_BASE_URL; ?>/assets/img/logo.png" alt="" width="44" height="44">
            <span><?php echo e(APP_NAME); ?></span>
        </div>

        <ol class="mfa-path" aria-label="مراحل ورود">
            <li class="is-done">
                <strong>رمز عبور تأیید شد</strong>
                <span dir="ltr">Access-Request</span>
            </li>
            <li class="is-current" aria-current="step">
                <strong>تأیید هویت دوم</strong>
                <span dir="ltr">Access-Challenge</span>
            </li>
            <li>
                <strong>ورود به پنل</strong>
                <span dir="ltr">Access-Accept</span>
            </li>
        </ol>

        <div class="mfa-user">
            <span class="mfa-avatar" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($username, 0, 1))); ?></span>
            <span class="mfa-user-text">
                <small>در حال ورود با حساب</small>
                <b dir="ltr"><?php echo e($username); ?></b>
            </span>
        </div>
    </aside>

    <section class="mfa-main">
        <header class="mfa-head">
            <h1>تأیید دومرحله‌ای</h1>
            <p>برای تکمیل ورود، کد یک‌بارمصرف خود را وارد کنید.</p>
        </header>

        <?php if ($locked): ?>
            <div class="mfa-msg is-error" role="alert">
                ورود به دلیل تلاش‌های ناموفق موقتاً مسدود است. زمان باقی‌مانده:
                <b class="mfa-clock" dir="ltr" data-countdown="<?php echo $throttle['blocked_seconds']; ?>" data-reload><?php echo gmdate('i:s', $throttle['blocked_seconds']); ?></b>
            </div>
        <?php elseif ($error): ?>
            <div class="mfa-msg is-error" role="alert">
                <?php echo e($error); ?>
                <?php if ($postedAction === 'verify' && $throttle['attempts'] > 0): ?>
                    <small><?php echo strtr((string)$throttle['attempts_left'], ['1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵']); ?> تلاش دیگر باقی مانده است.</small>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($notice): ?><div class="mfa-msg is-success" role="status"><?php echo e($notice); ?></div><?php endif; ?>

        <?php if (count($methods) > 1): ?>
            <div class="mfa-tabs" role="tablist" aria-label="روش تأیید">
                <?php foreach ($methods as $key => $label): ?>
                    <button type="button" class="mfa-tab" role="tab" id="tab-<?php echo $key; ?>"
                            aria-controls="panel-<?php echo $key; ?>"
                            aria-selected="<?php echo $key === $activeMethod ? 'true' : 'false'; ?>"
                            tabindex="<?php echo $key === $activeMethod ? '0' : '-1'; ?>"><?php echo e($label); ?></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($methods['totp'])): ?>
            <div class="mfa-panel<?php echo $activeMethod === 'totp' ? ' is-active' : ''; ?>" id="panel-totp" role="tabpanel" aria-labelledby="tab-totp">
                <div class="mfa-hint">
                    <p>کد ۶ رقمی را از Google Authenticator بخوانید.</p>
                    <div class="mfa-ring" data-totp-ring data-now="<?php echo time(); ?>" aria-hidden="true" title="زمان تا تعویض کد">
                        <svg viewBox="0 0 36 36"><circle cx="18" cy="18" r="15.5"/><circle class="mfa-ring-bar" cx="18" cy="18" r="15.5" pathLength="100"/></svg>
                        <b></b>
                    </div>
                </div>
                <form method="post" data-verify>
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="verify">
                    <input type="hidden" name="method" value="totp">
                    <label class="mfa-label" for="code-totp">کد Authenticator</label>
                    <div class="mfa-otp" dir="ltr">
                        <input id="code-totp" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required data-otp<?php echo $locked ? ' disabled' : ''; ?>>
                        <div class="mfa-cells" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div>
                    </div>
                    <button class="mfa-submit" type="submit"<?php echo $locked ? ' disabled' : ''; ?>>تأیید و ورود</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (isset($methods['telegram'])): ?>
            <div class="mfa-panel<?php echo $activeMethod === 'telegram' ? ' is-active' : ''; ?>" id="panel-telegram" role="tabpanel" aria-labelledby="tab-telegram">
                <form method="post" class="mfa-send">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="send_telegram">
                    <p>
                        <?php if ($tgExpiresIn > 0): ?>
                            <span data-expiry>اعتبار کد ارسال‌شده: <b class="mfa-clock" dir="ltr" data-countdown="<?php echo $tgExpiresIn; ?>" data-expired="منقضی شد"><?php echo gmdate('i:s', $tgExpiresIn); ?></b></span>
                        <?php else: ?>
                            ابتدا کد را به تلگرام متصل‌شده بفرستید.
                        <?php endif; ?>
                    </p>
                    <button class="mfa-ghost" type="submit"<?php echo ($locked || $tgResendIn > 0) ? ' disabled' : ''; ?><?php echo (!$locked && $tgResendIn > 0) ? ' data-cooldown="' . $tgResendIn . '"' : ''; ?>><?php echo $tgExpiresIn > 0 ? 'ارسال دوباره' : 'ارسال کد'; ?></button>
                </form>
                <form method="post" data-verify>
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="verify">
                    <input type="hidden" name="method" value="telegram">
                    <label class="mfa-label" for="code-telegram">کد تلگرام</label>
                    <div class="mfa-otp" dir="ltr">
                        <input id="code-telegram" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required data-otp<?php echo $locked ? ' disabled' : ''; ?>>
                        <div class="mfa-cells" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div>
                    </div>
                    <button class="mfa-submit" type="submit"<?php echo $locked ? ' disabled' : ''; ?>>تأیید و ورود</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (isset($methods['recovery'])): ?>
            <div class="mfa-panel<?php echo $activeMethod === 'recovery' ? ' is-active' : ''; ?>" id="panel-recovery" role="tabpanel" aria-labelledby="tab-recovery">
                <div class="mfa-hint"><p>یکی از کدهای ۱۶ رقمی را که موقع فعال‌سازی ذخیره کرده‌اید وارد کنید. هر کد فقط یک بار کار می‌کند.</p></div>
                <form method="post" data-verify>
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="verify">
                    <input type="hidden" name="method" value="recovery">
                    <label class="mfa-label" for="code-recovery">کد بازیابی</label>
                    <input class="mfa-recovery" id="code-recovery" name="code" type="text" dir="ltr" inputmode="numeric" maxlength="19" placeholder="0000-0000-0000-0000" autocomplete="off" spellcheck="false" required data-recovery<?php echo $locked ? ' disabled' : ''; ?>>
                    <button class="mfa-submit" type="submit"<?php echo $locked ? ' disabled' : ''; ?>>ورود با کد بازیابی</button>
                </form>
            </div>
        <?php endif; ?>

        <footer class="mfa-foot">
            <span class="<?php echo $remaining <= 3 ? 'is-low' : ''; ?>">کدهای بازیابی باقی‌مانده: <b><?php echo (int)$remaining; ?></b></span>
            <a href="<?php echo APP_BASE_URL; ?>/logout.php">لغو و خروج</a>
        </footer>
    </section>
</main>
</body>
</html>
