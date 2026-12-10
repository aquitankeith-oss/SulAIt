<?php
/**
 * SulAIt! - shopping/confirm.php
 * Phase 13: Two-actor, multi-table purchase confirmation.
 *
 * This is a PROCESS file (no HTML). It accepts a POST from shopping/record.php
 * and performs ONE database transaction on ONE connection ($pdo = db()).
 *
 *   Actor 1 (Household Owner) already: created the budget, created the list,
 *   added items + priorities, assigned a shopper, marked the list READY.
 *
 *   Actor 2 (Shopper, this request) now: recorded actual quantities/prices,
 *   purchased/skipped items, entered the store, and clicked Confirm Purchase.
 *
 * TRANSACTION STEPS (all-or-nothing)
 *   BEGIN
 *    1  Lock the grocery list row (SELECT ... FOR UPDATE) and verify it
 *    2  Validate submitted items, recalculate every amount on the server
 *    3  INSERT purchases
 *    4  INSERT purchase_items          (purchased items only)
 *    5  UPDATE grocery_list_items      (purchased / skipped)
 *    6  INSERT expenses                (linked to household + budget)
 *    7  INSERT price_history           (with store information)
 *    8  INSERT ... ON DUPLICATE KEY UPDATE pantry_items (add stock)
 *    9  UPDATE grocery_lists           (status = completed)
 *   10  COMMIT       -- any failure above: ROLLBACK, nothing is saved
 *
 * DUPLICATE PREVENTION (defence in depth)
 *   a) Row lock: a concurrent second request waits at Step 1, then sees
 *      status = 'completed' and is rejected.
 *   b) Status check: only a 'ready' list can be confirmed.
 *   c) UNIQUE(purchases.list_id) and the other UNIQUE keys in the schema.
 *   d) JavaScript disables the button after the first click (convenience only).
 *   e) Post/Redirect/Get: success redirects, so refreshing never re-posts.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/shopping.php';

/**
 * A "business" rejection (bad input, wrong status, no permission).
 * Thrown inside the transaction; the catch block rolls back and tells the user.
 */
final class PurchaseRejected extends RuntimeException
{
    /** @var string[] */
    public array $errors;
    public bool $keepInput;
    public int $httpStatus;

    public function __construct(array $errors, bool $keepInput = false, int $httpStatus = 0)
    {
        parent::__construct(implode(' ', $errors));
        $this->errors     = $errors;
        $this->keepInput  = $keepInput;
        $this->httpStatus = $httpStatus;
    }
}

/**
 * Copy a posted array (status / qty / price) into a safe, size-limited
 * array so the form can be refilled after a failed submission.
 */
function confirm_refill_array(string $key): array
{
    $raw = $_POST[$key] ?? [];
    $out = [];
    if (!is_array($raw)) {
        return $out;
    }
    foreach (array_slice($raw, 0, 500, true) as $k => $v) {
        if (is_int($k) && is_string($v)) {
            $out[$k] = mb_substr($v, 0, 20);
        }
    }
    return $out;
}

/* ===================== GATEKEEPING (before any database work) ===================== */

require_login();
require_post_request('shopping/');     // GET requests are bounced away
csrf_require('shopping/');             // forged or expired forms are rejected

$household   = require_active_household();
$householdId = (int) $household['household_id'];
$userId      = (int) current_user_id();

// Only a Household Member (the shopper role) may confirm purchases.
if ($household['role'] !== 'member') {
    abort(403, 'Only a Household Member who is assigned a list can confirm a purchase.');
}

$listId = post_int('list_id');
if ($listId === null) {
    flash_error('Invalid grocery list.');
    redirect('shopping/');
}

$returnPath = 'shopping/record.php?id=' . $listId;
$storeTypes = shop_store_types();

/* ===================== READ RAW INPUT (nothing is trusted yet) ===================== */

$storeName    = post_string('store_name');
$storeType    = post_string('store_type');
$purchaseDate = post_string('purchase_date');

