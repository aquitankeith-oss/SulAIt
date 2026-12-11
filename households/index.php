
<?php
/**
 * SulAIt! - households/index.php
 * Phase 6: Household Management
 *
 * RESPONSIBILITY:
 * - Create a household
 * - Join a household using an invitation code
 * - Display household information and members
 * - Allow the owner to edit household information
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Only logged-in users can access this page.
require_login();

/* ===================== LOAD HOUSEHOLDS ===================== */

$user = current_user();

$households = get_user_households();
$household  = get_active_household();

$householdId = $household !== null
    ? (int) $household['household_id']
    : null;

$isOwner = $household !== null && $household['role'] === 'owner';

$members = [];
$inviteCode = null;

$householdDetails = null;

/* ===================== LOAD ACTIVE HOUSEHOLD DETAILS ===================== */

if ($householdId !== null) {

    // Retrieve household information.
    $stmt = $pdo->prepare(
        'SELECT household_id, household_name, city, invite_code, created_at
           FROM households
          WHERE household_id = :household_id
          LIMIT 1'
    );

    $stmt->execute([
        ':household_id' => $householdId
    ]);

    $householdDetails = $stmt->fetch();

    // Retrieve all members and their roles.
    $stmt = $pdo->prepare(
        'SELECT
            hm.member_id,
            hm.user_id,
            hm.role,
            hm.joined_at,
            u.full_name,
            u.email
         FROM household_members hm
         INNER JOIN users u
            ON u.user_id = hm.user_id
         WHERE hm.household_id = :household_id
         ORDER BY
            CASE WHEN hm.role = "owner" THEN 0 ELSE 1 END,
            hm.joined_at ASC'
    );

    $stmt->execute([
        ':household_id' => $householdId
    ]);

    $members = $stmt->fetchAll();

    // Only the owner can see the invitation code.
    if ($isOwner && $householdDetails !== false) {
        $inviteCode = $householdDetails['invite_code'];
    }
}

/* ===================== PAGE DISPLAY ===================== */

$pageTitle = 'Household Management';
$activeNav = 'households';

require __DIR__ . '/../includes/header.php';
?>

<div class="management-page households-page">
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="page-title mb-1">Household Management</h1>
        <p class="text-muted mb-0">
            Manage your household, invite members, and organize your grocery activities.
        </p>
    </div>
</div>

<!-- =========================================================
     HOUSEHOLD ACTION BUTTONS AND POPUP FORMS
     ========================================================= -->

<div class="household-page-actions mb-4">
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createHouseholdModal">
        <span aria-hidden="true">+</span> Create Household
    </button>
    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#joinHouseholdModal">
        Join Household
    </button>
</div>

<!-- Create Household Popup -->
<div class="modal fade" id="createHouseholdModal" tabindex="-1" aria-labelledby="createHouseholdModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content household-modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title fs-5" id="createHouseholdModalLabel">Create a Household</h2>
                    <p class="text-muted small mb-0">Set up a household and become its owner.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="<?= e(url('households/process.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="household_name" class="form-label">Household Name</label>
                        <input type="text" class="form-control" id="household_name" name="household_name"
                               maxlength="100" placeholder="e.g. Aquitan Family" required>
                    </div>
                    <div class="mb-1">
                        <label for="city" class="form-label">City <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control" id="city" name="city"
                               maxlength="100" placeholder="e.g. Lapu-Lapu City">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Household</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Join Household Popup -->
<div class="modal fade" id="joinHouseholdModal" tabindex="-1" aria-labelledby="joinHouseholdModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content household-modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title fs-5" id="joinHouseholdModalLabel">Join a Household</h2>
                    <p class="text-muted small mb-0">Enter the invitation code shared by a household owner.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="<?= e(url('households/process.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="join">
                <div class="modal-body">
                    <label for="invite_code" class="form-label">Invitation Code</label>
                    <input type="text" class="form-control text-uppercase" id="invite_code" name="invite_code"
                           maxlength="20" placeholder="Enter invitation code" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Join Household</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =========================================================
     ACTIVE HOUSEHOLD
     ========================================================= -->

