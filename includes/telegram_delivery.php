<?php
/**
 * Account hand-over (self-destructing credentials, per-user OVPN profile)
 * and subscription alerts for linked panel users.
 */
require_once __DIR__ . '/telegram_admin.php';

function telegramSecretTtlMinutes(): int
{
    return max(1, min(1440, (int)(getSetting('telegram_secret_ttl_minutes', '10') ?: 10)));
}

/** Passwords are only sent while the cron that deletes them is known to be running. */
function telegramTasksAlive(): bool
{
    return time() - (int)(getSetting('telegram_tasks_last_run', '0') ?: 0) < 600;
}

/** Turns the shared template into a profile for one user. The password is never embedded. */
function telegramBuildOvpn(string $template, string $username): string
{
    $body = str_replace(["\xEF\xBB\xBF", "\r"], '', $template);
    $body = preg_replace('~<auth-user-pass>.*?</auth-user-pass>\n?~s', '', $body);
    $body = preg_replace('~^[ \t]*auth-user-pass\b.*\n?~m', '', (string)$body);
    $body = preg_replace('~^[ \t]*(#[ \t]*OVPN_ACCESS_SERVER_USERNAME=|setenv[ \t]+FRIENDLY_NAME\b).*\n?~m', '', (string)$body);
    $name = preg_replace('/[^A-Za-z0-9_.\-]/', '', $username);
    // OpenVPN Connect reads both lines (username field and profile title); other clients ignore them.
    return "# HD Radius profile: {$name}\n# OVPN_ACCESS_SERVER_USERNAME={$name}\n" . rtrim((string)$body)
        . "\nsetenv FRIENDLY_NAME {$name}\nauth-user-pass\n";
}

function telegramSendDocument(string $chatId, string $filename, string $content, string $caption): bool
{
    $token = telegramBotConfig()['token'];
    if ($token === '') return false;
    $boundary = 'hd' . bin2hex(random_bytes(16));
    $body = '';
    foreach (['chat_id' => $chatId, 'caption' => $caption] as $name => $value) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
    }
    $filename = preg_replace('/[^A-Za-z0-9_.\-]/', '_', $filename);
    $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"document\"; filename=\"{$filename}\"\r\n"
        . "Content-Type: application/x-openvpn-profile\r\n\r\n{$content}\r\n--{$boundary}--\r\n";
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: multipart/form-data; boundary={$boundary}\r\n",
        'content' => $body,
        'timeout' => 10,
        'ignore_errors' => true,
    ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $raw = @file_get_contents('https://api.telegram.org/bot' . rawurlencode($token) . '/sendDocument', false, $ctx);
    $data = $raw !== false ? json_decode($raw, true) : null;
    return is_array($data) && !empty($data['ok']);
}

function telegramSendProfile(string $chatId, array $user, int $accountId): array
{
    $account = telegramUserManagementFindAccount($user, $accountId);
    if (!$account) return ['ok' => false, 'error' => 'اکانت پیدا نشد یا اجازه دسترسی ندارید.'];
    $template = (string)(getSetting('telegram_ovpn_template', '') ?? '');
    if ($template === '') return ['ok' => false, 'error' => 'قالب OVPN در تنظیمات تلگرام پنل ثبت نشده است.'];
    $username = (string)$account['username'];
    if (!telegramSendDocument($chatId, $username . '.ovpn', telegramBuildOvpn($template, $username), 'پروفایل OpenVPN کاربر ' . $username)) {
        return ['ok' => false, 'error' => 'ارسال فایل به تلگرام ناموفق بود.'];
    }
    telegramAdminAudit($user, 'telegram.profile_sent', 'account', (string)$accountId, ['username' => $username]);
    return ['ok' => true];
}

