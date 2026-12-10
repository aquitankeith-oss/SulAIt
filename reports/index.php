<?php
/**
 * SulAIt! - reports/index.php
 * Phase 14: Household reports and pantry inventory.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$household = require_active_household();
$householdId = (int) $household['household_id'];
require_household_member($householdId);
$isOwner = is_household_owner($householdId);

$tab = get_string('tab');
$allowedTabs = ['purchases', 'expenses', 'prices', 'pantry'];
if (!in_list($tab, $allowedTabs)) $tab = 'purchases';

$purchaseStmt = $pdo->prepare(
    "SELECT p.purchase_id, p.purchase_date, p.store_name, p.store_type, p.total_amount,
            u.full_name AS shopper,
            COALESCE(est.estimated_total, 0) AS estimated_total
       FROM purchases p
       JOIN users u ON u.user_id = p.shopper_id
       LEFT JOIN (
            SELECT gl.list_id, SUM(gli.planned_qty * COALESCE(gli.estimated_price, 0)) AS estimated_total
              FROM grocery_lists gl
              JOIN grocery_list_items gli ON gli.list_id = gl.list_id
             GROUP BY gl.list_id
       ) est ON est.list_id = p.list_id
      WHERE p.household_id = :household_id
      ORDER BY p.purchase_date DESC, p.purchase_id DESC"
);
$purchaseStmt->execute([':household_id' => $householdId]);
$purchases = $purchaseStmt->fetchAll();

$expenseStmt = $pdo->prepare(
    "SELECT e.expense_id, e.expense_date, e.description, e.amount, e.source,
            b.budget_name
       FROM expenses e
       JOIN budgets b ON b.budget_id = e.budget_id AND b.household_id = e.household_id
      WHERE e.household_id = :household_id
      ORDER BY e.expense_date DESC, e.expense_id DESC"
);
$expenseStmt->execute([':household_id' => $householdId]);
$expenses = $expenseStmt->fetchAll();

$expenseTotalsStmt = $pdo->prepare(
    'SELECT COALESCE(SUM(amount), 0) AS total_expenses, COUNT(*) AS expense_count
       FROM expenses WHERE household_id = :household_id'
);
$expenseTotalsStmt->execute([':household_id' => $householdId]);
$expenseTotals = $expenseTotalsStmt->fetch();

$budgetStmt = $pdo->prepare(
    "SELECT b.budget_id, b.budget_name, b.amount, b.period_start, b.period_end, b.status,
            COALESCE(SUM(e.amount), 0) AS actual_spending
       FROM budgets b
       LEFT JOIN expenses e ON e.budget_id = b.budget_id AND e.household_id = b.household_id
      WHERE b.household_id = :household_id
      GROUP BY b.budget_id, b.budget_name, b.amount, b.period_start, b.period_end, b.status
      ORDER BY b.period_start DESC"
);
$budgetStmt->execute([':household_id' => $householdId]);
$budgets = $budgetStmt->fetchAll();

$priceStmt = $pdo->prepare(
    "SELECT ph.price_id, ph.product_id, pr.product_name, pr.default_unit,
            ph.store_name, ph.store_type, ph.unit_price, ph.recorded_at,
            stats.lowest_price, stats.highest_price, stats.average_price,
            previous.previous_price
       FROM price_history ph
       JOIN products pr ON pr.product_id = ph.product_id AND pr.household_id = :household_id_product
       JOIN (
            SELECT product_id, MIN(unit_price) AS lowest_price,
                   MAX(unit_price) AS highest_price, AVG(unit_price) AS average_price
              FROM price_history GROUP BY product_id
       ) stats ON stats.product_id = ph.product_id
       LEFT JOIN (
            SELECT newer.price_id, older.unit_price AS previous_price
              FROM price_history newer
              LEFT JOIN price_history older
                ON older.product_id = newer.product_id
               AND (older.recorded_at < newer.recorded_at
                    OR (older.recorded_at = newer.recorded_at AND older.price_id < newer.price_id))
               AND NOT EXISTS (
                    SELECT 1 FROM price_history between_rows
                     WHERE between_rows.product_id = newer.product_id
                       AND (between_rows.recorded_at < newer.recorded_at
                            OR (between_rows.recorded_at = newer.recorded_at AND between_rows.price_id < newer.price_id))
                       AND (between_rows.recorded_at > older.recorded_at
                            OR (between_rows.recorded_at = older.recorded_at AND between_rows.price_id > older.price_id))
               )
             WHERE older.price_id IS NOT NULL
       ) previous ON previous.price_id = ph.price_id
      WHERE pr.household_id = :household_id_filter
      ORDER BY ph.recorded_at DESC, ph.price_id DESC"
);
$priceStmt->execute([':household_id_product' => $householdId, ':household_id_filter' => $householdId]);
$prices = $priceStmt->fetchAll();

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
$expiredCount = 0;
$expiringSoonCount = 0;
$today = date('Y-m-d');
$expiringSoonDate = date('Y-m-d', strtotime('+7 days'));

foreach ($pantryItems as $index => $item) {
    if ((int) $item['is_low'] === 1) {
        $lowStockCount++;
    }

    $expiryDate = $item['expiry_date'];
    if ($expiryDate !== null && $expiryDate !== '') {
        if ($expiryDate < $today) {
            $pantryItems[$index]['expiry_status'] = 'expired';
            $expiredCount++;
        } elseif ($expiryDate <= $expiringSoonDate) {
            $pantryItems[$index]['expiry_status'] = 'expiring';
            $expiringSoonCount++;
        } else {
            $pantryItems[$index]['expiry_status'] = 'fresh';
        }
    } else {
        $pantryItems[$index]['expiry_status'] = 'unknown';
    }
}

$pageTitle = 'Reports & Pantry';
$activeNav = 'reports';
require __DIR__ . '/../includes/header.php';
?>

<div class="reports-page">

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Reports & Pantry</h1>
        <p class="text-muted mb-0">Review household purchases, expenses, price trends, and available stock.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap align-items-start">
        <span class="badge text-bg-primary"><?= count($purchases) ?> purchases</span>
        <span class="badge text-bg-warning"><?= $lowStockCount ?> low-stock items</span>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(url('reports/export.php?type=' . $tab)) ?>">
            <span aria-hidden="true">↓</span> Download CSV
        </a>
    </div>
</div>

<ul class="nav nav-tabs report-tabs mb-4" role="tablist">
    <li class="nav-item"><a class="nav-link <?= $tab === 'purchases' ? 'active' : '' ?>" href="<?= e(url('reports/?tab=purchases')) ?>">Purchases</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'expenses' ? 'active' : '' ?>" href="<?= e(url('reports/?tab=expenses')) ?>">Expenses</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'prices' ? 'active' : '' ?>" href="<?= e(url('reports/?tab=prices')) ?>">Price History</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'pantry' ? 'active' : '' ?>" href="<?= e(url('reports/?tab=pantry')) ?>">Pantry Inventory</a></li>
</ul>

<?php if ($tab === 'purchases'): ?>
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Purchase Reports</h2>
        <p class="text-muted small">Estimated totals are calculated from planned quantities and estimated unit prices saved on each grocery list. Items without an estimate contribute zero.</p>
        <?php if (!$purchases): ?><p class="text-muted mb-0">No confirmed purchases yet.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle">
            <thead><tr><th>Date</th><th>Shopper</th><th>Store</th><th>Store type</th><th>Estimated</th><th>Actual</th><th>Difference</th><th></th></tr></thead>
            <tbody><?php foreach ($purchases as $purchase):
                $estimated = (float) $purchase['estimated_total']; $actual = (float) $purchase['total_amount']; $difference = $actual - $estimated; ?>
                <tr>
                    <td><?= e(format_date($purchase['purchase_date'])) ?></td>
                    <td><?= e($purchase['shopper']) ?></td>
                    <td><?= e($purchase['store_name']) ?></td>
                    <td><?= e(ucwords(str_replace('_', ' ', $purchase['store_type']))) ?></td>
                    <td><?= e(format_money($estimated)) ?></td>
                    <td class="fw-semibold"><?= e(format_money($actual)) ?></td>
                    <td class="<?= $difference > 0 ? 'text-danger' : 'text-success' ?>"><?= $difference > 0 ? '+' : '' ?><?= e(format_money($difference)) ?></td>
                    <td><a class="btn btn-sm btn-outline-primary" href="<?= e(url('reports/purchase.php?id=' . (int)$purchase['purchase_id'])) ?>">Details</a></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </div></div>

<?php elseif ($tab === 'expenses'): ?>
    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="card card-body"><div class="text-muted small">Total expenses</div><div class="h4 mb-0"><?= e(format_money($expenseTotals['total_expenses'])) ?></div></div></div>
        <div class="col-md-4"><div class="card card-body"><div class="text-muted small">Expense records</div><div class="h4 mb-0"><?= (int)$expenseTotals['expense_count'] ?></div></div></div>
    </div>
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Expense Reports</h2>
        <?php if (!$expenses): ?><p class="text-muted mb-0">No expenses recorded yet.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle">
            <thead><tr><th>Date</th><th>Description</th><th>Amount</th><th>Budget</th><th>Source</th></tr></thead>
            <tbody><?php foreach ($expenses as $expense): ?><tr>
                <td><?= e(format_date($expense['expense_date'])) ?></td>
                <td><?= e($expense['description'] ?: '—') ?></td>
                <td class="fw-semibold"><?= e(format_money($expense['amount'])) ?></td>
                <td><?= e($expense['budget_name']) ?></td>
                <td><span class="badge text-bg-<?= $expense['source'] === 'purchase' ? 'success' : 'secondary' ?>"><?= e(ucfirst($expense['source'])) ?></span></td>
            </tr><?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </div></div>

    <div class="card"><div class="card-body">
        <h2 class="h5">Budget versus Actual Spending</h2>
        <?php if (!$budgets): ?><p class="text-muted mb-0">No household budgets available.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle">
            <thead><tr><th>Budget</th><th>Coverage</th><th>Budget limit</th><th>Actual spending</th><th>Remaining</th><th>Progress</th></tr></thead>
            <tbody><?php foreach ($budgets as $budget):
                $limit = (float)$budget['amount']; $spent = (float)$budget['actual_spending'];
                $remaining = $limit - $spent; $percent = $limit > 0 ? min(100, max(0, ($spent / $limit) * 100)) : 0; ?>
                <tr>
                    <td><?= e($budget['budget_name']) ?> <?= status_badge($budget['status']) ?></td>
                    <td class="small"><?= e(format_date($budget['period_start'])) ?> – <?= e(format_date($budget['period_end'])) ?></td>
                    <td><?= e(format_money($limit)) ?></td><td><?= e(format_money($spent)) ?></td>
                    <td class="<?= $remaining < 0 ? 'text-danger fw-bold' : '' ?>"><?= e(format_money($remaining)) ?></td>
                    <td style="min-width:140px"><div class="progress" role="progressbar" aria-valuenow="<?= (int)$percent ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar <?= $spent > $limit ? 'bg-danger' : '' ?>" style="width:<?= e((string)$percent) ?>%"></div></div><small class="text-muted"><?= number_format($limit > 0 ? ($spent/$limit)*100 : 0, 1) ?>%</small></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </div></div>

<?php elseif ($tab === 'prices'): ?>
    <div class="card"><div class="card-body">
        <h2 class="h5">Price History & Comparison</h2>
        <p class="text-muted small">Lowest, highest, and average prices are based on all recorded price-history entries for each household product. Increase indicators compare an entry with the immediately preceding recorded price for that product.</p>
        <?php if (!$prices): ?><p class="text-muted mb-0">No price history available yet. Prices are recorded when purchases are confirmed or manually added by a future workflow.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle">
            <thead><tr><th>Product</th><th>Store</th><th>Type</th><th>Unit price</th><th>Lowest</th><th>Highest</th><th>Average</th><th>Trend</th><th>Date recorded</th></tr></thead>
            <tbody><?php foreach ($prices as $price):
                $previous = $price['previous_price'] === null ? null : (float)$price['previous_price'];
                $current = (float)$price['unit_price']; ?>
                <tr>
                    <td><?= e($price['product_name']) ?> <small class="text-muted">/ <?= e($price['default_unit']) ?></small></td>
                    <td><?= e($price['store_name']) ?></td><td><?= e(ucwords(str_replace('_', ' ', $price['store_type']))) ?></td>
                    <td class="fw-semibold"><?= e(format_money($current)) ?></td>
                    <td><?= e(format_money($price['lowest_price'])) ?></td><td><?= e(format_money($price['highest_price'])) ?></td><td><?= e(format_money($price['average_price'])) ?></td>
                    <td><?php if ($previous === null): ?><span class="text-muted">First entry</span><?php elseif ($current > $previous): ?><span class="text-danger">↑ <?= e(format_money($current - $previous)) ?></span><?php elseif ($current < $previous): ?><span class="text-success">↓ <?= e(format_money($previous - $current)) ?></span><?php else: ?><span class="text-muted">No change</span><?php endif; ?></td>
                    <td><?= e(format_datetime($price['recorded_at'])) ?></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </div></div>

<?php else: ?>
    <div class="card mb-4"><div class="card-body pantry-overview">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div><div class="auth-kicker mb-1">Know what you have</div><h2 class="h5 mb-1">Pantry Inventory</h2><p class="text-muted small mb-0">Stock at or below its reorder level is marked low. Duplicate products are blocked by the household/product unique key.</p></div>
            <span class="badge text-bg-warning align-self-start"><?= $lowStockCount ?> low stock</span>
        </div>
        <div class="pantry-summary">
            <div class="pantry-summary-item"><span class="small text-muted">Tracked products</span><strong><?= count($pantryItems) ?></strong><span class="small text-muted">Items in your pantry</span></div>
            <div class="pantry-summary-item"><span class="small text-muted">Low stock</span><strong><?= $lowStockCount ?></strong><span class="small text-muted">At or below reorder level</span></div>
            <div class="pantry-summary-item pantry-summary-warning"><span class="small text-muted">Expiring soon</span><strong><?= $expiringSoonCount ?></strong><span class="small text-muted">Within the next 7 days</span></div>
            <div class="pantry-summary-item pantry-summary-danger"><span class="small text-muted">Expired</span><strong><?= $expiredCount ?></strong><span class="small text-muted">Past expiration date</span></div>
        </div>
        <?php if ($availableProducts): ?>
        <hr><h3 class="h6">Add Pantry Item</h3>
        <form method="post" action="<?= e(url('reports/process.php')) ?>" class="row g-2 align-items-end">
            <?= csrf_field() ?><input type="hidden" name="action" value="add">
            <div class="col-lg-3 col-md-6"><label class="form-label" for="product_id">Product</label><select class="form-select" name="product_id" id="product_id" required><option value="">Select product</option><?php foreach ($availableProducts as $product): ?><option value="<?= (int)$product['product_id'] ?>"><?= e($product['product_name'] . ' (' . $product['default_unit'] . ')') ?></option><?php endforeach; ?></select></div>
            <div class="col-lg-2 col-md-6"><label class="form-label">Quantity</label><input class="form-control" type="number" name="quantity" min="0" step="0.01" value="0" required></div>
            <div class="col-lg-2 col-md-6"><label class="form-label">Storage</label><select class="form-select" name="storage_location"><option value="pantry">Pantry</option><option value="fridge">Fridge</option><option value="freezer">Freezer</option></select></div>
            <div class="col-lg-2 col-md-6"><label class="form-label">Expiration</label><input class="form-control" type="date" name="expiry_date"></div>
            <div class="col-lg-2 col-md-6"><label class="form-label">Reorder level</label><input class="form-control" type="number" name="reorder_level" min="0" step="0.01" value="0" required></div>
            <div class="col-lg-1 col-md-6"><button class="btn btn-primary w-100" type="submit">Add</button></div>
        </form>
        <?php else: ?><div class="alert alert-info mt-3 mb-0">All active products are already in the pantry, or no active products exist. Use Products to create or activate a product first.</div><?php endif; ?>
    </div></div>

    <div class="card"><div class="card-body">
        <h3 class="h5">Current Stock</h3>
        <?php if (!$pantryItems): ?><p class="text-muted mb-0">Your pantry is empty.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle">
            <thead><tr><th>Product</th><th>Quantity</th><th>Storage</th><th>Expiration</th><th>Reorder level</th><th>Status</th><th>Update</th></tr></thead>
            <tbody><?php foreach ($pantryItems as $item): ?>
                <tr class="<?= (int)$item['is_low'] === 1 ? 'pantry-stock-low' : '' ?>">
                    <td><span class="pantry-product-name"><?= e($item['product_name']) ?></span><div class="small text-muted"><?= e($item['default_unit']) ?></div></td>
                    <td><?= e(format_qty($item['quantity'])) ?></td><td><span class="pantry-storage"><?= e(ucfirst($item['storage_location'])) ?></span></td>
                    <td>
                        <?= $item['expiry_date'] ? e(format_date($item['expiry_date'])) : '—' ?>
                        <?php if ($item['expiry_status'] === 'expired'): ?><div class="pantry-expired">Expired</div>
                        <?php elseif ($item['expiry_status'] === 'expiring'): ?><div class="pantry-expiring">Expires within 7 days</div><?php endif; ?>
                    </td>
                    <td><?= e(format_qty($item['reorder_level'])) ?></td>
                    <td><?= (int)$item['is_low'] === 1 ? '<span class="badge text-bg-warning">Low stock</span>' : '<span class="badge text-bg-success">In stock</span>' ?></td>
                    <td>
                        <details><summary class="btn btn-sm btn-outline-primary">Edit</summary>
                            <form method="post" action="<?= e(url('reports/process.php')) ?>" class="pantry-edit-form mt-2">
                                <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="pantry_id" value="<?= (int)$item['pantry_id'] ?>">
                                <label class="form-label">Quantity</label><input class="form-control mb-2" type="number" name="quantity" min="0" step="0.01" value="<?= e($item['quantity']) ?>" required>
                                <label class="form-label">Storage</label><select class="form-select mb-2" name="storage_location"><?php foreach (['pantry','fridge','freezer'] as $loc): ?><option value="<?= e($loc) ?>" <?= selected_attr($item['storage_location'],$loc) ?>><?= e(ucfirst($loc)) ?></option><?php endforeach; ?></select>
                                <label class="form-label">Expiration</label><input class="form-control mb-2" type="date" name="expiry_date" value="<?= e($item['expiry_date']) ?>">
                                <label class="form-label">Reorder level</label><input class="form-control mb-2" type="number" name="reorder_level" min="0" step="0.01" value="<?= e($item['reorder_level']) ?>" required>
                                <button class="btn btn-primary btn-sm" type="submit">Save</button>
                            </form>
                        </details>
                        <?php if ($isOwner): ?><form method="post" action="<?= e(url('reports/process.php')) ?>" class="mt-1" onsubmit="return confirm('Remove this pantry item?')"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="pantry_id" value="<?= (int)$item['pantry_id'] ?>"><button class="btn btn-sm btn-outline-danger">Remove</button></form><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </div></div>
<?php endif; ?>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
