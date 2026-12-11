<?php
/**
 * STUDENT CHECK: include this at the TOP of every student page:
 *     require_once __DIR__ . '/../includes/auth_check.php';
 *
 * 1. The user must be logged in (login_check.php).
 * 2. The user must be a STUDENT. Student pages (posting, applying,
 *    reviewing applications...) are not part of the admin's job, so an
 *    admin who opens one is sent to the Admin Dashboard instead.
 *
 * After this file runs, the page can use $currentUser
 * (id, full_name, email, role, created_at) for the logged-in user.
 */

require_once __DIR__ . '/login_check.php';

if (is_admin($currentUser)) {
    redirect('admin/dashboard.php');
}
