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
        <h1 class="page-title mb-1">My Shopping Lists</h1>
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

            <div class="text-center py-5">
                <h3 class="h6">No lists to shop for yet</h3>
                <p class="text-muted mb-0">
                    When your Household Owner assigns a list to you and marks it
                    ready, it will appear here.
                </p>
            </div>

        <?php else: ?>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>List</th>
                            <th>Budget</th>
                            <th>Items</th>
                            <th>Estimated Total</th>
                            <th>Created By</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($lists as $list): ?>
                        <?php
                        $listId   = (int) $list['list_id'];
                        $hasDraft = isset($_SESSION['shopping_drafts'][$listId]);
                        ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= e($list['list_name']) ?>
                                <?php if ($hasDraft && $list['status'] === 'ready'): ?>
                                    <span class="badge text-bg-info ms-1">Draft entered</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($list['budget_name']) ?>
                                <div class="small text-muted">
                                    <?= e(format_money($list['budget_amount'])) ?>
                                </div>
                            </td>
                            <td><?= e((string) $list['item_count']) ?></td>
                            <td><?= e(format_money($list['estimated_total'])) ?></td>
                            <td><?= e($list['owner_name']) ?></td>
                            <td><?= status_badge($list['status']) ?></td>
                            <td class="text-end">
                                <?php if ($list['status'] === 'ready'): ?>
                                    <a class="btn btn-sm btn-primary"
                                       href="<?= e(url('shopping/record.php?id=' . $listId)) ?>">
                                        <?= $hasDraft ? 'Continue Shopping' : 'Start Shopping' ?>
                                    </a>
                                <?php else: ?>
                                    <a class="btn btn-sm btn-outline-success"
                                       href="<?= e(url('shopping/record.php?id=' . $listId)) ?>">
                                        View Receipt
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>