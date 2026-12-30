<?php
/** Guides, password change, session disconnect, support chat, broadcasts. Loaded by telegram_subscriber.php. */

const TELEGRAM_GUIDES = [
    'android' => ['اندروید', "۱. برنامه OpenVPN Connect را نصب کنید:\nhttps://play.google.com/store/apps/details?id=net.openvpn.openvpn\n۲. از همین ربات «دریافت پروفایل OVPN» را بزنید.\n۳. فایل را با OpenVPN Connect باز کنید.\n۴. رمز عبور را وارد کنید و وصل شوید."],
    'ios' => ['آیفون', "۱. برنامه OpenVPN Connect را نصب کنید:\nhttps://apps.apple.com/app/openvpn-connect/id590379981\n۲. از همین ربات «دریافت پروفایل OVPN» را بزنید.\n۳. روی فایل بزنید، Share و سپس OpenVPN را انتخاب کنید.\n۴. رمز عبور را وارد کنید و وصل شوید."],
    'windows' => ['ویندوز', "۱. برنامه OpenVPN Connect را نصب کنید:\nhttps://openvpn.net/client/\n۲. فایل پروفایل را از همین ربات دانلود کنید.\n۳. فایل را داخل برنامه بکشید (Import).\n۴. رمز عبور را وارد کنید و وصل شوید."],
];

function telegramGuideText(string $platform): string
{
    $custom = trim((string)(getSetting('telegram_guide_' . $platform, '') ?? ''));
    return $custom !== '' ? $custom : TELEGRAM_GUIDES[$platform][1];
}

function telegramSubscriberGuide(string $chatId, string $platform): void
{
    if (isset(TELEGRAM_GUIDES[$platform])) {
        telegramAdminSend($chatId, telegramGuideText($platform), [[['text' => '↩️ حساب من', 'callback_data' => 'sub:menu']]]);
        return;
    }
    $row = [];
    foreach (TELEGRAM_GUIDES as $key => $guide) $row[] = ['text' => $guide[0], 'callback_data' => 'sub:guide:' . $key];
    telegramAdminSend($chatId, 'دستگاه خود را انتخاب کنید:', [$row]);
}

function telegramSubscriberDisconnectAll(string $chatId, array $account): void
{
    $q = getRadiusDB()->prepare('SELECT acctsessionid,nasipaddress FROM radacct WHERE username=:u AND acctstoptime IS NULL LIMIT 10');
    $q->execute(['u' => $account['username']]);
    $sessions = $q->fetchAll();
    if (!$sessions) {
        telegramAdminSend($chatId, 'دستگاه آنلاینی ندارید.');
        return;
    }
    $nas = getPanelDB()->prepare('SELECT nas_ip,secret FROM nas_devices WHERE nas_ip=:ip');
    $done = 0;
    foreach ($sessions as $s) {
        $nas->execute(['ip' => $s['nasipaddress']]);
        $n = $nas->fetch();
        if ($n && disconnectActiveSession((string)$account['username'], (string)$n['nas_ip'], (string)$n['secret'], (string)$s['acctsessionid'])['success']) $done++;
    }
    telegramSubscriberAudit('telegram.subscriber_disconnected', (int)$account['id']);
    telegramAdminSend($chatId, $done === count($sessions) ? "✅ {$done} اتصال قطع شد." : "{$done} از " . count($sessions) . ' اتصال قطع شد. اگر مشکل ماند با پشتیبانی تماس بگیرید.');
}

/** Second step of "change password" and "support". The link is checked again here. */
function telegramSubscriberExtraInput(string $chatId, array $state, string $input, int $messageId): bool
{
    if (!in_array($state['state'], ['sub_newpass', 'sub_ticket'], true)) return false;
    $isPassword = $state['state'] === 'sub_newpass';
    if ($isPassword && $messageId) telegramAdminApi('deleteMessage', ['chat_id' => $chatId, 'message_id' => $messageId]);
    telegramAdminStateClear($chatId);
    $account = null;
    foreach (telegramSubscriberAccounts($chatId) as $row) {
        if ((int)$row['id'] === (int)($state['data']['account_id'] ?? 0)) $account = $row;
    }
    if (!$account) {
        telegramAdminSend($chatId, 'این حساب دیگر به تلگرام شما وصل نیست.');
        return true;
    }
    if ($isPassword) {
        if (strlen($input) < 8 || strlen($input) > 128 || trim($input) !== $input) {
            telegramAdminSend($chatId, 'رمز باید ۸ تا ۱۲۸ کاراکتر و بدون فاصله در ابتدا و انتها باشد.',
                [[['text' => 'تلاش دوباره', 'callback_data' => 'sub:pass:' . (int)$account['id']]]]);
            return true;
        }
        syncAccountToRadius((string)$account['username'], $input);
        telegramSubscriberAudit('telegram.subscriber_password_changed', (int)$account['id']);
        telegramAdminSend($chatId, '✅ رمز عوض شد. در برنامه VPN رمز جدید را وارد کنید.');
        foreach (telegramOperatorChats((int)$account['owner_id']) as $operator) {
            telegramAdminSend($operator, "🔑 مشترک رمز اکانت {$account['username']} را عوض کرد.");
        }
        return true;
    }
    telegramSupportSend($chatId, $account, trim($input));
    return true;
}

