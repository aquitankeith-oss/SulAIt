<?php
/**
 * SulAIt! - includes/header.php
 *
 * RESPONSIBILITY: the top of every HTML page: <head>, Bootstrap, the app shell
 * (sidebar navigation + top bar) and flash messages. It opens <main>;
 * includes/footer.php closes it.
 *
 * Two layouts:
 *   - Logged-in users get the app shell (sidebar on desktop, off-canvas on mobile).
 *   - Guests (login / register) get the split-screen auth layout.
 *
 * Optional variables a page can set BEFORE including this file:
 *     $pageTitle  = 'Products';       // browser tab title
 *     $activeNav  = 'products';       // highlights a sidebar link
 *                                     // (dashboard, households, products, budgets,
 *                                     //  lists, shopping, reports)
 */

$pageTitle     = $pageTitle ?? ($page_title ?? '');
$headerTitle   = $pageTitle !== '' ? $pageTitle . ' | ' . APP_NAME : APP_NAME;
$headerActive  = $activeNav ?? '';
$headerUser    = current_user();
$headerHome    = $headerUser !== null ? get_active_household() : null;
$headerRole    = $headerHome['role'] ?? null;
$headerIsApp   = $headerUser !== null;

// Builds one sidebar link with its icon
$headerNavItem = function (string $key, string $path, string $label, string $icon) use ($headerActive): string {
    $isActive = ($key === $headerActive);
    return '<li><a class="sidebar-link' . ($isActive ? ' active' : '') . '"'
         . ($isActive ? ' aria-current="page"' : '')
         . ' href="' . e(url($path)) . '">'
         . '<i class="bi ' . e($icon) . '" aria-hidden="true"></i>'
         . '<span>' . e($label) . '</span></a></li>';
};

// Up to two initials for the avatar
$headerInitials = '';
if ($headerUser !== null) {
    foreach (array_slice(preg_split('/\s+/', trim((string) $headerUser['full_name'])) ?: [], 0, 2) as $namePart) {
        $headerInitials .= mb_strtoupper(mb_substr($namePart, 0, 1));
    }
}

