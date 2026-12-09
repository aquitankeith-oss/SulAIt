<?php
/**
 * SulAIt! - config/database.php
 *
 * RESPONSIBILITY: database settings + the PDO connection function db().
 * Loaded by includes/bootstrap.php. Do not open this file in the browser.
 */

// ---------------------------------------------------------------
// Connection settings (default XAMPP values)
// ---------------------------------------------------------------
define('DB_HOST', '127.0.0.1');     // Same computer. 127.0.0.1 avoids Windows "localhost" IPv6 delays.
define('DB_PORT', '3306');          // Change to '3307' ONLY if you moved MySQL's port in Phase 1.
define('DB_NAME', 'sulait_db');     // The database created in Phase 2.
define('DB_USER', 'root');          // Default XAMPP user.
define('DB_PASS', 'imdbsys31');              // Default XAMPP password is empty (fine on your own laptop only).
define('DB_CHARSET', 'utf8mb4');    // Must match the database character set.

/**
 * Returns the one shared PDO connection (created on the first call).
 */
function db(): PDO
{
    static $pdo = null;              // remembered between calls: one connection per request

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST
         . ';port=' . DB_PORT
         . ';dbname=' . DB_NAME
         . ';charset=' . DB_CHARSET;

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // errors throw PDOException
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows come back as ['column' => value]
        PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

        // Philippine time for NOW() and CURRENT_TIMESTAMP, and strict mode so
        // bad data is rejected instead of silently cut off or changed.
        $pdo->exec(
            "SET time_zone = '+08:00', "
            . "sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,"
            . "NO_ZERO_DATE,NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION'"
        );
    } catch (PDOException $e) {
        error_log('[SulAIt] Database connection failed: ' . $e->getMessage());
        http_response_code(500);

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
           . '<title>Database error</title></head>'
           . '<body style="font-family:Arial,sans-serif;max-width:640px;margin:60px auto;">'
           . '<h1>We could not connect to the database</h1>';

        if (defined('APP_DEBUG') && APP_DEBUG) {
            // Development only: show the real reason
            echo '<p><strong>Development details:</strong></p>'
               . '<pre style="background:#f4f4f4;padding:12px;white-space:pre-wrap;">'
               . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>'
               . '<p>Check: MySQL is green in XAMPP, sulait_db exists, and the values in '
               . 'config/database.php are correct.</p>';
        } else {
            echo '<p>Please try again later.</p>';
        }

        echo '</body></html>';
        exit;
    }

    return $pdo;
}