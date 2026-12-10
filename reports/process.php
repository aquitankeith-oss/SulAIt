<?php
/**
 * SulAIt! - reports/process.php
 * Phase 14: Pantry actions (process file, no HTML).
 *
 * Actions (POST "action"):
 *   add    - add a product to the pantry (blocked if it is already there)
 *   update - change quantity, storage location, expiry date and reorder level
 *   remove - delete a pantry entry
 *
 * Only the Household Owner can change the pantry. Every query is limited
 * to the active household, so knowing a pantry_id is not permission.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

$back = 'reports/?tab=pantry';

require_login();
require_post_request($back);
csrf_require($back);

/* ===================== AUTHORIZATION ===================== */

$household   = require_active_household();
$householdId = (int) $household['household_id'];

require_household_owner($householdId);

/* ===================== SHARED INPUT ===================== */

$action           = post_string('action');
$allowedLocations = ['pantry', 'fridge', 'freezer'];

/**
 * Read and validate the four editable pantry fields.
 * Returns [values, errors].
 */
function read_pantry_fields(array $allowedLocations): array
{
    $errors = [];

    $quantity = post_decimal('quantity', 0, 99999999.99);
    if ($quantity === null) {
        $errors[] = 'Quantity must be a number of zero or more (up to 2 decimal places).';
    }

    $location = post_string('storage_location');
    if (!in_list($location, $allowedLocations)) {
        $errors[] = 'Choose Pantry, Fridge or Freezer as the storage location.';
    }

    $expiry = post_string('expiry_date');
    if ($expiry === '') {
        $expiry = null;                       // no expiry date
    } elseif (!is_valid_date($expiry)) {
        $errors[] = 'Enter a valid expiry date or leave it blank.';
    }

    $reorderRaw = post_string('reorder_level');
    $reorder    = $reorderRaw === '' ? 0.0 : post_decimal('reorder_level', 0, 99999999.99);
    if ($reorder === null) {
        $errors[] = 'Reorder level must be a number of zero or more (up to 2 decimal places).';
    }

    return [
        [
            'quantity'         => $quantity,
            'storage_location' => $location,
            'expiry_date'      => $expiry,
            'reorder_level'    => $reorder,
        ],
        $errors,
    ];
}

/* ===================== ADD PANTRY ITEM ===================== */

if ($action === 'add') {
    $productId = post_int('product_id');
    [$fields, $errors] = read_pantry_fields($allowedLocations);

    if ($productId === null) {
        $errors[] = 'Please select a product.';
    }

    $product = null;
    if ($productId !== null) {
        $stmt = $pdo->prepare(
            'SELECT product_id, product_name, default_unit
               FROM products
              WHERE product_id = :product_id
                AND household_id = :household_id
                AND is_active = 1
              LIMIT 1'
        );
        $stmt->execute([':product_id' => $productId, ':household_id' => $householdId]);
        $product = $stmt->fetch();
        if ($product === false) {
            $errors[] = 'The selected product is not an active product in this household.';
        }
    }

    if ($errors) {
        old_input_save([
            'product_id'       => (string) ($productId ?? ''),
            'quantity'         => post_string('quantity'),
            'storage_location' => post_string('storage_location'),
            'expiry_date'      => post_string('expiry_date'),
            'reorder_level'    => post_string('reorder_level'),
        ]);
        flash_errors($errors);
        redirect($back);
    }

    // Already-have-it check (pantry lookup).
    $stmt = $pdo->prepare(
        'SELECT quantity FROM pantry_items
          WHERE household_id = :household_id AND product_id = :product_id
          LIMIT 1'
    );
    $stmt->execute([':household_id' => $householdId, ':product_id' => $productId]);
    $existingQty = $stmt->fetchColumn();

    if ($existingQty !== false) {
        flash_set(
            'warning',
            'You already have ' . $product['product_name'] . ' in the pantry ('
            . format_qty($existingQty) . ' ' . $product['default_unit']
            . '). Update the existing entry instead of adding it again.'
        );
        redirect($back);
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO pantry_items
                (household_id, product_id, quantity, storage_location, expiry_date, reorder_level)
             VALUES
                (:household_id, :product_id, :quantity, :storage_location, :expiry_date, :reorder_level)'
        );
        $stmt->execute([
            ':household_id'     => $householdId,
            ':product_id'       => $productId,
            ':quantity'         => number_format($fields['quantity'], 2, '.', ''),
            ':storage_location' => $fields['storage_location'],
            ':expiry_date'      => $fields['expiry_date'],
            ':reorder_level'    => number_format($fields['reorder_level'], 2, '.', ''),
        ]);
        flash_success($product['product_name'] . ' was added to the pantry.');

    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            // UNIQUE(household_id, product_id): someone added it at the same moment.
            flash_set('warning', 'You already have ' . $product['product_name'] . ' in the pantry. Update the existing entry instead.');
        } else {
            log_exception($ex, 'add pantry item');
            flash_error('The pantry item could not be added. Please try again.');
        }
    }
    redirect($back);
}

