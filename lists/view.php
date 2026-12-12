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
if ($isOwner && $list['status'] === 'draft') {
    $stmt = $pdo->prepare("SELECT product_id, product_name, default_unit
                           FROM products
                           WHERE household_id = :household_id AND is_active = 1
                           ORDER BY product_name");
    $stmt->execute([':household_id' => $householdId]);
    $products = $stmt->fetchAll();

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


<?php
$budgetPercent = (float) $list['budget_amount'] > 0
    ? min(100, max(0, ($estimatedTotal / (float) $list['budget_amount']) * 100))
    : 0;
$isOverBudget = $remainingBudget < 0;
$isDraft = $list['status'] === 'draft';
$listStatusLabel = ucwords(str_replace('_', ' ', (string) $list['status']));
$essentialCount = 0;
$optionalCount = 0;
foreach ($items as $summaryItem) {
    if ($summaryItem['priority'] === 'essential') {
        $essentialCount++;
    } else {
        $optionalCount++;
    }
}
$editableBudgets = [];
if ($isOwner && $isDraft) {
    $stmt = $pdo->prepare("SELECT budget_id, budget_name, amount FROM budgets
                           WHERE household_id = :household_id AND status = 'active'
                           ORDER BY budget_name");
    $stmt->execute([':household_id' => $householdId]);
    $editableBudgets = $stmt->fetchAll();
}
?>

<div class="list-detail-page">
    <div class="list-detail-back-row">
        <a class="list-detail-back" href="<?= e(url('lists/')) ?>">
            <span aria-hidden="true">←</span> All grocery lists
        </a>
        <span class="list-detail-breadcrumb">HOUSEHOLD WORKSPACE / GROCERY LIST</span>
    </div>

    <section class="list-detail-hero mb-4">
        <div class="list-detail-hero-copy">
            <span class="list-detail-eyebrow">SHOPPING PLAN</span>
            <div class="list-detail-title-row">
                <h1 class="page-title mb-0"><?= e($list['list_name']) ?></h1>
                <?= status_badge($list['status']) ?>
            </div>
            <p class="mb-0">Created by <?= e($list['owner_name']) ?> · <?= e(format_datetime($list['created_at'])) ?></p>
        </div>
        <div class="list-detail-hero-actions">
            <?php if ($isOwner && $isDraft): ?>
                <button class="btn list-detail-manage-button" type="button"
                        data-bs-toggle="modal" data-bs-target="#listManagePanel">
                    <span aria-hidden="true">⚙</span> Manage list
                </button>
            <?php endif; ?>
            <?php if ($isOwner && $isDraft): ?>
                <button class="btn btn-light" type="button"
                        data-bs-toggle="modal" data-bs-target="#addItemPanel">
                    <span aria-hidden="true">＋</span> Add item
                </button>
            <?php endif; ?>
        </div>
    </section>

    <section class="list-detail-summary-grid mb-4" aria-label="Grocery list summary">
        <article class="list-detail-summary-card">
            <span class="list-detail-summary-label">Budget limit</span>
            <strong><?= e(format_money($list['budget_amount'])) ?></strong>
            <small><?= e($list['budget_name']) ?></small>
        </article>
        <article class="list-detail-summary-card">
            <span class="list-detail-summary-label">Estimated total</span>
            <strong><?= e(format_money($estimatedTotal)) ?></strong>
            <small><?= count($items) ?> planned item<?= count($items) === 1 ? '' : 's' ?></small>
        </article>
        <article class="list-detail-summary-card<?= $isOverBudget ? ' is-warning' : '' ?>">
            <span class="list-detail-summary-label"><?= $isOverBudget ? 'Over budget' : 'Budget remaining' ?></span>
            <strong><?= e(format_money(abs($remainingBudget))) ?></strong>
            <small><?= $isOverBudget ? 'Estimated list exceeds the budget' : 'Available based on current estimates' ?></small>
        </article>
        <article class="list-detail-summary-card">
            <span class="list-detail-summary-label">Items without prices</span>
            <strong><?= number_format($unpricedCount) ?></strong>
            <small>Need an estimated unit price</small>
        </article>
    </section>

    <section class="list-detail-budget-card mb-4">
        <div class="list-detail-budget-heading">
            <div>
                <span class="list-detail-section-kicker">BUDGET TRACKER</span>
                <h2>Estimated spending</h2>
                <p class="mb-0">Compare the planned grocery cost with the selected household budget.</p>
            </div>
            <strong class="<?= $isOverBudget ? 'text-danger' : '' ?>"><?= number_format($budgetPercent, 0) ?>%</strong>
        </div>
        <div class="progress list-detail-budget-progress" role="progressbar"
             aria-label="Estimated spending against budget"
             aria-valuenow="<?= (int) round($budgetPercent) ?>" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar<?= $isOverBudget ? ' bg-danger' : '' ?>"
                 style="width: <?= e((string) $budgetPercent) ?>%"></div>
        </div>
        <div class="list-detail-budget-legend">
            <span><i class="list-detail-legend-dot"></i> Estimated: <strong><?= e(format_money($estimatedTotal)) ?></strong></span>
            <span><i class="list-detail-legend-dot remaining"></i> Budget: <strong><?= e(format_money($list['budget_amount'])) ?></strong></span>
            <span><?= $isOverBudget ? '<strong class="text-danger">Over budget</strong>' : '<strong>' . e(format_money($remainingBudget)) . ' remaining</strong>' ?></span>
        </div>
    </section>

    <section class="list-detail-info-card mb-4">
        <div class="list-detail-info-heading">
            <div>
                <span class="list-detail-section-kicker">LIST DETAILS</span>
                <h2>Shopping assignment</h2>
                <p class="mb-0">See who is responsible for this grocery trip and which budget it uses.</p>
            </div>
            <?php if ($isOwner && $isDraft): ?>
                <button class="btn btn-sm btn-outline-primary" type="button"
                        data-bs-toggle="modal" data-bs-target="#listManagePanel">Edit details</button>
            <?php endif; ?>
        </div>
        <div class="list-detail-info-grid">
            <div class="list-detail-info-item">
                <span class="list-detail-info-icon" aria-hidden="true">◎</span>
                <div><small>Assigned shopper</small><strong><?= e($list['shopper_name'] ?? 'Not assigned yet') ?></strong></div>
            </div>
            <div class="list-detail-info-item">
                <span class="list-detail-info-icon" aria-hidden="true">₱</span>
                <div><small>Household budget</small><strong><?= e($list['budget_name']) ?></strong></div>
            </div>
            <div class="list-detail-info-item">
                <span class="list-detail-info-icon" aria-hidden="true">▤</span>
                <div><small>List owner</small><strong><?= e($list['owner_name']) ?></strong></div>
            </div>
        </div>
    </section>

    <?php if ($isOwner && $isDraft): ?>
    <div class="modal fade list-action-modal" id="listManagePanel" tabindex="-1" aria-labelledby="listManageModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content list-action-modal-content">
                <div class="modal-body p-0">
                <div class="list-detail-manage-panel">
            <div class="list-detail-panel-heading">
                <div>
                    <span class="list-detail-section-kicker">LIST SETTINGS</span>
                    <h2 id="listManageModalTitle">Manage grocery list</h2>
                    <p class="mb-0">Update the list details and choose the household member who will shop.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close list settings"></button>
            </div>
            <div class="list-detail-manage-grid">
                <div class="list-detail-manage-section">
                    <h3>Basic information</h3>
                    <p>Change the list name or the budget it belongs to.</p>
                    <form method="post" action="<?= e(url('lists/process.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_list">
                        <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                        <label class="form-label" for="edit_list_name">List name</label>
                        <input class="form-control mb-3" id="edit_list_name" name="list_name"
                               maxlength="100" value="<?= e($list['list_name']) ?>" required>
                        <label class="form-label" for="edit_budget_id">Household budget</label>
                        <select class="form-select mb-3" id="edit_budget_id" name="budget_id" required>
                            <?php foreach ($editableBudgets as $editableBudget): ?>
                                <option value="<?= e($editableBudget['budget_id']) ?>"
                                    <?= selected_attr($list['budget_id'], $editableBudget['budget_id']) ?>>
                                    <?= e($editableBudget['budget_name']) ?> — <?= e(format_money($editableBudget['amount'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-primary" type="submit">Save list details</button>
                    </form>
                </div>
                <div class="list-detail-manage-section">
                    <h3>Shopper assignment</h3>
                    <p>Assign a different household member to handle this shopping trip.</p>
                    <?php if (!$members): ?>
                        <div class="list-detail-inline-note">No eligible household members are available. Invite a member before marking this list ready.</div>
                    <?php else: ?>
                    <form method="post" action="<?= e(url('lists/process.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="assign_shopper">
                        <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                        <label class="form-label" for="assigned_shopper_id">Choose shopper</label>
                        <select class="form-select mb-3" id="assigned_shopper_id" name="assigned_shopper_id" required>
                            <option value="">Select a household member</option>
                            <?php foreach ($members as $member): ?>
                                <option value="<?= e($member['user_id']) ?>"
                                    <?= selected_attr($list['assigned_shopper_id'], $member['user_id']) ?>>
                                    <?= e($member['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-outline-primary" type="submit">Save shopper</button>
                    </form>
                    <?php endif; ?>
                </div>
                </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade list-action-modal" id="addItemPanel" tabindex="-1" aria-labelledby="addItemModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content list-action-modal-content">
                <div class="modal-body p-0">
                <div class="list-detail-add-panel">
            <div class="list-detail-panel-heading">
                <div>
                    <span class="list-detail-section-kicker">BUILD YOUR SHOPPING PLAN</span>
                    <h2 id="addItemModalTitle">Add grocery item</h2>
                    <p class="mb-0">Choose a product, set the quantity, and add an estimated price to track spending.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close add item form"></button>
            </div>
            <?php if (!$products): ?>
                <div class="list-detail-inline-note">There are no active products in your household catalog. Add products first in the <a href="<?= e(url('products/')) ?>">Products</a> module.</div>
            <?php else: ?>
            <form method="post" action="<?= e(url('lists/process.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_item">
                <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                <div class="row g-3">
                    <div class="col-lg-5">
                        <label for="product_id" class="form-label">Household product</label>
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
                    <div class="col-sm-4 col-lg-2">
                        <label for="planned_qty" class="form-label">Quantity</label>
                        <input class="form-control" type="number" id="planned_qty" name="planned_qty"
                               min="0.01" max="99999999.99" step="0.01"
                               value="<?= e(old('planned_qty', '1')) ?>" required>
                    </div>
                    <div class="col-sm-4 col-lg-2">
                        <label for="estimated_price" class="form-label">Unit price (₱)</label>
                        <input class="form-control" type="number" id="estimated_price" name="estimated_price"
                               min="0" max="99999999.99" step="0.01"
                               value="<?= e(old('estimated_price')) ?>" placeholder="Optional">
                    </div>
                    <div class="col-sm-4 col-lg-3">
                        <label for="priority" class="form-label">Priority</label>
                        <select class="form-select" id="priority" name="priority" required>
                            <option value="essential" <?= selected_attr(old('priority', 'essential'), 'essential') ?>>Essential</option>
                            <option value="optional" <?= selected_attr(old('priority'), 'optional') ?>>Optional</option>
                        </select>
                    </div>
                </div>
                <div class="list-detail-form-footer">
                    <span>Products can only be added once to each list.</span>
                    <button class="btn btn-primary" type="submit">＋ Add to grocery list</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <section class="list-detail-items-card mb-4">
        <div class="list-detail-items-heading">
            <div>
                <span class="list-detail-section-kicker">SHOPPING CHECKLIST</span>
                <h2>Grocery items</h2>
                <p class="mb-0"><?= number_format(count($items)) ?> planned item<?= count($items) === 1 ? '' : 's' ?> · <?= number_format($essentialCount) ?> essential · <?= number_format($optionalCount) ?> optional</p>
            </div>
            <?php if ($isOwner && $isDraft): ?>
                <button class="btn btn-primary" type="button" data-bs-toggle="collapse"
                        data-bs-target="#addItemPanel" aria-controls="addItemPanel">＋ Add item</button>
            <?php endif; ?>
        </div>

        <?php if (!$items): ?>
            <div class="list-detail-empty">
                <span class="list-detail-empty-icon" aria-hidden="true">＋</span>
                <h3>No grocery items yet</h3>
                <p>Add products to build the shopping plan and see how the estimated total compares with the household budget.</p>
                <?php if ($isOwner && $isDraft && $products): ?>
                    <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#addItemPanel">Add the first item</button>
                <?php elseif ($isOwner && $isDraft): ?>
                    <a class="btn btn-outline-primary" href="<?= e(url('products/')) ?>">Go to products</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
        <div class="list-detail-table-wrap">
            <table class="table list-detail-table mb-0">
                <thead>
                    <tr>
                        <th scope="col" class="list-detail-col-product">Product</th>
                        <th scope="col">Quantity</th>
                        <th scope="col">Unit price</th>
                        <th scope="col">Subtotal</th>
                        <th scope="col">Priority</th>
                        <?php if ($isOwner && $isDraft): ?><th scope="col" class="text-end">Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <?php
                    $lineTotal = $item['estimated_price'] === null ? null : (float) $item['planned_qty'] * (float) $item['estimated_price'];
                    $pantryMatch = $pantryByProduct[(int) $item['product_id']] ?? null;
                    $canEditItem = $isOwner && $isDraft && $item['item_status'] === 'pending';
                    ?>
                    <tr>
                        <td data-label="Product" class="list-detail-product-cell">
                            <div class="list-detail-product-main">
                                <span class="list-detail-product-marker" aria-hidden="true">▦</span>
                                <div class="list-detail-product-copy">
                                    <div class="list-detail-product-name"><?= e($item['product_name']) ?></div>
                                    <span class="list-detail-product-unit">Measured in <?= e($item['default_unit']) ?></span>
                                    <?php if ($pantryMatch !== null): ?>
                                        <div class="list-detail-pantry-note<?= (float) $pantryMatch['quantity'] > 0 ? ' has-stock' : ' no-stock' ?>">
                                            <span aria-hidden="true"><?= (float) $pantryMatch['quantity'] > 0 ? '✓' : '!' ?></span>
                                            <?= (float) $pantryMatch['quantity'] > 0
                                                ? 'In pantry: ' . e(format_qty($pantryMatch['quantity'])) . ' ' . e($item['default_unit']) . ' · ' . e($pantryMatch['storage_location'])
                                                : 'Pantry record exists · currently out of stock' ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td data-label="Quantity">
                            <span class="list-detail-quantity"><?= e(format_qty($item['planned_qty'])) ?></span>
                            <span class="list-detail-unit"><?= e($item['default_unit']) ?></span>
                        </td>
                        <td data-label="Unit price">
                            <?php if ($item['estimated_price'] === null): ?>
                                <span class="list-detail-price-missing">Not set</span>
                            <?php else: ?>
                                <span class="list-detail-money"><?= e(format_money($item['estimated_price'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Subtotal">
                            <?php if ($lineTotal === null): ?>
                                <span class="list-detail-price-missing">—</span>
                            <?php else: ?>
                                <strong class="list-detail-subtotal"><?= e(format_money($lineTotal)) ?></strong>
                            <?php endif; ?>
                        </td>
                        <td data-label="Priority">
                            <span class="list-detail-priority-pill<?= $item['priority'] === 'essential' ? ' is-essential' : ' is-optional' ?>">
                                <span aria-hidden="true"><?= $item['priority'] === 'essential' ? '●' : '○' ?></span>
                                <?= e(ucfirst($item['priority'])) ?>
                            </span>
                        </td>
                        <?php if ($isOwner && $isDraft): ?>
                        <td data-label="Actions" class="list-detail-actions-cell">
                            <?php if ($canEditItem): ?>
                                <div class="list-detail-actions">
                                    <button class="btn btn-sm list-detail-edit-button" type="button"
                                            data-bs-toggle="modal" data-bs-target="#editItemModal<?= (int) $item['list_item_id'] ?>">
                                            <span aria-hidden="true">✎</span> Edit
                                        </button>
                                        <div class="modal fade list-action-modal" id="editItemModal<?= (int) $item['list_item_id'] ?>" tabindex="-1" aria-labelledby="editItemModalTitle<?= (int) $item['list_item_id'] ?>" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content list-action-modal-content">
                                                    <div class="modal-header">
                                                        <h2 class="modal-title fs-5" id="editItemModalTitle<?= (int) $item['list_item_id'] ?>">Edit <?= e($item['product_name']) ?></h2>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <form method="post" action="<?= e(url('lists/process.php')) ?>" class="list-detail-edit-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update_item">
                                            <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                                            <input type="hidden" name="list_item_id" value="<?= e($item['list_item_id']) ?>">
                                            <label class="form-label">Planned quantity</label>
                                            <input class="form-control form-control-sm mb-2" type="number" name="planned_qty"
                                                   min="0.01" max="99999999.99" step="0.01" value="<?= e($item['planned_qty']) ?>" required>
                                            <label class="form-label">Estimated unit price (₱)</label>
                                            <input class="form-control form-control-sm mb-2" type="number" name="estimated_price"
                                                   min="0" max="99999999.99" step="0.01" value="<?= e($item['estimated_price']) ?>" placeholder="No estimate">
                                            <label class="form-label">Priority</label>
                                            <select class="form-select form-select-sm mb-3" name="priority" required>
                                                <option value="essential" <?= selected_attr($item['priority'], 'essential') ?>>Essential</option>
                                                <option value="optional" <?= selected_attr($item['priority'], 'optional') ?>>Optional</option>
                                            </select>
                                            <button class="btn btn-primary" type="submit">Save changes</button>
                                        </form>
                                    
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <form method="post" action="<?= e(url('lists/process.php')) ?>" class="list-detail-delete-item"
                                          data-confirm="Remove this item from the grocery list?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_item">
                                        <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                                        <input type="hidden" name="list_item_id" value="<?= e($item['list_item_id']) ?>">
                                        <button class="btn btn-sm list-detail-remove-button" type="submit">
                                            <span aria-hidden="true">×</span> Remove
                                        </button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span class="list-detail-readonly">Locked</span>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" class="list-detail-total-label">Estimated grocery total</td>
                        <td data-label="Total"><strong class="list-detail-subtotal"><?= e(format_money($estimatedTotal)) ?></strong></td>
                        <?php if ($isOwner && $isDraft): ?><td colspan="2"></td><?php else: ?><td></td><?php endif; ?>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
    </section>

    <?php if ($isOwner && $isDraft): ?>
    <section class="list-detail-ready-card mb-4">
        <div class="list-detail-ready-copy">
            <span class="list-detail-section-kicker">NEXT STEP</span>
            <h2>Ready to send this list to the shopper?</h2>
            <p class="mb-0">Once marked ready, the assigned household member can open the list and continue with the shopping task. List planning details will be locked.</p>
        </div>
        <div class="list-detail-ready-action">
            <?php if (empty($list['assigned_shopper_id'])): ?>
                <div class="list-detail-inline-note">Assign a household shopper first.</div>
                <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#listManagePanel">Manage assignment</button>
            <?php elseif (!$items): ?>
                <div class="list-detail-inline-note">Add at least one grocery item before continuing.</div>
                <button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#addItemPanel">Add an item</button>
            <?php else: ?>
                <span class="list-detail-ready-shopper">Assigned to <strong><?= e($list['shopper_name']) ?></strong></span>
                <form method="post" action="<?= e(url('lists/process.php')) ?>"
                      data-confirm="Mark this grocery list as ready?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="mark_ready">
                    <input type="hidden" name="list_id" value="<?= e($listId) ?>">
                    <button class="btn btn-success" type="submit">Mark list as ready →</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
    <?php elseif (!$isOwner): ?>
    <div class="list-detail-member-note mb-4">
        <span aria-hidden="true">i</span>
        <p class="mb-0"><strong>Shopping list assigned to you.</strong> This page is read-only for list planning. Your Household Owner manages list details and item estimates.</p>
    </div>
    <?php endif; ?>

    <?php if ($isOwner && in_array($list['status'], ['draft', 'cancelled'], true)): ?>
    <section class="list-detail-danger-zone">
        <div>
            <strong>Delete this grocery list</strong>
            <p class="mb-0">Only draft or cancelled lists without a confirmed purchase can be deleted. Associated pending items will also be removed.</p>
        </div>
        <form method="post" action="<?= e(url('lists/process.php')) ?>"
              data-confirm="Permanently delete this grocery list and its items?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_list">
            <input type="hidden" name="list_id" value="<?= e($listId) ?>">
            <button class="btn btn-outline-danger" type="submit">Delete list</button>
        </form>
    </section>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
