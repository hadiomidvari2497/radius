<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/mfa.php';

$pageTitle = 'امنیت حساب و تأیید دومرحله‌ای';
$user = currentUser();
$userId = (int)$_SESSION['user_id'];
$error = '';
$notice = '';
$pendingSecret = (string)($_SESSION['mfa_manage_totp_secret'] ?? '');
$oneTimeCodes = [];

if (!empty($_GET['show_recovery']) && !empty($_SESSION['mfa_recovery_codes_once'])) {
    $oneTimeCodes = $_SESSION['mfa_recovery_codes_once'];
    unset($_SESSION['mfa_recovery_codes_once']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $freshUser = currentUser();
        $passwordOk = $freshUser && password_verify($currentPassword, (string)$freshUser['password_hash']);

        if (in_array($action, ['start_totp', 'confirm_totp', 'send_telegram_link', 'confirm_telegram_link', 'regenerate_recovery', 'disable_totp', 'disable_telegram'], true) && !$passwordOk) {
            $error = 'برای تغییر تنظیمات امنیتی، رمز عبور فعلی را وارد کنید.';
        } elseif ($action === 'cancel_totp') {
            unset($_SESSION['mfa_manage_totp_secret']);
            $pendingSecret = '';
        } elseif ($action === 'start_totp') {
            $_SESSION['mfa_manage_totp_secret'] = mfaGenerateTotpSecret();
            $pendingSecret = $_SESSION['mfa_manage_totp_secret'];
            $notice = 'کلید جدید تولید شد؛ آن را در Google Authenticator اضافه و سپس کد را تأیید کنید.';
        } elseif ($action === 'confirm_totp') {
            $secret = (string)($_SESSION['mfa_manage_totp_secret'] ?? '');
            $step = $secret !== '' ? mfaMatchTotpStep($secret, (string)($_POST['code'] ?? '')) : null;
            if ($step === null) {
                $error = 'کد Google Authenticator معتبر نیست.';
            } else {
                mfaEnableTotpSecret($userId, $secret, $step);
                unset($_SESSION['mfa_manage_totp_secret']);
                if (mfaRecoveryCodesRemaining($userId) === 0) $_SESSION['mfa_recovery_codes_once'] = mfaGenerateRecoveryCodes($userId);
                logActivity($userId, (string)$user['username'], 'mfa_totp_enabled', 'panel_user', $userId, 'TOTP enrolled.');
                header('Location: ' . APP_BASE_URL . '/pages/security.php' . (!empty($_SESSION['mfa_recovery_codes_once']) ? '?show_recovery=1' : ''));
                exit;
            }
        } elseif ($action === 'send_telegram_link') {
            $result = mfaCreateTelegramLinkRequest($userId);
            if ($result['ok']) { $_SESSION['mfa_telegram_link_url']=$result['url']; $notice='ربات را باز کنید و Start را بزنید؛ سپس اتصال را تأیید کنید.'; }
            else $error = (string)$result['error'];
        } elseif ($action === 'confirm_telegram_link') {
            if (mfaConfirmTelegramLink($userId)) {
                if (mfaRecoveryCodesRemaining($userId) === 0) $_SESSION['mfa_recovery_codes_once'] = mfaGenerateRecoveryCodes($userId);
                unset($_SESSION['mfa_telegram_link_url']);
                logActivity($userId, (string)$user['username'], 'mfa_telegram_enabled', 'panel_user', $userId, 'Telegram enrolled.');
                header('Location: ' . APP_BASE_URL . '/pages/security.php' . (!empty($_SESSION['mfa_recovery_codes_once']) ? '?show_recovery=1' : ''));
                exit;
            }
            $error = 'کد اتصال تلگرام نادرست، منقضی یا بیش از حد تلاش شده است.';
        } elseif ($action === 'regenerate_recovery') {
            $_SESSION['mfa_recovery_codes_once'] = mfaGenerateRecoveryCodes($userId);
            logActivity($userId, (string)$user['username'], 'mfa_recovery_regenerated', 'panel_user', $userId, 'Recovery codes regenerated.');
            header('Location: ' . APP_BASE_URL . '/pages/security.php?show_recovery=1');
            exit;
        } elseif ($action === 'disable_totp' || $action === 'disable_telegram') {
            $cfg = mfaGetUserConfig($userId);
            $otherEnabled = $action === 'disable_totp' ? !empty($cfg['telegram_enabled']) : !empty($cfg['totp_enabled']);
            if (!$otherEnabled) {
                $error = 'برای جلوگیری از قفل‌شدن حساب، ابتدا روش تأیید دیگری را فعال کنید.';
            } else {
                if ($action === 'disable_totp') {
                    getPanelDB()->prepare('UPDATE panel_user_mfa SET totp_enabled=0, totp_secret_enc=NULL, last_totp_step=NULL WHERE user_id=:id')->execute(['id'=>$userId]);
                } else {
                    getPanelDB()->prepare('UPDATE panel_user_mfa SET telegram_enabled=0, telegram_chat_id=NULL, telegram_verified_at=NULL WHERE user_id=:id')->execute(['id'=>$userId]);
                }
                logActivity($userId, (string)$user['username'], 'mfa_method_disabled', 'panel_user', $userId, $action);
                header('Location: ' . APP_BASE_URL . '/pages/security.php');
                exit;
            }
        }
    }
}

