<?php
/**
 * In-app notifications: every notification is a row in the `notifications`
 * table (see database/migrations/001_admin_notifications.sql).
 *
 * HOW A NOTIFICATION IS CREATED
 *   The existing business code (apply, accept/reject, mark as Done, admin
 *   removal...) calls create_notification() right after its own database
 *   change succeeds, inside the SAME transaction. So either the action AND
 *   its notification are both saved, or neither is.
 *
 * HOW IT IS SHOWN
 *   header.php calls count_unread_notifications() and recent_notifications()
 *   on every page load for the bell; notifications/index.php lists them all.
 *   Every query includes "WHERE user_id = <logged-in user>", so a user can
 *   only ever read or change their OWN notifications.
 */

// The notification types used by TaskBoard (stored in notifications.type).
const NOTIFICATION_TYPES = [
    'application_received' => 'New application',     // to the task owner
    'application_accepted' => 'Application accepted', // to the applicant (also means: assigned)
    'application_rejected' => 'Application rejected', // to the applicant
    'task_completed'       => 'Task completed',       // to the assigned student
    'task_removed'         => 'Task removed',         // to the task owner, from an admin
    'task_posted'          => 'New task posted',      // to every admin, for monitoring
];

/**
 * Save one notification for one user.
 *
 * $link must be a page inside TaskBoard, e.g. 'tasks/details.php?id=5'.
 *
 * INSERT ... SELECT only inserts the row if the recipient account really
 * exists, so a notification is never created for a deleted or invalid user.
 * Returns true if the notification was saved.
 */
function create_notification(
    PDO $pdo,
    int $recipientId,
    string $type,
    string $title,
    string $message,
    ?int $relatedTaskId = null,
    ?int $relatedApplicationId = null,
    ?string $link = null
): bool {
    if (!array_key_exists($type, NOTIFICATION_TYPES)) {
        throw new InvalidArgumentException('Unknown notification type: ' . $type);
    }
    if ($link !== null && !is_safe_internal_link($link)) {
        throw new InvalidArgumentException('Notification links must be TaskBoard pages.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, title, message, type, related_task_id, related_application_id, link)
         SELECT id, :title, :message, :type, :task_id, :application_id, :link
           FROM users
          WHERE id = :recipient_id'
    );
    $stmt->execute([
        'title'          => mb_substr($title, 0, 150),
        'message'        => $message,
        'type'           => $type,
        'task_id'        => $relatedTaskId,
        'application_id' => $relatedApplicationId,
        'link'           => $link,
        'recipient_id'   => $recipientId,
    ]);
    return $stmt->rowCount() === 1;
}

/**
 * Send the same notification to every admin (used for "new task posted").
 */
function notify_admins(PDO $pdo, string $type, string $title, string $message, ?int $relatedTaskId = null, ?string $link = null): void
{
    $adminIds = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($adminIds as $adminId) {
        create_notification($pdo, (int) $adminId, $type, $title, $message, $relatedTaskId, null, $link);
    }
}

/**
 * A link is accepted only if it is a TaskBoard page such as
 * 'applications/review.php?task_id=12': letters, folders, ".php" and simple
 * "name=number" parameters. This blocks links to other websites
 * (e.g. "https://evil.example" or "//evil.example").
 */
function is_safe_internal_link(string $link): bool
{
    return (bool) preg_match('#^[a-z_]+(/[a-z_]+)*\.php(\?[a-z_]+=\d+(&[a-z_]+=\d+)*)?$#', $link);
}

/**
 * The page a notification should open, or null if it has no (valid) target.
 *
 * Task-related notifications only keep their link while the task still
 * exists: if the owner deleted the task, the database set related_task_id
 * to NULL, and we do not show a link to a page that is gone.
 */
function notification_link(array $notification): ?string
{
    $link = $notification['link'] ?? null;
    if ($link === null || !is_safe_internal_link($link)) {
        return null;
    }
    // Every link that points at a task (?id=.. or ?task_id=..) was saved together
    // with related_task_id. If that is now NULL, the task was deleted.
    $pointsAtATask = str_contains($link, 'id=');
    if ($pointsAtATask && $notification['related_task_id'] === null) {
        return null;
    }
    return $link;
}

/**
 * Number of unread notifications for the bell badge.
 */
function count_unread_notifications(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0');
    $stmt->execute(['user_id' => $userId]);
    return (int) $stmt->fetchColumn();
}

/**
 * The newest notifications of one user (for the bell dropdown).
 */
function recent_notifications(PDO $pdo, int $userId, int $limit = 6): array
{
    $stmt = $pdo->prepare(
        'SELECT id, title, message, type, related_task_id, link, is_read, created_at
           FROM notifications
          WHERE user_id = :user_id
          ORDER BY created_at DESC, id DESC
          LIMIT ' . (int) $limit
    );
    $stmt->execute(['user_id' => $userId]);
    return $stmt->fetchAll();
}

/**
 * Mark ONE notification as read. The WHERE clause includes the owner, so a
 * user can never change somebody else's notification (0 rows are updated).
 * Returns the notification row (or null if it is not this user's).
 */
function mark_notification_read(PDO $pdo, int $notificationId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, type, related_task_id, link FROM notifications WHERE id = :id AND user_id = :user_id'
    );
    $stmt->execute(['id' => $notificationId, 'user_id' => $userId]);
    $notification = $stmt->fetch();
    if ($notification === false) {
        return null;
    }

    $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $notificationId, 'user_id' => $userId]);
    return $notification;
}

/**
 * "3 minutes ago", "2 hours ago", "Yesterday", or a date for older ones.
 */
function time_ago(string $timestamp): string
{
    $seconds = time() - strtotime($timestamp);
    if ($seconds < 60) {
        return 'Just now';
    }
    if ($seconds < 3600) {
        return plural(intdiv($seconds, 60), 'minute', 'minutes') . ' ago';
    }
    if ($seconds < 86400) {
        return plural(intdiv($seconds, 3600), 'hour', 'hours') . ' ago';
    }
    if ($seconds < 2 * 86400) {
        return 'Yesterday';
    }
    return format_date($timestamp);
}

/**
 * Icon name for each notification type (icons.php).
 */
function notification_icon(string $type): string
{
    return [
        'application_received' => 'inbox',
        'application_accepted' => 'check',
        'application_rejected' => 'x',
        'task_completed'       => 'check',
        'task_removed'         => 'shield',
        'task_posted'          => 'plus-box',
    ][$type] ?? 'bell';
}
