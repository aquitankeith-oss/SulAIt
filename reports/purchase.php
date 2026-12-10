<?php
/**
 * SulAIt! - reports/purchase.php
 * Phase 14: Details of one confirmed purchase.
 *
 * Shows each list item with its planned estimate next to what was
 * actually bought, plus price comparison against the household's
 * recorded price history. Any member of the household can view it.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

$household   = require_active_household();
$householdId = (int) $household['household_id'];

$purchaseId = get_int('id');
if ($purchaseId === null) {
    abort(404);
}

$storeTypes = [
    'supermarket' => 'Supermarket',
    'palengke'    => 'Palengke',
    'sari_sari'   => 'Sari-sari store',
    'other'       => 'Other',
];

/* ===================== LOAD PURCHASE ===================== */

try {
    $stmt = $pdo->prepare(
        'SELECT pu.purchase_id, pu.list_id, pu.store_name, pu.store_type,
                pu.purchase_date, pu.total_amount, pu.confirmed_at,
                l.list_name, l.status AS list_status,
                shopper.full_name AS shopper_name,
                creator.full_name AS owner_name,
                b.budget_id, b.budget_name, b.amount AS budget_amount
           FROM purchases pu
           JOIN grocery_lists l
             ON l.list_id = pu.list_id AND l.household_id = pu.household_id
           JOIN users shopper ON shopper.user_id = pu.shopper_id
           JOIN users creator ON creator.user_id = l.created_by
           JOIN budgets b
             ON b.budget_id = l.budget_id AND b.household_id = l.household_id
          WHERE pu.purchase_id = :purchase_id
            AND pu.household_id = :household_id
          LIMIT 1'
    );
    $stmt->execute([':purchase_id' => $purchaseId, ':household_id' => $householdId]);
    $purchase = $stmt->fetch();
} catch (PDOException $ex) {
    log_exception($ex, 'purchase details');
    abort(500);
}

if (!$purchase) {
    abort(404);   // not found, or belongs to another household
}

/* ===================== LOAD ITEMS ===================== */

$items = [];
$totals = ['bought_count' => 0, 'items_total' => 0, 'planned_estimate' => 0, 'like_for_like_estimate' => 0];
$expense = null;

try {
    // Every list item; purchase_items is LEFT JOINed so skipped items still show.
    $stmt = $pdo->prepare(
        'SELECT gi.list_item_id, gi.planned_qty, gi.estimated_price, gi.priority, gi.item_status,
                p.product_id, p.product_name, p.default_unit,
                pi.purchase_item_id, pi.quantity AS bought_qty, pi.unit_price, pi.subtotal,
                (SELECT AVG(x1.unit_price) FROM price_history x1
                  WHERE x1.product_id = gi.product_id) AS usual_price,
                (SELECT x2.unit_price FROM price_history x2
                  WHERE x2.product_id = gi.product_id
                  ORDER BY x2.unit_price ASC, x2.recorded_at DESC
                  LIMIT 1) AS lowest_price,
                (SELECT x3.store_name FROM price_history x3
                  WHERE x3.product_id = gi.product_id
                  ORDER BY x3.unit_price ASC, x3.recorded_at DESC
                  LIMIT 1) AS lowest_store
           FROM grocery_list_items gi
           JOIN products p ON p.product_id = gi.product_id
           LEFT JOIN purchase_items pi
             ON pi.list_item_id = gi.list_item_id
            AND pi.purchase_id = :purchase_id
          WHERE gi.list_id = :list_id
          ORDER BY CASE WHEN pi.purchase_item_id IS NULL THEN 1 ELSE 0 END,
                   p.product_name'
    );
    $stmt->execute([':purchase_id' => $purchaseId, ':list_id' => (int) $purchase['list_id']]);
    $items = $stmt->fetchAll();

    // Totals with SQL aggregation.
    $stmt = $pdo->prepare(
        'SELECT COUNT(pi.purchase_item_id) AS bought_count,
                COALESCE(SUM(pi.subtotal), 0) AS items_total,
                COALESCE(SUM(CASE WHEN gi.estimated_price IS NOT NULL
                                  THEN gi.planned_qty * gi.estimated_price ELSE 0 END), 0) AS planned_estimate,
                COALESCE(SUM(CASE WHEN gi.estimated_price IS NOT NULL AND pi.purchase_item_id IS NOT NULL
                                  THEN pi.quantity * gi.estimated_price ELSE 0 END), 0) AS like_for_like_estimate
           FROM grocery_list_items gi
           LEFT JOIN purchase_items pi
             ON pi.list_item_id = gi.list_item_id
            AND pi.purchase_id = :purchase_id
          WHERE gi.list_id = :list_id'
    );
    $stmt->execute([':purchase_id' => $purchaseId, ':list_id' => (int) $purchase['list_id']]);
    $totals = $stmt->fetch() ?: $totals;

    // The expense this purchase created (if any).
    $stmt = $pdo->prepare(
        'SELECT e.expense_id, e.amount, e.expense_date
           FROM expenses e
          WHERE e.purchase_id = :purchase_id
            AND e.household_id = :household_id
          LIMIT 1'
    );
    $stmt->execute([':purchase_id' => $purchaseId, ':household_id' => $householdId]);
    $expense = $stmt->fetch() ?: null;

} catch (PDOException $ex) {
    log_exception($ex, 'purchase details items');
    flash_error('Some purchase details could not be loaded.');
}

$actualTotal     = (float) $purchase['total_amount'];
$plannedEstimate = (float) $totals['planned_estimate'];
$likeForLike     = (float) $totals['like_for_like_estimate'];
$difference      = $actualTotal - $plannedEstimate;

