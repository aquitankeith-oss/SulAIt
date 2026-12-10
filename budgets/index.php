
<?php
/**
 * SulAIt! - budgets/index.php
 * Phase 8: Household Budget Management
 *
 * Household Owners can create and view budgets.
 * Household Members can view budgets.
 *
 * Remaining budget is calculated from expenses and is never stored.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

/* ===================== ACTIVE HOUSEHOLD ===================== */

$household = require_active_household();

$householdId = (int) $household['household_id'];
$role        = (string) $household['role'];
$isOwner     = ($role === 'owner');

/* ===================== LOAD BUDGETS ===================== */

$budgets = [];

try {
    /*
     * Calculate total expenses for each budget using a correlated
     * SQL aggregate. The household condition ensures that expenses
     * are associated with the correct household.
     */
    $stmt = $pdo->prepare(
        'SELECT
            b.budget_id,
            b.budget_name,
            b.period_type,
            b.amount,
            b.period_start,
            b.period_end,
            b.status,
            b.created_at,
            COALESCE(
                (
                    SELECT SUM(e.amount)
                    FROM expenses e
                    WHERE e.budget_id = b.budget_id
                      AND e.household_id = b.household_id
                ),
                0
            ) AS total_expenses
         FROM budgets b
         WHERE b.household_id = :household_id
         ORDER BY
            CASE WHEN b.status = "active" THEN 0 ELSE 1 END,
            b.period_start DESC,
            b.created_at DESC'
    );

    $stmt->execute([
        ':household_id' => $householdId
    ]);

    $budgets = $stmt->fetchAll();

} catch (PDOException $ex) {
    log_exception($ex, 'load household budgets');
    flash_error('Budgets could not be loaded. Please try again.');
}

/* ===================== PAGE DISPLAY ===================== */

$pageTitle = 'Budgets';
$activeNav = 'budgets';

require __DIR__ . '/../includes/header.php';
?>

<div class="management-page budgets-page">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Household Budgets</h1>
        <p class="text-muted mb-0">
            Monitor your household budget and track expenses.
        </p>
    </div>

    <div>
        <?= status_badge($role) ?>
    </div>
</div>


<?php if ($isOwner): ?>

    <!-- ===================== CREATE BUDGET ===================== -->

    <div class="card mb-4">
        <div class="card-body p-4">

            <h2 class="h5 mb-2">Create a Budget</h2>

            <p class="text-muted small">
                Set a spending limit for your household and choose
                the period covered by the budget.
            </p>

            <form method="post" action="<?= e(url('budgets/process.php')) ?>">

                <?= csrf_field() ?>

                <input type="hidden" name="action" value="create">

                <div class="row g-3">

                    <!-- Budget Name -->
                    <div class="col-md-6">
                        <label for="budget_name" class="form-label">
                            Budget Name
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="budget_name"
                            name="budget_name"
                            maxlength="100"
                            value="<?= e(old('budget_name')) ?>"
                            placeholder="Example: Weekly Grocery Budget"
                            required
                        >
                    </div>

                    <!-- Period Type -->
                    <div class="col-md-6">
                        <label for="period_type" class="form-label">
                            Period Type
                        </label>

                        <select
                            class="form-select"
                            id="period_type"
                            name="period_type"
                            required
                        >
                            <option value="">Select a period</option>

                            <option value="weekly"
                                <?= selected_attr(old('period_type', 'weekly'), 'weekly') ?>>
                                Weekly
                            </option>

                            <option value="monthly"
                                <?= selected_attr(old('period_type', 'weekly'), 'monthly') ?>>
                                Monthly
                            </option>

                            <option value="custom"
                                <?= selected_attr(old('period_type', 'weekly'), 'custom') ?>>
                                Custom
                            </option>
                        </select>
                    </div>

                    <!-- Budget Amount -->
                    <div class="col-md-6">
                        <label for="amount" class="form-label">
                            Budget Amount (₱)
                        </label>

                        <input
                            type="number"
                            class="form-control"
                            id="amount"
                            name="amount"
                            min="0.01"
                            max="99999999.99"
                            step="0.01"
                            value="<?= e(old('amount')) ?>"
                            placeholder="Example: 5000.00"
                            required
                        >
                    </div>

                    <!-- Budget Status -->
                    <div class="col-md-6">
                        <label for="status" class="form-label">
                            Budget Status
                        </label>

                        <select
                            class="form-select"
                            id="status"
                            name="status"
                            required
                        >
                            <option value="active"
                                <?= selected_attr(old('status', 'active'), 'active') ?>>
                                Active
                            </option>

                            <option value="closed"
                                <?= selected_attr(old('status', 'active'), 'closed') ?>>
                                Closed
                            </option>
                        </select>
                    </div>

                    <!-- Period Start -->
                    <div class="col-md-6">
                        <label for="period_start" class="form-label">
                            Period Start
                        </label>

                        <input
                            type="date"
                            class="form-control"
                            id="period_start"
                            name="period_start"
                            value="<?= e(old('period_start')) ?>"
                            required
                        >
                    </div>

                    <!-- Period End -->
                    <div class="col-md-6">
                        <label for="period_end" class="form-label">
                            Period End
                        </label>

                        <input
                            type="date"
                            class="form-control"
                            id="period_end"
                            name="period_end"
                            value="<?= e(old('period_end')) ?>"
                            required
                        >
                    </div>

                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                        Create Budget
                    </button>
                </div>

            </form>

        </div>
    </div>

