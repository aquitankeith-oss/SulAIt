<?php
/**
 * SulAIt! - includes/bootstrap.php
 *
 * RESPONSIBILITY: the ONE file every page loads first.
 * It sets constants, error handling, the session, loads all helpers,
 * and opens the database connection into $pdo.
 *
 * Usage at the top of a page in the project root:
 *     require_once __DIR__ . '/includes/bootstrap.php';
 * Usage at the top of a page inside a module folder (lists/, products/ ...):
 *     require_once __DIR__ . '/../includes/bootstrap.php';
 */

/* ---------------- Application constants ---------------- */
define('APP_NAME', 'SulAIt!');
define('APP_TAGLINE', 'AI grocery assistant helping households buy smarter and waste less.');
// URL path of the project (http://localhost/sulait). SULAIT_BASE_URL may override it
// (an empty value serves the app from the web root, e.g. `php -S` in development).
$sulaitBaseUrl = getenv('SULAIT_BASE_URL');
define('BASE_URL', $sulaitBaseUrl === false ? '/sulait' : rtrim($sulaitBaseUrl, '/'));
unset($sulaitBaseUrl);
define('BASE_PATH', dirname(__DIR__));         // Folder path of the project on disk
// Debug output is OFF unless the server explicitly enables it.
// Set SULAIT_DEBUG=1 only in a private local development environment.
define('APP_DEBUG', getenv('SULAIT_DEBUG') === '1');
define('CURRENCY_SYMBOL', "\u{20B1}");         // Philippine peso sign

/* ---------------- Error reporting ---------------- */
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');   // show errors on screen only in development
ini_set('log_errors', '1');                         // always write errors to the log

/* ---------------- Time zone ---------------- */
date_default_timezone_set('Asia/Manila');

/* ---------------- Session ---------------- */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');        // reject unknown session IDs
    ini_set('session.use_only_cookies', '1');       // never put the session ID in the URL
    ini_set('session.use_trans_sid', '0');           // never rewrite URLs with session IDs
    session_name('SULAIT_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,                            // ends when the browser closes
        'path'     => BASE_URL . '/',
        'secure'   => isset($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== ''
            && strtolower((string) $_SERVER['HTTPS']) !== 'off', // HTTPS-only cookie on HTTPS
        'httponly' => true,                         // JavaScript cannot read the cookie
        'samesite' => 'Lax',                        // extra CSRF protection
    ]);
    session_start();
}

/* ---------------- Shared code ---------------- */
require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/includes/functions.php';
require_once BASE_PATH . '/includes/csrf.php';
require_once BASE_PATH . '/includes/auth.php';

/* ---------------- Per-request setup ---------------- */
load_old_input();                // make saved form input available for this request
enforce_session_timeout();       // log out inactive users

if (!headers_sent()) {
    header('X-Frame-Options: DENY');                // this app does not need to be embedded
    header('X-Content-Type-Options: nosniff');      // no MIME guessing
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store, private');     // do not cache authenticated pages or form tokens
    header('Pragma: no-cache');
}

/* ---------------- Database ---------------- */
$pdo = db();                     // pages can use $pdo directly
