<?php
/**
 * Create a TaskBoard administrator (COMMAND LINE ONLY).
 *
 * There is no public "register as admin" page. Admins are created here, by
 * someone who has access to the computer running XAMPP.
 *
 * USAGE (macOS, from the taskboard folder):
 *     /Applications/XAMPP/xamppfiles/bin/php database/create_admin.php admin@taskboard.test "Admin Name"
 * (Windows: C:\xampp\php\php.exe database\create_admin.php admin@taskboard.test "Admin Name")
 *
 * - If the email already belongs to an account, that account is PROMOTED to admin
 *   (its password does not change).
 * - Otherwise a NEW admin account is created. You type the password when asked;
 *   it is checked with the same rules as registration and stored only as a hash.
 *   No password is written in this file.
 *
 * Safety:
 *   - Refuses to run in a web browser (PHP_SAPI must be 'cli').
 *   - database/.htaccess also blocks browser access to this folder.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

// Load the same settings, database connection ($pdo) and validation rules as the website.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$email    = mb_strtolower(trim($argv[1] ?? ''));
$fullName = clean_full_name(trim($argv[2] ?? ''));

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php database/create_admin.php <email> \"<Full Name>\"\n");
    exit(1);
}

/**
 * Read a line from the keyboard without showing it on screen (for passwords).
 */
// Is the script being typed into (a terminal), or is input piped in?
// Checked ONCE, before anything is read from STDIN.
$stdinIsTerminal = stream_isatty(STDIN);

function read_hidden(string $prompt): string
{
    global $stdinIsTerminal;
    echo $prompt;
    $isTerminal = $stdinIsTerminal;
    if ($isTerminal && DIRECTORY_SEPARATOR === '/') {
        shell_exec('stty -echo');               // stop the terminal echoing the typed characters
    }
    $line = fgets(STDIN);
    if ($isTerminal && DIRECTORY_SEPARATOR === '/') {
        shell_exec('stty echo');
        echo "\n";
    }
    return rtrim((string) $line, "\r\n");
}

$stmt = $pdo->prepare('SELECT id, full_name, role FROM users WHERE email = :email');
$stmt->execute(['email' => $email]);
$existingUser = $stmt->fetch();

// ---- Case 1: the account exists -> promote it --------------------------------
if ($existingUser !== false) {
    if ($existingUser['role'] === 'admin') {
        echo "{$existingUser['full_name']} <{$email}> is already an admin. Nothing changed.\n";
        exit(0);
    }
    $stmt = $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = :id");
    $stmt->execute(['id' => $existingUser['id']]);
    echo "Done: {$existingUser['full_name']} <{$email}> is now an admin.\n";
    echo "They log in on the normal login page with their existing password.\n";
    exit(0);
}

// ---- Case 2: new account -> create it as an admin ----------------------------
$nameError = validate_full_name($fullName);
if ($nameError !== null) {
    fwrite(STDERR, "No account uses {$email}, so a new admin will be created.\n");
    fwrite(STDERR, "Please give the admin's full name as the second argument. ({$nameError})\n");
    exit(1);
}

$password = read_hidden('Password for the new admin: ');
$passwordError = validate_new_password($password);
if ($passwordError !== null) {
    fwrite(STDERR, $passwordError . "\n");
    exit(1);
}
if (read_hidden('Type the password again: ') !== $password) {
    fwrite(STDERR, "Passwords do not match. No account was created.\n");
    exit(1);
}

$stmt = $pdo->prepare(
    "INSERT INTO users (full_name, email, password, role) VALUES (:full_name, :email, :password, 'admin')"
);
$stmt->execute([
    'full_name' => $fullName,
    'email'     => $email,
    'password'  => password_hash($password, PASSWORD_DEFAULT),
]);

echo "Done: admin account created for {$fullName} <{$email}>.\n";
echo "Log in at http://localhost" . BASE_URL . "/auth/login.php\n";
