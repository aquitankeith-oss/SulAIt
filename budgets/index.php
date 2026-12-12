<?php
/**
 * SulAIt! - budgets/index.php
 * Household Budget Management UI refresh.
 *
 * Budget calculations, database structure, authorization, and POST handlers
 * remain in budgets/process.php.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

$household = require_active_household();
$householdId = (int) $household['household_id'];
$role = (string) $household['role'];
$isOwner = ($role === 'owner');

/* ===================== LOAD BUDGETS ===================== */

$budgets = [];

try {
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
            ) AS total_expenses,
            EXISTS (
                SELECT 1
                FROM expenses e
                WHERE e.budget_id = b.budget_id
                  AND e.household_id = b.household_id
            ) AS has_expenses,
            EXISTS (
                SELECT 1
                FROM grocery_lists gl
                WHERE gl.budget_id = b.budget_id
                  AND gl.household_id = b.household_id
            ) AS has_grocery_lists
         FROM budgets b
         WHERE b.household_id = :household_id
         ORDER BY
            CASE WHEN b.status = "active" THEN 0 ELSE 1 END,
            b.period_start DESC,
            b.created_at DESC'
    );

    $stmt->execute([':household_id' => $householdId]);
    $budgets = $stmt->fetchAll();
} catch (PDOException $ex) {
    log_exception($ex, 'load household budgets');
    flash_error('Budgets could not be loaded. Please try again.');
}

/* ===================== SUMMARY ===================== */

$totalBudgets = count($budgets);
$activeBudgets = 0;
$totalAllocated = 0.0;
$totalExpenses = 0.0;

foreach ($budgets as $budget) {
    $totalAllocated += (float) $budget['amount'];
    $totalExpenses += (float) $budget['total_expenses'];

    if ($budget['status'] === 'active') {
        $activeBudgets++;
    }
}

$totalRemaining = $totalAllocated - $totalExpenses;

/* ===================== SEARCH AND FILTER ===================== */

$search = get_string('search');
$statusFilter = get_string('status');

if (!in_array($statusFilter, ['', 'active', 'closed'], true)) {
    $statusFilter = '';
}

$filteredBudgets = array_values(array_filter(
    $budgets,
    static function ($budget) use ($search, $statusFilter) {
        $matchesSearch = $search === ''
            || stripos((string) $budget['budget_name'], $search) !== false;

        $matchesStatus = $statusFilter === ''
            || $budget['status'] === $statusFilter;

        return $matchesSearch && $matchesStatus;
    }
));

$pageTitle = 'Budgets';
$activeNav = 'budgets';

require __DIR__ . '/../includes/header.php';
?>

