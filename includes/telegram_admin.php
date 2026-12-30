<?php
/**
 * Telegram administration entry points.
 * Every update is authorized against the MFA-verified Telegram chat binding.
 */
require_once __DIR__ . '/mfa.php';
require_once __DIR__ . '/audit_log.php';
require_once __DIR__ . '/radius_sync.php';
require_once __DIR__ . '/telegram_user_management.php';

function telegramAdminApi(string $method, array $payload): array
{
    $cfg = telegramBotConfig();
    if ($cfg['token'] === '') return ['ok' => false, 'error' => 'ربات تنظیم نشده است.'];
    $url = 'https://api.telegram.org/bot' . rawurlencode($cfg['token']) . '/' . $method;
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n",
        'content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        'timeout' => 8,
        'ignore_errors' => true,
    ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $raw = @file_get_contents($url, false, $ctx);
    $data = $raw !== false ? json_decode($raw, true) : null;
    return is_array($data) && !empty($data['ok'])
        ? ['ok' => true, 'result' => $data['result'] ?? null]
        : ['ok' => false, 'error' => is_array($data) ? (string)($data['description'] ?? 'Telegram API error') : 'ارتباط با تلگرام برقرار نشد.'];
}

function telegramAdminSend(int|string $chatId, string $text, ?array $keyboard = null): void
{
    $payload = ['chat_id' => (string)$chatId, 'text' => $text, 'disable_web_page_preview' => true];
    if ($keyboard !== null) $payload['reply_markup'] = ['inline_keyboard' => $keyboard];
    $r = telegramAdminApi('sendMessage', $payload);
    if (!$r['ok']) error_log('HD Radius Telegram admin send failed: ' . $r['error']);
}

function telegramAdminIdentity(string $chatId): ?array
{
    $stmt = getPanelDB()->prepare(
        'SELECT pu.id, pu.username, pu.full_name, r.name AS role_name
         FROM panel_user_mfa m
         JOIN panel_users pu ON pu.id = m.user_id
         JOIN roles r ON r.id = pu.role_id
         WHERE m.telegram_chat_id = :chat AND m.telegram_enabled = 1 AND pu.is_active = 1
         LIMIT 1'
    );
    $stmt->execute(['chat' => $chatId]);
    $matches = $stmt->fetchAll();
    return count($matches) === 1 ? $matches[0] : null;
}

function telegramAdminAudit(array $user, string $action, string $targetType = 'telegram', ?string $targetId = null, array $details = [], string $result = 'success'): void
{
    writeAuditEvent([
        'actor_id' => (int)$user['id'],
        'actor_username' => (string)$user['username'],
        'actor_role' => (string)$user['role_name'],
        'action' => $action,
        'target_type' => $targetType,
        'target_id' => $targetId,
        'result' => $result,
        'source' => 'telegram',
        'details' => $details,
    ]);
}

