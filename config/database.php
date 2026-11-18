<?php
/**
 * Database connection using PHP PDO.
 *
 * Any page that needs the database writes:
 *     require_once __DIR__ . '/../config/database.php';
 * and can then use the $pdo variable.
 */

require_once __DIR__ . '/app.php';

// ---- Local XAMPP settings: change these if your MySQL setup is different ----
define('DB_HOST', 'localhost');
define('DB_NAME', 'taskboard_db');
define('DB_USER', 'root');
define('DB_PASS', '');            // XAMPP's default root password is empty
// ------------------------------------------------------------------------------

// DSN = "Data Source Name": tells PDO which driver, server and database to use.
// charset=utf8mb4 makes sure all text (including any Unicode characters) is stored correctly.
$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

$pdoOptions = [
    // Throw an exception whenever a query fails, instead of failing silently.
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    // Return rows as associative arrays, e.g. $row['title'].
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    // Use real prepared statements in MySQL (values are never pasted into the SQL text).
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $pdoOptions);

    // Make MySQL use the same timezone as PHP, so CURRENT_TIMESTAMP values
    // (created_at, applied_at) match the dates PHP displays.
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    // Write the real reason to the server's error log (for the developer)...
    error_log('TaskBoard database connection failed: ' . $e->getMessage());

    // ...but show the user only a generic message, never credentials or SQL details.
    http_response_code(500);
    exit('Sorry, TaskBoard cannot connect to the database right now. Please try again later.');
}
