<?php
/**
 * api/rest.php
 * REST API v1 — Full CRUD for accounts, plans, groups, and more.
 * Token-based auth. Designed for bots (Telegram, etc.) and third-party integrations.
 *
 * Usage:
 *   GET  /api/rest.php?action=list_accounts&token=TOKEN
 *   POST /api/rest.php  { "action":"create_account", "token":"TOKEN", "username":"u", ... }
 *
 * All POST endpoints support JSON body OR form-encoded body (+ token in query string).
 * Token can also be passed via Authorization: Bearer <token> header.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/radius_sync.php';
require_once __DIR__ . '/../includes/settings_helper.php';
require_once __DIR__ . '/api_helpers.php';

header('Content-Type: application/json; charset=utf-8');

$GLOBALS['_apiStart']    = microtime(true);
$GLOBALS['_apiTokenId']  = null;
$GLOBALS['_apiUserId']   = null;
$GLOBALS['_apiUsername'] = null;
$GLOBALS['_apiAction']   = '';
$GLOBALS['_apiMethod']   = $_SERVER['REQUEST_METHOD'] ?? 'GET';

register_shutdown_function(function () {
    if (function_exists('apiAccessLog')) {
        $ms   = (int) round((microtime(true) - ($GLOBALS['_apiStart'] ?? microtime(true))) * 1000);
        $code = http_response_code() ?: 200;
        apiAccessLog(
            $GLOBALS['_apiTokenId']  ?? null,
            $GLOBALS['_apiUserId']   ?? null,
            $GLOBALS['_apiUsername'] ?? null,
            $GLOBALS['_apiAction']   ?? '',
            $GLOBALS['_apiMethod']   ?? 'GET',
            $code,
            $code >= 200 && $code < 300,
            $ms
        );
    }
});

// ── Helpers ────────────────────────────────────────────────
function apiError(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
function apiSuccess(array $data = []): void {
    echo json_encode(['success' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}
function apiParam(string $key, ?string $default = null): ?string {
    $json = $GLOBALS['_jsonBody'] ?? [];
    return $json[$key] ?? ($_POST[$key] ?? ($_GET[$key] ?? $default));
}

/** Check whether the authenticated API user may use an active plan. */
function apiCanUsePlan(PDO $db, int $planId): bool {
    if ($planId <= 0) return false;
    if (apiIsAdmin()) {
        $stmt = $db->prepare('SELECT id FROM plans WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $planId]);
        return (bool) $stmt->fetchColumn();
    }
    $stmt = $db->prepare(
        "SELECT p.id FROM plans p
         JOIN panel_users owner ON owner.id = p.owner_id
         JOIN roles owner_role ON owner_role.id = owner.role_id
         WHERE p.id = :pid AND p.is_active = 1
           AND (p.owner_id = :uid OR (owner_role.name = 'admin' AND EXISTS (
               SELECT 1 FROM reseller_plan_access rpa
               WHERE rpa.reseller_id = :rid AND rpa.plan_id = p.id
           )))"
    );
    $stmt->execute(['pid' => $planId, 'uid' => $_SESSION['user_id'], 'rid' => $_SESSION['user_id']]);
    return (bool) $stmt->fetchColumn();
}

// ── Read request body once ────────────────────────────────
$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];

// ── Auth ───────────────────────────────────────────────────
$token = $_GET['token'] ?? '';
if (!$token) {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $token = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    $token = str_replace('Bearer ', '', $token);
}
if (!$token) {
    $token = $body['token'] ?? '';
}
if (!$token) apiError('Token is required. Pass via ?token=, Authorization: Bearer, or JSON body.', 401);

$tokenHash = hash('sha256', $token);
$panelDb = getPanelDB();
$tok = $panelDb->prepare('SELECT * FROM api_tokens WHERE token_hash = :h AND is_active = 1');
$tok->execute(['h' => $tokenHash]);
$tokRow = $tok->fetch();
if (!$tokRow) apiError('Invalid or inactive token.', 403);