/* ===================== PAGE DISPLAY ===================== */

$pageTitle = 'Purchase Details';
$activeNav = 'reports';

require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <a class="small text-decoration-none" href="<?= e(url('reports/?tab=purchases')) ?>">&larr; Back to Purchase Reports</a>
        <h1 class="page-title mt-2 mb-1"><?= e($purchase['list_name']) ?></h1>
        <p class="text-muted mb-0">
            Bought by <?= e($purchase['shopper_name']) ?> at <?= e($purchase['store_name']) ?>
            (<?= e($storeTypes[$purchase['store_type']] ?? $purchase['store_type']) ?>)
            on <?= e(format_date($purchase['purchase_date'])) ?>
        </p>
    </div>
    <?= status_badge($purchase['list_status']) ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Planned Estimate</div>
            <div class="fs-4 fw-semibold"><?= e(format_money($plannedEstimate)) ?></div>
            <div class="small text-muted">Whole list, priced items only</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Actual Total Paid</div>
            <div class="fs-4 fw-semibold"><?= e(format_money($actualTotal)) ?></div>
            <div class="small text-muted"><?= e((string) $totals['bought_count']) ?> of <?= count($items) ?> items bought</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Actual vs Planned</div>
            <div class="fs-4 fw-semibold <?= $difference > 0 ? 'text-danger' : 'text-success' ?>">
                <?= $difference > 0 ? '+' : '' ?><?= e(format_money($difference)) ?>
            </div>
            <div class="small text-muted">Estimate for items actually bought: <?= e(format_money($likeForLike)) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Charged to Budget</div>
            <div class="fw-semibold"><?= e($purchase['budget_name']) ?></div>
            <div class="small text-muted">Budget: <?= e(format_money($purchase['budget_amount'])) ?></div>
            <div class="small">
                <?php if ($expense): ?>
                    Expense recorded: <?= e(format_money($expense['amount'])) ?>
                <?php else: ?>
                    <span class="text-danger">No expense linked to this purchase.</span>
                <?php endif; ?>
            </div>
        </div></div>
    </div>
</div>

<?php if (abs((float) $totals['items_total'] - $actualTotal) > 0.004): ?>
    <div class="alert alert-warning">
        The item subtotals add up to <?= e(format_money($totals['items_total'])) ?>,
        but the purchase total is <?= e(format_money($actualTotal)) ?>.
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Items: Estimated vs Actual</h2>

        <?php if (!$items): ?>
            <p class="text-muted mb-0">This list has no items.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Planned</th>
                        <th>Bought</th>
                        <th class="text-end">Est. Unit Price</th>
                        <th class="text-end">Actual Unit Price</th>
                        <th class="text-end">Subtotal</th>
                        <th class="text-end">vs Estimate</th>
                        <th>Price Comparison</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <?php
                    $bought   = $item['purchase_item_id'] !== null;
                    $variance = ($bought && $item['estimated_price'] !== null)
                        ? (float) $item['subtotal'] - ((float) $item['bought_qty'] * (float) $item['estimated_price'])
                        : null;
                    ?>
                    <tr class="<?= $bought ? '' : 'text-muted' ?>">
                        <td>
                            <div class="fw-semibold"><?= e($item['product_name']) ?></div>
                            <?= status_badge($item['priority']) ?>
                            <?= status_badge($bought ? 'purchased' : ($item['item_status'] === 'pending' ? 'skipped' : $item['item_status'])) ?>
                        </td>
                        <td class="text-nowrap"><?= e(format_qty($item['planned_qty'])) ?> <?= e($item['default_unit']) ?></td>
                        <td class="text-nowrap">
                            <?= $bought ? e(format_qty($item['bought_qty']) . ' ' . $item['default_unit']) : '&mdash;' ?>
                        </td>
                        <td class="money"><?= e(format_money($item['estimated_price'])) ?></td>
                        <td class="money"><?= $bought ? e(format_money($item['unit_price'])) : '&mdash;' ?></td>
                        <td class="money fw-semibold"><?= $bought ? e(format_money($item['subtotal'])) : '&mdash;' ?></td>
                        <td class="money">
                            <?php if ($variance === null): ?>
                                <span class="text-muted">&mdash;</span>
                            <?php else: ?>
                                <span class="<?= $variance > 0.004 ? 'text-danger' : 'text-success' ?>">
                                    <?= $variance > 0.004 ? '+' : '' ?><?= e(format_money($variance)) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <?php if ($item['usual_price'] === null): ?>
                                <span class="text-muted">No price history</span>
                            <?php else: ?>
                                Usual: <?= e(format_money($item['usual_price'])) ?><br>
                                Lowest: <?= e(format_money($item['lowest_price'])) ?>
                                <span class="text-muted">(<?= e($item['lowest_store']) ?>)</span>
                                <?php if ($bought && (float) $item['unit_price'] > (float) $item['usual_price'] + 0.004): ?>
                                    <div><span class="badge text-bg-warning">Paid above usual</span></div>
                                <?php elseif ($bought && (float) $item['unit_price'] < (float) $item['usual_price'] - 0.004): ?>
                                    <div><span class="badge text-bg-success">Paid below usual</span></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="5" class="text-end">Total Paid</td>
                        <td class="money"><?= e(format_money($actualTotal)) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<p class="small text-muted mt-3 mb-0">
    Confirmed <?= e(format_datetime($purchase['confirmed_at'])) ?> · List created by <?= e($purchase['owner_name']) ?>
</p>

<?php require __DIR__ . '/../includes/footer.php'; ?>
