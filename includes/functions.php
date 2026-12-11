<?php
/**
 * Small helper functions used across the application.
 */

/**
 * Escape text before printing it into HTML.
 * ALWAYS use this for anything that came from a user or the database,
 * so that text like <script> is shown as text instead of being run (prevents XSS).
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Build a URL inside the application, e.g. url('auth/login.php') -> '/taskboard/auth/login.php'.
 */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * URL of a CSS/JS/image file, with its last-modified time added,
 * e.g. '/taskboard/assets/css/style.css?v=1763481234'.
 * When the file changes, the number changes, so browsers download the new
 * version instead of using an old copy from their cache.
 */
function asset(string $path): string
{
    $file = __DIR__ . '/../' . ltrim($path, '/');
    $version = is_file($file) ? filemtime($file) : 0;
    return url($path) . '?v=' . $version;
}

/**
 * Send the browser to another page of the application and stop this script.
 */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Was this page requested by submitting a form (POST)?
 */
function is_post_request(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/**
 * Read a text field from a submitted form, with surrounding spaces removed.
 * Returns '' if the field is missing, is not plain text, or is not valid UTF-8
 * text (browsers always send valid UTF-8, so only hand-crafted requests are affected).
 */
function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    // PHP's trim() only removes normal spaces. This pattern (with the /u
    // "Unicode" flag) also removes special spaces such as non-breaking spaces,
    // so a value made only of invisible characters counts as empty.
    return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value);
}

/* ---------------------------------------------------------------------
 * Flash messages: a one-time message stored in the session, shown on
 * the NEXT page (e.g. "Task created" after a redirect), then removed.
 * ------------------------------------------------------------------- */

function set_flash(string $type, string $message): void
{
    // $type is 'success' or 'error' (used as a CSS class).
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Print the flash message (if there is one) as an alert box.
 */
function display_flash(): void
{
    $flash = get_flash();
    if ($flash !== null) {
        echo '<div class="alert alert-' . e($flash['type']) . '" role="alert">' . e($flash['message']) . '</div>';
    }
}

/**
 * Print a form field's validation error under the field, if it has one.
 * $errors is the page's array of  field name => message.
 */
function field_error(array $errors, string $field): void
{
    if (isset($errors[$field])) {
        echo '<p class="field-error">' . e($errors[$field]) . '</p>';
    }
}

/* ---------------------------------------------------------------------
 * Shared validation rules (used by Register and Profile, so the rules
 * are written once and are always the same)
 * ------------------------------------------------------------------- */

/**
 * Tidy a submitted full name: collapse runs of spaces ("Ann    Lee" -> "Ann Lee").
 */
function clean_full_name(string $name): string
{
    return preg_replace('/[\s\p{Z}]+/u', ' ', $name);
}

/**
 * Returns an error message if the full name is not acceptable, or null if it is fine.
 */
function validate_full_name(string $name): ?string
{
    if ($name === '') {
        return 'Please enter your full name.';
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
        return 'Full name must be between 2 and 150 characters.';
    }
    if (!preg_match('/\p{L}/u', $name)) {
        // \p{L} = any letter in any language. A name must contain at least one.
        return 'Full name must contain letters.';
    }
    return null;
}

/**
 * Password rule: at least 8 characters, with at least one letter and one number.
 * The 72-byte maximum is a limit of the bcrypt algorithm used by password_hash().
 * Returns an error message, or null if the password is acceptable.
 */
function validate_new_password(string $password): ?string
{
    if ($password === '') {
        return 'Please enter a password.';
    }
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (strlen($password) > 72) {
        // strlen() counts bytes; letters like "é" use 2 bytes, so the message says so.
        return 'Password is too long (maximum 72 characters; accented letters count as two).';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must contain at least one letter and one number.';
    }
    return null;
}

/**
 * Read a password field from a form. Passwords are NOT trimmed:
 * spaces are allowed and count as characters.
 */
function post_password(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

/* ---------------------------------------------------------------------
 * Display helpers for tasks and applications
 * ------------------------------------------------------------------- */

/**
 * Format a database date/timestamp for display, e.g. '2026-11-15' -> '15 Nov 2026'.
 */
function format_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '';
    }
    return date('j M Y', strtotime($date));
}

/**
 * Shorten long text for previews (task cards), cutting at a word boundary.
 */
function excerpt(string $text, int $maxLength = 140): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if (mb_strlen($text) <= $maxLength) {
        return $text;
    }
    $cut = mb_substr($text, 0, $maxLength);
    $lastSpace = mb_strrpos($cut, ' ');
    return rtrim(mb_substr($cut, 0, $lastSpace ?: $maxLength), " ,.;:") . '…';
}

/**
 * A coloured label for a category, task status or application status.
 * The CSS class comes from the value, e.g. 'Event Support' -> 'badge-event-support'.
 */
function badge(string $value): string
{
    $cssClass = 'badge-' . strtolower(str_replace(' ', '-', $value));
    return '<span class="badge ' . e($cssClass) . '">' . e($value) . '</span>';
}

/**
 * "1 application" / "3 applications".
 */
function plural(int $count, string $singular, string $pluralWord): string
{
    return $count . ' ' . ($count === 1 ? $singular : $pluralWord);
}

/* ---------------------------------------------------------------------
 * Logged-in user helpers
 * ------------------------------------------------------------------- */

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/**
 * Is this user an administrator? $user is a row from the users table
 * (normally $currentUser, which login_check.php loads from the database).
 */
function is_admin(array $user): bool
{
    return ($user['role'] ?? 'student') === 'admin';
}

/**
 * The first page a user sees after logging in, depending on their role:
 * admins go to the Admin Dashboard, students to the normal dashboard.
 */
function home_page_for(string $role): string
{
    return $role === 'admin' ? 'admin/dashboard.php' : 'dashboard.php';
}

/**
 * Initials for the avatar circle, e.g. "Thumudi Abeywardana" -> "TA".
 */
function initials(string $fullName): string
{
    $words = preg_split('/[\s\p{Z}]+/u', $fullName, -1, PREG_SPLIT_NO_EMPTY);
    $letters = '';
    foreach ($words as $word) {
        // Take the first LETTER of the word (skips symbols like "(" or "<").
        if (preg_match('/\p{L}/u', $word, $match)) {
            $letters .= mb_strtoupper($match[0]);
        }
        if (mb_strlen($letters) === 2) {
            break;
        }
    }
    return $letters !== '' ? $letters : '?';
}
