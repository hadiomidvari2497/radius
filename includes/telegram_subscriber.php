<?php
/**
 * Subscriber self-service in the bot. A subscriber is not a panel user:
 * every action is authorised only by the (chat_id, account_id) link.
 */
require_once __DIR__ . '/telegram_delivery.php';
require_once __DIR__ . '/jdf.php';
require_once __DIR__ . '/telegram_subscriber_extra.php';

function telegramSubscriberAudit(string $action, int $accountId): void
{
    writeAuditEvent(['action' => $action, 'target_type' => 'account', 'target_id' => (string)$accountId, 'source' => 'telegram']);
}

/** Operator side: a forwardable one-time link, valid for 24 hours. */
function telegramSubscriberSendLink(string $operatorChat, array $user, int $accountId): array
{
    $account = telegramUserManagementFindAccount($user, $accountId);
    if (!$account) return ['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'];
    $me = telegramAdminApi('getMe', []);
    $bot = (string)($me['result']['username'] ?? '');
    if (!$me['ok'] || $bot === '') return ['ok' => false, 'error' => 'دریافت نام ربات ناموفق بود.'];
    $token = bin2hex(random_bytes(16));
    getPanelDB()->prepare('REPLACE INTO telegram_subscriber_links (account_id,token_hash,expires_at)
        VALUES (:a,:h,DATE_ADD(NOW(),INTERVAL 24 HOUR))')->execute(['a' => $accountId, 'h' => hash('sha256', $token)]);
    telegramAdminSend($operatorChat, "🔗 اتصال به حساب {$account['username']}\nاین لینک را باز کنید و Start را بزنید (یک‌بارمصرف، تا ۲۴ ساعت):\nhttps://t.me/{$bot}?start=s_{$token}");
    telegramAdminAudit($user, 'telegram.subscriber_link_created', 'account', (string)$accountId);
    return ['ok' => true];
}

function telegramSubscriberLink(string $chatId, string $token): void
{
    $db = getPanelDB();
    $q = $db->prepare('SELECT account_id FROM telegram_subscriber_links WHERE token_hash=:h AND expires_at>NOW()');
    $q->execute(['h' => hash('sha256', $token)]);
    $accountId = (int)$q->fetchColumn();
    $claim = $db->prepare('DELETE FROM telegram_subscriber_links WHERE account_id=:a AND token_hash=:h');
    $claim->execute(['a' => $accountId, 'h' => hash('sha256', $token)]);
    if (!$accountId || $claim->rowCount() !== 1) {
        telegramAdminSend($chatId, 'این لینک نامعتبر یا منقضی است. از فروشنده لینک تازه بگیرید.');
        return;
    }
    $db->prepare('REPLACE INTO telegram_subscribers (account_id,chat_id) VALUES (:a,:c)')->execute(['a' => $accountId, 'c' => $chatId]);
    telegramSubscriberAudit('telegram.subscriber_linked', $accountId);
    telegramSubscriberMenu($chatId);
}

function telegramSubscriberAccounts(string $chatId): array
{
    $q = getPanelDB()->prepare('SELECT a.*,p.name AS plan_name,p.total_limit_mb FROM telegram_subscribers s
        JOIN accounts a ON a.id=s.account_id LEFT JOIN plans p ON p.id=a.plan_id WHERE s.chat_id=:c ORDER BY a.username');
    $q->execute(['c' => $chatId]);
    return $q->fetchAll();
}

function telegramSubscriberMenu(string $chatId): void
{
    $accounts = telegramSubscriberAccounts($chatId);
    if (!$accounts) {
        telegramAdminSend($chatId, "سلام 👋 به ربات خدمات VPN خوش آمدید.\n\nبرای ورود:\n۱. دکمه «ورود به حساب» را بزنید.\n۲. نام کاربری VPN خود را بفرستید.\n۳. رمز عبور را بفرستید (پیام رمز فوراً پاک می‌شود).\n\nاگر فروشنده لینک اتصال فرستاده، همان را باز کنید و Start بزنید.",
            [[['text' => '🔑 ورود به حساب', 'callback_data' => 'sub:login']]]);
        return;
    }
    if (count($accounts) === 1) {
        telegramSubscriberView($chatId, $accounts[0]);
        return;
    }
    telegramAdminSend($chatId, 'حساب موردنظر را انتخاب کنید:', array_map(
        static fn(array $a): array => [['text' => '👤 ' . $a['username'], 'callback_data' => 'sub:view:' . (int)$a['id']]],
        $accounts
    ) + [count($accounts) => [['text' => '➕ افزودن حساب دیگر', 'callback_data' => 'sub:login']]]);
}

function telegramSubscriberView(string $chatId, array $a): void
{
    $expires = $a['plan_expires_at'] ? (int)strtotime($a['plan_expires_at']) : null;
    $used = (float)$a['used_upload_mb'] + (float)$a['used_download_mb'];
    $limit = (float)$a['total_limit_mb'];
    $size = static fn(float $mb): string => $mb >= 1024 ? round($mb / 1024, 2) . ' گیگابایت' : round($mb) . ' مگابایت';
    $status = ['active' => 'فعال', 'disabled' => 'غیرفعال', 'expired' => 'منقضی', 'suspended' => 'محدودشده'][$a['status']] ?? $a['status'];
    if ($a['status'] === 'active' && $expires !== null && $expires <= time()) $status = 'منقضی';
    $text = "👤 {$a['username']}\n\nوضعیت: {$status}\nپلن: " . ($a['plan_name'] ?: 'بدون پلن')
        . "\nانقضا: " . ($expires === null ? 'بدون انقضا' : jalali_date('Y/m/d', $expires))
        . ($expires === null ? '' : "\nروز باقی‌مانده: " . max(0, (int)ceil(($expires - time()) / 86400)))
        . "\nمصرف: " . $size($used) . ($limit > 0 ? "\nحجم باقی‌مانده: " . $size(max(0, $limit - $used)) . ' از ' . $size($limit) : ' (بدون سقف)');
    $id = (int)$a['id'];
    telegramAdminSend($chatId, $text, [
        [['text' => '📄 دریافت پروفایل OVPN', 'callback_data' => "sub:ovpn:{$id}"]],
        [['text' => '🔄 درخواست تمدید', 'callback_data' => "sub:renew:{$id}"], ['text' => '♻️ به‌روزرسانی', 'callback_data' => "sub:view:{$id}"]],
        [['text' => '🔑 تغییر رمز', 'callback_data' => "sub:pass:{$id}"], ['text' => '🔌 قطع دستگاه‌ها', 'callback_data' => "sub:kick:{$id}"]],
        [['text' => '📚 راهنمای اتصال', 'callback_data' => 'sub:guide'], ['text' => '💬 پشتیبانی', 'callback_data' => "sub:support:{$id}"]],
        [['text' => '➕ افزودن حساب دیگر', 'callback_data' => 'sub:login']],
        [['text' => 'قطع اتصال تلگرام از این حساب', 'callback_data' => "sub:unlink:{$id}"]],
    ]);
}

function telegramSubscriberCallback(string $chatId, string $action): void
{
    if ($action === 'sub:login') {
        telegramSubscriberLoginStart($chatId);
        return;
    }
    if (preg_match('/^sub:guide(?::(\w+))?$/', $action, $g)) {
        telegramSubscriberGuide($chatId, $g[1] ?? '');
        return;
    }
    if (!preg_match('/^sub:(view|ovpn|renew|unlink|unlinkok|pass|kick|kickok|support):(\d+)$/', $action, $m)) {
        telegramSubscriberMenu($chatId);
        return;
    }
    $account = null;
    foreach (telegramSubscriberAccounts($chatId) as $row) {
        if ((int)$row['id'] === (int)$m[2]) $account = $row;
    }
    if (!$account) {
        telegramAdminSend($chatId, 'این حساب دیگر به تلگرام شما وصل نیست.');
        return;
    }
    $id = (int)$account['id'];
    if ($m[1] === 'view') {
        telegramSubscriberView($chatId, $account);
    } elseif ($m[1] === 'ovpn') {
        $template = (string)(getSetting('telegram_ovpn_template', '') ?? '');
        $name = (string)$account['username'];
        if ($template === '' || !telegramSendDocument($chatId, $name . '.ovpn', telegramBuildOvpn($template, $name), 'پروفایل OpenVPN. رمز حساب هنگام اتصال پرسیده می‌شود.')) {
            telegramAdminSend($chatId, 'دریافت پروفایل الان ممکن نیست. با فروشنده تماس بگیرید.');
        } else {
            telegramSubscriberAudit('telegram.subscriber_profile_downloaded', $id);
        }
    } elseif ($m[1] === 'renew') {
        telegramSubscriberRequestRenewal($chatId, $account);
    } elseif ($m[1] === 'pass') {
        telegramAdminStateSet($chatId, 0, 'sub_newpass', ['account_id' => $id]);
        telegramAdminSend($chatId, 'رمز جدید را بفرستید (حداقل ۸ کاراکتر). پیام شما بلافاصله پاک می‌شود. برای لغو /cancel.');
    } elseif ($m[1] === 'support') {
        telegramAdminStateSet($chatId, 0, 'sub_ticket', ['account_id' => $id]);
        telegramAdminSend($chatId, 'پیام خود را بنویسید. برای لغو /cancel.');
    } elseif ($m[1] === 'kick') {
        telegramAdminSend($chatId, "همه دستگاه‌های متصل به {$account['username']} قطع شوند؟", [[
            ['text' => 'بله، قطع شوند', 'callback_data' => "sub:kickok:{$id}"], ['text' => 'انصراف', 'callback_data' => "sub:view:{$id}"]]]);
    } elseif ($m[1] === 'kickok') {
        telegramSubscriberDisconnectAll($chatId, $account);
    } elseif ($m[1] === 'unlink') {
        telegramAdminSend($chatId, "اتصال تلگرام از {$account['username']} قطع شود؟", [[
            ['text' => 'بله، قطع شود', 'callback_data' => "sub:unlinkok:{$id}"], ['text' => 'انصراف', 'callback_data' => "sub:view:{$id}"]]]);
    } else {
        getPanelDB()->prepare('DELETE FROM telegram_subscribers WHERE account_id=:a AND chat_id=:c')->execute(['a' => $id, 'c' => $chatId]);
        telegramSubscriberAudit('telegram.subscriber_unlinked', $id);
        telegramAdminSend($chatId, 'اتصال قطع شد.');
    }
}

/** Linked chats of the account owner; admins when the owner has none. */
function telegramOperatorChats(int $ownerId): array
{
    $db = getPanelDB();
    $linked = 'SELECT m.telegram_chat_id FROM panel_user_mfa m JOIN panel_users pu ON pu.id=m.user_id JOIN roles r ON r.id=pu.role_id
        WHERE m.telegram_enabled=1 AND pu.is_active=1 AND m.telegram_chat_id IS NOT NULL';
    $q = $db->prepare("{$linked} AND pu.id=:id");
    $q->execute(['id' => $ownerId]);
    return $q->fetchAll(PDO::FETCH_COLUMN) ?: $db->query("{$linked} AND r.name='admin'")->fetchAll(PDO::FETCH_COLUMN);
}

function telegramSubscriberRequestRenewal(string $chatId, array $account): void
{
    $db = getPanelDB();
    // One open request per account, and a short pause after any decision.
    $q = $db->prepare("SELECT status FROM telegram_renewal_requests WHERE account_id=:a
        AND ((status IN ('pending','processing') AND created_at>DATE_SUB(NOW(),INTERVAL 3 DAY))
          OR (decided_at IS NOT NULL AND decided_at>DATE_SUB(NOW(),INTERVAL 1 HOUR))) LIMIT 1");
    $q->execute(['a' => (int)$account['id']]);
    if ($q->fetchColumn()) {
        telegramAdminSend($chatId, 'درخواست شما ثبت شده یا به‌تازگی بررسی شده است. کمی بعد دوباره تلاش کنید.');
        return;
    }
    $chats = telegramOperatorChats((int)$account['owner_id']);
    if (!$chats) {
        telegramAdminSend($chatId, 'ارسال درخواست ممکن نیست. مستقیم با فروشنده تماس بگیرید.');
        return;
    }
    $db->prepare('INSERT INTO telegram_renewal_requests (account_id,chat_id) VALUES (:a,:c)')
        ->execute(['a' => (int)$account['id'], 'c' => $chatId]);
    $requestId = (int)$db->lastInsertId();
    foreach ($chats as $operator) {
        telegramAdminSend($operator, "🙋 درخواست تمدید\nاکانت: {$account['username']}\nپلن فعلی: " . ($account['plan_name'] ?: 'بدون پلن'), [
            [['text' => '✅ تأیید با پلن فعلی', 'callback_data' => "adm:reqok:{$requestId}"], ['text' => '❌ رد', 'callback_data' => "adm:reqno:{$requestId}"]],
            [['text' => 'تمدید با پلن دیگر', 'callback_data' => 'adm:renewacc:' . (int)$account['id']]],
        ]);
    }
    telegramSubscriberAudit('telegram.subscriber_renewal_requested', (int)$account['id']);
    telegramAdminSend($chatId, 'درخواست تمدید برای فروشنده ارسال شد. نتیجه همین‌جا اطلاع داده می‌شود.');
}

/** Called after any Telegram renewal so open requests are closed and the subscriber is told. */
function telegramSubscriberResolveRenewal(int $accountId, ?string $expiresAt): void
{
    try {
        $db = getPanelDB();
        $q = $db->prepare("SELECT id,chat_id FROM telegram_renewal_requests WHERE account_id=:a AND status IN ('pending','processing')");
        $q->execute(['a' => $accountId]);
        foreach ($q->fetchAll() as $row) {
            $db->prepare("UPDATE telegram_renewal_requests SET status='approved',decided_at=NOW() WHERE id=:id")->execute(['id' => $row['id']]);
            telegramAdminSend((string)$row['chat_id'], '✅ اشتراک شما تمدید شد.' . ($expiresAt ? "\nانقضای جدید: " . jalali_date('Y/m/d', (int)strtotime($expiresAt)) : ''));
        }
    } catch (Throwable $e) {
        error_log('Telegram renewal request update failed: ' . $e->getMessage());
    }
}

function telegramSubscriberDecideRenewal(string $operatorChat, array $user, int $requestId, bool $approve): void
{
    $db = getPanelDB();
    $q = $db->prepare('SELECT account_id,chat_id FROM telegram_renewal_requests WHERE id=:id');
    $q->execute(['id' => $requestId]);
    $request = $q->fetch();
    $account = $request ? telegramUserManagementFindAccount($user, (int)$request['account_id']) : null;
    if (!$account) {
        telegramAdminSend($operatorChat, 'درخواست پیدا نشد یا اجازه دسترسی ندارید.');
        return;
    }
    // Claim first so two operators cannot renew the same request.
    $claim = $db->prepare("UPDATE telegram_renewal_requests SET status='processing' WHERE id=:id AND status='pending' AND created_at>DATE_SUB(NOW(),INTERVAL 3 DAY)");
    $claim->execute(['id' => $requestId]);
    if ($claim->rowCount() !== 1) {
        telegramAdminSend($operatorChat, 'این درخواست قبلاً بررسی شده یا منقضی است.');
        return;
    }
    if (!$approve) {
        $db->prepare("UPDATE telegram_renewal_requests SET status='rejected',decided_at=NOW() WHERE id=:id")->execute(['id' => $requestId]);
        telegramAdminSend((string)$request['chat_id'], "درخواست تمدید {$account['username']} تأیید نشد. برای جزئیات با فروشنده تماس بگیرید.");
        telegramAdminSend($operatorChat, 'درخواست رد شد.');
        telegramAdminAudit($user, 'telegram.renewal_request_rejected', 'account', (string)$account['id']);
        return;
    }
    $result = telegramAdminRenewAccount($user, (int)$account['id'], (int)$account['plan_id']);
    if (!$result['ok']) {
        $db->prepare("UPDATE telegram_renewal_requests SET status='pending' WHERE id=:id")->execute(['id' => $requestId]);
        telegramAdminSend($operatorChat, '❌ ' . $result['error'] . "\nمی‌توانید با پلن دیگری تمدید کنید.",
            [[['text' => 'انتخاب پلن', 'callback_data' => 'adm:renewacc:' . (int)$account['id']]]]);
        return;
    }
    telegramAdminSend($operatorChat, "✅ {$account['username']} تمدید شد.");
}

function telegramSubscriberLoginStart(string $chatId): void
{
    telegramAdminStateSet($chatId, 0, 'sub_login_user');
    telegramAdminSend($chatId, 'نام کاربری حساب VPN خود را بفرستید. برای لغو /cancel.');
}

/**
 * Handles the two login steps. Returns false when this chat is not logging in.
 * The password message is deleted at once and is never stored or audited.
 */
function telegramSubscriberLoginInput(string $chatId, string $input, int $messageId): bool
{
    $state = telegramAdminStateGet($chatId, 0);
    if (!$state) return false;
    if (telegramSubscriberExtraInput($chatId, $state, $input, $messageId)) return true;
    if (!in_array($state['state'], ['sub_login_user', 'sub_login_pass'], true)) return false;

    if ($state['state'] === 'sub_login_user') {
        telegramAdminStateSet($chatId, 0, 'sub_login_pass', ['username' => mb_substr(trim($input), 0, 64)]);
        telegramAdminSend($chatId, 'حالا رمز عبور را بفرستید. پیام شما بلافاصله پاک می‌شود.');
        return true;
    }

    if ($messageId) telegramAdminApi('deleteMessage', ['chat_id' => $chatId, 'message_id' => $messageId]);
    telegramAdminStateClear($chatId);
    telegramSubscriberLogin($chatId, (string)($state['data']['username'] ?? ''), $input);
    return true;
}

function telegramSubscriberLogin(string $chatId, string $username, string $password): void
{
    $db = getPanelDB();
    $userHash = hash('sha256', mb_strtolower($username));
    $db->query('DELETE FROM telegram_subscriber_login_attempts WHERE created_at<DATE_SUB(NOW(),INTERVAL 1 DAY)');
    // The attempt is recorded before checking, so parallel requests cannot slip past the limit.
    $db->prepare('INSERT INTO telegram_subscriber_login_attempts (chat_id,username_hash) VALUES (:c,:u)')
        ->execute(['c' => $chatId, 'u' => $userHash]);
    $q = $db->prepare('SELECT
        (SELECT COUNT(*) FROM telegram_subscriber_login_attempts WHERE chat_id=:c AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)) AS by_chat,
        (SELECT COUNT(*) FROM telegram_subscriber_login_attempts WHERE username_hash=:u AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)) AS by_user');
    $q->execute(['c' => $chatId, 'u' => $userHash]);
    $count = $q->fetch();
    if ((int)$count['by_chat'] > 5 || (int)$count['by_user'] > 10) {
        telegramAdminSend($chatId, 'تعداد تلاش‌ها زیاد است. بعداً دوباره امتحان کنید.');
        return;
    }

    $q = $db->prepare('SELECT id,username FROM accounts WHERE username=:u');
    $q->execute(['u' => $username]);
    $account = $q->fetch();
    $stored = false;
    if ($account) {
        $p = getRadiusDB()->prepare("SELECT value FROM radcheck WHERE username=:u AND attribute='Cleartext-Password' LIMIT 1");
        $p->execute(['u' => $account['username']]);
        $stored = $p->fetchColumn();
    }
    if ($stored === false || !hash_equals((string)$stored, $password)) {
        writeAuditEvent(['action' => 'telegram.subscriber_login_failed', 'target_type' => 'account',
            'target_id' => $account ? (string)$account['id'] : null, 'result' => 'denied', 'source' => 'telegram']);
        telegramAdminSend($chatId, 'نام کاربری یا رمز عبور درست نیست.', [[['text' => 'تلاش دوباره', 'callback_data' => 'sub:login']]]);
        return;
    }

    $accountId = (int)$account['id'];
    $q = $db->prepare('SELECT chat_id FROM telegram_subscribers WHERE account_id=:a');
    $q->execute(['a' => $accountId]);
    $previous = (string)($q->fetchColumn() ?: '');
    $db->prepare('REPLACE INTO telegram_subscribers (account_id,chat_id) VALUES (:a,:c)')->execute(['a' => $accountId, 'c' => $chatId]);
    $db->prepare('DELETE FROM telegram_subscriber_login_attempts WHERE chat_id=:c AND username_hash=:u')
        ->execute(['c' => $chatId, 'u' => $userHash]);
    if ($previous !== '' && $previous !== $chatId) {
        telegramAdminSend($previous, "⚠️ حساب {$account['username']} با رمز عبور به تلگرام دیگری وصل شد. اگر کار شما نبوده، به فروشنده خبر دهید تا رمز را عوض کند.");
    }
    telegramSubscriberAudit('telegram.subscriber_logged_in', $accountId);
    telegramSubscriberMenu($chatId);
}
