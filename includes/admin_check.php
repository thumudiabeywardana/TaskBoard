<?php
/**
 * ADMIN CHECK: include this at the TOP of every page and action in admin/:
 *     require_once __DIR__ . '/../includes/admin_check.php';
 *
 * 1. The user must be logged in (login_check.php).
 * 2. The user's role IN THE DATABASE must be 'admin'.
 *
 * This runs on the server for every request, so typing an admin URL,
 * editing the HTML or sending a hand-made POST request does not help a
 * student: the request stops here with "403 Forbidden".
 */

require_once __DIR__ . '/login_check.php';

if (!is_admin($currentUser)) {
    http_response_code(403);   // 403 = "Forbidden": logged in, but not allowed

    // A POST (e.g. a forged "remove task" request) gets no page, only a refusal.
    if (is_post_request()) {
        exit('Access denied.');
    }

    $pageTitle  = 'Access denied';
    $activePage = '';
    require __DIR__ . '/header.php';
    echo '<div class="empty-state">' . icon('shield', 36)
        . '<h3>Access denied</h3>'
        . '<p>This page is only available to TaskBoard administrators.</p>'
        . '<a href="' . e(url('dashboard.php')) . '" class="btn btn-primary">Back to Home</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}
