<?php
/**
 * SulAIt! - reports/process.php
 * Phase 14: Household pantry actions.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
require_post_request('reports/');
csrf_require('reports/');

$household = require_active_household();
$householdId = (int) $household['household_id'];
$userId = current_user_id();
require_household_member($householdId);

$action = post_string('action');
$redirect = 'reports/?tab=pantry';

if ($action === 'remove') {
    // Removal is restricted to the Household Owner to prevent accidental stock deletion.
    require_household_owner($householdId);
    $pantryId = post_int('pantry_id');
    if ($pantryId === null) {
        flash_error('Select a valid pantry item.');
        redirect($redirect);
    }
    try {
        $stmt = $pdo->prepare('DELETE FROM pantry_items WHERE pantry_id = :id AND household_id = :household_id');
        $stmt->execute([':id' => $pantryId, ':household_id' => $householdId]);
        if ($stmt->rowCount() !== 1) {
            flash_error('The pantry item was not found.');
        } else {
            flash_success('Pantry item removed.');
        }
    } catch (PDOException $ex) {
        log_exception($ex, 'remove pantry item');
        flash_error('The pantry item could not be removed.');
    }
    redirect($redirect);
}

$quantity = post_decimal('quantity', 0, 99999999.99);
$reorderLevel = post_decimal('reorder_level', 0, 99999999.99);
$location = post_string('storage_location');
$expiryDate = post_string('expiry_date');
$allowedLocations = ['pantry', 'fridge', 'freezer'];
$errors = [];

if ($quantity === null) $errors[] = 'Enter a valid quantity (zero or greater).';
if ($reorderLevel === null) $errors[] = 'Enter a valid reorder level (zero or greater).';
if (!in_list($location, $allowedLocations)) $errors[] = 'Choose a valid storage location.';
if ($expiryDate !== '' && !is_valid_date($expiryDate)) $errors[] = 'Enter a valid expiration date.';

if ($action === 'add') {
    $productId = post_int('product_id');
    if ($productId === null) $errors[] = 'Choose a product to add.';
    if ($productId !== null) {
        $stmt = $pdo->prepare('SELECT product_id FROM products WHERE product_id = :id AND household_id = :household_id AND is_active = 1 LIMIT 1');
        $stmt->execute([':id' => $productId, ':household_id' => $householdId]);
        if ($stmt->fetchColumn() === false) $errors[] = 'The selected product is not active in this household.';
    }
    if ($errors) {
        flash_errors($errors);
        redirect($redirect);
    }
    try {
        $stmt = $pdo->prepare('INSERT INTO pantry_items (household_id, product_id, quantity, storage_location, expiry_date, reorder_level)
            VALUES (:household_id, :product_id, :quantity, :location, :expiry, :reorder)');
        $stmt->execute([
            ':household_id' => $householdId,
            ':product_id' => $productId,
            ':quantity' => number_format($quantity, 2, '.', ''),
            ':location' => $location,
            ':expiry' => $expiryDate === '' ? null : $expiryDate,
            ':reorder' => number_format($reorderLevel, 2, '.', ''),
        ]);
        flash_success('Pantry item added.');
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            flash_error('This product is already in your pantry. Update its existing pantry record instead.');
        } else {
            log_exception($ex, 'add pantry item');
            flash_error('The pantry item could not be added.');
        }
    }
    redirect($redirect);
}

if ($action === 'update') {
    $pantryId = post_int('pantry_id');
    if ($pantryId === null) $errors[] = 'Select a valid pantry item.';
    if ($errors) {
        flash_errors($errors);
        redirect($redirect);
    }
    try {
        $stmt = $pdo->prepare('UPDATE pantry_items
            SET quantity = :quantity, storage_location = :location, expiry_date = :expiry, reorder_level = :reorder
            WHERE pantry_id = :id AND household_id = :household_id');
        $stmt->execute([
            ':quantity' => number_format($quantity, 2, '.', ''),
            ':location' => $location,
            ':expiry' => $expiryDate === '' ? null : $expiryDate,
            ':reorder' => number_format($reorderLevel, 2, '.', ''),
            ':id' => $pantryId,
            ':household_id' => $householdId,
        ]);
        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare('SELECT 1 FROM pantry_items WHERE pantry_id = :id AND household_id = :household_id');
            $check->execute([':id' => $pantryId, ':household_id' => $householdId]);
            if ($check->fetchColumn() === false) abort(404);
        }
        flash_success('Pantry item updated.');
    } catch (PDOException $ex) {
        log_exception($ex, 'update pantry item');
        flash_error('The pantry item could not be updated.');
    }
    redirect($redirect);
}

flash_error('Invalid pantry action.');
redirect($redirect);
