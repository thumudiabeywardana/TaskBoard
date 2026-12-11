<?php
/**
 * Mark ONE notification as read (button on the Notifications page).
 * POST + CSRF. Only the owner's own notification can be changed.
 */

require_once __DIR__ . '/../includes/login_check.php';

if (!is_post_request()) {
    redirect('notifications/index.php');
}

verify_csrf();

$notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if (!$notificationId || mark_notification_read($pdo, $notificationId, (int) $currentUser['id']) === null) {
    set_flash('error', 'That notification could not be found.');
}

// Go back to the same tab of the Notifications page (only known values).
$filter = in_array($_POST['filter'] ?? '', ['unread', 'read'], true) ? $_POST['filter'] : '';
redirect('notifications/index.php' . ($filter !== '' ? '?filter=' . $filter : ''));
