<?php
/**
 * SulAIt! - products/process.php
 * Phase 7: Product creation and update.
 * Phase 11: Product deletion.
 *
 * Only Household Owners can create, update or delete products.
 * A product that is used anywhere (purchase history, price history, grocery
 * lists, pantry) can never be deleted: deactivate it instead.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
require_post_request('products/');

csrf_require('products/');

/* ===================== AUTHORIZATION ===================== */

// Make sure the user belongs to an active household.
$household = require_active_household();

$householdId = (int) $household['household_id'];
$userId      = current_user_id();

// Only the Household Owner can create products.
require_household_owner($householdId);

/* ===================== ACTION ===================== */

$action = post_string('action');

// ===================== UPDATE PRODUCT =====================
if ($action === 'update') {
    $productId = post_int('product_id');
    $productName = post_string('product_name');
    $categoryId = post_int('category_id');
    $defaultUnit = post_string('default_unit');
    $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;
    $allowedUnits = ['pcs','kg','g','L','mL','pack','bottle','can','box','sack','dozen'];
    $errors = [];

    if ($productId === null) $errors[] = 'Invalid product.';
    if (!length_between($productName, 2, 100)) $errors[] = 'Product name must be between 2 and 100 characters.';
    if ($categoryId === null) $errors[] = 'Select a valid category.';
    if (!in_list($defaultUnit, $allowedUnits)) $errors[] = 'Select a valid default unit.';

    if ($errors) {
        flash_errors($errors);
        redirect('products/');
    }

    $stmt = $pdo->prepare('SELECT product_id FROM products WHERE product_id = :id AND household_id = :household_id LIMIT 1');
    $stmt->execute([':id' => $productId, ':household_id' => $householdId]);
    if ($stmt->fetchColumn() === false) abort(404);

    $stmt = $pdo->prepare('SELECT 1 FROM categories WHERE category_id = :id LIMIT 1');
    $stmt->execute([':id' => $categoryId]);
    if ($stmt->fetchColumn() === false) {
        flash_error('The selected category does not exist.');
        redirect('products/');
    }

    // Do not rewrite product details that are already part of a confirmed purchase.
    $stmt = $pdo->prepare('SELECT 1 FROM grocery_list_items i JOIN purchase_items pi ON pi.list_item_id = i.list_item_id WHERE i.product_id = :id LIMIT 1');
    $stmt->execute([':id' => $productId]);
    if ($stmt->fetchColumn() !== false) {
        flash_error('This product is linked to a completed purchase and cannot be edited.');
        redirect('products/');
    }

    try {
        $stmt = $pdo->prepare('UPDATE products SET product_name = :name, category_id = :category, default_unit = :unit, is_active = :active WHERE product_id = :id AND household_id = :household_id');
        $stmt->execute([':name'=>$productName, ':category'=>$categoryId, ':unit'=>$defaultUnit, ':active'=>$isActive, ':id'=>$productId, ':household_id'=>$householdId]);
        flash_success('Product updated successfully.');
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') flash_error('A product with the same name and unit already exists in this household.');
        else { log_exception($ex, 'update household product'); flash_error('The product could not be updated.'); }
    }
    redirect('products/');
}

