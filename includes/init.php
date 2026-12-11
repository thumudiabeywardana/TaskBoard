<?php
/**
 * Bootstrap file: the first thing every page loads.
 *
 * 1. Loads the settings and the database connection ($pdo).
 * 2. Loads the helper functions.
 * 3. Starts the PHP session with secure cookie settings.
 *
 * Pages normally don't include this directly. They include
 * auth_check.php (protected pages) or guest_check.php (login/register),
 * and both of those include this file.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/notifications.php';

if (session_status() === PHP_SESSION_NONE) {
    // Only accept session IDs that this server created (blocks "session fixation").
    ini_set('session.use_strict_mode', '1');
    // Never put the session ID in URLs, only in a cookie.
    ini_set('session.use_only_cookies', '1');

    session_name('TASKBOARD_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,               // cookie is removed when the browser closes
        'path'     => BASE_URL . '/',  // only sent to TaskBoard pages
        'httponly' => true,            // JavaScript cannot read the cookie (limits XSS damage)
        'samesite' => 'Lax',           // not sent with cross-site form posts (helps against CSRF)
        'secure'   => !empty($_SERVER['HTTPS']), // HTTPS-only when the site runs on HTTPS
    ]);
    session_start();
}