/** Sends the forwardable credentials message and profile. Returns a note for the operator. */
function telegramDeliverAccount(string $chatId, array $user, int $accountId, string $password): string
{
    try {
        $account = telegramUserManagementFindAccount($user, $accountId);
        if (!$account) return '';
        $notes = [];
        if (!telegramTasksAlive()) {
            $notes[] = 'رمز ارسال نشد، چون cron حذف پیام‌ها فعال نیست.';
        } else {
            $db = getPanelDB();
            $db->query('SELECT 1 FROM telegram_scheduled_deletions LIMIT 1'); // fail before sending if migration is missing
            $ttl = telegramSecretTtlMinutes();
            $guide = trim((string)(getSetting('telegram_delivery_note', '') ?? ''));
            $text = "🔐 مشخصات اتصال\n\nنام کاربری: {$account['username']}\nرمز عبور: {$password}\nانقضا: "
                . ($account['plan_expires_at'] ?: 'بدون انقضا')
                . ($guide !== '' ? "\n\n{$guide}" : '')
                . "\n\n⏳ این پیام تا حدود {$ttl} دقیقه دیگر پاک می‌شود.";
            $sent = telegramAdminApi('sendMessage', ['chat_id' => $chatId, 'text' => $text, 'disable_web_page_preview' => true]);
            $messageId = (int)($sent['result']['message_id'] ?? 0);
            if (!$sent['ok'] || !$messageId) {
                $notes[] = 'ارسال پیام مشخصات ناموفق بود.';
            } else {
                try {
                    $db->prepare('INSERT INTO telegram_scheduled_deletions (chat_id,message_id,delete_at)
                        VALUES (:chat,:mid,DATE_ADD(NOW(),INTERVAL ' . $ttl . ' MINUTE))')->execute(['chat' => $chatId, 'mid' => $messageId]);
                    $notes[] = 'مشخصات در چت ربات ارسال شد.';
                    telegramAdminAudit($user, 'telegram.credentials_sent', 'account', (string)$accountId, ['username' => $account['username']]);
                } catch (Throwable $e) {
                    telegramAdminApi('deleteMessage', ['chat_id' => $chatId, 'message_id' => $messageId]);
                    throw $e;
                }
            }
        }
        if ((string)(getSetting('telegram_ovpn_template', '') ?? '') !== '') {
            $profile = telegramSendProfile($chatId, $user, $accountId);
            if (!$profile['ok']) $notes[] = $profile['error'];
        }
        return implode(' ', $notes);
    } catch (Throwable $e) {
        error_log('Telegram account delivery failed: ' . get_class($e));
        return 'ارسال مشخصات به تلگرام ناموفق بود.';
    }
}

function telegramProcessDeletions(): void
{
    $db = getPanelDB();
    $rows = $db->query('SELECT chat_id,message_id,(delete_at < DATE_SUB(NOW(), INTERVAL 2 DAY)) AS hopeless
        FROM telegram_scheduled_deletions WHERE delete_at<=NOW() ORDER BY delete_at LIMIT 50')->fetchAll();
    $remove = $db->prepare('DELETE FROM telegram_scheduled_deletions WHERE chat_id=:chat AND message_id=:mid');
    foreach ($rows as $row) {
        $r = telegramAdminApi('deleteMessage', ['chat_id' => $row['chat_id'], 'message_id' => (int)$row['message_id']]);
        // "not found" means the operator already removed it; other failures are retried.
        if ($r['ok'] || (int)$row['hopeless'] === 1 || str_contains((string)($r['error'] ?? ''), 'not found')) {
            $remove->execute(['chat' => $row['chat_id'], 'mid' => $row['message_id']]);
        } else {
            error_log('Telegram scheduled deletion failed: ' . $r['error']);
        }
    }
}

/** One alert per account, per kind, per subscription cycle. Goes to the owner, else to admins. */
function telegramProcessUserAlerts(): void
{
    if (getSetting('telegram_user_alerts_enabled', '1') !== '1' || telegramBotConfig()['token'] === '') return;
    $days = max(1, min(30, (int)(getSetting('telegram_expiry_alert_days', '3') ?: 3)));
    $percent = max(50, min(99, (int)(getSetting('telegram_usage_alert_percent', '80') ?: 80)));
    $db = getPanelDB();
    $linked = 'FROM panel_user_mfa m JOIN panel_users pu ON pu.id=m.user_id JOIN roles r ON r.id=pu.role_id
        WHERE m.telegram_enabled=1 AND pu.is_active=1 AND m.telegram_chat_id IS NOT NULL';
    $admins = $db->query("SELECT m.telegram_chat_id {$linked} AND r.name='admin'")->fetchAll(PDO::FETCH_COLUMN);
    $ownerQuery = $db->prepare("SELECT m.telegram_chat_id {$linked} AND pu.id=:id");

    $accounts = $db->query("SELECT a.id,a.username,a.full_name,a.owner_id,a.plan_assigned_at,a.plan_expires_at,
            a.used_upload_mb+a.used_download_mb AS used,p.total_limit_mb,
            (a.plan_expires_at IS NOT NULL AND a.plan_expires_at>NOW() AND a.plan_expires_at<=DATE_ADD(NOW(),INTERVAL {$days} DAY)) AS expiring,
            (p.total_limit_mb>0 AND a.used_upload_mb+a.used_download_mb>=p.total_limit_mb*{$percent}/100) AS heavy
        FROM accounts a LEFT JOIN plans p ON p.id=a.plan_id
        WHERE a.status='active' AND (a.plan_expires_at IS NULL OR a.plan_expires_at>NOW())
        HAVING expiring=1 OR heavy=1")->fetchAll();

    $seen = $db->prepare('SELECT 1 FROM telegram_user_alert_log WHERE account_id=:a AND chat_id=:c AND kind=:k AND cycle_key=:y');
    $mark = $db->prepare('INSERT IGNORE INTO telegram_user_alert_log (account_id,chat_id,kind,cycle_key) VALUES (:a,:c,:k,:y)');
    $subscriber = $db->prepare('SELECT chat_id FROM telegram_subscribers WHERE account_id=:a');
    $sentCount = 0;
    foreach ($accounts as $a) {
        $ownerQuery->execute(['id' => (int)$a['owner_id']]);
        $operators = $ownerQuery->fetchAll(PDO::FETCH_COLUMN) ?: $admins;
        $subscriber->execute(['a' => (int)$a['id']]);
        $customer = (string)($subscriber->fetchColumn() ?: '');
        $cycle = sha1($a['plan_assigned_at'] . '|' . $a['plan_expires_at']);
        $who = $a['username'] . ($a['full_name'] ? ' (' . $a['full_name'] . ')' : '');
        $used = round($a['used']) . ' از ' . (int)$a['total_limit_mb'] . ' مگابایت';
        foreach (['expiry' => (int)$a['expiring'], 'usage' => (int)$a['heavy']] as $kind => $due) {
            if (!$due) continue;
            $messages = [];
            $text = $kind === 'expiry'
                ? "⏰ اشتراک {$who} رو به پایان است.\nانقضا: {$a['plan_expires_at']}"
                : "📶 {$who} بیش از {$percent}٪ حجمش را مصرف کرده است.\nمصرف: {$used}";
            foreach ($operators as $chat) $messages[] = [(string)$chat, $kind, $text, 'adm:renewacc:' . (int)$a['id'], '🔄 تمدید'];
            if ($customer !== '') {
                $mine = $kind === 'expiry'
                    ? "⏰ اشتراک {$a['username']} تا {$a['plan_expires_at']} تمام می‌شود."
                    : "📶 بیش از {$percent}٪ حجم {$a['username']} مصرف شده است.\nمصرف: {$used}";
                $messages[] = [$customer, 'sub_' . $kind, $mine, 'sub:renew:' . (int)$a['id'], '🔄 درخواست تمدید'];
            }
            foreach ($messages as [$chat, $logKind, $body, $callback, $label]) {
                $key = ['a' => (int)$a['id'], 'c' => $chat, 'k' => $logKind, 'y' => $cycle];
                $seen->execute($key);
                if ($seen->fetchColumn()) continue;
                $r = telegramAdminApi('sendMessage', ['chat_id' => $chat, 'text' => $body,
                    'reply_markup' => ['inline_keyboard' => [[['text' => $label, 'callback_data' => $callback]]]]]);
                if ($r['ok']) $mark->execute($key);
                else error_log('Telegram user alert failed: ' . $r['error']);
                if (++$sentCount >= 40) return; // stay under Telegram rate limits; the next run continues
            }
        }
    }
}
