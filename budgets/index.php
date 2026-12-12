<?php
/**
 * SulAIt! - budgets/index.php
 * Household budget overview and management.
 *
 * Remaining budget is calculated from recorded expenses; it is never stored.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

$household = require_active_household();
$householdId = (int) $household['household_id'];
$role = (string) $household['role'];
$isOwner = ($role === 'owner');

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
            COALESCE((
                SELECT SUM(e.amount)
                FROM expenses e
                WHERE e.budget_id = b.budget_id
                  AND e.household_id = b.household_id
            ), 0) AS total_expenses,
            (
                SELECT COUNT(*)
                FROM expenses e
                WHERE e.budget_id = b.budget_id
                  AND e.household_id = b.household_id
            ) AS expense_count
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

$activeBudgets = 0;
$totalAllocated = 0.0;
$totalSpent = 0.0;
$totalRemaining = 0.0;

foreach ($budgets as $budget) {
    if ($budget['status'] === 'active') {
        $activeBudgets++;
        $amount = (float) $budget['amount'];
        $spent = (float) $budget['total_expenses'];
        $totalAllocated += $amount;
        $totalSpent += $spent;
        $totalRemaining += ($amount - $spent);
    }
}

$overallPercent = $totalAllocated > 0
    ? min(100, max(0, ($totalSpent / $totalAllocated) * 100))
    : 0;
$showCreateForm = old('budget_name') !== '';

$pageTitle = 'Budgets';
$activeNav = 'budgets';
require __DIR__ . '/../includes/header.php';
?>

<div class="budgets-page">
    <section class="budgets-hero mb-4">
        <div class="budgets-hero-copy">
            <span class="budgets-eyebrow">HOUSEHOLD FINANCES</span>
            <h1 class="page-title mb-2">Budget overview</h1>
            <p class="mb-0">See where your household budget stands, understand what is left to spend, and keep every grocery trip on track.</p>
        </div>
        <div class="budgets-hero-side">
            <?= status_badge($role) ?>
            <?php if ($isOwner): ?>
                <button class="btn budgets-create-button" type="button"
                        data-bs-toggle="modal" data-bs-target="#createBudgetModal">
                    <span aria-hidden="true">＋</span> Create budget
                </button>
            <?php endif; ?>
        </div>
    </section>

    <?php if (!$isOwner): ?>
        <div class="budgets-member-note mb-4">
            <span class="budgets-note-icon" aria-hidden="true">i</span>
            <p class="mb-0"><strong>Viewing household budgets.</strong> Your Household Owner manages budget creation and changes. You can still track the available limits here.</p>
        </div>
    <?php endif; ?>


    <section class="budgets-summary-grid mb-4" aria-label="Active budget summary">
        <article class="budgets-summary-card">
            <span class="budgets-summary-label">Active budgets</span>
            <strong><?= number_format($activeBudgets) ?></strong>
            <small><?= $activeBudgets === 1 ? 'budget currently running' : 'budgets currently running' ?></small>
        </article>
        <article class="budgets-summary-card">
            <span class="budgets-summary-label">Total budget</span>
            <strong><?= e(format_money($totalAllocated)) ?></strong>
            <small>Combined limits of active budgets</small>
        </article>
        <article class="budgets-summary-card">
            <span class="budgets-summary-label">Total spent</span>
            <strong><?= e(format_money($totalSpent)) ?></strong>
            <small>Recorded expenses in active budgets</small>
        </article>
        <article class="budgets-summary-card<?= $totalRemaining < 0 ? ' is-over-budget' : '' ?>">
            <span class="budgets-summary-label"><?= $totalRemaining < 0 ? 'Over budget' : 'Budget remaining' ?></span>
            <strong><?= e(format_money(abs($totalRemaining))) ?></strong>
            <small><?= $totalRemaining < 0 ? 'Combined spending is above the active limits' : 'Available across active budgets' ?></small>
        </article>
    </section>

    <?php if ($activeBudgets > 0): ?>
    <section class="budgets-overall-card mb-4">
        <div class="budgets-overall-top">
            <div>
                <span class="budgets-eyebrow">YOUR HOUSEHOLD AT A GLANCE</span>
                <h2>Overall budget usage</h2>
                <p class="mb-0">A combined view of spending across all active budgets.</p>
            </div>
            <strong class="budgets-overall-percent"><?= number_format($overallPercent, 1) ?>%</strong>
        </div>
        <div class="progress budgets-overall-progress" role="progressbar"
             aria-label="Overall active budget usage" aria-valuenow="<?= (int) round($overallPercent) ?>"
             aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar<?= $overallPercent >= 100 ? ' bg-danger' : '' ?>"
                 style="width: <?= e((string) $overallPercent) ?>%"></div>
        </div>
        <div class="budgets-overall-legend">
            <span><i class="budgets-legend-dot spent"></i> Spent: <strong><?= e(format_money($totalSpent)) ?></strong></span>
            <span><i class="budgets-legend-dot remaining"></i> Total limit: <strong><?= e(format_money($totalAllocated)) ?></strong></span>
        </div>
    </section>
    <?php endif; ?>

    <section class="budgets-list-card">
        <div class="budgets-list-heading">
            <div>
                <span class="budgets-eyebrow">MANAGE YOUR LIMITS</span>
                <h2>Your budgets</h2>
                <p class="mb-0">Compare spending, check what remains, and manage each budget.</p>
            </div>
            <span class="budgets-count"><?= count($budgets) ?> total</span>
        </div>

        <?php if (empty($budgets)): ?>
            <div class="budgets-empty-state">
                <span class="budgets-empty-icon" aria-hidden="true">₱</span>
                <h3>No budgets yet</h3>
                <p><?= $isOwner
                    ? 'Create your first budget to set a clear spending limit for your household.'
                    : 'Your Household Owner has not created a budget yet. It will appear here once available.' ?></p>
                <?php if ($isOwner): ?>
                    <button class="btn btn-primary" type="button" data-bs-toggle="modal"
                            data-bs-target="#createBudgetModal">
                        Create your first budget
                    </button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="reports-table-wrap budgets-table-wrap">
                <table class="table reports-table mb-0 budgets-table">
                    <thead>
                        <tr>
                            <th scope="col">Budget</th>
                            <th scope="col">Period</th>
                            <th scope="col" class="budgets-spending-column">Spending progress</th>
                            <th scope="col">Remaining</th>
                            <th scope="col">Status</th>
                            <?php if ($isOwner): ?><th scope="col" class="text-end">Actions</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($budgets as $budget): ?>
                        <?php
                        $budgetAmount = (float) $budget['amount'];
                        $totalExpenses = (float) $budget['total_expenses'];
                        $remainingBudget = $budgetAmount - $totalExpenses;
                        $spentPercent = $budgetAmount > 0
                            ? min(100, max(0, ($totalExpenses / $budgetAmount) * 100))
                            : 0;
                        $hasExpenses = (int) $budget['expense_count'] > 0;
                        ?>
                        <tr>
                            <td data-label="Budget">
                                <div class="budgets-name-cell">
                                    <strong><?= e($budget['budget_name']) ?></strong>
                                    <small><?= e(ucfirst($budget['period_type'])) ?> budget</small>
                                </div>
                            </td>
                            <td data-label="Period">
                                <div class="budgets-date-cell">
                                    <strong><?= e(format_date($budget['period_start'])) ?></strong>
                                    <small>to <?= e(format_date($budget['period_end'])) ?></small>
                                </div>
                            </td>
                            <td data-label="Spending progress" class="budgets-spending-column">
                                <div class="budgets-spending-values">
                                    <strong><?= e(format_money($totalExpenses)) ?></strong>
                                    <span><?= number_format($spentPercent, 1) ?>% of <?= e(format_money($budgetAmount)) ?></span>
                                </div>
                                <div class="progress budgets-row-progress" role="progressbar"
                                     aria-label="<?= e($budget['budget_name']) ?> spending progress"
                                     aria-valuenow="<?= (int) round($spentPercent) ?>" aria-valuemin="0" aria-valuemax="100">
                                    <div class="progress-bar<?= $remainingBudget < 0 ? ' bg-danger' : '' ?>"
                                         style="width: <?= e((string) $spentPercent) ?>%"></div>
                                </div>
                                <?php if ($remainingBudget < 0): ?>
                                    <small class="budgets-over-label">Spending limit exceeded</small>
                                <?php endif; ?>
                            </td>
                            <td data-label="Remaining">
                                <strong class="budgets-remaining<?= $remainingBudget < 0 ? ' is-negative' : '' ?>">
                                    <?= e(format_money($remainingBudget)) ?>
                                </strong>
                                <?php if ($remainingBudget < 0): ?><small class="budgets-over-label">Over budget</small><?php endif; ?>
                            </td>
                            <td data-label="Status"><?= status_badge($budget['status']) ?></td>
                            <?php if ($isOwner): ?>
                            <td data-label="Actions" class="text-end budgets-actions-cell">
                                <div class="budgets-row-actions">
                                    <?php if (!$hasExpenses): ?>
                                        <button class="btn btn-sm reports-edit-button" type="button"
                                                data-bs-toggle="modal" data-bs-target="#editBudgetModal<?= (int) $budget['budget_id'] ?>">
                                            ✎ Edit
                                        </button>
                                    <?php else: ?>
                                        <span class="budgets-locked-label" title="Budgets with recorded expenses cannot be edited">Locked</span>
                                    <?php endif; ?>
                                    <button class="btn btn-sm reports-remove-button" type="button"
                                            data-bs-toggle="modal" data-bs-target="#deleteBudgetModal<?= (int) $budget['budget_id'] ?>">
                                        Delete
                                    </button>
                                </div>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($isOwner): ?>
                <?php foreach ($budgets as $budget): ?>
                    <?php if ((int) $budget['expense_count'] === 0): ?>
                        <div class="modal fade pantry-modal budgets-action-modal" id="editBudgetModal<?= (int) $budget['budget_id'] ?>"
                             tabindex="-1" aria-labelledby="editBudgetModalLabel<?= (int) $budget['budget_id'] ?>" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <div>
                                            <span class="reports-section-kicker">BUDGET MANAGEMENT</span>
                                            <h2 class="modal-title" id="editBudgetModalLabel<?= (int) $budget['budget_id'] ?>">Edit budget</h2>
                                            <p class="pantry-modal-description">Update the budget limit and coverage dates.</p>
                                        </div>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <form method="post" action="<?= e(url('budgets/process.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="budget_id" value="<?= (int) $budget['budget_id'] ?>">
                                        <div class="modal-body">
                                            <div class="budgets-modal-fields">
                                                <div class="budgets-modal-field">
                                                    <label class="form-label" for="budget_name_<?= (int) $budget['budget_id'] ?>">Budget name</label>
                                                    <input class="form-control" id="budget_name_<?= (int) $budget['budget_id'] ?>" name="budget_name"
                                                           maxlength="100" value="<?= e($budget['budget_name']) ?>" required>
                                                </div>
                                                <div class="budgets-modal-field">
                                                    <label class="form-label" for="period_type_<?= (int) $budget['budget_id'] ?>">Period</label>
                                                    <select class="form-select" id="period_type_<?= (int) $budget['budget_id'] ?>" name="period_type" required>
                                                        <?php foreach (['weekly' => 'Weekly', 'monthly' => 'Monthly', 'custom' => 'Custom dates'] as $value => $label): ?>
                                                            <option value="<?= e($value) ?>" <?= selected_attr($budget['period_type'], $value) ?>><?= e($label) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="budgets-modal-field">
                                                    <label class="form-label" for="budget_amount_<?= (int) $budget['budget_id'] ?>">Spending limit (₱)</label>
                                                    <input class="form-control" id="budget_amount_<?= (int) $budget['budget_id'] ?>" type="number" name="amount"
                                                           min="0.01" max="99999999.99" step="0.01" value="<?= e($budget['amount']) ?>" required>
                                                </div>
                                                <div class="budgets-modal-field">
                                                    <label class="form-label" for="budget_status_<?= (int) $budget['budget_id'] ?>">Status</label>
                                                    <select class="form-select" id="budget_status_<?= (int) $budget['budget_id'] ?>" name="status" required>
                                                        <option value="active" <?= selected_attr($budget['status'], 'active') ?>>Active</option>
                                                        <option value="closed" <?= selected_attr($budget['status'], 'closed') ?>>Closed</option>
                                                    </select>
                                                </div>
                                                <div class="budgets-modal-field">
                                                    <label class="form-label" for="budget_start_<?= (int) $budget['budget_id'] ?>">Start date</label>
                                                    <input class="form-control" id="budget_start_<?= (int) $budget['budget_id'] ?>" type="date" name="period_start" value="<?= e($budget['period_start']) ?>" required>
                                                </div>
                                                <div class="budgets-modal-field">
                                                    <label class="form-label" for="budget_end_<?= (int) $budget['budget_id'] ?>">End date</label>
                                                    <input class="form-control" id="budget_end_<?= (int) $budget['budget_id'] ?>" type="date" name="period_end" value="<?= e($budget['period_end']) ?>" required>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                                            <button class="btn btn-primary" type="submit">Save changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="modal fade pantry-modal pantry-remove-modal budgets-action-modal" id="deleteBudgetModal<?= (int) $budget['budget_id'] ?>"
                         tabindex="-1" aria-labelledby="deleteBudgetModalLabel<?= (int) $budget['budget_id'] ?>" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered modal-sm">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <div>
                                        <span class="reports-section-kicker">BUDGET MANAGEMENT</span>
                                        <h2 class="modal-title" id="deleteBudgetModalLabel<?= (int) $budget['budget_id'] ?>">Delete budget?</h2>
                                    </div>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="mb-0">Are you sure you want to delete <strong><?= e($budget['budget_name']) ?></strong>? Budgets with recorded expenses or grocery lists cannot be deleted.</p>
                                </div>
                                <form method="post" action="<?= e(url('budgets/process.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="budget_id" value="<?= (int) $budget['budget_id'] ?>">
                                    <div class="modal-footer">
                                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                                        <button class="btn btn-danger" type="submit">Delete budget</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <div class="budgets-table-hint">
                <span aria-hidden="true">ⓘ</span>
                Remaining amount is calculated from the budget limit minus recorded expenses. Budgets with recorded expenses are locked from editing to protect purchase history.
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if ($isOwner): ?>
    <div class="modal fade pantry-modal budgets-action-modal" id="createBudgetModal" tabindex="-1"
         aria-labelledby="createBudgetModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <span class="budgets-eyebrow">GET STARTED</span>
                        <h2 class="modal-title" id="createBudgetModalLabel">Create a household budget</h2>
                        <p class="pantry-modal-description mb-0">Choose a spending limit and the dates it should cover.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="<?= e(url('budgets/process.php')) ?>">
            <div class="modal-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="budget_name" class="form-label">Budget name</label>
                        <input type="text" class="form-control" id="budget_name" name="budget_name"
                               maxlength="100" value="<?= e(old('budget_name')) ?>"
                               placeholder="e.g. December Grocery Budget" required>
                    </div>
                    <div class="col-md-6">
                        <label for="period_type" class="form-label">Budget period</label>
                        <select class="form-select" id="period_type" name="period_type" required>
                            <option value="">Choose a period</option>
                            <option value="weekly" <?= selected_attr(old('period_type', 'weekly'), 'weekly') ?>>Weekly</option>
                            <option value="monthly" <?= selected_attr(old('period_type', 'weekly'), 'monthly') ?>>Monthly</option>
                            <option value="custom" <?= selected_attr(old('period_type', 'weekly'), 'custom') ?>>Custom dates</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="amount" class="form-label">Spending limit (₱)</label>
                        <input type="number" class="form-control" id="amount" name="amount"
                               min="0.01" max="99999999.99" step="0.01"
                               value="<?= e(old('amount')) ?>" placeholder="e.g. 5000.00" required>
                    </div>
                    <div class="col-md-6">
                        <label for="status" class="form-label">Initial status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="active" <?= selected_attr(old('status', 'active'), 'active') ?>>Active</option>
                            <option value="closed" <?= selected_attr(old('status', 'active'), 'closed') ?>>Closed</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="period_start" class="form-label">Start date</label>
                        <input type="date" class="form-control" id="period_start" name="period_start"
                               value="<?= e(old('period_start')) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="period_end" class="form-label">End date</label>
                        <input type="date" class="form-control" id="period_end" name="period_end"
                               value="<?= e(old('period_end')) ?>" required>
                    </div>
                </div>

                <div class="modal-footer">
                    <p class="me-auto mb-0"><strong>Tip:</strong> Remaining budget updates automatically as expenses are recorded.</p>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save budget</button>
                </div>
                </form>
            </div>
        </div>
<?php endif; ?>
    </div>
<?php if ($isOwner && $showCreateForm): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const createBudgetModal = document.getElementById('createBudgetModal');
    if (createBudgetModal && window.bootstrap) {
        window.bootstrap.Modal.getOrCreateInstance(createBudgetModal).show();
    }
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
