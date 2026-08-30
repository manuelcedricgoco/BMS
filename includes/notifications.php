<?php
declare(strict_types=1);

/**
 * Notification system.
 *
 * A notification is either:
 *  - personal (user_id set): meant for exactly one account, e.g.
 *    "your certificate request was approved". Read state lives directly
 *    on the row (`is_read`).
 *  - broadcast (user_id NULL, min_level set): visible to every user whose
 *    role level is numerically <= min_level (lower level = higher
 *    privilege, same convention as includes/permissions.php), e.g. "a new
 *    blotter case was filed" for level<=4 (Barangay Staff and up). Read
 *    state per-user lives in `notification_reads`.
 *
 * Call notify() at the point an event actually happens in the app (see
 * modules/certificates/index.php, modules/blotter/index.php, register.php)
 * — never fabricate notifications from the UI layer.
 */

function notify(string $module, string $title, ?string $message = null, ?string $link = null, string $icon = 'fa-bell', ?int $userId = null, int $minLevel = 5): void
{
    try {
        db()->prepare(
            "INSERT INTO notifications (user_id, min_level, module, title, message, link, icon) VALUES (?,?,?,?,?,?,?)"
        )->execute([$userId, $minLevel, $module, $title, $message, $link, $icon]);
    } catch (Throwable $e) {
        error_log('notify() failed: ' . $e->getMessage());
    }
}

/** Convenience wrapper for a notification aimed at one specific user. */
function notifyUser(int $userId, string $module, string $title, ?string $message = null, ?string $link = null, string $icon = 'fa-bell'): void
{
    notify($module, $title, $message, $link, $icon, $userId, 5);
}

/** Convenience wrapper for a notification broadcast to everyone at $minLevel or stronger. */
function notifyRole(int $minLevel, string $module, string $title, ?string $message = null, ?string $link = null, string $icon = 'fa-bell'): void
{
    notify($module, $title, $message, $link, $icon, null, $minLevel);
}

/** Notifications visible to the given user, newest first, with a computed `is_read` flag. */
function getNotificationsForUser(int $userId, int $level, int $limit = 8): array
{
    $stmt = db()->prepare(
        "SELECT n.id, n.module, n.title, n.message, n.link, n.icon, n.created_at, n.user_id,
                CASE WHEN n.user_id IS NOT NULL THEN n.is_read ELSE (nr.notification_id IS NOT NULL) END AS is_read
         FROM notifications n
         LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = ?
         WHERE n.user_id = ? OR (n.user_id IS NULL AND ? <= n.min_level)
         ORDER BY n.created_at DESC
         LIMIT ?"
    );
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $userId, PDO::PARAM_INT);
    $stmt->bindValue(3, $level, PDO::PARAM_INT);
    $stmt->bindValue(4, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function unreadNotificationCount(int $userId, int $level): int
{
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM notifications n
         LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = ?
         WHERE (n.user_id = ? OR (n.user_id IS NULL AND ? <= n.min_level))
           AND (CASE WHEN n.user_id IS NOT NULL THEN n.is_read ELSE (nr.notification_id IS NOT NULL) END) = 0"
    );
    $stmt->execute([$userId, $userId, $level]);
    return (int)$stmt->fetchColumn();
}

/** Mark one notification read for this user. Returns true if it was (or already was) marked read. */
function markNotificationRead(int $notificationId, int $userId): bool
{
    $stmt = db()->prepare("SELECT id, user_id FROM notifications WHERE id = ? LIMIT 1");
    $stmt->execute([$notificationId]);
    $n = $stmt->fetch();
    if (!$n) return false;

    if ($n['user_id'] !== null) {
        if ((int)$n['user_id'] !== $userId) return false; // not this user's personal notification
        db()->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?")->execute([$notificationId]);
        return true;
    }

    db()->prepare("INSERT IGNORE INTO notification_reads (notification_id, user_id) VALUES (?, ?)")
        ->execute([$notificationId, $userId]);
    return true;
}

/** Mark every notification currently visible to this user as read. */
function markAllNotificationsRead(int $userId, int $level): void
{
    db()->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")->execute([$userId]);

    $stmt = db()->prepare(
        "SELECT id FROM notifications WHERE user_id IS NULL AND ? <= min_level
         AND id NOT IN (SELECT notification_id FROM notification_reads WHERE user_id = ?)"
    );
    $stmt->execute([$level, $userId]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) return;

    $insert = db()->prepare("INSERT IGNORE INTO notification_reads (notification_id, user_id) VALUES (?, ?)");
    foreach ($ids as $id) {
        $insert->execute([$id, $userId]);
    }
}

/** Human-friendly "5 minutes ago" style relative time for the notification list. */
function timeAgo(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('M j, Y', strtotime($datetime));
}
