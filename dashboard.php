<?php
/**
 * SulAIt! - dashboard.php
 * Phase 5: Role-aware dashboard.
 * Location: C:\xampp\htdocs\sulait\dashboard.php
 *
 * Roles live in household_members (not in users). The role shown here is the
 * user's role in their ACTIVE household: 'owner' (Actor 1) or 'member' (Actor 2,
 * the shopper).
 *
 * The dashboard focuses on household context and module navigation; detailed spending and inventory information lives in Reports.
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

$memberCount = 0;
$inviteCode  = null;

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
}

/* ===================== MODULES ===================== */
/*
 * One entry per module. Set 'built' => true when that phase is finished and
 * its card turns into a working link automatically.
 * 'roles' = who sees the card. 'owner' / 'member' = the text for that role.
 */
$modules = [
    [
        'title' => 'Household',
        'path'  => 'households/',
        'built' => true,
        'roles' => ['owner', 'member'],
        'owner'  => 'Manage your household, members and invite code.',
        'member' => 'See your household and its members.',
    ],
    [
        'title' => 'Products',
        'path'  => 'products/',
        'built' => true,
        'roles' => ['owner', 'member'],
        'owner'  => 'Add and organise the products your household buys.',
        'member' => 'Browse the household product catalog.',
    ],
    [
        'title' => 'Budgets',
        'path'  => 'budgets/',
        'built' => true,
        'roles' => ['owner', 'member'],
        'owner'  => 'Create budgets and record manual expenses.',
        'member' => 'See the household budgets.',
    ],
    [
        'title' => 'Grocery Lists',
        'path'  => 'lists/',
        'built' => true,
        'roles' => ['owner', 'member'],
        'owner'  => 'Create grocery lists and assign a shopper.',
        'member' => 'View the lists shared with you.',
    ],
    [
        'title' => 'Shopping',
        'path'  => 'shopping/',
        'built' => true,
        'roles' => ['member'],                       // shoppers only (same rule as the navbar)
        'owner'  => '',
        'member' => 'Open a list assigned to you and confirm your purchase.',
    ],
    [
        'title' => 'Reports',
        'path'  => 'reports/',
        'built' => true,
        'roles' => ['owner', 'member'],
        'owner'  => 'Review spending, price history and manage the pantry.',
        'member' => 'Review spending, price history and the pantry.',
    ],
];

/* ===================== DISPLAY ===================== */
$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<section class="dashboard-hero">
    <div><span class="dashboard-eyebrow">YOUR HOUSEHOLD WORKSPACE</span><h1>Welcome back, <?= e($user['full_name']) ?>.</h1><p>Everything you need to plan and manage your household groceries, in one place.</p></div>
    <?php if ($household !== null): ?><div class="dashboard-role-pill"><span class="dashboard-role-dot"></span><?= e(ucfirst($role)) ?> workspace</div><?php endif; ?>
</section>

<?php if ($household === null): ?>

    <!-- ========== User has no household yet ========== -->
    <section class="dashboard-first-step">
        <div class="dashboard-first-icon">01</div>
        <div class="dashboard-first-copy"><span class="dashboard-eyebrow">LET’S GET YOU STARTED</span><h2>First, set up your household.</h2><p>Your household is the shared space for products, budgets, and grocery lists. You can create a new one as the Owner or join an existing one with an invite code.</p></div>
        <a class="btn btn-primary" href="<?= e(url('households/')) ?>">Set up household <span aria-hidden="true">→</span></a>
    </section>

<?php else: ?>

    <!-- ========== Household summary ========== -->
    <div class="card mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="auth-kicker mb-2">Your household</div>
                    <h2 class="h4 mb-1">
                        <?= e($household['household_name']) ?>
                        <?= status_badge((string) $role) ?>
                    </h2>
                    <?php if (!empty($household['city'])): ?>
                        <div class="text-muted"><?= e($household['city']) ?></div>
                    <?php endif; ?>
                    <div class="household-meta mt-2"><span><?= e((string) $memberCount) ?> member<?= $memberCount === 1 ? '' : 's' ?></span></div>
                </div>

                <?php if ($isOwner && $inviteCode !== null): ?>
                    <div class="text-md-end"><div class="text-muted small mb-2">Invite code · share with your shopper</div><div class="invite-code"><code class="fs-5"><?= e($inviteCode) ?></code></div></div>
                <?php endif; ?>
            </div>

            <hr>

            <div class="dashboard-household-next">
                <span class="dashboard-next-icon">→</span>
                <p class="mb-0"><?php if ($isOwner): ?><strong>Your next step:</strong> Add your household products and budget, then create a grocery list and assign a Member to shop.<?php else: ?><strong>Your next step:</strong> Open Shopping to view the list assigned to you, record what you bought, and confirm the purchase.<?php endif; ?></p>
            </div>
        </div>
    </div>

    <!-- ========== Switch household (only if the user has several) ========== -->
    <?php if (count($households) > 1): ?>
        <form method="post" action="<?= e(url('dashboard.php')) ?>"
              class="row g-2 align-items-center mb-4 dashboard-switch">
            <?= csrf_field() ?>
            <div class="col-auto">
                <label for="household_id" class="col-form-label">Switch household:</label>
            </div>
            <div class="col-auto">
                <select name="household_id" id="household_id" class="form-select">
                    <?php foreach ($households as $h): ?>
                        <option value="<?= e((string) $h['household_id']) ?>"
                            <?= selected_attr($household['household_id'], $h['household_id']) ?>>
                            <?= e($h['household_name']) ?> (<?= e(ucfirst($h['role'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-outline-primary">Switch</button>
            </div>
        </form>
    <?php endif; ?>

    <!-- ========== Modules for this role ========== -->
    <div class="dashboard-section-heading"><div><span class="dashboard-eyebrow">YOUR TOOLS</span><h2><?= $isOwner ? 'Manage your household' : 'Your shopping workspace' ?></h2><p><?= $isOwner ? 'Choose a section below. Each card explains what you can do next.' : 'Your assigned shopping tasks and household information are ready here.' ?></p></div><span class="dashboard-section-hint">Select any card to open it</span></div>

    <div class="row g-3">
        <?php foreach ($modules as $module): ?>
            <?php if (!in_array($role, $module['roles'], true)) { continue; } ?>
            <div class="col-sm-6 col-lg-4">
                <div class="card module-card h-100">
                    <div class="card-body d-flex flex-column">
                        <span class="module-icon" aria-hidden="true"><?php
                            $moduleIcons = ['Household' => '⌂', 'Products' => '▦', 'Budgets' => '₱', 'Grocery Lists' => '☷', 'Shopping' => '✓', 'Reports' => '▤'];
                            echo e($moduleIcons[$module['title']] ?? '•');
                        ?></span>
                        <h3 class="h6 mb-2">
                            <?= e($module['title']) ?>
                            <?php if (!$module['built']): ?>
                                <span class="badge text-bg-secondary ms-1">Coming soon</span>
                            <?php endif; ?>
                        </h3>
                        <p class="text-muted small flex-grow-1">
                            <?= e($isOwner ? $module['owner'] : $module['member']) ?>
                        </p>

                        <?php if ($module['built']): ?>
                            <a class="dashboard-module-link" href="<?= e(url($module['path'])) ?>">Open section <span aria-hidden="true">→</span></a>
                        <?php else: ?>
                            <span class="btn btn-outline-secondary btn-sm align-self-start disabled"
                                  aria-disabled="true">Not available yet</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