function telegramSupportSend(string $chatId, array $account, string $text): void
{
    $db = getPanelDB();
    $q = $db->prepare('SELECT COUNT(*) FROM telegram_support_messages WHERE chat_id=:c AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)');
    $q->execute(['c' => $chatId]);
    if ((int)$q->fetchColumn() >= 20) {
        telegramAdminSend($chatId, 'تعداد پیام‌ها زیاد است. کمی بعد دوباره بفرستید.');
        return;
    }
    $map = $db->prepare('INSERT IGNORE INTO telegram_support_messages (operator_chat,message_id,chat_id,account_id) VALUES (:o,:m,:c,:a)');
    $delivered = false;
    foreach (telegramOperatorChats((int)$account['owner_id']) as $operator) {
        $r = telegramAdminApi('sendMessage', ['chat_id' => (string)$operator,
            'text' => "💬 پیام پشتیبانی\nاکانت: {$account['username']}\n\n" . mb_substr($text, 0, 2000) . "\n\n↩️ برای پاسخ، روی همین پیام Reply بزنید."]);
        if (!$r['ok']) continue;
        $map->execute(['o' => (string)$operator, 'm' => (int)$r['result']['message_id'], 'c' => $chatId, 'a' => (int)$account['id']]);
        $delivered = true;
    }
    telegramAdminSend($chatId, $delivered ? 'پیام شما ارسال شد.' : 'ارسال پیام ممکن نشد. مستقیم با فروشنده تماس بگیرید.');
}

