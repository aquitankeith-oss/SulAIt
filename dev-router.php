<?php
/**
 * Router for PHP's built-in development server only:
 *     php -S 0.0.0.0:8000 -t . dev-router.php
 * It serves the app from the web root instead of /sulait. XAMPP/Apache never uses this file.
 */
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

putenv('SULAIT_BASE_URL=');

return false;
