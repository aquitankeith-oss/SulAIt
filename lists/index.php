<?php
/**
 * SulAIt! - lists/index.php
 * Grocery list overview and household list management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$household = require_active_household();
$householdId = (int) $household['household_id'];
$userId = current_user_id();
$isOwner = $household['role'] === 'owner';

$budgets = [];
$members = [];
$lists = [];

try {
    if ($isOwner) {
        $stmt = $pdo->prepare("SELECT budget_id, budget_name, amount, status
            FROM budgets
            WHERE household_id = :household_id
            ORDER BY CASE WHEN status = 'active' THEN 0 ELSE 1 END, period_start DESC, budget_name");
        $stmt->execute([':household_id' => $householdId]);
        $budgets = $stmt->fetchAll();

        $stmt = $pdo->prepare("SELECT hm.user_id, u.full_name
            FROM household_members hm
            JOIN users u ON u.user_id = hm.user_id
            WHERE hm.household_id = :household_id
              AND hm.role = 'member'
              AND hm.user_id <> :owner_id
            ORDER BY u.full_name");
        $stmt->execute([':household_id' => $householdId, ':owner_id' => $userId]);
        $members = $stmt->fetchAll();
    }

    $sql = "SELECT l.list_id, l.list_name, l.status, l.created_at,
                   b.budget_name, b.amount AS budget_amount,
                   shopper.full_name AS shopper_name,
                   (SELECT COUNT(*) FROM grocery_list_items gi
                     WHERE gi.list_id = l.list_id) AS item_count,
                   (SELECT COALESCE(SUM(gi.planned_qty * gi.estimated_price), 0)
                      FROM grocery_list_items gi
                     WHERE gi.list_id = l.list_id
                       AND gi.estimated_price IS NOT NULL) AS estimated_total
            FROM grocery_lists l
            JOIN budgets b ON b.budget_id = l.budget_id
            LEFT JOIN users shopper ON shopper.user_id = l.assigned_shopper_id
            WHERE l.household_id = :household_id";
    $params = [':household_id' => $householdId];

    if (!$isOwner) {
        $sql .= " AND l.assigned_shopper_id = :shopper_id";
        $params[':shopper_id'] = $userId;
    }
    $sql .= " ORDER BY l.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $lists = $stmt->fetchAll();
} catch (PDOException $ex) {
    log_exception($ex, 'load grocery lists');
    flash_error('Grocery lists could not be loaded.');
}

$totalLists = count($lists);
$draftLists = 0;
$readyLists = 0;
$completedLists = 0;
$totalEstimated = 0.0;

foreach ($lists as $list) {
    if ($list['status'] === 'draft') {
        $draftLists++;
    } elseif ($list['status'] === 'ready') {
        $readyLists++;
    } elseif ($list['status'] === 'completed') {
        $completedLists++;
    }
    $totalEstimated += (float) $list['estimated_total'];
}

$showCreateForm = old('list_name') !== '';
$pageTitle = 'Grocery Lists';
$activeNav = 'lists';
require __DIR__ . '/../includes/header.php';
?>

<div class="lists-page">
    <section class="lists-hero mb-4">
        <div class="lists-hero-copy">
            <span class="lists-eyebrow">HOUSEHOLD SHOPPING</span>
            <h1 class="page-title mb-2"><?= $isOwner ? 'Grocery lists' : 'Your shopping lists' ?></h1>
            <p class="mb-0"><?= $isOwner
                ? 'Organize upcoming grocery trips, keep estimated costs visible, and assign a household shopper.'
                : 'See the grocery trips assigned to you, review the items, and get ready to shop.' ?></p>
        </div>
        <div class="lists-hero-side">
            <?= status_badge((string) $household['role']) ?>
            <?php if ($isOwner): ?>
                <button class="btn lists-create-button" type="button"
                        data-bs-toggle="modal" data-bs-target="#createListModal">
                    <span aria-hidden="true">＋</span> Create grocery list
                </button>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($isOwner): ?>
    <div class="modal fade list-action-modal" id="createListModal" tabindex="-1" aria-labelledby="createListModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content list-action-modal-content">
        <div class="lists-form-card">
            <div class="lists-section-heading">
                <div>
                    <span class="lists-eyebrow">PLAN A SHOPPING TRIP</span>
                    <h2 id="createListModalTitle">Create a grocery list</h2>
                    <p>Give the list a name and connect it to a household budget. You can add products and assign a shopper next.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close create grocery list form"></button>
            </div>

            <?php if (empty($budgets)): ?>
                <div class="lists-inline-notice">
                    <strong>No household budgets found.</strong>
                    <span>Create a household budget first, then return here to start a grocery list.</span>
                    <a href="<?= e(url('budgets/')) ?>" class="btn btn-sm btn-outline-primary">Go to budgets</a>
                </div>
            <?php else: ?>
            <form method="post" action="<?= e(url('lists/process.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_list">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="list_name" class="form-label">List name</label>
                        <input class="form-control" type="text" id="list_name" name="list_name"
                               maxlength="100" value="<?= e(old('list_name')) ?>"
                               placeholder="e.g. Weekly grocery shopping" required>
                    </div>
                    <div class="col-md-6">
                        <label for="budget_id" class="form-label">Household budget</label>
                        <select class="form-select" id="budget_id" name="budget_id" required>
                            <option value="">Select a budget</option>
                            <?php foreach ($budgets as $budget): ?>
                                <option value="<?= e($budget['budget_id']) ?>"
                                    <?= selected_attr(old('budget_id'), $budget['budget_id']) ?>>
                                    <?= e($budget['budget_name']) ?> — <?= e(format_money($budget['amount'])) ?> (<?= e(ucfirst($budget['status'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="lists-form-footer">
                    <p class="mb-0">You can add products and assign a shopper after the list is created.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create list</button>
                    </div>
                </div>
            </form>
            <?php endif; ?>
            </div>
        </div>
        </div>
    </div>
    <?php else: ?>
        <div class="lists-member-note mb-4">
            <span class="lists-note-icon" aria-hidden="true">i</span>
            <p class="mb-0"><strong>Lists assigned to you.</strong> Open a ready list to review its items and continue with your shopping task.</p>
        </div>
    <?php endif; ?>

    <?php if ($isOwner && $showCreateForm): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var createModal = document.getElementById('createListModal');
            if (createModal && window.bootstrap) {
                window.bootstrap.Modal.getOrCreateInstance(createModal).show();
            }
        });
    </script>
    <?php endif; ?>

    <section class="lists-summary-grid mb-4" aria-label="Grocery list summary">
        <article class="lists-summary-card">
            <span class="lists-summary-label">Total lists</span>
            <strong><?= number_format($totalLists) ?></strong>
            <small><?= $isOwner ? 'Across this household' : 'Assigned to your account' ?></small>
        </article>
        <article class="lists-summary-card">
            <span class="lists-summary-label">Draft lists</span>
            <strong><?= number_format($draftLists) ?></strong>
            <small>Still being prepared</small>
        </article>
        <article class="lists-summary-card">
            <span class="lists-summary-label">Ready to shop</span>
            <strong><?= number_format($readyLists) ?></strong>
            <small>Ready for the shopping trip</small>
        </article>
        <article class="lists-summary-card">
            <span class="lists-summary-label">Estimated total</span>
            <strong><?= e(format_money($totalEstimated)) ?></strong>
            <small>Based on item price estimates</small>
        </article>
    </section>

    <section class="lists-board-card">
        <div class="lists-board-heading">
            <div>
                <span class="lists-eyebrow">YOUR SHOPPING WORKSPACE</span>
                <h2><?= $isOwner ? 'Household lists' : 'Lists assigned to me' ?></h2>
                <p class="mb-0"><?= $isOwner
                    ? 'Open a list to add items, assign a shopper, or review its progress.'
                    : 'Choose a list to check its items and shopping details.' ?></p>
            </div>
            <span class="lists-count"><?= number_format($totalLists) ?> <?= $totalLists === 1 ? 'list' : 'lists' ?></span>
        </div>

        <?php if (!$lists): ?>
            <div class="lists-empty-state">
                <span class="lists-empty-icon" aria-hidden="true">☷</span>
                <h3><?= $isOwner ? 'Start your first grocery list' : 'No lists assigned yet' ?></h3>
                <p><?= $isOwner
                    ? 'Create a list for your next grocery trip. Add products and estimated prices to keep the plan organized.'
                    : 'When your Household Owner assigns a grocery list to you, it will appear here.' ?></p>
                <?php if ($isOwner && !empty($budgets)): ?>
                    <button class="btn btn-primary" type="button" data-bs-toggle="modal"
                            data-bs-target="#createListModal">
                        Create your first list
                    </button>
                <?php elseif ($isOwner): ?>
                    <a href="<?= e(url('budgets/')) ?>" class="btn btn-primary">Create a budget first</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="lists-grid">
                <?php foreach ($lists as $list): ?>
                    <?php
                    $estimated = (float) $list['estimated_total'];
                    $budgetLimit = (float) $list['budget_amount'];
                    $estimatePercent = $budgetLimit > 0 ? min(100, max(0, ($estimated / $budgetLimit) * 100)) : 0;
                    $isOverEstimate = $estimated > $budgetLimit && $budgetLimit > 0;
                    $listStatus = (string) $list['status'];
                    $statusLabel = ucwords(str_replace('_', ' ', $listStatus));
                    ?>
                    <article class="lists-item-card<?= $isOverEstimate ? ' is-over-estimate' : '' ?>">
                        <div class="lists-item-top">
                            <div class="lists-item-icon" aria-hidden="true">☷</div>
                            <?= status_badge($listStatus) ?>
                        </div>
                        <h3 class="lists-item-title"><?= e($list['list_name']) ?></h3>
                        <p class="lists-item-budget"><?= e($list['budget_name']) ?></p>

                        <div class="lists-estimate-block">
                            <div class="lists-estimate-top">
                                <span>Estimated grocery total</span>
                                <strong><?= e(format_money($estimated)) ?></strong>
                            </div>
                            <div class="progress lists-estimate-progress" role="progressbar"
                                 aria-label="<?= e($list['list_name']) ?> estimated cost compared with budget"
                                 aria-valuenow="<?= (int) round($estimatePercent) ?>" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar<?= $isOverEstimate ? ' bg-danger' : '' ?>"
                                     style="width: <?= e((string) $estimatePercent) ?>%"></div>
                            </div>
                            <small><?= $isOverEstimate ? 'Estimate is above the budget limit' : 'Budget limit: ' . e(format_money($budgetLimit)) ?></small>
                        </div>

                        <div class="lists-item-details">
                            <div>
                                <span>Items</span>
                                <strong><?= number_format((int) $list['item_count']) ?></strong>
                            </div>
                            <div>
                                <span>Shopper</span>
                                <strong><?= e($list['shopper_name'] ?? 'Not assigned') ?></strong>
                            </div>
                            <div>
                                <span>Created</span>
                                <strong><?= e(format_date(substr((string) $list['created_at'], 0, 10))) ?></strong>
                            </div>
                        </div>

                        <div class="lists-item-footer">
                            <span class="lists-item-status-copy"><?= e($statusLabel) ?></span>
                            <a class="btn btn-sm btn-primary" href="<?= e(url('lists/view.php?id=' . (int) $list['list_id'])) ?>">
                                <?= $isOwner ? 'Manage list' : 'Open list' ?> <span aria-hidden="true">→</span>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
