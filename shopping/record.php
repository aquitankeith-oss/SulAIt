<?php
/**
 * SulAIt! - shopping/record.php
 * Phase 12 + 13: Shopper purchase entry and purchase receipt.
 *
 * READY list      -> entry form. Two buttons:
 *                      "Validate and Save Draft"  -> this file (session draft only)
 *                      "Confirm Purchase"         -> shopping/confirm.php (transaction)
 * COMPLETED list  -> read-only receipt: estimated vs actual spending.
 *
 * SECURITY: login + Household Member role + list in the ACTIVE household +
 * list assigned to THIS user. Anything else is a 404.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/shopping.php';

require_login();

/* ===================== AUTHORIZATION ===================== */

$household   = require_active_household();
$householdId = (int) $household['household_id'];
$userId      = (int) current_user_id();

if ($household['role'] !== 'member') {
    abort(403, 'Only a Household Member who is assigned a list can record a purchase.');
}

$storeTypes = shop_store_types();

// GET uses ?id=, POST uses the hidden list_id field.
$listId = is_post_request() ? post_int('list_id') : get_int('id');
if ($listId === null) {
    abort(404);
}

$selfPath = 'shopping/record.php?id=' . $listId;

/* ===================== LOAD THE LIST (ownership enforced in SQL) ===================== */

$list  = false;
$items = [];

try {
    $stmt = $pdo->prepare(
        "SELECT l.list_id, l.budget_id, l.list_name, l.status, l.created_at,
                b.budget_name, b.amount AS budget_amount,
                owner.full_name AS owner_name
           FROM grocery_lists l
           JOIN budgets b ON b.budget_id = l.budget_id
                         AND b.household_id = l.household_id
           JOIN users owner ON owner.user_id = l.created_by
          WHERE l.list_id = :list_id
            AND l.household_id = :household_id
            AND l.assigned_shopper_id = :user_id
          LIMIT 1"
    );
    $stmt->execute([
        ':list_id'      => $listId,
        ':household_id' => $householdId,
        ':user_id'      => $userId,
    ]);
    $list = $stmt->fetch();

    if ($list !== false) {
        $stmt = $pdo->prepare(
            "SELECT i.list_item_id, i.product_id, i.planned_qty, i.estimated_price,
                    i.priority, i.item_status,
                    p.product_name, p.default_unit,
                    pantry.quantity AS pantry_quantity,
                    pantry.storage_location AS pantry_storage_location,
                    pantry.expiry_date AS pantry_expiry_date,
                    pantry.reorder_level AS pantry_reorder_level
               FROM grocery_list_items i
               JOIN products p ON p.product_id = i.product_id
               LEFT JOIN pantry_items pantry
                      ON pantry.product_id = i.product_id
                     AND pantry.household_id = :household_id
              WHERE i.list_id = :list_id
              ORDER BY CASE WHEN i.priority = 'essential' THEN 0 ELSE 1 END,
                       p.product_name"
        );
        $stmt->execute([
            ':household_id' => $householdId,
            ':list_id' => $listId,
        ]);
        $items = $stmt->fetchAll();
    }
} catch (PDOException $ex) {
    log_exception($ex, 'load shopper list');
    abort(500);
}

// Not found, other household, or assigned to someone else: the same 404.
if ($list === false) {
    abort(404);
}

$isReceipt = ($list['status'] === 'completed');

if (!$isReceipt && $list['status'] !== 'ready') {
    flash_error('This list is not ready for shopping.');
    redirect('shopping/');
}

if (empty($items)) {
    flash_error('This list has no items.');
    redirect('shopping/');
}

// A completed list is read-only; never process a POST for it.
if ($isReceipt && is_post_request()) {
    redirect($selfPath);
}

/* ===================== PROCESS (POST): draft only ===================== */

