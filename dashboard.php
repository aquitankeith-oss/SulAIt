<?php
/**
 * SulAIt! - dashboard.php
 * Phase 5: Role-aware dashboard (redesigned in the UI/UX pass).
 * Location: C:\xampp\htdocs\sulait\dashboard.php
 *
 * Roles live in household_members (not in users). The role shown here is the
 * user's role in their ACTIVE household: 'owner' (Actor 1) or 'member' (Actor 2,
 * the shopper).
 *
 * The summary cards use read-only SELECT queries only. Nothing on this page
 * writes data except the existing "switch household" form.
 */

require_once __DIR__ . '/includes/bootstrap.php';

// Protect the page: visitors who are not logged in go to login.php
require_login();

/* ===================== PROCESS (POST): switch household ===================== */
// Only shown when the user belongs to more than one household.
if (is_post_request()) {
    csrf_require('dashboard.php');

    $targetId = post_int('household_id');
    if ($targetId !== null && set_active_household($targetId)) {
        flash_success('Active household changed.');
    } else {
        flash_error('You cannot switch to that household.');
    }
    redirect('dashboard.php');
}

/* ===================== LOAD DATA ===================== */
$user       = current_user();
$household  = get_active_household();     // [household_id, household_name, city, role] or null
$households = get_user_households();      // every household the user belongs to
$role       = $household['role'] ?? null;
$isOwner    = ($role === 'owner');
$userId     = (int) current_user_id();

$memberCount = 0;
$inviteCode  = null;

// Summary figures (all read-only)
$budgetSummary   = ['budget_count' => 0, 'budget_total' => 0, 'spent' => 0];
$listCounts      = ['draft' => 0, 'ready' => 0, 'completed' => 0, 'cancelled' => 0];
$pantrySummary   = ['total' => 0, 'low' => 0, 'expiring' => 0];
$recentPurchases = [];

if ($household !== null) {
    $householdId = (int) $household['household_id'];

    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM household_members WHERE household_id = :id');
        $stmt->execute([':id' => $householdId]);
        $memberCount = (int) $stmt->fetchColumn();

        // The invite code is shown to the Household Owner only
        if ($isOwner) {
            $stmt = $pdo->prepare('SELECT invite_code FROM households WHERE household_id = :id LIMIT 1');
            $stmt->execute([':id' => $householdId]);
            $code       = $stmt->fetchColumn();
            $inviteCode = $code === false ? null : (string) $code;
        }
    } catch (PDOException $ex) {
        log_exception($ex, 'dashboard household details');
        flash_error('Some household details could not be loaded.');
    }

    try {
        // Active budgets and what has been spent against them
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS budget_count,
                    COALESCE(SUM(b.amount), 0) AS budget_total,
                    COALESCE(SUM((SELECT COALESCE(SUM(e.amount), 0)
                                    FROM expenses e
                                   WHERE e.budget_id = b.budget_id
                                     AND e.household_id = b.household_id)), 0) AS spent
               FROM budgets b
              WHERE b.household_id = :id AND b.status = 'active'"
        );
        $stmt->execute([':id' => $householdId]);
        $budgetSummary = $stmt->fetch() ?: $budgetSummary;

        // Grocery lists by status (members only count the lists assigned to them)
        $listSql = 'SELECT status, COUNT(*) AS total FROM grocery_lists WHERE household_id = :id';
        $listParams = [':id' => $householdId];
        if (!$isOwner) {
            $listSql .= ' AND assigned_shopper_id = :uid';
            $listParams[':uid'] = $userId;
        }
        $stmt = $pdo->prepare($listSql . ' GROUP BY status');
        $stmt->execute($listParams);
        foreach ($stmt->fetchAll() as $row) {
            $listCounts[$row['status']] = (int) $row['total'];
        }

        // Pantry stock health
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(quantity <= reorder_level), 0) AS low,
                    COALESCE(SUM(expiry_date IS NOT NULL
                                 AND expiry_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY), 0) AS expiring
               FROM pantry_items
              WHERE household_id = :id"
        );
        $stmt->execute([':id' => $householdId]);
        $pantrySummary = $stmt->fetch() ?: $pantrySummary;

        // Latest confirmed purchases
        $stmt = $pdo->prepare(
            "SELECT p.purchase_id, p.purchase_date, p.store_name, p.total_amount,
                    u.full_name AS shopper
               FROM purchases p
               JOIN users u ON u.user_id = p.shopper_id
              WHERE p.household_id = :id
              ORDER BY p.purchase_date DESC, p.purchase_id DESC
              LIMIT 5"
        );
        $stmt->execute([':id' => $householdId]);
        $recentPurchases = $stmt->fetchAll();
    } catch (PDOException $ex) {
        log_exception($ex, 'dashboard summary');
        flash_error('Some dashboard figures could not be loaded.');
    }
}

