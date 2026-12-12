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

<?php
$readyCount = 0;
$completedCount = 0;
foreach ($lists as $shoppingList) {
    if ($shoppingList['status'] === 'ready') {
        $readyCount++;
    } elseif ($shoppingList['status'] === 'completed') {
        $completedCount++;
    }
}
?>

<section class="shopping-workspace">
    <header class="shopping-page-hero">
        <div>
            <span class="shopping-page-eyebrow">YOUR NEXT GROCERY TRIP</span>
            <h1 class="page-title">Shopping</h1>
            <p>Stay on track with the grocery lists assigned to you in <strong><?= e($household['household_name']) ?></strong>.</p>
        </div>
        <div class="shopping-role-chip"><?= status_badge('member') ?><span>Household shopper</span></div>
    </header>

    <div class="shopping-overview" aria-label="Shopping list summary">
        <article class="shopping-overview-card is-ready">
            <span class="shopping-overview-icon" aria-hidden="true">↗</span>
            <div><span>Ready to shop</span><strong><?= $readyCount ?></strong></div>
        </article>
        <article class="shopping-overview-card">
            <span class="shopping-overview-icon" aria-hidden="true">✓</span>
            <div><span>Completed</span><strong><?= $completedCount ?></strong></div>
        </article>
        <article class="shopping-overview-card">
            <span class="shopping-overview-icon" aria-hidden="true">▤</span>
            <div><span>All assigned lists</span><strong><?= count($lists) ?></strong></div>
        </article>
    </div>

    <section class="shopping-assigned-section" aria-labelledby="shopping-assigned-title">
        <div class="shopping-section-heading">
            <div>
                <span class="shopping-page-eyebrow">YOUR TASKS</span>
                <h2 id="shopping-assigned-title">Assigned to me</h2>
                <p>Lists prepared by your Household Owner.</p>
            </div>
            <span class="shopping-list-count"><?= count($lists) ?> <?= count($lists) === 1 ? 'list' : 'lists' ?></span>
        </div>

        <?php if (empty($lists)): ?>
            <div class="shopping-empty-state">
                <span class="shopping-empty-icon" aria-hidden="true">✓</span>
                <h3>You're all caught up</h3>
                <p>There are no grocery lists assigned to you yet. When your Household Owner assigns a list and marks it ready, it will appear here.</p>
            </div>
        <?php else: ?>
            <div class="shopping-list-grid">
                <?php foreach ($lists as $list): ?>
                    <?php $listId = (int) $list['list_id']; $hasDraft = isset($_SESSION['shopping_drafts'][$listId]); ?>
                    <article class="shopping-task-card <?= $list['status'] === 'completed' ? 'is-completed' : 'is-ready' ?>">
                        <div class="shopping-task-top">
                            <span class="shopping-task-status <?= $list['status'] === 'completed' ? 'is-completed' : 'is-ready' ?>">
                                <span aria-hidden="true"><?= $list['status'] === 'completed' ? '✓' : '●' ?></span>
                                <?= $list['status'] === 'completed' ? 'Completed' : 'Ready to shop' ?>
                            </span>
                            <?php if ($hasDraft && $list['status'] === 'ready'): ?>
                                <span class="shopping-draft-note">Draft saved</span>
                            <?php endif; ?>
                        </div>

                        <h3><?= e($list['list_name']) ?></h3>
                        <p class="shopping-task-owner">Prepared by <?= e($list['owner_name']) ?></p>

                        <div class="shopping-task-budget">
                            <span>Estimated list total</span>
                            <strong><?= e(format_money($list['estimated_total'])) ?></strong>
                            <small><?= e($list['budget_name']) ?> · Budget <?= e(format_money($list['budget_amount'])) ?></small>
                        </div>

                        <div class="shopping-task-meta">
                            <div><span>Items</span><strong><?= e((string) $list['item_count']) ?></strong></div>
                            <div><span>Created</span><strong><?= e(format_date($list['created_at'])) ?></strong></div>
                        </div>

                        <a class="btn <?= $list['status'] === 'ready' ? 'btn-primary' : 'btn-outline-primary' ?> shopping-task-action"
                           href="<?= e(url('shopping/record.php?id=' . $listId)) ?>">
                            <?php if ($list['status'] === 'ready'): ?>
                                <?= $hasDraft ? 'Continue Shopping' : 'Start Shopping' ?>
                                <span aria-hidden="true">→</span>
                            <?php else: ?>
                                View Receipt <span aria-hidden="true">→</span>
                            <?php endif; ?>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>