$config = mfaGetUserConfig($userId);
$remaining = mfaRecoveryCodesRemaining($userId);
$totpOn = !empty($config['totp_enabled']);
$telegramOn = !empty($config['telegram_enabled']);
$activeCount = (int)$totpOn + (int)$telegramOn;
$telegramUrl = (string)($_SESSION['mfa_telegram_link_url'] ?? '');
$failedAction = $error !== '' ? (string)($_POST['action'] ?? '') : '';
$faNum = static fn(int $n): string => strtr((string)$n, ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']);
$asset = static function (string $path): string {
    return e(APP_BASE_URL . '/' . $path . '?v=' . (int)@filemtime(__DIR__ . '/../' . $path));
};

/** یک عملیات حساس: دکمه‌ای که با باز شدن، رمز عبور فعلی را می‌پرسد. */
$confirmAction = static function (string $action, string $label, string $submit, string $tone = '', string $note = '') use ($failedAction): void {
    $id = 'pw-' . $action;
    ?>
    <details class="sec-action <?php echo $tone; ?>" name="sec-action"<?php echo $failedAction === $action ? ' open' : ''; ?>>
        <summary><?php echo e($label); ?></summary>
        <form method="post">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="<?php echo e($action); ?>">
            <?php if ($note !== ''): ?><p class="sec-note"><?php echo e($note); ?></p><?php endif; ?>
            <label class="form-label" for="<?php echo $id; ?>">برای ادامه، رمز عبور فعلی را وارد کنید</label>
            <div class="sec-row">
                <span class="sec-password">
                    <input class="form-control" id="<?php echo $id; ?>" type="password" name="current_password" autocomplete="current-password" required>
                    <button type="button" data-reveal aria-pressed="false">نمایش</button>
                </span>
                <button class="btn <?php echo $tone === 'is-danger' ? 'btn-danger' : 'btn-primary'; ?>" type="submit"><?php echo e($submit); ?></button>
            </div>
        </form>
    </details>
    <?php
};

require_once __DIR__ . '/../includes/layout_header.php';
?>
<link rel="stylesheet" href="<?php echo $asset('assets/css/security.css'); ?>">
<div class="page-container sec-page">
    <?php if ($error): ?><div class="alert error" role="alert"><?php echo e($error); ?></div><?php endif; ?>
    <?php if ($notice): ?><div class="alert success" role="status"><?php echo e($notice); ?></div><?php endif; ?>

    <?php if ($oneTimeCodes): ?>
    <section class="card sec-codes" id="sec-codes">
        <h2>کدهای بازیابی خود را همین حالا ذخیره کنید</h2>
        <p>این کدها فقط همین یک بار نمایش داده می‌شوند و هر کدام یک بار کار می‌کند.</p>
        <ol id="mfa-recovery-codes" dir="ltr">
            <?php foreach ($oneTimeCodes as $code): ?><li><code><?php echo e($code); ?></code></li><?php endforeach; ?>
        </ol>
        <div class="sec-row">
            <button type="button" class="btn btn-primary" id="copy-recovery-codes">کپی همه کدها</button>
            <button type="button" class="btn btn-secondary" id="download-recovery-codes">دانلود فایل متنی</button>
            <button type="button" class="btn btn-secondary" id="print-recovery-codes">چاپ</button>
            <a class="btn btn-secondary" href="<?php echo APP_BASE_URL; ?>/pages/security.php">ذخیره کردم</a>
        </div>
        <p id="copy-recovery-status" role="status" aria-live="polite"></p>
    </section>
    <?php endif; ?>

    <section class="card sec-hero <?php echo $activeCount === 2 ? 'is-strong' : ($activeCount === 1 ? 'is-fair' : 'is-weak'); ?>">
        <span class="sec-shield"><?php echo icon('shield'); ?></span>
        <div>
            <h2><?php echo $activeCount === 2 ? 'حساب شما با دو روش محافظت می‌شود' : ($activeCount === 1 ? 'حساب شما محافظت می‌شود' : 'روش تأیید فعالی ندارید'); ?></h2>
            <p><?php echo $activeCount === 2 ? 'اگر به یکی دسترسی نداشته باشید، با دیگری وارد می‌شوید.' : ($activeCount === 1 ? 'یک روش دوم اضافه کنید تا در صورت از دست دادن گوشی پشت در نمانید.' : 'تأیید دومرحله‌ای اجباری است؛ یکی از روش‌های زیر را فعال کنید.'); ?></p>
        </div>
        <div class="sec-score">
            <b><?php echo $faNum($activeCount); ?> از ۲</b>
            <small>روش فعال</small>
            <span aria-hidden="true"><i class="<?php echo $activeCount > 0 ? 'on' : ''; ?>"></i><i class="<?php echo $activeCount > 1 ? 'on' : ''; ?>"></i></span>
        </div>
    </section>

    <div class="sec-grid">
        <section class="card sec-method">
            <header>
                <span class="sec-icon"><?php echo icon('smartphone'); ?></span>
                <h3>Google Authenticator</h3>
                <span class="sec-badge <?php echo $totpOn ? 'is-on' : ''; ?>"><?php echo $totpOn ? 'فعال' : 'غیرفعال'; ?></span>
            </header>
            <p>کد شش‌رقمی که هر ۳۰ ثانیه عوض می‌شود و بدون اینترنت هم کار می‌کند.</p>

            <?php if ($pendingSecret !== ''): ?>
                <ol class="sec-steps">
                    <li>
                        <strong>QR را با اپ اسکن کنید</strong>
                        <div class="sec-qr" data-qr="<?php echo e(mfaTotpProvisioningUri((string)$user['username'], $pendingSecret)); ?>" hidden></div>
                        <label class="form-label" for="totp-secret">یا این کلید را دستی وارد کنید</label>
                        <div class="sec-row">
                            <input class="form-control sec-secret" id="totp-secret" dir="ltr" readonly value="<?php echo e(trim(chunk_split($pendingSecret, 4, ' '))); ?>">
                            <button type="button" class="btn btn-secondary" data-copy="<?php echo e($pendingSecret); ?>">کپی</button>
                        </div>
                    </li>
                    <li>
                        <strong>کد نمایش داده‌شده را تأیید کنید</strong>
                        <form method="post">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="confirm_totp">
                            <label class="form-label" for="totp-code">کد شش‌رقمی</label>
                            <input class="form-control sec-code" id="totp-code" name="code" dir="ltr" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="••••••" required data-digits>
                            <label class="form-label" for="totp-password">رمز عبور فعلی</label>
                            <input class="form-control" id="totp-password" type="password" name="current_password" autocomplete="current-password" required>
                            <button class="btn btn-primary" type="submit">تأیید و فعال‌سازی</button>
                        </form>
                    </li>
                </ol>
                <form method="post">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="cancel_totp">
                    <button class="btn btn-secondary btn-sm" type="submit">انصراف</button>
                </form>
            <?php else: ?>
                <div class="sec-actions">
                    <?php $confirmAction('start_totp', $totpOn ? 'تعویض کلید' : 'راه‌اندازی', 'ادامه'); ?>
                    <?php if ($totpOn && $telegramOn) $confirmAction('disable_totp', 'غیرفعال‌سازی', 'غیرفعال کن', 'is-danger', 'پس از آن کدهای این اپ دیگر پذیرفته نمی‌شوند.'); ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card sec-method">
            <header>
                <span class="sec-icon"><?php echo icon('send'); ?></span>
                <h3>ربات تلگرام</h3>
                <span class="sec-badge <?php echo $telegramOn ? 'is-on' : ''; ?>"><?php echo $telegramOn ? 'متصل' : 'متصل نیست'; ?></span>
            </header>
            <p>کد ورود با پیام ربات به حساب تلگرام شما فرستاده می‌شود.</p>

            <?php if ($telegramUrl !== ''): ?>
                <ol class="sec-steps">
                    <li>
                        <strong>ربات را باز کنید و Start را بزنید</strong>
                        <a class="btn btn-primary" target="_blank" rel="noopener" href="<?php echo e($telegramUrl); ?>">باز کردن ربات</a>
                    </li>
                    <li>
                        <strong>اتصال را تأیید کنید</strong>
                        <div class="sec-actions"><?php $confirmAction('confirm_telegram_link', 'بررسی اتصال', 'تأیید اتصال'); ?></div>
                    </li>
                </ol>
            <?php endif; ?>

            <div class="sec-actions">
                <?php $confirmAction('send_telegram_link', $telegramUrl !== '' ? 'ساخت لینک تازه' : ($telegramOn ? 'اتصال حساب دیگر' : 'اتصال تلگرام'), 'ساخت لینک'); ?>
                <?php if ($telegramOn && $totpOn) $confirmAction('disable_telegram', 'قطع اتصال', 'قطع کن', 'is-danger', 'دیگر کدی به این حساب تلگرام فرستاده نمی‌شود.'); ?>
            </div>
        </section>
    </div>

    <?php if ($activeCount === 1): ?>
        <p class="sec-footnote">تنها روش فعال را نمی‌توان غیرفعال کرد؛ ابتدا روش دیگر را راه‌اندازی کنید.</p>
    <?php endif; ?>

    <section class="card sec-method sec-recovery <?php echo $remaining <= 3 ? 'is-low' : ''; ?>">
        <header>
            <span class="sec-icon"><?php echo icon('key'); ?></span>
            <h3>کدهای بازیابی</h3>
            <span class="sec-count">کدهای بازیابی باقی‌مانده: <b><?php echo $faNum((int)$remaining); ?> از ۱۰</b></span>
        </header>
        <div class="sec-meter" aria-hidden="true"><?php for ($i = 0; $i < 10; $i++): ?><i class="<?php echo $i < $remaining ? 'on' : ''; ?>"></i><?php endfor; ?></div>
        <p><?php echo $remaining <= 3 ? 'کدهای کمی باقی مانده است؛ مجموعه جدید بسازید.' : 'وقتی به گوشی دسترسی ندارید، با یکی از این کدها وارد شوید.'; ?></p>
        <div class="sec-actions">
            <?php $confirmAction('regenerate_recovery', 'تولید ۱۰ کد جدید', 'تولید کن', '', 'تمام کدهای قبلی بلافاصله باطل می‌شوند.'); ?>
        </div>
    </section>
</div>
<script src="<?php echo $asset('assets/vendor/qrcode/qrcode.js'); ?>"></script>
<script src="<?php echo $asset('assets/js/security-page.js'); ?>"></script>
<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
