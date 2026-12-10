<?php
/**
 * SulAIt! - shopping/index.php
 * Phase 12: Shopper workflow - lists assigned to the logged-in shopper.
 *
 * Only a Household Member (Actor 2) sees this page, and only the lists
 * where assigned_shopper_id is their own user ID.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

/* ===================== AUTHORIZATION ===================== */

$household   = require_active_household();
$householdId = (int) $household['household_id'];
$userId      = (int) current_user_id();

// The role belongs to the ACTIVE household. Owners do not shop.
if ($household['role'] !== 'member') {
    abort(
        403,
        'The shopping pages are for Household Members who are assigned a list. '
        . 'If you are a member of another household, switch to it on the Dashboard.'
    );
}

/* ===================== LOAD MY ASSIGNED LISTS ===================== */

$lists = [];

try {
    $stmt = $pdo->prepare(
        "SELECT l.list_id, l.list_name, l.status, l.created_at,
                b.budget_name, b.amount AS budget_amount,
                owner.full_name AS owner_name,
                (SELECT COUNT(*) FROM grocery_list_items gi
                  WHERE gi.list_id = l.list_id) AS item_count,
                (SELECT COALESCE(SUM(gi.planned_qty * gi.estimated_price), 0)
                   FROM grocery_list_items gi
                  WHERE gi.list_id = l.list_id
                    AND gi.estimated_price IS NOT NULL) AS estimated_total
           FROM grocery_lists l
           JOIN budgets b ON b.budget_id = l.budget_id
           JOIN users owner ON owner.user_id = l.created_by
          WHERE l.household_id = :household_id
            AND l.assigned_shopper_id = :user_id
            AND l.status IN ('ready', 'completed')
          ORDER BY CASE WHEN l.status = 'ready' THEN 0 ELSE 1 END,
                   l.created_at DESC"
    );
    $stmt->execute([
        ':household_id' => $householdId,
        ':user_id'      => $userId,
    ]);
    $lists = $stmt->fetchAll();
} catch (PDOException $ex) {
    log_exception($ex, 'load shopper lists');
    flash_error('Your shopping lists could not be loaded. Please try again.');
}

/* ===================== PAGE DISPLAY ===================== */

$pageTitle = 'Shopping';
$activeNav = 'shopping';

require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="auth-kicker mb-1">Your next grocery trip</div><h1 class="page-title mb-1">My Shopping Lists</h1>
        <p class="text-muted mb-0">
            Grocery lists that
            <?= e($household['household_name']) ?>
            has assigned to you.
        </p>
    </div>
    <?= status_badge('member') ?>
</div>

<div class="card">
    <div class="card-body p-4">

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 mb-0">Assigned to Me</h2>
            <span class="text-muted small">
                <?= count($lists) ?> list<?= count($lists) === 1 ? '' : 's' ?>
            </span>
        </div>

        <?php if (empty($lists)): ?>

            <div class="list-empty"><div class="list-empty-mark" aria-hidden="true">✓</div><h3 class="h6">No lists to shop for yet</h3>
                <p class="text-muted mb-0">
                    When your Household Owner assigns a list to you and marks it
                    ready, it will appear here.
                </p>
            </div>

        <?php else: ?>

            <div class="list-grid">
                <?php foreach ($lists as $list): ?>
                    <?php $listId = (int) $list['list_id']; $hasDraft = isset($_SESSION['shopping_drafts'][$listId]); ?>
                    <article class="grocery-list-card shopping-list-card <?= $list['status'] === 'completed' ? 'is-completed' : '' ?>">
                        <div class="list-card-body">
                            <div class="list-card-top">
                                <div><h3 class="list-card-title"><?= e($list['list_name']) ?></h3><div class="small text-muted mt-1">Prepared by <?= e($list['owner_name']) ?></div></div>
                                <?= status_badge($list['status']) ?>
                            </div>
                            <div class="list-card-budget"><span class="small text-muted">Estimated total</span><strong><?= e(format_money($list['estimated_total'])) ?></strong><span class="small text-muted">Budget: <?= e($list['budget_name']) ?> · <?= e(format_money($list['budget_amount'])) ?></span></div>
                            <div class="list-card-meta">
                                <div>Items<strong><?= e((string) $list['item_count']) ?></strong></div>
                                <div>List created<strong><?= e(format_date($list['created_at'])) ?></strong></div>
                            </div>
                            <?php if ($hasDraft && $list['status'] === 'ready'): ?><div class="mb-3"><span class="shopping-draft-note">Draft saved · continue where you left off</span></div><?php endif; ?>
                            <div class="list-card-actions">
                                <?php if ($list['status'] === 'ready'): ?>
                                    <a class="btn btn-primary shopping-start" href="<?= e(url('shopping/record.php?id=' . $listId)) ?>"><?= $hasDraft ? 'Continue Shopping' : 'Start Shopping' ?></a>
                                <?php else: ?>
                                    <a class="btn btn-outline-success shopping-start" href="<?= e(url('shopping/record.php?id=' . $listId)) ?>">View Receipt</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>

    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>