function telegramAdminStateSet(string $chatId, int $userId, string $state, array $data = []): void
{
    getPanelDB()->prepare(
        'INSERT INTO telegram_admin_state (chat_id,user_id,state_key,state_data,expires_at)
         VALUES (:chat,:uid,:state,:data,DATE_ADD(NOW(),INTERVAL 5 MINUTE))
         ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),state_key=VALUES(state_key),
             state_data=VALUES(state_data),expires_at=VALUES(expires_at)'
    )->execute(['chat' => $chatId, 'uid' => $userId, 'state' => $state,
        'data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
}

function telegramAdminStateGet(string $chatId, int $userId): ?array
{
    $q = getPanelDB()->prepare('SELECT state_key,state_data FROM telegram_admin_state WHERE chat_id=:chat AND user_id=:uid AND expires_at>NOW()');
    $q->execute(['chat' => $chatId, 'uid' => $userId]);
    $row = $q->fetch();
    if (!$row) return null;
    $data = json_decode((string)($row['state_data'] ?? '{}'), true);
    return ['state' => (string)$row['state_key'], 'data' => is_array($data) ? $data : []];
}

function telegramAdminStateClear(string $chatId): void
{
    getPanelDB()->prepare('DELETE FROM telegram_admin_state WHERE chat_id=:chat')->execute(['chat' => $chatId]);
}

function telegramAdminMenu(string $chatId, array $user): void
{
    $role = $user['role_name'] === 'admin' ? 'مدیر سیستم' : 'ریسلر';
    $name = $user['full_name'] ?: $user['username'];
    $keyboard = [];
    if (defined('APP_BASE_URL') && str_starts_with(APP_BASE_URL, 'https://')) {
        $keyboard[] = [['text' => '👥 مدیریت کامل کاربران', 'web_app' => ['url' => APP_BASE_URL . '/telegram_miniapp.php']]];
    }
    $keyboard[] = [['text' => '📊 آمار و وضعیت', 'callback_data' => 'adm:stats'], ['text' => '👥 فهرست و ویرایش کاربران', 'callback_data' => 'adm:accounts']];
    $keyboard[] = [['text' => '🔎 جست‌وجوی اکانت', 'callback_data' => 'adm:search']];
    $keyboard[] = [['text' => '➕ ساخت اکانت', 'callback_data' => 'adm:create'], ['text' => '🔄 تمدید اشتراک', 'callback_data' => 'adm:renew']];
    $keyboard[] = [['text' => '📣 پیام همگانی', 'callback_data' => 'adm:broadcast'], ['text' => '📤 ارسال OVPN به همه', 'callback_data' => 'adm:ovpnall']];
    $keyboard[] = [['text' => '👤 حساب VPN من', 'callback_data' => 'sub:menu'], ['text' => '❔ راهنما', 'callback_data' => 'adm:help']];
    telegramAdminSend($chatId, "سلام {$name} 👋\nپنل مدیریتی HD Radius\nنقش: {$role}\n\nعملیات موردنظر را انتخاب کنید:", $keyboard);
}

function telegramAdminStats(string $chatId, array $user): void
{
    $db = getPanelDB();
    $isAdmin = ($user['role_name'] ?? '') === 'admin';
    $where = $isAdmin ? '1=1' : 'owner_id=:uid';
    $q = $db->prepare("SELECT COUNT(*) total, SUM(status='active') active, SUM(plan_expires_at IS NOT NULL AND plan_expires_at<NOW()) expired FROM accounts WHERE {$where}");
    $q->execute($isAdmin ? [] : ['uid' => (int)$user['id']]);
    $r = $q->fetch() ?: [];
    $total = (int)($r['total'] ?? 0);
    $active = (int)($r['active'] ?? 0);
    $expired = (int)($r['expired'] ?? 0);
    telegramAdminSend($chatId, "📊 آمار اکانت‌های شما\n\nکل اکانت‌ها: {$total}\nفعال: {$active}\nمنقضی: {$expired}", [[['text' => '↩️ منوی اصلی', 'callback_data' => 'adm:menu']]]);
    telegramAdminAudit($user, 'telegram.dashboard_viewed');
}

function telegramAdminAccounts(string $chatId, array $user, string $search = ''): void
{
    $db = getPanelDB();
    $isAdmin = ($user['role_name'] ?? '') === 'admin';
    $where = $isAdmin ? '1=1' : 'a.owner_id=:uid';
    $params = $isAdmin ? [] : ['uid' => (int)$user['id']];
    if ($search !== '') {
        $where .= ' AND (a.username LIKE :q1 OR a.full_name LIKE :q2 OR a.mobile LIKE :q3)';
        $params['q1'] = '%' . $search . '%';
        $params['q2'] = '%' . $search . '%';
        $params['q3'] = '%' . $search . '%';
    }
    $q = $db->prepare(
        "SELECT a.id,a.username,a.full_name,a.status,a.plan_expires_at,p.name plan_name
         FROM accounts a LEFT JOIN plans p ON p.id=a.plan_id
         WHERE {$where} ORDER BY a.created_at DESC LIMIT 8"
    );
    $q->execute($params);
    $rows = $q->fetchAll();
    if (!$rows) {
        telegramAdminSend($chatId, 'اکانتی پیدا نشد.', [[['text' => '↩️ منوی اصلی', 'callback_data' => 'adm:menu']]]);
        return;
    }
    $lines = ['👥 برای مشاهده جزئیات و ویرایش، یک اکانت را انتخاب کنید:'];
    $keyboard = [];
    foreach ($rows as $a) {
        $expiry = $a['plan_expires_at'] ? date('Y/m/d', strtotime($a['plan_expires_at'])) : 'بدون انقضا';
        $plan = $a['plan_name'] ?: 'بدون پلن';
        $lines[] = "• {$a['username']} | {$plan} | {$expiry}";
        $label = (string)($a['full_name'] ?: $a['username']);
        $keyboard[] = [['text' => '👤 ' . mb_substr($label . ' · ' . $a['username'], 0, 60), 'callback_data' => 'adm:account:' . (int)$a['id']]];
    }
    $keyboard[] = [['text' => '🔎 جست‌وجو', 'callback_data' => 'adm:search'], ['text' => '↩️ منوی اصلی', 'callback_data' => 'adm:menu']];
    telegramAdminSend($chatId, implode("\n", $lines), $keyboard);
    telegramAdminAudit($user, 'telegram.accounts_listed', 'account', null, ['search_used' => $search !== '']);
}

function telegramAdminCanUsePlan(array $user, int $planId): bool
{
    if ($planId <= 0) return false;
    $db = getPanelDB();
    if (($user['role_name'] ?? '') === 'admin') {
        $q = $db->prepare('SELECT id FROM plans WHERE id=:id AND is_active=1');
        $q->execute(['id' => $planId]);
    } else {
        $q = $db->prepare(
            "SELECT p.id FROM plans p JOIN panel_users owner ON owner.id=p.owner_id
             JOIN roles owner_role ON owner_role.id=owner.role_id
             WHERE p.id=:pid AND p.is_active=1 AND
             (p.owner_id=:uid OR (owner_role.name='admin' AND EXISTS
               (SELECT 1 FROM reseller_plan_access rpa WHERE rpa.reseller_id=:rid AND rpa.plan_id=p.id)))"
        );
        $q->execute(['pid' => $planId, 'uid' => (int)$user['id'], 'rid' => (int)$user['id']]);
    }
    return (bool)$q->fetchColumn();
}

function telegramAdminPlanKeyboard(array $user, string $purpose): array
{
    $db = getPanelDB();
    if (($user['role_name'] ?? '') === 'admin') {
        $q = $db->query('SELECT id,name,duration_days FROM plans WHERE is_active=1 ORDER BY name LIMIT 30');
    } else {
        $q = $db->prepare(
            "SELECT p.id,p.name,p.duration_days FROM plans p JOIN panel_users owner ON owner.id=p.owner_id
             JOIN roles owner_role ON owner_role.id=owner.role_id
             WHERE p.is_active=1 AND (p.owner_id=:uid OR (owner_role.name='admin' AND EXISTS
               (SELECT 1 FROM reseller_plan_access rpa WHERE rpa.reseller_id=:rid AND rpa.plan_id=p.id)))
             ORDER BY p.name LIMIT 30"
        );
        $q->execute(['uid' => (int)$user['id'], 'rid' => (int)$user['id']]);
    }
    $rows = [];
    foreach ($q->fetchAll() as $plan) {
        $rows[] = [['text' => (string)$plan['name'] . ' (' . (int)$plan['duration_days'] . ' روز)', 'callback_data' => 'adm:' . $purpose . 'plan:' . (int)$plan['id']]];
    }
    if ($purpose === 'create') $rows[] = [['text' => 'بدون پلن', 'callback_data' => 'adm:createplan:0']];
    $rows[] = [['text' => 'لغو', 'callback_data' => 'adm:menu']];
    return $rows;
}

function telegramAdminCreateAccount(array $user, string $username, string $password, int $planId): array
{
    if (!preg_match('/^[a-zA-Z0-9_.\\-]{3,64}$/', $username)) return ['ok' => false, 'error' => 'فرمت نام کاربری معتبر نیست.'];
    if (strlen($password) < 8 || strlen($password) > 128) return ['ok' => false, 'error' => 'رمز عبور باید بین ۸ تا ۱۲۸ کاراکتر باشد.'];
    $db = getPanelDB();
    $uid = (int)$user['id'];
    $isAdmin = ($user['role_name'] ?? '') === 'admin';
    if (!$isAdmin) {
        $q = $db->prepare('SELECT user_quota FROM panel_users WHERE id=:id AND is_active=1');
        $q->execute(['id' => $uid]);
        $quota = $q->fetchColumn();
        $count = $db->prepare('SELECT COUNT(*) FROM accounts WHERE owner_id=:id');
        $count->execute(['id' => $uid]);
        if ($quota !== null && (int)$count->fetchColumn() >= (int)$quota) return ['ok' => false, 'error' => 'سهمیه ساخت اکانت شما تکمیل شده است.'];
    }
    $check = $db->prepare('SELECT id FROM accounts WHERE username=:u');
    $check->execute(['u' => $username]);
    if ($check->fetchColumn()) return ['ok' => false, 'error' => 'این نام کاربری قبلاً استفاده شده است.'];

    $plan = null;
    if ($planId > 0) {
        if (!telegramAdminCanUsePlan($user, $planId)) return ['ok' => false, 'error' => 'به این پلن دسترسی ندارید.'];
        $q = $db->prepare('SELECT * FROM plans WHERE id=:id AND is_active=1');
        $q->execute(['id' => $planId]);
        $plan = $q->fetch();
        if (!$plan) return ['ok' => false, 'error' => 'پلن انتخاب‌شده موجود نیست.'];
    }
    $assignedAt = $plan ? date('Y-m-d H:i:s') : null;
    $expiresAt = ($plan && (int)$plan['duration_days'] > 0)
        ? date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days')) : null;

    try {
        $db->beginTransaction();
        $insert = $db->prepare(
            'INSERT INTO accounts (username,owner_id,group_id,plan_id,full_name,mobile,note,status,plan_assigned_at,plan_expires_at)
             VALUES (:u,:owner,NULL,:pid,"","","","active",:assigned,:expires)'
        );
        $insert->execute(['u' => $username, 'owner' => $uid, 'pid' => $planId > 0 ? $planId : null, 'assigned' => $assignedAt, 'expires' => $expiresAt]);
        $accountId = (int)$db->lastInsertId();
        if ($plan) {
            $hist = $db->prepare(
                'INSERT INTO account_plan_history (account_id,plan_id,plan_name_snapshot,assigned_by,expires_at,upload_limit_mb,download_limit_mb,total_limit_mb)
                 VALUES (:aid,:pid,:name,:by,:exp,:ul,:dl,:tl)'
            );
            $hist->execute(['aid' => $accountId, 'pid' => $planId, 'name' => $plan['name'], 'by' => $uid, 'exp' => $expiresAt,
                'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb']]);
        }
        $db->commit();
        syncAccountToRadius($username, $password);
        if ($plan) setSimultaneousUse($username, (int)$plan['simultaneous_use']);
        setAccountExpiration($username, $expiresAt);
        telegramAdminAudit($user, 'telegram.account_created', 'account', (string)$accountId, ['username' => $username, 'plan_id' => $planId ?: null]);
        return ['ok' => true, 'id' => $accountId, 'expires_at' => $expiresAt, 'plan_name' => $plan['name'] ?? 'بدون پلن'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Telegram account creation failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'ساخت اکانت یا همگام‌سازی RADIUS ناموفق بود؛ لاگ سرور را بررسی کنید.'];
    }
}

