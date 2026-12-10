<?php
/**
 * SulAIt! - lists/process.php
 * Phase 9: Create lists, add items, assign shopper and mark ready.
 * Phase 11: Delete a grocery list (its items go with it via ON DELETE CASCADE)
 *           and delete a single grocery list item.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
require_post_request('lists/');
csrf_require('lists/');

$household = require_active_household();
$householdId = (int) $household['household_id'];
$userId = current_user_id();
require_household_owner($householdId);

$action = post_string('action');

if ($action === 'update_list') {
    $listId = post_int('list_id');
    $listName = post_string('list_name');
    $budgetId = post_int('budget_id');
    if ($listId === null || !length_between($listName, 2, 100) || $budgetId === null) {
        flash_error('Enter a valid list name and household budget.');
        redirect('lists/');
    }
    $stmt = $pdo->prepare("SELECT list_id FROM grocery_lists WHERE list_id=:id AND household_id=:household_id AND created_by=:owner_id AND status='draft'");
    $stmt->execute([':id'=>$listId, ':household_id'=>$householdId, ':owner_id'=>$userId]);
    if ($stmt->fetchColumn() === false) abort(404);
    $stmt = $pdo->prepare("SELECT budget_id FROM budgets WHERE budget_id=:budget_id AND household_id=:household_id AND status='active'");
    $stmt->execute([':budget_id'=>$budgetId, ':household_id'=>$householdId]);
    if ($stmt->fetchColumn() === false) {
        flash_error('Choose an active budget belonging to this household.');
        redirect('lists/view.php?id='.$listId);
    }
    try {
        $stmt = $pdo->prepare("UPDATE grocery_lists SET list_name=:name, budget_id=:budget WHERE list_id=:id AND household_id=:household_id AND created_by=:owner_id AND status='draft'");
        $stmt->execute([':name'=>$listName, ':budget'=>$budgetId, ':id'=>$listId, ':household_id'=>$householdId, ':owner_id'=>$userId]);
        flash_success('Grocery list updated.');
    } catch (PDOException $ex) {
        log_exception($ex, 'update grocery list');
        flash_error('The grocery list could not be updated.');
    }
    redirect('lists/view.php?id='.$listId);
}

if ($action === 'update_item') {
    $listId = post_int('list_id');
    $itemId = post_int('list_item_id');
    $plannedQty = post_decimal('planned_qty', 0.01, 99999999.99);
    $priceRaw = post_string('estimated_price');
    $estimatedPrice = $priceRaw === '' ? null : post_decimal('estimated_price', 0, 99999999.99);
    $priority = post_string('priority');
    if ($listId === null || $itemId === null || $plannedQty === null || ($priceRaw !== '' && $estimatedPrice === null) || !in_list($priority, ['essential','optional'])) {
        flash_error('Enter a valid quantity, estimated price, and priority.');
        redirect('lists/');
    }
    $stmt = $pdo->prepare("SELECT l.list_id, l.status FROM grocery_lists l JOIN grocery_list_items i ON i.list_id=l.list_id WHERE l.list_id=:list_id AND i.list_item_id=:item_id AND l.household_id=:household_id AND l.created_by=:owner_id LIMIT 1");
    $stmt->execute([':list_id'=>$listId, ':item_id'=>$itemId, ':household_id'=>$householdId, ':owner_id'=>$userId]);
    $itemList = $stmt->fetch();
    if (!$itemList) abort(404);
    if ($itemList['status'] !== 'draft') {
        flash_error('Items on ready, completed, or cancelled lists cannot be edited.');
        redirect('lists/view.php?id='.$listId);
    }
    try {
        // Confirm the item is still pending and has not entered purchase history.
        $stmt = $pdo->prepare("SELECT 1 FROM grocery_list_items i
                               JOIN grocery_lists l ON l.list_id=i.list_id
                               WHERE i.list_item_id=:item_id AND l.list_id=:list_id
                                 AND l.household_id=:household_id AND l.created_by=:owner_id
                                 AND l.status='draft' AND i.item_status='pending'
                                 AND NOT EXISTS (SELECT 1 FROM purchase_items pi WHERE pi.list_item_id=i.list_item_id)
                               LIMIT 1");
        $stmt->execute([':item_id'=>$itemId, ':list_id'=>$listId, ':household_id'=>$householdId, ':owner_id'=>$userId]);
        if ($stmt->fetchColumn() === false) {
            flash_error('This item is immutable or could not be updated.');
            redirect('lists/view.php?id='.$listId);
        }

        $stmt = $pdo->prepare("UPDATE grocery_list_items
                               SET planned_qty=:qty, estimated_price=:price, priority=:priority
                               WHERE list_item_id=:item_id AND list_id=:list_id AND item_status='pending'");
        $stmt->execute([':qty'=>number_format($plannedQty,2,'.',''), ':price'=>$estimatedPrice===null?null:number_format($estimatedPrice,2,'.',''), ':priority'=>$priority, ':item_id'=>$itemId, ':list_id'=>$listId]);
        flash_success('Grocery list item updated.');
    } catch (PDOException $ex) {
        log_exception($ex, 'update grocery list item');
        flash_error('The grocery list item could not be updated.');
    }
    redirect('lists/view.php?id='.$listId);
}

if ($action === 'create_list') {
    $listName = post_string('list_name');
    $budgetId = post_int('budget_id');
    $errors = [];

    if (!length_between($listName, 2, 100)) {
        $errors[] = 'List name must be between 2 and 100 characters.';
    }
    if ($budgetId === null) {
        $errors[] = 'Please select a valid household budget.';
    }

    if ($budgetId !== null) {
        $stmt = $pdo->prepare("SELECT budget_id FROM budgets
                               WHERE budget_id = :budget_id
                                 AND household_id = :household_id
                               LIMIT 1");
        $stmt->execute([':budget_id' => $budgetId, ':household_id' => $householdId]);
        if ($stmt->fetchColumn() === false) {
            $errors[] = 'The selected budget does not belong to this household.';
        }
    }

    if ($errors) {
        old_input_save(['list_name' => $listName, 'budget_id' => (string) ($budgetId ?? '')]);
        flash_errors($errors);
        redirect('lists/');
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO grocery_lists
            (household_id, budget_id, created_by, list_name, status)
            VALUES (:household_id, :budget_id, :created_by, :list_name, 'draft')");
        $stmt->execute([
            ':household_id' => $householdId,
            ':budget_id' => $budgetId,
            ':created_by' => $userId,
            ':list_name' => $listName,
        ]);
        $newListId = (int) $pdo->lastInsertId();
        flash_success('Grocery list created. Add items and assign a shopper.');
        redirect('lists/view.php?id=' . $newListId);
    } catch (PDOException $ex) {
        log_exception($ex, 'create grocery list');
        flash_error('The grocery list could not be created.');
        redirect('lists/');
    }
}

/* ===================== DELETE GROCERY LIST (Phase 11) ===================== */
/*
 * Only draft or cancelled lists that never produced a purchase can be deleted.
 * Ready lists are already shared with a shopper, and completed lists are part
 * of the household's purchase history. Deleting the list removes its items
 * (grocery_list_items.list_id is ON DELETE CASCADE).
 */