$pu = $panelDb->prepare('SELECT pu.*, r.name AS role_name FROM panel_users pu JOIN roles r ON r.id=pu.role_id WHERE pu.id=:id AND pu.is_active = 1');
$pu->execute(['id' => $tokRow['panel_user_id']]);
$apiUser = $pu->fetch();
if (!$apiUser) apiError('API user not found or inactive.', 403);

$panelDb->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = :id')->execute(['id' => $tokRow['id']]);

$_SESSION['user_id']   = $apiUser['id'];
$_SESSION['username']  = $apiUser['username'];
$_SESSION['role']      = $apiUser['role_name'];

$GLOBALS['_apiTokenId']  = (int) $tokRow['id'];
$GLOBALS['_apiUserId']   = (int) $apiUser['id'];
$GLOBALS['_apiUsername'] = $apiUser['username'];

$action  = $_GET['action']  ?? ($body['action']  ?? '');
$method  = $_SERVER['REQUEST_METHOD'];
$GLOBALS['_apiAction'] = (string) $action;
$_jsonBody = $body;  // make available to apiParam()

// ════════════════════════════════════════════════════════════
//  ACCOUNTS
// ════════════════════════════════════════════════════════════

if ($action === 'list_accounts') {
    $search = apiParam('q', '');
    $status = apiParam('status', '');
    $groupId= apiParam('group_id', '');
    $page   = max(1, (int) apiParam('page', '1'));
    $perPage= min(100, max(1, (int) apiParam('per_page', '50')));
    $offset = ($page - 1) * $perPage;

    $ownerFilter = apiOwnershipFilter('a');
    $where = [$ownerFilter['sql']];
    $params = $ownerFilter['params'];

    if ($search !== '') {
        $where[] = '(a.username LIKE :q1 OR a.full_name LIKE :q2)';
        $params['q1'] = "%{$search}%";
        $params['q2'] = "%{$search}%";
    }
    if ($status !== '') {
        $where[] = 'a.status = :status';
        $params['status'] = $status;
    }
    if ($groupId !== '') {
        $where[] = 'a.group_id = :gid';
        $params['gid'] = (int) $groupId;
    }

    $countSql = "SELECT COUNT(*) FROM accounts a WHERE " . implode(' AND ', $where);
    $cStmt = $panelDb->prepare($countSql);
    $cStmt->execute($params);
    $total = (int) $cStmt->fetchColumn();

    $sql = "SELECT a.*, g.name AS group_name, p.name AS plan_name,
                   p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb
            FROM accounts a
            LEFT JOIN account_groups g ON g.id = a.group_id
            LEFT JOIN plans p ON p.id = a.plan_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY a.created_at DESC LIMIT {$perPage} OFFSET {$offset}";
    $stmt = $panelDb->prepare($sql);
    $stmt->execute($params);
    $accounts = $stmt->fetchAll();

    apiSuccess([
        'accounts' => $accounts,
        'total'    => $total,
        'page'     => $page,
        'per_page' => $perPage,
    ]);
}

