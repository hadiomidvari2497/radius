<?php
require_once __DIR__ . '/../includes/account_helpers.php';
requirePermission('api.manage');

$pageTitle = __('api_tokens');
$panelDb = getPanelDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => __('invalid_request')]);
            exit;
        }
        redirectWithMessage(APP_BASE_URL . '/pages/api_tokens.php', __('invalid_request'), 'error');
    }
    $action = $_POST['action'] ?? '';

    // ----- AJAX create token -----
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $panelDb->prepare('INSERT INTO api_tokens (panel_user_id, token_hash, name) VALUES (:uid, :h, :n)')
            ->execute(['uid' => $_SESSION['user_id'], 'h' => $tokenHash, 'n' => $name]);
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'api_token_created', 'api', null, $name);

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'token' => $rawToken, 'name' => $name], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // fallback: non-AJAX
        redirectWithMessage(APP_BASE_URL . '/pages/api_tokens.php', __('token_created'), 'success');
    }

    // ----- Delete / Toggle (still via form POST + redirect) -----
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $panelDb->prepare('DELETE FROM api_tokens WHERE id = :id AND panel_user_id = :uid')
            ->execute(['id' => $id, 'uid' => $_SESSION['user_id']]);
        redirectWithMessage(APP_BASE_URL . '/pages/api_tokens.php', __('token_deleted'), 'success');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $panelDb->prepare('UPDATE api_tokens SET is_active = NOT is_active WHERE id = :id AND panel_user_id = :uid')
            ->execute(['id' => $id, 'uid' => $_SESSION['user_id']]);
        redirectWithMessage(APP_BASE_URL . '/pages/api_tokens.php', __('token_toggled'), 'success');
    }
}

if (isAdmin()) {
    $tokens = $panelDb->query(
        'SELECT t.*, pu.username AS owner_name FROM api_tokens t
         LEFT JOIN panel_users pu ON pu.id = t.panel_user_id ORDER BY t.created_at DESC'
    )->fetchAll();
} else {
    $stmt = $panelDb->prepare('SELECT * FROM api_tokens WHERE panel_user_id = :uid ORDER BY created_at DESC');
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    $tokens = $stmt->fetchAll();
}

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">API Tokens</h2>
            <div class="card-subtitle"><?php echo __('api_tokens_subtitle'); ?></div>
        </div>
        <button class="btn btn-primary" data-modal-open="modal-create-token"><?php echo __('add_token'); ?></button>
    </div>

    <?php if (empty($tokens)): ?>
        <div class="empty-state"><div class="icon">🔑</div><?php echo __('no_api_token'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th><?php echo __('name_label'); ?></th><th><?php echo __('creator'); ?></th><th><?php echo __('last_used'); ?></th><th><?php echo __('status_label'); ?></th><th><?php echo __('actions'); ?></th></tr>
                </thead>
                <tbody>
                <?php foreach ($tokens as $t): ?>
                    <tr>
                        <td><?php echo e($t['name']); ?><br><span class="text-muted" style="font-size:0.7rem;"><?php echo e(substr($t['token_hash'], 0, 16)); ?>...</span></td>
                        <td class="text-muted"><?php echo e($t['owner_name'] ?? '-'); ?></td>
                        <td><?php echo $t['last_used_at'] ? formatDate($t['last_used_at']) : __('never'); ?></td>
                        <td>
                            <form method="POST" style="display:inline;">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?php echo $t['id']; ?>">
                                <button type="submit" class="badge status-<?php echo $t['is_active'] ? 'active' : 'disabled'; ?>" style="border:none;cursor:pointer;">
                                    <span class="dot"></span><?php echo $t['is_active'] ? __('active') : __('inactive'); ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" style="display:inline;" data-confirm="<?php echo __e('delete_token_confirm'); ?>">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo $t['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-sm"><?php echo __('delete'); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Create -->
<div class="modal-overlay" id="modal-create-token">
    <div class="modal-box">
        <div class="modal-box-header"><h3><?php echo __('create_new_token'); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
        <form id="create-token-form">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label class="form-label"><?php echo __('token_name'); ?></label>
                <input type="text" name="name" class="form-control" required placeholder="<?php echo __e('token_name_example'); ?>">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo __('create_token_label'); ?></button>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('create-token-form');
    if (!form) return;

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var submitBtn = form.querySelector('button[type="submit"]');
        submitBtn.disabled = true;
        submitBtn.textContent = window.__t('creating');

        var formData = new FormData(form);

        fetch(window.location.href, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            submitBtn.disabled = false;
            submitBtn.textContent = window.__t('create_token');

            if (!data.success) {
                Swal.fire({ title: window.__t('error'), text: data.error || window.__t('error_occurred'), icon: 'error', confirmButtonText: window.__t('ok') });
                return;
            }

            // Close the modal
            var modal = document.getElementById('modal-create-token');
            if (modal) modal.classList.remove('open');
            form.reset();

            // Show token in SweetAlert2
            Swal.fire({
                title: window.__t('token_created_title'),
                html: '<div style="direction:' + (document.documentElement.getAttribute('dir') || 'rtl') + ';text-align:' + (document.documentElement.getAttribute('dir') === 'ltr' ? 'left' : 'right') + ';">'
                    + '<p style="margin-bottom:12px;">' + window.__t('token_remember_message') + '</p>'
                    + '<div style="background:#1e293b;color:#e2e8f0;padding:14px 16px;border-radius:8px;direction:ltr;text-align:left;font-family:monospace;font-size:0.85rem;word-break:break-all;margin-bottom:12px;user-select:all;cursor:text;" id="token-display">' + escapeHtml(data.token) + '</div>'
                    + '<button type="button" class="swal2-confirm swal2-styled" id="copy-token-btn" style="margin-bottom:8px;width:100%;">' + window.__t('copy_token') + '</button>'
                    + '<p style="font-size:0.75rem;color:#94a3b8;margin-top:8px;">' + window.__t('token_once_only') + '</p>'
                    + '</div>',
                icon: 'info',
                confirmButtonText: window.__t('token_copied_close'),
                allowOutsideClick: false,
                allowEscapeKey: false,
                showCancelButton: false,
                didOpen: function () {
                    // Auto-select token text
                    var el = document.getElementById('token-display');
                    if (el) {
                        var range = document.createRange();
                        range.selectNodeContents(el);
                        var sel = window.getSelection();
                        sel.removeAllRanges();
                        sel.addRange(range);
                    }
                    // Copy button
                    var copyBtn = document.getElementById('copy-token-btn');
                    if (copyBtn) {
                        copyBtn.addEventListener('click', function () {
                            var text = document.getElementById('token-display').textContent;
                            navigator.clipboard.writeText(text).then(function () {
                                copyBtn.textContent = window.__t('copied');
                                copyBtn.style.backgroundColor = '#16a34a';
                                setTimeout(function () {
                                    copyBtn.textContent = window.__t('copy_token');
                                    copyBtn.style.backgroundColor = '';
                                }, 2000);
                            });
                        });
                    }
                }
            }).then(function () {
                // Reload page to show the new token in the table
                window.location.reload();
            });
        })
        .catch(function (err) {
            submitBtn.disabled = false;
            submitBtn.textContent = window.__t('create_token');
            console.error(err);
            Swal.fire({ title: window.__t('error'), text: window.__t('server_error'), icon: 'error', confirmButtonText: window.__t('ok') });
        });
    });
});

function escapeHtml(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}
</script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
