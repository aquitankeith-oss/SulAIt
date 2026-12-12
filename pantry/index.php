<?php
/**
 * SulAIt! - pantry/index.php
 * Household pantry inventory and stock management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$household = require_active_household();
$householdId = (int) $household['household_id'];
require_household_member($householdId);
$isOwner = is_household_owner($householdId);

$pantryStmt = $pdo->prepare(
    "SELECT pi.pantry_id, pi.product_id, pi.quantity, pi.storage_location,
            pi.expiry_date, pi.reorder_level, pi.last_updated,
            pr.product_name, pr.default_unit,
            CASE WHEN pi.quantity <= pi.reorder_level THEN 1 ELSE 0 END AS is_low
       FROM pantry_items pi
       JOIN products pr ON pr.product_id = pi.product_id AND pr.household_id = pi.household_id
      WHERE pi.household_id = :household_id
      ORDER BY is_low DESC, pi.expiry_date IS NULL, pi.expiry_date ASC, pr.product_name"
);
$pantryStmt->execute([':household_id' => $householdId]);
$pantryItems = $pantryStmt->fetchAll();

$productStmt = $pdo->prepare(
    "SELECT p.product_id, p.product_name, p.default_unit
       FROM products p
      WHERE p.household_id = :household_id AND p.is_active = 1
        AND NOT EXISTS (SELECT 1 FROM pantry_items pi WHERE pi.household_id = p.household_id AND pi.product_id = p.product_id)
      ORDER BY p.product_name"
);
$productStmt->execute([':household_id' => $householdId]);
$availableProducts = $productStmt->fetchAll();

$lowStockCount = 0;
foreach ($pantryItems as $item) if ((int) $item['is_low'] === 1) $lowStockCount++;
$trackedPantryCount = count($pantryItems);

$pageTitle = 'Pantry';
$activeNav = 'pantry';
require __DIR__ . '/../includes/header.php';
?>

<div class="reports-page pantry-page">
    <section class="reports-hero mb-4">
        <div class="reports-hero-copy">
            <span class="reports-eyebrow">HOUSEHOLD STOCK MANAGEMENT</span>
            <h1>Your Pantry</h1>
            <p>Know what you already have at home. Track quantities, storage locations, and expiration dates before buying more.</p>
        </div>
        <div class="reports-hero-aside">
            <span class="reports-household-label">YOUR HOUSEHOLD</span>
            <strong><?= e($household['household_name']) ?></strong>
            <span class="reports-live-indicator"><i></i> Pantry records</span>
        </div>
    </section>

    <section class="reports-pantry-metrics mb-4" aria-label="Pantry summary">
        <article><span class="reports-pantry-metric-icon">▤</span><div><small>Tracked products</small><strong><?= number_format($trackedPantryCount) ?></strong><span>Products in your pantry</span></div></article>
        <article class="<?= $lowStockCount > 0 ? 'is-warning' : '' ?>"><span class="reports-pantry-metric-icon">!</span><div><small>Low stock</small><strong><?= number_format($lowStockCount) ?></strong><span>At or below reorder level</span></div></article>
        <article><span class="reports-pantry-metric-icon">＋</span><div><small>Available to add</small><strong><?= number_format(count($availableProducts)) ?></strong><span>Active products not tracked yet</span></div></article>
    </section>

    



        <section class="reports-panel mb-4 pantry-add-panel">
            <div class="reports-panel-heading pantry-add-heading">
                <div>
                    <span class="reports-section-kicker">PANTRY MANAGEMENT</span>
                    <h2>Manage your pantry</h2>
                    <p>Add a product to your household stock whenever you bring groceries home.</p>
                </div>
                <?php if ($availableProducts): ?>
                    <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#addPantryModal">
                        <span aria-hidden="true">＋</span> Add to Pantry
                    </button>
                <?php endif; ?>
            </div>
            <?php if ($availableProducts): ?>
                <div class="pantry-add-hint">You have <?= number_format(count($availableProducts)) ?> active product<?= count($availableProducts) === 1 ? '' : 's' ?> available to add.</div>
            <?php else: ?>
                <div class="reports-inline-note">All active products are already in the pantry, or no active products exist. Visit the <a href="<?= e(url('products/')) ?>">Products</a> section to create or activate a product first.</div>
            <?php endif; ?>
        </section>

        <?php if ($availableProducts): ?>
            <div class="modal fade pantry-modal" id="addPantryModal" tabindex="-1" aria-labelledby="addPantryModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <div>
                                <span class="reports-section-kicker">PANTRY MANAGEMENT</span>
                                <h2 class="modal-title" id="addPantryModalLabel">Add to Pantry</h2>
                                <p class="pantry-modal-description">Enter the quantity and storage details for this product.</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <form method="post" action="<?= e(url('pantry/process.php')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="add">
                            <div class="modal-body">
                                <div class="reports-pantry-form-grid">
                                    <div class="reports-form-field product-field"><label class="form-label" for="product_id">Product</label><select class="form-select" name="product_id" id="product_id" required><option value="">Select a product</option><?php foreach ($availableProducts as $product): ?><option value="<?= (int) $product['product_id'] ?>"><?= e($product['product_name'] . ' (' . $product['default_unit'] . ')') ?></option><?php endforeach; ?></select></div>
                                    <div class="reports-form-field"><label class="form-label" for="pantry_quantity">Quantity</label><input class="form-control" id="pantry_quantity" type="number" name="quantity" min="0" step="0.01" value="0" required></div>
                                    <div class="reports-form-field"><label class="form-label" for="pantry_storage">Storage location</label><select class="form-select" name="storage_location" id="pantry_storage"><option value="pantry">Pantry</option><option value="fridge">Fridge</option><option value="freezer">Freezer</option></select></div>
                                    <div class="reports-form-field"><label class="form-label" for="pantry_expiry">Expiration date</label><input class="form-control" id="pantry_expiry" type="date" name="expiry_date"></div>
                                    <div class="reports-form-field"><label class="form-label" for="pantry_reorder">Reorder level</label><input class="form-control" id="pantry_reorder" type="number" name="reorder_level" min="0" step="0.01" value="0" required></div>
                                </div>
                                <p class="pantry-modal-footnote">Each product can only have one pantry record per household.</p>
                            </div>
                            <div class="modal-footer">
                                <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                                <button class="btn btn-primary" type="submit">Add to Pantry</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <section class="reports-panel">
            <div class="reports-panel-heading">
                <div><span class="reports-section-kicker">HOUSEHOLD STOCK</span><h2>Current stock</h2><p>Review quantities, storage locations, and expiration details for every tracked product.</p></div>
                <span class="reports-panel-count"><?= number_format($trackedPantryCount) ?> items</span>
            </div>
            <?php if (!$pantryItems): ?>
                <div class="reports-empty-state"><span aria-hidden="true">▤</span><h3>Your pantry is empty</h3><p>Add a product above to start keeping track of household stock.</p></div>
            <?php else: ?>
                <div class="reports-table-wrap">
                    <table class="table reports-table mb-0 reports-pantry-table">
                        <thead><tr><th scope="col">Product</th><th scope="col">Quantity</th><th scope="col">Storage</th><th scope="col">Expiration</th><th scope="col">Reorder level</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr></thead>
                        <tbody><?php foreach ($pantryItems as $item):
                            $isExpired = !empty($item['expiry_date']) && $item['expiry_date'] < date('Y-m-d');
                        ?>
                            <tr class="<?= (int) $item['is_low'] === 1 ? 'is-low-stock' : '' ?>">
                                <td data-label="Product"><span class="reports-primary-value"><?= e($item['product_name']) ?></span><small class="reports-subvalue"><?= e($item['default_unit']) ?></small></td>
                                <td data-label="Quantity"><strong class="reports-quantity-value"><?= e(format_qty($item['quantity'])) ?></strong><small class="reports-subvalue"><?= e($item['default_unit']) ?> available</small></td>
                                <td data-label="Storage"><span class="reports-storage-pill"><span aria-hidden="true"><?= $item['storage_location'] === 'fridge' ? '❄' : ($item['storage_location'] === 'freezer' ? '✳' : '▤') ?></span><?= e(ucfirst($item['storage_location'])) ?></span></td>
                                <td data-label="Expiration">
                                    <?php if ($item['expiry_date']): ?>
                                        <span class="<?= $isExpired ? 'reports-expiry is-expired' : 'reports-date-value' ?>"><?= e(format_date($item['expiry_date'])) ?></span>
                                        <?php if ($isExpired): ?><small class="reports-expiry-note">Expired</small><?php endif; ?>
                                    <?php else: ?><span class="reports-subvalue">No date set</span><?php endif; ?>
                                </td>
                                <td data-label="Reorder level"><?= e(format_qty($item['reorder_level'])) ?> <span class="reports-subvalue"><?= e($item['default_unit']) ?></span></td>
                                <td data-label="Status"><?php if ((int) $item['is_low'] === 1): ?><span class="reports-stock-status is-low">Low stock</span><?php else: ?><span class="reports-stock-status is-good">In stock</span><?php endif; ?></td>
                                <td data-label="Actions" class="reports-actions-cell">
                                    <div class="reports-pantry-actions">
                                        <button class="btn btn-sm reports-edit-button" type="button" data-bs-toggle="modal" data-bs-target="#editPantryModal<?= (int) $item['pantry_id'] ?>">✎ Edit</button>
                                        <?php if ($isOwner): ?>
                                            <button class="btn btn-sm reports-remove-button" type="button" data-bs-toggle="modal" data-bs-target="#removePantryModal<?= (int) $item['pantry_id'] ?>">Remove</button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?></tbody>
                    </table>
                </div>
                <?php foreach ($pantryItems as $item): ?>

                                <div class="modal fade pantry-modal" id="editPantryModal<?= (int) $item['pantry_id'] ?>" tabindex="-1" aria-labelledby="editPantryModalLabel<?= (int) $item['pantry_id'] ?>" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <div><span class="reports-section-kicker">UPDATE HOUSEHOLD STOCK</span><h2 class="modal-title" id="editPantryModalLabel<?= (int) $item['pantry_id'] ?>">Edit <?= e($item['product_name']) ?></h2><p class="pantry-modal-description">Update the current quantity and storage information.</p></div>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <form method="post" action="<?= e(url('pantry/process.php')) ?>">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="pantry_id" value="<?= (int) $item['pantry_id'] ?>">
                                                <div class="modal-body">
                                                    <div class="pantry-modal-fields">
                                                        <div><label class="form-label">Quantity (<?= e($item['default_unit']) ?>)</label><input class="form-control" type="number" name="quantity" min="0" step="0.01" value="<?= e($item['quantity']) ?>" required></div>
                                                        <div><label class="form-label">Storage location</label><select class="form-select" name="storage_location"><?php foreach (['pantry', 'fridge', 'freezer'] as $loc): ?><option value="<?= e($loc) ?>" <?= selected_attr($item['storage_location'], $loc) ?>><?= e(ucfirst($loc)) ?></option><?php endforeach; ?></select></div>
                                                        <div><label class="form-label">Expiration date</label><input class="form-control" type="date" name="expiry_date" value="<?= e($item['expiry_date']) ?>"></div>
                                                        <div><label class="form-label">Reorder level (<?= e($item['default_unit']) ?>)</label><input class="form-control" type="number" name="reorder_level" min="0" step="0.01" value="<?= e($item['reorder_level']) ?>" required></div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save changes</button></div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php if ($isOwner): ?>
                                    <div class="modal fade pantry-modal pantry-remove-modal" id="removePantryModal<?= (int) $item['pantry_id'] ?>" tabindex="-1" aria-labelledby="removePantryModalLabel<?= (int) $item['pantry_id'] ?>" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered modal-sm">
                                            <div class="modal-content">
                                                <div class="modal-header"><div><span class="reports-section-kicker">REMOVE STOCK ITEM</span><h2 class="modal-title" id="removePantryModalLabel<?= (int) $item['pantry_id'] ?>">Remove item?</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                                <div class="modal-body"><p class="mb-0">Remove <strong><?= e($item['product_name']) ?></strong> from your pantry? This will delete its pantry record.</p></div>
                                                <form method="post" action="<?= e(url('pantry/process.php')) ?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="pantry_id" value="<?= (int) $item['pantry_id'] ?>"><?= csrf_field() ?><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Remove item</button></div></form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            
                <?php endforeach; ?>
                <p class="reports-table-note">Low stock means the available quantity is at or below the reorder level. Only household owners can remove pantry records.</p>
            <?php endif; ?>
        </section>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