if (!$isReceipt && is_post_request()) {

    csrf_require($selfPath);

    $action = post_string('action');

    if ($action === 'clear_draft') {
        unset($_SESSION['shopping_drafts'][$listId]);
        flash_success('Your saved draft was discarded.');
        redirect($selfPath);
    }

    if ($action !== 'save_draft') {
        flash_error('Invalid shopping action.');
        redirect($selfPath);
    }

    $storeName    = post_string('store_name');
    $storeType    = post_string('store_type');
    $purchaseDate = post_string('purchase_date');

    $postedStatus = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
    $postedQty    = is_array($_POST['qty'] ?? null)    ? $_POST['qty']    : [];
    $postedPrice  = is_array($_POST['price'] ?? null)  ? $_POST['price']  : [];

    $errors         = [];
    $clean          = [];
    $totalCents     = 0;
    $purchasedCount = 0;
    $skippedCount   = 0;

    if (!length_between($storeName, 2, 100)) {
        $errors[] = 'Store name must be between 2 and 100 characters.';
    }
    if (!in_list($storeType, array_keys($storeTypes))) {
        $errors[] = 'Please select a valid store type.';
    }
    if (!is_valid_date($purchaseDate)) {
        $errors[] = 'Please enter a valid purchase date.';
    } elseif ($purchaseDate > date('Y-m-d')) {
        $errors[] = 'The purchase date cannot be in the future.';
    }

    foreach ($items as $item) {

        $id   = (int) $item['list_item_id'];
        $name = $item['product_name'];

        $status = $postedStatus[$id] ?? '';
        if (!is_string($status) || !in_list($status, ['purchased', 'skipped'])) {
            $errors[] = $name . ': choose Purchased or Skipped.';
            continue;
        }

        if ($status === 'skipped') {
            $clean[$id] = ['status' => 'skipped', 'qty' => null, 'price' => null, 'subtotal_cents' => 0];
            $skippedCount++;
            continue;
        }

        $qtyRaw   = $postedQty[$id]   ?? null;
        $priceRaw = $postedPrice[$id] ?? null;

        $qty   = parse_decimal($qtyRaw, 0.01);
        $price = parse_decimal($priceRaw, 0.0);

        if ($qty === null) {
            $errors[] = $name . ': actual quantity must be greater than zero (max 2 decimals).';
        }
        if ($price === null) {
            $errors[] = $name . ': actual unit price must be zero or more (max 2 decimals).';
        }
        if ($qty === null || $price === null) {
            continue;
        }

        $subtotalCents = shop_subtotal_cents($qtyRaw, $priceRaw);
        if ($subtotalCents === null) {
            $errors[] = $name . ': the subtotal is too large.';
            continue;
        }

        $clean[$id] = [
            'status'         => 'purchased',
            'qty'            => number_format($qty, 2, '.', ''),
            'price'          => number_format($price, 2, '.', ''),
            'subtotal_cents' => $subtotalCents,
        ];
        $totalCents += $subtotalCents;
        $purchasedCount++;
    }

    if (empty($errors) && $purchasedCount < 1) {
        $errors[] = 'Mark at least one item as Purchased. If you bought nothing, tell your Household Owner.';
    }
    if (empty($errors) && $totalCents > SHOP_MAX_CENTS) {
        $errors[] = 'The purchase total is too large.';
    }

    if (!empty($errors)) {

        $oldStatus = [];
        $oldQty    = [];
        $oldPrice  = [];
        foreach ($items as $item) {
            $id = (int) $item['list_item_id'];
            $oldStatus[$id] = is_string($postedStatus[$id] ?? null) ? substr($postedStatus[$id], 0, 20) : '';
            $oldQty[$id]    = is_string($postedQty[$id] ?? null)    ? substr($postedQty[$id], 0, 20)    : '';
            $oldPrice[$id]  = is_string($postedPrice[$id] ?? null)  ? substr($postedPrice[$id], 0, 20)  : '';
        }

        old_input_save([
            'store_name'    => $storeName,
            'store_type'    => $storeType,
            'purchase_date' => $purchaseDate,
            'status'        => $oldStatus,
            'qty'           => $oldQty,
            'price'         => $oldPrice,
        ]);

        flash_errors($errors);
        redirect($selfPath);
    }

    // Valid: keep a SESSION DRAFT only. No database writes here.
    $_SESSION['shopping_drafts'][$listId] = [
        'store_name'      => $storeName,
        'store_type'      => $storeType,
        'purchase_date'   => $purchaseDate,
        'items'           => $clean,
        'total_cents'     => $totalCents,
        'purchased_count' => $purchasedCount,
        'skipped_count'   => $skippedCount,
        'saved_at'        => time(),
    ];

    flash_success('Your entries were checked by the server and saved as a draft. Nothing is confirmed until you click Confirm Purchase.');
    redirect($selfPath);
}

/* ===================== RECEIPT DATA (completed lists) ===================== */