<div class="management-page budgets-page">

    <!-- Page hero -->
    <section class="products-hero budgets-hero mb-4">
        <div class="products-hero-copy">
            <span class="products-eyebrow">HOUSEHOLD FINANCIAL OVERVIEW</span>
            <h1 class="page-title mb-2">Household Budgets</h1>
            <p class="mb-0">
                Plan your household spending, monitor expenses, and see how much
                budget remains available.
            </p>
        </div>

        <div class="products-hero-action">
            <?= status_badge($role) ?>
            <?php if ($isOwner): ?>
                <button type="button" class="btn btn-light products-add-button"
                        data-bs-toggle="modal" data-bs-target="#addBudgetModal">
                    <span aria-hidden="true">+</span> Create a Budget
                </button>
            <?php endif; ?>
        </div>
    </section>

    <?php if (!$isOwner): ?>
        <div class="alert alert-info mb-4">
            You can view and monitor your household budgets. Only the Household
            Owner can create, update, or delete budgets.
        </div>
    <?php endif; ?>

    <!-- Household summary -->
    <section class="budgets-summary-grid mb-4" aria-label="Household budget summary">
        <article class="products-summary-card">
            <span class="products-summary-label">Total Budgets</span>
            <strong><?= $totalBudgets ?></strong>
            <small><?= $activeBudgets ?> active budget<?= $activeBudgets === 1 ? '' : 's' ?></small>
        </article>

        <article class="products-summary-card">
            <span class="products-summary-label">Total Allocated</span>
            <strong><?= e(format_money($totalAllocated)) ?></strong>
            <small>Combined budget limits</small>
        </article>

        <article class="products-summary-card">
            <span class="products-summary-label">Recorded Expenses</span>
            <strong><?= e(format_money($totalExpenses)) ?></strong>
            <small>Expenses assigned to budgets</small>
        </article>

        <article class="products-summary-card">
            <span class="products-summary-label">Remaining Budget</span>
            <strong class="<?= $totalRemaining < 0 ? 'budgets-negative' : '' ?>">
                <?= e(format_money($totalRemaining)) ?>
            </strong>
            <small>Allocated amount less recorded expenses</small>
        </article>
    </section>

    <!-- Search and status filter -->
    <section class="products-toolbar mb-4">
        <form method="get" action="<?= e(url('budgets/')) ?>" class="budgets-filter-form">
            <div class="budgets-search-field">
                <label for="budget_search" class="form-label">Find a budget</label>
                <input type="search" class="form-control" id="budget_search" name="search"
                       value="<?= e($search) ?>"
                       placeholder="Search by budget name...">
            </div>

            <div class="budgets-status-field">
                <label for="budget_status" class="form-label">Budget status</label>
                <select class="form-select" id="budget_status" name="status">
                    <option value="">All statuses</option>
                    <option value="active" <?= selected_attr($statusFilter, 'active') ?>>Active</option>
                    <option value="closed" <?= selected_attr($statusFilter, 'closed') ?>>Closed</option>
                </select>
            </div>

            <div class="products-filter-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="<?= e(url('budgets/')) ?>" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>

        <?php if ($search !== '' || $statusFilter !== ''): ?>
            <div class="products-filter-note">
                Showing filtered results
                <?php if ($search !== ''): ?>for <strong><?= e($search) ?></strong><?php endif; ?>
                <?php if ($statusFilter !== ''): ?>with <strong><?= e(ucfirst($statusFilter)) ?></strong> status<?php endif; ?>.
            </div>
        <?php endif; ?>
    </section>

    <!-- Budget table -->
    <section class="budgets-list-section">
        <div class="products-catalog-heading mb-3">
            <div>
                <h2 class="h4 mb-1">Your Household Budgets</h2>
                <p class="text-muted small mb-0">
                    Review each spending limit, recorded expenses, and remaining balance.
                </p>
            </div>
            <span class="products-result-count">
                <?= count($filteredBudgets) ?>
                budget<?= count($filteredBudgets) === 1 ? '' : 's' ?>
            </span>
        </div>

        <?php if (empty($filteredBudgets)): ?>
            <div class="products-empty-state">
                <div class="products-empty-icon" aria-hidden="true">₱</div>
                <h3 class="h5 mb-2">
                    <?= $totalBudgets === 0 ? 'No budgets created yet' : 'No matching budgets' ?>
                </h3>
                <p class="text-muted mb-3">
                    <?php if ($totalBudgets === 0): ?>
                        <?php if ($isOwner): ?>
                            Create your first household budget to start organizing your spending.
                        <?php else: ?>
                            Your Household Owner has not created a budget yet.
                        <?php endif; ?>
                    <?php else: ?>
                        Try another search term or choose a different status.
                    <?php endif; ?>
                </p>

                <?php if ($isOwner && $totalBudgets === 0): ?>
                    <button type="button" class="btn btn-primary"
                            data-bs-toggle="modal" data-bs-target="#addBudgetModal">
                        Create your first budget
                    </button>
                <?php elseif ($search !== '' || $statusFilter !== ''): ?>
                    <a href="<?= e(url('budgets/')) ?>" class="btn btn-outline-primary">Clear filters</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="budgets-table-card">
                <div class="table-responsive">
                    <table class="table table-hover align-middle management-table budgets-table mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Budget</th>
                                <th scope="col">Period</th>
                                <th scope="col">Coverage</th>
                                <th scope="col">Budget Limit</th>
                                <th scope="col">Expenses</th>
                                <th scope="col">Remaining</th>
                                <th scope="col">Status</th>
                                <?php if ($isOwner): ?>
                                    <th scope="col" class="text-end">Actions</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($filteredBudgets as $budget): ?>
                                <?php
                                $budgetId = (int) $budget['budget_id'];
                                $budgetAmount = (float) $budget['amount'];
                                $expenseAmount = (float) $budget['total_expenses'];
                                $remaining = $budgetAmount - $expenseAmount;
                                $hasExpenses = (bool) $budget['has_expenses'];
                                $hasGroceryLists = (bool) $budget['has_grocery_lists'];
                                $canDelete = !$hasExpenses && !$hasGroceryLists;
                                $progress = $budgetAmount > 0 ? ($expenseAmount / $budgetAmount) * 100 : 0;
                                $progressWidth = min(100, max(0, $progress));
                                ?>
                                <tr>
                                    <td data-label="Budget">
                                        <div class="budgets-name-cell">
                                            <strong><?= e($budget['budget_name']) ?></strong>
                                            <small><?= $hasExpenses ? 'Has recorded expenses' : 'No expenses recorded' ?></small>
                                        </div>
                                    </td>
                                    <td data-label="Period">
                                        <span class="budgets-period"><?= e(ucfirst($budget['period_type'])) ?></span>
                                    </td>
                                    <td data-label="Coverage">
                                        <div class="budgets-coverage">
                                            <span><?= e(format_date($budget['period_start'])) ?></span>
                                            <span class="text-muted">to</span>
                                            <span><?= e(format_date($budget['period_end'])) ?></span>
                                        </div>
                                    </td>
                                    <td data-label="Budget Limit">
                                        <strong class="budgets-money"><?= e(format_money($budgetAmount)) ?></strong>
                                    </td>
                                    <td data-label="Expenses">
                                        <div class="budgets-expense-cell">
                                            <strong><?= e(format_money($expenseAmount)) ?></strong>
                                            <div class="budgets-progress-track" role="progressbar"
                                                 aria-label="Budget spending progress"
                                                 aria-valuenow="<?= e((string) min(100, (int) round($progress))) ?>"
                                                 aria-valuemin="0" aria-valuemax="100">
                                                <span style="width: <?= e((string) $progressWidth) ?>%"></span>
                                            </div>
                                            <small><?= e(number_format($progress, 1)) ?>% used</small>
                                        </div>
                                    </td>
                                    <td data-label="Remaining">
                                        <div class="budgets-remaining-cell">
                                            <strong class="<?= $remaining < 0 ? 'budgets-negative' : 'budgets-positive' ?>">
                                                <?= e(format_money($remaining)) ?>
                                            </strong>
                                            <small><?= $remaining < 0 ? 'Over budget' : 'Available balance' ?></small>
                                        </div>
                                    </td>
                                    <td data-label="Status"><?= status_badge($budget['status']) ?></td>

                                    <?php if ($isOwner): ?>
                                        <td data-label="Actions" class="budgets-actions-cell">
                                            <div class="budgets-actions">
                                                <?php if (!$hasExpenses): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#editBudgetModal<?= $budgetId ?>">
                                                        Edit
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#budgetInfoModal<?= $budgetId ?>">
                                                        View
                                                    </button>
                                                <?php endif; ?>

                                                <?php if ($canDelete): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#deleteBudgetModal<?= $budgetId ?>">
                                                        Delete
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#budgetInfoModal<?= $budgetId ?>">
                                                        Protected
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="budgets-table-help">
                    <span aria-hidden="true">ⓘ</span>
                    Scroll horizontally to see all columns on smaller screens.
                    Budgets linked to expenses or grocery lists are protected from deletion.
                </div>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($isOwner): ?>
        <!-- Create budget modal -->
        <div class="modal fade" id="addBudgetModal" tabindex="-1"
             aria-labelledby="addBudgetModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content product-modal-content">
                    <div class="modal-header">
                        <div>
                            <h2 class="modal-title fs-5" id="addBudgetModalLabel">Create a Household Budget</h2>
                            <p class="text-muted small mb-0">Set a spending limit and coverage period.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <form method="post" action="<?= e(url('budgets/process.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="create">

                        <div class="modal-body">
                            <div class="mb-3">
                                <label for="budget_name" class="form-label">Budget Name</label>
                                <input type="text" class="form-control" id="budget_name" name="budget_name"
                                       maxlength="100" value="<?= e(old('budget_name')) ?>"
                                       placeholder="e.g. Weekly Grocery Budget" required>
                            </div>

                            <div class="mb-3">
                                <label for="period_type" class="form-label">Period Type</label>
                                <select class="form-select" id="period_type" name="period_type" required>
                                    <option value="">Choose a period</option>
                                    <option value="weekly" <?= selected_attr(old('period_type', 'weekly'), 'weekly') ?>>Weekly</option>
                                    <option value="monthly" <?= selected_attr(old('period_type', 'weekly'), 'monthly') ?>>Monthly</option>
                                    <option value="custom" <?= selected_attr(old('period_type', 'weekly'), 'custom') ?>>Custom</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="amount" class="form-label">Budget Amount (₱)</label>
                                <input type="number" class="form-control" id="amount" name="amount"
                                       min="0.01" max="99999999.99" step="0.01"
                                       value="<?= e(old('amount')) ?>" placeholder="e.g. 5000.00" required>
                            </div>

                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <label for="period_start" class="form-label">Period Start</label>
                                    <input type="date" class="form-control" id="period_start" name="period_start"
                                           value="<?= e(old('period_start')) ?>" required>
                                </div>
                                <div class="col-sm-6">
                                    <label for="period_end" class="form-label">Period End</label>
                                    <input type="date" class="form-control" id="period_end" name="period_end"
                                           value="<?= e(old('period_end')) ?>" required>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label for="status" class="form-label">Budget Status</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="active" <?= selected_attr(old('status', 'active'), 'active') ?>>Active</option>
                                    <option value="closed" <?= selected_attr(old('status', 'active'), 'closed') ?>>Closed</option>
                                </select>
                            </div>

                            <p class="small text-muted mt-3 mb-0">
                                Remaining budget is automatically calculated from recorded expenses.
                            </p>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Create Budget</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php foreach ($filteredBudgets as $budget): ?>
            <?php
            $budgetId = (int) $budget['budget_id'];
            $hasExpenses = (bool) $budget['has_expenses'];
            $hasGroceryLists = (bool) $budget['has_grocery_lists'];
            $canDelete = !$hasExpenses && !$hasGroceryLists;
            ?>

            <?php if (!$hasExpenses): ?>
                <!-- Edit budget modal -->
                <div class="modal fade" id="editBudgetModal<?= $budgetId ?>" tabindex="-1"
                     aria-labelledby="editBudgetModalLabel<?= $budgetId ?>" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content product-modal-content">
                            <div class="modal-header">
                                <div>
                                    <h2 class="modal-title fs-5" id="editBudgetModalLabel<?= $budgetId ?>">Edit Budget</h2>
                                    <p class="text-muted small mb-0">Update <?= e($budget['budget_name']) ?>.</p>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>

                            <form method="post" action="<?= e(url('budgets/process.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="budget_id" value="<?= $budgetId ?>">

                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label for="edit_budget_name_<?= $budgetId ?>" class="form-label">Budget Name</label>
                                        <input type="text" class="form-control" id="edit_budget_name_<?= $budgetId ?>"
                                               name="budget_name" maxlength="100"
                                               value="<?= e($budget['budget_name']) ?>" required>
                                    </div>

                                    <div class="mb-3">
                                        <label for="edit_period_type_<?= $budgetId ?>" class="form-label">Period Type</label>
                                        <select class="form-select" id="edit_period_type_<?= $budgetId ?>" name="period_type" required>
                                            <option value="weekly" <?= selected_attr($budget['period_type'], 'weekly') ?>>Weekly</option>
                                            <option value="monthly" <?= selected_attr($budget['period_type'], 'monthly') ?>>Monthly</option>
                                            <option value="custom" <?= selected_attr($budget['period_type'], 'custom') ?>>Custom</option>
                                        </select>
                                    </div>

                                    <div class="mb-3">
                                        <label for="edit_amount_<?= $budgetId ?>" class="form-label">Budget Amount (₱)</label>
                                        <input type="number" class="form-control" id="edit_amount_<?= $budgetId ?>"
                                               name="amount" min="0.01" max="99999999.99" step="0.01"
                                               value="<?= e($budget['amount']) ?>" required>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-sm-6">
                                            <label for="edit_start_<?= $budgetId ?>" class="form-label">Period Start</label>
                                            <input type="date" class="form-control" id="edit_start_<?= $budgetId ?>"
                                                   name="period_start" value="<?= e($budget['period_start']) ?>" required>
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="edit_end_<?= $budgetId ?>" class="form-label">Period End</label>
                                            <input type="date" class="form-control" id="edit_end_<?= $budgetId ?>"
                                                   name="period_end" value="<?= e($budget['period_end']) ?>" required>
                                        </div>
                                    </div>

                                    <div class="mt-3">
                                        <label for="edit_status_<?= $budgetId ?>" class="form-label">Budget Status</label>
                                        <select class="form-select" id="edit_status_<?= $budgetId ?>" name="status" required>
                                            <option value="active" <?= selected_attr($budget['status'], 'active') ?>>Active</option>
                                            <option value="closed" <?= selected_attr($budget['status'], 'closed') ?>>Closed</option>
                                        </select>
                                    </div>

                                    <?php if ($hasGroceryLists): ?>
                                        <div class="alert alert-info small mt-3 mb-0">
                                            This budget is linked to one or more grocery lists. You may still edit it,
                                            but it cannot be deleted until those list references are removed.
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">Save Changes</button>
                                </div>
                            </form>

                            <div class="product-modal-danger-zone">
                                <div>
                                    <h3 class="h6 text-danger mb-1">Delete this budget</h3>
                                    <p class="text-muted small mb-0">
                                        Deleting permanently removes this budget. This cannot be undone.
                                    </p>
                                </div>
                                <?php if ($canDelete): ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm"
                                            data-bs-toggle="modal"
                                            data-bs-target="#deleteBudgetModal<?= $budgetId ?>"
                                            data-bs-dismiss="modal">
                                        Delete
                                    </button>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Deletion protected</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($canDelete): ?>
                <!-- Explicit delete confirmation modal -->
                <div class="modal fade" id="deleteBudgetModal<?= $budgetId ?>" tabindex="-1"
                     aria-labelledby="deleteBudgetModalLabel<?= $budgetId ?>" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-sm">
                        <div class="modal-content product-modal-content">
                            <div class="modal-header">
                                <h2 class="modal-title fs-5 text-danger" id="deleteBudgetModalLabel<?= $budgetId ?>">
                                    Delete Budget?
                                </h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="mb-2">
                                    You are about to permanently delete
                                    <strong><?= e($budget['budget_name']) ?></strong>.
                                </p>
                                <p class="small text-muted mb-0">
                                    This action cannot be undone. Make sure this is the budget you intend to remove.
                                </p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep Budget</button>
                                <form method="post" action="<?= e(url('budgets/process.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="budget_id" value="<?= $budgetId ?>">
                                    <button type="submit" class="btn btn-danger">Yes, Delete</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php elseif ($hasExpenses || $hasGroceryLists): ?>
                <!-- Explain why deletion is unavailable -->
                <div class="modal fade" id="budgetInfoModal<?= $budgetId ?>" tabindex="-1"
                     aria-labelledby="budgetInfoModalLabel<?= $budgetId ?>" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content product-modal-content">
                            <div class="modal-header">
                                <h2 class="modal-title fs-5" id="budgetInfoModalLabel<?= $budgetId ?>">
                                    Budget Protected
                                </h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p>
                                    <strong><?= e($budget['budget_name']) ?></strong> cannot be deleted right now.
                                </p>
                                <ul class="small mb-3">
                                    <?php if ($hasExpenses): ?>
                                        <li>This budget has recorded expenses. The system protects financial history.</li>
                                    <?php endif; ?>
                                    <?php if ($hasGroceryLists): ?>
                                        <li>One or more grocery lists still reference this budget.</li>
                                    <?php endif; ?>
                                </ul>
                                <div class="alert alert-info small mb-0">
                                    You can keep this budget for record-keeping. Deletion becomes available only
                                    after all linked records that prevent deletion have been removed.
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Got it</button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if (old('budget_name') !== ''): ?>
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    const modalElement = document.getElementById('addBudgetModal');
                    if (modalElement && window.bootstrap) {
                        bootstrap.Modal.getOrCreateInstance(modalElement).show();
                    }
                });
            </script>
        <?php endif; ?>
    <?php endif; ?>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
