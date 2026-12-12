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
foreach ($pantryItems as $item) if ((int) $item['is_low'] === 1) $lowStockCount++;

$pageTitle = 'Reports & Pantry';
$activeNav = 'reports';
require __DIR__ . '/../includes/header.php';
?>

<?php
$purchaseActualTotal = 0.0;
foreach ($purchases as $purchaseSummary) {
    $purchaseActualTotal += (float) $purchaseSummary['total_amount'];
}
$trackedPantryCount = count($pantryItems);
$reportTabs = [
    'purchases' => ['label' => 'Purchases', 'icon' => '↗'],
    'expenses' => ['label' => 'Expenses', 'icon' => '₱'],
    'prices' => ['label' => 'Price history', 'icon' => '↕'],
    'pantry' => ['label' => 'Pantry inventory', 'icon' => '▤'],
];
?>
<div class="reports-page">
    <section class="reports-hero mb-4">
        <div class="reports-hero-copy">
            <span class="reports-eyebrow">HOUSEHOLD INSIGHTS</span>
            <h1>Reports & Pantry</h1>
            <p>Understand your household spending, compare product prices, and keep track of what you have in stock.</p>
        </div>
        <div class="reports-hero-aside">
            <span class="reports-household-label">YOUR HOUSEHOLD</span>
            <strong><?= e($household['household_name']) ?></strong>
            <span class="reports-live-indicator"><i></i> Household records</span>
        </div>
    </section>

    <section class="reports-metric-grid mb-4" aria-label="Household report summary">
        <article class="reports-metric-card">
            <span class="reports-metric-icon is-green" aria-hidden="true">↗</span>
            <span class="reports-metric-label">Confirmed purchases</span>
            <strong><?= number_format(count($purchases)) ?></strong>
            <small><?= e(format_money($purchaseActualTotal)) ?> actual total</small>
        </article>
        <article class="reports-metric-card">
            <span class="reports-metric-icon is-orange" aria-hidden="true">₱</span>
            <span class="reports-metric-label">Recorded expenses</span>
            <strong><?= number_format((int) $expenseTotals['expense_count']) ?></strong>
            <small><?= e(format_money($expenseTotals['total_expenses'])) ?> recorded</small>
        </article>
        <article class="reports-metric-card">
            <span class="reports-metric-icon is-blue" aria-hidden="true">↕</span>
            <span class="reports-metric-label">Price records</span>
            <strong><?= number_format(count($prices)) ?></strong>
            <small>Product price entries</small>
        </article>
        <article class="reports-metric-card<?= $lowStockCount > 0 ? ' is-attention' : '' ?>">
            <span class="reports-metric-icon is-lime" aria-hidden="true">▤</span>
            <span class="reports-metric-label">Pantry needs attention</span>
            <strong><?= number_format($lowStockCount) ?></strong>
            <small><?= number_format($trackedPantryCount) ?> tracked products</small>
        </article>
    </section>

    <nav class="reports-tabs mb-4" aria-label="Report sections">
        <?php foreach ($reportTabs as $tabKey => $tabInfo): ?>
            <a class="reports-tab<?= $tab === $tabKey ? ' is-active' : '' ?>"
               href="<?= e(url('reports/?tab=' . $tabKey)) ?>"
               <?= $tab === $tabKey ? 'aria-current="page"' : '' ?>>
                <span aria-hidden="true"><?= e($tabInfo['icon']) ?></span>
                <?= e($tabInfo['label']) ?>
                <?php if ($tabKey === 'pantry' && $lowStockCount > 0): ?>
                    <span class="reports-tab-count"><?= number_format($lowStockCount) ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($tab === 'purchases'): ?>
        <section class="reports-panel">
            <div class="reports-panel-heading">
                <div>
                    <span class="reports-section-kicker">SHOPPING ACTIVITY</span>
                    <h2>Purchase reports</h2>
                    <p>Compare planned grocery estimates with the actual amount spent after each shopping trip.</p>
                </div>
                <span class="reports-panel-count"><?= number_format(count($purchases)) ?> records</span>
            </div>
            <?php if (!$purchases): ?>
                <div class="reports-empty-state"><span aria-hidden="true">↗</span><h3>No confirmed purchases yet</h3><p>Completed shopping trips will appear here with their estimated and actual costs.</p></div>
            <?php else: ?>
                <div class="reports-table-wrap">
                    <table class="table reports-table mb-0">
                        <thead><tr><th scope="col">Date</th><th scope="col">Shopper</th><th scope="col">Store</th><th scope="col">Store type</th><th scope="col">Estimated</th><th scope="col">Actual</th><th scope="col">Difference</th><th scope="col" class="text-end">Details</th></tr></thead>
                        <tbody>
                        <?php foreach ($purchases as $purchase):
                            $estimated = (float) $purchase['estimated_total'];
                            $actual = (float) $purchase['total_amount'];
                            $difference = $actual - $estimated;
                        ?>
                            <tr>
                                <td data-label="Date"><span class="reports-date-value"><?= e(format_date($purchase['purchase_date'])) ?></span></td>
                                <td data-label="Shopper"><span class="reports-primary-value"><?= e($purchase['shopper']) ?></span></td>
                                <td data-label="Store"><?= e($purchase['store_name']) ?></td>
                                <td data-label="Store type"><span class="reports-neutral-pill"><?= e(ucwords(str_replace('_', ' ', $purchase['store_type']))) ?></span></td>
                                <td data-label="Estimated"><?= e(format_money($estimated)) ?></td>
                                <td data-label="Actual"><strong class="reports-money-value"><?= e(format_money($actual)) ?></strong></td>
                                <td data-label="Difference"><span class="reports-difference<?= $difference > 0 ? ' is-up' : ($difference < 0 ? ' is-down' : '') ?>"><?= $difference > 0 ? '+' : '' ?><?= e(format_money($difference)) ?></span></td>
                                <td data-label="Details" class="reports-actions-cell"><a class="btn btn-sm reports-action-button" href="<?= e(url('reports/purchase.php?id=' . (int) $purchase['purchase_id'])) ?>">View details <span aria-hidden="true">→</span></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="reports-table-note">Estimated totals use the planned quantities and unit prices saved on each grocery list. Items without an estimate contribute zero.</p>
            <?php endif; ?>
        </section>

    <?php elseif ($tab === 'expenses'): ?>
        <section class="reports-panel mb-4">
            <div class="reports-panel-heading">
                <div><span class="reports-section-kicker">HOUSEHOLD SPENDING</span><h2>Expense records</h2><p>A breakdown of expenses recorded against your household budgets.</p></div>
                <span class="reports-panel-count"><?= number_format(count($expenses)) ?> records</span>
            </div>
            <?php if (!$expenses): ?>
                <div class="reports-empty-state"><span aria-hidden="true">₱</span><h3>No expenses recorded yet</h3><p>Expenses from confirmed purchases and other household records will appear here.</p></div>
            <?php else: ?>
                <div class="reports-table-wrap">
                    <table class="table reports-table mb-0">
                        <thead><tr><th scope="col">Date</th><th scope="col">Description</th><th scope="col">Amount</th><th scope="col">Budget</th><th scope="col">Source</th></tr></thead>
                        <tbody><?php foreach ($expenses as $expense): ?>
                            <tr>
                                <td data-label="Date"><span class="reports-date-value"><?= e(format_date($expense['expense_date'])) ?></span></td>
                                <td data-label="Description"><span class="reports-primary-value"><?= e($expense['description'] ?: '—') ?></span></td>
                                <td data-label="Amount"><strong class="reports-money-value"><?= e(format_money($expense['amount'])) ?></strong></td>
                                <td data-label="Budget"><?= e($expense['budget_name']) ?></td>
                                <td data-label="Source"><span class="reports-source-pill<?= $expense['source'] === 'purchase' ? ' is-purchase' : '' ?>"><?= e(ucfirst($expense['source'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="reports-panel">
            <div class="reports-panel-heading"><div><span class="reports-section-kicker">BUDGET PERFORMANCE</span><h2>Budget versus actual spending</h2><p>See how recorded expenses compare with each budget limit.</p></div></div>
            <?php if (!$budgets): ?>
                <div class="reports-empty-state"><span aria-hidden="true">▤</span><h3>No household budgets available</h3><p>Create a budget first to review spending progress here.</p></div>
            <?php else: ?>
                <div class="reports-table-wrap">
                    <table class="table reports-table mb-0">
                        <thead><tr><th scope="col">Budget</th><th scope="col">Coverage</th><th scope="col">Budget limit</th><th scope="col">Actual spending</th><th scope="col">Remaining</th><th scope="col">Progress</th></tr></thead>
                        <tbody><?php foreach ($budgets as $budget):
                            $limit = (float) $budget['amount'];
                            $spent = (float) $budget['actual_spending'];
                            $remaining = $limit - $spent;
                            $percent = $limit > 0 ? min(100, max(0, ($spent / $limit) * 100)) : 0;
                        ?>
                            <tr>
                                <td data-label="Budget"><span class="reports-primary-value"><?= e($budget['budget_name']) ?></span><div class="mt-1"><?= status_badge($budget['status']) ?></div></td>
                                <td data-label="Coverage"><span class="reports-date-value"><?= e(format_date($budget['period_start'])) ?> – <?= e(format_date($budget['period_end'])) ?></span></td>
                                <td data-label="Budget limit"><?= e(format_money($limit)) ?></td>
                                <td data-label="Actual spending"><strong class="reports-money-value"><?= e(format_money($spent)) ?></strong></td>
                                <td data-label="Remaining"><span class="<?= $remaining < 0 ? 'reports-difference is-up' : 'reports-money-value' ?>"><?= e(format_money($remaining)) ?></span></td>
                                <td data-label="Progress" class="reports-progress-cell">
                                    <div class="reports-progress-track" role="progressbar" aria-label="Budget spending progress" aria-valuenow="<?= (int) round($percent) ?>" aria-valuemin="0" aria-valuemax="100"><span class="<?= $spent > $limit ? 'is-over' : '' ?>" style="width: <?= e((string) $percent) ?>%"></span></div>
                                    <small><?= number_format($limit > 0 ? ($spent / $limit) * 100 : 0, 1) ?>% used</small>
                                </td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

    <?php elseif ($tab === 'prices'): ?>
        <section class="reports-panel">
            <div class="reports-panel-heading">
                <div><span class="reports-section-kicker">SMARTER PRICE CHECKING</span><h2>Price history & comparison</h2><p>Compare recorded product prices across stores and see how each entry changes over time.</p></div>
                <span class="reports-panel-count"><?= number_format(count($prices)) ?> records</span>
            </div>
            <?php if (!$prices): ?>
                <div class="reports-empty-state"><span aria-hidden="true">↕</span><h3>No price history available</h3><p>Price records will appear after purchases are confirmed or prices are added through a supported workflow.</p></div>
            <?php else: ?>
                <div class="reports-table-wrap">
                    <table class="table reports-table mb-0 reports-wide-table">
                        <thead><tr><th scope="col">Product</th><th scope="col">Store</th><th scope="col">Type</th><th scope="col">Unit price</th><th scope="col">Lowest</th><th scope="col">Highest</th><th scope="col">Average</th><th scope="col">Trend</th><th scope="col">Date recorded</th></tr></thead>
                        <tbody><?php foreach ($prices as $price):
                            $previous = $price['previous_price'] === null ? null : (float) $price['previous_price'];
                            $current = (float) $price['unit_price'];
                        ?>
                            <tr>
                                <td data-label="Product"><span class="reports-primary-value"><?= e($price['product_name']) ?></span><small class="reports-subvalue"><?= e($price['default_unit']) ?></small></td>
                                <td data-label="Store"><?= e($price['store_name']) ?></td>
                                <td data-label="Type"><span class="reports-neutral-pill"><?= e(ucwords(str_replace('_', ' ', $price['store_type']))) ?></span></td>
                                <td data-label="Unit price"><strong class="reports-money-value"><?= e(format_money($current)) ?></strong></td>
                                <td data-label="Lowest"><?= e(format_money($price['lowest_price'])) ?></td>
                                <td data-label="Highest"><?= e(format_money($price['highest_price'])) ?></td>
                                <td data-label="Average"><?= e(format_money($price['average_price'])) ?></td>
                                <td data-label="Trend">
                                    <?php if ($previous === null): ?><span class="reports-trend is-neutral">First entry</span>
                                    <?php elseif ($current > $previous): ?><span class="reports-trend is-up">↑ <?= e(format_money($current - $previous)) ?></span>
                                    <?php elseif ($current < $previous): ?><span class="reports-trend is-down">↓ <?= e(format_money($previous - $current)) ?></span>
                                    <?php else: ?><span class="reports-trend is-neutral">No change</span><?php endif; ?>
                                </td>
                                <td data-label="Date recorded"><span class="reports-date-value"><?= e(format_datetime($price['recorded_at'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table>
                </div>
                <p class="reports-table-note">Lowest, highest, and average prices use all recorded entries for each household product. Trend compares each entry with the immediately preceding recorded price.</p>
            <?php endif; ?>
        </section>

    <?php else: ?>
        <section class="reports-pantry-hero mb-4">
            <div class="reports-pantry-copy">
                <span class="reports-section-kicker">KNOW WHAT YOU HAVE</span>
                <h2>Pantry inventory</h2>
                <p>Keep your household stock organized, spot low quantities early, and check expiration dates before your next grocery trip.</p>
            </div>
            <div class="reports-pantry-stat">
                <span>Needs attention</span>
                <strong><?= number_format($lowStockCount) ?></strong>
                <small>Items at or below reorder level</small>
            </div>
        </section>

        <section class="reports-pantry-metrics mb-4">
            <article><span class="reports-pantry-metric-icon">▤</span><div><small>Tracked products</small><strong><?= number_format($trackedPantryCount) ?></strong><span>Products in your pantry</span></div></article>
            <article class="<?= $lowStockCount > 0 ? 'is-warning' : '' ?>"><span class="reports-pantry-metric-icon">!</span><div><small>Low stock</small><strong><?= number_format($lowStockCount) ?></strong><span>At or below reorder level</span></div></article>
            <article><span class="reports-pantry-metric-icon">＋</span><div><small>Available to add</small><strong><?= number_format(count($availableProducts)) ?></strong><span>Active products not tracked yet</span></div></article>
        </section>

        <section class="reports-panel mb-4">
            <div class="reports-panel-heading">
                <div><span class="reports-section-kicker">PANTRY MANAGEMENT</span><h2>Add a pantry item</h2><p>Start tracking a product by recording its current quantity and storage details.</p></div>
            </div>
            <?php if ($availableProducts): ?>
                <form method="post" action="<?= e(url('reports/process.php')) ?>" class="reports-pantry-form">
                    <?= csrf_field() ?><input type="hidden" name="action" value="add">
                    <div class="reports-pantry-form-grid">
                        <div class="reports-form-field product-field"><label class="form-label" for="product_id">Product</label><select class="form-select" name="product_id" id="product_id" required><option value="">Select a product</option><?php foreach ($availableProducts as $product): ?><option value="<?= (int) $product['product_id'] ?>"><?= e($product['product_name'] . ' (' . $product['default_unit'] . ')') ?></option><?php endforeach; ?></select></div>
                        <div class="reports-form-field"><label class="form-label" for="pantry_quantity">Quantity</label><input class="form-control" id="pantry_quantity" type="number" name="quantity" min="0" step="0.01" value="0" required></div>
                        <div class="reports-form-field"><label class="form-label" for="pantry_storage">Storage location</label><select class="form-select" name="storage_location" id="pantry_storage"><option value="pantry">Pantry</option><option value="fridge">Fridge</option><option value="freezer">Freezer</option></select></div>
                        <div class="reports-form-field"><label class="form-label" for="pantry_expiry">Expiration date</label><input class="form-control" id="pantry_expiry" type="date" name="expiry_date"></div>
                        <div class="reports-form-field"><label class="form-label" for="pantry_reorder">Reorder level</label><input class="form-control" id="pantry_reorder" type="number" name="reorder_level" min="0" step="0.01" value="0" required></div>
                    </div>
                    <div class="reports-form-footer"><span>Each product can only have one pantry record per household.</span><button class="btn btn-primary" type="submit">＋ Add to pantry</button></div>
                </form>
            <?php else: ?>
                <div class="reports-inline-note">All active products are already in the pantry, or no active products exist. Visit the <a href="<?= e(url('products/')) ?>">Products</a> section to create or activate a product first.</div>
            <?php endif; ?>
        </section>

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
                                        <details class="reports-edit-details">
                                            <summary class="btn btn-sm reports-edit-button">✎ Edit</summary>
                                            <form method="post" action="<?= e(url('reports/process.php')) ?>" class="reports-edit-form">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="pantry_id" value="<?= (int) $item['pantry_id'] ?>">
                                                <label class="form-label">Quantity</label><input class="form-control mb-2" type="number" name="quantity" min="0" step="0.01" value="<?= e($item['quantity']) ?>" required>
                                                <label class="form-label">Storage location</label><select class="form-select mb-2" name="storage_location"><?php foreach (['pantry', 'fridge', 'freezer'] as $loc): ?><option value="<?= e($loc) ?>" <?= selected_attr($item['storage_location'], $loc) ?>><?= e(ucfirst($loc)) ?></option><?php endforeach; ?></select>
                                                <label class="form-label">Expiration date</label><input class="form-control mb-2" type="date" name="expiry_date" value="<?= e($item['expiry_date']) ?>">
                                                <label class="form-label">Reorder level</label><input class="form-control mb-3" type="number" name="reorder_level" min="0" step="0.01" value="<?= e($item['reorder_level']) ?>" required>
                                                <button class="btn btn-primary btn-sm w-100" type="submit">Save changes</button>
                                            </form>
                                        </details>
                                        <?php if ($isOwner): ?>
                                            <form method="post" action="<?= e(url('reports/process.php')) ?>" onsubmit="return confirm('Remove this pantry item?');">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="pantry_id" value="<?= (int) $item['pantry_id'] ?>">
                                                <button class="btn btn-sm reports-remove-button" type="submit">Remove</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table>
                </div>
                <p class="reports-table-note">Low stock means the available quantity is at or below the reorder level. Only household owners can remove pantry records.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