$purchase        = null;
$receiptRows     = [];
$recEstimated    = 0;   // planned qty x estimated price, all priced items
$recEstimatedBought = 0; // same, but only for items actually bought
$recActual       = 0;
$budgetCents     = 0;
$budgetSpent     = 0;
$budgetRemaining = 0;

if ($isReceipt) {
    try {
        $stmt = $pdo->prepare(
            'SELECT purchase_id, store_name, store_type, purchase_date,
                    total_amount, confirmed_at
               FROM purchases
              WHERE list_id = :list_id
                AND household_id = :household_id
                AND shopper_id = :user_id
              LIMIT 1'
        );
        $stmt->execute([
            ':list_id'      => $listId,
            ':household_id' => $householdId,
            ':user_id'      => $userId,
        ]);
        $purchase = $stmt->fetch();

        if ($purchase !== false) {
            $stmt = $pdo->prepare(
                "SELECT i.list_item_id, i.planned_qty, i.estimated_price,
                        i.priority, i.item_status,
                        p.product_name, p.default_unit,
                        pi.quantity   AS actual_qty,
                        pi.unit_price AS actual_price,
                        pi.subtotal   AS actual_subtotal
                   FROM grocery_list_items i
                   JOIN products p ON p.product_id = i.product_id
                   LEFT JOIN purchase_items pi
                          ON pi.list_item_id = i.list_item_id
                         AND pi.purchase_id = :purchase_id
                  WHERE i.list_id = :list_id
                  ORDER BY CASE WHEN i.priority = 'essential' THEN 0 ELSE 1 END,
                           p.product_name"
            );
            $stmt->execute([
                ':purchase_id' => (int) $purchase['purchase_id'],
                ':list_id'     => $listId,
            ]);
            $receiptRows = $stmt->fetchAll();

            $stmt = $pdo->prepare(
                'SELECT COALESCE(SUM(amount), 0)
                   FROM expenses
                  WHERE budget_id = :budget_id AND household_id = :household_id'
            );
            $stmt->execute([
                ':budget_id'    => (int) $list['budget_id'],
                ':household_id' => $householdId,
            ]);
            $budgetSpent = shop_to_cents($stmt->fetchColumn());
        }
    } catch (PDOException $ex) {
        log_exception($ex, 'load purchase receipt');
        abort(500);
    }

    if ($purchase === false || $purchase === null) {
        flash_error('No confirmed purchase was found for this list.');
        redirect('shopping/');
    }

    foreach ($receiptRows as $i => $r) {
        $est = null;
        if ($r['estimated_price'] !== null) {
            $est = shop_subtotal_cents($r['planned_qty'], $r['estimated_price']) ?? 0;
            $recEstimated += $est;
            if ($r['item_status'] === 'purchased') {
                $recEstimatedBought += $est;
            }
        }
        $receiptRows[$i]['est_subtotal_cents'] = $est;
    }

    $recActual       = shop_to_cents($purchase['total_amount']);
    $budgetCents     = shop_to_cents($list['budget_amount']);
    $budgetRemaining = $budgetCents - $budgetSpent;
}

/* ===================== ENTRY-FORM DATA (ready lists) ===================== */

$draft = null;
$rows = [];
$totalCents = 0;
$plannedTotalCents = 0;
$hasOld = false;
$formStoreName = '';
$formStoreType = '';
$formPurchaseDate = date('Y-m-d');