<?php if ($householdDetails !== null && $householdDetails !== false): ?>

    <div class="card household-overview-card shadow-sm mb-4">

        <div class="card-body p-4">

            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">

                <div>

                    <div class="text-muted small mb-1">
                        Your Active Household
                    </div>

                    <h2 class="h4 mb-2">
                        <?= e($householdDetails['household_name']) ?>

                        <?= status_badge((string) $household['role']) ?>
                    </h2>

                    <p class="text-muted mb-1">

                        <strong>City:</strong>

                        <?= e($householdDetails['city'] ?: 'Not specified') ?>

                    </p>

                    <p class="text-muted small mb-0">

                        <strong>Created:</strong>

                        <?= e(format_datetime($householdDetails['created_at'])) ?>

                    </p>

                </div>

                <div class="text-md-end">

                    <div class="text-muted small">
                        Total Members
                    </div>

                    <div class="display-6 fw-semibold">
                        <?= count($members) ?>
                    </div>

                </div>

            </div>

            <?php if ($isOwner && $inviteCode !== null): ?>

                <hr>

                <div class="bg-light rounded p-3">

                    <div class="small text-muted mb-1">
                        Household Invitation Code
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">

                        <code class="fs-4 fw-bold">
                            <?= e($inviteCode) ?>
                        </code>

                        <button
                            type="button"
                            class="btn btn-outline-secondary btn-sm"
                            onclick="navigator.clipboard.writeText(<?= e(json_encode($inviteCode)) ?>).then(() => { this.textContent = 'Copied!'; })"
                        >
                            Copy Code
                        </button>

                    </div>

                    <p class="small text-muted mb-0 mt-2">
                        Share this code with another registered SulAIt! user so they can join your household.
                    </p>

                </div>

            <?php endif; ?>

            <?php if ($isOwner): ?>
                <hr class="my-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 class="h5 mb-1">Household Settings</h3>
                        <p class="text-muted small mb-0">Update or manage this household.</p>
                    </div>
                    <button type="button" class="btn btn-outline-primary"
                            data-bs-toggle="modal" data-bs-target="#editHouseholdModal">
                        Edit Household
                    </button>
                </div>
            <?php endif; ?>

        </div>

    </div>

    <!-- Edit Household Popup (includes the owner-only delete action) -->
    <?php if ($isOwner): ?>
        <div class="modal fade" id="editHouseholdModal" tabindex="-1"
             aria-labelledby="editHouseholdModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content household-modal-content">
                    <div class="modal-header">
                        <div>
                            <h2 class="modal-title fs-5" id="editHouseholdModalLabel">Edit Household</h2>
                            <p class="text-muted small mb-0">Update your household information or manage the household.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form method="post" action="<?= e(url('households/process.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update">
                        <div class="modal-body">
                            <div class="mb-3">
                                <label for="edit_household_name" class="form-label">Household Name</label>
                                <input type="text" class="form-control" id="edit_household_name" name="household_name"
                                       maxlength="100" value="<?= e($householdDetails['household_name']) ?>" required>
                            </div>
                            <div>
                                <label for="edit_city" class="form-label">City</label>
                                <input type="text" class="form-control" id="edit_city" name="city"
                                       maxlength="100" value="<?= e($householdDetails['city']) ?>">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>

                    <div class="household-modal-danger-zone">
                        <h3 class="h6 text-danger mb-2">Delete Household</h3>
                        <p class="text-muted small mb-3">
                            This is permanent. Deletion is allowed only when you are the sole member and the household
                            has no products, budgets, grocery lists, purchases, expenses, or pantry records.
                        </p>
                        <form method="post" action="<?= e(url('households/process.php')) ?>"
                              onsubmit="return confirm('Permanently delete this empty household? This cannot be undone.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="household_id" value="<?= e((string) $householdId) ?>">
                            <button type="submit" class="btn btn-outline-danger">Delete Household</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- =====================================================
         HOUSEHOLD MEMBERS
         ===================================================== -->

    <div class="card shadow-sm mb-4">

        <div class="card-header bg-white py-3">

            <h3 class="h5 mb-0">Household Members</h3>

        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle mb-0 management-table household-table">

                <thead class="table-light">

                    <tr>
                        <th>Member</th>
                        <th>Email Address</th>
                        <th>Role</th>
                        <th>Date Joined</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (empty($members)): ?>

                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">
                                No household members found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($members as $member): ?>

                            <tr>

                                <td>

                                    <div class="fw-semibold">
                                        <?= e($member['full_name']) ?>

                                        <?php if ((int) $member['user_id'] === current_user_id()): ?>
                                            <span class="text-muted small">(You)</span>
                                        <?php endif; ?>
                                    </div>

                                </td>

                                <td>
                                    <?= e($member['email']) ?>
                                </td>

                                <td>
                                    <?= status_badge((string) $member['role']) ?>
                                </td>

                                <td>
                                    <?= e(format_datetime($member['joined_at'])) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

<?php else: ?>

    <!-- =====================================================
         NO ACTIVE HOUSEHOLD
         ===================================================== -->

    <div class="card shadow-sm">

        <div class="card-body text-center py-5">

            <h2 class="h5">You are not part of a household yet.</h2>

            <p class="text-muted mb-0">
                Create a new household or join an existing one using an invitation code.
            </p>

        </div>

    </div>

<?php endif; ?>

<!-- =========================================================
     OTHER HOUSEHOLDS
     ========================================================= -->

<?php if (count($households) > 1): ?>

    <div class="card shadow-sm mt-4">

        <div class="card-body p-4">

            <h3 class="h5 mb-3">My Other Households</h3>

            <div class="list-group">

                <?php foreach ($households as $other): ?>

                    <div class="list-group-item d-flex justify-content-between align-items-center">

                        <div>

                            <div class="fw-semibold">
                                <?= e($other['household_name']) ?>
                            </div>

                            <div class="small text-muted">
                                <?= e($other['city'] ?: 'No city specified') ?>
                            </div>

                        </div>

                        <div>
                            <?= status_badge((string) $other['role']) ?>

                            <?php if ((int) $other['household_id'] === $householdId): ?>

                                <span class="badge text-bg-primary">
                                    Active
                                </span>

                            <?php else: ?>

                                <form method="post"
                                      action="<?= e(url('dashboard.php')) ?>"
                                      class="d-inline">

                                    <?= csrf_field() ?>

                                    <input
                                        type="hidden"
                                        name="household_id"
                                        value="<?= e((string) $other['household_id']) ?>"
                                    >

                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                        Switch
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

    </div>

<?php endif; ?>

</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
