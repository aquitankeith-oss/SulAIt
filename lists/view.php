<?php
/**
 * SulAIt! - lists/view.php
 * Grocery list details, item planning and shopper assignment.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$household = require_active_household();
$householdId = (int) $household['household_id'];
$userId = current_user_id();
$isOwner = $household['role'] === 'owner';
$listId = get_int('id');

if ($listId === null) {
    abort(404);
}

$stmt = $pdo->prepare("SELECT l.list_id, l.household_id, l.budget_id, l.created_by,
                              l.assigned_shopper_id, l.list_name, l.status, l.created_at,
                              b.budget_name, b.amount AS budget_amount,
                              creator.full_name AS owner_name,
                              shopper.full_name AS shopper_name
                       FROM grocery_lists l
                       JOIN budgets b ON b.budget_id = l.budget_id
                       JOIN users creator ON creator.user_id = l.created_by
                       LEFT JOIN users shopper ON shopper.user_id = l.assigned_shopper_id
                       WHERE l.list_id = :list_id AND l.household_id = :household_id
                       LIMIT 1");
$stmt->execute([':list_id' => $listId, ':household_id' => $householdId]);
$list = $stmt->fetch();

if (!$list) {
    abort(404);
}

// Owners can view every list in their household. Members can only view lists assigned to them.
if (!$isOwner && (int) ($list['assigned_shopper_id'] ?? 0) !== $userId) {
    abort(404);
}

$stmt = $pdo->prepare("SELECT i.list_item_id, i.product_id, i.planned_qty,
                              i.estimated_price, i.priority, i.item_status,
                              p.product_name, p.default_unit
                       FROM grocery_list_items i
                       JOIN products p ON p.product_id = i.product_id
                       WHERE i.list_id = :list_id
                       ORDER BY CASE WHEN i.priority = 'essential' THEN 0 ELSE 1 END,
                                p.product_name");
$stmt->execute([':list_id' => $listId]);
$items = $stmt->fetchAll();

$estimatedTotal = 0.0;
$unpricedCount = 0;
foreach ($items as $item) {
    if ($item['estimated_price'] === null) {
        $unpricedCount++;
    } else {
        $estimatedTotal += (float) $item['planned_qty'] * (float) $item['estimated_price'];
    }
}
$remainingBudget = (float) $list['budget_amount'] - $estimatedTotal;

// Pantry lookup for the already-have-it warning on each planned grocery item.
$pantryLookupStmt = $pdo->prepare(
    "SELECT product_id, quantity, storage_location, expiry_date
       FROM pantry_items
      WHERE household_id = :household_id"
);
$pantryLookupStmt->execute([':household_id' => $householdId]);
$pantryByProduct = [];
foreach ($pantryLookupStmt->fetchAll() as $pantryRow) {
    $pantryByProduct[(int) $pantryRow['product_id']] = $pantryRow;
}

$products = [];
$members = [];
$restockSuggestions = [];
if ($isOwner && $list['status'] === 'draft') {
    $stmt = $pdo->prepare("SELECT product_id, product_name, default_unit
                           FROM products
                           WHERE household_id = :household_id AND is_active = 1
                           ORDER BY product_name");
    $stmt->execute([':household_id' => $householdId]);
    $products = $stmt->fetchAll();

    // Explainable restock suggestions: products bought repeatedly by this
    // household that are missing from the pantry or at/below reorder level.
    // These are historical-data rules, not output from an AI model.
    $suggestionStmt = $pdo->prepare(
        "SELECT p.product_id, p.product_name, p.default_unit,
                ROUND(AVG(pi.quantity), 2) AS suggested_qty,
                ROUND(AVG(pi.unit_price), 2) AS suggested_price,
                COUNT(DISTINCT pu.purchase_id) AS purchase_count,
                MAX(pu.purchase_date) AS last_purchased
           FROM products p
           JOIN purchase_items pi ON pi.product_id = p.product_id
           JOIN purchases pu
             ON pu.purchase_id = pi.purchase_id
            AND pu.household_id = p.household_id
           LEFT JOIN pantry_items pantry
             ON pantry.product_id = p.product_id
            AND pantry.household_id = p.household_id
          WHERE p.household_id = :household_id
            AND p.is_active = 1
            AND (pantry.pantry_id IS NULL OR pantry.quantity <= pantry.reorder_level)
            AND NOT EXISTS (
                SELECT 1
                  FROM grocery_list_items existing_item
                 WHERE existing_item.list_id = :list_id
                   AND existing_item.product_id = p.product_id
            )
          GROUP BY p.product_id, p.product_name, p.default_unit
         HAVING COUNT(DISTINCT pu.purchase_id) >= 2
          ORDER BY purchase_count DESC, last_purchased DESC, p.product_name
          LIMIT 6"
    );
    $suggestionStmt->execute([
        ':household_id' => $householdId,
        ':list_id' => $listId,
    ]);
    $restockSuggestions = $suggestionStmt->fetchAll();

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

$pageTitle = $list['list_name'];
$activeNav = 'lists';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <a class="small text-decoration-none" href="<?= e(url('lists/')) ?>">&larr; Back to Grocery Lists</a>
        <h1 class="page-title mt-2 mb-1"><?= e($list['list_name']) ?></h1>
        <p class="text-muted mb-0">Created by <?= e($list['owner_name']) ?> · <?= e(format_datetime($list['created_at'])) ?></p>
    </div>
    <?= status_badge($list['status']) ?>
</div>

<div class="row g-3 mb-4 list-stat-row">
    <div class="col-md-4">
        <div class="card list-stat-card"><div class="card-body">
            <div class="small text-muted">Selected Budget</div>
            <div class="fw-semibold"><?= e($list['budget_name']) ?></div>
            <div class="fs-5"><?= e(format_money($list['budget_amount'])) ?></div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card list-stat-card"><div class="card-body">
            <div class="small text-muted">Estimated Grocery Total</div>
            <div class="fs-4 fw-semibold"><?= e(format_money($estimatedTotal)) ?></div>
            <div class="small text-muted"><?= count($items) ?> item<?= count($items) === 1 ? '' : 's' ?> · <?= $unpricedCount ?> without estimated price</div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card list-stat-card"><div class="card-body">
            <div class="small text-muted">Remaining Budget</div>
            <div class="fs-4 fw-semibold <?= $remainingBudget < 0 ? 'text-danger' : 'text-success' ?>">
                <?= e(format_money($remainingBudget)) ?>
            </div>
            <?php if ($remainingBudget < 0): ?><div class="small text-danger">Estimated list is over budget.</div><?php endif; ?>
        </div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body p-4">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="small text-muted">Assigned Shopper</div>
                <div class="fw-semibold"><?= e($list['shopper_name'] ?? 'Not assigned') ?></div>
            </div>
            <div class="col-md-6">
                <div class="small text-muted">Budget</div>
                <div class="fw-semibold"><?= e($list['budget_name']) ?></div>
            </div>
        </div>
        <?php if ($isOwner && $list['status'] === 'draft'): ?>
            <hr>
            <h2 class="h6">Edit Grocery List</h2>
            <?php
            $stmt = $pdo->prepare("SELECT budget_id, budget_name, amount FROM budgets WHERE household_id=:household_id AND status='active' ORDER BY budget_name");
            $stmt->execute([':household_id'=>$householdId]);
            $editableBudgets = $stmt->fetchAll();
            ?>
            <form method="post" action="<?= e(url('lists/process.php')) ?>" class="row g-2 mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_list">
                <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                <div class="col-md-6">
                    <label class="form-label" for="edit_list_name">List Name</label>
                    <input class="form-control" id="edit_list_name" name="list_name" maxlength="100" value="<?= e($list['list_name']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="edit_budget_id">Budget</label>
                    <select class="form-select" id="edit_budget_id" name="budget_id" required>
                        <?php foreach ($editableBudgets as $editableBudget): ?>
                            <option value="<?= e($editableBudget['budget_id']) ?>" <?= selected_attr($list['budget_id'], $editableBudget['budget_id']) ?>><?= e($editableBudget['budget_name']) ?> — <?= e(format_money($editableBudget['amount'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Save List Changes</button></div>
            </form>
            <hr>
            <h2 class="h6">Assign a Household Shopper</h2>
            <?php if (!$members): ?>
                <p class="text-muted mb-0">No eligible household members are available. Invite a member before marking this list ready.</p>
            <?php else: ?>
            <form method="post" action="<?= e(url('lists/process.php')) ?>" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign_shopper">
                <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                <div class="col-md-8">
                    <label for="assigned_shopper_id" class="form-label">Shopper (must be a different household member)</label>
                    <select class="form-select" id="assigned_shopper_id" name="assigned_shopper_id" required>
                        <option value="">Select a member</option>
                        <?php foreach ($members as $member): ?>
                            <option value="<?= e($member['user_id']) ?>"
                                <?= selected_attr($list['assigned_shopper_id'], $member['user_id']) ?>>
                                <?= e($member['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4"><button class="btn btn-outline-primary w-100" type="submit">Save Shopper</button></div>
            </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($isOwner && $list['status'] === 'draft'): ?>
<div class="card mb-4">
    <div class="card-body p-4">
        <h2 class="h5">Add Grocery Item</h2>
        <?php if (!$products): ?>
            <p class="text-muted mb-0">There are no active products in your household catalog. Add products first in the Products module.</p>
        <?php else: ?>
        <form method="post" action="<?= e(url('lists/process.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_item">
            <input type="hidden" name="list_id" value="<?= e($listId) ?>">
            <div class="row g-3">
                <div class="col-md-5">
                    <label for="product_id" class="form-label">Household Product</label>
                    <select class="form-select" id="product_id" name="product_id" required>
                        <option value="">Select a product</option>
                        <?php foreach ($products as $product): ?>
                            <option value="<?= e($product['product_id']) ?>"
                                <?= selected_attr(old('product_id'), $product['product_id']) ?>>
                                <?= e($product['product_name']) ?> (<?= e($product['default_unit']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="planned_qty" class="form-label">Planned Qty</label>
                    <input class="form-control" type="number" id="planned_qty" name="planned_qty"
                           min="0.01" max="99999999.99" step="0.01" value="<?= e(old('planned_qty', '1')) ?>" required>
                </div>
                <div class="col-md-2">
                    <label for="estimated_price" class="form-label">Est. Unit Price (₱)</label>
                    <input class="form-control" type="number" id="estimated_price" name="estimated_price"
                           min="0" max="99999999.99" step="0.01" value="<?= e(old('estimated_price')) ?>"
                           placeholder="Optional">
                </div>
                <div class="col-md-3">
                    <label for="priority" class="form-label">Priority</label>
                    <select class="form-select" id="priority" name="priority" required>
                        <option value="essential" <?= selected_attr(old('priority', 'essential'), 'essential') ?>>Essential</option>
                        <option value="optional" <?= selected_attr(old('priority'), 'optional') ?>>Optional</option>
                    </select>
                </div>
            </div>
            <button class="btn btn-primary mt-3" type="submit">Add Item</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($isOwner && $list['status'] === 'draft'): ?>
<div class="card restock-suggestions-card mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <div class="auth-kicker mb-1">Household buying patterns</div>
                <h2 class="h5 mb-1">Smart Restock Suggestions</h2>
                <p class="text-muted small mb-0">Products your household has bought at least twice and may need to restock based on current pantry levels.</p>
            </div>
            <span class="badge rounded-pill text-bg-success">History-based</span>
        </div>

        <?php if (!$restockSuggestions): ?>
            <div class="restock-empty">
                <strong>No restock suggestions yet.</strong>
                <span class="d-block small text-muted mt-1">Suggestions appear after a product has been purchased at least twice and is not already on this list.</span>
            </div>
        <?php else: ?>
            <div class="restock-suggestion-grid">
                <?php foreach ($restockSuggestions as $suggestion): ?>
                    <?php
                    $suggestedQty = max(0.01, (float) $suggestion['suggested_qty']);
                    $suggestedPrice = max(0, (float) $suggestion['suggested_price']);
                    ?>
                    <article class="restock-suggestion">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <h3 class="h6 mb-1"><?= e($suggestion['product_name']) ?></h3>
                                <span class="small text-muted"><?= e($suggestion['default_unit']) ?></span>
                            </div>
                            <span class="badge text-bg-light"><?= (int) $suggestion['purchase_count'] ?> purchases</span>
                        </div>
                        <div class="restock-suggestion-stats">
                            <div><span>Suggested qty.</span><strong><?= e(format_qty($suggestedQty)) ?> <?= e($suggestion['default_unit']) ?></strong></div>
                            <div><span>Avg. unit price</span><strong><?= e(format_money($suggestedPrice)) ?></strong></div>
                        </div>
                        <p class="small text-muted mb-3">Last purchased <?= e(format_date($suggestion['last_purchased'])) ?></p>
                        <form method="post" action="<?= e(url('lists/process.php')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="add_item">
                            <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                            <input type="hidden" name="product_id" value="<?= (int) $suggestion['product_id'] ?>">
                            <input type="hidden" name="planned_qty" value="<?= e(number_format($suggestedQty, 2, '.', '')) ?>">
                            <input type="hidden" name="estimated_price" value="<?= e(number_format($suggestedPrice, 2, '.', '')) ?>">
                            <input type="hidden" name="priority" value="essential">
                            <button class="btn btn-sm btn-outline-primary w-100" type="submit">Add to grocery list</button>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="small text-muted mt-3 mb-0">Suggestions use your household's purchase history and pantry reorder levels. Quantities and prices are historical averages, so review them before finalizing your list.</p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card list-section-card mb-4">
    <div class="card-body p-4">
        <div class="auth-kicker mb-1">Your shopping plan</div><h2 class="h5 mb-3">Grocery Items</h2>
        <?php if (!$items): ?>
            <p class="text-muted mb-0">No items have been added to this list yet.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle list-item-table">
                <thead><tr>
                    <th>Product</th><th>Planned Quantity</th><th>Estimated Unit Price</th>
                    <th>Estimated Subtotal</th><th>Priority</th>
                </tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $lineTotal = $item['estimated_price'] === null ? null : (float) $item['planned_qty'] * (float) $item['estimated_price']; ?>
                    <tr>
                        <td class="fw-semibold">
                            <?= e($item['product_name']) ?>
                            <?php $pantryMatch = $pantryByProduct[(int) $item['product_id']] ?? null; ?>
                            <?php if ($pantryMatch !== null): ?>
                                <div class="small <?= (float)$pantryMatch['quantity'] > 0 ? 'text-success' : 'text-warning' ?>">
                                    <?= (float)$pantryMatch['quantity'] > 0
                                        ? 'Already have ' . e(format_qty($pantryMatch['quantity'])) . ' ' . e($item['default_unit']) . ' (' . e($pantryMatch['storage_location']) . ')'
                                        : 'Pantry record exists — currently out of stock' ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?= e(format_qty($item['planned_qty'])) ?> <?= e($item['default_unit']) ?></td>
                        <td><?= e(format_money($item['estimated_price'])) ?></td>
                        <td><?= e(format_money($lineTotal)) ?></td>
                        <td>
                            <?= status_badge($item['priority']) ?>
                            <?php if ($isOwner && $list['status'] === 'draft' && $item['item_status'] === 'pending'): ?>
                                <details class="mt-2">
                                    <summary class="btn btn-sm btn-outline-primary">Edit Item</summary>
                                    <form method="post" action="<?= e(url('lists/process.php')) ?>" class="border rounded p-2 mt-2 bg-light">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_item">
                                        <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                                        <input type="hidden" name="list_item_id" value="<?= e($item['list_item_id']) ?>">
                                        <label class="form-label">Planned Quantity</label>
                                        <input class="form-control form-control-sm mb-2" type="number" name="planned_qty" min="0.01" max="99999999.99" step="0.01" value="<?= e($item['planned_qty']) ?>" required>
                                        <label class="form-label">Estimated Unit Price (₱)</label>
                                        <input class="form-control form-control-sm mb-2" type="number" name="estimated_price" min="0" max="99999999.99" step="0.01" value="<?= e($item['estimated_price']) ?>" placeholder="Leave blank for no estimate">
                                        <label class="form-label">Priority</label>
                                        <select class="form-select form-select-sm mb-2" name="priority" required>
                                            <option value="essential" <?= selected_attr($item['priority'],'essential') ?>>Essential</option>
                                            <option value="optional" <?= selected_attr($item['priority'],'optional') ?>>Optional</option>
                                        </select>
                                        <button class="btn btn-primary btn-sm" type="submit">Save Item</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                            <?php if ($isOwner && $list['status'] === 'draft' && $item['item_status'] === 'pending'): ?>
                                <form method="post" action="<?= e(url('lists/process.php')) ?>" class="mt-2"
                                      onsubmit="return confirm('Remove this item from the grocery list?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_item">
                                    <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                                    <input type="hidden" name="list_item_id" value="<?= e($item['list_item_id']) ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Delete Item</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr class="fw-semibold">
                    <td colspan="3" class="text-end">Estimated Total</td>
                    <td><?= e(format_money($estimatedTotal)) ?></td>
                    <td></td>
                </tr></tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($isOwner && $list['status'] === 'draft'): ?>
<div class="card">
    <div class="card-body p-4">
        <h2 class="h5">Mark List as Ready</h2>
        <?php if (empty($list['assigned_shopper_id'])): ?>
            <div class="alert alert-warning mb-0">Assign a household member as the shopper before this list can be marked ready.</div>
        <?php elseif (!$items): ?>
            <div class="alert alert-warning mb-0">Add at least one grocery item before marking this list ready.</div>
        <?php else: ?>
            <p class="text-muted">The list will be shared with <?= e($list['shopper_name']) ?> for shopping.</p>
            <form method="post" action="<?= e(url('lists/process.php')) ?>"
                  onsubmit="return confirm('Mark this grocery list as ready?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mark_ready">
                <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                <button class="btn btn-success" type="submit">Mark as Ready</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($isOwner && in_array($list['status'], ['draft', 'cancelled'], true)): ?>
<div class="card mt-4 list-danger-zone">
    <div class="card-body p-4">
        <h2 class="h5 text-danger">Delete Grocery List</h2>
        <p class="text-muted">Only draft or cancelled lists without a confirmed purchase can be deleted. Their list items will also be removed.</p>
        <form method="post" action="<?= e(url('lists/process.php')) ?>"
              onsubmit="return confirm('Permanently delete this grocery list and its items?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_list">
            <input type="hidden" name="list_id" value="<?= e($listId) ?>">
            <button class="btn btn-outline-danger" type="submit">Delete Grocery List</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