if (!$isReceipt) {

    $draft = $_SESSION['shopping_drafts'][$listId] ?? null;

    $oldStatus = old('status', null);
    $hasOld    = is_array($oldStatus);          // true right after a failed submit
    $oldQty    = old('qty', []);
    $oldPrice  = old('price', []);

    if ($hasOld) {
        $formStoreName = (string) old('store_name', '');
        $formStoreType = (string) old('store_type', '');
        $formPurchaseDate = (string) old('purchase_date', date('Y-m-d'));
    } else {
        $formStoreName = (string) ($draft['store_name'] ?? '');
        $formStoreType = (string) ($draft['store_type'] ?? '');
        $formPurchaseDate = (string) ($draft['purchase_date'] ?? date('Y-m-d'));
    }

    foreach ($items as $item) {

        $id = (int) $item['list_item_id'];

        // Defaults: planned quantity and estimated price.
        $status = 'purchased';
        $qty    = format_qty($item['planned_qty']);
        $price  = $item['estimated_price'] === null
            ? ''
            : number_format((float) $item['estimated_price'], 2, '.', '');

        if ($hasOld) {
            $status = in_list($oldStatus[$id] ?? '', ['purchased', 'skipped'])
                ? $oldStatus[$id] : 'purchased';
            $qty    = (string) ($oldQty[$id] ?? '');
            $price  = (string) ($oldPrice[$id] ?? '');
        } elseif ($draft !== null && isset($draft['items'][$id])) {
            $saved  = $draft['items'][$id];
            $status = $saved['status'];
            if ($saved['status'] === 'purchased') {
                $qty   = (string) $saved['qty'];
                $price = (string) $saved['price'];
            }
        }

        $subtotal = ($status === 'purchased') ? shop_subtotal_cents($qty, $price) : null;
        if ($subtotal !== null) {
            $totalCents += $subtotal;
        }

        if ($item['estimated_price'] !== null) {
            $plannedTotalCents += shop_subtotal_cents($item['planned_qty'], $item['estimated_price']) ?? 0;
        }

        $rows[] = [
            'item'     => $item,
            'id'       => $id,
            'status'   => $status,
            'qty'      => $qty,
            'price'    => $price,
            'subtotal' => $subtotal,
        ];
    }
}

/* ===================== PAGE DISPLAY ===================== */

$pageTitle = $isReceipt ? 'Purchase Receipt' : 'Record Purchase';
$activeNav = 'shopping';

require __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <a class="small text-decoration-none" href="<?= e(url('shopping/')) ?>">&larr; Back to My Shopping Lists</a>
    <h1 class="page-title mt-2 mb-1"><?= e($list['list_name']) ?></h1>
    <p class="text-muted mb-0">
        Prepared by <?= e($list['owner_name']) ?>
        &middot; Budget: <?= e($list['budget_name']) ?> (<?= e(format_money($list['budget_amount'])) ?>)
        &middot; <?= status_badge($list['status']) ?>
    </p>
</div>

