<?php
/**
 * Include this at the TOP of every page that requires login:
 *     require_once __DIR__ . '/../includes/auth_check.php';
 *
 * After this file runs, the page can use $currentUser
 * (id, full_name, email, created_at) for the logged-in user.
 */

require_once __DIR__ . '/init.php';

// Not logged in? Send the user to the login page.
if (!is_logged_in()) {
    set_flash('error', 'Please log in to continue.');
    redirect('auth/login.php');
}

// Load the user's current details from the database on every request.
// This keeps the displayed name up to date, and if the account no longer
// exists the session is treated as invalid.
$stmt = $pdo->prepare('SELECT id, full_name, email, created_at FROM users WHERE id = :id');
$stmt->execute(['id' => current_user_id()]);
$currentUser = $stmt->fetch();

if ($currentUser === false) {
    $_SESSION = [];
    session_regenerate_id(true);
    set_flash('error', 'Your account could not be found. Please log in again.');
    redirect('auth/login.php');
}
