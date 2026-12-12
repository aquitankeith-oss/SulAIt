<?php
/**
 * SulAIt! - dashboard.php
 * Assignment-focused household overview.
 *
 * Shows only the records needed to demonstrate product management and the
 * two-actor grocery-list transaction.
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
$stats = ['products' => 0, 'lists' => 0, 'purchases' => 0];
$lists = [];
$purchases = [];

if ($household !== null) {
    $hid = (int) $household['household_id'];
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM household_members WHERE household_id = :id');
        $stmt->execute([':id' => $hid]);
        $memberCount = (int) $stmt->fetchColumn();

        $countQueries = [
            'products' => 'SELECT COUNT(*) FROM products WHERE household_id = :id AND is_active = 1',
            'lists' => 'SELECT COUNT(*) FROM grocery_lists WHERE household_id = :id',
            'purchases' => 'SELECT COUNT(*) FROM purchases WHERE household_id = :id'
        ];
        foreach ($countQueries as $key => $sql) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':id' => $hid]);
            $stats[$key] = (int) $stmt->fetchColumn();
        }

        $sql = 'SELECT l.list_id, l.list_name, l.status, l.created_at,
                       (SELECT COUNT(*) FROM grocery_list_items gi WHERE gi.list_id = l.list_id) AS item_count,
                       shopper.full_name AS shopper_name
                  FROM grocery_lists l
             LEFT JOIN users shopper ON shopper.user_id = l.assigned_shopper_id
                 WHERE l.household_id = :id';
        $params = [':id' => $hid];
        if (!$isOwner) {
            $sql .= ' AND l.assigned_shopper_id = :uid';
            $params[':uid'] = current_user_id();
        }
        $stmt = $pdo->prepare($sql . ' ORDER BY l.created_at DESC LIMIT 5');
        $stmt->execute($params);
        $lists = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT p.purchase_date, p.store_name, p.total_amount, u.full_name AS shopper
               FROM purchases p
               JOIN users u ON u.user_id = p.shopper_id
              WHERE p.household_id = :id
              ORDER BY p.purchase_date DESC, p.purchase_id DESC
              LIMIT 5'
        );
        $stmt->execute([':id' => $hid]);
        $purchases = $stmt->fetchAll();
    } catch (PDOException $ex) {
        log_exception($ex, 'load assignment dashboard');
        flash_error('Some dashboard information could not be loaded. Please refresh the page.');
    }
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<?php if ($household === null): ?>
    <section class="dashboard-welcome">
        <div>
            <span class="dashboard-eyebrow">WELCOME TO SULAIT!</span>
            <h1>Good day, <?= e($user['full_name']) ?>.</h1>
            <p>Create or join a household to begin the two-user grocery workflow.</p>
        </div>
    </section>
    <section class="dashboard-empty-state">
        <div class="dashboard-empty-icon">⌂</div>
        <h2>Set up your household</h2>
        <p>The household owner and shopper will use this space to manage a shared grocery list.</p>
        <a class="btn btn-primary" href="<?= e(url('households/')) ?>">Create or join a household</a>
    </section>
<?php else: ?>
    <section class="dashboard-welcome">
        <div>
            <span class="dashboard-eyebrow">HOUSEHOLD WORKSPACE</span>
            <h1>Good day, <?= e($user['full_name']) ?>.</h1>
            <p>Manage products and grocery transactions for <strong><?= e($household['household_name']) ?></strong>.</p>
        </div>
        <div class="dashboard-welcome-meta">
            <?= status_badge((string) $household['role']) ?>
            <span><?= $memberCount ?> household member<?= $memberCount === 1 ? '' : 's' ?></span>
        </div>
    </section>

    <?php if (count($households) > 1): ?>
        <form method="post" action="<?= e(url('dashboard.php')) ?>" class="dashboard-household-switch">
            <?= csrf_field() ?>
            <label for="household_id">Viewing household</label>
            <select name="household_id" id="household_id" class="form-select">
                <?php foreach ($households as $h): ?>
                    <option value="<?= e((string) $h['household_id']) ?>" <?= selected_attr($household['household_id'], $h['household_id']) ?>>
                        <?= e($h['household_name']) ?> (<?= e(ucfirst($h['role'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-outline-primary" type="submit">Switch</button>
        </form>
    <?php endif; ?>

    <section class="dashboard-summary" aria-label="Assignment workflow summary">
        <article class="dashboard-stat-card">
            <span>Active products</span><strong><?= $stats['products'] ?></strong>
            <small>Products saved in MySQL</small>
        </article>
        <article class="dashboard-stat-card">
            <span>Grocery lists</span><strong><?= $stats['lists'] ?></strong>
            <small><?= $isOwner ? 'Lists created by the household' : 'Lists assigned to you' ?></small>
        </article>
        <article class="dashboard-stat-card">
            <span>Confirmed purchases</span><strong><?= $stats['purchases'] ?></strong>
            <small>Completed shopper transactions</small>
        </article>
    </section>

    <div class="dashboard-content-grid">
        <section class="dashboard-panel dashboard-lists-panel">
            <div class="dashboard-panel-heading">
                <div><span class="dashboard-eyebrow">TWO-ACTOR WORKFLOW</span><h2>Recent grocery lists</h2></div>
                <a href="<?= e(url('lists/')) ?>">All lists →</a>
            </div>
            <?php if (!$lists): ?>
                <div class="dashboard-panel-empty">
                    <p>No grocery lists have been created<?= $isOwner ? ' for this household' : ' and assigned to you' ?> yet.</p>
                    <?php if ($isOwner): ?><a class="btn btn-primary btn-sm" href="<?= e(url('lists/')) ?>">Create a list</a><?php endif; ?>
                </div>
            <?php else: ?>
                <div class="dashboard-table-wrap">
                    <table class="table dashboard-table align-middle mb-0">
                        <thead><tr><th>List</th><th>Items</th><?php if ($isOwner): ?><th>Shopper</th><?php endif; ?><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($lists as $list): ?>
                            <tr>
                                <td><a href="<?= e(url('lists/view.php?id=' . (int) $list['list_id'])) ?>"><?= e($list['list_name']) ?></a><small><?= e(format_date($list['created_at'])) ?></small></td>
                                <td><?= (int) $list['item_count'] ?></td>
                                <?php if ($isOwner): ?><td><?= e($list['shopper_name'] ?? 'Not assigned') ?></td><?php endif; ?>
                                <td><?= status_badge((string) $list['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="dashboard-panel">
            <div class="dashboard-panel-heading">
                <div><span class="dashboard-eyebrow">TRANSACTION RECORDS</span><h2>Recent purchases</h2></div>
                <a href="<?= e(url('lists/')) ?>">View grocery lists →</a>
            </div>
            <?php if (!$purchases): ?>
                <div class="dashboard-panel-empty"><p>No confirmed grocery purchases have been recorded yet.</p></div>
            <?php else: ?>
                <div class="dashboard-recent-list">
                    <?php foreach ($purchases as $purchase): ?>
                        <div class="dashboard-recent-row">
                            <span class="dashboard-recent-icon">✓</span>
                            <div><strong><?= e($purchase['store_name']) ?></strong><small><?= e(format_date($purchase['purchase_date'])) ?> · <?= e($purchase['shopper']) ?></small></div>
                            <b><?= e(format_money($purchase['total_amount'])) ?></b>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
