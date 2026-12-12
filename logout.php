<?php
/**
 * SulAIt! - logout.php
 * Phase 5: Log the user out. This is a PROCESS file (no HTML).
 * Location: C:\\xampp\\htdocs\\sulait\\logout.php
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

// logout_user() clears session data and regenerates the session ID,
// invalidating the old authenticated session before the next visitor request.
logout_user();

// Set the confirmation message after clearing the authenticated session.
flash_success('You have been logged out successfully.');
redirect('index.php');