/** An operator's Telegram "Reply" on a support message goes back to that subscriber. */
function telegramSupportReply(string $operatorChat, array $user, int $repliedTo, string $text): bool
{
    $q = getPanelDB()->prepare('SELECT m.chat_id,m.account_id FROM telegram_support_messages m
        WHERE m.operator_chat=:o AND m.message_id=:m');
    $q->execute(['o' => $operatorChat, 'm' => $repliedTo]);
    $map = $q->fetch();
    if (!$map) return false;
    $account = telegramUserManagementFindAccount($user, (int)$map['account_id']);
    $link = getPanelDB()->prepare('SELECT 1 FROM telegram_subscribers WHERE account_id=:a AND chat_id=:c');
    $link->execute(['a' => (int)$map['account_id'], 'c' => $map['chat_id']]);
    if (!$account || !$link->fetchColumn()) {
        telegramAdminSend($operatorChat, 'ارسال پاسخ ممکن نیست؛ اتصال مشترک یا دسترسی شما تغییر کرده است.');
    } elseif ($text === '') {
        telegramAdminSend($operatorChat, 'فعلاً فقط پاسخ متنی ارسال می‌شود.');
    } else {
        $r = telegramAdminApi('sendMessage', ['chat_id' => $map['chat_id'], 'text' => "💬 پاسخ پشتیبانی:\n\n{$text}",
            'reply_markup' => ['inline_keyboard' => [[['text' => 'پاسخ دادن', 'callback_data' => 'sub:support:' . (int)$account['id']]]]]]);
        telegramAdminSend($operatorChat, $r['ok'] ? '✅ پاسخ ارسال شد.' : 'ارسال پاسخ ناموفق بود.');
    }
    return true;
}

/** Linked subscribers within the operator's scope. */
function telegramBroadcastTargets(array $user): array
{
    $isAdmin = ($user['role_name'] ?? '') === 'admin';
    $q = getPanelDB()->prepare('SELECT s.chat_id,s.account_id FROM telegram_subscribers s JOIN accounts a ON a.id=s.account_id'
        . ($isAdmin ? '' : ' WHERE a.owner_id=:uid'));
    $q->execute($isAdmin ? [] : ['uid' => (int)$user['id']]);
    return $q->fetchAll();
}

function telegramBroadcastInput(string $chatId, array $user, string $text): bool
{
    $state = telegramAdminStateGet($chatId, (int)$user['id']);
    if (!$state || $state['state'] !== 'broadcast_text') return false;
    $text = mb_substr($text, 0, 3000);
    $count = count(array_unique(array_column(telegramBroadcastTargets($user), 'chat_id')));
    telegramAdminStateSet($chatId, (int)$user['id'], 'broadcast_confirm', ['text' => $text]);
    telegramAdminSend($chatId, "این پیام برای {$count} مشترک ارسال شود؟\n\n{$text}", [[
        ['text' => '✅ ارسال', 'callback_data' => 'adm:broadcastok'], ['text' => 'لغو', 'callback_data' => 'adm:menu']]]);
    return true;
}

function telegramBroadcastCallback(string $chatId, array $user, string $action): void
{
    if ($action === 'adm:broadcast') {
        telegramAdminStateSet($chatId, (int)$user['id'], 'broadcast_text');
        telegramAdminSend($chatId, 'متن پیام همگانی را بفرستید. برای لغو /cancel.');
        return;
    }
    if ($action === 'adm:ovpnall') {
        $count = count(telegramBroadcastTargets($user));
        telegramAdminStateSet($chatId, (int)$user['id'], 'ovpnall_confirm');
        telegramAdminSend($chatId, "پروفایل OVPN جدید برای {$count} اکانت متصل ارسال شود؟", [[
            ['text' => '✅ ارسال', 'callback_data' => 'adm:ovpnallok'], ['text' => 'لغو', 'callback_data' => 'adm:menu']]]);
        return;
    }
    $expected = $action === 'adm:broadcastok' ? 'broadcast_confirm' : 'ovpnall_confirm';
    $state = telegramAdminStateGet($chatId, (int)$user['id']);
    // Deleting the state is the claim, so a double tap cannot queue twice.
    $claim = getPanelDB()->prepare('DELETE FROM telegram_admin_state WHERE chat_id=:c AND state_key=:k');
    $claim->execute(['c' => $chatId, 'k' => $expected]);
    if (!$state || $state['state'] !== $expected || $claim->rowCount() !== 1) {
        telegramAdminSend($chatId, 'درخواست منقضی شده است. دوباره شروع کنید.');
        return;
    }
    if (!telegramTasksAlive()) {
        telegramAdminSend($chatId, 'cron ربات فعال نیست؛ چیزی در صف قرار نگرفت.');
        return;
    }
    $targets = telegramBroadcastTargets($user);
    $insert = getPanelDB()->prepare('INSERT INTO telegram_outbox (chat_id,account_id,kind,body) VALUES (:c,:a,:k,:b)');
    $seen = [];
    foreach ($targets as $t) {
        if ($action === 'adm:broadcastok') {
            if (isset($seen[$t['chat_id']])) continue;
            $seen[$t['chat_id']] = true;
            $insert->execute(['c' => $t['chat_id'], 'a' => null, 'k' => 'text', 'b' => $state['data']['text']]);
        } else {
            $insert->execute(['c' => $t['chat_id'], 'a' => (int)$t['account_id'], 'k' => 'ovpn', 'b' => null]);
        }
    }
    $queued = $action === 'adm:broadcastok' ? count($seen) : count($targets);
    telegramAdminAudit($user, $action === 'adm:broadcastok' ? 'telegram.broadcast_queued' : 'telegram.profiles_queued', 'telegram', null, ['count' => $queued]);
    telegramAdminSend($chatId, "✅ {$queued} مورد در صف ارسال قرار گرفت.");
}

function telegramProcessOutbox(): void
{
    $db = getPanelDB();
    if (!(int)$db->query("SELECT GET_LOCK('hd_telegram_outbox',0)")->fetchColumn()) return;
    try {
        $db->query('DELETE FROM telegram_support_messages WHERE created_at<DATE_SUB(NOW(),INTERVAL 14 DAY)');
        $template = (string)(getSetting('telegram_ovpn_template', '') ?? '');
        $rows = $db->query('SELECT o.*,a.username,(s.account_id IS NOT NULL) AS linked FROM telegram_outbox o
            LEFT JOIN accounts a ON a.id=o.account_id
            LEFT JOIN telegram_subscribers s ON s.account_id=o.account_id AND s.chat_id=o.chat_id
            ORDER BY o.id LIMIT 100')->fetchAll();
        $drop = $db->prepare('DELETE FROM telegram_outbox WHERE id=:id');
        $retry = $db->prepare('UPDATE telegram_outbox SET attempts=attempts+1 WHERE id=:id');
        foreach ($rows as $row) {
            if ($row['kind'] === 'ovpn') {
                // Skip if the link or the template disappeared after queueing.
                $ok = !$row['linked'] || $template === '' || telegramSendDocument((string)$row['chat_id'], $row['username'] . '.ovpn',
                    telegramBuildOvpn($template, (string)$row['username']), 'پروفایل OpenVPN جدید. پروفایل قبلی را حذف و این فایل را وارد کنید.');
            } else {
                $ok = telegramAdminApi('sendMessage', ['chat_id' => $row['chat_id'], 'text' => "📣 {$row['body']}"])['ok'];
            }
            if ($ok || (int)$row['attempts'] >= 2) $drop->execute(['id' => $row['id']]);
            else $retry->execute(['id' => $row['id']]);
            usleep(60000);
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK('hd_telegram_outbox')");
    }
}
