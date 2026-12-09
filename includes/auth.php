<?php
/**
 * SulAIt! - includes/auth.php
 *
 * RESPONSIBILITY: who is logged in, which household they act in, and
 * what they are allowed to touch.
 * Sections: 1 Session/login state, 2 Membership & roles,
 *           3 Active household, 4 Record ownership.
 *
 * Registration and login pages come in Phases 4-5; they will call
 * login_user() and logout_user() from here.
 */

// Log out after 2 hours without activity
const SESSION_TIMEOUT = 7200;

/* ================================================================
   1. SESSION AND LOGIN STATE
   ================================================================ */

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
}

function current_user_id(): ?int
{
    return is_logged_in() ? (int) $_SESSION['user_id'] : null;
}

/**
 * The logged-in user's row (never includes the password hash), or null.
 */
function current_user(): ?array
{
    static $user = false;            // false = "not loaded yet"

    if ($user !== false) {
        return $user;
    }

    $user   = null;
    $userId = current_user_id();
    if ($userId === null) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT user_id, full_name, email, created_at FROM users WHERE user_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();

    if ($row === false) {            // the account no longer exists
        logout_user();
        return null;
    }

    $user = $row;
    return $user;
}

/**
 * Mark a user as logged in (called by login.php after password_verify succeeds).
 */
function login_user(int $userId): void
{
    session_regenerate_id(true);     // new session ID blocks "session fixation"
    unset($_SESSION['csrf_token'], $_SESSION['household_id']);
    $_SESSION['user_id']       = $userId;
    $_SESSION['last_activity'] = time();
}

/**
 * Clear the session data and give the visitor a new session ID.
 */
function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/**
 * Stop the page unless the visitor is logged in.
 */
function require_login(): void
{
    if (!is_logged_in() || current_user() === null) {
        flash_set('warning', 'Please log in to continue.');
        redirect('login.php');
    }
}

/**
 * For login.php and register.php: logged-in users go to the dashboard instead.
 */
function require_guest(): void
{
    if (is_logged_in()) {
        redirect('dashboard.php');
    }
}

/**
 * Called by bootstrap.php on every request.
 */
function enforce_session_timeout(): void
{
    if (!is_logged_in()) {
        return;
    }

    $lastActivity = (int) ($_SESSION['last_activity'] ?? time());

    if (time() - $lastActivity > SESSION_TIMEOUT) {
        logout_user();
        flash_set('warning', 'You were logged out after a period of inactivity. Please log in again.');
        return;
    }

    $_SESSION['last_activity'] = time();
}

/* ================================================================
   2. HOUSEHOLD MEMBERSHIP AND ROLES
   The role belongs to the household: one person can be Owner of
   one household and Member of another.
   ================================================================ */

/**
 * The membership row (member_id, household_id, user_id, role), or null.
 */
function get_membership(int $householdId, ?int $userId = null): ?array
{
    $userId = $userId ?? current_user_id();
    if ($userId === null) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT member_id, household_id, user_id, role
           FROM household_members
          WHERE household_id = :household_id AND user_id = :user_id
          LIMIT 1'
    );
    $stmt->execute([':household_id' => $householdId, ':user_id' => $userId]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

function is_household_member(int $householdId, ?int $userId = null): bool
{
    return get_membership($householdId, $userId) !== null;
}

function get_household_role(int $householdId, ?int $userId = null): ?string
{
    $membership = get_membership($householdId, $userId);
    return $membership['role'] ?? null;
}

function is_household_owner(int $householdId, ?int $userId = null): bool
{
    return get_household_role($householdId, $userId) === 'owner';
}

/**
 * Stop with "403 Access Denied" unless the user belongs to the household.
 * Returns the membership row.
 */
function require_household_member(int $householdId): array
{
    $membership = get_membership($householdId);
    if ($membership === null) {
        abort(403, 'You are not a member of this household.');
    }
    return $membership;
}

/**
 * Stop with "403 Access Denied" unless the user is the Household Owner.
 */
function require_household_owner(int $householdId): array
{
    $membership = require_household_member($householdId);
    if ($membership['role'] !== 'owner') {
        abort(403, 'Only the Household Owner can do this.');
    }
    return $membership;
}

/**
 * All households the user belongs to, with the user's role in each.
 */
function get_user_households(?int $userId = null): array
{
    $userId = $userId ?? current_user_id();
    if ($userId === null) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT h.household_id, h.household_name, h.city, hm.role
           FROM household_members hm
           JOIN households h ON h.household_id = hm.household_id
          WHERE hm.user_id = :user_id
          ORDER BY h.household_name'
    );
    $stmt->execute([':user_id' => $userId]);
    return $stmt->fetchAll();
}

