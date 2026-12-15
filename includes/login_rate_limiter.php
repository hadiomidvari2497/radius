<?php
/**
 * Persistent login throttling shared across sessions and application workers.
 *
 * Limits:
 * - 5 failed attempts per username/IP pair in a 15-minute window.
 * - 20 failed attempts per source IP in a 15-minute window.
 *
 * Bucket identifiers are one-way hashes. The table never stores raw usernames or IPs.
 */

const LOGIN_RATE_LIMIT_WINDOW_MINUTES = 15;
const LOGIN_RATE_LIMIT_IDENTITY_MAX = 5;
const LOGIN_RATE_LIMIT_IP_MAX = 20;

/**
 * Build privacy-preserving buckets for this login attempt.
 */
function loginRateLimitBuckets(string $ip, string $username): array
{
    $normalizedUsername = function_exists('mb_strtolower')
        ? mb_strtolower(trim($username), 'UTF-8')
        : strtolower(trim($username));

    return [
        [
            'type' => 'identity_ip',
            'key' => hash('sha256', "identity_ip\0" . $ip . "\0" . $normalizedUsername),
            'limit' => LOGIN_RATE_LIMIT_IDENTITY_MAX,
        ],
        [
            'type' => 'ip',
            'key' => hash('sha256', "ip\0" . $ip),
            'limit' => LOGIN_RATE_LIMIT_IP_MAX,
        ],
    ];
}

/**
 * Return true when either bucket is currently blocked.
 * Rows are created and locked in a stable order to keep concurrent requests safe.
 */
function loginRateLimitIsBlocked(string $ip, string $username): bool
{
    $db = getPanelDB();
    $buckets = loginRateLimitBuckets($ip, $username);

    $db->beginTransaction();
    try {
        // Keep the table bounded without requiring a separate cron job.
        $db->exec("DELETE FROM login_attempt_limits WHERE updated_at < DATE_SUB(NOW(), INTERVAL 2 DAY)");

        foreach ($buckets as $bucket) {
            $insert = $db->prepare(
                'INSERT IGNORE INTO login_attempt_limits
                    (bucket_type, bucket_key, attempts, window_started_at)
                 VALUES (:type, :key, 0, NOW())'
            );
            $insert->execute(['type' => $bucket['type'], 'key' => $bucket['key']]);
        }

        $select = $db->prepare(
            'SELECT bucket_type, bucket_key, attempts, blocked_until
             FROM login_attempt_limits
             WHERE (bucket_type = :type_one AND bucket_key = :key_one)
                OR (bucket_type = :type_two AND bucket_key = :key_two)
             ORDER BY bucket_type, bucket_key
             FOR UPDATE'
        );
        $select->execute([
            'type_one' => $buckets[0]['type'],
            'key_one' => $buckets[0]['key'],
            'type_two' => $buckets[1]['type'],
            'key_two' => $buckets[1]['key'],
        ]);
        $rows = $select->fetchAll();

        $blocked = false;
        foreach ($rows as $row) {
            if ($row['blocked_until'] !== null && strtotime($row['blocked_until']) > time()) {
                $blocked = true;
            }
        }

        // Expired windows are reset while the rows are locked.
        if (!$blocked) {
            $reset = $db->prepare(
                'UPDATE login_attempt_limits
                 SET attempts = 0, window_started_at = NOW(), blocked_until = NULL
                 WHERE bucket_type = :type AND bucket_key = :key
                   AND window_started_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
            );
            foreach ($buckets as $bucket) {
                $reset->execute(['type' => $bucket['type'], 'key' => $bucket['key']]);
            }
        }

        $db->commit();
        return $blocked;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Record a failed credential check and apply the relevant threshold.
 */
function loginRateLimitRecordFailure(string $ip, string $username): void
{
    $db = getPanelDB();
    $buckets = loginRateLimitBuckets($ip, $username);

    $db->beginTransaction();
    try {
        foreach ($buckets as $bucket) {
            $insert = $db->prepare(
                'INSERT IGNORE INTO login_attempt_limits
                    (bucket_type, bucket_key, attempts, window_started_at)
                 VALUES (:type, :key, 0, NOW())'
            );
            $insert->execute(['type' => $bucket['type'], 'key' => $bucket['key']]);
        }

        // Lock in deterministic order to avoid deadlocks between concurrent attempts.
        $select = $db->prepare(
            'SELECT bucket_type, bucket_key, attempts, window_started_at
             FROM login_attempt_limits
             WHERE (bucket_type = :type_one AND bucket_key = :key_one)
                OR (bucket_type = :type_two AND bucket_key = :key_two)
             ORDER BY bucket_type, bucket_key
             FOR UPDATE'
        );
        $select->execute([
            'type_one' => $buckets[0]['type'],
            'key_one' => $buckets[0]['key'],
            'type_two' => $buckets[1]['type'],
            'key_two' => $buckets[1]['key'],
        ]);
        $rows = $select->fetchAll();
        $byType = [];
        foreach ($rows as $row) {
            $byType[$row['bucket_type']] = $row;
        }

        $update = $db->prepare(
            'UPDATE login_attempt_limits
             SET attempts = attempts + 1,
                 blocked_until = CASE
                     WHEN attempts + 1 >= :threshold THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                     ELSE blocked_until
                 END
             WHERE bucket_type = :type AND bucket_key = :key'
        );

        foreach ($buckets as $bucket) {
            $row = $byType[$bucket['type']] ?? null;
            if ($row && strtotime($row['window_started_at']) <= time() - (LOGIN_RATE_LIMIT_WINDOW_MINUTES * 60)) {
                $reset = $db->prepare(
                    'UPDATE login_attempt_limits
                     SET attempts = 0, window_started_at = NOW(), blocked_until = NULL
                     WHERE bucket_type = :type AND bucket_key = :key'
                );
                $reset->execute(['type' => $bucket['type'], 'key' => $bucket['key']]);
            }
            $update->execute([
                'threshold' => $bucket['limit'],
                'type' => $bucket['type'],
                'key' => $bucket['key'],
            ]);
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Clear the username/IP bucket after successful authentication.
 * The broader IP bucket is intentionally retained.
 */
function loginRateLimitClearIdentity(string $ip, string $username): void
{
    $bucket = loginRateLimitBuckets($ip, $username)[0];
    $stmt = getPanelDB()->prepare(
        'DELETE FROM login_attempt_limits WHERE bucket_type = :type AND bucket_key = :key'
    );
    $stmt->execute(['type' => $bucket['type'], 'key' => $bucket['key']]);
}
