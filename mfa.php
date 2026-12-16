<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mfa.php';

if (!isLoggedIn() || currentUser() === null) {
    header('Location: ' . APP_BASE_URL . '/login.php');
    exit;
}
$user = currentUser();
$userId = (int)$user['id'];
$config = mfaGetUserConfig($userId);
$error = '';
$notice = '';

function mfaFinishLogin(array $user): void
{
    $id = (int)$user['id'];
    $_SESSION['mfa_verified'] = true;
    unset($_SESSION['mfa_telegram_login_hash'], $_SESSION['mfa_telegram_login_expires'], $_SESSION['mfa_telegram_login_attempts']);
    $db = getPanelDB();
    $db->prepare('UPDATE panel_users SET last_login_at = NOW(), last_login_ip = :ip WHERE id = :id')
        ->execute(['ip' => $_SERVER['REMOTE_ADDR'] ?? '', 'id' => $id]);
    logActivity($id, $user['username'], 'login_success', 'panel_user', $id, 'Second factor verified.');
}

function mfaHasPrimary(array $config): bool
{
    return (!empty($config['totp_enabled']) && !empty($config['totp_secret_enc']))
        || (!empty($config['telegram_enabled']) && !empty($config['telegram_chat_id']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'start_totp') {
                $_SESSION['mfa_setup_totp_secret'] = mfaGenerateTotpSecret();
                $notice = 'کلید اختصاصی تولید شد. آن را در Google Authenticator به‌صورت دستی وارد کنید.';
            } elseif ($action === 'confirm_totp') {
                $hadPrimaryBefore = mfaHasPrimary(mfaGetUserConfig($userId));
                $secret = (string)($_SESSION['mfa_setup_totp_secret'] ?? '');
                $step = $secret !== '' ? mfaMatchTotpStep($secret, (string)($_POST['code'] ?? '')) : null;
                if ($step === null) {
                    $error = 'کد Google Authenticator معتبر نیست.';
                } else {
                    $encrypted = encryptMikrotikPassword($secret);
                    getPanelDB()->prepare(
                        'INSERT INTO panel_user_mfa (user_id, totp_secret_enc, totp_enabled, last_totp_step, enrolled_at)
                         VALUES (:id, :secret, 1, :step, NOW())
                         ON DUPLICATE KEY UPDATE totp_secret_enc = VALUES(totp_secret_enc),
                             totp_enabled = 1, last_totp_step = VALUES(last_totp_step), enrolled_at = COALESCE(enrolled_at, NOW())'
                    )->execute(['id' => $userId, 'secret' => $encrypted, 'step' => $step]);
                    unset($_SESSION['mfa_setup_totp_secret']);
                    $config = mfaGetUserConfig($userId);
                    if (!$hadPrimaryBefore) {
                        $codes = mfaGenerateRecoveryCodes($userId);
                        $_SESSION['mfa_recovery_codes_display'] = $codes;
                    }
                    $config = mfaGetUserConfig($userId);
                    if (mfaHasPrimary($config)) {
                        getPanelDB()->prepare('UPDATE panel_user_mfa SET enrolled_at = COALESCE(enrolled_at, NOW()) WHERE user_id = :id')->execute(['id' => $userId]);
                        if (empty($_SESSION['mfa_verified'])) mfaFinishLogin($user);
                        $notice = 'Google Authenticator با موفقیت فعال شد.';
                    }
                }
            } elseif ($action === 'start_telegram') {
                $result = mfaBeginTelegramLink($userId, (string)($_POST['chat_id'] ?? ''));
                if (!$result['ok']) $error = (string)$result['error'];
                else $notice = 'کد اتصال به تلگرام ارسال شد؛ آن را در کادر زیر وارد کنید.';
            } elseif ($action === 'confirm_telegram') {
                $hadPrimaryBefore = mfaHasPrimary(mfaGetUserConfig($userId));
                if (!mfaConfirmTelegramLink($userId, (string)($_POST['code'] ?? ''))) {
                    $error = 'کد اتصال تلگرام معتبر نیست یا منقضی شده است.';
                } else {
                    $config = mfaGetUserConfig($userId);
                    getPanelDB()->prepare('UPDATE panel_user_mfa SET enrolled_at = COALESCE(enrolled_at, NOW()) WHERE user_id = :id')->execute(['id' => $userId]);
                    if (!$hadPrimaryBefore) {
                        $_SESSION['mfa_recovery_codes_display'] = mfaGenerateRecoveryCodes($userId);
                    }
                    if (empty($_SESSION['mfa_verified'])) mfaFinishLogin($user);
                    $notice = 'تلگرام با موفقیت به حساب متصل شد.';
                }
            } elseif ($action === 'send_telegram_login') {
                $result = mfaSendLoginTelegramCode($userId);
                if (!$result['ok']) $error = (string)$result['error'];
                else $notice = 'کد ورود به تلگرام ارسال شد و تا ۲ دقیقه اعتبار دارد.';
            } elseif ($action === 'verify_login') {
                $method = (string)($_POST['method'] ?? '');
                $code = (string)($_POST['code'] ?? '');
                $valid = false;
                if ($method === 'totp') $valid = mfaVerifyAndConsumeTotp($userId, $code);
                elseif ($method === 'telegram') $valid = mfaVerifyLoginTelegramCode($code);
                elseif ($method === 'recovery') $valid = mfaVerifyAndConsumeRecoveryCode($userId, $code);
                if ($valid) {
                    mfaFinishLogin($user);
                    $config = mfaGetUserConfig($userId);
                    if ($method === 'recovery') {
                        logActivity($userId, $user['username'], 'mfa_recovery_code_used', 'panel_user', $userId, 'One-time recovery code consumed.');
                    }
                    $notice = 'تأیید دومرحله‌ای موفق بود.';
                } else {
                    $error = 'کد واردشده معتبر نیست، منقضی شده یا قبلاً استفاده شده است.';
                }
            } elseif ($action === 'regenerate_recovery') {
                $method = (string)($_POST['method'] ?? '');
                $code = (string)($_POST['code'] ?? '');
                $valid = $method === 'totp' ? mfaVerifyAndConsumeTotp($userId, $code)
                    : ($method === 'telegram' ? mfaVerifyLoginTelegramCode($code) : mfaVerifyAndConsumeRecoveryCode($userId, $code));
                if (!$valid) {
                    $error = 'برای تولید کدهای جدید، ابتدا باید هویت خود را با یک کد معتبر تأیید کنید.';
                } else {
                    $_SESSION['mfa_recovery_codes_display'] = mfaGenerateRecoveryCodes($userId);
                    $notice = '۱۰ کد بازیابی جدید تولید شد؛ کدهای قبلی دیگر قابل استفاده نیستند.';
                }
            } elseif ($action === 'acknowledge_recovery') {
                unset($_SESSION['mfa_recovery_codes_display']);
                if (!empty($_SESSION['mfa_verified'])) {
                    header('Location: ' . APP_BASE_URL . '/index.php');
                    exit;
                }
                $notice = 'کدهای بازیابی ثبت شدند. اکنون می‌توانید وارد پنل شوید.';
            }
            $config = mfaGetUserConfig($userId);
        } catch (Throwable $e) {
            error_log('MFA operation failed: ' . $e->getMessage());
            $error = 'انجام عملیات تأیید دومرحله‌ای با خطا مواجه شد. تنظیمات سرور و دیتابیس را بررسی کنید.';
        }
    }
}