<?php if ($isReceipt): ?>
<!-- =====================================================================
     RECEIPT (completed list): estimated versus actual spending
     ===================================================================== -->

    <?php
    $diff      = $recActual - $recEstimated;
    $diffLabel = $diff > 0 ? 'Over the estimate' : ($diff < 0 ? 'Under the estimate' : 'Exactly on the estimate');
    $diffClass = $diff > 0 ? 'text-danger' : ($diff < 0 ? 'text-success' : '');
    ?>

    <div class="alert alert-success">
        <h2 class="h5 mb-1">Purchase confirmed. Thank you!</h2>
        You bought these groceries at <strong><?= e($purchase['store_name']) ?></strong>
        (<?= e($storeTypes[$purchase['store_type']] ?? 'Other') ?>) on
        <?= e(format_date($purchase['purchase_date'])) ?>.
        Confirmed <?= e(format_datetime($purchase['confirmed_at'])) ?>.
        The expense was recorded against your household budget and the bought items were added to the pantry.
    </div>

    <?php if ($budgetRemaining < 0): ?>
        <div class="alert alert-warning">
            <strong>Over budget:</strong>
            the budget &ldquo;<?= e($list['budget_name']) ?>&rdquo; is now over its limit by
            <?= e(shop_money(abs($budgetRemaining))) ?>.
            The purchase was still recorded.
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4 shopping-summary-row">
        <div class="col-md-4">
            <div class="card h-100"><div class="card-body">
                <div class="small text-muted">Estimated Spending (full plan)</div>
                <div class="fs-4 fw-semibold"><?= e(shop_money($recEstimated)) ?></div>
                <div class="small text-muted">
                    <?= e(shop_money($recEstimatedBought)) ?> of it was for items you actually bought.
                </div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card h-100"><div class="card-body">
                <div class="small text-muted">Actual Spending</div>
                <div class="fs-4 fw-semibold"><?= e(shop_money($recActual)) ?></div>
                <div class="small <?= e($diffClass) ?>">
                    <?= e($diffLabel) ?><?= $diff !== 0 ? ' by ' . e(shop_money(abs($diff))) : '' ?>
                </div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card h-100"><div class="card-body">
                <div class="small text-muted">Budget Remaining</div>
                <div class="fs-4 fw-semibold <?= $budgetRemaining < 0 ? 'text-danger' : 'text-success' ?>">
                    <?= e($budgetRemaining < 0 ? '-' . shop_money(abs($budgetRemaining)) : shop_money($budgetRemaining)) ?>
                </div>
                <div class="small text-muted">
                    <?= e(shop_money($budgetSpent)) ?> spent of <?= e(shop_money($budgetCents)) ?>
                    (all purchases and expenses on this budget)
                </div>
            </div></div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body p-4">
            <h2 class="h5 mb-3">Receipt Details</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Status</th>
                            <th>Planned Qty</th>
                            <th>Est. Price</th>
                            <th class="text-end">Est. Subtotal</th>
                            <th>Actual Qty</th>
                            <th>Actual Price</th>
                            <th class="text-end">Actual Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($receiptRows as $r): ?>
                        <?php $bought = ($r['item_status'] === 'purchased'); ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= e($r['product_name']) ?>
                                <div><?= status_badge($r['priority']) ?></div>
                            </td>
                            <td><?= status_badge($r['item_status']) ?></td>
                            <td><?= e(format_qty($r['planned_qty'])) ?> <?= e($r['default_unit']) ?></td>
                            <td><?= e(format_money($r['estimated_price'])) ?></td>
                            <td class="text-end text-nowrap">
                                <?= $r['est_subtotal_cents'] === null ? '&mdash;' : e(shop_money((int) $r['est_subtotal_cents'])) ?>
                            </td>
                            <td><?= $bought ? e(format_qty($r['actual_qty'])) . ' ' . e($r['default_unit']) : '&mdash;' ?></td>
                            <td><?= $bought ? e(format_money($r['actual_price'])) : '&mdash;' ?></td>
                            <td class="text-end text-nowrap fw-semibold">
                                <?= $bought ? e(format_money($r['actual_subtotal'])) : '<span class="text-muted">Skipped</span>' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="fw-semibold">
                            <td colspan="4" class="text-end">Totals</td>
                            <td class="text-end text-nowrap"><?= e(shop_money($recEstimated)) ?></td>
                            <td colspan="2"></td>
                            <td class="text-end text-nowrap"><?= e(shop_money($recActual)) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="small text-muted">
                The estimate counts every item that had an estimated price, including skipped ones.
                Items without an estimated price are not part of the estimate. Skipped items add nothing to the actual total.
            </div>
        </div>
    </div>

    <a href="<?= e(url('shopping/')) ?>" class="btn btn-primary">Back to My Shopping Lists</a>

