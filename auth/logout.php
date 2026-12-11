<?php
/**
 * Logout.
 *
 * Logging out changes state, so it only works through a POST form with a
 * CSRF token. Otherwise another website could log you out just by
 * linking to this page.
 */

require_once __DIR__ . '/../includes/init.php';

if (!is_post_request()) {
    // A plain visit to this URL does nothing harmful: just go back.
    redirect(is_logged_in() ? home_page_for($_SESSION['user_role'] ?? 'student') : 'auth/login.php');
}

verify_csrf();

// 1. Remove all data stored in the session.
$_SESSION = [];

// 2. Tell the browser to delete the session cookie (by giving it a date in the past).
$cookie = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires'  => time() - 3600,
    'path'     => $cookie['path'],
    'domain'   => $cookie['domain'],
    'secure'   => $cookie['secure'],
    'httponly' => $cookie['httponly'],
    'samesite' => $cookie['samesite'],
]);

// 3. Delete the session file on the server.
session_destroy();

// The session no longer exists, so the "logged out" message is passed in the URL.
redirect('auth/login.php?logged_out=1');