$postedStatus = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
$postedQty    = is_array($_POST['qty'] ?? null)    ? $_POST['qty']    : [];
$postedPrice  = is_array($_POST['price'] ?? null)  ? $_POST['price']  : [];

$warnings       = [];   // shown after success (for example, over budget)
$totalCents     = 0;
$purchasedCount = 0;
$skippedCount   = 0;
$listName       = '';

/* ===================== THE TRANSACTION ===================== */

try {

    // BEGIN: from here until commit(), every change is provisional.
    $pdo->beginTransaction();

    /* ---------------------------------------------------------------
       STEP 1: Lock and verify the grocery list
       FOR UPDATE locks the row. A second request for the same list must
       wait here until this transaction commits or rolls back.
       --------------------------------------------------------------- */
    $stmt = $pdo->prepare(
        'SELECT list_id, household_id, budget_id, created_by,
                assigned_shopper_id, list_name, status
           FROM grocery_lists
          WHERE list_id = :list_id
            AND household_id = :household_id
          LIMIT 1
            FOR UPDATE'
    );
    $stmt->execute([
        ':list_id'      => $listId,
        ':household_id' => $householdId,
    ]);
    $list = $stmt->fetch();

    // Does not exist in THIS household? 404.
    if ($list === false) {
        throw new PurchaseRejected(['The grocery list could not be found.'], false, 404);
    }

    // Assigned to someone else? Same 404, so we do not reveal it exists.
    if ((int) ($list['assigned_shopper_id'] ?? 0) !== $userId) {
        throw new PurchaseRejected(['The grocery list could not be found.'], false, 404);
    }

    // Duplicate confirmation: the list is already completed.
    if ($list['status'] === 'completed') {
        throw new PurchaseRejected(['This purchase has already been confirmed. It cannot be confirmed twice.']);
    }

    if ($list['status'] !== 'ready') {
        throw new PurchaseRejected(['This list is not ready for shopping.']);
    }

    $listName = (string) $list['list_name'];
    $budgetId = (int) $list['budget_id'];

    /* ---------------------------------------------------------------
       STEP 2: Validate submitted items and recalculate every amount
       The items come from the DATABASE (locked rows). The posted data
       only supplies the shopper's answers for those items.
       The subquery for product_name is not locked; only the items are.
       --------------------------------------------------------------- */
    $stmt = $pdo->prepare(
        'SELECT i.list_item_id, i.product_id, i.planned_qty,
                i.estimated_price, i.priority, i.item_status,
                (SELECT p.product_name
                   FROM products p
                  WHERE p.product_id = i.product_id
                    AND p.household_id = :household_id) AS product_name
           FROM grocery_list_items i
          WHERE i.list_id = :list_id
          ORDER BY i.list_item_id
            FOR UPDATE'
    );
    $stmt->execute([
        ':household_id' => $householdId,
        ':list_id'      => $listId,
    ]);

    $itemsById = [];
    foreach ($stmt->fetchAll() as $row) {
        $itemsById[(int) $row['list_item_id']] = $row;
    }

    if (empty($itemsById)) {
        throw new PurchaseRejected(['This list has no items.']);
    }

    // 2a. Every submitted item ID must belong to THIS list.
    foreach ([$postedStatus, $postedQty, $postedPrice] as $postedSet) {
        foreach (array_keys($postedSet) as $key) {
            if (!is_int($key) || !isset($itemsById[$key])) {
                throw new PurchaseRejected(
                    ['The form contained an item that does not belong to this grocery list. Nothing was saved.'],
                    true
                );
            }
        }
    }

    $errors = [];

    // 2b. Store details and purchase date.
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

    // 2c. Every item must be Purchased or Skipped; purchased items need a
    //     valid quantity (> 0) and unit price (>= 0). Subtotals are
    //     recalculated here; any value sent by the browser is ignored.
    $purchasedLines = [];    // validated lines that will be inserted
    $skippedIds     = [];

    foreach ($itemsById as $id => $item) {

        if ($item['product_name'] === null) {
            $errors[] = 'A product on this list is no longer available in the household catalog.';
            continue;
        }
        $name = (string) $item['product_name'];

        if ($item['item_status'] !== 'pending') {
            $errors[] = $name . ': this item was already processed.';
            continue;
        }

        $status = $postedStatus[$id] ?? '';
        if (!is_string($status) || !in_list($status, ['purchased', 'skipped'])) {
            $errors[] = $name . ': choose Purchased or Skipped.';
            continue;
        }

        // Skipped items: no quantity or price is needed; whatever the
        // browser sent for them is ignored.
        if ($status === 'skipped') {
            $skippedIds[] = $id;
            continue;
        }

        $qtyRaw   = $postedQty[$id]   ?? null;
        $priceRaw = $postedPrice[$id] ?? null;

        $qty   = parse_decimal($qtyRaw, 0.01);    // must be greater than zero
        $price = parse_decimal($priceRaw, 0.0);   // must not be negative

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

        $purchasedLines[] = [
            'list_item_id'   => $id,
            'product_id'     => (int) $item['product_id'],
            'quantity'       => number_format($qty, 2, '.', ''),
            'unit_price'     => number_format($price, 2, '.', ''),
            'subtotal_cents' => $subtotalCents,
        ];
        $totalCents += $subtotalCents;
    }

    // 2d. At least one purchased item.
    if (empty($errors) && count($purchasedLines) < 1) {
        $errors[] = 'Mark at least one item as Purchased. If you bought nothing, tell your Household Owner.';
    }

    // 2e. Total must fit DECIMAL(10,2).
    if (empty($errors) && $totalCents > SHOP_MAX_CENTS) {
        $errors[] = 'The purchase total is too large.';
    }

    if (!empty($errors)) {
        throw new PurchaseRejected($errors, true);
    }

    $purchasedCount = count($purchasedLines);
    $skippedCount   = count($skippedIds);

    // The budget the list was planned against (same household).
    $stmt = $pdo->prepare(
        'SELECT budget_id, budget_name, amount, period_start, period_end, status
           FROM budgets
          WHERE budget_id = :budget_id AND household_id = :household_id
          LIMIT 1'
    );
    $stmt->execute([':budget_id' => $budgetId, ':household_id' => $householdId]);
    $budget = $stmt->fetch();

    if ($budget === false) {
        throw new PurchaseRejected(['The budget for this list could not be found. Please tell your Household Owner.']);
    }

    /* ---------------------------------------------------------------
       STEP 3: INSERT the purchase header (one per list)
       --------------------------------------------------------------- */
    $stmt = $pdo->prepare(
        'INSERT INTO purchases
            (list_id, household_id, shopper_id, store_name, store_type,
             purchase_date, total_amount)
         VALUES
            (:list_id, :household_id, :shopper_id, :store_name, :store_type,
             :purchase_date, :total_amount)'
    );
    $stmt->execute([
        ':list_id'       => $listId,
        ':household_id'  => $householdId,
        ':shopper_id'    => $userId,
        ':store_name'    => $storeName,
        ':store_type'    => $storeType,
        ':purchase_date' => $purchaseDate,
        ':total_amount'  => shop_cents_to_decimal($totalCents),
    ]);
    $purchaseId = (int) $pdo->lastInsertId();

    /* ---------------------------------------------------------------
       STEPS 4, 7 and 8 run per purchased item.
       Prepared once, executed for each line.
       --------------------------------------------------------------- */
    $insertPurchaseItem = $pdo->prepare(
        'INSERT INTO purchase_items
            (purchase_id, list_item_id, product_id, quantity, unit_price, subtotal)
         VALUES
            (:purchase_id, :list_item_id, :product_id, :quantity, :unit_price, :subtotal)'
    );

    $insertPriceHistory = $pdo->prepare(
        "INSERT INTO price_history
            (product_id, purchase_item_id, store_name, store_type, unit_price, source)
         VALUES
            (:product_id, :purchase_item_id, :store_name, :store_type, :unit_price, 'purchase')"
    );

    // Adds the bought quantity to existing stock, or creates the row.
    // Relies on UNIQUE (household_id, product_id) in pantry_items.
    $upsertPantry = $pdo->prepare(
        'INSERT INTO pantry_items (household_id, product_id, quantity)
         VALUES (:household_id, :product_id, :quantity)
         ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)'
    );

    $updateItem = $pdo->prepare(
        "UPDATE grocery_list_items
            SET item_status = :item_status
          WHERE list_item_id = :list_item_id
            AND list_id = :list_id
            AND item_status = 'pending'"
    );

    foreach ($purchasedLines as $line) {

        /* STEP 4: purchase_items */
        $insertPurchaseItem->execute([
            ':purchase_id'  => $purchaseId,
            ':list_item_id' => $line['list_item_id'],
            ':product_id'   => $line['product_id'],
            ':quantity'     => $line['quantity'],
            ':unit_price'   => $line['unit_price'],
            ':subtotal'     => shop_cents_to_decimal($line['subtotal_cents']),
        ]);
        $purchaseItemId = (int) $pdo->lastInsertId();

        /* STEP 5 (purchased half): grocery_list_items => purchased */
        $updateItem->execute([
            ':item_status'  => 'purchased',
            ':list_item_id' => $line['list_item_id'],
            ':list_id'      => $listId,
        ]);
        if ($updateItem->rowCount() !== 1) {
            throw new RuntimeException('Could not mark list item ' . $line['list_item_id'] . ' as purchased.');
        }

        /* STEP 7: price_history (store information included) */
        $insertPriceHistory->execute([
            ':product_id'       => $line['product_id'],
            ':purchase_item_id' => $purchaseItemId,
            ':store_name'       => $storeName,
            ':store_type'       => $storeType,
            ':unit_price'       => $line['unit_price'],
        ]);

        /* STEP 8: pantry_items (INSERT ... ON DUPLICATE KEY UPDATE) */
        $upsertPantry->execute([
            ':household_id' => $householdId,
            ':product_id'   => $line['product_id'],
            ':quantity'     => $line['quantity'],
        ]);
    }

    /* STEP 5 (skipped half): grocery_list_items => skipped */
    foreach ($skippedIds as $skippedId) {
        $updateItem->execute([
            ':item_status'  => 'skipped',
            ':list_item_id' => $skippedId,
            ':list_id'      => $listId,
        ]);
        if ($updateItem->rowCount() !== 1) {
            throw new RuntimeException('Could not mark list item ' . $skippedId . ' as skipped.');
        }
    }

    /* ---------------------------------------------------------------
       STEP 6: INSERT the expense (links the money to household + budget)
       --------------------------------------------------------------- */
    $description = mb_substr('Purchase: ' . $listName . ' at ' . $storeName, 0, 255);

    $stmt = $pdo->prepare(
        "INSERT INTO expenses
            (household_id, budget_id, purchase_id, recorded_by,
             source, amount, expense_date, description)
         VALUES
            (:household_id, :budget_id, :purchase_id, :recorded_by,
             'purchase', :amount, :expense_date, :description)"
    );
    $stmt->execute([
        ':household_id' => $householdId,
        ':budget_id'    => $budgetId,
        ':purchase_id'  => $purchaseId,
        ':recorded_by'  => $userId,
        ':amount'       => shop_cents_to_decimal($totalCents),
        ':expense_date' => $purchaseDate,
        ':description'  => $description,
    ]);

    // Budget check (a WARNING only; it never blocks the purchase).
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount), 0)
           FROM expenses
          WHERE budget_id = :budget_id AND household_id = :household_id'
    );
    $stmt->execute([':budget_id' => $budgetId, ':household_id' => $householdId]);
    $spentCents  = shop_to_cents($stmt->fetchColumn());
    $budgetCents = shop_to_cents($budget['amount']);

    if ($spentCents > $budgetCents) {
        $warnings[] = 'Heads up: this purchase put the budget "' . $budget['budget_name']
            . '" over its limit. Budget ' . shop_money($budgetCents)
            . ', total spent ' . shop_money($spentCents)
            . ' (over by ' . shop_money($spentCents - $budgetCents) . ').';
    }
    if ($purchaseDate < $budget['period_start'] || $purchaseDate > $budget['period_end']) {
        $warnings[] = 'Note: the purchase date is outside the budget period ('
            . format_date($budget['period_start']) . ' to ' . format_date($budget['period_end']) . ').';
    }
    if ($budget['status'] === 'closed') {
        $warnings[] = 'Note: the budget "' . $budget['budget_name'] . '" is marked as closed.';
    }

    /* ---------------------------------------------------------------
       STEP 9: Complete the grocery list
       The WHERE clause repeats the safety checks. Exactly one row must change.
       --------------------------------------------------------------- */
    $stmt = $pdo->prepare(
        "UPDATE grocery_lists
            SET status = 'completed'
          WHERE list_id = :list_id
            AND household_id = :household_id
            AND assigned_shopper_id = :shopper_id
            AND status = 'ready'"
    );
    $stmt->execute([
        ':list_id'      => $listId,
        ':household_id' => $householdId,
        ':shopper_id'   => $userId,
    ]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('The list could not be marked completed.');
    }

    /* ---------------------------------------------------------------
       STEP 10: COMMIT. All the changes above become permanent together.
       --------------------------------------------------------------- */
    $pdo->commit();

} catch (PurchaseRejected $rejection) {

    // ROLLBACK: undo everything done since beginTransaction().
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($rejection->httpStatus === 404) {
        abort(404);
    }

    if ($rejection->keepInput) {
        old_input_save([
            'store_name'    => $storeName,
            'store_type'    => $storeType,
            'purchase_date' => $purchaseDate,
            'status'        => confirm_refill_array('status'),
            'qty'           => confirm_refill_array('qty'),
            'price'         => confirm_refill_array('price'),
        ]);
    }

    flash_errors($rejection->errors);
    redirect($returnPath);

} catch (PDOException $ex) {

    // ROLLBACK: a database error means nothing may remain.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Technical details go to the error log only, never to the screen.
    log_exception($ex, 'confirm purchase, list ' . $listId . ', user ' . $userId);

    // SQLSTATE 23000 + error 1062 = duplicate key (for example UNIQUE(purchases.list_id)).
    $isDuplicate = ($ex->getCode() === '23000') && ((int) ($ex->errorInfo[1] ?? 0) === 1062);

    flash_error(
        $isDuplicate
            ? 'This purchase has already been confirmed. It cannot be confirmed twice.'
            : 'We could not confirm your purchase because of a system problem. Nothing was saved. Please try again.'
    );
    redirect($returnPath);

} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    log_exception($ex, 'confirm purchase (unexpected), list ' . $listId . ', user ' . $userId);

    flash_error('We could not confirm your purchase because of a system problem. Nothing was saved. Please try again.');
    redirect($returnPath);
}

/* ===================== SUCCESS (only reached after commit) ===================== */

// The session draft is no longer needed.
unset($_SESSION['shopping_drafts'][$listId]);

flash_success(
    'Purchase confirmed! ' . $purchasedCount . ' item' . ($purchasedCount === 1 ? '' : 's')
    . ' bought and ' . $skippedCount . ' skipped for "' . $listName . '" at ' . $storeName
    . '. Total spent: ' . shop_money($totalCents)
    . '. The expense was recorded and the household pantry was updated.'
);

foreach ($warnings as $warning) {
    flash_set('warning', $warning);
}

// Post/Redirect/Get: refreshing the receipt page cannot re-submit the purchase.
redirect($returnPath);