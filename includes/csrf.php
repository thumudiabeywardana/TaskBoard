<?php
/**
 * CSRF (Cross-Site Request Forgery) protection.
 *
 * The problem: another website could contain a hidden form that POSTs to
 * TaskBoard. Because the browser sends your session cookie automatically,
 * TaskBoard would think YOU submitted it.
 *
 * The solution: every form we create includes a secret random token that
 * is also stored in your session. Another website cannot know this token,
 * so its forged form fails the check below.
 */

/**
 * Get this session's CSRF token, creating it the first time.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // 64 random hex characters
    }
    return $_SESSION['csrf_token'];
}

/**
 * Hidden input to place inside every <form method="post">.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Call at the start of handling every POST request.
 * If the token is missing or wrong, the request is refused and the user
 * is sent back to the same page with an error message.
 */
function verify_csrf(): void
{
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken   = $_SESSION['csrf_token'] ?? '';

    // hash_equals() compares in constant time, so the token cannot be guessed by timing.
    if (!is_string($submittedToken) || $sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
        set_flash('error', 'Your session has expired or the request was invalid. Please try again.');
        // Send them back to the same page (a GET request, so no loop).
        // SCRIPT_NAME is the real path of this PHP file as resolved by Apache
        // (e.g. /taskboard/auth/login.php), so it always stays on this site.
        // We do NOT use the raw REQUEST_URI: a crafted URL starting with "//"
        // could turn it into a redirect to another website.
        $queryString = $_SERVER['QUERY_STRING'] ?? '';
        header('Location: ' . $_SERVER['SCRIPT_NAME'] . ($queryString !== '' ? '?' . $queryString : ''));
        exit;
    }
}
