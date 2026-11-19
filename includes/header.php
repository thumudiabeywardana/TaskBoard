<?php
/**
 * Shared top part of every logged-in page:
 * <head>, sidebar, top bar (search + user menu) and the start of the main area.
 *
 * Before including, the page sets:
 *   $pageTitle   - text for the browser tab
 *   $activePage  - which sidebar link to highlight:
 *                  'home', 'browse', 'create', 'my_applications', 'my_tasks' or 'profile'
 * and has already included auth_check.php (which provides $currentUser).
 *
 * The page's own content goes between header.php and footer.php.
 */

// Keep whatever the user searched for in the top search box.
$searchQuery = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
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

            <!-- Search goes to the Browse Tasks page, which does the actual searching -->
            <form class="topbar-search" method="get" action="<?= e(url('tasks/browse.php')) ?>" role="search">
                <?= icon('search') ?>
                <label for="topbar-search-input" class="visually-hidden">Search tasks</label>
                <input type="search" id="topbar-search-input" name="q"
                       placeholder="Search for tasks, projects or categories..."
                       value="<?= e($searchQuery) ?>" maxlength="100">
                <?php if ($activePage === 'browse'): ?>
                    <!-- On Browse Tasks, keep the chosen filters when searching -->
                    <?php foreach (['event', 'category', 'status', 'sort'] as $filterName): ?>
                        <?php if (is_string($_GET[$filterName] ?? null) && $_GET[$filterName] !== ''): ?>
                            <input type="hidden" name="<?= $filterName ?>" value="<?= e($_GET[$filterName]) ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </form>

            <!-- User menu (a <details> element opens and closes without JavaScript) -->
            <details class="user-menu">
                <summary aria-label="Account menu">
                    <span class="avatar"><?= e(initials($currentUser['full_name'])) ?></span>
                    <?= icon('chevron-down', 16) ?>
                </summary>
                <div class="user-menu-panel">
                    <div class="user-menu-info">
                        <strong><?= e($currentUser['full_name']) ?></strong>
                        <span><?= e($currentUser['email']) ?></span>
                    </div>
                    <a href="<?= e(url('profile/index.php')) ?>" class="user-menu-item"><?= icon('user') ?> Profile</a>
                    <form method="post" action="<?= e(url('auth/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="user-menu-item"><?= icon('logout') ?> Log out</button>
                    </form>
                </div>
            </details>
        </header>

        <main class="content" id="main-content">
            <?php display_flash(); ?>
