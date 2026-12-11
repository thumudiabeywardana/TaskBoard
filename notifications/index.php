<?php
/**
 * Notifications page (students AND admins).
 *
 * Lists the logged-in user's OWN notifications. The query always contains
 * "WHERE user_id = <logged-in user>", so nobody can see another person's.
 * ?filter=unread or ?filter=read narrows the list.
 */

require_once __DIR__ . '/../includes/login_check.php';

$userId = (int) $currentUser['id'];
$filter = in_array($_GET['filter'] ?? '', ['unread', 'read'], true) ? $_GET['filter'] : 'all';

$sql = 'SELECT id, title, message, type, related_task_id, link, is_read, created_at
          FROM notifications
         WHERE user_id = :user_id';
if ($filter === 'unread') {
    $sql .= ' AND is_read = 0';
} elseif ($filter === 'read') {
    $sql .= ' AND is_read = 1';
}
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 100';

$stmt = $pdo->prepare($sql);
$stmt->execute(['user_id' => $userId]);
$notifications = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COUNT(*) AS all_count, SUM(is_read = 0) AS unread_count FROM notifications WHERE user_id = :user_id');
$stmt->execute(['user_id' => $userId]);
$counts = $stmt->fetch();
$allCount    = (int) $counts['all_count'];
$unreadCount = (int) $counts['unread_count'];

$tabs = [
    'all'    => ['All',    $allCount],
    'unread' => ['Unread', $unreadCount],
    'read'   => ['Read',   $allCount - $unreadCount],
];

$pageTitle  = 'Notifications';
$activePage = 'notifications';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Notifications</h1>
        <p class="page-subtitle">Updates about your tasks and applications<?= is_admin($currentUser) ? ', and new task postings to monitor' : '' ?>.</p>
    </div>
    <?php if ($unreadCount > 0): ?>
        <form method="post" action="<?= e(url('notifications/mark_all_read.php')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-secondary"><?= icon('check', 18) ?> Mark all as read</button>
        </form>
    <?php endif; ?>
</div>

<nav class="tabs" aria-label="Filter notifications">
    <?php foreach ($tabs as $value => [$label, $count]): ?>
        <a href="<?= e(url('notifications/index.php' . ($value === 'all' ? '' : '?filter=' . $value))) ?>"
           class="tab <?= $filter === $value ? 'is-active' : '' ?>" <?= $filter === $value ? 'aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="tab-count"><?= $count ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if (empty($notifications)): ?>
    <div class="empty-state">
        <?= icon('bell', 36) ?>
        <?php if ($filter === 'unread'): ?>
            <h3>You're all caught up</h3>
            <p>You have no unread notifications.</p>
        <?php elseif ($filter === 'read'): ?>
            <h3>No read notifications</h3>
            <p>Notifications you have opened or marked as read appear here.</p>
        <?php else: ?>
            <h3>No notifications yet</h3>
            <p>You'll be notified here when someone applies for your tasks or when your applications are updated.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <ul class="notification-list">
        <?php foreach ($notifications as $notification): ?>
            <?php $link = notification_link($notification); ?>
            <li class="notification-row <?= $notification['is_read'] ? '' : 'is-unread' ?>">
                <span class="notif-icon notif-icon-<?= e($notification['type']) ?>"><?= icon(notification_icon($notification['type']), 18) ?></span>

                <div class="notification-body">
                    <div class="notification-top">
                        <strong class="notification-title"><?= e($notification['title']) ?></strong>
                        <?php if (!$notification['is_read']): ?><span class="badge badge-new">New</span><?php endif; ?>
                    </div>
                    <p class="notification-message"><?= e($notification['message']) ?></p>
                    <p class="notification-meta">
                        <span><?= e(NOTIFICATION_TYPES[$notification['type']] ?? 'Notification') ?></span>
                        <span class="dot">&middot;</span>
                        <time datetime="<?= e(date('c', strtotime($notification['created_at']))) ?>"
                              title="<?= e(date('j M Y, g:i a', strtotime($notification['created_at']))) ?>">
                            <?= e(time_ago($notification['created_at'])) ?>
                        </time>
                    </p>
                </div>

                <div class="notification-actions">
                    <?php if ($link !== null): ?>
                        <!-- Open = mark as read, then go to the related page -->
                        <form method="post" action="<?= e(url('notifications/open.php')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-primary">View <?= icon('arrow-right', 14) ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if (!$notification['is_read']): ?>
                        <form method="post" action="<?= e(url('notifications/mark_read.php')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                            <input type="hidden" name="filter" value="<?= e($filter) ?>">
                            <button type="submit" class="btn btn-sm btn-secondary"><?= icon('check', 14) ?> Mark as read</button>
                        </form>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if (count($notifications) === 100): ?>
        <p class="table-note">Showing your 100 most recent notifications.</p>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