$headerBrand = function (string $extraClass = '') use ($headerUser): string {
    return '<a class="sidebar-brand ' . e($extraClass) . '" href="'
         . e(url($headerUser !== null ? 'dashboard.php' : 'login.php')) . '">'
         . '<span class="brand-mark" aria-hidden="true"><i class="bi bi-basket2-fill"></i></span>'
         . '<span class="brand-text"><span class="brand-name">' . e(APP_NAME) . '</span>'
         . '<span class="brand-tag">Buy smarter. Waste less.</span></span></a>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#143628">
    <meta name="description" content="<?= e(APP_NAME . ' - ' . APP_TAGLINE) ?>">
    <title><?= e($headerTitle) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<a class="visually-hidden-focusable" href="#main-content">Skip to main content</a>

<?php if ($headerIsApp): ?>
<div class="app-shell">

    <!-- ========== Sidebar (static on desktop, off-canvas on mobile) ========== -->
    <aside class="app-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="appSidebar" aria-label="Main navigation">
        <div class="offcanvas-header d-lg-none">
            <?= $headerBrand() ?>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="Close menu"></button>
        </div>

        <div class="offcanvas-body">
            <div class="d-none d-lg-block"><?= $headerBrand() ?></div>

            <?php if ($headerHome !== null): ?>
                <a class="sidebar-household" href="<?= e(url('households/')) ?>">
                    <span class="icon-tile icon-tile-sm" aria-hidden="true"><i class="bi bi-house-heart"></i></span>
                    <span class="d-flex flex-column min-w-0" style="min-width:0">
                        <span class="sidebar-household-name"><?= e($headerHome['household_name']) ?></span>
                        <span class="sidebar-household-role">
                            <?= $headerRole === 'owner' ? 'Household Owner' : 'Household Member &middot; Shopper' ?>
                        </span>
                    </span>
                </a>
            <?php endif; ?>

            <nav aria-label="Primary">
                <div class="sidebar-section-label">Overview</div>
                <ul class="sidebar-nav mb-3">
                    <?= $headerNavItem('dashboard', 'dashboard.php', 'Dashboard', 'bi-grid-1x2') ?>
                    <?= $headerNavItem('households', 'households/', 'Household', 'bi-people') ?>
                </ul>

                <?php if ($headerHome !== null): ?>
                    <div class="sidebar-section-label">Plan</div>
                    <ul class="sidebar-nav mb-3">
                        <?= $headerNavItem('products', 'products/', 'Products', 'bi-box-seam') ?>
                        <?= $headerNavItem('budgets', 'budgets/', 'Budgets', 'bi-wallet2') ?>
                        <?= $headerNavItem('lists', 'lists/', 'Grocery Lists', 'bi-list-check') ?>
                    </ul>

                    <div class="sidebar-section-label">Shop &amp; Track</div>
                    <ul class="sidebar-nav">
                        <?php if ($headerRole === 'member'): ?>
                            <?= $headerNavItem('shopping', 'shopping/', 'Shopping', 'bi-cart3') ?>
                        <?php endif; ?>
                        <?= $headerNavItem('reports', 'reports/', 'Reports & Pantry', 'bi-bar-chart-line') ?>
                    </ul>
                <?php endif; ?>
            </nav>

            <div class="sidebar-footer">
                <div class="sidebar-tip">
                    <i class="bi bi-lightbulb" aria-hidden="true"></i>
                    <span>Check your pantry before you shop to avoid buying what you already have.</span>
                </div>
            </div>
        </div>
    </aside>

    <!-- ========== Main column ========== -->
    <div class="app-main">
        <header class="app-topbar">
            <button class="topbar-toggle d-lg-none" type="button" data-bs-toggle="offcanvas"
                    data-bs-target="#appSidebar" aria-controls="appSidebar" aria-label="Open menu">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>

            <a class="topbar-brand d-lg-none" href="<?= e(url('dashboard.php')) ?>">
                <span class="brand-mark" aria-hidden="true"><i class="bi bi-basket2-fill"></i></span>
                <span class="d-none d-sm-inline"><?= e(APP_NAME) ?></span>
            </a>

            <div class="d-none d-lg-flex flex-column">
                <?php if ($pageTitle !== ''): ?>
                    <p class="topbar-title"><?= e($pageTitle) ?></p>
                <?php endif; ?>
                <span class="topbar-date"><?= e(date('l, F j, Y')) ?></span>
            </div>

            <div class="ms-auto d-flex align-items-center gap-2">
                <?php if ($headerHome !== null): ?>
                    <span class="d-none d-md-inline-flex"><?= status_badge((string) $headerRole) ?></span>
                <?php endif; ?>

                <div class="dropdown">
                    <a class="user-chip dropdown-toggle-none" href="#" role="button"
                       data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu for <?= e($headerUser['full_name']) ?>">
                        <span class="avatar" aria-hidden="true"><?= e($headerInitials) ?></span>
                        <span class="user-chip-name d-none d-sm-inline"><?= e($headerUser['full_name']) ?></span>
                        <i class="bi bi-chevron-down small text-muted" aria-hidden="true"></i>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" style="min-width: 240px">
                        <li class="px-3 pt-2 pb-1">
                            <div class="fw-semibold"><?= e($headerUser['full_name']) ?></div>
                            <div class="small text-muted text-truncate"><?= e($headerUser['email']) ?></div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="<?= e(url('households/')) ?>">
                                <i class="bi bi-house-heart" aria-hidden="true"></i> My household
                            </a>
                        </li>
                        <li>
                            <form method="post" action="<?= e(url('logout.php')) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i> Log out
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main id="main-content" class="app-content" tabindex="-1">
            <div class="flash-stack"><?php flash_display(); ?></div>

<?php else: ?>
<div class="auth-shell">
    <aside class="auth-visual" style="background-image:url('<?= e(url('assets/img/auth-produce.png')) ?>')" aria-hidden="true">
        <?= $headerBrand() ?>
        <div class="auth-quote">
            <h2>Plan the basket. <span>Keep the budget.</span></h2>
            <ul class="auth-points">
                <li><i class="bi bi-list-check"></i> Shared grocery lists for the whole household</li>
                <li><i class="bi bi-wallet2"></i> Budgets that update with every purchase</li>
                <li><i class="bi bi-box-seam"></i> Pantry tracking that cuts food waste</li>
            </ul>
        </div>
    </aside>

    <div class="auth-content">
        <?= $headerBrand('auth-mobile-brand') ?>
        <main id="main-content" class="auth-main" tabindex="-1">
            <div class="flash-stack"><?php flash_display(); ?></div>
<?php endif; ?>