$budgetTotal   = (float) $budgetSummary['budget_total'];
$budgetSpent   = (float) $budgetSummary['spent'];
$budgetLeft    = $budgetTotal - $budgetSpent;
$budgetPercent = $budgetTotal > 0 ? ($budgetSpent / $budgetTotal) * 100 : 0;
$budgetState   = $budgetPercent > 100 ? 'is-over' : ($budgetPercent >= 80 ? 'is-warn' : '');
$openLists     = $listCounts['draft'] + $listCounts['ready'];

/* ===================== MODULES ===================== */
/*
 * One entry per module. 'roles' = who sees the tile.
 * 'owner' / 'member' = the description shown for that role.
 */
$modules = [
    [
        'title' => 'Household', 'path' => 'households/', 'icon' => 'bi-people',
        'roles' => ['owner', 'member'],
        'owner'  => 'Manage your household, members and invite code.',
        'member' => 'See your household and its members.',
    ],
    [
        'title' => 'Products', 'path' => 'products/', 'icon' => 'bi-box-seam',
        'roles' => ['owner', 'member'],
        'owner'  => 'Add and organise the products your household buys.',
        'member' => 'Browse the household product catalog.',
    ],
    [
        'title' => 'Budgets', 'path' => 'budgets/', 'icon' => 'bi-wallet2',
        'roles' => ['owner', 'member'],
        'owner'  => 'Create budgets and record manual expenses.',
        'member' => 'See the household budgets.',
    ],
    [
        'title' => 'Grocery Lists', 'path' => 'lists/', 'icon' => 'bi-list-check',
        'roles' => ['owner', 'member'],
        'owner'  => 'Create grocery lists and assign a shopper.',
        'member' => 'View the lists shared with you.',
    ],
    [
        'title' => 'Shopping', 'path' => 'shopping/', 'icon' => 'bi-cart3',
        'roles' => ['member'],                       // shoppers only (same rule as the sidebar)
        'owner'  => '',
        'member' => 'Open a list assigned to you and confirm your purchase.',
    ],
    [
        'title' => 'Reports & Pantry', 'path' => 'reports/', 'icon' => 'bi-bar-chart-line',
        'roles' => ['owner', 'member'],
        'owner'  => 'Review spending, price history and manage the pantry.',
        'member' => 'Review spending, price history and the pantry.',
    ],
];

$firstName = explode(' ', trim((string) $user['full_name']))[0] ?: $user['full_name'];
$hour      = (int) date('G');
$greeting  = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

/* ===================== DISPLAY ===================== */
$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<?php if ($household === null): ?>

    <!-- ========== User has no household yet ========== -->
    <section class="hero-card mb-4" aria-labelledby="welcome-title">
        <div class="d-flex flex-column gap-3">
            <span class="hero-eyebrow"><?= e($greeting) ?></span>
            <h1 id="welcome-title" class="page-title mb-0 text-balance">Welcome, <?= e($firstName) ?>! Let&apos;s set up your household.</h1>
            <p class="hero-lead mb-0">
                A household is where your products, budgets and grocery lists live.
                Create your own household to become its Owner, or join one with an invite code
                to become a Member who goes shopping.
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-accent" href="<?= e(url('households/')) ?>">
                    <i class="bi bi-house-add" aria-hidden="true"></i> Create or join a household
                </a>
            </div>
        </div>
        <div class="hero-art">
            <img src="<?= e(url('assets/img/hero-basket.png')) ?>" alt="" width="220" height="220">
        </div>
    </section>

