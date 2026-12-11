<?php
/**
 * Mark ALL of the logged-in user's notifications as read
 * (bell dropdown and Notifications page). POST + CSRF.
 * The WHERE clause only matches the user's own notifications.
 */

require_once __DIR__ . '/../includes/login_check.php';

if (!is_post_request()) {
    redirect('notifications/index.php');
}

verify_csrf();

$stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :user_id AND is_read = 0');
$stmt->execute(['user_id' => $currentUser['id']]);

set_flash('success', $stmt->rowCount() > 0
    ? plural($stmt->rowCount(), 'notification', 'notifications') . ' marked as read.'
    : 'You have no unread notifications.');
redirect('notifications/index.php');
