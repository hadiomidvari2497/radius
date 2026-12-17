<?php
/**
 * Mandatory panel MFA helpers.
 *
 * TOTP follows RFC 6238 (SHA-1, 30-second step, six digits).
 * TOTP secrets are encrypted with the existing application credential key.
 * Recovery codes are stored only as SHA-256 hashes and consumed atomically.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mikrotik_api.php';
require_once __DIR__ . '/telegram_alerts.php';

function mfaEncryptionKey(): string
{
    return hash_hkdf('sha256', mikrotikCredentialKey(), 32, 'HD Radius panel MFA TOTP secret v1');
}

function mfaEncryptTotpSecret(string $secret): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($secret, 'aes-256-gcm', mfaEncryptionKey(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException('MFA secret encryption failed.');
    return base64_encode($iv . $tag . $cipher);
}

function mfaDecryptTotpSecret(string $encoded): string
{
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('Stored MFA secret is invalid.');
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', mfaEncryptionKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) throw new RuntimeException('MFA secret decryption failed.');
    return $plain;
}



function mfaLoginAttemptAllowed(int $userId): bool
{
    $stmt = getPanelDB()->prepare('SELECT blocked_until IS NOT NULL AND blocked_until > NOW() FROM panel_user_mfa_login_attempts WHERE user_id = :id');
    $stmt->execute(['id' => $userId]);
    return (int)$stmt->fetchColumn() !== 1;
}

function mfaRecordLoginFailure(int $userId): void
{
    $db = getPanelDB();
    $db->beginTransaction();
    try {
        $db->prepare('INSERT IGNORE INTO panel_user_mfa_login_attempts (user_id, attempts, window_started_at) VALUES (:id, 0, NOW())')
            ->execute(['id' => $userId]);
        $stmt = $db->prepare('SELECT attempts, (window_started_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)) AS expired FROM panel_user_mfa_login_attempts WHERE user_id = :id FOR UPDATE');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        $attempts = !empty($row['expired']) ? 1 : ((int)$row['attempts'] + 1);
        $db->prepare(
            'UPDATE panel_user_mfa_login_attempts
             SET attempts = :attempts,
                 window_started_at = IF(:expired = 1, NOW(), window_started_at),
                 blocked_until = IF(:attempts2 >= 5, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NULL)
             WHERE user_id = :id'
        )->execute(['attempts' => $attempts, 'expired' => !empty($row['expired']) ? 1 : 0, 'attempts2' => $attempts, 'id' => $userId]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function mfaClearLoginFailures(int $userId): void
{
    getPanelDB()->prepare('DELETE FROM panel_user_mfa_login_attempts WHERE user_id = :id')->execute(['id' => $userId]);
}

function mfaGetUserConfig(int $userId): array
{
    $stmt = getPanelDB()->prepare('SELECT * FROM panel_user_mfa WHERE user_id = :id');
    $stmt->execute(['id' => $userId]);
    return $stmt->fetch() ?: [];
}

function mfaBase32Encode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($data) as $char) {
        $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function mfaBase32Decode(string $encoded): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $encoded = strtoupper(rtrim(str_replace(' ', '', $encoded), '='));
    $bits = '';
    foreach (str_split($encoded) as $char) {
        $value = strpos($alphabet, $char);
        if ($value === false) throw new InvalidArgumentException('Invalid Base32 secret.');
        $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $chunk) {
        if (strlen($chunk) === 8) $out .= chr(bindec($chunk));
    }
    return $out;
}

function mfaGenerateTotpSecret(): string
{
    return mfaBase32Encode(random_bytes(20));
}

function mfaTotpProvisioningUri(string $username, string $secret, string $issuer = 'HD Radius'): string
{
    $label = rawurlencode($issuer . ':' . $username);
    return 'otpauth://totp/' . $label . '?secret=' . rawurlencode($secret)
        . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
}

/** Return the matching time-step, or null when the code is invalid/replayed. */
function mfaMatchTotpStep(string $secret, string $code, ?int $lastAcceptedStep = null, ?int $now = null): ?int
{
    $code = preg_replace('/\\D+/', '', $code);
    if (!preg_match('/^\\d{6}$/', $code)) return null;
    $key = mfaBase32Decode($secret);
    $current = (int) floor(($now ?? time()) / 30);
    for ($step = $current - 1; $step <= $current + 1; $step++) {
        if ($step < 0 || ($lastAcceptedStep !== null && $step <= $lastAcceptedStep)) continue;
        $counter = pack('N2', ($step >> 32) & 0xffffffff, $step & 0xffffffff);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        $expected = str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT);
        if (hash_equals($expected, $code)) return $step;
    }
    return null;
}