if ($action === 'get_account') {
    $username = apiParam('username', '');
    $id       = apiParam('id', '');
    if (!$username && !$id) apiError('username or id is required.');

    $acc = apiFindAccount(
        $id !== '' && $id !== null ? (int) $id : null,
        $username !== '' && $username !== null ? $username : null
    );
    if (!$acc) apiError('Account not found or access denied.', 404);

    $stmt = $panelDb->prepare("SELECT g.name AS group_name, p.name AS plan_name,
        p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb, p.duration_days, p.simultaneous_use
        FROM accounts a LEFT JOIN account_groups g ON g.id = a.group_id
        LEFT JOIN plans p ON p.id = a.plan_id WHERE a.id = :id");
    $stmt->execute(['id' => $acc['id']]);
    $extra = $stmt->fetch();
    apiSuccess(['account' => array_merge($acc, $extra ?: [])]);
}

if ($action === 'create_account') {
    $username = trim(apiParam('username', ''));
    $password = apiParam('password', '');
    $fullName = trim(apiParam('full_name', ''));
    $mobile   = trim(apiParam('mobile', ''));
    $groupId  = apiParam('group_id', '') !== '' ? (int) apiParam('group_id') : null;
    $planId   = apiParam('plan_id', '')  !== '' ? (int) apiParam('plan_id')  : null;
    $note     = trim(apiParam('note', ''));

    if ($username === '' || $password === '') apiError('username and password are required.');
    if (!preg_match('/^[a-zA-Z0-9_.\-]{3,64}$/', $username)) apiError('Invalid username format (3-64 chars, a-z, 0-9, ._-).');

    $quota = apiCheckQuota();
    if (!$quota['allowed']) apiError('Account creation quota exceeded. Contact admin.', 429);

    $check = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u');
    $check->execute(['u' => $username]);
    if ($check->fetch()) apiError('Username already exists.', 409);

    $planExpiresAt = null;
    $assignedAt = null;
    $plan = null;
    if ($planId) {
        $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
        $planStmt->execute(['id' => $planId]);
        $plan = $planStmt->fetch();
        if (!$plan) apiError('Plan not found.', 404);
        if (!apiCanUsePlan($panelDb, $planId)) {
            apiError('You cannot assign this plan.', 403);
        }
        if ($plan) {
            $assignedAt = date('Y-m-d H:i:s');
            $planExpiresAt = $plan['duration_days'] > 0
                ? date('Y-m-d H:i:s', strtotime("+{$plan['duration_days']} days"))
                : null;
        }
    }

    $panelDb->beginTransaction();
    $insert = $panelDb->prepare(
        'INSERT INTO accounts (username, owner_id, group_id, plan_id, full_name, mobile, note, status, plan_assigned_at, plan_expires_at)
         VALUES (:username, :owner_id, :group_id, :plan_id, :full_name, :mobile, :note, "active", :assigned_at, :expires_at)'
    );
    $insert->execute([
        'username'    => $username, 'owner_id'  => $_SESSION['user_id'], 'group_id' => $groupId,
        'plan_id'     => $planId,   'full_name' => $fullName,           'mobile'   => $mobile,
        'note'        => $note,     'assigned_at' => $assignedAt,        'expires_at' => $planExpiresAt,
    ]);
    $accountId = (int) $panelDb->lastInsertId();

    if ($planId && $plan) {
        $panelDb->prepare(
            'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb)
             VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl)'
        )->execute([
            'aid' => $accountId, 'pid' => $planId, 'pname' => $plan['name'],
            'by' => $_SESSION['user_id'], 'exp' => $planExpiresAt,
            'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'],
        ]);
    }
    $panelDb->commit();

    syncAccountToRadius($username, $password);
    if ($planId && $plan) setSimultaneousUse($username, (int) $plan['simultaneous_use']);

    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'account_created', 'account', $accountId, $username, null, [
        'username' => $username, 'full_name' => $fullName, 'mobile' => $mobile,
        'group_id' => $groupId, 'plan_id' => $planId, 'status' => 'active',
        'plan_expires_at' => $planExpiresAt,
    ]);
    apiSuccess(['account_id' => $accountId, 'username' => $username, 'plan_expires_at' => $planExpiresAt]);
}