$config = mfaGetUserConfig($userId);
$hasPrimary = mfaHasPrimary($config);
$verified = !empty($_SESSION['mfa_verified']);
$recoveryCodes = $_SESSION['mfa_recovery_codes_display'] ?? [];
$recoveryCount = 0;
try {
    $q = getPanelDB()->prepare('SELECT COUNT(*) FROM panel_user_mfa_recovery WHERE user_id = :id AND used_at IS NULL');
    $q->execute(['id' => $userId]);
    $recoveryCount = (int)$q->fetchColumn();
} catch (Throwable $e) {
    error_log('MFA recovery count failed: ' . $e->getMessage());
}
$botReady = false;
try { $botReady = telegramBotConfig()['token'] !== ''; } catch (Throwable $e) {}
$stagedSecret = (string)($_SESSION['mfa_setup_totp_secret'] ?? '');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>تأیید دومرحله‌ای | <?php echo e(APP_NAME); ?></title>
<?php require __DIR__ . '/includes/favicon_tags.php'; ?>
<link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/style.css">
<style>
.mfa-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:var(--bg,#101827)}
.mfa-card{width:min(100%,650px);padding:28px;border-radius:16px;background:var(--card-bg,#1b2638);border:1px solid var(--border,#344054);color:var(--text,#fff)}
.mfa-card h1{font-size:1.45rem;margin:0 0 8px}.mfa-card h2{font-size:1.05rem;margin:22px 0 10px}
.mfa-card p{line-height:1.8;color:var(--text-muted,#aab4c3)}.mfa-card .form-group{margin:14px 0}
.mfa-card .form-control{width:100%}.mfa-card .btn{margin-top:8px}.mfa-code{font-family:monospace;direction:ltr;text-align:center;letter-spacing:2px;font-size:1.15rem}
.mfa-secret{display:block;direction:ltr;word-break:break-all;padding:14px;border:1px dashed var(--border,#536174);border-radius:8px;background:rgba(0,0,0,.15);font-family:monospace}
.mfa-codes{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.mfa-codes code{padding:9px;background:rgba(0,0,0,.2);text-align:center;direction:ltr;font-size:1rem}
.mfa-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.mfa-muted{font-size:.9rem}
</style>
</head>
<body>
<div class="mfa-wrap"><div class="mfa-card">
<h1>تأیید هویت دومرحله‌ای</h1>
<p>سلام <?php echo e($user['full_name'] ?: $user['username']); ?>؛ برای امنیت حساب، ورود به پنل با عامل دوم الزامی است.</p>
<?php if ($error !== ''): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
<?php if ($notice !== ''): ?><div class="alert success"><?php echo e($notice); ?></div><?php endif; ?>

<?php if ($recoveryCodes): ?>
<h2>کدهای بازیابی اضطراری</h2>
<p>این ۱۰ کد فقط همین بار نمایش داده می‌شوند. هر کد ۱۶ رقمی فقط یک بار قابل استفاده است. آن‌ها را در محل امنی نگهداری کنید.</p>
<div class="mfa-codes"><?php foreach ($recoveryCodes as $recoveryCode): ?><code><?php echo e($recoveryCode); ?></code><?php endforeach; ?></div>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="acknowledge_recovery"><button class="btn btn-primary" type="submit">کدها را ذخیره کردم</button></form>
<?php elseif (!$verified && $hasPrimary): ?>
<h2>مرحله دوم ورود</h2>
<p>یکی از روش‌های فعال را انتخاب کنید. اگر به هیچ‌کدام دسترسی ندارید، از کد بازیابی استفاده کنید.</p>
<form method="post">
<?php echo csrfField(); ?><input type="hidden" name="action" value="verify_login">
<div class="form-group"><label class="form-label">روش تأیید</label><select class="form-control" name="method" id="mfa-method" required>
<?php if (!empty($config['totp_enabled'])): ?><option value="totp">Google Authenticator</option><?php endif; ?>
<?php if (!empty($config['telegram_enabled'])): ?><option value="telegram">ربات تلگرام</option><?php endif; ?>
<option value="recovery">کد بازیابی اضطراری</option>
</select></div>
<div class="form-group"><label class="form-label">کد تأیید</label><input class="form-control mfa-code" name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="20"></div>
<button class="btn btn-primary" type="submit">تأیید و ورود</button>
</form>
<?php if (!empty($config['telegram_enabled'])): ?>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="send_telegram_login"><button class="btn btn-secondary" type="submit">ارسال کد ورود به تلگرام</button></form>
<?php endif; ?>
<?php elseif (!$verified): ?>
<h2>راه‌اندازی اولیه (اجباری)</h2>
<p>برای فعال شدن حساب، حداقل یکی از دو روش Google Authenticator یا تلگرام را متصل کنید. سپس ۱۰ کد بازیابی اضطراری دریافت خواهید کرد.</p>
<h2>۱. Google Authenticator</h2>
<?php if ($stagedSecret === ''): ?>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="start_totp"><button class="btn btn-secondary" type="submit">ساخت کلید Google Authenticator</button></form>
<?php else: ?>
<p>در Google Authenticator گزینه افزودن حساب را انتخاب و کلید زیر را به‌صورت دستی وارد کنید:</p>
<code class="mfa-secret"><?php echo e($stagedSecret); ?></code>
<p><a href="<?php echo e(mfaTotpProvisioningUri((string)$user['username'], $stagedSecret)); ?>">باز کردن در برنامه Authenticator (در صورت پشتیبانی دستگاه)</a></p>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_totp"><div class="form-group"><label class="form-label">کد ۶ رقمی برنامه</label><input class="form-control mfa-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید و فعال‌سازی Google Authenticator</button></form>
<?php endif; ?>
<h2>۲. اتصال ربات تلگرام</h2>
<?php if (!$botReady): ?><p>توکن ربات تلگرام در تنظیمات اعلان‌های پنل موجود نیست؛ در حال حاضر می‌توانید Google Authenticator را فعال کنید.</p>
<?php else: ?>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="start_telegram"><div class="form-group"><label class="form-label">Chat ID تلگرام شخصی شما</label><input class="form-control mfa-code" name="chat_id" inputmode="numeric" placeholder="مثلاً 123456789" required></div><button class="btn btn-secondary" type="submit">ارسال کد اتصال به تلگرام</button></form>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_telegram"><div class="form-group"><label class="form-label">کد اتصال ارسال‌شده</label><input class="form-control mfa-code" name="code" inputmode="numeric" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید اتصال تلگرام</button></form>
<?php endif; ?>
<?php else: ?>
<h2>روش‌های تأیید فعال</h2>
<ul>
<li>Google Authenticator: <?php echo !empty($config['totp_enabled']) ? 'فعال' : 'غیرفعال'; ?></li>
<li>تلگرام: <?php echo !empty($config['telegram_enabled']) ? 'فعال' : 'غیرفعال'; ?></li>
<li>کدهای بازیابی استفاده‌نشده: <?php echo $recoveryCount; ?> از ۱۰</li>
</ul>
<h2>افزودن یا جایگزینی روش‌ها</h2>
<p>می‌توانید روش دوم را هم فعال کنید تا هنگام اختلال یکی از سرویس‌ها، راه جایگزین داشته باشید.</p>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="start_totp"><button class="btn btn-secondary" type="submit">ساخت کلید جدید Google Authenticator</button></form>
<?php if ($stagedSecret !== ''): ?>
<code class="mfa-secret"><?php echo e($stagedSecret); ?></code>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_totp"><div class="form-group"><label class="form-label">کد ۶ رقمی برنامه</label><input class="form-control mfa-code" name="code" inputmode="numeric" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید و فعال‌سازی</button></form>
<?php endif; ?>
<?php if ($botReady): ?>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="start_telegram"><div class="form-group"><label class="form-label">Chat ID تلگرام</label><input class="form-control mfa-code" name="chat_id" inputmode="numeric" required></div><button class="btn btn-secondary" type="submit">اتصال یا تغییر تلگرام</button></form>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_telegram"><div class="form-group"><label class="form-label">کد اتصال تلگرام</label><input class="form-control mfa-code" name="code" inputmode="numeric" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید تلگرام</button></form>
<?php endif; ?>
<h2>تولید مجدد کدهای بازیابی</h2>
<p>با تولید مجموعه جدید، تمام کدهای بازیابی قبلی باطل می‌شوند. برای این کار ابتدا هویت خود را تأیید کنید.</p>
<form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="regenerate_recovery"><div class="form-group"><label class="form-label">روش تأیید</label><select class="form-control" name="method"><option value="totp">Google Authenticator</option><option value="telegram">کد تلگرام (ابتدا از فرم ورود کد بگیرید)</option><option value="recovery">کد بازیابی</option></select></div><div class="form-group"><label class="form-label">کد فعلی</label><input class="form-control mfa-code" name="code" required></div><button class="btn btn-primary" type="submit">تولید ۱۰ کد جدید</button></form>
<p><a href="<?php echo APP_BASE_URL; ?>/index.php">بازگشت به پنل</a></p>
<?php endif; ?>

<?php if ($verified && !$recoveryCodes): ?><p class="mfa-row"><a href="<?php echo APP_BASE_URL; ?>/index.php">ورود به پنل</a> · <a href="<?php echo APP_BASE_URL; ?>/logout.php">خروج</a></p><?php endif; ?>
<?php if (!$verified && $hasPrimary): ?><p><a href="<?php echo APP_BASE_URL; ?>/logout.php">لغو ورود و خروج</a></p><?php endif; ?>
</div></div>
</body></html>