<?php else: ?>
<!-- =====================================================================
     ENTRY FORM (ready list)
     ===================================================================== -->

    <?php if ($draft !== null && !$hasOld): ?>
        <div class="alert alert-info">
            <strong>Draft saved and checked by the server</strong>
            (<?= e(format_datetime(date('Y-m-d H:i:s', (int) $draft['saved_at']))) ?>):
            <?= e((string) $draft['purchased_count']) ?> purchased,
            <?= e((string) $draft['skipped_count']) ?> skipped,
            total <strong><?= e(shop_money((int) $draft['total_cents'])) ?></strong>
            at <?= e($draft['store_name']) ?> (<?= e($storeTypes[$draft['store_type']] ?? 'Other') ?>).
            <div class="small mt-1">
                This is only a draft. Nothing is confirmed until you click <strong>Confirm Purchase</strong>.
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card shopping-summary-card"><div class="card-body">
                <div class="small text-muted">Budget</div>
                <div class="fs-4 fw-semibold"><?= e(format_money($list['budget_amount'])) ?></div>
                <div class="small text-muted"><?= e($list['budget_name']) ?></div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card shopping-summary-card"><div class="card-body">
                <div class="small text-muted">Planned Total (estimated prices)</div>
                <div class="fs-4 fw-semibold"><?= e(shop_money($plannedTotalCents)) ?></div>
                <div class="small text-muted">Items without an estimate are not counted.</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card shopping-summary-card"><div class="card-body">
                <div class="small text-muted">Estimated Actual Purchase Total</div>
                <div class="fs-4 fw-semibold" id="js-total"><?= e(shop_money($totalCents)) ?></div>
                <div class="small text-muted">Purchased items only. The server recalculates this when you save or confirm.</div>
            </div></div>
        </div>
    </div>

    <form method="post" action="<?= e(url('shopping/record.php')) ?>" data-single-submit>

        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_draft">
        <input type="hidden" name="list_id" value="<?= e((string) $listId) ?>">

        <div class="card mb-4">
            <div class="card-body p-4">
                <h2 class="h5 mb-3 shopping-step-heading"><span class="shopping-step-number">1</span> Store Details</h2>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label for="store_name" class="form-label">Store Name</label>
                        <input type="text" class="form-control" id="store_name" name="store_name"
                               maxlength="100" value="<?= e($formStoreName) ?>"
                               placeholder="e.g. Gaisano Grand Mall" required>
                    </div>
                    <div class="col-md-4">
                        <label for="store_type" class="form-label">Store Type</label>
                        <select class="form-select" id="store_type" name="store_type" required>
                            <option value="">Select a store type</option>
                            <?php foreach ($storeTypes as $value => $label): ?>
                                <option value="<?= e($value) ?>"<?= selected_attr($formStoreType, $value) ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="purchase_date" class="form-label">Purchase Date</label>
                        <input type="date" class="form-control" id="purchase_date" name="purchase_date"
                               max="<?= e(date('Y-m-d')) ?>" value="<?= e($formPurchaseDate) ?>" required>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body p-4">
                <h2 class="h5 mb-3 shopping-step-heading"><span class="shopping-step-number">2</span> Review Your Grocery Checklist</h2>
                <p class="text-muted small">
                    For each item choose <strong>Purchased</strong> or <strong>Skipped</strong>.
                    For purchased items, enter what you actually bought and the price you actually paid
                    for one unit.
                </p>

                <div class="shopping-checklist mb-3"><div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Planned Qty</th>
                                <th>Est. Price</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th style="min-width:110px">Actual Qty</th>
                                <th style="min-width:130px">Actual Unit Price (<?= e(CURRENCY_SYMBOL) ?>)</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <?php $item = $row['item']; $id = $row['id']; ?>
                            <tr data-item>
                                <td class="fw-semibold">
                                    <?= e($item['product_name']) ?>
                                    <?php if ($item['pantry_quantity'] !== null): ?>
                                        <?php
                                        $pantryQty = (float) $item['pantry_quantity'];
                                        $pantryExpiry = $item['pantry_expiry_date'];
                                        $pantryExpired = $pantryExpiry !== null && $pantryExpiry < date('Y-m-d');
                                        $pantryExpiringSoon = $pantryExpiry !== null
                                            && $pantryExpiry >= date('Y-m-d')
                                            && $pantryExpiry <= date('Y-m-d', strtotime('+7 days'));
                                        $pantryLow = $pantryQty <= (float) $item['pantry_reorder_level'];
                                        ?>
                                        <div class="shopping-pantry-note">
                                            <span>Pantry: <?= e(format_qty($item['pantry_quantity'])) ?> <?= e($item['default_unit']) ?></span>
                                            <span><?= e(ucfirst($item['pantry_storage_location'])) ?></span>
                                            <?php if ($pantryQty <= 0): ?>
                                                <strong class="pantry-note-low">Out of stock</strong>
                                            <?php elseif ($pantryExpired): ?>
                                                <strong class="pantry-note-expired">Expired <?= e(format_date($pantryExpiry)) ?></strong>
                                            <?php elseif ($pantryExpiringSoon): ?>
                                                <strong class="pantry-note-expiring">Expires <?= e(format_date($pantryExpiry)) ?></strong>
                                            <?php elseif ($pantryLow): ?>
                                                <strong class="pantry-note-low">Low stock</strong>
                                            <?php else: ?>
                                                <strong class="pantry-note-stock">On hand</strong>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(format_qty($item['planned_qty'])) ?> <?= e($item['default_unit']) ?></td>
                                <td><?= e(format_money($item['estimated_price'])) ?></td>
                                <td><?= status_badge($item['priority']) ?></td>
                                <td class="text-nowrap">
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input js-status" type="radio"
                                               name="status[<?= e((string) $id) ?>]"
                                               id="st_<?= e((string) $id) ?>_p" value="purchased"
                                               <?= $row['status'] === 'purchased' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="st_<?= e((string) $id) ?>_p">Purchased</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input js-status" type="radio"
                                               name="status[<?= e((string) $id) ?>]"
                                               id="st_<?= e((string) $id) ?>_s" value="skipped"
                                               <?= $row['status'] === 'skipped' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="st_<?= e((string) $id) ?>_s">Skipped</label>
                                    </div>
                                </td>
                                <td>
                                    <input type="number" class="form-control form-control-sm js-qty"
                                           name="qty[<?= e((string) $id) ?>]"
                                           min="0.01" max="99999999.99" step="0.01"
                                           value="<?= e($row['qty']) ?>">
                                </td>
                                <td>
                                    <input type="number" class="form-control form-control-sm js-price"
                                           name="price[<?= e((string) $id) ?>]"
                                           min="0" max="99999999.99" step="0.01"
                                           value="<?= e($row['price']) ?>">
                                </td>
                                <td class="text-end text-nowrap fw-semibold js-subtotal">
                                    <?php if ($row['status'] === 'skipped'): ?>
                                        <span class="text-muted">Skipped</span>
                                    <?php elseif ($row['subtotal'] !== null): ?>
                                        <?= e(shop_money($row['subtotal'])) ?>
                                    <?php else: ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="fw-semibold">
                                <td colspan="7" class="text-end">Estimated Actual Purchase Total</td>
                                <td class="text-end text-nowrap" id="js-total-foot"><?= e(shop_money($totalCents)) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div></div>

                <div class="shopping-total-panel"><div><span class="small text-muted d-block">Live purchase estimate</span><strong id="js-total-inline"><?= e(shop_money($totalCents)) ?></strong></div><span class="small text-muted">Only purchased items count toward this total.</span></div>
                <div class="small text-muted mt-2">
                    The totals above are a live preview. When you save or confirm, the server checks every value again
                    and calculates the final subtotals and total itself.
                </div>
            </div>
        </div>

        <div class="shopping-actions d-flex flex-wrap gap-2 mt-3">
            <!-- Posts to shopping/confirm.php: the multi-table transaction -->
            <button type="submit" class="btn btn-success"
                    formaction="<?= e(url('shopping/confirm.php')) ?>"
                    data-confirm="Confirm this purchase? The list will be completed, the expense recorded and the pantry updated. This cannot be undone.">
                Confirm Purchase
            </button>

            <!-- Posts back to this page: session draft only -->
            <button type="submit" class="btn btn-outline-primary">Validate and Save Draft</button>

            <a href="<?= e(url('shopping/')) ?>" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>

    <?php if ($draft !== null): ?>
        <form method="post" action="<?= e(url('shopping/record.php')) ?>" class="mt-3"
              data-confirm="Discard your saved draft?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="clear_draft">
            <input type="hidden" name="list_id" value="<?= e((string) $listId) ?>">
            <button type="submit" class="btn btn-sm btn-outline-danger">Discard Saved Draft</button>
        </form>
    <?php endif; ?>

    <script>
    /* Live preview only. The server never trusts these numbers. */
    (function () {
        'use strict';

        var peso = <?= json_encode(CURRENCY_SYMBOL) ?>;
        var rows = document.querySelectorAll('tr[data-item]');
        var totalBox = document.getElementById('js-total');
        var totalFoot = document.getElementById('js-total-foot');
        var totalInline = document.getElementById('js-total-inline');

        function money(amount) {
            return peso + amount.toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function recalc() {
            var total = 0;

            rows.forEach(function (row) {
                var purchased = row.querySelector('.js-status[value="purchased"]').checked;
                var qtyInput = row.querySelector('.js-qty');
                var priceInput = row.querySelector('.js-price');
                var out = row.querySelector('.js-subtotal');

                qtyInput.disabled = !purchased;
                priceInput.disabled = !purchased;

                if (!purchased) {
                    out.textContent = 'Skipped';
                    return;
                }

                var qty = parseFloat(qtyInput.value);
                var price = parseFloat(priceInput.value);

                if (isNaN(qty) || isNaN(price) || qty <= 0 || price < 0) {
                    out.textContent = '\u2014';
                    return;
                }

                var sub = Math.round(Math.round(qty * 100) * Math.round(price * 100) / 100) / 100;
                out.textContent = money(sub);
                total += sub;
            });

            totalBox.textContent = money(total);
            totalFoot.textContent = money(total);
            if (totalInline) totalInline.textContent = money(total);
        }

        document.addEventListener('input', recalc);
        document.addEventListener('change', recalc);
        recalc();
    })();
    </script>

<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>