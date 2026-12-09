<?php
/**
 * SulAIt! - logout.php
 * Phase 5: Log the user out. This is a PROCESS file (no HTML).
 * Location: C:\xampp\htdocs\sulait\logout.php
 *
 * Logging out changes state, so it only accepts a POST with a valid CSRF
 * token (the "Log out" button in includes/header.php is a small POST form).
 * This stops another website from logging users out with a hidden link or image.
 */

require_once __DIR__ . '/includes/bootstrap.php';

// Opened by typing the address or following a link (GET)? Do nothing.
// dashboard.php sends visitors who are not logged in on to the login page.
require_post_request('dashboard.php');

// Bad or missing CSRF token: show a message and go back (csrf_require does this).
csrf_require('dashboard.php');

// 1. Clear all session data
$_SESSION = [];

// 2. Delete the session cookie from the browser
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

// 3. Destroy the session on the server
session_destroy();

// 4. Start a brand-new, empty session just to carry the "logged out" message
//    (the old session ID is gone, so nothing from it is reused)
session_start();
flash_set('success', 'You have been logged out.');

// 5. Back to the login page
redirect('login.php');
