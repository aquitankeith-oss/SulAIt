<?php
/**
 * SulAIt! - households/process.php
 * Phase 6: Household Management
 * Phase 11: Household deletion
 *
 * RESPONSIBILITY:
 * - Create households
 * - Join households using invitation codes
 * - Update household information
 * - Delete an empty household (Owner only)
 *
 * SECURITY:
 * - Login required
 * - POST requests only
 * - CSRF protection
 * - Prepared statements
 * - Server-side validation
 * - Owner authorization
 * - Database transactions
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Only authenticated users can process household operations.
require_login();

// This file must only receive POST requests.
require_post_request('households/');

// Verify CSRF token before processing any operation.
csrf_require('households/');

/* ===================== READ ACTION ===================== */

$action = post_string('action');

$userId = current_user_id();

/* ===================== CREATE HOUSEHOLD ===================== */

if ($action === 'create') {

    $householdName = post_string('household_name');
    $city          = post_string('city');

    // Validate household name.
    if ($householdName === '') {
        flash_error('Household name is required.');
        redirect('households/');
    }

    if (!length_between($householdName, 2, 100)) {
        flash_error('Household name must be between 2 and 100 characters.');
        redirect('households/');
    }

    // Validate city (optional).
    if ($city !== '' && text_length($city) > 100) {
        flash_error('City must not exceed 100 characters.');
        redirect('households/');
    }

    $city = $city === '' ? null : $city;

    /*
     * Both inserts MUST succeed together:
     *
     * 1. Insert the household.
     * 2. Insert the creator into household_members as owner.
     *
     * If either insert fails, rollback both operations.
     *
     * Invitation code generation is retried if a rare unique-code
     * collision occurs.
     */

    $maxAttempts = 5;
    $created = false;

    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {

        $inviteCode = generate_invite_code(8);

        try {

            $pdo->beginTransaction();

            // 1. Create the household.
            $stmt = $pdo->prepare(
                'INSERT INTO households
                    (owner_id, household_name, city, invite_code)
                 VALUES
                    (:owner_id, :household_name, :city, :invite_code)'
            );

            $stmt->execute([
                ':owner_id'      => $userId,
                ':household_name' => $householdName,
                ':city'           => $city,
                ':invite_code'    => $inviteCode,
            ]);

            $householdId = (int) $pdo->lastInsertId();

            // 2. Add the creator as the household owner.
            $stmt = $pdo->prepare(
                'INSERT INTO household_members
                    (household_id, user_id, role)
                 VALUES
                    (:household_id, :user_id, :role)'
            );

            $stmt->execute([
                ':household_id' => $householdId,
                ':user_id'      => $userId,
                ':role'         => 'owner',
            ]);

            // Both inserts succeeded.
            $pdo->commit();

            $created = true;

            // Make the newly created household active.
            set_active_household($householdId);

            flash_success(
                'Household created successfully! You are now the Household Owner.'
            );

            break;

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            /*
             * Check whether the generated invitation code caused
             * a unique-key collision.
             *
             * If another request inserted the same code at the
             * same time, try generating another code.
             */

            if ($ex->getCode() === '23000') {

                $check = $pdo->prepare(
                    'SELECT 1
                       FROM households
                      WHERE invite_code = :invite_code
                      LIMIT 1'
                );

                $check->execute([
                    ':invite_code' => $inviteCode
                ]);

                if ($check->fetchColumn() !== false && $attempt < $maxAttempts) {
                    continue;
                }
            }

            log_exception($ex, 'Create household');

            flash_error(
                'Unable to create your household. Please try again.'
            );

            redirect('households/');
        }
    }

    if (!$created) {

        flash_error(
            'Unable to generate a unique invitation code. Please try again.'
        );

        redirect('households/');
    }

    redirect('households/');
}

/* ===================== JOIN HOUSEHOLD ===================== */

if ($action === 'join') {

    $inviteCode = strtoupper(post_string('invite_code'));

    // Validate invitation code.
    if ($inviteCode === '') {
        flash_error('Please enter an invitation code.');
        redirect('households/');
    }

    if (!preg_match('/^[A-Z0-9]{8,20}$/', $inviteCode)) {
        flash_error('Invalid invitation code format.');
        redirect('households/');
    }

    try {

        // 1. Find the household using the invitation code.
        $stmt = $pdo->prepare(
            'SELECT household_id, household_name
               FROM households
              WHERE invite_code = :invite_code
              LIMIT 1'
        );

        $stmt->execute([
            ':invite_code' => $inviteCode
        ]);

        $household = $stmt->fetch();

        // 2. Check whether the invitation code exists.
        if ($household === false) {

            flash_error(
                'The invitation code is invalid. Please check the code and try again.'
            );

            redirect('households/');
        }

        $householdId = (int) $household['household_id'];

        // 3. Prevent duplicate household membership.
        if (is_household_member($householdId, $userId)) {

            flash_error(
                'You are already a member of this household.'
            );

            redirect('households/');
        }

        // 4. Insert the user as a household member.
        $stmt = $pdo->prepare(
            'INSERT INTO household_members
                (household_id, user_id, role)
             VALUES
                (:household_id, :user_id, :role)'
        );

        $stmt->execute([
            ':household_id' => $householdId,
            ':user_id'      => $userId,
            ':role'         => 'member',
        ]);

        // Make the joined household active.
        set_active_household($householdId);

        flash_success(
            'You successfully joined "' .
            $household['household_name'] .
            '" as a Household Member!'
        );

    } catch (PDOException $ex) {

        /*
         * The UNIQUE(household_id, user_id) constraint in the
         * database also protects against simultaneous duplicate
         * membership requests.
         */

        if ($ex->getCode() === '23000' &&
            is_string($ex->getMessage()) &&
            is_household_member((int) ($householdId ?? 0), $userId)) {

            flash_error(
                'You are already a member of this household.'
            );

            redirect('households/');
        }

        log_exception($ex, 'Join household');

        flash_error(
            'Unable to join the household. Please try again.'
        );

        redirect('households/');
    }

    redirect('households/');
}