if ($action === 'update_account') {
    $username = apiParam('username', '');
    $id       = apiParam('id', '');
    if (!$username && !$id) apiError('username or id is required.');

    $acc = apiFindAccount(
        $id !== '' && $id !== null ? (int) $id : null,
        $username !== '' && $username !== null ? $username : null
    );
    if (!$acc) apiError('Account not found or access denied.', 404);

    $newFullName = apiParam('full_name');
    $newMobile   = apiParam('mobile');
    $newNote     = apiParam('note');
    $newPassword = apiParam('password', '');
    $newGroupId  = apiParam('group_id');
    $newStatus   = apiParam('status', '');

    $updates = [];
    $params = ['id' => $acc['id']];
    if ($newFullName !== null) { $updates[] = 'full_name = :fn'; $params['fn'] = trim($newFullName); }
    if ($newMobile   !== null) { $updates[] = 'mobile = :mob';  $params['mob']= trim($newMobile); }
    if ($newNote     !== null) { $updates[] = 'note = :note';   $params['note'] = trim($newNote); }
    if ($newGroupId  !== null) { $updates[] = 'group_id = :gid'; $params['gid'] = $newGroupId === '' ? null : (int) $newGroupId; }
    if (in_array($newStatus, ['active','disabled','suspended','expired'])) {
        $updates[] = 'status = :st'; $params['st'] = $newStatus;
    }

    if ($updates) {
        $panelDb->prepare('UPDATE accounts SET ' . implode(', ', $updates) . ' WHERE id = :id')->execute($params);
    }

    if ($newPassword !== '') {
        syncAccountToRadius($acc['username'], $newPassword);
    }
    if ($newStatus && in_array($newStatus, ['active','disabled','suspended','expired'])) {
        setAccountRadiusEnabled($acc['username'], $newStatus === 'active');
    }

    $afterStmt = $panelDb->prepare('SELECT username, full_name, mobile, group_id, plan_id, status, plan_expires_at, note FROM accounts WHERE id = :id');
    $afterStmt->execute(['id' => $acc['id']]);
    $after = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $before = array_intersect_key($acc, array_flip(['username', 'full_name', 'mobile', 'group_id', 'plan_id', 'status', 'plan_expires_at', 'note']));
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'account_updated', 'account', $acc['id'], 'API update', $before, $after);
    apiSuccess(['account_id' => $acc['id'], 'username' => $acc['username']]);
}

if ($action === 'toggle_account') {
    $username = apiParam('username', '');
    $id       = apiParam('id', '');
    if (!$username && !$id) apiError('username or id is required.');
    $acc = apiFindAccount(
        $id !== '' && $id !== null ? (int) $id : null,
        $username !== '' && $username !== null ? $username : null
    );
    if (!$acc) apiError('Account not found or access denied.', 404);

    $newStatus = $acc['status'] === 'disabled' ? 'active' : 'disabled';
    $panelDb->prepare('UPDATE accounts SET status = :st WHERE id = :id')->execute(['st' => $newStatus, 'id' => $acc['id']]);
    setAccountRadiusEnabled($acc['username'], $newStatus === 'active');
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'account_toggled', 'account', $acc['id'], $newStatus,
        ['status' => $acc['status']], ['status' => $newStatus]);
    apiSuccess(['username' => $acc['username'], 'status' => $newStatus]);
}

if ($action === 'delete_account') {
    $username = apiParam('username', '');
    $id       = apiParam('id', '');
    if (!$username && !$id) apiError('username or id is required.');
    if (!apiCanDeleteAccounts()) apiError('You do not have permission to delete accounts.', 403);

    $acc = apiFindAccount(
        $id !== '' && $id !== null ? (int) $id : null,
        $username !== '' && $username !== null ? $username : null
    );
    if (!$acc) apiError('Account not found or access denied.', 404);

    $before = array_intersect_key($acc, array_flip(['username', 'full_name', 'mobile', 'group_id', 'plan_id', 'status', 'plan_expires_at', 'note']));
    removeAccountFromRadius($acc['username']);
    $panelDb->prepare('DELETE FROM accounts WHERE id = :id')->execute(['id' => $acc['id']]);
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'account_deleted', 'account', $acc['id'], $acc['username'], $before, null);
    apiSuccess(['username' => $acc['username'], 'deleted' => true]);
}

