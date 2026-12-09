<?php
/*
 * SulAIt! - index.php
 * Phase 1: environment test page.
 * This file will be replaced in a later phase.
 */

// Set the timezone to the Philippines
date_default_timezone_set('Asia/Manila');

// Collect facts about the PHP environment
$phpVersion     = PHP_VERSION;
$phpIsModern    = version_compare(PHP_VERSION, '8.0.0', '>=');
$pdoMysqlLoaded = extension_loaded('pdo_mysql');
$serverTime     = date('F j, Y, g:i A');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SulAIt! - Environment Test</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="container-test">
        <h1>SulAIt!</h1>
        <p class="tagline">AI grocery assistant helping households buy smarter and waste less.</p>

        <h2>Environment Test</h2>
        <ul class="status-list">
            <li>
                PHP is running:
                <span class="ok">YES</span>
            </li>
            <li>
                PHP version:
                <span class="<?php echo $phpIsModern ? 'ok' : 'bad'; ?>">
                    <?php echo htmlspecialchars($phpVersion); ?>
                    <?php echo $phpIsModern ? '(PHP 8+ OK)' : '(PHP 8+ REQUIRED)'; ?>
                </span>
            </li>
            <li>
                PDO MySQL driver:
                <span class="<?php echo $pdoMysqlLoaded ? 'ok' : 'bad'; ?>">
                    <?php echo $pdoMysqlLoaded ? 'LOADED' : 'NOT LOADED'; ?>
                </span>
            </li>
            <li>
                Server time (Asia/Manila):
                <strong><?php echo htmlspecialchars($serverTime); ?></strong>
            </li>
        </ul>

        <div class="css-test">
            If this banner is green, your CSS file is loading correctly.
        </div>
    </div>
</body>
</html>