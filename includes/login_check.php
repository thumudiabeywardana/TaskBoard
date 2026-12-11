<?php
/**
 * LOGIN CHECK: the page needs a logged-in user, of ANY role (student or admin).
 *
 * Used directly only by pages that both roles share (Profile, Notifications).
 * Student pages include auth_check.php and admin pages include admin_check.php;
 * both of those start by including this file.
 *
 * After this file runs, the page can use $currentUser
 * (id, full_name, email, role, created_at) for the logged-in user.
 */

require_once __DIR__ . '/init.php';

// Not logged in? Send the user to the login page.
if (!is_logged_in()) {
    set_flash('error', 'Please log in to continue.');
    redirect('auth/login.php');
}

// Load the user's current details from the database on EVERY request.
// This keeps the displayed name up to date, and the ROLE always comes from
// the database (never from a form, the URL or JavaScript). If the account
// no longer exists, the session is treated as invalid.
$stmt = $pdo->prepare('SELECT id, full_name, email, role, created_at FROM users WHERE id = :id');
$stmt->execute(['id' => current_user_id()]);
$currentUser = $stmt->fetch();

if ($currentUser === false) {
    $_SESSION = [];
    session_regenerate_id(true);
    set_flash('error', 'Your account could not be found. Please log in again.');
    redirect('auth/login.php');
}

// Keep the session copy of the role in step with the database
// (used only to choose where to redirect from the login page).
$_SESSION['user_role'] = $currentUser['role'];
