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
<p>روش تأیید موردنظر را انتخاب کنید:</p>
<style>.mfa-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0}.mfa-tab{flex:1;min-width:110px;border:1px solid var(--border);background:var(--bg-secondary);color:inherit;border-radius:9px;padding:11px;cursor:pointer;font:inherit}.mfa-tab[aria-selected="true"]{background:var(--primary);color:#fff}.mfa-panel{display:none;border:1px solid var(--border);border-radius:12px;padding:16px;margin:12px 0}.mfa-panel.active{display:block}</style>
<div class="mfa-tabs" role="tablist"><?php $firstTab=true; ?>
<?php if(!empty($config['totp_enabled'])&&!empty($config['totp_secret_enc'])): ?><button type="button" class="mfa-tab" aria-selected="<?php echo $firstTab?'true':'false'; ?>" data-tab="mfa-totp">Authenticator</button><?php $firstTab=false; endif; ?>
<?php if(!empty($config['telegram_enabled'])&&!empty($config['telegram_chat_id'])): ?><button type="button" class="mfa-tab" aria-selected="<?php echo $firstTab?'true':'false'; ?>" data-tab="mfa-telegram">تلگرام</button><?php $firstTab=false; endif; ?>
<?php if($remaining>0): ?><button type="button" class="mfa-tab" aria-selected="<?php echo $firstTab?'true':'false'; ?>" data-tab="mfa-recovery">کد بازیابی</button><?php endif; ?></div>
<?php $firstPanel=true; ?>
<?php if(!empty($config['totp_enabled'])&&!empty($config['totp_secret_enc'])): ?><section id="mfa-totp" class="mfa-panel<?php echo $firstPanel?' active':''; ?>"><form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="verify"><input type="hidden" name="method" value="totp"><div class="form-group"><label class="form-label">کد Google Authenticator</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></div><button class="btn btn-primary" type="submit">تأیید با Google Authenticator</button></form></section><?php $firstPanel=false; endif; ?>
<?php if(!empty($config['telegram_enabled'])&&!empty($config['telegram_chat_id'])): ?><section id="mfa-telegram" class="mfa-panel<?php echo $firstPanel?' active':''; ?>"><form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="send_telegram"><button class="btn btn-secondary" type="submit">ارسال کد ورود به تلگرام</button></form><form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="verify"><input type="hidden" name="method" value="telegram"><div class="form-group"><label class="form-label">کد تلگرام</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><button class="btn btn-primary" type="submit">تأیید کد تلگرام</button></form></section><?php $firstPanel=false; endif; ?>
<?php if($remaining>0): ?><section id="mfa-recovery" class="mfa-panel<?php echo $firstPanel?' active':''; ?>"><form method="post"><?php echo csrfField(); ?><input type="hidden" name="action" value="verify"><input type="hidden" name="method" value="recovery"><div class="form-group"><label class="form-label">کد بازیابی ۱۶ رقمی</label><input class="form-control" name="code" inputmode="numeric" maxlength="16" required></div><button class="btn btn-secondary" type="submit">استفاده از کد بازیابی</button></form></section><?php endif; ?>
<script>document.querySelectorAll('.mfa-tab').forEach(t=>t.addEventListener('click',()=>{document.querySelectorAll('.mfa-tab').forEach(x=>x.setAttribute('aria-selected','false'));document.querySelectorAll('.mfa-panel').forEach(x=>x.classList.remove('active'));t.setAttribute('aria-selected','true');document.getElementById(t.dataset.tab)?.classList.add('active')}));</script>
<p>کدهای بازیابی باقی‌مانده: <strong><?php echo $remaining; ?></strong></p>
<a href="<?php echo APP_BASE_URL; ?>/logout.php" class="btn btn-secondary" style="width:100%;justify-content:center">لغو و خروج</a>
</div></div></body></html>