function telegramAdminRenewAccount(array $user, int $accountId, int $planId): array
{
    $db = getPanelDB();
    $isAdmin = ($user['role_name'] ?? '') === 'admin';
    $q = $db->prepare('SELECT * FROM accounts WHERE id=:id' . ($isAdmin ? '' : ' AND owner_id=:uid'));
    $q->execute($isAdmin ? ['id' => $accountId] : ['id' => $accountId, 'uid' => (int)$user['id']]);
    $account = $q->fetch();
    if (!$account) return ['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'];
    if (!telegramAdminCanUsePlan($user, $planId)) return ['ok' => false, 'error' => 'به پلن انتخاب‌شده دسترسی ندارید.'];
    $q = $db->prepare('SELECT * FROM plans WHERE id=:id AND is_active=1');
    $q->execute(['id' => $planId]);
    $plan = $q->fetch();
    if (!$plan) return ['ok' => false, 'error' => 'پلن معتبر نیست.'];
    $assigned = date('Y-m-d H:i:s');
    $expires = (int)$plan['duration_days'] > 0 ? date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days')) : null;
    try {
        $db->beginTransaction();
        $db->prepare('UPDATE accounts SET plan_id=:pid,plan_assigned_at=:assigned,plan_expires_at=:expires,status="active",used_upload_mb=0,used_download_mb=0 WHERE id=:id')
            ->execute(['pid' => $planId, 'assigned' => $assigned, 'expires' => $expires, 'id' => $accountId]);
        $db->prepare(
            'INSERT INTO account_plan_history (account_id,plan_id,plan_name_snapshot,assigned_by,expires_at,upload_limit_mb,download_limit_mb,total_limit_mb,note)
             VALUES (:aid,:pid,:name,:by,:exp,:ul,:dl,:tl,:note)'
        )->execute(['aid' => $accountId, 'pid' => $planId, 'name' => $plan['name'], 'by' => (int)$user['id'], 'exp' => $expires,
            'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'], 'note' => 'تمدید از ربات تلگرام']);
        $db->commit();
        setAccountRadiusEnabled((string)$account['username'], true);
        setSimultaneousUse((string)$account['username'], (int)$plan['simultaneous_use']);
        setAccountExpiration((string)$account['username'], $expires);
        telegramAdminAudit($user, 'telegram.account_renewed', 'account', (string)$accountId, ['plan_id' => $planId]);
        require_once __DIR__ . '/telegram_subscriber.php';
        telegramSubscriberResolveRenewal($accountId, $expires);
        return ['ok' => true, 'username' => $account['username'], 'plan_name' => $plan['name'], 'expires_at' => $expires];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Telegram account renewal failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'تمدید یا همگام‌سازی RADIUS ناموفق بود؛ لاگ سرور را بررسی کنید.'];
    }
}

