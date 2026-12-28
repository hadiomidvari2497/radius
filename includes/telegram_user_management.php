<?php
/**
 * Telegram user-management operations.
 * Scope intentionally mirrors pages/accounts.php: admins manage all accounts;
 * resellers manage only accounts they own, use only their own groups and
 * assignable plans, and may delete only when can_delete_accounts is enabled.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/radius_attrs.php';
require_once __DIR__ . '/radius_sync.php';

/** Effective status shown in the Mini App; requires aliases a (accounts) and p (plans). */
function telegramUserStatusSql(): string
{
    return "CASE WHEN a.status='disabled' THEN 'disabled'
        WHEN a.status='expired' OR (a.plan_expires_at IS NOT NULL AND a.plan_expires_at<NOW()) THEN 'expired'
        WHEN a.status='suspended' OR (p.total_limit_mb>0 AND a.used_upload_mb+a.used_download_mb>=p.total_limit_mb) THEN 'suspended'
        ELSE 'active' END";
}

function telegramUserManagementStats(array $user): array
{
    $isAdmin = ($user['role_name'] ?? '') === 'admin';
    $scope = $isAdmin ? '1=1' : 'a.owner_id=:uid';
    $eff = telegramUserStatusSql();
    $q = getPanelDB()->prepare("SELECT COUNT(*) total,
        SUM(({$eff})='active') active, SUM(({$eff})='disabled') disabled,
        SUM(({$eff})='expired') expired, SUM(({$eff})='suspended') suspended
        FROM accounts a LEFT JOIN plans p ON p.id=a.plan_id WHERE {$scope}");
    $q->execute($isAdmin ? [] : ['uid' => (int)$user['id']]);
    return array_map('intval', $q->fetch() ?: []);
}

/** @return array<string,int> open sessions per username */
function telegramUserOnlineCounts(array $usernames): array
{
    if (!$usernames) return [];
    try {
        $in = implode(',', array_fill(0, count($usernames), '?'));
        $q = getRadiusDB()->prepare("SELECT username,COUNT(*) c FROM radacct WHERE acctstoptime IS NULL AND username IN ($in) GROUP BY username");
        $q->execute(array_values($usernames));
        $out = [];
        foreach ($q->fetchAll() as $r) $out[(string)$r['username']] = (int)$r['c'];
        return $out;
    } catch (Throwable $e) {
        error_log('Telegram online lookup failed: ' . $e->getMessage());
        return [];
    }
}

function telegramUserCanDelete(array $user): bool
{
    if (($user['role_name'] ?? '') === 'admin') return true;
    $q = getPanelDB()->prepare('SELECT can_delete_accounts FROM panel_users WHERE id=:id AND is_active=1');
    $q->execute(['id' => (int)$user['id']]);
    return (bool)$q->fetchColumn();
}

function telegramUserGroups(array $user): array
{
    $q = getPanelDB()->prepare('SELECT id,name FROM account_groups WHERE owner_id=:uid ORDER BY name');
    $q->execute(['uid' => (int)$user['id']]);
    return $q->fetchAll();
}

function telegramUserCanUseGroup(array $user, ?int $groupId): bool
{
    if (!$groupId) return true;
    $q = getPanelDB()->prepare('SELECT id FROM account_groups WHERE id=:id AND owner_id=:uid');
    $q->execute(['id' => $groupId, 'uid' => (int)$user['id']]);
    return (bool)$q->fetchColumn();
}

function telegramUserManagementBootstrap(array $user): array
{
    return [
        'groups' => telegramUserGroups($user),
        'attributes' => getRadiusAttributes(),
        'can_delete' => telegramUserCanDelete($user),
        'stats' => telegramUserManagementStats($user),
    ];
}

function telegramUserManagementFindAccount(array $user, int $accountId): ?array
{
    $isAdmin = ($user['role_name'] ?? '') === 'admin';
    $q = getPanelDB()->prepare(
        'SELECT a.*, p.name AS plan_name, p.duration_days, p.total_limit_mb,
                p.upload_limit_mb, p.download_limit_mb, p.simultaneous_use,
                g.name AS group_name
         FROM accounts a
         LEFT JOIN plans p ON p.id=a.plan_id
         LEFT JOIN account_groups g ON g.id=a.group_id
         WHERE a.id=:id' . ($isAdmin ? '' : ' AND a.owner_id=:uid') . ' LIMIT 1'
    );
    $params = ['id' => $accountId];
    if (!$isAdmin) $params['uid'] = (int)$user['id'];
    $q->execute($params);
    $row = $q->fetch();
    return $row ?: null;
}

function telegramUserManagementList(array $user, string $term = '', string $status = '', ?int $groupId = null, int $limit = 40, int $offset = 0): array
{
    $isAdmin = ($user['role_name'] ?? '') === 'admin';
    $where = $isAdmin ? ['1=1'] : ['a.owner_id=:uid'];
    $params = $isAdmin ? [] : ['uid' => (int)$user['id']];
    if ($term !== '') {
        $where[] = '(a.username LIKE :q1 OR a.full_name LIKE :q2 OR a.mobile LIKE :q3)';
        $params += ['q1' => '%' . $term . '%', 'q2' => '%' . $term . '%', 'q3' => '%' . $term . '%'];
    }
    $eff = telegramUserStatusSql();
    if ($status !== '' && in_array($status, ['active', 'disabled', 'expired', 'suspended'], true)) {
        $where[] = "({$eff})=:status";
        $params['status'] = $status;
    }
    if ($groupId !== null && $groupId > 0) {
        if (!telegramUserCanUseGroup($user, $groupId)) return [];
        $where[] = 'a.group_id=:gid';
        $params['gid'] = $groupId;
    }
    $limit = max(1, min(50, $limit));
    $offset = max(0, min(1000000, $offset));
    $sql = 'SELECT a.id,a.username,a.full_name,a.mobile,a.status,a.group_id,a.plan_id,
                   a.plan_expires_at,a.used_upload_mb,a.used_download_mb,a.created_at,
                   p.name AS plan_name,g.name AS group_name,p.total_limit_mb,
                   TIMESTAMPDIFF(SECOND,NOW(),a.plan_expires_at) AS seconds_left,' . $eff . ' AS effective_status
            FROM accounts a LEFT JOIN plans p ON p.id=a.plan_id
            LEFT JOIN account_groups g ON g.id=a.group_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY a.created_at DESC,a.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
    $q = getPanelDB()->prepare($sql);
    $q->execute($params);
    $rows = $q->fetchAll();
    $online = telegramUserOnlineCounts(array_column($rows, 'username'));
    foreach ($rows as &$row) $row['online'] = $online[$row['username']] ?? 0;
    unset($row);
    return $rows;
}

function telegramUserManagementDetail(array $user, int $accountId): ?array
{
    $account = telegramUserManagementFindAccount($user, $accountId);
    if (!$account) return null;
    $history = getPanelDB()->prepare(
        'SELECT plan_name_snapshot,assigned_at,expires_at,note
         FROM account_plan_history WHERE account_id=:id ORDER BY assigned_at DESC LIMIT 10'
    );
    $history->execute(['id' => $accountId]);
    $account['attributes'] = getAccountAttributes($accountId);
    $account['history'] = $history->fetchAll();
    $account['sessions'] = [];
    try {
        $s = getRadiusDB()->prepare('SELECT acctsessionid AS session_id,nasipaddress AS nas_ip,callingstationid AS station,
            acctstarttime AS started_at,acctinputoctets+acctoutputoctets AS bytes
            FROM radacct WHERE acctstoptime IS NULL AND username=:u ORDER BY acctstarttime DESC LIMIT 20');
        $s->execute(['u' => $account['username']]);
        $account['sessions'] = $s->fetchAll();
    } catch (Throwable $e) {
        error_log('Telegram session lookup failed: ' . $e->getMessage());
    }
    return $account;
}

function telegramUserManagementValidateAttributes(array $attributes): array
{
    $clean = [];
    if (count($attributes) > 80) return ['ok' => false, 'error' => 'تعداد ویژگی‌های RADIUS بیش از حد مجاز است.'];
    $db = getPanelDB();
    $q = $db->prepare('SELECT id,attr_type FROM radius_attributes WHERE id=:id');
    foreach ($attributes as $id => $value) {
        $id = (int)$id;
        if ($id <= 0 || !is_scalar($value)) continue;
        $value = trim((string)$value);
        if ($value === '') continue;
        $q->execute(['id' => $id]);
        $attr = $q->fetch();
        if (!$attr) return ['ok' => false, 'error' => 'یکی از ویژگی‌های RADIUS معتبر نیست.'];
        $validation = validateAttributeValue((string)$attr['attr_type'], $value);
        if ($validation !== null) return ['ok' => false, 'error' => 'مقدار یکی از ویژگی‌های RADIUS معتبر نیست.'];
        if (mb_strlen($value) > 255) return ['ok' => false, 'error' => 'مقدار ویژگی RADIUS بیش از حد طولانی است.'];
        $clean[] = ['attribute_id' => $id, 'attr_value' => $value];
    }
    return ['ok' => true, 'attributes' => $clean];
}

function telegramUserManagementCreate(array $user, array $input): array
{
    $username = trim((string)($input['username'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $fullName = trim((string)($input['full_name'] ?? ''));
    $mobile = trim((string)($input['mobile'] ?? ''));
    $note = trim((string)($input['note'] ?? ''));
    $groupId = !empty($input['group_id']) ? (int)$input['group_id'] : null;
    $planId = !empty($input['plan_id']) ? (int)$input['plan_id'] : null;
    if (!preg_match('/^[a-zA-Z0-9_.\-]{3,64}$/', $username)) return ['ok' => false, 'error' => 'فرمت نام کاربری معتبر نیست.'];
    if (strlen($password) < 8 || strlen($password) > 128) return ['ok' => false, 'error' => 'رمز عبور باید بین ۸ تا ۱۲۸ کاراکتر باشد.'];
    if (mb_strlen($fullName) > 100 || mb_strlen($mobile) > 20 || mb_strlen($note) > 2000) return ['ok' => false, 'error' => 'طول یکی از فیلدها بیش از حد مجاز است.'];
    if (!telegramUserCanUseGroup($user, $groupId)) return ['ok' => false, 'error' => 'به گروه انتخاب‌شده دسترسی ندارید.'];
    if ($planId && !telegramAdminCanUsePlan($user, $planId)) return ['ok' => false, 'error' => 'به پلن انتخاب‌شده دسترسی ندارید.'];
    $attrResult = telegramUserManagementValidateAttributes((array)($input['attributes'] ?? []));
    if (!$attrResult['ok']) return $attrResult;
    $db = getPanelDB();
    if (($user['role_name'] ?? '') !== 'admin') {
        $q = $db->prepare('SELECT user_quota FROM panel_users WHERE id=:id AND is_active=1');
        $q->execute(['id' => (int)$user['id']]);
        $quota = $q->fetchColumn();
        $count = $db->prepare('SELECT COUNT(*) FROM accounts WHERE owner_id=:id');
        $count->execute(['id' => (int)$user['id']]);
        if ($quota !== null && (int)$count->fetchColumn() >= (int)$quota) return ['ok' => false, 'error' => 'سهمیه ساخت اکانت شما تکمیل شده است.'];
    }
    $check = $db->prepare('SELECT id FROM accounts WHERE username=:u');
    $check->execute(['u' => $username]);
    if ($check->fetchColumn()) return ['ok' => false, 'error' => 'این نام کاربری قبلاً استفاده شده است.'];
    $plan = null;
    if ($planId) {
        $q = $db->prepare('SELECT * FROM plans WHERE id=:id AND is_active=1');
        $q->execute(['id' => $planId]);
        $plan = $q->fetch();
        if (!$plan) return ['ok' => false, 'error' => 'پلن انتخاب‌شده موجود نیست.'];
    }
    $assigned = $plan ? date('Y-m-d H:i:s') : null;
    $expires = ($plan && (int)$plan['duration_days'] > 0)
        ? date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days')) : null;
    try {
        $db->beginTransaction();
        $ins = $db->prepare(
            'INSERT INTO accounts (username,owner_id,group_id,plan_id,full_name,mobile,note,status,plan_assigned_at,plan_expires_at)
             VALUES (:u,:owner,:gid,:pid,:fn,:mobile,:note,"active",:assigned,:expires)'
        );
        $ins->execute(['u' => $username, 'owner' => (int)$user['id'], 'gid' => $groupId, 'pid' => $planId,
            'fn' => $fullName, 'mobile' => $mobile, 'note' => $note, 'assigned' => $assigned, 'expires' => $expires]);
        $accountId = (int)$db->lastInsertId();
        if ($plan) {
            $db->prepare(
                'INSERT INTO account_plan_history (account_id,plan_id,plan_name_snapshot,assigned_by,expires_at,upload_limit_mb,download_limit_mb,total_limit_mb,note)
                 VALUES (:aid,:pid,:name,:by,:exp,:ul,:dl,:tl,:note)'
            )->execute(['aid' => $accountId, 'pid' => $planId, 'name' => $plan['name'], 'by' => (int)$user['id'],
                'exp' => $expires, 'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'],
                'tl' => $plan['total_limit_mb'], 'note' => 'ساخت اکانت از تلگرام']);
        }
        $db->commit();
        syncAccountToRadius($username, $password);
        setSimultaneousUse($username, (int)($plan['simultaneous_use'] ?? 1));
        setAccountExpiration($username, $expires);
        $saved = saveAccountAttributes($accountId, $attrResult['attributes']);
        if (empty($saved['success'])) throw new RuntimeException('RADIUS attribute sync failed');
        telegramAdminAudit($user, 'telegram.account_created', 'account', (string)$accountId, ['username' => $username, 'plan_id' => $planId, 'group_id' => $groupId]);
        return ['ok' => true, 'id' => $accountId, 'username' => $username, 'plan_name' => $plan['name'] ?? null, 'expires_at' => $expires];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Telegram user create failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'ساخت اکانت یا همگام‌سازی RADIUS ناموفق بود؛ لاگ سرور را بررسی کنید.'];
    }
}

function telegramUserManagementUpdate(array $user, int $accountId, array $input): array
{
    $account = telegramUserManagementFindAccount($user, $accountId);
    if (!$account) return ['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'];
    $fullName = trim((string)($input['full_name'] ?? ''));
    $mobile = trim((string)($input['mobile'] ?? ''));
    $note = trim((string)($input['note'] ?? ''));
    $groupId = !empty($input['group_id']) ? (int)$input['group_id'] : null;
    $planId = !empty($input['plan_id']) ? (int)$input['plan_id'] : null;
    $password = (string)($input['password'] ?? '');
    if (mb_strlen($fullName) > 100 || mb_strlen($mobile) > 20 || mb_strlen($note) > 2000) return ['ok' => false, 'error' => 'طول یکی از فیلدها بیش از حد مجاز است.'];
    if ($password !== '' && (strlen($password) < 8 || strlen($password) > 128)) return ['ok' => false, 'error' => 'رمز عبور باید بین ۸ تا ۱۲۸ کاراکتر باشد.'];
    if ($groupId !== null && $groupId !== (int)$account['group_id'] && !telegramUserCanUseGroup($user, $groupId)) return ['ok' => false, 'error' => 'به گروه انتخاب‌شده دسترسی ندارید.'];
    if ($planId && $planId !== (int)$account['plan_id'] && !telegramAdminCanUsePlan($user, $planId)) return ['ok' => false, 'error' => 'به پلن انتخاب‌شده دسترسی ندارید.'];
    $attrResult = telegramUserManagementValidateAttributes((array)($input['attributes'] ?? []));
    if (!$attrResult['ok']) return $attrResult;
    $db = getPanelDB();
    $planChanged = (int)($planId ?? 0) !== (int)($account['plan_id'] ?? 0);
    $plan = null;
    $expires = $account['plan_expires_at'];
    if ($planChanged) {
        if ($planId) {
            $q = $db->prepare('SELECT * FROM plans WHERE id=:id AND is_active=1');
            $q->execute(['id' => $planId]);
            $plan = $q->fetch();
            if (!$plan) return ['ok' => false, 'error' => 'پلن انتخاب‌شده موجود نیست.'];
            $expires = (int)$plan['duration_days'] > 0 ? date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days')) : null;
        } else {
            $expires = null;
        }
    }
    try {
        $db->beginTransaction();
        $db->prepare(
            'UPDATE accounts SET full_name=:fn,mobile=:mobile,group_id=:gid,note=:note,
             plan_id=:pid,plan_assigned_at=:assigned,plan_expires_at=:expires WHERE id=:id'
        )->execute(['fn' => $fullName, 'mobile' => $mobile, 'gid' => $groupId, 'note' => $note,
            'pid' => $planId, 'assigned' => $planChanged ? date('Y-m-d H:i:s') : $account['plan_assigned_at'],
            'expires' => $expires, 'id' => $accountId]);
        if ($planChanged && $plan) {
            $db->prepare(
                'INSERT INTO account_plan_history (account_id,plan_id,plan_name_snapshot,assigned_by,expires_at,upload_limit_mb,download_limit_mb,total_limit_mb,note)
                 VALUES (:aid,:pid,:name,:by,:exp,:ul,:dl,:tl,:note)'
            )->execute(['aid' => $accountId, 'pid' => $planId, 'name' => $plan['name'], 'by' => (int)$user['id'],
                'exp' => $expires, 'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'],
                'tl' => $plan['total_limit_mb'], 'note' => 'تغییر پلن از تلگرام']);
        }
        $revive = $planChanged && $plan && in_array($account['status'], ['expired', 'suspended'], true);
        if ($planChanged) {
            $db->prepare('UPDATE accounts SET used_upload_mb=0,used_download_mb=0 WHERE id=:id')->execute(['id' => $accountId]);
        }
        if ($revive) $db->prepare("UPDATE accounts SET status='active' WHERE id=:id")->execute(['id' => $accountId]);
        $db->commit();
        if ($revive) setAccountRadiusEnabled((string)$account['username'], true);
        if ($password !== '') syncAccountToRadius((string)$account['username'], $password);
        if ($planChanged) {
            setSimultaneousUse((string)$account['username'], (int)($plan['simultaneous_use'] ?? 1));
            setAccountExpiration((string)$account['username'], $expires);
        }
        $saved = saveAccountAttributes($accountId, $attrResult['attributes']);
        if (empty($saved['success'])) throw new RuntimeException('RADIUS attribute sync failed');
        telegramAdminAudit($user, 'telegram.account_updated', 'account', (string)$accountId,
            ['username' => $account['username'], 'plan_changed' => $planChanged, 'password_changed' => $password !== '']);
        return ['ok' => true, 'id' => $accountId, 'username' => $account['username'], 'plan_changed' => $planChanged];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Telegram user update failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'ویرایش اکانت یا همگام‌سازی RADIUS ناموفق بود؛ لاگ سرور را بررسی کنید.'];
    }
}

function telegramUserManagementSetStatus(array $user, int $accountId, string $status): array
{
    if (!in_array($status, ['active', 'disabled'], true)) return ['ok' => false, 'error' => 'وضعیت انتخاب‌شده معتبر نیست.'];
    $account = telegramUserManagementFindAccount($user, $accountId);
    if (!$account) return ['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'];
    getPanelDB()->prepare('UPDATE accounts SET status=:status WHERE id=:id')->execute(['status' => $status, 'id' => $accountId]);
    setAccountRadiusEnabled((string)$account['username'], $status === 'active');
    telegramAdminAudit($user, 'telegram.account_status_changed', 'account', (string)$accountId, ['status' => $status]);
    return ['ok' => true, 'username' => $account['username'], 'status' => $status];
}

function telegramUserManagementDelete(array $user, int $accountId): array
{
    if (!telegramUserCanDelete($user)) return ['ok' => false, 'error' => 'مجوز حذف اکانت برای حساب شما فعال نیست.'];
    $account = telegramUserManagementFindAccount($user, $accountId);
    if (!$account) return ['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'];
    $db = getPanelDB();
    $db->prepare('DELETE FROM accounts WHERE id=:id')->execute(['id' => $accountId]);
    removeAccountFromRadius((string)$account['username']);
    telegramAdminAudit($user, 'telegram.account_deleted', 'account', (string)$accountId, ['username' => $account['username']]);
    return ['ok' => true, 'username' => $account['username']];
}

/**
 * The usage cron recalculates traffic from radacct since plan_assigned_at, so
 * that timestamp has to move too or the reset is undone on the next run.
 */
function telegramUserManagementResetTraffic(array $user, int $accountId): array
{
    $account = telegramUserManagementFindAccount($user, $accountId);
    if (!$account) return ['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'];
    $revive = $account['status'] === 'suspended';
    getPanelDB()->prepare('UPDATE accounts SET used_upload_mb=0,used_download_mb=0,plan_assigned_at=NOW(),status=:status WHERE id=:id')
        ->execute(['status' => $revive ? 'active' : $account['status'], 'id' => $accountId]);
    if ($revive) setAccountRadiusEnabled((string)$account['username'], true);
    telegramAdminAudit($user, 'telegram.account_traffic_reset', 'account', (string)$accountId, ['username' => $account['username']]);
    return ['ok' => true, 'username' => $account['username']];
}

function telegramUserManagementDisconnect(array $user, int $accountId, string $sessionId): array
{
    $account = telegramUserManagementFindAccount($user, $accountId);
    if (!$account) return ['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'];
    // NAS address and secret come from the server, never from the client.
    $q = getRadiusDB()->prepare('SELECT nasipaddress FROM radacct WHERE acctstoptime IS NULL AND username=:u AND acctsessionid=:sid LIMIT 1');
    $q->execute(['u' => $account['username'], 'sid' => $sessionId]);
    $nasIp = $q->fetchColumn();
    if (!$nasIp) return ['ok' => false, 'error' => 'این نشست دیگر فعال نیست.'];
    $q = getPanelDB()->prepare('SELECT nas_ip,secret FROM nas_devices WHERE nas_ip=:ip');
    $q->execute(['ip' => $nasIp]);
    $nas = $q->fetch();
    if (!$nas) return ['ok' => false, 'error' => 'NAS این نشست در پنل تعریف نشده است.'];
    $result = disconnectActiveSession((string)$account['username'], (string)$nas['nas_ip'], (string)$nas['secret'], $sessionId);
    if (!$result['success']) {
        error_log('Telegram disconnect failed: ' . $result['message']);
        return ['ok' => false, 'error' => 'NAS درخواست قطع اتصال را تأیید نکرد.'];
    }
    telegramAdminAudit($user, 'telegram.session_disconnected', 'account', (string)$accountId, ['username' => $account['username']]);
    return ['ok' => true];
}

function telegramUserManagementBulk(array $user, array $ids, string $operation): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
    if (!$ids || count($ids) > 50) return ['ok' => false, 'error' => 'بین ۱ تا ۵۰ کاربر انتخاب کنید.'];
    if (!in_array($operation, ['enable', 'disable', 'delete'], true)) return ['ok' => false, 'error' => 'عملیات گروهی معتبر نیست.'];
    $done = 0;
    foreach ($ids as $id) {
        try {
            $r = $operation === 'delete'
                ? telegramUserManagementDelete($user, $id)
                : telegramUserManagementSetStatus($user, $id, $operation === 'enable' ? 'active' : 'disabled');
            if ($r['ok']) $done++;
        } catch (Throwable $e) {
            error_log('Telegram bulk operation failed: ' . $e->getMessage());
        }
    }
    return ['ok' => true, 'done' => $done, 'failed' => count($ids) - $done];
}
