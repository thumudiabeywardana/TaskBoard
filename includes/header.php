<?php
/**
 * Shared top part of every logged-in page:
 * <head>, sidebar, top bar (search + notification bell + user menu) and the
 * start of the main area.
 *
 * Before including, the page sets:
 *   $pageTitle   - text for the browser tab
 *   $activePage  - which sidebar link to highlight (see sidebar.php for the keys)
 * and has already included a check file (which provides $currentUser).
 *
 * The page's own content goes between header.php and footer.php.
 */

// Keep whatever the user searched for in the top search box.
$searchQuery = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';

// Admins search ALL tasks on Manage Tasks; students search on Browse Tasks.
$isAdminUser  = is_admin($currentUser);
$searchAction = $isAdminUser ? 'admin/manage_tasks.php' : 'tasks/browse.php';

// Notification bell: unread count + the newest few, read from MySQL on every page load.
$unreadNotificationCount = count_unread_notifications($pdo, (int) $currentUser['id']);
$bellNotifications       = recent_notifications($pdo, (int) $currentUser['id'], 6);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
</head>
<body>
<div class="app">

    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="app-main">
        <header class="topbar">
            <!-- Opens the sidebar on small screens -->
            <button type="button" class="topbar-menu-btn" data-sidebar-open aria-label="Open menu">
                <?= icon('menu', 22) ?>
            </button>

            <!-- Search goes to the task list page, which does the actual searching -->
            <form class="topbar-search" method="get" action="<?= e(url($searchAction)) ?>" role="search">
                <?= icon('search') ?>
                <label for="topbar-search-input" class="visually-hidden">Search tasks</label>
                <input type="search" id="topbar-search-input" name="q"
                       placeholder="<?= $isAdminUser ? 'Search all tasks, owners or categories...' : 'Search for tasks, projects or categories...' ?>"
                       value="<?= e($searchQuery) ?>" maxlength="100">
                <?php if ($activePage === 'browse' || $activePage === 'admin_tasks'): ?>
                    <!-- Keep the chosen filters when searching -->
                    <?php foreach (['event', 'category', 'status', 'sort'] as $filterName): ?>
                        <?php if (is_string($_GET[$filterName] ?? null) && $_GET[$filterName] !== ''): ?>
                            <input type="hidden" name="<?= $filterName ?>" value="<?= e($_GET[$filterName]) ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </form>

            <div class="topbar-right">
                <?php if ($isAdminUser): ?>
                    <span class="role-pill"><?= icon('shield', 14) ?> Admin</span>
                <?php endif; ?>

                <!-- Notification bell (a <details> element: opens and closes without JavaScript) -->
                <details class="dropdown notif-menu">
                    <summary class="icon-button" aria-label="Notifications<?= $unreadNotificationCount > 0 ? ' (' . $unreadNotificationCount . ' unread)' : '' ?>">
                        <?= icon('bell', 22) ?>
                        <?php if ($unreadNotificationCount > 0): ?>
                            <span class="notif-badge"><?= $unreadNotificationCount > 99 ? '99+' : (int) $unreadNotificationCount ?></span>
                        <?php endif; ?>
                    </summary>
                    <div class="dropdown-panel notif-panel">
                        <div class="notif-panel-head">
                            <strong>Notifications</strong>
                            <?php if ($unreadNotificationCount > 0): ?>
                                <form method="post" action="<?= e(url('notifications/mark_all_read.php')) ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="link-button">Mark all as read</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <?php if (empty($bellNotifications)): ?>
                            <p class="notif-empty"><?= icon('bell', 20) ?> You have no notifications yet.</p>
                        <?php else: ?>
                            <ul class="notif-list">
                                <?php foreach ($bellNotifications as $notification): ?>
                                    <li>
                                        <!-- Clicking marks it as read, then opens the related page (POST + CSRF) -->
                                        <form method="post" action="<?= e(url('notifications/open.php')) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                                            <button type="submit" class="notif-item <?= $notification['is_read'] ? '' : 'is-unread' ?>">
                                                <span class="notif-icon notif-icon-<?= e($notification['type']) ?>"><?= icon(notification_icon($notification['type']), 16) ?></span>
                                                <span class="notif-text">
                                                    <strong><?= e($notification['title']) ?></strong>
                                                    <span><?= e(excerpt($notification['message'], 90)) ?></span>
                                                    <small><?= e(time_ago($notification['created_at'])) ?></small>
                                                </span>
                                                <?php if (!$notification['is_read']): ?><span class="unread-dot" aria-label="Unread"></span><?php endif; ?>
                                            </button>
                                        </form>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <a href="<?= e(url('notifications/index.php')) ?>" class="notif-panel-foot">View all notifications <?= icon('arrow-right', 14) ?></a>
                    </div>
                </details>

                <!-- User menu -->
                <details class="dropdown user-menu">
                    <summary aria-label="Account menu">
                        <span class="avatar"><?= e(initials($currentUser['full_name'])) ?></span>
                        <span class="user-menu-name">
                            <strong><?= e($currentUser['full_name']) ?></strong>
                            <small><?= $isAdminUser ? 'Administrator' : 'Student' ?></small>
                        </span>
                        <?= icon('chevron-down', 16) ?>
                    </summary>
                    <div class="dropdown-panel user-menu-panel">
                        <div class="user-menu-info">
                            <strong><?= e($currentUser['full_name']) ?></strong>
                            <span><?= e($currentUser['email']) ?></span>
                        </div>
                        <a href="<?= e(url('profile/index.php')) ?>" class="user-menu-item"><?= icon('user') ?> Profile</a>
                        <a href="<?= e(url('notifications/index.php')) ?>" class="user-menu-item"><?= icon('bell') ?> Notifications</a>
                        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="user-menu-item"><?= icon('logout') ?> Log out</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>

        <main class="content" id="main-content">
            <?php display_flash(); ?>