<?php else: ?>

    <!-- ========== Hero ========== -->
    <section class="hero-card mb-4" aria-labelledby="welcome-title">
        <div class="d-flex flex-column gap-3">
            <span class="hero-eyebrow"><?= e($greeting) ?></span>
            <div>
                <h1 id="welcome-title" class="page-title mb-2">Welcome, <?= e($firstName) ?>!</h1>
                <p class="hero-lead mb-0">
                    <?php if ($isOwner): ?>
                        You are the <strong class="text-white">Household Owner</strong>. Set up products and budgets,
                        build grocery lists, and assign a household member to do the shopping.
                    <?php else: ?>
                        You are a <strong class="text-white">Household Member</strong>. Open the lists
                        assigned to you, buy the items, and confirm your purchase.
                    <?php endif; ?>
                </p>
            </div>

            <div class="hero-meta">
                <span><i class="bi bi-house-heart" aria-hidden="true"></i> <?= e($household['household_name']) ?></span>
                <?php if (!empty($household['city'])): ?>
                    <span><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($household['city']) ?></span>
                <?php endif; ?>
                <span><i class="bi bi-people" aria-hidden="true"></i> <?= e((string) $memberCount) ?> member<?= $memberCount === 1 ? '' : 's' ?></span>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($isOwner): ?>
                    <a class="btn btn-accent" href="<?= e(url('lists/')) ?>">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> New grocery list
                    </a>
                    <a class="btn btn-outline-light" href="<?= e(url('products/')) ?>">
                        <i class="bi bi-box-seam" aria-hidden="true"></i> Products
                    </a>
                <?php else: ?>
                    <a class="btn btn-accent" href="<?= e(url('shopping/')) ?>">
                        <i class="bi bi-cart3" aria-hidden="true"></i>
                        <?= $listCounts['ready'] > 0 ? 'Start shopping' : 'My shopping lists' ?>
                    </a>
                <?php endif; ?>

                <?php if ($isOwner && $inviteCode !== null): ?>
                    <span class="invite-pill">
                        <span class="small">Invite code</span>
                        <code><?= e($inviteCode) ?></code>
                        <button type="button" class="btn btn-sm btn-link text-white p-0" style="min-height:0"
                                data-copy="<?= e($inviteCode) ?>" aria-label="Copy invite code">
                            <i class="bi bi-copy" aria-hidden="true"></i>
                        </button>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="hero-art">
            <img src="<?= e(url('assets/img/hero-basket.png')) ?>" alt="" width="220" height="220">
        </div>
    </section>

    <!-- ========== Switch household (only if the user has several) ========== -->
    <?php if (count($households) > 1): ?>
        <form method="post" action="<?= e(url('dashboard.php')) ?>"
              class="card card-body flex-row flex-wrap align-items-center gap-2 mb-4">
            <?= csrf_field() ?>
            <span class="icon-tile icon-tile-sm" aria-hidden="true"><i class="bi bi-arrow-left-right"></i></span>
            <label for="household_id" class="form-label mb-0 me-1">Switch household</label>
            <select name="household_id" id="household_id" class="form-select w-auto">
                <?php foreach ($households as $h): ?>
                    <option value="<?= e((string) $h['household_id']) ?>"
                        <?= selected_attr($household['household_id'], $h['household_id']) ?>>
                        <?= e($h['household_name']) ?> (<?= e(ucfirst($h['role'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-outline-primary">Switch</button>
        </form>
    <?php endif; ?>

    <!-- ========== Summary ========== -->
    <h2 class="visually-hidden">Household summary</h2>
    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-6">
            <a class="stat-card budget-meter" href="<?= e(url('budgets/')) ?>">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="stat-label">Active budget</span>
                    <span class="icon-tile icon-tile-sm" aria-hidden="true"><i class="bi bi-wallet2"></i></span>
                </div>
                <?php if ((int) $budgetSummary['budget_count'] === 0): ?>
                    <div class="stat-value">&mdash;</div>
                    <div class="stat-foot">No active budget yet<?= $isOwner ? '. Create one to start tracking.' : '.' ?></div>
                <?php else: ?>
                    <div class="d-flex flex-wrap align-items-baseline gap-2">
                        <span class="stat-value"><?= e(format_money($budgetSpent)) ?></span>
                        <span class="text-muted small">spent of <?= e(format_money($budgetTotal)) ?></span>
                    </div>
                    <div class="progress" role="progressbar" aria-label="Budget used"
                         aria-valuenow="<?= (int) min(100, $budgetPercent) ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar <?= e($budgetState) ?>" style="width: <?= e((string) min(100, $budgetPercent)) ?>%"></div>
                    </div>
                    <div class="d-flex justify-content-between stat-foot">
                        <span><?= number_format($budgetPercent, 0) ?>% used</span>
                        <span class="<?= $budgetLeft < 0 ? 'text-danger fw-semibold' : '' ?>">
                            <?= $budgetLeft < 0 ? 'Over by ' . e(format_money(abs($budgetLeft))) : e(format_money($budgetLeft)) . ' left' ?>
                        </span>
                    </div>
                <?php endif; ?>
            </a>
        </div>

        <div class="col-6 col-lg-3">
            <a class="stat-card" href="<?= e(url($isOwner ? 'lists/' : 'shopping/')) ?>">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="stat-label"><?= $isOwner ? 'Open lists' : 'Ready to shop' ?></span>
                    <span class="icon-tile icon-tile-sm is-lime" aria-hidden="true"><i class="bi bi-list-check"></i></span>
                </div>
                <div class="stat-value"><?= e((string) ($isOwner ? $openLists : $listCounts['ready'])) ?></div>
                <div class="stat-foot">
                    <?php if ($isOwner): ?>
                        <?= e((string) $listCounts['ready']) ?> ready &middot; <?= e((string) $listCounts['draft']) ?> draft
                    <?php else: ?>
                        <?= e((string) $listCounts['completed']) ?> completed
                    <?php endif; ?>
                </div>
            </a>
        </div>

        <div class="col-6 col-lg-3">
            <a class="stat-card" href="<?= e(url('reports/?tab=pantry')) ?>">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="stat-label">Low stock</span>
                    <span class="icon-tile icon-tile-sm is-orange" aria-hidden="true"><i class="bi bi-exclamation-triangle"></i></span>
                </div>
                <div class="stat-value"><?= e((string) (int) $pantrySummary['low']) ?></div>
                <div class="stat-foot">
                    <?= e((string) (int) $pantrySummary['expiring']) ?> expiring within 7 days
                </div>
            </a>
        </div>
    </div>

    <div class="row g-4">
        <!-- ========== Modules for this role ========== -->
        <div class="col-12 col-xl-7">
            <section class="card h-100" aria-labelledby="tools-title">
                <div class="card-body p-4">
                    <div class="section-head">
                        <h2 id="tools-title" class="h5"><?= $isOwner ? 'Owner tools' : 'Member tools' ?></h2>
                    </div>
                    <div class="row g-3">
                        <?php foreach ($modules as $module): ?>
                            <?php if (!in_array($role, $module['roles'], true)) { continue; } ?>
                            <div class="col-sm-6">
                                <a class="module-tile" href="<?= e(url($module['path'])) ?>">
                                    <span class="icon-tile" aria-hidden="true"><i class="bi <?= e($module['icon']) ?>"></i></span>
                                    <span>
                                        <span class="module-title d-block"><?= e($module['title']) ?></span>
                                        <span class="module-desc d-block"><?= e($isOwner ? $module['owner'] : $module['member']) ?></span>
                                    </span>
                                    <i class="bi bi-arrow-right module-arrow" aria-hidden="true"></i>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        </div>

        <!-- ========== Recent purchases ========== -->
        <div class="col-12 col-xl-5">
            <section class="card h-100" aria-labelledby="recent-title">
                <div class="card-body p-4">
                    <div class="section-head">
                        <h2 id="recent-title" class="h5">Recent purchases</h2>
                        <a class="small fw-semibold" href="<?= e(url('reports/?tab=purchases')) ?>">View all</a>
                    </div>

                    <?php if (!$recentPurchases): ?>
                        <div class="empty-state">
                            <span class="icon-tile icon-tile-lg" aria-hidden="true"><i class="bi bi-receipt"></i></span>
                            <p class="fw-semibold mb-0">No purchases yet</p>
                            <p class="text-muted small mb-0">Confirmed shopping trips will show up here.</p>
                        </div>
                    <?php else: ?>
                        <ul class="activity-list">
                            <?php foreach ($recentPurchases as $purchase): ?>
                                <li>
                                    <span class="icon-tile icon-tile-sm" aria-hidden="true"><i class="bi bi-bag-check"></i></span>
                                    <div class="flex-grow-1" style="min-width:0">
                                        <a class="fw-semibold text-decoration-none text-reset d-block text-truncate"
                                           href="<?= e(url('reports/purchase.php?id=' . (int) $purchase['purchase_id'])) ?>">
                                            <?= e($purchase['store_name']) ?>
                                        </a>
                                        <span class="small text-muted">
                                            <?= e(format_date($purchase['purchase_date'])) ?> &middot; <?= e($purchase['shopper']) ?>
                                        </span>
                                    </div>
                                    <span class="fw-semibold money"><?= e(format_money($purchase['total_amount'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