<?php else: ?>

    <div class="alert alert-info mb-4">
        You are viewing your household's budgets.
        Only the Household Owner can create budgets.
    </div>

<?php endif; ?>


<!-- ===================== BUDGET DISPLAY ===================== -->

<div class="card">
    <div class="card-body p-4">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h5 mb-0">Budget Overview</h2>

            <span class="text-muted small">
                <?= count($budgets) ?>
                budget<?= count($budgets) === 1 ? '' : 's' ?>
            </span>
        </div>

        <?php if (empty($budgets)): ?>

            <div class="text-center py-5">
                <h3 class="h6">No budgets available</h3>

                <p class="text-muted mb-0">
                    <?php if ($isOwner): ?>
                        Create your first household budget using the form above.
                    <?php else: ?>
                        Your Household Owner has not created a budget yet.
                    <?php endif; ?>
                </p>
            </div>

        <?php else: ?>

            <div class="table-responsive">
                <table class="table table-hover align-middle management-table budget-table">

                    <thead>
                        <tr>
                            <th>Budget Name</th>
                            <th>Period</th>
                            <th>Coverage</th>
                            <th>Budget Amount</th>
                            <th>Total Expenses</th>
                            <th>Remaining Budget</th>
                            <th>Status</th>
                            <?php if ($isOwner): ?><th>Actions</th><?php endif; ?>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($budgets as $budget): ?>

                            <?php
                            $budgetAmount = (float) $budget['amount'];
                            $totalExpenses = (float) $budget['total_expenses'];

                            // Calculated at page load; never stored in the database.
                            $remainingBudget = $budgetAmount - $totalExpenses;
                            $spentPercentage = $budgetAmount > 0
                                ? round(($totalExpenses / $budgetAmount) * 100)
                                : 0;
                            $progressWidth = min(100, max(0, $spentPercentage));
                            $progressTone = $spentPercentage >= 100
                                ? 'danger'
                                : ($spentPercentage >= 80 ? 'warning' : 'success');
                            ?>

                            <tr>

                                <td class="fw-semibold">
                                    <?= e($budget['budget_name']) ?>
                                </td>

                                <td>
                                    <?= e(ucfirst($budget['period_type'])) ?>
                                </td>

                                <td>
                                    <div class="small">
                                        <?= e(format_date($budget['period_start'])) ?>
                                        <span class="text-muted">to</span>
                                        <?= e(format_date($budget['period_end'])) ?>
                                    </div>
                                </td>

                                <td class="text-nowrap">
                                    <?= e(format_money($budgetAmount)) ?>
                                </td>

                                <td class="budget-spent-cell">
                                    <div class="text-nowrap fw-semibold"><?= e(format_money($totalExpenses)) ?></div>
                                    <div class="budget-progress-meta">
                                        <span><?= e((string) $spentPercentage) ?>% used</span>
                                        <?php if ($spentPercentage >= 80): ?>
                                            <span class="budget-progress-alert">
                                                <?= $spentPercentage >= 100 ? 'Limit reached' : 'Near limit' ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div
                                        class="budget-progress-track"
                                        role="progressbar"
                                        aria-label="<?= e($budget['budget_name']) ?> spending progress"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        aria-valuenow="<?= e((string) $progressWidth) ?>"
                                    >
                                        <span class="budget-progress-fill budget-progress-<?= e($progressTone) ?>" style="width: <?= e((string) $progressWidth) ?>%"></span>
                                    </div>
                                </td>

                                <td class="text-nowrap">
                                    <span class="<?= $remainingBudget < 0
                                        ? 'text-danger fw-semibold'
                                        : 'fw-semibold' ?>">
                                        <?= e(format_money($remainingBudget)) ?>
                                    </span>

                                    <?php if ($remainingBudget < 0): ?>
                                        <div class="small text-danger">
                                            Over budget
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= status_badge($budget['status']) ?>
                                </td>
                                <?php if ($isOwner): ?>
                                <td>
                                    <details>
                                        <summary class="btn btn-sm btn-outline-primary">Edit</summary>
                                        <form method="post" action="<?= e(url('budgets/process.php')) ?>" class="border rounded p-3 mt-2 bg-light" style="min-width:280px">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="budget_id" value="<?= e($budget['budget_id']) ?>">
                                            <label class="form-label">Budget Name</label>
                                            <input class="form-control mb-2" name="budget_name" maxlength="100" value="<?= e($budget['budget_name']) ?>" required>
                                            <label class="form-label">Period</label>
                                            <select class="form-select mb-2" name="period_type" required>
                                                <?php foreach (['weekly'=>'Weekly','monthly'=>'Monthly','custom'=>'Custom'] as $v=>$label): ?>
                                                    <option value="<?= e($v) ?>" <?= selected_attr($budget['period_type'],$v) ?>><?= e($label) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <label class="form-label">Amount (₱)</label>
                                            <input class="form-control mb-2" type="number" name="amount" min="0.01" max="99999999.99" step="0.01" value="<?= e($budget['amount']) ?>" required>
                                            <label class="form-label">Start Date</label>
                                            <input class="form-control mb-2" type="date" name="period_start" value="<?= e($budget['period_start']) ?>" required>
                                            <label class="form-label">End Date</label>
                                            <input class="form-control mb-2" type="date" name="period_end" value="<?= e($budget['period_end']) ?>" required>
                                            <label class="form-label">Status</label>
                                            <select class="form-select mb-2" name="status" required>
                                                <option value="active" <?= selected_attr($budget['status'],'active') ?>>Active</option>
                                                <option value="closed" <?= selected_attr($budget['status'],'closed') ?>>Closed</option>
                                            </select>
                                            <button class="btn btn-primary btn-sm" type="submit">Save Changes</button>
                                        </form>
                                    </details>
                                    <form method="post" action="<?= e(url('budgets/process.php')) ?>" class="mt-2"
                                          onsubmit="return confirm('Delete this budget? Budgets with expenses or grocery lists cannot be deleted.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="budget_id" value="<?= e($budget['budget_id']) ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete Budget</button>
                                    </form>
                                </td>
                                <?php endif; ?>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>
            </div>

        <?php endif; ?>

    </div>
</div>

</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
