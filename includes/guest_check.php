<?php
/**
 * Include this at the TOP of pages that are only for logged-OUT visitors
 * (login and register). A user who is already logged in is sent to the dashboard.
 */

require_once __DIR__ . '/init.php';

if (is_logged_in()) {
    redirect(home_page_for($_SESSION['user_role'] ?? 'student'));
}
