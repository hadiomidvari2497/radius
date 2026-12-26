<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/radius_sync.php';

$pageTitle = __('online_users');
$panelDb = getPanelDB();
$radiusDb = getRadiusDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'disconnect') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/online.php', __('invalid_request'), 'error');
    }

    $username = $_POST['username'] ?? '';
    $sessionId = $_POST['session_id'] ?? '';
    $nasIp = $_POST['nas_ip'] ?? '';

    // بررسی مالکیت
    $check = $panelDb->prepare('SELECT * FROM accounts WHERE username = :u');
    $check->execute(['u' => $username]);
    $account = $check->fetch();
    if (!$account || !canAccessAccount($account)) {
        redirectWithMessage(APP_BASE_URL . '/pages/online.php', __('forbidden'), 'error');
    }

    $nasStmt = $panelDb->prepare('SELECT * FROM nas_devices WHERE nas_ip = :ip');
    $nasStmt->execute(['ip' => $nasIp]);
    $nas = $nasStmt->fetch();

    if (!$nas) {
        redirectWithMessage(APP_BASE_URL . '/pages/online.php', __('nas_not_defined'), 'error');
    }

    $result = disconnectActiveSession($username, $nas['nas_ip'], $nas['secret'], $sessionId);
    logActivity($_SESSION['user_id'], $_SESSION['username'], 'session_disconnect', 'account', $account['id'], $result['message']);
    redirectWithMessage(APP_BASE_URL . '/pages/online.php', $result['message'], $result['success'] ? 'success' : 'error');
}

// ---- لیست کاربران آنلاین ----
// (لیست اولیه فقط برای نمایش سریع موقع لود اول؛ بعدش JS با fetch جدول را به‌روز نگه می‌دارد)
if (isAdmin()) {
    $myAccounts = $panelDb->query('SELECT username, id AS account_id, full_name FROM accounts')->fetchAll();
} else {
    $usernamesStmt = $panelDb->prepare('SELECT username, id AS account_id, full_name FROM accounts WHERE owner_id = :uid');
    $usernamesStmt->execute(['uid' => $_SESSION['user_id']]);
    $myAccounts = $usernamesStmt->fetchAll();
}

$usernameMap = [];
foreach ($myAccounts as $a) $usernameMap[$a['username']] = $a;

$initialCount = 0;
if (!empty($usernameMap)) {
    $placeholders = implode(',', array_fill(0, count($usernameMap), '?'));
    $stmt = $radiusDb->prepare("SELECT COUNT(*) AS c FROM radacct WHERE acctstoptime IS NULL AND username IN ($placeholders)");
    $stmt->execute(array_keys($usernameMap));
    $initialCount = (int) $stmt->fetch()['c'];
}

$asset = static function (string $path): string {
    return e(APP_BASE_URL . '/' . $path . '?v=' . (int) @filemtime(__DIR__ . '/../' . $path));
};

require_once __DIR__ . '/../includes/layout_header.php';
?>
<link rel="stylesheet" href="<?php echo $asset('assets/css/ops.css'); ?>">
<div class="ox" id="ox-online" data-base="<?php echo e(APP_BASE_URL); ?>">
    <div class="ox-stats">
        <div class="ox-panel ox-live"><small><?php echo __('online_users_realtime'); ?></small><b id="ox-sessions"><?php echo $initialCount; ?></b></div>
        <div class="ox-panel"><small><?php echo __('ox_unique'); ?></small><b id="ox-users">—</b></div>
        <div class="ox-panel"><small>NAS</small><b id="ox-nas-count">—</b></div>
        <div class="ox-panel"><small><?php echo __('ox_traffic'); ?></small><b id="ox-traffic" dir="ltr">—</b></div>
    </div>

    <div class="ox-bar">
        <input type="search" class="form-control" id="ox-q" placeholder="<?php echo __e('ox_search_online'); ?>" aria-label="<?php echo __e('ox_search_online'); ?>">
        <select class="form-control" id="ox-nas" aria-label="NAS"><option value=""><?php echo __('ox_all_nas'); ?></option></select>
        <select class="form-control" id="ox-sort" aria-label="<?php echo __e('ox_sort_recent'); ?>">
            <option value=""><?php echo __('ox_sort_recent'); ?></option>
            <option value="duration_sec"><?php echo __('ox_sort_duration'); ?></option>
            <option value="bytes"><?php echo __('ox_sort_traffic'); ?></option>
        </select>
        <button type="button" class="btn btn-secondary" id="ox-pause" aria-pressed="false" data-pause="<?php echo __e('ox_pause'); ?>" data-resume="<?php echo __e('ox_resume'); ?>"><?php echo __('ox_pause'); ?></button>
    </div>
    <p class="ox-warn" id="ox-error" role="status"></p>

    <ul class="ox-sessions" id="ox-list"><li class="ox-empty"><?php echo __('loading'); ?></li></ul>
    <p class="ox-sub"><?php echo __('coa_hint'); ?></p>

    <form method="POST" id="ox-disconnect" hidden>
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="disconnect">
        <input type="hidden" name="username"><input type="hidden" name="session_id"><input type="hidden" name="nas_ip">
    </form>
</div>
<script src="<?php echo $asset('assets/js/ops.js'); ?>"></script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
