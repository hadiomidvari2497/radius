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
            if (preg_match('/password|passwd|token|secret|credential|community|connection.?string|private.?key|authorization|cookie|api.?key|bot.?token|snmp.?community/i', $name)) {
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
    $actorId = isset($event['actor_id']) ? (int) $event['actor_id'] : null;
    $username = isset($event['actor_username']) ? mb_substr((string) $event['actor_username'], 0, 50) : null;
    $role = isset($event['actor_role']) ? mb_substr((string) $event['actor_role'], 0, 30) : null;
    $action = mb_substr((string) ($event['action'] ?? 'unknown'), 0, 100);
    $targetType = isset($event['target_type']) ? mb_substr((string) $event['target_type'], 0, 80) : null;
    $targetId = isset($event['target_id']) ? mb_substr((string) $event['target_id'], 0, 100) : null;
    $result = in_array(($event['result'] ?? 'success'), ['success', 'failure', 'denied'], true) ? $event['result'] : 'success';
    $source = in_array(($event['source'] ?? 'panel'), ['panel', 'api', 'system', 'cron', 'telegram'], true) ? $event['source'] : 'panel';
    $details = isset($event['details']) ? json_encode(auditSanitizeValue($event['details']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
    $before = isset($event['before']) ? json_encode(auditSanitizeValue($event['before']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
    $after = isset($event['after']) ? json_encode(auditSanitizeValue($event['after']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
    $ip = mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $requestId = isset($_SERVER['AUDIT_REQUEST_ID']) ? (string) $_SERVER['AUDIT_REQUEST_ID'] : bin2hex(random_bytes(16));
    $createdAt = date('Y-m-d H:i:s');

    try {
        $pdo = getPanelDB();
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


/**
 * Recompute the complete hash chain without modifying data.
 *
 * @return array{valid: bool, checked: int, first_bad_id: int|null, reason: string|null, stored_head: string|null, computed_head: string, triggers_installed: bool}
 */
function verifyAuditChain(?PDO $pdo = null, int $batchSize = 1000): array
{
    $pdo = $pdo ?? getPanelDB();
    $batchSize = max(100, min(5000, $batchSize));
    $previousHash = str_repeat('0', 64);
    $lastId = 0;
    $checked = 0;
    $firstBadId = null;
    $reason = null;

    while (true) {
        $stmt = $pdo->prepare(
            'SELECT id, actor_id, actor_username, actor_role, action, target_type, target_id,
                    result, source, details, before_data, after_data, ip_address, user_agent,
                    request_id, created_at, previous_hash, event_hash
             FROM audit_events WHERE id > :last_id ORDER BY id ASC LIMIT :batch_size'
        );
        $stmt->bindValue(':last_id', $lastId, PDO::PARAM_INT);
        $stmt->bindValue(':batch_size', $batchSize, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) {
            break;
        }

        foreach ($rows as $row) {
            $lastId = (int) $row['id'];
            $checked++;
            if (!hash_equals($previousHash, (string) $row['previous_hash'])) {
                $firstBadId = $lastId;
                $reason = 'previous_hash_mismatch';
                break 2;
            }

            $payload = [
                'actor_id' => $row['actor_id'] === null ? null : (int) $row['actor_id'],
                'actor_username' => $row['actor_username'] === null ? null : (string) $row['actor_username'],
                'actor_role' => $row['actor_role'] === null ? null : (string) $row['actor_role'],
                'action' => (string) $row['action'],
                'target_type' => $row['target_type'] === null ? null : (string) $row['target_type'],
                'target_id' => $row['target_id'] === null ? null : (string) $row['target_id'],
                'result' => (string) $row['result'],
                'source' => (string) $row['source'],
                'details' => $row['details'] === null ? null : (string) $row['details'],
                'before_data' => $row['before_data'] === null ? null : (string) $row['before_data'],
                'after_data' => $row['after_data'] === null ? null : (string) $row['after_data'],
                'ip_address' => $row['ip_address'] === null ? null : (string) $row['ip_address'],
                'user_agent' => $row['user_agent'] === null ? null : (string) $row['user_agent'],
                'request_id' => $row['request_id'] === null ? null : (string) $row['request_id'],
                'created_at' => (string) $row['created_at'],
            ];
            $canonical = json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );
            if (!is_string($canonical)) {
                $firstBadId = $lastId;
                $reason = 'canonical_payload_encoding_failed';
                break 2;
            }
            $computedHash = hash('sha256', $previousHash . "\n" . $canonical);
            if (!hash_equals($computedHash, (string) $row['event_hash'])) {
                $firstBadId = $lastId;
                $reason = 'event_hash_mismatch';
                break 2;
            }
            $previousHash = $computedHash;
        }
    }

    $storedHead = $pdo->query('SELECT last_hash FROM audit_chain_state WHERE id = 1')->fetchColumn();
    if ($reason === null && (!is_string($storedHead) || !hash_equals($previousHash, $storedHead))) {
        $reason = 'chain_head_mismatch';
    }

    $triggerStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TRIGGERS
         WHERE TRIGGER_SCHEMA = DATABASE()
           AND EVENT_OBJECT_TABLE = 'audit_events'
           AND TRIGGER_NAME IN ('audit_events_no_update', 'audit_events_no_delete')"
    );
    $triggerStmt->execute();
    $triggersInstalled = (int) $triggerStmt->fetchColumn() === 2;

    if ($reason === null && !$triggersInstalled) {
        $reason = 'append_only_triggers_missing';
    }

    return [
        'valid' => $reason === null,
        'checked' => $checked,
        'first_bad_id' => $firstBadId,
        'reason' => $reason,
        'stored_head' => is_string($storedHead) ? $storedHead : null,
        'computed_head' => $previousHash,
        'triggers_installed' => $triggersInstalled,
    ];
}
