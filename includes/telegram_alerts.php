<?php
require_once __DIR__ . '/mikrotik_api.php';
require_once __DIR__ . '/settings_helper.php';

function telegramBotConfig(): array
{
    $db = getPanelDB();
    $encrypted = (string)(getSetting('telegram_bot_token_enc', '') ?? '');
    $token = $encrypted !== '' ? decryptMikrotikPassword($encrypted) : '';
    return [
        'enabled' => getSetting('telegram_enabled', '0') === '1',
        'token' => $token,
        'chat_id' => trim((string)(getSetting('telegram_chat_id', '') ?? '')),
        'cpu_threshold' => max(50, min(99, (int)(getSetting('telegram_cpu_threshold', '85') ?: 85))),
        'ram_threshold' => max(50, min(99, (int)(getSetting('telegram_ram_threshold', '90') ?: 90))),
        'cooldown' => max(5, min(1440, (int)(getSetting('telegram_cooldown_minutes', '15') ?: 15))),
    ];
}

function telegramSendMessage(string $message, ?string $token = null, ?string $chatId = null): array
{
    $cfg = telegramBotConfig();
    $token = $token ?? $cfg['token'];
    $chatId = $chatId ?? $cfg['chat_id'];
    if ($token === '' || $chatId === '') return ['ok' => false, 'error' => 'Bot Token یا Chat ID تنظیم نشده است.'];

    $url = 'https://api.telegram.org/bot' . rawurlencode($token) . '/sendMessage';
    $payload = json_encode(['chat_id' => $chatId, 'text' => $message, 'disable_web_page_preview' => true], JSON_UNESCAPED_UNICODE);
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n",
        'content' => $payload,
        'timeout' => 8,
        'ignore_errors' => true,
    ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $response = @file_get_contents($url, false, $context);
    if ($response === false) return ['ok' => false, 'error' => 'ارتباط HTTPS با Telegram برقرار نشد.'];
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['ok'])) {
        $description = is_array($data) ? (string)($data['description'] ?? 'Telegram API error') : 'Invalid Telegram response';
        return ['ok' => false, 'error' => mb_substr($description, 0, 250)];
    }
    return ['ok' => true];
}

function telegramDispatchMonitorAlert(string $alertKey, string $message, bool $active = true): void
{
    $cfg = telegramBotConfig();
    if (!$cfg['enabled'] || $cfg['token'] === '' || $cfg['chat_id'] === '') return;

    $db = getPanelDB();
    $q = $db->prepare('SELECT last_sent_at,is_active FROM telegram_alert_state WHERE alert_key=:key');
    $q->execute(['key' => $alertKey]);
    $state = $q->fetch(PDO::FETCH_ASSOC);
    if (!$active) {
        $db->prepare('INSERT INTO telegram_alert_state (alert_key,last_sent_at,is_active) VALUES (:key,NULL,0)
            ON DUPLICATE KEY UPDATE is_active=0')->execute(['key' => $alertKey]);
        return;
    }
    if ($state && (int)$state['is_active'] === 1 && !empty($state['last_sent_at'])
        && time() - strtotime($state['last_sent_at']) < $cfg['cooldown'] * 60) return;

    $sent = telegramSendMessage($message, $cfg['token'], $cfg['chat_id']);
    if (!$sent['ok']) {
        error_log('HD Radius Telegram alert failed: ' . $sent['error']);
        return;
    }
    $db->prepare('INSERT INTO telegram_alert_state (alert_key,last_sent_at,is_active) VALUES (:key,NOW(),1)
        ON DUPLICATE KEY UPDATE last_sent_at=NOW(),is_active=1')->execute(['key' => $alertKey]);
}

function telegramNotifyMikrotikPoll(array $nas, array $metrics, ?string $transitionEvent): void
{
    $id = (int)$nas['id'];
    $name = (string)($nas['name'] ?? ('NAS #' . $id));
    $ip = (string)($nas['nas_ip'] ?? '');
    $prefix = "🚨 HD Radius | MikroTik\nروتر: {$name}\nIP: {$ip}\n";

    if ($transitionEvent === 'router_unreachable') {
        telegramDispatchMonitorAlert("router_down_{$id}", $prefix . "وضعیت: ارتباط API قطع شده است.\nزمان: " . date('Y-m-d H:i:s'));
    } elseif ($transitionEvent === 'router_recovered') {
        telegramDispatchMonitorAlert("router_down_{$id}", '', false);
        $cfg = telegramBotConfig();
        if ($cfg['enabled'] && $cfg['token'] !== '' && $cfg['chat_id'] !== '') {
            $r = telegramSendMessage("✅ HD Radius | MikroTik\nروتر: {$name}\nارتباط API مجدداً برقرار شد.\nزمان: " . date('Y-m-d H:i:s'));
            if (!$r['ok']) error_log('HD Radius Telegram recovery alert failed: ' . $r['error']);
        }
    }

    $cfg = telegramBotConfig();
    if (!$cfg['enabled'] || ($metrics['api_status'] ?? '') !== 'success') return;

    $cpu = isset($metrics['cpu_load']) ? (int)$metrics['cpu_load'] : null;
    if ($cpu !== null && $cpu >= $cfg['cpu_threshold']) {
        telegramDispatchMonitorAlert("cpu_high_{$id}", $prefix . "⚠️ مصرف CPU بالا: {$cpu}% (حد هشدار: {$cfg['cpu_threshold']}%)");
    } else {
        telegramDispatchMonitorAlert("cpu_high_{$id}", '', false);
    }

    $total = (int)($metrics['total_memory'] ?? 0);
    $free = (int)($metrics['free_memory'] ?? 0);
    $ram = $total > 0 ? (int)round((($total - $free) / $total) * 100) : null;
    if ($ram !== null && $ram >= $cfg['ram_threshold']) {
        telegramDispatchMonitorAlert("ram_high_{$id}", $prefix . "⚠️ مصرف RAM بالا: {$ram}% (حد هشدار: {$cfg['ram_threshold']}%)");
    } else {
        telegramDispatchMonitorAlert("ram_high_{$id}", '', false);
    }

    if (($metrics['snmp_status'] ?? '') === 'error') {
        telegramDispatchMonitorAlert("snmp_error_{$id}", $prefix . "⚠️ دریافت اطلاعات SNMP با خطا مواجه شده است.");
    } else {
        telegramDispatchMonitorAlert("snmp_error_{$id}", '', false);
    }
}