function telegramAdminVerifyWebAppInitData(string $initData): ?array
{
    $cfg = telegramBotConfig();
    if ($cfg['token'] === '' || $initData === '' || strlen($initData) > 8192) return null;
    parse_str($initData, $data);
    $receivedHash = (string)($data['hash'] ?? '');
    $authDate = (int)($data['auth_date'] ?? 0);
    if (!preg_match('/^[a-f0-9]{64}$/i', $receivedHash) || $authDate <= 0 || $authDate > time() + 30 || time() - $authDate > 900) return null;
    unset($data['hash']);
    ksort($data, SORT_STRING);
    $parts = [];
    foreach ($data as $key => $value) {
        if (!is_scalar($value)) return null;
        $parts[] = $key . '=' . $value;
    }
    $secretKey = hash_hmac('sha256', $cfg['token'], 'WebAppData', true);
    $calculated = hash_hmac('sha256', implode("\n", $parts), $secretKey);
    if (!hash_equals(strtolower($receivedHash), strtolower($calculated))) return null;
    $telegramUser = json_decode((string)($data['user'] ?? ''), true);
    if (!is_array($telegramUser) || empty($telegramUser['id'])) return null;
    $identity = telegramAdminIdentity((string)$telegramUser['id']);
    return $identity ? ['identity' => $identity, 'telegram_user' => $telegramUser, 'auth_date' => $authDate] : null;
}

