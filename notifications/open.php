<?php
/**
 * Open a notification: mark it as read, then go to the page it is about.
 * Used when a notification is clicked in the bell dropdown or on the
 * Notifications page.
 *
 * POST + CSRF token, because it changes data (is_read).
 * mark_notification_read() only finds the notification if it belongs to the
 * logged-in user, so another user's notification id does nothing.
 */

require_once __DIR__ . '/../includes/login_check.php';

if (!is_post_request()) {
    redirect('notifications/index.php');
}

verify_csrf();

$notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$notification   = $notificationId ? mark_notification_read($pdo, $notificationId, (int) $currentUser['id']) : null;

if ($notification === null) {
    set_flash('error', 'That notification could not be found.');
    redirect('notifications/index.php');
}

// notification_link() only returns TaskBoard pages (never another website),
// and nothing if the related task has been deleted.
$link = notification_link($notification);
if ($link === null) {
    set_flash('error', 'The task this notification was about no longer exists.');
    redirect('notifications/index.php');
}
redirect($link);
