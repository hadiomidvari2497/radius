<?php
require_once __DIR__ . '/../includes/telegram_admin.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function telegramAdminApiReply(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') telegramAdminApiReply(['ok' => false, 'error' => 'Method not allowed'], 405);
$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 16384) telegramAdminApiReply(['ok' => false, 'error' => 'Request too large'], 413);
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
        $q = $db->prepare("SELECT COUNT(*) total, SUM(status='active') active, SUM(plan_expires_at IS NOT NULL AND plan_expires_at<NOW()) expired FROM accounts WHERE {$scope}");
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
        telegramAdminApiReply(['ok' => true, 'user' => ['username' => $user['username'], 'role' => $user['role_name']],
            'stats' => ['total' => (int)($stats['total'] ?? 0), 'active' => (int)($stats['active'] ?? 0), 'expired' => (int)($stats['expired'] ?? 0)],
            'plans' => $p->fetchAll()]);
    }

    if ($action === 'search') {
        $term = trim((string)($input['query'] ?? ''));
        if ($term === '' || mb_strlen($term) > 80) telegramAdminApiReply(['ok' => false, 'error' => 'عبارت جست‌وجو معتبر نیست.'], 422);
        $where = $isAdmin ? '1=1' : 'a.owner_id=:uid';
        $params = $isAdmin ? [] : ['uid' => (int)$user['id']];
        $where .= ' AND (a.username LIKE :q1 OR a.full_name LIKE :q2 OR a.mobile LIKE :q3)';
        $params += ['q1' => '%' . $term . '%', 'q2' => '%' . $term . '%', 'q3' => '%' . $term . '%'];
        $q = $db->prepare("SELECT a.id,a.username,a.full_name,a.status,a.plan_expires_at,p.name plan_name FROM accounts a LEFT JOIN plans p ON p.id=a.plan_id WHERE {$where} ORDER BY a.created_at DESC LIMIT 20");
        $q->execute($params);
        telegramAdminApiReply(['ok' => true, 'accounts' => $q->fetchAll()]);
    }

    if ($action === 'create' || $action === 'renew') {
        $requestId = strtolower((string)($input['request_id'] ?? ''));
        if (!preg_match('/^[a-f0-9]{32}$/', $requestId)) telegramAdminApiReply(['ok' => false, 'error' => 'شناسه درخواست معتبر نیست.'], 422);
        $db->prepare('DELETE FROM telegram_admin_action_requests WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)')->execute();
        try {
            $db->prepare('INSERT INTO telegram_admin_action_requests (user_id,request_id,action_key) VALUES (:uid,:rid,:action)')
                ->execute(['uid' => (int)$user['id'], 'rid' => $requestId, 'action' => $action]);
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') telegramAdminApiReply(['ok' => false, 'error' => 'این درخواست قبلاً پردازش شده است.'], 409);
            throw $e;
        }
        if ($action === 'create') {
            $result = telegramAdminCreateAccount($user, trim((string)($input['username'] ?? '')), (string)($input['password'] ?? ''), (int)($input['plan_id'] ?? 0));
        } else {
            if (empty($input['confirmed'])) telegramAdminApiReply(['ok' => false, 'error' => 'تمدید بدون تأیید نهایی مجاز نیست.'], 422);
            $result = telegramAdminRenewAccount($user, (int)($input['account_id'] ?? 0), (int)($input['plan_id'] ?? 0));
        }
        telegramAdminApiReply($result);
    }

    telegramAdminApiReply(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('Telegram Mini App API failed: ' . $e->getMessage());
    telegramAdminApiReply(['ok' => false, 'error' => 'خطای داخلی؛ دوباره تلاش کنید.'], 500);
}
