<?php
/**
 * Append-only audit event writer with a serialized SHA-256 hash chain.
 * Never pass credentials, tokens, secrets, or raw authentication payloads.
 */
require_once __DIR__ . '/db.php';

function auditSanitizeValue($value, int $depth = 0)
{
    if ($depth > 6) {
        return '[depth-limited]';
    }
    if (is_array($value)) {
        $clean = [];
        foreach ($value as $key => $item) {
            $name = strtolower((string) $key);
            if (preg_match('/password|passwd|token|secret|credential|community|string|private.?key|authorization|cookie|api.?key/i', $name)) {
                $clean[$key] = '[REDACTED]';
            } else {
                $clean[$key] = auditSanitizeValue($item, $depth + 1);
            }
        }
        return $clean;
    }
    if (is_object($value)) {
        return '[object-omitted]';
    }
    if (is_string($value)) {
        $value = preg_replace('/(Bearer\s+)[A-Za-z0-9._~+\/-]+=*/i', '$1[REDACTED]', $value);
        $value = preg_replace('/((?:password|passwd|token|secret|api[_-]?key)\s*[=:]\s*)[^\s,;]+/i', '$1[REDACTED]', $value);
        return mb_substr($value, 0, 4000);
    }
    if (is_resource($value)) {
        return '[resource-omitted]';
    }
    return $value;
}

/**
 * @param array<string,mixed> $event
 */
function writeAuditEvent(array $event): void
{
    $pdo = getPanelDB();
    $actorId = isset($event['actor_id']) ? (int) $event['actor_id'] : null;
    $username = isset($event['actor_username']) ? mb_substr((string) $event['actor_username'], 0, 50) : null;
    $role = isset($event['actor_role']) ? mb_substr((string) $event['actor_role'], 0, 30) : null;
    $action = mb_substr((string) ($event['action'] ?? 'unknown'), 0, 100);
    $targetType = isset($event['target_type']) ? mb_substr((string) $event['target_type'], 0, 80) : null;
    $targetId = isset($event['target_id']) ? mb_substr((string) $event['target_id'], 0, 100) : null;
    $result = in_array(($event['result'] ?? 'success'), ['success', 'failure', 'denied'], true) ? $event['result'] : 'success';
    $source = in_array(($event['source'] ?? 'panel'), ['panel', 'api', 'system', 'cron'], true) ? $event['source'] : 'panel';
    $details = isset($event['details']) ? json_encode(auditSanitizeValue($event['details']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
    $before = isset($event['before']) ? json_encode(auditSanitizeValue($event['before']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
    $after = isset($event['after']) ? json_encode(auditSanitizeValue($event['after']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
    $ip = mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $requestId = isset($_SERVER['AUDIT_REQUEST_ID']) ? (string) $_SERVER['AUDIT_REQUEST_ID'] : bin2hex(random_bytes(16));
    $createdAt = date('Y-m-d H:i:s');

    try {
        $pdo->beginTransaction();
        $state = $pdo->query('SELECT last_hash FROM audit_chain_state WHERE id = 1 FOR UPDATE')->fetchColumn();
        if (!is_string($state) || strlen($state) !== 64) {
            throw new RuntimeException('Audit chain state is missing or invalid');
        }
        $payload = [
            'actor_id' => $actorId, 'actor_username' => $username, 'actor_role' => $role,
            'action' => $action, 'target_type' => $targetType, 'target_id' => $targetId,
            'result' => $result, 'source' => $source, 'details' => $details,
            'before_data' => $before, 'after_data' => $after, 'ip_address' => $ip,
            'user_agent' => $ua, 'request_id' => $requestId, 'created_at' => $createdAt,
        ];
        $canonical = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $hash = hash('sha256', $state . "\n" . $canonical);
        $stmt = $pdo->prepare(
            'INSERT INTO audit_events
             (actor_id, actor_username, actor_role, action, target_type, target_id, result, source, details,
              before_data, after_data, ip_address, user_agent, request_id, created_at, previous_hash, event_hash)
             VALUES (:actor_id,:username,:role,:action,:target_type,:target_id,:result,:source,:details,
              :before_data,:after_data,:ip,:ua,:request_id,:created_at,:previous_hash,:event_hash)'
        );
        $stmt->execute([
            'actor_id' => $actorId, 'username' => $username, 'role' => $role,
            'action' => $action, 'target_type' => $targetType, 'target_id' => $targetId,
            'result' => $result, 'source' => $source, 'details' => $details,
            'before_data' => $before, 'after_data' => $after, 'ip' => $ip,
            'ua' => $ua, 'request_id' => $requestId, 'created_at' => $createdAt,
            'previous_hash' => $state, 'event_hash' => $hash,
        ]);
        $update = $pdo->prepare('UPDATE audit_chain_state SET last_hash = :hash WHERE id = 1');
        $update->execute(['hash' => $hash]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Audit event write failed: ' . $e->getMessage());
    }
}
