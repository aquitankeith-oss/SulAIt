<?php
/**
 * SulAIt! - Application entry point.
 * Send visitors to the appropriate starting page.
 */

require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

redirect('login.php');
