<?php
require_once __DIR__ . '/../includes/telegram_admin.php';
require_once __DIR__ . '/../includes/telegram_user_management.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function telegramAdminApiReply(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function telegramAdminApiClaimRequest(PDO $db, array $user, array $input, string $action): void
{
    $requestId = strtolower((string)($input['request_id'] ?? ''));
    if (!preg_match('/^[a-f0-9]{32}$/', $requestId)) {
        telegramAdminApiReply(['ok' => false, 'error' => 'شناسه درخواست معتبر نیست.'], 422);
    }
    $db->prepare('DELETE FROM telegram_admin_action_requests WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)')->execute();
    try {
        $db->prepare('INSERT INTO telegram_admin_action_requests (user_id,request_id,action_key) VALUES (:uid,:rid,:action)')
            ->execute(['uid' => (int)$user['id'], 'rid' => $requestId, 'action' => $action]);
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '23000') {
            telegramAdminApiReply(['ok' => false, 'error' => 'این درخواست قبلاً پردازش شده است.'], 409);
        }
        throw $e;
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') telegramAdminApiReply(['ok' => false, 'error' => 'Method not allowed'], 405);
$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 32768) telegramAdminApiReply(['ok' => false, 'error' => 'Request too large'], 413);
$input = json_decode($raw, true);
if (!is_array($input)) telegramAdminApiReply(['ok' => false, 'error' => 'Invalid request'], 400);

$verified = telegramAdminVerifyWebAppInitData((string)($input['initData'] ?? ''));
if (!$verified) telegramAdminApiReply(['ok' => false, 'error' => 'اعتبار نشست تلگرام منقضی یا نامعتبر است. Mini App را دوباره باز کنید.'], 401);
$user = $verified['identity'];
$db = getPanelDB();
$isAdmin = ($user['role_name'] ?? '') === 'admin';
$action = (string)($input['action'] ?? '');

try {
    if ($action === 'bootstrap') {
        $scope = $isAdmin ? '1=1' : 'owner_id=:uid';
        $q = $db->prepare("SELECT COUNT(*) total,
            SUM(status='active') active,
            SUM(status='disabled') disabled,
            SUM(plan_expires_at IS NOT NULL AND plan_expires_at<NOW() AND status<>'disabled') expired
            FROM accounts WHERE {$scope}");
        $q->execute($isAdmin ? [] : ['uid' => (int)$user['id']]);
        $stats = $q->fetch() ?: [];
        if ($isAdmin) {
            $p = $db->query('SELECT id,name,duration_days,total_limit_mb,upload_limit_mb,download_limit_mb FROM plans WHERE is_active=1 ORDER BY name');
        } else {
            $p = $db->prepare(
                "SELECT p.id,p.name,p.duration_days,p.total_limit_mb,p.upload_limit_mb,p.download_limit_mb
                 FROM plans p JOIN panel_users owner ON owner.id=p.owner_id JOIN roles owner_role ON owner_role.id=owner.role_id
                 WHERE p.is_active=1 AND (p.owner_id=:uid OR (owner_role.name='admin' AND EXISTS
                   (SELECT 1 FROM reseller_plan_access rpa WHERE rpa.reseller_id=:rid AND rpa.plan_id=p.id))) ORDER BY p.name"
            );
            $p->execute(['uid' => (int)$user['id'], 'rid' => (int)$user['id']]);
        }
        $context = telegramUserManagementBootstrap($user);
        telegramAdminApiReply([
            'ok' => true,
            'user' => ['username' => $user['username'], 'role' => $user['role_name']],
            'stats' => [
                'total' => (int)($stats['total'] ?? 0),
                'active' => (int)($stats['active'] ?? 0),
                'expired' => (int)($stats['expired'] ?? 0),
                'disabled' => (int)($stats['disabled'] ?? 0),
            ],
            'plans' => $p->fetchAll(),
            'groups' => $context['groups'],
            'attributes' => $context['attributes'],
            'can_delete' => $context['can_delete'],
            'quota' => $isAdmin ? null : (function () use ($db, $user) {
                $q = $db->prepare('SELECT user_quota FROM panel_users WHERE id=:id');
                $q->execute(['id' => (int)$user['id']]);
                $v = $q->fetchColumn();
                return $v === null ? null : (int)$v;
            })(),
        ]);
    }

    if ($action === 'list' || $action === 'search') {
        $term = trim((string)($input['query'] ?? ''));
        if (mb_strlen($term) > 80) telegramAdminApiReply(['ok' => false, 'error' => 'عبارت جست‌وجو بیش از حد طولانی است.'], 422);
        $groupId = isset($input['group_id']) && (int)$input['group_id'] > 0 ? (int)$input['group_id'] : null;
        $status = trim((string)($input['status'] ?? ''));
        $offset = max(0, min(1000000, (int)($input['offset'] ?? 0)));
        $accounts = telegramUserManagementList($user, $term, $status, $groupId, 40, $offset);
        telegramAdminApiReply(['ok' => true, 'accounts' => $accounts, 'has_more' => count($accounts) === 40, 'next_offset' => $offset + count($accounts)]);
    }

    if ($action === 'detail') {
        $account = telegramUserManagementDetail($user, (int)($input['account_id'] ?? 0));
        if (!$account) telegramAdminApiReply(['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'], 404);
        telegramAdminApiReply(['ok' => true, 'account' => $account]);
    }

    if ($action === 'create' || $action === 'update' || $action === 'renew' || $action === 'set_status' || $action === 'delete') {
        if (in_array($action, ['renew', 'set_status', 'delete'], true) && empty($input['confirmed'])) {
            telegramAdminApiReply(['ok' => false, 'error' => 'برای این عملیات تأیید نهایی لازم است.'], 422);
        }
        telegramAdminApiClaimRequest($db, $user, $input, $action);
        if ($action === 'create') {
            $result = telegramUserManagementCreate($user, $input);
        } elseif ($action === 'update') {
            $result = telegramUserManagementUpdate($user, (int)($input['account_id'] ?? 0), $input);
        } elseif ($action === 'renew') {
            $result = telegramAdminRenewAccount($user, (int)($input['account_id'] ?? 0), (int)($input['plan_id'] ?? 0));
        } elseif ($action === 'set_status') {
            $result = telegramUserManagementSetStatus($user, (int)($input['account_id'] ?? 0), (string)($input['status'] ?? ''));
        } else {
            $result = telegramUserManagementDelete($user, (int)($input['account_id'] ?? 0));
        }
        telegramAdminApiReply($result);
    }

    telegramAdminApiReply(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('Telegram Mini App API failed: ' . $e->getMessage());
    telegramAdminApiReply(['ok' => false, 'error' => 'خطای داخلی؛ دوباره تلاش کنید.'], 500);
}
