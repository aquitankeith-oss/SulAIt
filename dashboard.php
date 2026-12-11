<?php
/**
 * SulAIt! - dashboard.php
 * Household overview and recent grocery activity.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

if (is_post_request()) {
    csrf_require('dashboard.php');
    $targetId = post_int('household_id');
    if ($targetId !== null && set_active_household($targetId)) {
        flash_success('Active household changed.');
    } else {
        flash_error('You cannot switch to that household.');
    }
    redirect('dashboard.php');
}

$user = current_user();
$household = get_active_household();
$households = get_user_households();
$isOwner = $household !== null && $household['role'] === 'owner';
$memberCount = 0;
$inviteCode = null;
$stats = ['products' => 0, 'lists' => 0, 'purchases' => 0, 'month_spending' => 0, 'low_stock' => 0];
$budget = null;
$lists = [];
$purchases = [];

if ($household !== null) {
    $hid = (int) $household['household_id'];
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM household_members WHERE household_id = :id');
        $stmt->execute([':id' => $hid]);
        $memberCount = (int) $stmt->fetchColumn();

        if ($isOwner) {
            $stmt = $pdo->prepare('SELECT invite_code FROM households WHERE household_id = :id LIMIT 1');
            $stmt->execute([':id' => $hid]);
            $value = $stmt->fetchColumn();
            $inviteCode = $value === false ? null : (string) $value;
        }

        $countQueries = [
            'products' => 'SELECT COUNT(*) FROM products WHERE household_id = :id AND is_active = 1',
            'lists' => 'SELECT COUNT(*) FROM grocery_lists WHERE household_id = :id',
            'purchases' => 'SELECT COUNT(*) FROM purchases WHERE household_id = :id',
            'low_stock' => 'SELECT COUNT(*) FROM pantry_items WHERE household_id = :id AND quantity <= reorder_level',
            'month_spending' => 'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE household_id = :id AND expense_date >= DATE_FORMAT(CURDATE(), "%Y-%m-01") AND expense_date < DATE_ADD(DATE_FORMAT(CURDATE(), "%Y-%m-01"), INTERVAL 1 MONTH)'
        ];
        foreach ($countQueries as $key => $sql) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':id' => $hid]);
            $stats[$key] = $key === 'month_spending' ? (float) $stmt->fetchColumn() : (int) $stmt->fetchColumn();
        }

        $stmt = $pdo->prepare('SELECT b.budget_id, b.budget_name, b.amount, b.period_start, b.period_end, COALESCE(SUM(e.amount), 0) AS spent FROM budgets b LEFT JOIN expenses e ON e.budget_id = b.budget_id AND e.household_id = b.household_id WHERE b.household_id = :id AND b.status = "active" GROUP BY b.budget_id, b.budget_name, b.amount, b.period_start, b.period_end ORDER BY b.period_start DESC, b.created_at DESC LIMIT 1');
        $stmt->execute([':id' => $hid]);
        $budget = $stmt->fetch() ?: null;

        $sql = 'SELECT l.list_id, l.list_name, l.status, l.created_at, (SELECT COUNT(*) FROM grocery_list_items gi WHERE gi.list_id = l.list_id) AS item_count, shopper.full_name AS shopper_name FROM grocery_lists l LEFT JOIN users shopper ON shopper.user_id = l.assigned_shopper_id WHERE l.household_id = :id';
        $params = [':id' => $hid];
        if (!$isOwner) {
            $sql .= ' AND l.assigned_shopper_id = :uid';
            $params[':uid'] = current_user_id();
        }
        $stmt = $pdo->prepare($sql . ' ORDER BY l.created_at DESC LIMIT 5');
        $stmt->execute($params);
        $lists = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT p.purchase_date, p.store_name, p.total_amount, u.full_name AS shopper FROM purchases p JOIN users u ON u.user_id = p.shopper_id WHERE p.household_id = :id ORDER BY p.purchase_date DESC, p.purchase_id DESC LIMIT 5');
        $stmt->execute([':id' => $hid]);
        $purchases = $stmt->fetchAll();
    } catch (PDOException $ex) {
        log_exception($ex, 'load dashboard overview');
        flash_error('Some dashboard information could not be loaded. Please refresh the page.');
    }
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<?php if ($household === null): ?>
<section class="dashboard-welcome"><div><span class="dashboard-eyebrow">WELCOME TO SULAIT!</span><h1>Good day, <?= e($user['full_name']) ?>.</h1><p>Your household overview will appear here after you create or join a household.</p></div></section>
<section class="dashboard-empty-state"><div class="dashboard-empty-icon">⌂</div><h2>Start with your household</h2><p>Create a household to manage groceries, or join one using an invitation code from its owner.</p><a class="btn btn-primary" href="<?= e(url('households/')) ?>">Create or join a household</a></section>
<?php else: ?>
<?php
$budgetLimit = $budget ? (float) $budget['amount'] : 0;
$budgetSpent = $budget ? (float) $budget['spent'] : 0;
$remaining = $budgetLimit - $budgetSpent;
$percent = $budgetLimit > 0 ? min(100, max(0, $budgetSpent / $budgetLimit * 100)) : 0;
?>
<section class="dashboard-welcome"><div><span class="dashboard-eyebrow">HOUSEHOLD OVERVIEW</span><h1>Good day, <?= e($user['full_name']) ?>.</h1><p>Here is the latest snapshot of <strong><?= e($household['household_name']) ?></strong>.</p></div><div class="dashboard-welcome-meta"><?= status_badge((string) $household['role']) ?><span><?= $memberCount ?> household member<?= $memberCount === 1 ? '' : 's' ?></span></div></section>

<?php if (count($households) > 1): ?>
<form method="post" action="<?= e(url('dashboard.php')) ?>" class="dashboard-household-switch"><?= csrf_field() ?><label for="household_id">Viewing household</label><select name="household_id" id="household_id" class="form-select"><?php foreach ($households as $h): ?><option value="<?= e((string) $h['household_id']) ?>" <?= selected_attr($household['household_id'], $h['household_id']) ?>><?= e($h['household_name']) ?> (<?= e(ucfirst($h['role'])) ?>)</option><?php endforeach; ?></select><button class="btn btn-outline-primary" type="submit">Switch</button></form>
<?php endif; ?>

<div class="dashboard-stat-grid">
    <article class="dashboard-stat-card dashboard-stat-spending"><span>Spent this month</span><strong><?= e(format_money($stats['month_spending'])) ?></strong><small>Based on recorded expenses</small></article>
    <article class="dashboard-stat-card"><span>Active budget</span><strong><?= $budget ? e(format_money($budgetLimit)) : '—' ?></strong><small><?= $budget ? e($budget['budget_name']) : 'No active budget yet' ?></small></article>
    <article class="dashboard-stat-card"><span>Grocery lists</span><strong><?= $stats['lists'] ?></strong><small><?= $isOwner ? 'Created for this household' : 'Assigned to your account' ?></small></article>
    <article class="dashboard-stat-card"><span>Pantry low-stock alerts</span><strong><?= $stats['low_stock'] ?></strong><small>At or below reorder level</small></article>
</div>

<div class="dashboard-content-grid">
<section class="dashboard-panel"><div class="dashboard-panel-heading"><div><span class="dashboard-eyebrow">BUDGET HEALTH</span><h2>Budget at a glance</h2></div><a href="<?= e(url('budgets/')) ?>">View budgets →</a></div>
<?php if ($budget): ?>
<div class="dashboard-budget-title"><div><strong><?= e($budget['budget_name']) ?></strong><small><?= e(format_date($budget['period_start'])) ?> – <?= e(format_date($budget['period_end'])) ?></small></div><span><?= number_format($percent, 1) ?>% used</span></div>
<div class="progress dashboard-budget-progress"><div class="progress-bar <?= $remaining < 0 ? 'bg-danger' : '' ?>" style="width:<?= e((string) $percent) ?>%"></div></div>
<div class="dashboard-budget-numbers"><div><small>Recorded spending</small><strong><?= e(format_money($budgetSpent)) ?></strong></div><div><small><?= $remaining < 0 ? 'Over budget' : 'Remaining' ?></small><strong class="<?= $remaining < 0 ? 'text-danger' : 'text-success' ?>"><?= e(format_money(abs($remaining))) ?></strong></div><div><small>Budget limit</small><strong><?= e(format_money($budgetLimit)) ?></strong></div></div>
<?php else: ?><div class="dashboard-panel-empty"><p>No active budget has been set up for this household.</p><?php if ($isOwner): ?><a class="btn btn-primary btn-sm" href="<?= e(url('budgets/')) ?>">Create a budget</a><?php else: ?>Ask your Household Owner to create one.<?php endif; ?></div><?php endif; ?></section>

<section class="dashboard-panel"><div class="dashboard-panel-heading"><div><span class="dashboard-eyebrow">PANTRY CHECK</span><h2>Stock watch</h2></div><a href="<?= e(url('reports/?tab=pantry')) ?>">Open pantry →</a></div><div class="dashboard-pantry-count"><strong><?= $stats['low_stock'] ?></strong><span><?= $stats['low_stock'] === 1 ? 'item needs' : 'items need' ?> attention</span></div><p class="dashboard-pantry-note"><?= $stats['low_stock'] ? 'Some pantry quantities have reached their reorder level.' : 'No low-stock items are currently recorded.' ?></p><div class="dashboard-pantry-extra"><span><?= $stats['products'] ?> active products</span><span><?= $stats['purchases'] ?> recorded purchases</span></div></section>

<section class="dashboard-panel dashboard-lists-panel"><div class="dashboard-panel-heading"><div><span class="dashboard-eyebrow">GROCERY ACTIVITY</span><h2>Recent grocery lists</h2></div><a href="<?= e(url('lists/')) ?>">All lists →</a></div>
<?php if (!$lists): ?><div class="dashboard-panel-empty"><p>No grocery lists have been created<?= $isOwner ? ' for this household' : ' and assigned to you' ?> yet.</p><?php if ($isOwner): ?><a class="btn btn-primary btn-sm" href="<?= e(url('lists/')) ?>">Create a list</a><?php endif; ?></div>
<?php else: ?><div class="dashboard-table-wrap"><table class="table dashboard-table align-middle mb-0"><thead><tr><th>List</th><th>Items</th><?php if ($isOwner): ?><th>Shopper</th><?php endif; ?><th>Status</th></tr></thead><tbody><?php foreach ($lists as $list): ?><tr><td><a href="<?= e(url('lists/view.php?id=' . (int) $list['list_id'])) ?>"><?= e($list['list_name']) ?></a><small><?= e(format_date($list['created_at'])) ?></small></td><td><?= (int) $list['item_count'] ?></td><?php if ($isOwner): ?><td><?= e($list['shopper_name'] ?? 'Not assigned') ?></td><?php endif; ?><td><?= status_badge((string) $list['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>

<section class="dashboard-panel"><div class="dashboard-panel-heading"><div><span class="dashboard-eyebrow">PURCHASE HISTORY</span><h2>Recent purchases</h2></div><a href="<?= e(url('reports/?tab=purchases')) ?>">View reports →</a></div>
<?php if (!$purchases): ?><div class="dashboard-panel-empty"><p>No confirmed grocery purchases have been recorded yet.</p></div><?php else: ?><div class="dashboard-recent-list"><?php foreach ($purchases as $purchase): ?><div class="dashboard-recent-row"><span class="dashboard-recent-icon">₱</span><div><strong><?= e($purchase['store_name']) ?></strong><small><?= e(format_date($purchase['purchase_date'])) ?> · <?= e($purchase['shopper']) ?></small></div><b><?= e(format_money($purchase['total_amount'])) ?></b></div><?php endforeach; ?></div><?php endif; ?></section>
</div>

<section class="dashboard-quick-actions"><div><span class="dashboard-eyebrow">QUICK ACCESS</span><h2>Household tools</h2></div><div class="dashboard-quick-links"><a href="<?= e(url('products/')) ?>">Products</a><a href="<?= e(url('budgets/')) ?>">Budgets</a><a href="<?= e(url('lists/')) ?>">Grocery lists</a><a href="<?= e(url('reports/')) ?>">Reports & pantry</a><?php if (!$isOwner): ?><a href="<?= e(url('shopping/')) ?>">My shopping tasks</a><?php endif; ?></div></section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