if ($action === 'delete_list') {
    $listId = post_int('list_id');
    if ($listId === null) {
        flash_error('Invalid grocery list.');
        redirect('lists/');
    }

    // Ownership: the list must belong to the active household (404 otherwise).
    $stmt = $pdo->prepare('SELECT list_name, status FROM grocery_lists WHERE list_id = :id AND household_id = :household_id LIMIT 1');
    $stmt->execute([':id' => $listId, ':household_id' => $householdId]);
    $listRow = $stmt->fetch();
    if (!$listRow) {
        abort(404);
    }
    $listName = (string) $listRow['list_name'];

    try {
        if (db_exists('SELECT 1 FROM purchases WHERE list_id = :id LIMIT 1', [':id' => $listId])) {
            flash_error('"' . $listName . '" has a confirmed purchase and is part of your purchase history, so it cannot be deleted.');
            redirect('lists/view.php?id=' . $listId);
        }
        if (!in_list($listRow['status'], ['draft', 'cancelled'])) {
            flash_error('Only draft or cancelled grocery lists can be deleted. "' . $listName . '" is '
                . $listRow['status'] . '.');
            redirect('lists/view.php?id=' . $listId);
        }

        $stmt = $pdo->prepare("DELETE FROM grocery_lists
                               WHERE list_id = :id AND household_id = :household_id
                                 AND status IN ('draft','cancelled')");
        $stmt->execute([':id' => $listId, ':household_id' => $householdId]);

        if ($stmt->rowCount() === 1) {
            flash_success('Grocery list "' . $listName . '" and its items were deleted.');
        } else {
            flash_error('The grocery list could not be deleted. It may already have been removed.');
        }
    } catch (PDOException $ex) {
        if (is_foreign_key_delete_error($ex)) {
            flash_error('"' . $listName . '" is linked to purchase records and cannot be deleted.');
            redirect('lists/view.php?id=' . $listId);
        }
        log_exception($ex, 'delete grocery list');
        flash_error('The grocery list could not be deleted. Please try again.');
    }
    redirect('lists/');
}

/* ===================== DELETE GROCERY LIST ITEM (Phase 11) ===================== */
/*
 * An item can be removed only while its list is still a draft, the item is
 * still pending, and it is not part of any purchase.
 */
if ($action === 'delete_item') {
    $listId = post_int('list_id');
    $itemId = post_int('list_item_id');
    if ($listId === null || $itemId === null) {
        flash_error('Invalid grocery list item.');
        redirect('lists/');
    }

    // Ownership: the item must sit on a list of the active household (404 otherwise).
    $stmt = $pdo->prepare('SELECT l.status AS list_status, i.item_status, p.product_name
                             FROM grocery_list_items i
                             JOIN grocery_lists l ON l.list_id = i.list_id
                             JOIN products p ON p.product_id = i.product_id
                            WHERE i.list_item_id = :item_id AND l.list_id = :list_id
                              AND l.household_id = :household_id
                            LIMIT 1');
    $stmt->execute([':item_id' => $itemId, ':list_id' => $listId, ':household_id' => $householdId]);
    $itemRow = $stmt->fetch();
    if (!$itemRow) {
        abort(404);
    }
    $productName = (string) $itemRow['product_name'];

    try {
        if (db_exists('SELECT 1 FROM purchase_items WHERE list_item_id = :id LIMIT 1', [':id' => $itemId])) {
            flash_error('"' . $productName . '" is part of a confirmed purchase and cannot be deleted.');
            redirect('lists/view.php?id=' . $listId);
        }
        if ($itemRow['list_status'] !== 'draft') {
            flash_error('Items can only be deleted from draft grocery lists.');
            redirect('lists/view.php?id=' . $listId);
        }
        if ($itemRow['item_status'] !== 'pending') {
            flash_error('Only pending items can be deleted.');
            redirect('lists/view.php?id=' . $listId);
        }

        $stmt = $pdo->prepare("DELETE i FROM grocery_list_items i
                               JOIN grocery_lists l ON l.list_id = i.list_id
                               WHERE i.list_item_id = :item_id AND i.list_id = :list_id
                                 AND i.item_status = 'pending'
                                 AND l.household_id = :household_id AND l.status = 'draft'");
        $stmt->execute([':item_id' => $itemId, ':list_id' => $listId, ':household_id' => $householdId]);

        if ($stmt->rowCount() === 1) {
            flash_success('"' . $productName . '" was removed from the grocery list.');
        } else {
            flash_error('The item could not be deleted. It may already have been removed.');
        }
    } catch (PDOException $ex) {
        if (is_foreign_key_delete_error($ex)) {
            flash_error('"' . $productName . '" is linked to purchase records and cannot be deleted.');
        } else {
            log_exception($ex, 'delete grocery list item');
            flash_error('The item could not be deleted. Please try again.');
        }
    }
    redirect('lists/view.php?id=' . $listId);
}

$listId = post_int('list_id');
if ($listId === null) {
    flash_error('Invalid grocery list.');
    redirect('lists/');
}

// Confirm list belongs to active household and is still a draft.
$stmt = $pdo->prepare("SELECT list_id, assigned_shopper_id, status
                       FROM grocery_lists
                       WHERE list_id = :list_id AND household_id = :household_id
                       LIMIT 1");
$stmt->execute([':list_id' => $listId, ':household_id' => $householdId]);
$list = $stmt->fetch();

if (!$list) {
    abort(404);
}
if ($list['status'] !== 'draft') {
    flash_error('Only draft grocery lists can be changed.');
    redirect('lists/view.php?id=' . $listId);
}

if ($action === 'add_item') {
    $productId = post_int('product_id');
    $plannedQty = post_decimal('planned_qty', 0.01, 99999999.99);
    $priceRaw = post_string('estimated_price');
    $estimatedPrice = ($priceRaw === '') ? null : post_decimal('estimated_price', 0, 99999999.99);
    $priority = post_string('priority');
    $errors = [];

    if ($productId === null) {
        $errors[] = 'Please select a product.';
    }
    if ($plannedQty === null || $plannedQty <= 0) {
        $errors[] = 'Planned quantity must be greater than zero.';
    }
    if ($priceRaw !== '' && $estimatedPrice === null) {
        $errors[] = 'Estimated unit price must be a valid amount of zero or more.';
    }
    if (!in_list($priority, ['essential', 'optional'])) {
        $errors[] = 'Please select Essential or Optional priority.';
    }

    if ($productId !== null) {
        $stmt = $pdo->prepare("SELECT product_id FROM products
                               WHERE product_id = :product_id
                                 AND household_id = :household_id
                                 AND is_active = 1
                               LIMIT 1");
        $stmt->execute([':product_id' => $productId, ':household_id' => $householdId]);
        if ($stmt->fetchColumn() === false) {
            $errors[] = 'The selected product is not an active product in this household.';
        }
    }

    if ($errors) {
        old_input_save([
            'product_id' => (string) ($productId ?? ''),
            'planned_qty' => post_string('planned_qty'),
            'estimated_price' => $priceRaw,
            'priority' => $priority,
        ]);
        flash_errors($errors);
        redirect('lists/view.php?id=' . $listId);
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO grocery_list_items
            (list_id, product_id, planned_qty, estimated_price, priority)
            VALUES (:list_id, :product_id, :planned_qty, :estimated_price, :priority)");
        $stmt->execute([
            ':list_id' => $listId,
            ':product_id' => $productId,
            ':planned_qty' => number_format($plannedQty, 2, '.', ''),
            ':estimated_price' => $estimatedPrice === null ? null : number_format($estimatedPrice, 2, '.', ''),
            ':priority' => $priority,
        ]);
        flash_success('Grocery item added.');
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            flash_error('That product is already included in this grocery list. The database allows each product only once per list.');
        } else {
            log_exception($ex, 'add grocery list item');
            flash_error('The grocery item could not be added.');
        }
    }
    redirect('lists/view.php?id=' . $listId);
}

if ($action === 'assign_shopper') {
    $shopperId = post_int('assigned_shopper_id');
    if ($shopperId === null || $shopperId === $userId) {
        flash_error('Choose a different household member as the shopper. The owner cannot shop their own list.');
        redirect('lists/view.php?id=' . $listId);
    }

    $stmt = $pdo->prepare("SELECT 1 FROM household_members
                           WHERE household_id = :household_id
                             AND user_id = :shopper_id
                             AND role = 'member'
                           LIMIT 1");
    $stmt->execute([':household_id' => $householdId, ':shopper_id' => $shopperId]);
    if ($stmt->fetchColumn() === false) {
        flash_error('The selected shopper is not an eligible member of this household.');
        redirect('lists/view.php?id=' . $listId);
    }

    try {
        $stmt = $pdo->prepare("UPDATE grocery_lists
                               SET assigned_shopper_id = :shopper_id
                               WHERE list_id = :list_id
                                 AND household_id = :household_id
                                 AND created_by = :owner_id
                                 AND status = 'draft'");
        $stmt->execute([
            ':shopper_id' => $shopperId,
            ':list_id' => $listId,
            ':household_id' => $householdId,
            ':owner_id' => $userId,
        ]);
        flash_success('Shopper assigned successfully.');
    } catch (PDOException $ex) {
        log_exception($ex, 'assign grocery shopper');
        flash_error('The shopper could not be assigned.');
    }
    redirect('lists/view.php?id=' . $listId);
}

if ($action === 'mark_ready') {
    if (empty($list['assigned_shopper_id'])) {
        flash_error('Assign a household member before marking the list ready.');
        redirect('lists/view.php?id=' . $listId);
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM grocery_list_items WHERE list_id = :list_id");
    $stmt->execute([':list_id' => $listId]);
    if ((int) $stmt->fetchColumn() < 1) {
        flash_error('Add at least one grocery item before marking the list ready.');
        redirect('lists/view.php?id=' . $listId);
    }

    try {
        // The database CHECK constraint also enforces the assigned-shopper requirement.
        $stmt = $pdo->prepare("UPDATE grocery_lists
                               SET status = 'ready'
                               WHERE list_id = :list_id
                                 AND household_id = :household_id
                                 AND created_by = :owner_id
                                 AND status = 'draft'
                                 AND assigned_shopper_id IS NOT NULL
                                 AND assigned_shopper_id <> created_by");
        $stmt->execute([
            ':list_id' => $listId,
            ':household_id' => $householdId,
            ':owner_id' => $userId,
        ]);
        if ($stmt->rowCount() !== 1) {
            flash_error('The list could not be marked ready. Check its shopper assignment and status.');
        } else {
            flash_success('Grocery list marked as ready and shared with the assigned shopper.');
        }
    } catch (PDOException $ex) {
        log_exception($ex, 'mark grocery list ready');
        flash_error('The grocery list could not be marked ready.');
    }
    redirect('lists/view.php?id=' . $listId);
}

flash_error('Invalid grocery list action.');
redirect('lists/');
