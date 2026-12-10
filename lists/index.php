<?php
/**
 * SulAIt! - lists/index.php
 * Phase 9: Grocery List Management
 * Phase 11: Delete button (with confirmation) for draft/cancelled lists.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$household = require_active_household();
$householdId = (int) $household['household_id'];
$userId = current_user_id();
$isOwner = $household['role'] === 'owner';

$budgets = [];
$members = [];
$lists = [];

try {
    if ($isOwner) {
        $stmt = $pdo->prepare("SELECT budget_id, budget_name, amount, status
            FROM budgets
            WHERE household_id = :household_id
            ORDER BY CASE WHEN status = 'active' THEN 0 ELSE 1 END, period_start DESC, budget_name");
        $stmt->execute([':household_id' => $householdId]);
        $budgets = $stmt->fetchAll();

        $stmt = $pdo->prepare("SELECT hm.user_id, u.full_name
            FROM household_members hm
            JOIN users u ON u.user_id = hm.user_id
            WHERE hm.household_id = :household_id
              AND hm.role = 'member'
              AND hm.user_id <> :owner_id
            ORDER BY u.full_name");
        $stmt->execute([':household_id' => $householdId, ':owner_id' => $userId]);
        $members = $stmt->fetchAll();
    }

    $sql = "SELECT l.list_id, l.list_name, l.status, l.created_at,
                   b.budget_name, b.amount AS budget_amount,
                   shopper.full_name AS shopper_name,
                   (SELECT COUNT(*) FROM grocery_list_items gi
                     WHERE gi.list_id = l.list_id) AS item_count,
                   (SELECT COALESCE(SUM(gi.planned_qty * gi.estimated_price), 0)
                      FROM grocery_list_items gi
                     WHERE gi.list_id = l.list_id
                       AND gi.estimated_price IS NOT NULL) AS estimated_total
            FROM grocery_lists l
            JOIN budgets b ON b.budget_id = l.budget_id
            LEFT JOIN users shopper ON shopper.user_id = l.assigned_shopper_id
            WHERE l.household_id = :household_id";
    $params = [':household_id' => $householdId];

    if (!$isOwner) {
        $sql .= " AND l.assigned_shopper_id = :shopper_id";
        $params[':shopper_id'] = $userId;
    }
    $sql .= " ORDER BY l.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $lists = $stmt->fetchAll();

} catch (PDOException $ex) {
    log_exception($ex, 'load grocery lists');
    flash_error('Grocery lists could not be loaded.');
}

$pageTitle = 'Grocery Lists';
$activeNav = 'lists';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Grocery Lists</h1>
        <p class="text-muted mb-0">Plan household groceries and keep spending within budget.</p>
    </div>
    <?= status_badge((string) $household['role']) ?>
</div>

<?php if ($isOwner): ?>
<div class="card mb-4">
    <div class="card-body p-4">
        <h2 class="h5">Create a Grocery List</h2>
        <p class="text-muted small">Choose an active household budget. You can add products and assign a shopper after creating the list.</p>

        <?php if (empty($budgets)): ?>
            <div class="alert alert-warning mb-0">Create an active household budget before creating a grocery list.</div>
        <?php else: ?>
        <form method="post" action="<?= e(url('lists/process.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_list">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="list_name" class="form-label">List Name</label>
                    <input class="form-control" type="text" id="list_name" name="list_name"
                           maxlength="100" value="<?= e(old('list_name')) ?>"
                           placeholder="e.g. Weekly Grocery Shopping" required>
                </div>
                <div class="col-md-6">
                    <label for="budget_id" class="form-label">Household Budget</label>
                    <select class="form-select" id="budget_id" name="budget_id" required>
                        <option value="">Select a budget</option>
                        <?php foreach ($budgets as $budget): ?>
                            <option value="<?= e($budget['budget_id']) ?>"
                                <?= selected_attr(old('budget_id'), $budget['budget_id']) ?>>
                                <?= e($budget['budget_name']) ?> — <?= e(format_money($budget['amount'])) ?> (<?= e(ucfirst($budget['status'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button class="btn btn-primary mt-3" type="submit">Create Grocery List</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php else: ?>
<div class="alert alert-info mb-4">
    These are the grocery lists assigned to you. You can open a ready list to review its items.
</div>
<?php endif; ?>

<div class="card">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 mb-0"><?= $isOwner ? 'Household Lists' : 'Lists Assigned to Me' ?></h2>
            <span class="text-muted small"><?= count($lists) ?> list<?= count($lists) === 1 ? '' : 's' ?></span>
        </div>

        <?php if (!$lists): ?>
            <div class="text-center py-5">
                <h3 class="h6">No grocery lists yet</h3>
                <p class="text-muted mb-0"><?= $isOwner ? 'Create your first grocery list above.' : 'Your Household Owner has not assigned a list to you yet.' ?></p>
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
                        <th>Shopper</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lists as $list): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($list['list_name']) ?></td>
                        <td>
                            <?= e($list['budget_name']) ?>
                            <div class="small text-muted"><?= e(format_money($list['budget_amount'])) ?></div>
                        </td>
                        <td><?= e((string) $list['item_count']) ?></td>
                        <td><?= e(format_money($list['estimated_total'])) ?></td>
                        <td><?= e($list['shopper_name'] ?? 'Not assigned') ?></td>
                        <td><?= status_badge($list['status']) ?></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary"
                               href="<?= e(url('lists/view.php?id=' . (int) $list['list_id'])) ?>">View</a>

                            <?php if ($isOwner && in_array($list['status'], ['draft', 'cancelled'], true)): ?>
                                <!-- Phase 11: delete (POST + CSRF + confirmation) -->
                                <form method="post" action="<?= e(url('lists/process.php')) ?>" class="d-inline"
                                      data-confirm="<?= e('Delete the grocery list "' . $list['list_name'] . '" and all of its items? This cannot be undone.') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_list">
                                    <input type="hidden" name="list_id" value="<?= e((int) $list['list_id']) ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                </form>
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