/* ================================================================
   3. ACTIVE HOUSEHOLD (the household the user is working in now)
   Stored in $_SESSION['household_id'] and re-checked on every request.
   ================================================================ */

/**
 * Switch the active household. Returns false if the user is not a member.
 */
function set_active_household(int $householdId): bool
{
    if (!is_household_member($householdId)) {
        return false;
    }
    $_SESSION['household_id'] = $householdId;
    return true;
}

/**
 * The active household as [household_id, household_name, city, role], or null.
 * If none is chosen, the household the user joined first is selected.
 */
function get_active_household(): ?array
{
    $userId = current_user_id();
    if ($userId === null) {
        return null;
    }

    $sql = 'SELECT h.household_id, h.household_name, h.city, hm.role
              FROM household_members hm
              JOIN households h ON h.household_id = hm.household_id
             WHERE hm.user_id = :user_id';

    $savedId = isset($_SESSION['household_id']) ? (int) $_SESSION['household_id'] : 0;

    if ($savedId > 0) {
        $stmt = db()->prepare($sql . ' AND hm.household_id = :household_id LIMIT 1');
        $stmt->execute([':user_id' => $userId, ':household_id' => $savedId]);
        $row = $stmt->fetch();
        if ($row !== false) {
            return $row;
        }
        unset($_SESSION['household_id']);        // no longer a member
    }

    $stmt = db()->prepare($sql . ' ORDER BY hm.joined_at ASC, hm.member_id ASC LIMIT 1');
    $stmt->execute([':user_id' => $userId]);
    $row = $stmt->fetch();

    if ($row !== false) {
        $_SESSION['household_id'] = (int) $row['household_id'];
        return $row;
    }

    return null;
}

function get_active_household_id(): ?int
{
    $household = get_active_household();
    return $household === null ? null : (int) $household['household_id'];
}

/**
 * For pages that need a household: send the user to create/join one if they have none.
 */
function require_active_household(): array
{
    $household = get_active_household();
    if ($household === null) {
        flash_set('info', 'Create or join a household first.');
        redirect('households/');
    }
    return $household;
}

/* ================================================================
   4. RECORD OWNERSHIP
   Rule: knowing a record's ID is NOT permission. Always check that
   the record belongs to the user's household before reading,
   changing, or deleting it.
   ================================================================ */

/**
 * Tables that have a household_id column, and their primary key column.
 * Table names are checked against this list (never taken from user input).
 */
function household_record_tables(): array
{
    return [
        'products'     => 'product_id',
        'budgets'      => 'budget_id',
        'grocery_lists' => 'list_id',
        'purchases'    => 'purchase_id',
        'expenses'     => 'expense_id',
        'pantry_items' => 'pantry_id',
    ];
}

/**
 * Does this record belong to the household?  e.g. record_in_household('products', 12, 3)
 */
function record_in_household(string $table, int $recordId, int $householdId): bool
{
    $tables = household_record_tables();
    if (!isset($tables[$table])) {
        throw new InvalidArgumentException('Table not allowed: ' . $table);
    }
    $idColumn = $tables[$table];

    // $table and $idColumn come from the fixed list above, so this is safe.
    $stmt = db()->prepare(
        "SELECT 1 FROM `$table` WHERE `$idColumn` = :id AND household_id = :household_id LIMIT 1"
    );
    $stmt->execute([':id' => $recordId, ':household_id' => $householdId]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Stop with "404 Not Found" if the record is not in the household.
 * (404, not 403, so we do not reveal that the record exists elsewhere.)
 */
function require_record_in_household(string $table, int $recordId, int $householdId): void
{
    if (!record_in_household($table, $recordId, $householdId)) {
        abort(404);
    }
}

/**
 * Does this list item belong to a list of the household?
 */
function list_item_in_household(int $listItemId, int $householdId): bool
{
    $stmt = db()->prepare(
        'SELECT 1
           FROM grocery_list_items i
           JOIN grocery_lists l ON l.list_id = i.list_id
          WHERE i.list_item_id = :item_id AND l.household_id = :household_id
          LIMIT 1'
    );
    $stmt->execute([':item_id' => $listItemId, ':household_id' => $householdId]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Actor 2 check: is this user the shopper assigned to this list?
 * (Used by the shopping pages and the transaction in later phases.)
 */
function is_assigned_shopper(int $listId, ?int $userId = null): bool
{
    $userId = $userId ?? current_user_id();
    if ($userId === null) {
        return false;
    }

    $stmt = db()->prepare(
        'SELECT 1 FROM grocery_lists
          WHERE list_id = :list_id AND assigned_shopper_id = :user_id
          LIMIT 1'
    );
    $stmt->execute([':list_id' => $listId, ':user_id' => $userId]);

    return $stmt->fetchColumn() !== false;
}