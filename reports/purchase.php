<?php
/**
 * SulAIt! - reports/purchase.php
 * Phase 14: Read-only detail for a confirmed household purchase.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$household = require_active_household();
$householdId = (int) $household['household_id'];
require_household_member($householdId);

$purchaseId = get_int('id');
if ($purchaseId === null) abort(404);

$stmt = $pdo->prepare(
    "SELECT p.purchase_id, p.purchase_date, p.store_name, p.store_type,
            p.total_amount, u.full_name AS shopper, gl.list_name,
            COALESCE(est.estimated_total, 0) AS estimated_total,
            e.expense_id, e.expense_date, e.description AS expense_description,
            b.budget_name
       FROM purchases p
       JOIN users u ON u.user_id = p.shopper_id
       JOIN grocery_lists gl ON gl.list_id = p.list_id AND gl.household_id = p.household_id
       LEFT JOIN (
            SELECT list_id, SUM(planned_qty * COALESCE(estimated_price, 0)) AS estimated_total
              FROM grocery_list_items GROUP BY list_id
       ) est ON est.list_id = p.list_id
       LEFT JOIN expenses e ON e.purchase_id = p.purchase_id AND e.household_id = p.household_id
       LEFT JOIN budgets b ON b.budget_id = e.budget_id AND b.household_id = e.household_id
      WHERE p.purchase_id = :purchase_id AND p.household_id = :household_id
      LIMIT 1"
);
$stmt->execute([':purchase_id' => $purchaseId, ':household_id' => $householdId]);
$purchase = $stmt->fetch();
if (!$purchase) abort(404);

$itemStmt = $pdo->prepare(
    "SELECT pr.product_name, pr.default_unit, pi.quantity, pi.unit_price, pi.subtotal
       FROM purchase_items pi
       JOIN products pr ON pr.product_id = pi.product_id
      WHERE pi.purchase_id = :purchase_id
      ORDER BY pr.product_name"
);
$itemStmt->execute([':purchase_id' => $purchaseId]);
$items = $itemStmt->fetchAll();

$estimated = (float) $purchase['estimated_total'];
$actual = (float) $purchase['total_amount'];
$difference = $actual - $estimated;
$differenceClass = $difference > 0 ? 'is-over' : ($difference < 0 ? 'is-under' : 'is-even');

$pageTitle = 'Purchase Details';
$activeNav = 'reports';
require __DIR__ . '/../includes/header.php';
?>
<section class="purchase-detail-page">
    <div class="purchase-detail-heading">
        <div>
            <a class="purchase-back-link" href="<?= e(url('reports/?tab=purchases')) ?>">
                <span aria-hidden="true">&larr;</span> Back to Reports
            </a>
            <p class="purchase-eyebrow">HOUSEHOLD PURCHASE</p>
            <h1 class="page-title mb-1">Purchase Details</h1>
            <p class="text-muted mb-0"><?= e($purchase['list_name']) ?></p>
        </div>
        <div class="purchase-reference">
            <span class="purchase-reference-label">Purchase record</span>
            <strong>#<?= (int) $purchase['purchase_id'] ?></strong>
            <span class="purchase-reference-date"><?= e(format_date($purchase['purchase_date'])) ?></span>
        </div>
    </div>

    <section class="purchase-total-panel" aria-label="Purchase spending summary">
        <div class="purchase-total-main">
            <span class="purchase-total-label">Actual amount spent</span>
            <strong class="purchase-total-value"><?= e(format_money($actual)) ?></strong>
            <span class="purchase-total-note">Recorded at <?= e($purchase['store_name']) ?></span>
        </div>
        <div class="purchase-total-comparison">
            <div class="purchase-comparison-item">
                <span>Estimated</span>
                <strong><?= e(format_money($estimated)) ?></strong>
            </div>
            <div class="purchase-comparison-item <?= e($differenceClass) ?>">
                <span><?= $difference > 0 ? 'Over estimate' : ($difference < 0 ? 'Under estimate' : 'On estimate') ?></span>
                <strong><?= $difference > 0 ? '+' : ($difference < 0 ? '−' : '') ?><?= e(format_money(abs($difference))) ?></strong>
            </div>
        </div>
    </section>

    <section class="purchase-information-card" aria-labelledby="purchase-info-title">
        <div class="purchase-section-heading">
            <div>
                <p class="purchase-eyebrow">THE DETAILS</p>
                <h2 id="purchase-info-title">Purchase Information</h2>
            </div>
            <span class="purchase-item-count"><?= count($items) ?> <?= count($items) === 1 ? 'item' : 'items' ?></span>
        </div>
        <div class="purchase-information-grid">
            <div class="purchase-info-item">
                <span>Shopper</span>
                <strong><?= e($purchase['shopper']) ?></strong>
            </div>
            <div class="purchase-info-item">
                <span>Store</span>
                <strong><?= e($purchase['store_name']) ?></strong>
            </div>
            <div class="purchase-info-item">
                <span>Store type</span>
                <strong><?= e(ucwords(str_replace('_', ' ', $purchase['store_type']))) ?></strong>
            </div>
            <div class="purchase-info-item">
                <span>Associated budget</span>
                <strong><?= e($purchase['budget_name'] ?: 'Not recorded') ?></strong>
            </div>
            <div class="purchase-info-item">
                <span>Expense date</span>
                <strong><?= $purchase['expense_date'] ? e(format_date($purchase['expense_date'])) : 'Not recorded' ?></strong>
            </div>
        </div>
        <?php if ($purchase['expense_description']): ?>
            <div class="purchase-expense-note">
                <span>Expense description</span>
                <p><?= e($purchase['expense_description']) ?></p>
            </div>
        <?php endif; ?>
    </section>

    <section class="purchase-items-card" aria-labelledby="purchased-items-title">
        <div class="purchase-section-heading">
            <div>
                <p class="purchase-eyebrow">YOUR RECEIPT</p>
                <h2 id="purchased-items-title">Purchased Items</h2>
                <p class="text-muted mb-0">A breakdown of the products included in this purchase.</p>
            </div>
        </div>

        <?php if (!$items): ?>
            <div class="purchase-empty-state">
                <span class="purchase-empty-icon" aria-hidden="true">—</span>
                <strong>No item details available</strong>
                <p class="mb-0">No item details were saved for this purchase.</p>
            </div>
        <?php else: ?>
            <div class="purchase-receipt-list">
                <?php foreach ($items as $item): ?>
                    <article class="purchase-receipt-item">
                        <div class="purchase-receipt-product">
                            <span class="purchase-product-mark" aria-hidden="true">S</span>
                            <div>
                                <strong><?= e($item['product_name']) ?></strong>
                                <span><?= e(format_qty($item['quantity'])) ?> <?= e($item['default_unit']) ?> × <?= e(format_money($item['unit_price'])) ?></span>
                            </div>
                        </div>
                        <strong class="purchase-receipt-subtotal"><?= e(format_money($item['subtotal'])) ?></strong>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="purchase-receipt-total">
                <span>Purchase total</span>
                <strong><?= e(format_money($actual)) ?></strong>
            </div>
        <?php endif; ?>
    </section>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
