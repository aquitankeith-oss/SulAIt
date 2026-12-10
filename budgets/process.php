<?php
/**
 * SulAIt! - budgets/process.php
 * Phase 8: Budget creation and update.
 * Phase 11: Budget deletion.
 *
 * Only Household Owners can create, update or delete budgets.
 * A budget that has grocery lists or recorded expenses can never be deleted,
 * because that would erase financial history.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
require_post_request('budgets/');

csrf_require('budgets/');

/* ===================== AUTHORIZATION ===================== */

// Get the active household and verify its owner.
$household = require_active_household();

$householdId = (int) $household['household_id'];
$userId      = current_user_id();

require_household_owner($householdId);

/* ===================== ACTION ===================== */

$action = post_string('action');

if ($action === 'update') {
    $budgetId = post_int('budget_id');
    $budgetName = post_string('budget_name');
    $periodType = post_string('period_type');
    $amount = post_decimal('amount', 0.01, 99999999.99);
    $periodStart = post_string('period_start');
    $periodEnd = post_string('period_end');
    $status = post_string('status');
    $errors = [];
    if ($budgetId === null) $errors[] = 'Invalid budget.';
    if (!length_between($budgetName, 2, 100)) $errors[] = 'Budget name must be between 2 and 100 characters.';
    if (!in_list($periodType, ['weekly','monthly','custom'])) $errors[] = 'Select a valid period type.';
    if ($amount === null || $amount <= 0) $errors[] = 'Budget amount must be greater than zero.';
    if (!is_valid_date($periodStart) || !is_valid_date($periodEnd)) $errors[] = 'Enter valid period dates.';
    if (is_valid_date($periodStart) && is_valid_date($periodEnd) && $periodEnd < $periodStart) $errors[] = 'Period end cannot be earlier than period start.';
    if (!in_list($status, ['active','closed'])) $errors[] = 'Select a valid budget status.';
    if ($errors) { flash_errors($errors); redirect('budgets/'); }

    $stmt = $pdo->prepare('SELECT budget_id FROM budgets WHERE budget_id = :id AND household_id = :household_id');
    $stmt->execute([':id'=>$budgetId, ':household_id'=>$householdId]);
    if ($stmt->fetchColumn() === false) abort(404);

    // Changing the coverage or limit after money has been recorded could rewrite history.
    $stmt = $pdo->prepare('SELECT 1 FROM expenses WHERE budget_id = :id AND household_id = :household_id LIMIT 1');
    $stmt->execute([':id'=>$budgetId, ':household_id'=>$householdId]);
    if ($stmt->fetchColumn() !== false) {
        flash_error('This budget has recorded expenses and can no longer be edited.');
        redirect('budgets/');
    }
    try {
        $stmt = $pdo->prepare('UPDATE budgets SET budget_name=:name, period_type=:period, amount=:amount, period_start=:start, period_end=:end, status=:status WHERE budget_id=:id AND household_id=:household_id');
        $stmt->execute([':name'=>$budgetName, ':period'=>$periodType, ':amount'=>number_format($amount,2,'.',''), ':start'=>$periodStart, ':end'=>$periodEnd, ':status'=>$status, ':id'=>$budgetId, ':household_id'=>$householdId]);
        flash_success('Budget updated successfully.');
    } catch (PDOException $ex) {
        log_exception($ex, 'update household budget');
        flash_error('The budget could not be updated.');
    }
    redirect('budgets/');
}

/* ===================== DELETE BUDGET (Phase 11) ===================== */

