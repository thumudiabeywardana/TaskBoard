<?php
/**
 * Navigation sidebar (Figma: dark navy sidebar on every logged-in page).
 * Included by header.php. Uses $activePage to highlight the current page.
 *
 * Students and admins see DIFFERENT menus. Hiding links is only for
 * convenience: every admin page also checks the role on the server
 * (includes/admin_check.php).
 */

$isAdminUser = is_admin($currentUser);

// One entry per menu item: key => [label, icon, link]
if ($isAdminUser) {
    $navigationItems = [
        'admin_dashboard' => ['Dashboard',     'grid',   'admin/dashboard.php'],
        'admin_tasks'     => ['Manage Tasks',  'list',   'admin/manage_tasks.php'],
        'admin_users'     => ['Manage Users',  'users',  'admin/manage_users.php'],
        'admin_reports'   => ['Reports',       'chart',  'admin/reports.php'],
        'notifications'   => ['Notifications', 'bell',   'notifications/index.php'],
        'profile'         => ['Profile',       'user',   'profile/index.php'],
    ];
} else {
    $navigationItems = [
        'home'            => ['Home',            'home',      'dashboard.php'],
        'browse'          => ['Browse Tasks',    'search',    'tasks/browse.php'],
        'create'          => ['Post a Task',     'plus-box',  'tasks/create.php'],
        'my_applications' => ['My Applications', 'clipboard', 'applications/my_applications.php'],
        'my_tasks'        => ['My Tasks',        'copy',      'tasks/my_tasks.php'],
        'notifications'   => ['Notifications',   'bell',      'notifications/index.php'],
        'profile'         => ['Profile',         'user',      'profile/index.php'],
    ];
}
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-top">
        <a href="<?= e(url(home_page_for($currentUser['role']))) ?>" class="brand sidebar-brand">
            <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="" class="brand-logo" width="52" height="52">
            <div>
                <div class="brand-name">Task<span>Board</span></div>
                <div class="brand-subtitle">Faculty of Computing</div>
            </div>
        </a>
        <button type="button" class="sidebar-close-btn" data-sidebar-close aria-label="Close menu">
            <?= icon('x', 22) ?>
        </button>
    </div>

    <p class="sidebar-label"><?= $isAdminUser ? icon('shield', 14) . ' Administration' : 'Menu' ?></p>

    <nav class="sidebar-nav" aria-label="Main navigation">
        <?php foreach ($navigationItems as $key => [$label, $iconName, $link]): ?>
            <a href="<?= e(url($link)) ?>"
               class="nav-link <?= $activePage === $key ? 'is-active' : '' ?>"
               <?= $activePage === $key ? 'aria-current="page"' : '' ?>>
                <?= icon($iconName, 20) ?>
                <span><?= e($label) ?></span>
                <?php if ($key === 'notifications' && $unreadNotificationCount > 0): ?>
                    <span class="nav-count"><?= $unreadNotificationCount > 99 ? '99+' : (int) $unreadNotificationCount ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- Logout is a POST form (with a CSRF token), styled like a menu link -->
    <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="sidebar-logout">
        <?= csrf_field() ?>
        <button type="submit" class="nav-link">
            <?= icon('logout', 20) ?>
            <span>Log out</span>
        </button>
    </form>
</aside>

<!-- Dark overlay behind the sidebar on small screens; clicking it closes the menu -->
<div class="sidebar-overlay" data-sidebar-close></div>
