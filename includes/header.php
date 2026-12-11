<?php
/**
 * SulAIt! - includes/header.php
 *
 * RESPONSIBILITY: the top of every HTML page: <head>, Bootstrap, navbar,
 * and flash messages. It opens <main>; includes/footer.php closes it.
 *
 * Optional variables a page can set BEFORE including this file:
 *     $pageTitle  = 'Products';       // browser tab title
 *     $activeNav  = 'products';       // highlights a navbar link
 *                                     // (dashboard, households, products, budgets,
 *                                     //  lists, shopping, reports)
 */

$headerTitle   = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' | ' . APP_NAME : APP_NAME;
$headerActive  = $activeNav ?? '';
$headerUser    = current_user();
$headerHome    = $headerUser !== null ? get_active_household() : null;
$headerRole    = $headerHome['role'] ?? null;

// Small helper that builds one navbar link
$headerNavItem = function (string $key, string $path, string $label) use ($headerActive): string {
    $isActive = ($key === $headerActive);
    return '<li class="nav-item"><a class="nav-link' . ($isActive ? ' active' : '') . '"'
         . ($isActive ? ' aria-current="page"' : '')
         . ' href="' . e(url($path)) . '">' . e($label) . '</a></li>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#174b36">
    <title><?= e($headerTitle) ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css?v=20261211-auth-form-padding')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/ui-refresh-v2.css?v=20261210-v2')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100">

<nav class="navbar navbar-expand-lg navbar-dark navbar-sulait">
    <div class="container">
        <a class="navbar-brand" href="<?= e(url($headerUser !== null ? 'dashboard.php' : 'index.php')) ?>">
            <span class="brand-mark" aria-hidden="true">S!</span>
            <span class="brand-copy">
                <span><?= e(APP_NAME) ?></span>
                <small>BUY SMARTER. WASTE LESS.</small>
            </span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                data-bs-target="#mainNav" aria-controls="mainNav"
                aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php if ($headerUser !== null): ?>
                    <?= $headerNavItem('dashboard', 'dashboard.php', 'Overview') ?>
                    <?= $headerNavItem('households', 'households/', 'Household') ?>

                    <?php if ($headerHome !== null): ?>
                        <?= $headerNavItem('products', 'products/', 'Products') ?>
                        <?= $headerNavItem('budgets', 'budgets/', 'Budgets') ?>
                        <?= $headerNavItem('lists', 'lists/', 'Grocery Lists') ?>
                        <?php if ($headerRole === 'member'): ?>
                            <?= $headerNavItem('shopping', 'shopping/', 'Shopping') ?>
                        <?php endif; ?>
                        <?= $headerNavItem('reports', 'reports/', 'Reports') ?>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav ms-auto align-items-lg-center">
                <?php if ($headerUser !== null): ?>
                    <?php if ($headerHome !== null): ?>
                        <li class="nav-item household-context">
                            <span><?= e($headerHome['household_name']) ?></span>
                            <?= status_badge($headerRole) ?>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button"
                           data-bs-toggle="dropdown" aria-expanded="false">
                            <?= e($headerUser['full_name']) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><span class="dropdown-item-text small text-muted"><?= e($headerUser['email']) ?></span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="post" action="<?= e(url('logout.php')) ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="dropdown-item">Log out</button>
                                </form>
                            </li>
                        </ul>
                    </li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>">Home</a></li>
                    <?php if (($activeNav ?? '') === 'home'): ?>
                        <li class="nav-item"><a class="nav-link" href="#how-it-works">How it works</a></li>
                    <?php endif; ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('login.php')) ?>">Log in</a></li>
                    <li class="nav-item guest-nav-cta"><a class="nav-link" href="<?= e(url('register.php')) ?>">Create account <span aria-hidden="true">→</span></a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="container app-main flex-grow-1">
<?php flash_display(); ?>