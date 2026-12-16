<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mfa.php';

if (!empty($_SESSION['mfa_pending_user_id'])) {
    $pendingCfg = mfaGetUserConfig((int)$_SESSION['mfa_pending_user_id']);
    $hasPrimary = !empty($pendingCfg['totp_enabled']) || !empty($pendingCfg['telegram_enabled']);
    header('Location: ' . APP_BASE_URL . ($hasPrimary ? '/mfa_verify.php' : '/mfa_setup.php'));
    exit;
}

if (isLoggedIn()) {
    if (currentUser() !== null) {
        header('Location: ' . APP_BASE_URL . (empty($_SESSION['mfa_verified']) ? '/mfa_setup.php' : '/index.php'));
        exit;
    }
    logoutUser();
}

// تغییر زبان از طریق query string (سوییچر زبان صفحه لاگین)
if (!empty($_GET['lang'])) { setCurrentLang($_GET['lang']); header('Location: ' . APP_BASE_URL . '/login.php'); exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = __('invalid_request_reload');
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = __('enter_credentials');
        } elseif (attemptLogin($username, $password)) {
            header('Location: ' . APP_BASE_URL . '/mfa_setup.php');
            exit;
        } else {
            $error = __('invalid_credentials');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo __e('login_page_title'); ?> | <?php echo e(APP_NAME); ?></title>
    <?php require __DIR__ . '/includes/favicon_tags.php'; ?>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/style.css">
</head>
<body>
<div class="login-screen">
    <div class="login-card">
        <div class="login-brand">
            <img src="<?php echo APP_BASE_URL; ?>/assets/img/logo.png" alt="<?php echo e(APP_NAME); ?>" width="56" height="56" style="margin-bottom:14px;">
            <h1><?php echo e(APP_NAME); ?></h1>
            <p><?php echo __('login_subtitle'); ?></p>
        </div>

        <?php if ($error): ?>
            <div class="alert error"><?php echo e($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <?php echo csrfField(); ?>
            <div class="form-group">
                <label class="form-label" for="username"><?php echo __('username_label'); ?></label>
                <input type="text" id="username" name="username" class="form-control" required autofocus
                       value="<?php echo e($_POST['username'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="password"><?php echo __('password_label'); ?></label>
                <input type="password" id="password" name="password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%; justify-content:center;">
                ورود به پنل
            </button>
        </form>
    </div>
</div>
</body>
</html>