// ===================== DELETE PRODUCT (Phase 11) =====================
if ($action === 'delete') {
    $productId = post_int('product_id');
    if ($productId === null) {
        flash_error('Invalid product.');
        redirect('products/');
    }

    // Ownership: the product must belong to the active household (404 otherwise).
    $stmt = $pdo->prepare('SELECT product_name FROM products WHERE product_id = :id AND household_id = :household_id LIMIT 1');
    $stmt->execute([':id' => $productId, ':household_id' => $householdId]);
    $productName = $stmt->fetchColumn();
    if ($productName === false) {
        abort(404);
    }

    try {
        // 1. Purchase or price history: never deletable, deactivate instead.
        if (db_exists('SELECT 1 FROM purchase_items WHERE product_id = :id LIMIT 1', [':id' => $productId])
            || db_exists('SELECT 1 FROM price_history WHERE product_id = :id LIMIT 1', [':id' => $productId])) {
            flash_error('"' . $productName . '" has purchase or price history and cannot be deleted. '
                . 'Edit the product and untick "Active product" to deactivate it instead.');
            redirect('products/');
        }

        // 2. Still on a grocery list or in the pantry.
        if (db_exists('SELECT 1 FROM grocery_list_items WHERE product_id = :id LIMIT 1', [':id' => $productId])) {
            flash_error('"' . $productName . '" is used on a grocery list. Remove it from those lists first, '
                . 'or deactivate the product instead.');
            redirect('products/');
        }
        if (db_exists('SELECT 1 FROM pantry_items WHERE product_id = :id AND household_id = :household_id LIMIT 1',
                [':id' => $productId, ':household_id' => $householdId])) {
            flash_error('"' . $productName . '" is in your pantry records and cannot be deleted. '
                . 'Deactivate the product instead.');
            redirect('products/');
        }

        // 3. Safe to delete. The foreign keys are still the final safeguard.
        $stmt = $pdo->prepare('DELETE FROM products WHERE product_id = :id AND household_id = :household_id');
        $stmt->execute([':id' => $productId, ':household_id' => $householdId]);

        if ($stmt->rowCount() === 1) {
            flash_success('Product "' . $productName . '" was deleted.');
        } else {
            flash_error('The product could not be deleted. It may already have been removed.');
        }
    } catch (PDOException $ex) {
        if (is_foreign_key_delete_error($ex)) {
            flash_error('"' . $productName . '" is still used by other records and cannot be deleted. '
                . 'Deactivate it instead.');
        } else {
            log_exception($ex, 'delete household product');
            flash_error('The product could not be deleted. Please try again.');
        }
    }
    redirect('products/');
}

if ($action !== 'create') {
    flash_error('Invalid product action.');
    redirect('products/');
}

/* ===================== READ FORM DATA ===================== */

$productName = post_string('product_name');
$categoryId  = post_int('category_id');
$defaultUnit = post_string('default_unit');

// Checked = 1; unchecked = 0.
$isActive = isset($_POST['is_active'])
    && $_POST['is_active'] === '1' ? 1 : 0;

/* ===================== VALIDATION ===================== */

$errors = [];

// Product name.
if (!length_between($productName, 2, 100)) {
    $errors[] = 'Product name must be between 2 and 100 characters.';
}

// Category.
if ($categoryId === null) {
    $errors[] = 'Please select a valid product category.';
}

// Default unit.
if (!length_between($defaultUnit, 1, 20)) {
    $errors[] = 'Please select a valid default unit.';
}

// Only allow the units offered by the product form.
$allowedUnits = [
    'pcs',
    'kg',
    'g',
    'L',
    'mL',
    'pack',
    'bottle',
    'can',
    'box',
    'sack',
    'dozen',
];

if (!in_list($defaultUnit, $allowedUnits)) {
    $errors[] = 'The selected default unit is not allowed.';
}

// Keep the submitted values if validation fails.
if (!empty($errors)) {
    old_input_save([
        'product_name' => $productName,
        'category_id'  => (string) ($categoryId ?? ''),
        'default_unit' => $defaultUnit,
        'is_active'    => (string) $isActive,
    ]);

    flash_errors($errors);
    redirect('products/');
}

/* ===================== CHECK CATEGORY ===================== */

try {
    $stmt = $pdo->prepare(
        'SELECT category_id
           FROM categories
          WHERE category_id = :category_id
          LIMIT 1'
    );

    $stmt->execute([
        ':category_id' => $categoryId
    ]);

    if ($stmt->fetchColumn() === false) {
        flash_error('The selected category does not exist.');
        redirect('products/');
    }

    /* ===================== INSERT PRODUCT ===================== */

    $stmt = $pdo->prepare(
        'INSERT INTO products (
            household_id,
            category_id,
            product_name,
            default_unit,
            is_active
        ) VALUES (
            :household_id,
            :category_id,
            :product_name,
            :default_unit,
            :is_active
        )'
    );

    $stmt->execute([
        ':household_id' => $householdId,
        ':category_id'  => $categoryId,
        ':product_name' => $productName,
        ':default_unit' => $defaultUnit,
        ':is_active'    => $isActive,
    ]);

    flash_success('Product added successfully to your household catalog.');

} catch (PDOException $ex) {

    // MySQL duplicate entry error.
    if ($ex->getCode() === '23000') {

        flash_error(
            'A product with the same name and default unit already exists in your household.'
        );

    } else {

        log_exception($ex, 'create household product');

        flash_error(
            'The product could not be added. Please try again.'
        );
    }
}

redirect('products/');