if ($action === 'renew_account') {
    $username = apiParam('username', '');
    $id       = apiParam('id', '');
    $planId   = (int) apiParam('plan_id', '0');
    if ((!$username && !$id) || !$planId) apiError('username/id and plan_id are required.');

    $acc = apiFindAccount(
        $id !== '' && $id !== null ? (int) $id : null,
        $username !== '' && $username !== null ? $username : null
    );
    if (!$acc) apiError('Account not found or access denied.', 404);

    $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
    $planStmt->execute(['id' => $planId]);
    $plan = $planStmt->fetch();
    if (!$plan) apiError('Plan not found.', 404);
    if (!apiCanUsePlan($panelDb, $planId)) apiError('You cannot use this plan.', 403);

    $expiresAt = $plan['duration_days'] > 0
        ? date('Y-m-d H:i:s', strtotime("+{$plan['duration_days']} days"))
        : null;

    $panelDb->prepare(
        'UPDATE accounts SET plan_id=:pid, plan_assigned_at=NOW(), plan_expires_at=:exp, used_upload_mb=0, used_download_mb=0, status="active"
         WHERE id=:id'
    )->execute(['pid' => $planId, 'exp' => $expiresAt, 'id' => $acc['id']]);

    $panelDb->prepare(
        'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb)
         VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl)'
    )->execute([
        'aid' => $acc['id'], 'pid' => $planId, 'pname' => $plan['name'],
        'by' => $_SESSION['user_id'], 'exp' => $expiresAt,
        'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'],
    ]);

    // Reset quota in RADIUS
    $radiusDb = getRadiusDB();
    $radiusDb->prepare('DELETE FROM radacct WHERE username = :u')->execute(['u' => $acc['username']]);
    // Re-sync
    setSimultaneousUse($acc['username'], (int) $plan['simultaneous_use']);
    setAccountExpiration($acc['username'], $expiresAt);
    setAccountRadiusEnabled($acc['username'], true);

    $afterStmt = $panelDb->prepare('SELECT username, plan_id, status, plan_expires_at, used_upload_mb, used_download_mb FROM accounts WHERE id = :id');
    $afterStmt->execute(['id' => $acc['id']]);
    $after = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $before = array_intersect_key($acc, array_flip(['username', 'plan_id', 'status', 'plan_expires_at', 'used_upload_mb', 'used_download_mb']));
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'account_renewed', 'account', $acc['id'], "Plan: {$plan['name']}", $before, $after);
    apiSuccess(['username' => $acc['username'], 'plan' => $plan['name'], 'expires_at' => $expiresAt]);
}

// ════════════════════════════════════════════════════════════
//  PLANS
// ════════════════════════════════════════════════════════════

if ($action === 'list_plans') {
    if (apiIsAdmin()) {
        $stmt = $panelDb->query('SELECT p.*, pu.username AS owner_name FROM plans p LEFT JOIN panel_users pu ON pu.id=p.owner_id ORDER BY p.id DESC');
    } else {
        $stmt = $panelDb->prepare(
            "SELECT p.*, pu.username AS owner_name
             FROM plans p LEFT JOIN panel_users pu ON pu.id=p.owner_id
             WHERE p.is_active = 1 AND (
                 p.owner_id = :uid OR EXISTS (
                     SELECT 1 FROM reseller_plan_access rpa
                     JOIN panel_users owner ON owner.id = p.owner_id
                     JOIN roles owner_role ON owner_role.id = owner.role_id
                     WHERE rpa.reseller_id = :rid AND rpa.plan_id = p.id AND owner_role.name = 'admin'
                 )
             )
             ORDER BY p.id DESC"
        );
        $stmt->execute(['uid' => $_SESSION['user_id'], 'rid' => $_SESSION['user_id']]);
    }
    apiSuccess(['plans' => $stmt->fetchAll()]);
}

if ($action === 'get_plan') {
    $planId = (int) apiParam('id', '0');
    if (!$planId) apiError('plan id is required.');
    $stmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
    $stmt->execute(['id' => $planId]);
    $plan = $stmt->fetch();
    if (!$plan) apiError('Plan not found.', 404);
    if (!apiIsAdmin() && !apiCanUsePlan($panelDb, $planId)) apiError('Plan not found or access denied.', 404);
    apiSuccess(['plan' => $plan]);
}

