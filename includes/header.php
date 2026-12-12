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

// Inline SVG icons for the sidebar links (stroke icons, drawn in the link's text colour)
$headerIcons = [
    'dashboard'  => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
    'households' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
    'products'   => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
    'budgets'    => '<path d="M20 12V8H6a2 2 0 0 1 0-4h12v4"/><path d="M4 6v12a2 2 0 0 0 2 2h14v-4"/><path d="M18 12a2 2 0 0 0 0 4h4v-4z"/>',
    'lists'      => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="13" y2="16"/>',
    'shopping'   => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>',
    'reports'    => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
    'pantry'     => '<path d="M4 7h16M6 7v13h12V7M9 7V4h6v3M9 11h6M9 15h6"/>',
];

// Small helper that builds one navbar link (icon + label)
$headerNavItem = function (string $key, string $path, string $label) use ($headerActive, $headerIcons): string {
    $isActive = ($key === $headerActive);
    $icon = '<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
          . ($headerIcons[$key] ?? '<circle cx="12" cy="12" r="3"/>') . '</svg>';
    return '<li class="nav-item"><a class="nav-link' . ($isActive ? ' active' : '') . '"'
         . ($isActive ? ' aria-current="page"' : '')
         . ' title="' . e($label) . '"'
         . ' href="' . e(url($path)) . '">' . $icon . '<span class="nav-label">' . e($label) . '</span></a></li>';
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
    <link href="<?= e(url('assets/css/style.css?v=20261212-shopping-redesign')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/ui-refresh-v2.css?v=20261212-grocery-list-modals')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100<?= $headerUser !== null ? ' has-sidebar' : '' ?>">
<?php if ($headerUser !== null): ?>
<script>
    // Restore the desktop sidebar preference before the page is displayed.
    try {
        if (localStorage.getItem('sulaitSidebarCollapsed') === 'true') {
            document.body.classList.add('sidebar-collapsed');
        }
    } catch (error) {
        // The sidebar still works for this page if browser storage is unavailable.
    }
</script>
<?php endif; ?>

<?php if ($headerUser !== null): ?>
<aside class="app-sidebar" id="appSidebar" aria-label="Main navigation">
    <div class="sidebar-top">
        <a class="sidebar-brand" href="<?= e(url('dashboard.php')) ?>" aria-label="SulAIt dashboard">
            <span class="brand-mark" aria-hidden="true">S!</span>
            <span class="sidebar-brand-copy"><?= e(APP_NAME) ?><small>BUY SMARTER. WASTE LESS.</small></span>
        </a>
        <button class="sidebar-toggle" type="button" id="sidebarToggle" aria-label="Collapse navigation" aria-controls="appSidebar" aria-expanded="true">
            <svg class="toggle-chevron" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><polyline points="15 18 9 12 15 6"/></svg>
        </button>
    </div>
    <div class="sidebar-household">
        <?php if ($headerHome !== null): ?>
            <span class="sidebar-household-name"><?= e($headerHome['household_name']) ?></span>
            <?= status_badge($headerRole) ?>
        <?php else: ?>
            <span class="sidebar-household-name">No active household</span>
        <?php endif; ?>
    </div>
    <nav class="sidebar-nav" aria-label="Application pages">
        <span class="sidebar-section-label">WORKSPACE</span>
        <ul class="navbar-nav">
        <?= $headerNavItem('dashboard', 'dashboard.php', 'Overview') ?>
        <?= $headerNavItem('households', 'households/', 'Household') ?>
        <?php if ($headerHome !== null): ?>
            <?= $headerNavItem('products', 'products/', 'Products') ?>
            <?= $headerNavItem('budgets', 'budgets/', 'Budgets') ?>
            <?= $headerNavItem('lists', 'lists/', 'Grocery Lists') ?>
            <?php if ($headerRole === 'member'): ?>
                <?= $headerNavItem('shopping', 'shopping/', 'Shopping') ?>
            <?php endif; ?>
            <?= $headerNavItem('pantry', 'pantry/', 'Pantry') ?>
            <?= $headerNavItem('reports', 'reports/', 'Reports') ?>
        <?php endif; ?>
        </ul>
    </nav>
    <div class="sidebar-account">
        <div class="sidebar-user">
            <span class="sidebar-avatar" aria-hidden="true"><?= e(strtoupper(substr($headerUser['full_name'], 0, 1))) ?></span>
            <span class="sidebar-user-copy"><strong><?= e($headerUser['full_name']) ?></strong><small><?= e($headerUser['email']) ?></small></span>
        </div>
        <form method="post" action="<?= e(url('logout.php')) ?>" data-confirm="Are you sure you want to log out?">
            <?= csrf_field() ?>
            <button type="submit" class="sidebar-logout"><span aria-hidden="true">↪</span> <span>Log out</span></button>
        </form>
    </div>
</aside>
<button class="mobile-sidebar-toggle" type="button" id="mobileSidebarToggle" aria-label="Open navigation" aria-controls="appSidebar" aria-expanded="false"><span aria-hidden="true">☰</span></button>
<button class="sidebar-backdrop" type="button" id="sidebarBackdrop" aria-label="Close navigation"></button>
<?php else: ?>
<nav class="navbar navbar-expand-lg navbar-dark navbar-sulait">
    <div class="container">
        <a class="navbar-brand" href="<?= e(url('index.php')) ?>">
            <span class="brand-mark" aria-hidden="true">S!</span>
            <span class="brand-copy"><span><?= e(APP_NAME) ?></span><small>BUY SMARTER. WASTE LESS.</small></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>">Home</a></li>
                <?php if (($activeNav ?? '') === 'home'): ?>
                    <li class="nav-item"><a class="nav-link" href="#how-it-works">How it works</a></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link" href="<?= e(url('login.php')) ?>">Log in</a></li>
                <li class="nav-item guest-nav-cta"><a class="nav-link" href="<?= e(url('register.php')) ?>">Create account <span aria-hidden="true">→</span></a></li>
            </ul>
        </div>
    </div>
</nav>
<?php endif; ?>

<main class="container app-main flex-grow-1">
<?php flash_display(); ?>