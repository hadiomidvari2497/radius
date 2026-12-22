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
require_once __DIR__ . '/../includes/layout_header.php';
?>
<div class="page-container">
    <?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
    <?php if ($notice): ?><div class="alert success"><?php echo e($notice); ?></div><?php endif; ?>

    <?php if ($oneTimeCodes): ?>
    <div class="card" style="border:1px solid var(--warning);margin-bottom:20px">
        <div class="card-header"><h2 class="card-title">کدهای بازیابی اضطراری</h2></div>
        <p>این ۱۰ کد فقط همین یک بار نمایش داده می‌شوند. آن‌ها را در محل امنی ذخیره کنید. هر کد پس از یک بار استفاده باطل می‌شود.</p>
        <div id="mfa-recovery-codes" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px">
        <?php foreach ($oneTimeCodes as $code): ?><code style="padding:10px;background:var(--bg-secondary);border-radius:8px;text-align:center;font-size:1.05rem"><?php echo e($code); ?></code><?php endforeach; ?>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px">
            <button type="button" class="btn btn-primary" id="copy-recovery-codes">کپی همه کدها</button>
            <button type="button" class="btn btn-secondary" onclick="window.print()">چاپ کدها</button>
            <span id="copy-recovery-status" role="status" aria-live="polite" style="align-self:center"></span>
        </div>
        <script>
        (() => {
            const button = document.getElementById('copy-recovery-codes');
            const status = document.getElementById('copy-recovery-status');
            const codes = Array.from(document.querySelectorAll('#mfa-recovery-codes code'))
                .map((item) => item.textContent.trim())
                .filter(Boolean);
            if (!button || !status || codes.length === 0) return;

            button.addEventListener('click', async () => {
                const text = codes.join('\\n');
                try {
                    if (navigator.clipboard && window.isSecureContext) {
                        await navigator.clipboard.writeText(text);
                    } else {
                        const field = document.createElement('textarea');
                        field.value = text;
                        field.setAttribute('readonly', '');
                        field.style.position = 'fixed';
                        field.style.opacity = '0';
                        document.body.appendChild(field);
                        field.select();
                        const copied = document.execCommand('copy');
                        field.remove();
                        if (!copied) throw new Error('Clipboard copy failed');
                    }
                    status.textContent = 'هر ۱۰ کد کپی شدند.';
                } catch (error) {
                    status.textContent = 'کپی خودکار انجام نشد؛ کدها را دستی انتخاب کنید.';
                }
            });
        })();
        </script>
    </div>
    <?php endif; ?>

    <div class="card" style="margin-bottom:20px">
        <div class="card-header"><h2 class="card-title">وضعیت روش‌های تأیید</h2></div>
        <p>تأیید دومرحله‌ای برای تمام حساب‌ها اجباری است. حداقل یک روش اصلی باید فعال بماند.</p>
        <ul>
            <li>Google Authenticator: <strong><?php echo !empty($config['totp_enabled']) ? 'فعال' : 'غیرفعال'; ?></strong></li>
            <li>ربات تلگرام: <strong><?php echo !empty($config['telegram_enabled']) ? 'فعال' : 'غیرفعال'; ?></strong></li>
            <li>کدهای بازیابی باقی‌مانده: <strong><?php echo $remaining; ?> از ۱۰</strong></li>
        </ul>
    </div>

    <div class="card" style="margin-bottom:20px">
        <div class="card-header"><h2 class="card-title">Google Authenticator</h2></div>
        <?php if (!empty($config['totp_enabled'])): ?>
            <p>این روش فعال است.</p>
            <form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="start_totp"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><button class="btn btn-secondary" type="submit">تعویض کلید Google Authenticator</button></form>
            <?php if ($pendingSecret !== ''): ?>
            <div class="form-group"><label class="form-label">کلید جدید</label><input class="form-control" readonly value="<?php echo e($pendingSecret); ?>" onclick="this.select()"></div>
            <form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_totp"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><div class="form-group"><label class="form-label">کد شش‌رقمی برنامه جدید</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید کلید جدید</button></form>
            <?php endif; ?>
            <?php if (!empty($config['telegram_enabled'])): ?>
            <form method="post"><input type="hidden" name="csrf_token" value="<?php echo e(csrfToken()); ?>"><input type="hidden" name="action" value="disable_totp"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><button class="btn btn-danger" type="submit">غیرفعال‌سازی Google Authenticator</button></form>
            <?php endif; ?>
        <?php else: ?>
            <?php if ($pendingSecret === ''): ?>
            <form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="start_totp"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><button class="btn btn-primary" type="submit">راه‌اندازی Google Authenticator</button></form>
            <?php else: ?>
            <p>کلید زیر را به‌صورت دستی در برنامه Google Authenticator وارد کنید (Time-based، شش رقم، ۳۰ ثانیه).</p>
            <div class="form-group"><label class="form-label">کلید محرمانه</label><input class="form-control" readonly value="<?php echo e($pendingSecret); ?>" onclick="this.select()"></div>
            <form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_totp"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><div class="form-group"><label class="form-label">کد شش‌رقمی</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید و فعال‌سازی</button></form>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:20px">
        <div class="card-header"><h2 class="card-title">ربات تلگرام</h2></div>
        <?php if (!empty($config['telegram_enabled'])): ?><p>تلگرام متصل است؛ شناسه عددی حساب خودکار ثبت شده است.</p><?php endif; ?>
        <form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="send_telegram_link"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><button class="btn btn-secondary" type="submit"><?php echo !empty($config['telegram_enabled']) ? 'اتصال حساب تلگرام دیگر' : 'ساخت لینک اتصال تلگرام'; ?></button></form>
        <?php if (!empty($_SESSION['mfa_telegram_link_url'])): ?>
        <p><a class="btn btn-secondary" target="_blank" rel="noopener" href="<?php echo e($_SESSION['mfa_telegram_link_url']); ?>">باز کردن ربات و زدن Start</a></p>
        <form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="confirm_telegram_link"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><button class="btn btn-primary" type="submit">بررسی و تأیید اتصال</button></form>
        <?php endif; ?>
        <?php if (!empty($config['telegram_enabled']) && !empty($config['totp_enabled'])): ?>
        <form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="disable_telegram"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><button class="btn btn-danger" type="submit">قطع اتصال تلگرام</button></form>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">کدهای بازیابی</h2></div>
        <p>هر کد ۱۶ رقمی فقط یک بار قابل استفاده است. تولید مجموعه جدید، تمام کدهای قبلی را باطل می‌کند.</p>
        <form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="regenerate_recovery"><div class="form-group"><label class="form-label">رمز عبور فعلی</label><input class="form-control" type="password" name="current_password" required></div><button class="btn btn-secondary" type="submit">تولید ۱۰ کد جدید</button></form>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