if ($action === 'create_plan') {
    if (!apiCanManagePlans()) apiError('You do not have permission to manage plans.', 403);

    $name        = trim(apiParam('name', ''));
    $description = trim(apiParam('description', ''));
    $durationDays= (int) apiParam('duration_days', '30');
    $limitMode   = apiParam('limit_mode', 'separate'); // separate | total | unlimited
    $simultaneous= max(1, (int) apiParam('simultaneous_use', '1'));

    if ($name === '') apiError('Plan name is required.');

    $uploadLimit = $downloadLimit = $totalLimit = null;
    if ($limitMode === 'separate') {
        $ul = apiParam('upload_limit_mb');
        $dl = apiParam('download_limit_mb');
        $uploadLimit  = ($ul !== null && $ul !== '') ? (int) $ul : null;
        $downloadLimit= ($dl !== null && $dl !== '') ? (int) $dl : null;
    } elseif ($limitMode === 'total') {
        $tl = apiParam('total_limit_mb');
        $totalLimit = ($tl !== null && $tl !== '') ? (int) $tl : null;
    }

    $panelDb->prepare(
        'INSERT INTO plans (owner_id, name, description, duration_days, upload_limit_mb, download_limit_mb, total_limit_mb, simultaneous_use)
         VALUES (:oid, :name, :desc, :days, :ul, :dl, :tl, :su)'
    )->execute([
        'oid' => $_SESSION['user_id'], 'name' => $name, 'desc' => $description, 'days' => $durationDays,
        'ul' => $uploadLimit, 'dl' => $downloadLimit, 'tl' => $totalLimit, 'su' => $simultaneous,
    ]);
    $planId = (int) $panelDb->lastInsertId();
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_created', 'plan', $planId, $name, null, [
        'name' => $name, 'description' => $description, 'duration_days' => $durationDays,
        'upload_limit_mb' => $uploadLimit, 'download_limit_mb' => $downloadLimit,
        'total_limit_mb' => $totalLimit, 'simultaneous_use' => $simultaneous, 'is_active' => 1,
    ]);
    apiSuccess(['plan_id' => $planId, 'name' => $name]);
}


if ($action === 'update_plan') {
    if (!apiCanManagePlans()) apiError('You do not have permission to manage plans.', 403);
    $planId = (int) apiParam('id', '0');
    if (!$planId) apiError('plan id is required.');

    $stmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
    $stmt->execute(['id' => $planId]);
    $plan = $stmt->fetch();
    if (!$plan) apiError('Plan not found.', 404);
    if (!apiIsAdmin() && (int) $plan['owner_id'] !== (int) $_SESSION['user_id']) {
        apiError('You cannot modify this plan.', 403);
    }

    $updates = [];
    $params = ['id' => $planId];
    $map = [
        'name'              => 'name',
        'description'       => 'description',
        'duration_days'     => 'duration_days',
        'simultaneous_use'  => 'simultaneous_use',
        'upload_limit_mb'   => 'upload_limit_mb',
        'download_limit_mb' => 'download_limit_mb',
        'total_limit_mb'    => 'total_limit_mb',
    ];
    foreach ($map as $key => $field) {
        $v = apiParam($key);
        if ($v === null) continue;
        if (in_array($field, ['duration_days', 'simultaneous_use'], true)) {
            $updates[] = "$field = :$field"; $params[$field] = (int) $v;
        } elseif (in_array($field, ['upload_limit_mb', 'download_limit_mb', 'total_limit_mb'], true)) {
            $updates[] = "$field = :$field"; $params[$field] = ($v === '' ? null : (int) $v);
        } else {
            $updates[] = "$field = :$field"; $params[$field] = trim((string) $v);
        }
    }

    if ($updates) {
        $panelDb->prepare('UPDATE plans SET ' . implode(', ', $updates) . ' WHERE id = :id')->execute($params);
    }
    $afterStmt = $panelDb->prepare('SELECT name, description, duration_days, simultaneous_use, upload_limit_mb, download_limit_mb, total_limit_mb, is_active FROM plans WHERE id = :id');
    $afterStmt->execute(['id' => $planId]);
    $after = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $before = array_intersect_key($plan, array_flip(['name', 'description', 'duration_days', 'simultaneous_use', 'upload_limit_mb', 'download_limit_mb', 'total_limit_mb', 'is_active']));
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_updated', 'plan', $planId, $plan['name'], $before, $after);
    apiSuccess(['plan_id' => $planId]);
}

