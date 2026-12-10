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

$pageTitle = 'Purchase Details';
$activeNav = 'reports';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div><h1 class="page-title mb-1">Purchase Details</h1><p class="text-muted mb-0"><?= e($purchase['list_name']) ?></p></div>
    <a class="btn btn-outline-secondary" href="<?= e(url('reports/?tab=purchases')) ?>">Back to Reports</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card card-body h-100"><div class="text-muted small">Actual spending</div><div class="h4 mb-0"><?= e(format_money($actual)) ?></div></div></div>
    <div class="col-md-4"><div class="card card-body h-100"><div class="text-muted small">Estimated spending</div><div class="h4 mb-0"><?= e(format_money($estimated)) ?></div></div></div>
    <div class="col-md-4"><div class="card card-body h-100"><div class="text-muted small">Difference (actual − estimated)</div><div class="h4 mb-0 <?= $difference > 0 ? 'text-danger' : 'text-success' ?>"><?= $difference > 0 ? '+' : '' ?><?= e(format_money($difference)) ?></div></div></div>
</div>

<div class="card mb-4"><div class="card-body">
    <h2 class="h5">Purchase Information</h2>
    <div class="row g-3">
        <div class="col-md-4"><div class="text-muted small">Purchase date</div><div><?= e(format_date($purchase['purchase_date'])) ?></div></div>
        <div class="col-md-4"><div class="text-muted small">Shopper</div><div><?= e($purchase['shopper']) ?></div></div>
        <div class="col-md-4"><div class="text-muted small">Store</div><div><?= e($purchase['store_name']) ?></div></div>
        <div class="col-md-4"><div class="text-muted small">Store type</div><div><?= e(ucwords(str_replace('_', ' ', $purchase['store_type']))) ?></div></div>
        <div class="col-md-4"><div class="text-muted small">Associated budget</div><div><?= e($purchase['budget_name'] ?: 'Not recorded') ?></div></div>
        <div class="col-md-4"><div class="text-muted small">Expense date</div><div><?= $purchase['expense_date'] ? e(format_date($purchase['expense_date'])) : 'Not recorded' ?></div></div>
    </div>
    <?php if ($purchase['expense_description']): ?><hr><div class="text-muted small">Expense description</div><?= e($purchase['expense_description']) ?><?php endif; ?>
</div></div>

<div class="card"><div class="card-body">
    <h2 class="h5">Purchased Items</h2>
    <?php if (!$items): ?><p class="text-muted mb-0">No item details were saved for this purchase.</p><?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle">
        <thead><tr><th>Product</th><th>Quantity</th><th>Unit price</th><th>Subtotal</th></tr></thead>
        <tbody><?php foreach ($items as $item): ?><tr>
            <td><?= e($item['product_name']) ?> <small class="text-muted"><?= e($item['default_unit']) ?></small></td>
            <td><?= e(format_qty($item['quantity'])) ?></td>
            <td><?= e(format_money($item['unit_price'])) ?></td>
            <td class="fw-semibold"><?= e(format_money($item['subtotal'])) ?></td>
        </tr><?php endforeach; ?></tbody>
        <tfoot><tr><th colspan="3" class="text-end">Purchase total</th><th><?= e(format_money($actual)) ?></th></tr></tfoot>
    </table></div><?php endif; ?>
</div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