function mfaVerifyAndConsumeTotp(int $userId, string $code): bool
{
    $db = getPanelDB();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('SELECT totp_secret_enc, totp_enabled, last_totp_step FROM panel_user_mfa WHERE user_id = :id FOR UPDATE');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['totp_enabled'] !== 1 || empty($row['totp_secret_enc'])) {
            $db->commit();
            return false;
        }
        $secret = mfaDecryptTotpSecret((string)$row['totp_secret_enc']);
        $last = $row['last_totp_step'] === null ? null : (int)$row['last_totp_step'];
        $step = mfaMatchTotpStep($secret, $code, $last);
        if ($step === null) {
            $db->commit();
            return false;
        }
        $update = $db->prepare('UPDATE panel_user_mfa SET last_totp_step = :step WHERE user_id = :id');
        $update->execute(['step' => $step, 'id' => $userId]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function mfaGenerateRecoveryCodes(int $userId): array
{
    $codes = [];
    for ($i = 0; $i < 10; $i++) {
        $code = '';
        for ($j = 0; $j < 16; $j++) $code .= (string) random_int(0, 9);
        $codes[] = $code;
    }

    $db = getPanelDB();
    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM panel_user_mfa_recovery WHERE user_id = :id')->execute(['id' => $userId]);
        $insert = $db->prepare('INSERT INTO panel_user_mfa_recovery (user_id, code_hash) VALUES (:id, :hash)');
        foreach ($codes as $code) {
            $insert->execute(['id' => $userId, 'hash' => hash('sha256', $code)]);
        }
        $db->commit();
        return $codes;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function mfaVerifyAndConsumeRecoveryCode(int $userId, string $input): bool
{
    $code = preg_replace('/[\\s-]+/', '', trim($input));
    if (!preg_match('/^\\d{16}$/', $code)) return false;
    $stmt = getPanelDB()->prepare(
        'UPDATE panel_user_mfa_recovery SET used_at = NOW()
         WHERE user_id = :id AND code_hash = :hash AND used_at IS NULL'
    );
    $stmt->execute(['id' => $userId, 'hash' => hash('sha256', $code)]);
    return $stmt->rowCount() === 1;
}

function mfaBeginTelegramLink(int $userId, string $chatId): array
{
    $chatId = trim($chatId);
    if (!preg_match('/^-?\\d{1,20}$/', $chatId)) {
        return ['ok' => false, 'error' => 'Chat ID معتبر نیست.'];
    }
    $cfg = telegramBotConfig();
    if ($cfg['token'] === '') return ['ok' => false, 'error' => 'توکن ربات تلگرام تنظیم نشده است.'];

    $db = getPanelDB();
    $db->beginTransaction();
    try {
        $db->prepare(
            'INSERT IGNORE INTO panel_user_mfa_telegram_challenges
             (user_id, chat_id, code_hash, expires_at, attempts, send_count, window_started_at)
             VALUES (:id, :chat, :hash, DATE_SUB(NOW(), INTERVAL 1 MINUTE), 0, 0, NOW())'
        )->execute(['id' => $userId, 'chat' => '0', 'hash' => hash('sha256', random_bytes(32))]);
        $stmt = $db->prepare(
            'SELECT send_count,
                    (window_started_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)) AS window_expired,
                    (sent_at IS NOT NULL AND sent_at > DATE_SUB(NOW(), INTERVAL 30 SECOND)) AS cooldown_active
             FROM panel_user_mfa_telegram_challenges WHERE user_id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        $windowExpired = (int)$row['window_expired'] === 1;
        $sendCount = $windowExpired ? 0 : (int)$row['send_count'];
        if (!$windowExpired && $sendCount >= 3) {
            $db->commit();
            return ['ok' => false, 'error' => 'حداکثر ۳ کد اتصال در ۱۵ دقیقه قابل ارسال است.'];
        }
        if (!$windowExpired && (int)$row['cooldown_active'] === 1) {
            $db->commit();
            return ['ok' => false, 'error' => 'برای ارسال مجدد کد اتصال، ۳۰ ثانیه صبر کنید.'];
        }
        $code = (string)random_int(100000, 999999);
        $db->prepare(
            'UPDATE panel_user_mfa_telegram_challenges
             SET chat_id = :chat, code_hash = :hash, expires_at = DATE_ADD(NOW(), INTERVAL 5 MINUTE),
                 attempts = 0, send_count = :count,
                 window_started_at = IF(:reset = 1, NOW(), window_started_at), sent_at = NOW()
             WHERE user_id = :id'
        )->execute([
            'chat' => $chatId, 'hash' => hash('sha256', $code),
            'count' => $sendCount + 1, 'reset' => $windowExpired ? 1 : 0, 'id' => $userId,
        ]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }

    $sent = telegramSendMessage(
        "کد اتصال حساب HD Radius: {$code}\nاین کد تا ۵ دقیقه معتبر است. اگر شما درخواست نداده‌اید، آن را نادیده بگیرید.",
        $cfg['token'],
        $chatId
    );
    if (!$sent['ok']) {
        $db->prepare('UPDATE panel_user_mfa_telegram_challenges SET expires_at = NOW() WHERE user_id = :id')
            ->execute(['id' => $userId]);
        return ['ok' => false, 'error' => $sent['error']];
    }
    return ['ok' => true];
}

function mfaConfirmTelegramLink(int $userId, string $code): bool
{
    $db = getPanelDB();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('SELECT chat_id, code_hash, (expires_at > NOW()) AS is_valid, attempts FROM panel_user_mfa_telegram_challenges WHERE user_id = :id FOR UPDATE');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['is_valid'] !== 1 || (int)$row['attempts'] >= 5) {
            $db->commit();
            return false;
        }
        if (!hash_equals((string)$row['code_hash'], hash('sha256', trim($code)))) {
            $db->prepare('UPDATE panel_user_mfa_telegram_challenges SET attempts = attempts + 1 WHERE user_id = :id')->execute(['id' => $userId]);
            $db->commit();
            return false;
        }
        $db->prepare(
            'INSERT INTO panel_user_mfa (user_id, telegram_chat_id, telegram_enabled, telegram_verified_at)
             VALUES (:id, :chat, 1, NOW())
             ON DUPLICATE KEY UPDATE telegram_chat_id = VALUES(telegram_chat_id),
                 telegram_enabled = 1, telegram_verified_at = NOW(), enrolled_at = COALESCE(enrolled_at, NOW())'
        )->execute(['id' => $userId, 'chat' => $row['chat_id']]);
        $db->prepare('DELETE FROM panel_user_mfa_telegram_challenges WHERE user_id = :id')->execute(['id' => $userId]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function mfaSendLoginTelegramCode(int $userId): array
{
    $cfg = mfaGetUserConfig($userId);
    $bot = telegramBotConfig();
    if (empty($cfg['telegram_enabled']) || empty($cfg['telegram_chat_id']) || $bot['token'] === '') {
        return ['ok' => false, 'error' => 'روش تلگرام برای این حساب فعال نیست.'];
    }

    $db = getPanelDB();
    $db->beginTransaction();
    try {
        $db->prepare(
            'INSERT IGNORE INTO panel_user_mfa_telegram_login_challenges
             (user_id, code_hash, expires_at, attempts, send_count, window_started_at)
             VALUES (:id, :hash, DATE_SUB(NOW(), INTERVAL 1 MINUTE), 0, 0, NOW())'
        )->execute(['id' => $userId, 'hash' => hash('sha256', random_bytes(32))]);
        $stmt = $db->prepare(
            'SELECT send_count,
                    (window_started_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)) AS window_expired,
                    (sent_at IS NOT NULL AND sent_at > DATE_SUB(NOW(), INTERVAL 30 SECOND)) AS cooldown_active
             FROM panel_user_mfa_telegram_login_challenges WHERE user_id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        $windowExpired = (int)$row['window_expired'] === 1;
        $sendCount = $windowExpired ? 0 : (int)$row['send_count'];
        if (!$windowExpired && $sendCount >= 3) {
            $db->commit();
            return ['ok' => false, 'error' => 'حداکثر ۳ کد در ۱۵ دقیقه قابل ارسال است.'];
        }
        if (!$windowExpired && (int)$row['cooldown_active'] === 1) {
            $db->commit();
            return ['ok' => false, 'error' => 'برای ارسال مجدد کد، ۳۰ ثانیه صبر کنید.'];
        }
        $code = (string)random_int(100000, 999999);
        $db->prepare(
            'UPDATE panel_user_mfa_telegram_login_challenges
             SET code_hash = :hash, expires_at = DATE_ADD(NOW(), INTERVAL 2 MINUTE),
                 attempts = 0, send_count = :count, window_started_at = IF(:reset = 1, NOW(), window_started_at),
                 sent_at = NOW()
             WHERE user_id = :id'
        )->execute([
            'hash' => hash('sha256', $code), 'count' => $sendCount + 1,
            'reset' => $windowExpired ? 1 : 0, 'id' => $userId,
        ]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }

    $sent = telegramSendMessage(
        "کد ورود HD Radius: {$code}\nاین کد تا ۲ دقیقه معتبر است و فقط یک بار قابل استفاده است.",
        $bot['token'],
        (string)$cfg['telegram_chat_id']
    );
    if (!$sent['ok']) {
        $db->prepare('UPDATE panel_user_mfa_telegram_login_challenges SET expires_at = NOW() WHERE user_id = :id')
            ->execute(['id' => $userId]);
        return ['ok' => false, 'error' => $sent['error']];
    }
    return ['ok' => true];
}

function mfaVerifyLoginTelegramCode(int $userId, string $code): bool
{
    $db = getPanelDB();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            'SELECT code_hash, (expires_at > NOW()) AS is_valid, attempts
             FROM panel_user_mfa_telegram_login_challenges WHERE user_id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['is_valid'] !== 1 || (int)$row['attempts'] >= 5) {
            $db->commit();
            return false;
        }
        if (!hash_equals((string)$row['code_hash'], hash('sha256', trim($code)))) {
            $db->prepare('UPDATE panel_user_mfa_telegram_login_challenges SET attempts = attempts + 1 WHERE user_id = :id')
                ->execute(['id' => $userId]);
            $db->commit();
            return false;
        }
        $db->prepare('DELETE FROM panel_user_mfa_telegram_login_challenges WHERE user_id = :id')
            ->execute(['id' => $userId]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}


function mfaHasPrimaryMethod(array $config): bool
{
    return (!empty($config['totp_enabled']) && !empty($config['totp_secret_enc']))
        || (!empty($config['telegram_enabled']) && !empty($config['telegram_chat_id']));
}

function mfaEnableTotpSecret(int $userId, string $secret, int $acceptedStep): void
{
    getPanelDB()->prepare(
        'INSERT INTO panel_user_mfa (user_id, totp_secret_enc, totp_enabled, last_totp_step, enrolled_at)
         VALUES (:id, :secret, 1, :step, NOW())
         ON DUPLICATE KEY UPDATE totp_secret_enc = VALUES(totp_secret_enc),
             totp_enabled = 1, last_totp_step = VALUES(last_totp_step),
             enrolled_at = COALESCE(enrolled_at, NOW())'
    )->execute([
        'id' => $userId,
        'secret' => mfaEncryptTotpSecret($secret),
        'step' => $acceptedStep,
    ]);
}

function mfaRecoveryCodesRemaining(int $userId): int
{
    $stmt = getPanelDB()->prepare('SELECT COUNT(*) FROM panel_user_mfa_recovery WHERE user_id = :id AND used_at IS NULL');
    $stmt->execute(['id' => $userId]);
    return (int)$stmt->fetchColumn();
}

function mfaVerifyAndConsumeLoginFactor(int $userId, string $method, string $code): bool
{
    if (!mfaLoginAttemptAllowed($userId)) return false;
    $valid = false;
    if ($method === 'totp') {
        $valid = mfaVerifyAndConsumeTotp($userId, $code);
    } elseif ($method === 'telegram') {
        $valid = mfaVerifyLoginTelegramCode($userId, $code);
    } elseif ($method === 'recovery') {
        $valid = mfaVerifyAndConsumeRecoveryCode($userId, $code);
    }
    if ($valid) {
        mfaClearLoginFailures($userId);
        return true;
    }
    mfaRecordLoginFailure($userId);
    return false;
}