/* ===================== UPDATE PANTRY ITEM ===================== */

if ($action === 'update') {
    $pantryId = post_int('pantry_id');
    if ($pantryId === null) {
        flash_error('Invalid pantry item.');
        redirect($back);
    }

    // 404 if the pantry item is not in the active household.
    require_record_in_household('pantry_items', $pantryId, $householdId);

    [$fields, $errors] = read_pantry_fields($allowedLocations);
    if ($errors) {
        flash_errors($errors);
        redirect($back);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE pantry_items
                SET quantity = :quantity,
                    storage_location = :storage_location,
                    expiry_date = :expiry_date,
                    reorder_level = :reorder_level
              WHERE pantry_id = :pantry_id
                AND household_id = :household_id'
        );
        $stmt->execute([
            ':quantity'         => number_format($fields['quantity'], 2, '.', ''),
            ':storage_location' => $fields['storage_location'],
            ':expiry_date'      => $fields['expiry_date'],
            ':reorder_level'    => number_format($fields['reorder_level'], 2, '.', ''),
            ':pantry_id'        => $pantryId,
            ':household_id'     => $householdId,
        ]);
        // rowCount() is 0 when nothing changed; that is still a successful save.

        flash_success('Pantry item updated.');

        // Low-stock notice right after saving.
        if ($fields['quantity'] <= 0) {
            flash_set('warning', 'This item is now out of stock. Consider adding it to your next grocery list.');
        } elseif ($fields['reorder_level'] > 0 && $fields['quantity'] <= $fields['reorder_level']) {
            flash_set('warning', 'This item is at or below its reorder level (low stock).');
        }

    } catch (PDOException $ex) {
        log_exception($ex, 'update pantry item');
        flash_error('The pantry item could not be updated.');
    }
    redirect($back);
}

/* ===================== REMOVE PANTRY ITEM ===================== */

if ($action === 'remove') {
    $pantryId = post_int('pantry_id');
    if ($pantryId === null) {
        flash_error('Invalid pantry item.');
        redirect($back);
    }

    require_record_in_household('pantry_items', $pantryId, $householdId);

    try {
        // No other table references pantry_items, so removing it never
        // touches purchase, expense or price history.
        $stmt = $pdo->prepare(
            'DELETE FROM pantry_items
              WHERE pantry_id = :pantry_id
                AND household_id = :household_id'
        );
        $stmt->execute([':pantry_id' => $pantryId, ':household_id' => $householdId]);

        if ($stmt->rowCount() === 1) {
            flash_success('Pantry item removed.');
        } else {
            flash_error('The pantry item was not found.');
        }
    } catch (PDOException $ex) {
        log_exception($ex, 'remove pantry item');
        flash_error('The pantry item could not be removed.');
    }
    redirect($back);
}

/* ===================== INVALID ACTION ===================== */

flash_error('Invalid pantry action.');
redirect($back);
