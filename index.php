<?php
/**
 * Entry point: http://localhost/taskboard/
 * Logged-in users go to the dashboard, everyone else goes to the login page.
 */

require_once __DIR__ . '/includes/init.php';

redirect(is_logged_in() ? home_page_for($_SESSION['user_role'] ?? 'student') : 'auth/login.php');