if ($action === 'delete') {
    $budgetId = post_int('budget_id');
    if ($budgetId === null) {
        flash_error('Invalid budget.');
        redirect('budgets/');
    }

    // Ownership: the budget must belong to the active household (404 otherwise).
    $stmt = $pdo->prepare('SELECT budget_name FROM budgets WHERE budget_id = :id AND household_id = :household_id LIMIT 1');
    $stmt->execute([':id' => $budgetId, ':household_id' => $householdId]);
    $budgetName = $stmt->fetchColumn();
    if ($budgetName === false) {
        abort(404);
    }

    try {
        // Recorded expenses are financial history: never deletable.
        if (db_exists('SELECT 1 FROM expenses WHERE budget_id = :id AND household_id = :household_id LIMIT 1',
                [':id' => $budgetId, ':household_id' => $householdId])) {
            flash_error('"' . $budgetName . '" has recorded expenses and cannot be deleted. '
                . 'Set its status to Closed instead if you no longer need it.');
            redirect('budgets/');
        }

        // Grocery lists (any status) point at the budget.
        if (db_exists('SELECT 1 FROM grocery_lists WHERE budget_id = :id AND household_id = :household_id LIMIT 1',
                [':id' => $budgetId, ':household_id' => $householdId])) {
            flash_error('"' . $budgetName . '" is used by one or more grocery lists and cannot be deleted. '
                . 'Delete those lists first, or set the budget to Closed.');
            redirect('budgets/');
        }

        $stmt = $pdo->prepare('DELETE FROM budgets WHERE budget_id = :id AND household_id = :household_id');
        $stmt->execute([':id' => $budgetId, ':household_id' => $householdId]);

        if ($stmt->rowCount() === 1) {
            flash_success('Budget "' . $budgetName . '" was deleted.');
        } else {
            flash_error('The budget could not be deleted. It may already have been removed.');
        }
    } catch (PDOException $ex) {
        if (is_foreign_key_delete_error($ex)) {
            flash_error('"' . $budgetName . '" is still used by other records (lists or expenses) and cannot be deleted.');
        } else {
            log_exception($ex, 'delete household budget');
            flash_error('The budget could not be deleted. Please try again.');
        }
    }
    redirect('budgets/');
}

if ($action !== 'create') {
    flash_error('Invalid budget action.');
    redirect('budgets/');
}

/* ===================== READ FORM DATA ===================== */

$budgetName = post_string('budget_name');
$periodType = post_string('period_type');
$amount     = post_decimal('amount', 0.01, 99999999.99);
$periodStart = post_string('period_start');
$periodEnd   = post_string('period_end');
$status      = post_string('status');

/* ===================== VALIDATION ===================== */

$errors = [];

// Budget name.
if (!length_between($budgetName, 2, 100)) {
    $errors[] = 'Budget name must be between 2 and 100 characters.';
}

// Period type.
$allowedPeriodTypes = [
    'weekly',
    'monthly',
    'custom',
];

if (!in_list($periodType, $allowedPeriodTypes)) {
    $errors[] = 'Please select a valid budget period type.';
}

// Budget amount.
if ($amount === null || $amount <= 0) {
    $errors[] = 'Budget amount must be greater than zero and cannot exceed ₱99,999,999.99.';
}

// Dates must be valid calendar dates in YYYY-MM-DD format.
$startIsValid = is_valid_date($periodStart);
$endIsValid   = is_valid_date($periodEnd);

if (!$startIsValid) {
    $errors[] = 'Please enter a valid period start date.';
}

if (!$endIsValid) {
    $errors[] = 'Please enter a valid period end date.';
}

// Compare dates only after confirming both are valid.
if ($startIsValid && $endIsValid && $periodEnd < $periodStart) {
    $errors[] = 'Period end cannot be earlier than period start.';
}

// Budget status.
$allowedStatuses = [
    'active',
    'closed',
];

if (!in_list($status, $allowedStatuses)) {
    $errors[] = 'Please select a valid budget status.';
}

/* ===================== HANDLE VALIDATION ERRORS ===================== */

if (!empty($errors)) {

    old_input_save([
        'budget_name'  => $budgetName,
        'period_type'  => $periodType,
        'amount'       => post_string('amount'),
        'period_start' => $periodStart,
        'period_end'   => $periodEnd,
        'status'       => $status,
    ]);

    flash_errors($errors);
    redirect('budgets/');
}

/* ===================== CREATE BUDGET ===================== */

try {

    $stmt = $pdo->prepare(
        'INSERT INTO budgets (
            household_id,
            created_by,
            budget_name,
            period_type,
            amount,
            period_start,
            period_end,
            status
        ) VALUES (
            :household_id,
            :created_by,
            :budget_name,
            :period_type,
            :amount,
            :period_start,
            :period_end,
            :status
        )'
    );

    $stmt->execute([
        ':household_id' => $householdId,
        ':created_by'   => $userId,
        ':budget_name'  => $budgetName,
        ':period_type'  => $periodType,
        ':amount'       => number_format($amount, 2, '.', ''),
        ':period_start' => $periodStart,
        ':period_end'   => $periodEnd,
        ':status'       => $status,
    ]);

    flash_success('Budget created successfully.');

} catch (PDOException $ex) {

    log_exception($ex, 'create household budget');

    flash_error('The budget could not be created. Please try again.');
}

redirect('budgets/');
