<?php
/**
 * Shared top half of the Login and Register pages (Figma: "Login and registration").
 *
 * Before including, the page sets:
 *   $pageTitle  - text for the browser tab
 *   $activeTab  - 'login' or 'register' (which tab is highlighted)
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="<?= e(url('assets/images/logo.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/auth.css')) ?>">
</head>
<body class="auth-body">
<main class="auth-page">

    <!-- Left: brand panel -->
    <section class="auth-brand" aria-label="About TaskBoard">
        <div class="brand">
            <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="" class="brand-logo" width="52" height="52">
            <div>
                <div class="brand-name">Task<span>Board</span></div>
                <div class="brand-subtitle">Faculty of Computing</div>
            </div>
        </div>

        <h1 class="auth-brand-heading">Student Tasks for a Stronger Computing Community</h1>
        <p class="auth-brand-text">
            Collaborate, contribute and make an impact. Grow the computing community with TaskBoard.
        </p>

        <img src="<?= e(url('assets/images/login-illustration.svg')) ?>" alt="" class="auth-illustration">
    </section>

    <!-- Right: form panel -->
    <section class="auth-panel">
        <div class="auth-card">
            <nav class="auth-tabs" aria-label="Login or register">
                <a href="<?= e(url('auth/login.php')) ?>"
                   class="auth-tab <?= $activeTab === 'login' ? 'is-active' : '' ?>"
                   <?= $activeTab === 'login' ? 'aria-current="page"' : '' ?>>Login</a>
                <a href="<?= e(url('auth/register.php')) ?>"
                   class="auth-tab <?= $activeTab === 'register' ? 'is-active' : '' ?>"
                   <?= $activeTab === 'register' ? 'aria-current="page"' : '' ?>>Register</a>
            </nav>