if ($action === 'delete_plan') {
    if (!apiCanManagePlans()) apiError('You do not have permission to manage plans.', 403);
    $planId = (int) apiParam('id', '0');
    if (!$planId) apiError('plan id is required.');

    $stmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
    $stmt->execute(['id' => $planId]);
    $plan = $stmt->fetch();
    if (!$plan) apiError('Plan not found.', 404);
    if (!apiIsAdmin() && (int) $plan['owner_id'] !== (int) $_SESSION['user_id']) {
        apiError('You cannot delete this plan.', 403);
    }

    $before = array_intersect_key($plan, array_flip(['name', 'description', 'duration_days', 'simultaneous_use', 'upload_limit_mb', 'download_limit_mb', 'total_limit_mb', 'is_active']));
    $panelDb->prepare('DELETE FROM plans WHERE id = :id')->execute(['id' => $planId]);
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'plan_deleted', 'plan', $planId, $plan['name'], $before, null);
    apiSuccess(['deleted' => true]);
}

// ════════════════════════════════════════════════════════════
//  GROUPS
// ════════════════════════════════════════════════════════════

if ($action === 'list_groups') {
    if (apiIsAdmin()) {
        $stmt = $panelDb->query('SELECT g.*, (SELECT COUNT(*) FROM accounts a WHERE a.group_id=g.id) AS account_count
                                 FROM account_groups g ORDER BY g.id DESC');
    } else {
        $stmt = $panelDb->prepare('SELECT g.*, (SELECT COUNT(*) FROM accounts a WHERE a.group_id=g.id) AS account_count
                                   FROM account_groups g WHERE g.owner_id = :uid ORDER BY g.id DESC');
        $stmt->execute(['uid' => $_SESSION['user_id']]);
    }
    apiSuccess(['groups' => $stmt->fetchAll()]);
}

if ($action === 'create_group') {
    $name  = trim(apiParam('name', ''));
    $color = trim(apiParam('color', '#6366f1'));
    if ($name === '') apiError('Group name is required.');
    $panelDb->prepare('INSERT INTO account_groups (owner_id, name, color) VALUES (:oid, :n, :c)')
        ->execute(['oid' => $_SESSION['user_id'], 'n' => $name, 'c' => $color]);
    $gid = (int) $panelDb->lastInsertId();
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'group_created', 'group', $gid, $name);
    apiSuccess(['group_id' => $gid, 'name' => $name]);
}

// ════════════════════════════════════════════════════════════
//  DASHBOARD & ONLINE
// ════════════════════════════════════════════════════════════

if ($action === 'online_users') {
    $radiusDb = getRadiusDB();
    $stmt = $radiusDb->query("SELECT username, acctstarttime, nasipaddress, callingstationid,
        acctinputoctets, acctoutputoctets FROM radacct WHERE acctstoptime IS NULL");
    $online = $stmt->fetchAll();

    if (!apiIsAdmin()) {
        $mine = $panelDb->prepare('SELECT username FROM accounts WHERE owner_id = :uid');
        $mine->execute(['uid' => $_SESSION['user_id']]);
        $allowed = array_flip($mine->fetchAll(\PDO::FETCH_COLUMN));
        $online = array_values(array_filter($online, function ($s) use ($allowed) {
            return isset($allowed[$s['username']]);
        }));
    }
    apiSuccess(['online_users' => $online]);
}

if ($action === 'dashboard_stats') {
    if (apiIsAdmin()) {
        $total  = (int) $panelDb->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
        $active = (int) $panelDb->query("SELECT COUNT(*) FROM accounts WHERE status='active'")->fetchColumn();
        $online = (int) getRadiusDB()->query("SELECT COUNT(*) FROM radacct WHERE acctstoptime IS NULL")->fetchColumn();
    } else {
        $uid = (int) $_SESSION['user_id'];
        $total  = (int) $panelDb->query("SELECT COUNT(*) FROM accounts WHERE owner_id = {$uid}")->fetchColumn();
        $active = (int) $panelDb->query("SELECT COUNT(*) FROM accounts WHERE owner_id = {$uid} AND status='active'")->fetchColumn();
        $mineUsernames = $panelDb->query("SELECT username FROM accounts WHERE owner_id = {$uid}")->fetchAll(\PDO::FETCH_COLUMN);
        $online = 0;
        if ($mineUsernames) {
            $in = implode(',', array_map(function ($u) { return '"' . addslashes($u) . '"'; }, $mineUsernames));
            $online = (int) getRadiusDB()->query("SELECT COUNT(*) FROM radacct WHERE acctstoptime IS NULL AND username IN ({$in})")->fetchColumn();
        }
    }
    apiSuccess(['total_accounts' => $total, 'active_accounts' => $active, 'online_users' => $online]);
}

if ($action === 'traffic_report') {
    $username = apiParam('username', '');
    if (!$username) apiError('username is required.');

    if (!apiIsAdmin()) {
        $stmt = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u AND owner_id = :uid');
        $stmt->execute(['u' => $username, 'uid' => $_SESSION['user_id']]);
        if (!$stmt->fetch()) apiError('Account not found or access denied.', 404);
    }

    $radiusDb = getRadiusDB();
    $stmt = $radiusDb->prepare(
        'SELECT SUM(acctinputoctets) AS upload_bytes, SUM(acctoutputoctets) AS download_bytes
         FROM radacct WHERE username = :u AND acctstoptime IS NOT NULL'
    );
    $stmt->execute(['u' => $username]);
    $row = $stmt->fetch();
    apiSuccess([
        'username'       => $username,
        'upload_mb'      => round(($row['upload_bytes'] ?? 0) / 1048576, 2),
        'download_mb'    => round(($row['download_bytes'] ?? 0) / 1048576, 2),
    ]);
}

// ════════════════════════════════════════════════════════════
//  QUOTA
// ════════════════════════════════════════════════════════════

if ($action === 'my_quota') {
    apiSuccess(['quota' => apiCheckQuota()]);
}

// ════════════════════════════════════════════════════════════
//  RADIUS ATTRIBUTES (Phase 1)
// ════════════════════════════════════════════════════════════

require_once __DIR__ . '/../includes/radius_attrs.php';

if ($action === 'list_vendors') {
    apiSuccess(['vendors' => getRadiusVendors()]);
}

if ($action === 'list_attributes') {
    $vendorId = apiParam('vendor_id') !== '' ? (int) apiParam('vendor_id') : null;
    apiSuccess(['attributes' => getRadiusAttributes($vendorId)]);
}

if ($action === 'get_account_attrs') {
    $username = apiParam('username', '');
    $id       = apiParam('id', '');
    if (!$username && !$id) apiError('username or id is required.');
    $acc = apiFindAccount(
        $id !== '' && $id !== null ? (int) $id : null,
        $username !== '' && $username !== null ? $username : null
    );
    if (!$acc) apiError('Account not found or access denied.', 404);

    apiSuccess(['account_id' => $acc['id'], 'username' => $acc['username'], 'attributes' => getAccountAttributes($acc['id'])]);
}

if ($action === 'save_account_attrs') {
    $username = apiParam('username', '');
    $id       = apiParam('id', '');
    if (!$username && !$id) apiError('username or id is required.');
    $acc = apiFindAccount(
        $id !== '' && $id !== null ? (int) $id : null,
        $username !== '' && $username !== null ? $username : null
    );
    if (!$acc) apiError('Account not found or access denied.', 404);

    // attrs should be JSON array: [{"attribute_id": 1, "attr_value": "192.168.1.1"}, ...]
    $attrsRaw = apiParam('attrs', '');
    if (is_string($attrsRaw)) {
        $attrsRaw = json_decode($attrsRaw, true) ?: [];
    }
    if (!is_array($attrsRaw)) apiError('attrs must be a JSON array.');

    $result = saveAccountAttributes($acc['id'], $attrsRaw);
    apiLogActivity($_SESSION['user_id'], $_SESSION['username'], 'account_attrs_saved', 'account', $acc['id'], count($attrsRaw) . ' attribute(s)');
    apiSuccess($result);
}

// ════════════════════════════════════════════════════════════
apiError('Unknown action. Available: list_accounts, get_account, create_account, update_account, toggle_account, delete_account, renew_account, list_plans, get_plan, create_plan, update_plan, delete_plan, list_groups, create_group, online_users, dashboard_stats, traffic_report, my_quota, list_vendors, list_attributes, get_account_attrs, save_account_attrs', 404);
