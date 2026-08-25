<?php
/**
 * includes/notification_helper.php
 * مدیریت اعلان‌ها (Notifications)
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/settings_helper.php';

function createNotification(?int $accountId, ?int $ownerId, string $type, string $title, string $message): void
{
    getPanelDB()->prepare(
        'INSERT INTO notifications (account_id, owner_id, type, title, message)
         VALUES (:aid, :oid, :type, :title, :msg)'
    )->execute([
        'aid' => $accountId, 'oid' => $ownerId, 'type' => $type,
        'title' => $title, 'msg' => $message
    ]);
}

function getNotifications(int $limit = 50, bool $unreadOnly = false): array
{
    $where = 'n.owner_id = :uid';
    if ($unreadOnly) $where .= ' AND n.is_read = 0';
    $stmt = getPanelDB()->prepare(
        "SELECT n.*, a.username AS account_username
         FROM notifications n LEFT JOIN accounts a ON a.id = n.account_id
         WHERE {$where} ORDER BY n.created_at DESC LIMIT " . (int)$limit
    );
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    return $stmt->fetchAll();
}

function countUnreadNotifications(): int
{
    $stmt = getPanelDB()->prepare(
        'SELECT COUNT(*) FROM notifications WHERE owner_id = :uid AND is_read = 0'
    );
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    return (int) $stmt->fetchColumn();
}

function markNotificationRead(int $id): void
{
    getPanelDB()->prepare(
        'UPDATE notifications SET is_read = 1 WHERE id = :id AND owner_id = :uid'
    )->execute(['id' => $id, 'uid' => $_SESSION['user_id']]);
}

function markAllNotificationsRead(): void
{
    getPanelDB()->prepare(
        'UPDATE notifications SET is_read = 1 WHERE owner_id = :uid AND is_read = 0'
    )->execute(['uid' => $_SESSION['user_id']]);
}

function checkAndCreateWarnings(): void
{
    $db = getPanelDB();
    $threshold = (int) (getSetting('warn_usage_threshold_percent') ?: 85);

    $accounts = $db->query(
        'SELECT a.*, p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb,
                pu.id AS oid
         FROM accounts a
         LEFT JOIN plans p ON p.id = a.plan_id
         JOIN panel_users pu ON pu.id = a.owner_id
         WHERE a.status = "active" AND a.plan_id IS NOT NULL'
    )->fetchAll();

    foreach ($accounts as $acc) {
        $used = (float)$acc['used_upload_mb'] + (float)$acc['used_download_mb'];
        $limit = $acc['total_limit_mb'] ?? (
            ($acc['upload_limit_mb'] !== null && $acc['download_limit_mb'] !== null)
                ? ((float)$acc['upload_limit_mb'] + (float)$acc['download_limit_mb']) : null
        );
        if ($limit && $limit > 0) {
            $pct = ($used / $limit) * 100;
            if ($pct >= $threshold) {
                $msg = sprintf(__('usage_warning_msg'),
                    $acc['username'], $pct, formatMB($limit));
                createNotification((int)$acc['id'], (int)$acc['oid'], 'usage_warning',
                    __('usage_warning'), $msg);
            }
        }

        if ($acc['plan_expires_at']) {
            $daysLeft = floor((strtotime($acc['plan_expires_at']) - time()) / 86400);
            if ($daysLeft <= 3 && $daysLeft >= 0) {
                $msg = sprintf(__('expiry_warning_msg'),
                    $acc['username'], $daysLeft, formatDate($acc['plan_expires_at']));
                createNotification((int)$acc['id'], (int)$acc['oid'], 'expiry_warning',
                    __('expiry_warning'), $msg);
            }
        }
    }
}