/* ===================== UPDATE HOUSEHOLD ===================== */

if ($action === 'update') {

    $householdName = post_string('household_name');
    $city          = post_string('city');

    // The user must have an active household.
    $household = get_active_household();

    if ($household === null) {

        flash_error(
            'You must belong to a household before editing household information.'
        );

        redirect('households/');
    }

    $householdId = (int) $household['household_id'];

    /*
     * Only the household owner can update household information.
     * This check happens on the server, not just in the interface.
     */
    require_household_owner($householdId);

    // Validate household name.
    if ($householdName === '') {

        flash_error('Household name is required.');
        redirect('households/');
    }

    if (!length_between($householdName, 2, 100)) {

        flash_error(
            'Household name must be between 2 and 100 characters.'
        );

        redirect('households/');
    }

    // Validate city.
    if ($city !== '' && text_length($city) > 100) {

        flash_error('City must not exceed 100 characters.');
        redirect('households/');
    }

    $city = $city === '' ? null : $city;

    try {

        // Update only the active household.
        $stmt = $pdo->prepare(
            'UPDATE households
                SET household_name = :household_name,
                    city = :city
              WHERE household_id = :household_id'
        );

        $stmt->execute([
            ':household_name' => $householdName,
            ':city'           => $city,
            ':household_id'   => $householdId,
        ]);

        flash_success(
            'Household information updated successfully.'
        );

    } catch (PDOException $ex) {

        log_exception($ex, 'Update household');

        flash_error(
            'Unable to update household information. Please try again.'
        );
    }

    redirect('households/');
}

/* ===================== DELETE HOUSEHOLD (Phase 11) ===================== */
/*
 * A household can only be deleted when nothing depends on it:
 *   - the Owner is its only member, and
 *   - it has no products, budgets, grocery lists, purchases, expenses or
 *     pantry records (all of these reference the household with RESTRICT).
 * This protects financial and purchase history from accidental deletion.
 * The owner's membership row and the household row are removed together in
 * one transaction.
 */
if ($action === 'delete') {

    $household = get_active_household();

    if ($household === null) {
        flash_error('You do not have an active household to delete.');
        redirect('households/');
    }

    $householdId = (int) $household['household_id'];

    // Only the Household Owner can delete it (checked on the server).
    require_household_owner($householdId);

    // The form must be deleting the household the user is currently working in.
    if (post_int('household_id') !== $householdId) {
        flash_error('The household to delete does not match your active household. Please try again.');
        redirect('households/');
    }

    $householdName = (string) $household['household_name'];

    try {
        // 1. Other members still belong to the household.
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM household_members
              WHERE household_id = :household_id AND user_id <> :user_id'
        );
        $stmt->execute([':household_id' => $householdId, ':user_id' => $userId]);
        $otherMembers = (int) $stmt->fetchColumn();

        // 2. Records that depend on the household (fixed table list, never user input).
        $dependents = [
            'products'      => 'product(s)',
            'budgets'       => 'budget(s)',
            'grocery_lists' => 'grocery list(s)',
            'purchases'     => 'purchase record(s)',
            'expenses'      => 'expense record(s)',
            'pantry_items'  => 'pantry item(s)',
        ];

        $blockers = [];
        if ($otherMembers > 0) {
            $blockers[] = $otherMembers . ' other member(s)';
        }
        foreach ($dependents as $table => $label) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE household_id = :household_id");
            $stmt->execute([':household_id' => $householdId]);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $blockers[] = $count . ' ' . $label;
            }
        }

        if (!empty($blockers)) {
            flash_error(
                '"' . $householdName . '" cannot be deleted because it still has '
                . implode(', ', $blockers) . '. '
                . 'To protect your records, a household can only be deleted when it is empty.'
            );
            redirect('households/');
        }

        // 3. Safe to delete: remove the owner's membership, then the household.
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "DELETE FROM household_members
              WHERE household_id = :household_id AND user_id = :user_id AND role = 'owner'"
        );
        $stmt->execute([':household_id' => $householdId, ':user_id' => $userId]);

        $stmt = $pdo->prepare(
            'DELETE FROM households WHERE household_id = :household_id AND owner_id = :user_id'
        );
        $stmt->execute([':household_id' => $householdId, ':user_id' => $userId]);

        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            flash_error('The household could not be deleted. It may already have been removed.');
            redirect('households/');
        }

        $pdo->commit();

        // The deleted household can no longer be the active one.
        unset($_SESSION['household_id']);

        flash_success('Household "' . $householdName . '" was deleted.');

    } catch (PDOException $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if (is_foreign_key_delete_error($ex)) {
            flash_error(
                '"' . $householdName . '" is still used by other records and cannot be deleted.'
            );
        } else {
            log_exception($ex, 'Delete household');
            flash_error('Unable to delete the household. Please try again.');
        }
    }

    redirect('households/');
}

/* ===================== INVALID ACTION ===================== */

// Reject unknown operations.
flash_error('Invalid household operation.');

redirect('households/');
