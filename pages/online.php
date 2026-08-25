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

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('online_users_realtime'); ?></h2>
            <div class="card-subtitle"><span id="online-count"><?php echo $initialCount; ?></span> <?php echo __('count_connections'); ?></div>
        </div>
    </div>

    <div id="online-table-container">
        <div class="empty-state"><div class="icon"><?php echo icon('moon'); ?></div><?php echo __('loading'); ?></div>
    </div>

    <div class="form-hint" style="margin-top:14px;">
        <span class="icon-inline"><?php echo icon('alert-triangle'); ?></span> <?php echo __('coa_hint'); ?>
    </div>
</div>

<script>
(function () {
    const baseUrl = '<?php echo APP_BASE_URL; ?>';
    const csrfToken = '<?php echo e(csrfToken()); ?>';

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function escapeAttr(str) {
        return escapeHtml(str).replace(/"/g, '&quot;');
    }

    function moonIcon() {
        return '<svg xmlns="http://www.w3.org/2000/svg" class="icon-svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c.132 0 .263 0 .393 0a7.5 7.5 0 0 0 7.92 12.446a9 9 0 1 1 -8.313 -12.454z"/></svg>';
    }

    function renderTable(rows) {
        document.getElementById('online-count').textContent = rows.length;
        const container = document.getElementById('online-table-container');

        if (rows.length === 0) {
            container.innerHTML = '<div class="empty-state"><div class="icon">' + moonIcon() + '</div>' + window.__t('no_online_users') + '</div>';
            return;
        }

        let html = '<div class="table-wrap"><table class="data-table"><thead><tr>' +
            window.__t('th_online_head') +
            window.__t('th_online_tail') +
            '</tr></thead><tbody>';

        rows.forEach(function (r) {
            html += '<tr>' +
                '<td class="mono">' + escapeHtml(r.username) + '</td>' +
                '<td>' + (r.full_name ? escapeHtml(r.full_name) : '<span class="text-muted">-</span>') + '</td>' +
                '<td>' + escapeHtml(r.acct_start_label) + '</td>' +
                '<td class="mono">' + escapeHtml(r.duration_label) + '</td>' +
                '<td class="mono">' + escapeHtml(r.upload_label) + '</td>' +
                '<td class="mono">' + escapeHtml(r.download_label) + '</td>' +
                '<td class="mono text-muted">' + escapeHtml(r.nas_ip) + '</td>' +
                '<td class="mono text-muted">' + escapeHtml(r.calling_station) + '</td>' +
                '<td><form method="POST" data-confirm="' + escapeAttr(window.__t('confirm_disconnect_user', {name: r.username})) + '">' +
                    '<input type="hidden" name="csrf_token" value="' + csrfToken + '">' +
                    '<input type="hidden" name="action" value="disconnect">' +
                    '<input type="hidden" name="username" value="' + escapeAttr(r.username) + '">' +
                    '<input type="hidden" name="session_id" value="' + escapeAttr(r.session_id) + '">' +
                    '<input type="hidden" name="nas_ip" value="' + escapeAttr(r.nas_ip) + '">' +
                    '<button type="submit" class="btn btn-danger btn-sm">' + window.__t('disconnect') + '</button>' +
                '</form></td>' +
            '</tr>';
        });

        html += '</tbody></table></div>';
        container.innerHTML = html;
    }

    let currentRequest = null;
    function loadOnline() {
        const controller = new AbortController();
        if (currentRequest) currentRequest.abort();
        currentRequest = controller;

        fetch(baseUrl + '/api/online_list.php', { signal: controller.signal })
            .then(function (res) { return res.json(); })
            .then(function (data) { renderTable(data.rows); })
            .catch(function (err) {
                if (err.name !== 'AbortError') console.error(window.__t('online_list_error'), err);
            });
    }

    loadOnline();

    // رفرش خودکار هر ۵ ثانیه (داده‌های آنلاین سریع تغییر می‌کنند) — فقط وقتی تب فعال است
    setInterval(function () {
        if (document.visibilityState === 'visible') {
            loadOnline();
        }
    }, 5000);
})();
</script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