function telegramAdminHandleUpdate(array $update): void
{
    $message = $update['message'] ?? null;
    $callback = $update['callback_query'] ?? null;
    $chat = is_array($message) ? ($message['chat'] ?? []) : (is_array($callback) ? ($callback['message']['chat'] ?? []) : []);
    $from = is_array($message) ? ($message['from'] ?? []) : (is_array($callback) ? ($callback['from'] ?? []) : []);
    $chatId = (string)($chat['id'] ?? '');
    $fromId = (string)($from['id'] ?? '');
    if (($chat['type'] ?? '') !== 'private' || $chatId === '' || $chatId !== $fromId) return;

    $text = trim((string)($message['text'] ?? ''));
    if ($text !== '' && preg_match('/^\/start\s+([a-f0-9]{32})$/', $text, $m)) {
        mfaHandleTelegramLinkStart($m[1], $chatId);
        return;
    }

    // Subscriber routes are authorised by their own link, not by a panel identity.
    if (preg_match('/^\/start\s+s_([a-f0-9]{32})$/', $text, $m)) {
        require_once __DIR__ . '/telegram_subscriber.php';
        telegramSubscriberLink($chatId, $m[1]);
        return;
    }
    $subData = is_array($callback) ? (string)($callback['data'] ?? '') : '';
    $user = telegramAdminIdentity($chatId);
    if (is_array($message) && $text !== '' && ($text === '/cancel' || !str_starts_with($text, '/') || telegramAdminStateGet($chatId, 0))) {
        require_once __DIR__ . '/telegram_subscriber.php';
        if (telegramAdminStateGet($chatId, 0)) {
            if (in_array($text, ['/cancel', '/start', '/menu', '/my', '/login'], true)) {
                telegramAdminStateClear($chatId);
            } elseif (telegramSubscriberLoginInput($chatId, (string)$message['text'], (int)($message['message_id'] ?? 0))) {
                return;
            }
        }
    }
    if ($text === '/login') {
        require_once __DIR__ . '/telegram_subscriber.php';
        telegramSubscriberLoginStart($chatId);
        return;
    }
    if (str_starts_with($subData, 'sub:') || $text === '/my' || (!$user && in_array($text, ['/start', '/menu', '/cancel'], true))) {
        require_once __DIR__ . '/telegram_subscriber.php';
        if ($subData !== '') {
            telegramAdminApi('answerCallbackQuery', ['callback_query_id' => (string)($callback['id'] ?? '')]);
            telegramSubscriberCallback($chatId, $subData);
        } else {
            telegramSubscriberMenu($chatId);
        }
        return;
    }
    if (!$user) {
        if (is_array($callback)) telegramAdminApi('answerCallbackQuery', ['callback_query_id' => (string)$callback['id'], 'text' => 'ابتدا تلگرام را به حساب پنل متصل کنید.', 'show_alert' => true]);
        return;
    }

    if (is_array($message) && !str_starts_with($text, '/')) {
        require_once __DIR__ . '/telegram_subscriber.php';
        $repliedTo = (int)($message['reply_to_message']['message_id'] ?? 0);
        if ($repliedTo && telegramSupportReply($chatId, $user, $repliedTo, $text)) return;
        if ($text !== '' && telegramBroadcastInput($chatId, $user, $text)) return;
    }

    // Record interaction metadata only; never persist message text or credentials.
    telegramAdminAudit($user, 'telegram.interaction', 'telegram', null, [
        'interaction_type' => is_array($callback) ? 'callback' : 'message',
        'callback_action' => is_array($callback) ? mb_substr((string)($callback['data'] ?? ''), 0, 100) : null,
        'command' => ($text !== '' && str_starts_with($text, '/')) ? mb_substr(strtok($text, " \t"), 0, 40) : null,
    ]);

    if (is_array($callback)) {
        $callbackId = (string)($callback['id'] ?? '');
        $action = (string)($callback['data'] ?? '');
        telegramAdminApi('answerCallbackQuery', ['callback_query_id' => $callbackId]);
        if ($action === 'adm:menu') { telegramAdminStateClear($chatId); telegramAdminMenu($chatId, $user); }
        elseif ($action === 'adm:stats') telegramAdminStats($chatId, $user);
        elseif ($action === 'adm:accounts') telegramAdminAccounts($chatId, $user);
        elseif (in_array($action, ['adm:broadcast', 'adm:broadcastok', 'adm:ovpnall', 'adm:ovpnallok'], true)) {
            require_once __DIR__ . '/telegram_subscriber.php';
            telegramBroadcastCallback($chatId, $user, $action);
        } elseif (preg_match('/^adm:req(ok|no):(\d+)$/', $action, $m)) {
            require_once __DIR__ . '/telegram_subscriber.php';
            telegramSubscriberDecideRenewal($chatId, $user, (int)$m[2], $m[1] === 'ok');
        } elseif (preg_match('/^adm:link:(\d+)$/', $action, $m)) {
            require_once __DIR__ . '/telegram_subscriber.php';
            $r = telegramSubscriberSendLink($chatId, $user, (int)$m[1]);
            if (!$r['ok']) telegramAdminSend($chatId, '❌ ' . $r['error']);
        } elseif (preg_match('/^adm:renewacc:(\d+)$/', $action, $m)) {
            $account = telegramUserManagementFindAccount($user, (int)$m[1]);
            if (!$account) {
                telegramAdminSend($chatId, 'اکانت پیدا نشد یا اجازه دسترسی ندارید.');
            } else {
                telegramAdminStateSet($chatId, (int)$user['id'], 'renew_plan', ['account_id' => (int)$account['id']]);
                telegramAdminSend($chatId, 'پلن تمدید ' . $account['username'] . ' را انتخاب کنید:', telegramAdminPlanKeyboard($user, 'renew'));
            }
        } elseif (preg_match('/^adm:ovpn:(\d+)$/', $action, $m)) {
            require_once __DIR__ . '/telegram_delivery.php';
            $r = telegramSendProfile($chatId, $user, (int)$m[1]);
            if (!$r['ok']) telegramAdminSend($chatId, '❌ ' . $r['error']);
        }
        elseif ($action === 'adm:search') {
            telegramAdminStateSet($chatId, (int)$user['id'], 'search');
            telegramAdminSend($chatId, 'نام کاربری، نام یا شماره موبایل را ارسال کنید. برای لغو /cancel را بفرستید.');
        } elseif ($action === 'adm:create') {
            telegramAdminStateSet($chatId, (int)$user['id'], 'create_username');
            telegramAdminSend($chatId, 'نام کاربری اکانت جدید را بفرستید (۳ تا ۶۴ کاراکتر؛ فقط حروف انگلیسی، عدد، نقطه، خط تیره و زیرخط). برای لغو /cancel را بفرستید.');
        } elseif ($action === 'adm:renew') {
            telegramAdminStateSet($chatId, (int)$user['id'], 'renew_username');
            telegramAdminSend($chatId, 'نام کاربری اکانتی را که می‌خواهید تمدید کنید بفرستید. برای لغو /cancel را بفرستید.');
        } elseif (preg_match('/^adm:createplan:(\\d+)$/', $action, $m)) {
            $state = telegramAdminStateGet($chatId, (int)$user['id']);
            $planId = (int)$m[1];
            if (!$state || $state['state'] !== 'create_plan' || ($planId > 0 && !telegramAdminCanUsePlan($user, $planId))) {
                telegramAdminSend($chatId, 'درخواست منقضی یا نامعتبر است. دوباره از منو شروع کنید.');
            } else {
                telegramAdminStateSet($chatId, (int)$user['id'], 'create_password', ['username' => $state['data']['username'], 'plan_id' => $planId]);
                telegramAdminSend($chatId, 'رمز عبور اکانت را بفرستید (حداقل ۸ کاراکتر). رمز فقط برای همین عملیات استفاده می‌شود و در وضعیت مکالمه ذخیره نخواهد شد.');
            }
        } elseif (preg_match('/^adm:renewplan:(\\d+)$/', $action, $m)) {
            $state = telegramAdminStateGet($chatId, (int)$user['id']);
            $planId = (int)$m[1];
            if (!$state || $state['state'] !== 'renew_plan' || !telegramAdminCanUsePlan($user, $planId)) {
                telegramAdminSend($chatId, 'درخواست منقضی یا نامعتبر است. دوباره از منو شروع کنید.');
            } else {
                $accountId = (int)($state['data']['account_id'] ?? 0);
                telegramAdminStateSet($chatId, (int)$user['id'], 'renew_confirm', ['account_id' => $accountId, 'plan_id' => $planId]);
                telegramAdminSend($chatId, 'تمدید این اکانت با پلن انتخاب‌شده انجام شود؟', [[['text' => '✅ تأیید تمدید', 'callback_data' => 'adm:confirmrenew'], ['text' => 'لغو', 'callback_data' => 'adm:menu']]]);
            }
        } elseif ($action === 'adm:confirmrenew') {
            $state = telegramAdminStateGet($chatId, (int)$user['id']);
            if (!$state || $state['state'] !== 'renew_confirm') {
                telegramAdminSend($chatId, 'درخواست منقضی شده است. دوباره شروع کنید.');
            } else {
                $result = telegramAdminRenewAccount($user, (int)$state['data']['account_id'], (int)$state['data']['plan_id']);
                telegramAdminStateClear($chatId);
                telegramAdminSend($chatId, $result['ok']
                    ? "✅ تمدید انجام شد.\nاکانت: " . $result['username'] . "\nپلن: " . $result['plan_name'] . "\nانقضا: " . ($result['expires_at'] ?: 'بدون انقضا')
                    : '❌ ' . $result['error'], [[['text' => '↩️ منوی اصلی', 'callback_data' => 'adm:menu']]]);
            }
        } elseif (preg_match('/^adm:account:(\\d+)$/', $action, $m)) {
            $account = telegramUserManagementFindAccount($user, (int)$m[1]);
            if (!$account) {
                telegramAdminSend($chatId, 'اکانت پیدا نشد یا اجازه دسترسی ندارید.');
            } else {
                $expiry = $account['plan_expires_at'] ?: 'بدون انقضا';
                $status = ['active' => 'فعال', 'disabled' => 'غیرفعال', 'expired' => 'منقضی', 'suspended' => 'محدودشده'][$account['status']] ?? (string)$account['status'];
                $detail = "👤 جزئیات اکانت\n\nنام کاربری: {$account['username']}\nنام: " . ($account['full_name'] ?: '—')
                    . "\nموبایل: " . ($account['mobile'] ?: '—')
                    . "\nگروه: " . ($account['group_name'] ?: 'بدون گروه')
                    . "\nپلن: " . ($account['plan_name'] ?: 'بدون پلن')
                    . "\nوضعیت: {$status}\nانقضا: {$expiry}\n\nبرای ویرایش همه جزئیات وارد Mini App شوید.";
                $keyboard = [];
                if (defined('APP_BASE_URL') && str_starts_with(APP_BASE_URL, 'https://')) {
                    $keyboard[] = [['text' => '✏️ مشاهده و ویرایش کامل', 'web_app' => ['url' => APP_BASE_URL . '/telegram_miniapp.php?account_id=' . (int)$account['id']]]];
                }
                $keyboard[] = [['text' => '🔗 لینک اتصال مشترک', 'callback_data' => 'adm:link:' . (int)$account['id']]];
                $keyboard[] = [['text' => '📄 دریافت فایل OVPN', 'callback_data' => 'adm:ovpn:' . (int)$account['id']]];
                $keyboard[] = [['text' => '↩️ بازگشت به فهرست', 'callback_data' => 'adm:accounts'], ['text' => '🏠 منوی اصلی', 'callback_data' => 'adm:menu']];
                telegramAdminSend($chatId, $detail, $keyboard);
                telegramAdminAudit($user, 'telegram.account_viewed', 'account', (string)$account['id']);
            }
        } elseif ($action === 'adm:help') {
            telegramAdminSend($chatId, 'از منوی ربات برای مشاهده آمار، فهرست اکانت‌ها و جست‌وجو استفاده کنید. مدیریت کامل کاربران (ویرایش، تمدید، قطع اتصال و عملیات گروهی) در Mini App در دسترس است.', [[['text' => '↩️ منوی اصلی', 'callback_data' => 'adm:menu']]]);
        }
        return;
    }

    if ($text === '/cancel') {
        telegramAdminStateClear($chatId);
        telegramAdminMenu($chatId, $user);
        return;
    }
    if ($text === '/start' || $text === '/menu') {
        telegramAdminStateClear($chatId);
        telegramAdminMenu($chatId, $user);
        return;
    }
    $state = telegramAdminStateGet($chatId, (int)$user['id']);
    if ($state && $text !== '') {
        if ($state['state'] === 'search') {
            telegramAdminStateClear($chatId);
            telegramAdminAccounts($chatId, $user, mb_substr($text, 0, 80));
            return;
        }
        if ($state['state'] === 'create_username') {
            if (!preg_match('/^[a-zA-Z0-9_.\\-]{3,64}$/', $text)) {
                telegramAdminSend($chatId, 'فرمت نام کاربری معتبر نیست. دوباره ارسال کنید یا /cancel.');
                return;
            }
            telegramAdminStateSet($chatId, (int)$user['id'], 'create_plan', ['username' => $text]);
            telegramAdminSend($chatId, 'پلن اولیه اکانت را انتخاب کنید:', telegramAdminPlanKeyboard($user, 'create'));
            return;
        }
        if ($state['state'] === 'create_password') {
            if (!empty($message['message_id'])) telegramAdminApi('deleteMessage', ['chat_id' => $chatId, 'message_id' => (int)$message['message_id']]);
            $result = telegramAdminCreateAccount($user, (string)$state['data']['username'], $text, (int)$state['data']['plan_id']);
            telegramAdminStateClear($chatId);
            telegramAdminSend($chatId, $result['ok']
                ? "✅ اکانت ساخته شد.\nنام کاربری: " . $state['data']['username'] . "\nپلن: " . $result['plan_name'] . "\nانقضا: " . ($result['expires_at'] ?: 'بدون انقضا')
                : '❌ ' . $result['error'], [[['text' => '↩️ منوی اصلی', 'callback_data' => 'adm:menu']]]);
            if ($result['ok']) {
                require_once __DIR__ . '/telegram_delivery.php';
                $q = getPanelDB()->prepare('SELECT id FROM accounts WHERE username=:u');
                $q->execute(['u' => $state['data']['username']]);
                $note = telegramDeliverAccount($chatId, $user, (int)$q->fetchColumn(), $text);
                if ($note !== '') telegramAdminSend($chatId, $note);
            }
            return;
        }
        if ($state['state'] === 'renew_username') {
            $isAdmin = ($user['role_name'] ?? '') === 'admin';
            $q = getPanelDB()->prepare('SELECT id,username,plan_id FROM accounts WHERE username=:u' . ($isAdmin ? '' : ' AND owner_id=:uid'));
            $q->execute($isAdmin ? ['u' => $text] : ['u' => $text, 'uid' => (int)$user['id']]);
            $account = $q->fetch();
            if (!$account) {
                telegramAdminSend($chatId, 'اکانت پیدا نشد یا اجازه دسترسی ندارید. دوباره نام کاربری را بفرستید یا /cancel.');
                return;
            }
            telegramAdminStateSet($chatId, (int)$user['id'], 'renew_plan', ['account_id' => (int)$account['id']]);
            telegramAdminSend($chatId, 'اکانت ' . $account['username'] . ' انتخاب شد. پلن تمدید را انتخاب کنید:', telegramAdminPlanKeyboard($user, 'renew'));
            return;
        }
    }
    if ($text !== '') telegramAdminSend($chatId, 'برای مشاهده فرمان‌ها /menu را ارسال کنید.');
}
