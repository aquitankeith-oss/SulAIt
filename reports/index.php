<?php
/**
 * SulAIt! - reports/index.php
 * Phase 14: Reports and Pantry Management
 *
 * Tabs (selected with ?tab=):
 *   purchases - confirmed purchases, estimated vs actual spending
 *   expenses  - expense log, SQL totals, budget vs actual spending
 *   prices    - price history, lowest / highest / usual price, increase indicators
 *   pantry    - pantry inventory, low-stock and expiry indicators, pantry actions
 *
 * Every household member can VIEW the reports.
 * Only the Household Owner can change the pantry (handled by reports/process.php).
 * Remaining budget and price statistics are calculated, never stored.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

/* ===================== ACTIVE HOUSEHOLD ===================== */

$household   = require_active_household();
$householdId = (int) $household['household_id'];
$role        = (string) $household['role'];
$isOwner     = ($role === 'owner');

/* ===================== FIXED OPTIONS ===================== */

$tabs = [
    'purchases' => 'Purchases',
    'expenses'  => 'Expenses',
    'prices'    => 'Price History',
    'pantry'    => 'Pantry Inventory',
];

$storeTypes = [
    'supermarket' => 'Supermarket',
    'palengke'    => 'Palengke',
    'sari_sari'   => 'Sari-sari store',
    'other'       => 'Other',
];

$storageLocations = [
    'pantry'  => 'Pantry',
    'fridge'  => 'Fridge',
    'freezer' => 'Freezer',
];

/* ===================== FILTERS (GET) ===================== */

$tab = get_string('tab');
if (!isset($tabs[$tab])) {
    $tab = 'purchases';
}

// Shared date range (purchases, expenses, price history).
$from = get_string('from');
$to   = get_string('to');

if ($from !== '' && !is_valid_date($from)) {
    flash_set('warning', 'The "From" date was not valid and was ignored.');
    $from = '';
}
if ($to !== '' && !is_valid_date($to)) {
    flash_set('warning', 'The "To" date was not valid and was ignored.');
    $to = '';
}
if ($from !== '' && $to !== '' && $to < $from) {
    flash_set('warning', 'The "To" date was earlier than the "From" date, so the date filter was ignored.');
    $from = '';
    $to   = '';
}

// The day after "To", for DATETIME columns (recorded_at < next day).
$toExclusive = $to !== '' ? date('Y-m-d', strtotime($to . ' +1 day')) : '';

// Tab-specific filters.
$budgetFilter    = get_int('budget_id');
$productFilter   = get_int('product_id');
$storeTypeFilter = get_string('store_type');
if (!isset($storeTypes[$storeTypeFilter])) {
    $storeTypeFilter = '';
}
$locationFilter = get_string('location');
if (!isset($storageLocations[$locationFilter])) {
    $locationFilter = '';
}
$stockFilter = get_string('stock');
if (!in_list($stockFilter, ['low', 'expiring'])) {
    $stockFilter = '';
}

/* ===================== SMALL VIEW HELPERS ===================== */

// URL for a tab that keeps the date range.
$tabUrl = function (string $tabKey) use ($from, $to): string {
    $query = ['tab' => $tabKey];
    if ($from !== '') { $query['from'] = $from; }
    if ($to !== '')   { $query['to'] = $to; }
    return url('reports/?' . http_build_query($query));
};

// Coloured badge comparing a price with an earlier/usual price.
$changeBadge = function ($current, $previous): string {
    if ($current === null || $previous === null || (float) $previous <= 0) {
        return '<span class="badge text-bg-light border">No earlier price</span>';
    }
    $current  = (float) $current;
    $previous = (float) $previous;
    $percent  = (($current - $previous) / $previous) * 100;

    if (abs($percent) < 0.005) {
        return '<span class="badge text-bg-secondary">&#9644; No change</span>';
    }
    if ($percent > 0) {
        return '<span class="badge text-bg-danger">&#9650; +' . e(number_format($percent, 1)) . '%</span>';
    }
    return '<span class="badge text-bg-success">&#9660; ' . e(number_format($percent, 1)) . '%</span>';
};

$storeTypeLabel = function (?string $type) use ($storeTypes): string {
    return $storeTypes[$type] ?? ucfirst((string) $type);
};

/* ===================== DATA HOLDERS ===================== */

$purchases = [];
$purchaseTotals = ['purchase_count' => 0, 'actual_total' => 0, 'estimated_total' => 0];
$purchaseByStoreType = [];

$expenses = [];
$expenseTotals = ['expense_count' => 0, 'total_amount' => 0, 'purchase_total' => 0, 'manual_total' => 0];
$budgetSummary = [];
$budgetOptions = [];

$priceSummary = [];
$priceByStore = [];
$priceRecords = [];
$priceProducts = [];

$pantryItems = [];
$pantryTotals = ['total_items' => 0, 'out_count' => 0, 'low_count' => 0, 'expired_count' => 0, 'expiring_count' => 0];
$pantryProducts = [];

/* =====================================================================
   1. PURCHASES
   ===================================================================== */

if ($tab === 'purchases') {
    try {
        $where  = ' WHERE pu.household_id = :household_id';
        $params = [':household_id' => $householdId];
        if ($from !== '') {
            $where .= ' AND pu.purchase_date >= :from_date';
            $params[':from_date'] = $from;
        }
        if ($to !== '') {
            $where .= ' AND pu.purchase_date <= :to_date';
            $params[':to_date'] = $to;
        }

        // Estimated = planned quantity x estimated unit price of the list's priced items.
        $estimateSql = '(SELECT COALESCE(SUM(gi.planned_qty * gi.estimated_price), 0)
                           FROM grocery_list_items gi
                          WHERE gi.list_id = pu.list_id
                            AND gi.estimated_price IS NOT NULL)';

        $stmt = $pdo->prepare(
            "SELECT pu.purchase_id, pu.purchase_date, pu.store_name, pu.store_type,
                    pu.total_amount, pu.confirmed_at,
                    l.list_name,
                    u.full_name AS shopper_name,
                    $estimateSql AS estimated_total,
                    (SELECT COUNT(*) FROM grocery_list_items gu
                      WHERE gu.list_id = pu.list_id
                        AND gu.estimated_price IS NULL) AS unpriced_count
               FROM purchases pu
               JOIN grocery_lists l
                 ON l.list_id = pu.list_id AND l.household_id = pu.household_id
               JOIN users u ON u.user_id = pu.shopper_id
             $where
              ORDER BY pu.purchase_date DESC, pu.purchase_id DESC"
        );
        $stmt->execute($params);
        $purchases = $stmt->fetchAll();

        // Totals with SQL aggregation.
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS purchase_count,
                    COALESCE(SUM(t.total_amount), 0) AS actual_total,
                    COALESCE(SUM(t.estimated_total), 0) AS estimated_total
               FROM (
                    SELECT pu.total_amount, $estimateSql AS estimated_total
                      FROM purchases pu
                    $where
               ) t"
        );
        $stmt->execute($params);
        $purchaseTotals = $stmt->fetch() ?: $purchaseTotals;

        // Spending per store type.
        $stmt = $pdo->prepare(
            "SELECT pu.store_type,
                    COUNT(*) AS purchase_count,
                    SUM(pu.total_amount) AS total_amount,
                    AVG(pu.total_amount) AS average_amount
               FROM purchases pu
             $where
              GROUP BY pu.store_type
              ORDER BY total_amount DESC"
        );
        $stmt->execute($params);
        $purchaseByStoreType = $stmt->fetchAll();

    } catch (PDOException $ex) {
        log_exception($ex, 'reports: purchases');
        flash_error('The purchase report could not be loaded.');
    }
}

/* =====================================================================
   2. EXPENSES + BUDGET VS ACTUAL
   ===================================================================== */

if ($tab === 'expenses') {
    try {
        // Budgets for the filter dropdown.
        $stmt = $pdo->prepare(
            'SELECT budget_id, budget_name FROM budgets
              WHERE household_id = :household_id
              ORDER BY budget_name'
        );
        $stmt->execute([':household_id' => $householdId]);
        $budgetOptions = $stmt->fetchAll();

        $where  = ' WHERE e.household_id = :household_id';
        $params = [':household_id' => $householdId];
        if ($budgetFilter !== null) {
            $where .= ' AND e.budget_id = :budget_id';
            $params[':budget_id'] = $budgetFilter;
        }
        if ($from !== '') {
            $where .= ' AND e.expense_date >= :from_date';
            $params[':from_date'] = $from;
        }
        if ($to !== '') {
            $where .= ' AND e.expense_date <= :to_date';
            $params[':to_date'] = $to;
        }

        $stmt = $pdo->prepare(
            "SELECT e.expense_id, e.expense_date, e.amount, e.source, e.purchase_id,
                    COALESCE(e.description,
                             CONCAT('Grocery purchase at ', pu.store_name)) AS description,
                    b.budget_name,
                    u.full_name AS recorded_by_name
               FROM expenses e
               JOIN budgets b
                 ON b.budget_id = e.budget_id AND b.household_id = e.household_id
               JOIN users u ON u.user_id = e.recorded_by
               LEFT JOIN purchases pu ON pu.purchase_id = e.purchase_id
             $where
              ORDER BY e.expense_date DESC, e.expense_id DESC"
        );
        $stmt->execute($params);
        $expenses = $stmt->fetchAll();

        // Totals with SQL aggregation.
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS expense_count,
                    COALESCE(SUM(e.amount), 0) AS total_amount,
                    COALESCE(SUM(CASE WHEN e.source = 'purchase' THEN e.amount ELSE 0 END), 0) AS purchase_total,
                    COALESCE(SUM(CASE WHEN e.source = 'manual'   THEN e.amount ELSE 0 END), 0) AS manual_total
               FROM expenses e
             $where"
        );
        $stmt->execute($params);
        $expenseTotals = $stmt->fetch() ?: $expenseTotals;

        // Budget vs actual (all expenses of each budget, not the date filter).
        $budgetWhere  = ' WHERE b.household_id = :household_id';
        $budgetParams = [':household_id' => $householdId];
        if ($budgetFilter !== null) {
            $budgetWhere .= ' AND b.budget_id = :budget_id';
            $budgetParams[':budget_id'] = $budgetFilter;
        }

        $stmt = $pdo->prepare(
            "SELECT b.budget_id, b.budget_name, b.period_type, b.amount,
                    b.period_start, b.period_end, b.status,
                    (SELECT COALESCE(SUM(e.amount), 0)
                       FROM expenses e
                      WHERE e.budget_id = b.budget_id
                        AND e.household_id = b.household_id) AS actual_spent,
                    (SELECT COALESCE(SUM(gi.planned_qty * gi.estimated_price), 0)
                       FROM grocery_lists gl
                       JOIN grocery_list_items gi ON gi.list_id = gl.list_id
                      WHERE gl.budget_id = b.budget_id
                        AND gl.household_id = b.household_id
                        AND gl.status IN ('draft', 'ready')
                        AND gi.estimated_price IS NOT NULL) AS open_planned
               FROM budgets b
             $budgetWhere
              ORDER BY CASE WHEN b.status = 'active' THEN 0 ELSE 1 END,
                       b.period_start DESC, b.budget_name"
        );
        $stmt->execute($budgetParams);
        $budgetSummary = $stmt->fetchAll();

    } catch (PDOException $ex) {
        log_exception($ex, 'reports: expenses');
        flash_error('The expense report could not be loaded.');
    }
}

/* =====================================================================
   3. PRICE HISTORY
   price_history has no household_id: it is scoped through products.
   ===================================================================== */

if ($tab === 'prices') {
    /*
     * Builds the same filter for any price_history alias. Each call gets
     * its own placeholder names because real prepared statements
     * (ATTR_EMULATE_PREPARES = false) cannot reuse a named placeholder.
     */
    $priceFilter = function (string $alias, string $suffix) use ($storeTypeFilter, $from, $toExclusive): array {
        $sql    = '';
        $params = [];
        if ($storeTypeFilter !== '') {
            $sql .= " AND $alias.store_type = :store_type_$suffix";
            $params[":store_type_$suffix"] = $storeTypeFilter;
        }
        if ($from !== '') {
            $sql .= " AND $alias.recorded_at >= :from_$suffix";
            $params[":from_$suffix"] = $from . ' 00:00:00';
        }
        if ($toExclusive !== '') {
            $sql .= " AND $alias.recorded_at < :to_$suffix";
            $params[":to_$suffix"] = $toExclusive . ' 00:00:00';
        }
        return [$sql, $params];
    };

    try {
        // Products that have at least one recorded price (filter dropdown).
        $stmt = $pdo->prepare(
            'SELECT DISTINCT p.product_id, p.product_name, p.default_unit
               FROM products p
               JOIN price_history ph ON ph.product_id = p.product_id
              WHERE p.household_id = :household_id
              ORDER BY p.product_name'
        );
        $stmt->execute([':household_id' => $householdId]);
        $priceProducts = $stmt->fetchAll();

        /* ---------- Summary per product ---------- */
        [$mainSql, $mainParams]       = $priceFilter('ph', 'main');
        [$latestSql, $latestParams]   = $priceFilter('x1', 'latest');
        [$prevSql, $prevParams]       = $priceFilter('x2', 'prev');
        [$lowSql, $lowParams]         = $priceFilter('x3', 'low');
        [$highSql, $highParams]       = $priceFilter('x4', 'high');

        $productSql = '';
        $productParams = [];
        if ($productFilter !== null) {
            $productSql = ' AND p.product_id = :product_id';
            $productParams[':product_id'] = $productFilter;
        }

        $stmt = $pdo->prepare(
            "SELECT p.product_id, p.product_name, p.default_unit,
                    COUNT(ph.price_id)   AS record_count,
                    MIN(ph.unit_price)   AS lowest_price,
                    MAX(ph.unit_price)   AS highest_price,
                    AVG(ph.unit_price)   AS average_price,
                    MAX(ph.recorded_at)  AS last_recorded,
                    (SELECT x1.unit_price FROM price_history x1
                      WHERE x1.product_id = p.product_id $latestSql
                      ORDER BY x1.recorded_at DESC, x1.price_id DESC
                      LIMIT 1) AS latest_price,
                    (SELECT x2.unit_price FROM price_history x2
                      WHERE x2.product_id = p.product_id $prevSql
                      ORDER BY x2.recorded_at DESC, x2.price_id DESC
                      LIMIT 1 OFFSET 1) AS previous_price,
                    (SELECT x3.store_name FROM price_history x3
                      WHERE x3.product_id = p.product_id $lowSql
                      ORDER BY x3.unit_price ASC, x3.recorded_at DESC
                      LIMIT 1) AS lowest_store,
                    (SELECT x4.store_name FROM price_history x4
                      WHERE x4.product_id = p.product_id $highSql
                      ORDER BY x4.unit_price DESC, x4.recorded_at DESC
                      LIMIT 1) AS highest_store
               FROM products p
               JOIN price_history ph ON ph.product_id = p.product_id
              WHERE p.household_id = :household_id
                    $productSql $mainSql
              GROUP BY p.product_id, p.product_name, p.default_unit
              ORDER BY p.product_name"
        );
        $stmt->execute(
            [':household_id' => $householdId]
            + $productParams + $mainParams + $latestParams + $prevParams + $lowParams + $highParams
        );
        $priceSummary = $stmt->fetchAll();

        /* ---------- Store comparison (only when one product is selected) ---------- */
        if ($productFilter !== null) {
            [$storeSql, $storeParams] = $priceFilter('ph', 'store');
            $stmt = $pdo->prepare(
                "SELECT ph.store_name, ph.store_type,
                        COUNT(*)            AS record_count,
                        MIN(ph.unit_price)  AS lowest_price,
                        AVG(ph.unit_price)  AS average_price,
                        MAX(ph.unit_price)  AS highest_price,
                        MAX(ph.recorded_at) AS last_recorded
                   FROM price_history ph
                   JOIN products p ON p.product_id = ph.product_id
                  WHERE p.household_id = :household_id
                    AND ph.product_id = :product_id
                        $storeSql
                  GROUP BY ph.store_name, ph.store_type
                  ORDER BY average_price ASC, ph.store_name"
            );
            $stmt->execute([':household_id' => $householdId, ':product_id' => $productFilter] + $storeParams);
            $priceByStore = $stmt->fetchAll();
        }

        /* ---------- Individual price records ---------- */
        [$recSql, $recParams] = $priceFilter('ph', 'rec');
        $stmt = $pdo->prepare(
            "SELECT ph.price_id, ph.product_id, ph.store_name, ph.store_type,
                    ph.unit_price, ph.source, ph.recorded_at,
                    p.product_name, p.default_unit,
                    (SELECT xp.unit_price FROM price_history xp
                      WHERE xp.product_id = ph.product_id
                        AND (xp.recorded_at < ph.recorded_at
                             OR (xp.recorded_at = ph.recorded_at AND xp.price_id < ph.price_id))
                      ORDER BY xp.recorded_at DESC, xp.price_id DESC
                      LIMIT 1) AS previous_price
               FROM price_history ph
               JOIN products p ON p.product_id = ph.product_id
              WHERE p.household_id = :household_id
                    $productSql $recSql
              ORDER BY ph.recorded_at DESC, ph.price_id DESC
              LIMIT 200"
        );
        $stmt->execute([':household_id' => $householdId] + $productParams + $recParams);
        $priceRecords = $stmt->fetchAll();

    } catch (PDOException $ex) {
        log_exception($ex, 'reports: price history');
        flash_error('The price history could not be loaded.');
    }
}

/* =====================================================================
   4. PANTRY INVENTORY
   ===================================================================== */

if ($tab === 'pantry') {
    try {
        $where  = ' WHERE pa.household_id = :household_id';
        $params = [':household_id' => $householdId];
        if ($locationFilter !== '') {
            $where .= ' AND pa.storage_location = :location';
            $params[':location'] = $locationFilter;
        }
        if ($stockFilter === 'low') {
            $where .= ' AND (pa.quantity = 0 OR (pa.reorder_level > 0 AND pa.quantity <= pa.reorder_level))';
        } elseif ($stockFilter === 'expiring') {
            $where .= ' AND pa.expiry_date IS NOT NULL AND pa.expiry_date <= CURDATE() + INTERVAL 7 DAY';
        }

        $stmt = $pdo->prepare(
            "SELECT pa.pantry_id, pa.product_id, pa.quantity, pa.storage_location,
                    pa.expiry_date, pa.reorder_level, pa.last_updated,
                    p.product_name, p.default_unit, p.is_active,
                    c.category_name,
                    DATEDIFF(pa.expiry_date, CURDATE()) AS days_to_expiry,
                    (SELECT AVG(x1.unit_price) FROM price_history x1
                      WHERE x1.product_id = pa.product_id) AS usual_price,
                    (SELECT x2.unit_price FROM price_history x2
                      WHERE x2.product_id = pa.product_id
                      ORDER BY x2.unit_price ASC, x2.recorded_at DESC
                      LIMIT 1) AS lowest_price,
                    (SELECT x3.store_name FROM price_history x3
                      WHERE x3.product_id = pa.product_id
                      ORDER BY x3.unit_price ASC, x3.recorded_at DESC
                      LIMIT 1) AS lowest_store
               FROM pantry_items pa
               JOIN products p
                 ON p.product_id = pa.product_id AND p.household_id = pa.household_id
               JOIN categories c ON c.category_id = p.category_id
             $where
              ORDER BY CASE
                         WHEN pa.quantity = 0 THEN 0
                         WHEN pa.reorder_level > 0 AND pa.quantity <= pa.reorder_level THEN 1
                         ELSE 2
                       END,
                       p.product_name"
        );
        $stmt->execute($params);
        $pantryItems = $stmt->fetchAll();

        // Summary counts with SQL aggregation (whole pantry, not filtered).
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS total_items,
                    COALESCE(SUM(CASE WHEN quantity = 0 THEN 1 ELSE 0 END), 0) AS out_count,
                    COALESCE(SUM(CASE WHEN quantity > 0 AND reorder_level > 0
                                       AND quantity <= reorder_level THEN 1 ELSE 0 END), 0) AS low_count,
                    COALESCE(SUM(CASE WHEN expiry_date IS NOT NULL
                                       AND expiry_date < CURDATE() THEN 1 ELSE 0 END), 0) AS expired_count,
                    COALESCE(SUM(CASE WHEN expiry_date >= CURDATE()
                                       AND expiry_date <= CURDATE() + INTERVAL 7 DAY THEN 1 ELSE 0 END), 0) AS expiring_count
               FROM pantry_items
              WHERE household_id = :household_id"
        );
        $stmt->execute([':household_id' => $householdId]);
        $pantryTotals = $stmt->fetch() ?: $pantryTotals;

        // Products for the "Add pantry item" form (owner only).
        if ($isOwner) {
            $stmt = $pdo->prepare(
                'SELECT p.product_id, p.product_name, p.default_unit,
                        pa.quantity AS pantry_qty
                   FROM products p
                   LEFT JOIN pantry_items pa
                     ON pa.product_id = p.product_id AND pa.household_id = p.household_id
                  WHERE p.household_id = :household_id AND p.is_active = 1
                  ORDER BY p.product_name'
            );
            $stmt->execute([':household_id' => $householdId]);
            $pantryProducts = $stmt->fetchAll();
        }

    } catch (PDOException $ex) {
        log_exception($ex, 'reports: pantry');
        flash_error('The pantry inventory could not be loaded.');
    }
}

/* ===================== PAGE DISPLAY ===================== */

$pageTitle = 'Reports';
$activeNav = 'reports';

require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Reports &amp; Pantry</h1>
        <p class="text-muted mb-0">
            Spending, price history and pantry stock for <?= e($household['household_name']) ?>.
        </p>
    </div>
    <div><?= status_badge($role) ?></div>
</div>

<!-- ===================== TABS ===================== -->
<ul class="nav nav-tabs mb-4">
    <?php foreach ($tabs as $key => $label): ?>
        <li class="nav-item">
            <a class="nav-link<?= $tab === $key ? ' active' : '' ?>"
               <?= $tab === $key ? 'aria-current="page"' : '' ?>
               href="<?= e($tabUrl($key)) ?>"><?= e($label) ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($tab !== 'pantry'): ?>
<!-- ===================== FILTERS ===================== -->
<div class="card mb-4">
    <div class="card-body p-3">
        <form method="get" action="<?= e(url('reports/')) ?>" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">

            <div class="col-sm-6 col-md-2">
                <label for="from" class="form-label">From</label>
                <input type="date" class="form-control" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="col-sm-6 col-md-2">
                <label for="to" class="form-label">To</label>
                <input type="date" class="form-control" id="to" name="to" value="<?= e($to) ?>">
            </div>

            <?php if ($tab === 'expenses'): ?>
                <div class="col-md-4">
                    <label for="budget_id" class="form-label">Budget</label>
                    <select class="form-select" id="budget_id" name="budget_id">
                        <option value="">All budgets</option>
                        <?php foreach ($budgetOptions as $option): ?>
                            <option value="<?= e($option['budget_id']) ?>"
                                <?= selected_attr($budgetFilter, $option['budget_id']) ?>>
                                <?= e($option['budget_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($tab === 'prices'): ?>
                <div class="col-md-3">
                    <label for="product_id" class="form-label">Product</label>
                    <select class="form-select" id="product_id" name="product_id">
                        <option value="">All products</option>
                        <?php foreach ($priceProducts as $option): ?>
                            <option value="<?= e($option['product_id']) ?>"
                                <?= selected_attr($productFilter, $option['product_id']) ?>>
                                <?= e($option['product_name']) ?> (<?= e($option['default_unit']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="store_type" class="form-label">Store type</label>
                    <select class="form-select" id="store_type" name="store_type">
                        <option value="">All types</option>
                        <?php foreach ($storeTypes as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= selected_attr($storeTypeFilter, $value) ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a class="btn btn-outline-secondary" href="<?= e(url('reports/?tab=' . $tab)) ?>">Reset</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>


<?php if ($tab === 'purchases'): ?>
<!-- =====================================================================
     1. PURCHASES
     ===================================================================== -->
<?php
    $actualTotal    = (float) $purchaseTotals['actual_total'];
    $estimatedTotal = (float) $purchaseTotals['estimated_total'];
    $difference     = $actualTotal - $estimatedTotal;
?>
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Confirmed Purchases</div>
            <div class="fs-4 fw-semibold"><?= e((string) $purchaseTotals['purchase_count']) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Estimated (planned)</div>
            <div class="fs-4 fw-semibold"><?= e(format_money($estimatedTotal)) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Actual Spent</div>
            <div class="fs-4 fw-semibold"><?= e(format_money($actualTotal)) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Actual vs Estimate</div>
            <div class="fs-4 fw-semibold <?= $difference > 0 ? 'text-danger' : 'text-success' ?>">
                <?= $difference > 0 ? '+' : '' ?><?= e(format_money($difference)) ?>
            </div>
            <div class="small text-muted"><?= $difference > 0 ? 'Spent more than planned' : 'Within the plan' ?></div>
        </div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Purchase History</h2>

        <?php if (!$purchases): ?>
            <div class="text-center py-5">
                <h3 class="h6">No confirmed purchases yet</h3>
                <p class="text-muted mb-0">Purchases appear here after a shopper confirms a ready grocery list.</p>
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>List</th>
                        <th>Shopper</th>
                        <th>Store</th>
                        <th>Store Type</th>
                        <th class="text-end">Estimated</th>
                        <th class="text-end">Actual Total</th>
                        <th class="text-end">Difference</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($purchases as $purchase): ?>
                    <?php $rowDiff = (float) $purchase['total_amount'] - (float) $purchase['estimated_total']; ?>
                    <tr>
                        <td class="text-nowrap"><?= e(format_date($purchase['purchase_date'])) ?></td>
                        <td class="fw-semibold"><?= e($purchase['list_name']) ?></td>
                        <td><?= e($purchase['shopper_name']) ?></td>
                        <td><?= e($purchase['store_name']) ?></td>
                        <td><?= e($storeTypeLabel($purchase['store_type'])) ?></td>
                        <td class="money">
                            <?= e(format_money($purchase['estimated_total'])) ?>
                            <?php if ((int) $purchase['unpriced_count'] > 0): ?>
                                <div class="small text-muted"><?= e((string) $purchase['unpriced_count']) ?> unpriced</div>
                            <?php endif; ?>
                        </td>
                        <td class="money fw-semibold"><?= e(format_money($purchase['total_amount'])) ?></td>
                        <td class="money <?= $rowDiff > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= $rowDiff > 0 ? '+' : '' ?><?= e(format_money($rowDiff)) ?>
                        </td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-primary"
                               href="<?= e(url('reports/purchase.php?id=' . (int) $purchase['purchase_id'])) ?>">Details</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="5" class="text-end">Totals</td>
                        <td class="money"><?= e(format_money($estimatedTotal)) ?></td>
                        <td class="money"><?= e(format_money($actualTotal)) ?></td>
                        <td class="money <?= $difference > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= $difference > 0 ? '+' : '' ?><?= e(format_money($difference)) ?>
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($purchaseByStoreType): ?>
<div class="card">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Spending by Store Type</h2>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Store Type</th><th>Purchases</th><th class="text-end">Total</th><th class="text-end">Average per Trip</th></tr></thead>
                <tbody>
                <?php foreach ($purchaseByStoreType as $row): ?>
                    <tr>
                        <td><?= e($storeTypeLabel($row['store_type'])) ?></td>
                        <td><?= e((string) $row['purchase_count']) ?></td>
                        <td class="money"><?= e(format_money($row['total_amount'])) ?></td>
                        <td class="money"><?= e(format_money($row['average_amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>


<?php if ($tab === 'expenses'): ?>
<!-- =====================================================================
     2. EXPENSES
     ===================================================================== -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Expenses Recorded</div>
            <div class="fs-4 fw-semibold"><?= e((string) $expenseTotals['expense_count']) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Total Expenses</div>
            <div class="fs-4 fw-semibold"><?= e(format_money($expenseTotals['total_amount'])) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">From Purchases</div>
            <div class="fs-4 fw-semibold"><?= e(format_money($expenseTotals['purchase_total'])) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Manual Expenses</div>
            <div class="fs-4 fw-semibold"><?= e(format_money($expenseTotals['manual_total'])) ?></div>
        </div></div>
    </div>
</div>

<!-- Budget vs actual -->
<div class="card mb-4">
    <div class="card-body p-4">
        <h2 class="h5 mb-1">Budget vs Actual Spending</h2>
        <p class="text-muted small">
            Actual = all expenses charged to the budget. Planned = estimated totals of its draft and ready lists.
        </p>

        <?php if (!$budgetSummary): ?>
            <p class="text-muted mb-0">No budgets found.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Budget</th>
                        <th>Coverage</th>
                        <th class="text-end">Budget</th>
                        <th class="text-end">Actual Spent</th>
                        <th class="text-end">Remaining</th>
                        <th class="text-end">Planned (open lists)</th>
                        <th style="min-width:160px">Used</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($budgetSummary as $budget): ?>
                    <?php
                    $amount    = (float) $budget['amount'];
                    $spent     = (float) $budget['actual_spent'];
                    $planned   = (float) $budget['open_planned'];
                    $remaining = $amount - $spent;
                    $usedPct   = $amount > 0 ? ($spent / $amount) * 100 : 0;
                    $barClass  = $usedPct > 100 ? 'bg-danger' : ($usedPct >= 80 ? 'bg-warning' : 'bg-success');
                    ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($budget['budget_name']) ?></div>
                            <?= status_badge($budget['status']) ?>
                        </td>
                        <td class="small">
                            <?= e(format_date($budget['period_start'])) ?> <span class="text-muted">to</span>
                            <?= e(format_date($budget['period_end'])) ?>
                        </td>
                        <td class="money"><?= e(format_money($amount)) ?></td>
                        <td class="money fw-semibold"><?= e(format_money($spent)) ?></td>
                        <td class="money <?= $remaining < 0 ? 'text-danger fw-semibold' : '' ?>">
                            <?= e(format_money($remaining)) ?>
                            <?php if ($remaining < 0): ?><div class="small">Over budget</div><?php endif; ?>
                        </td>
                        <td class="money">
                            <?= e(format_money($planned)) ?>
                            <?php if ($planned > $remaining): ?>
                                <div class="small text-danger">Exceeds what is left</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="progress" role="progressbar" aria-label="Budget used"
                                 aria-valuenow="<?= e(number_format(min($usedPct, 100), 0)) ?>" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar <?= $barClass ?>" style="width: <?= e(number_format(min($usedPct, 100), 2, '.', '')) ?>%"></div>
                            </div>
                            <div class="small text-muted mt-1"><?= e(number_format($usedPct, 1)) ?>% used</div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Expense log -->
<div class="card">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Expense Log</h2>

        <?php if (!$expenses): ?>
            <div class="text-center py-5">
                <h3 class="h6">No expenses found</h3>
                <p class="text-muted mb-0">Expenses are recorded when purchases are confirmed or added manually.</p>
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Description</th>
                        <th>Budget</th>
                        <th>Source</th>
                        <th>Recorded By</th>
                        <th class="text-end">Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($expenses as $expense): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(format_date($expense['expense_date'])) ?></td>
                        <td>
                            <?= e($expense['description']) ?>
                            <?php if ($expense['purchase_id'] !== null): ?>
                                <a class="small ms-1"
                                   href="<?= e(url('reports/purchase.php?id=' . (int) $expense['purchase_id'])) ?>">View purchase</a>
                            <?php endif; ?>
                        </td>
                        <td><?= e($expense['budget_name']) ?></td>
                        <td>
                            <span class="badge <?= $expense['source'] === 'purchase' ? 'text-bg-primary' : 'text-bg-info' ?>">
                                <?= e(ucfirst($expense['source'])) ?>
                            </span>
                        </td>
                        <td><?= e($expense['recorded_by_name']) ?></td>
                        <td class="money fw-semibold"><?= e(format_money($expense['amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="5" class="text-end">Total</td>
                        <td class="money"><?= e(format_money($expenseTotals['total_amount'])) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>


<?php if ($tab === 'prices'): ?>
<!-- =====================================================================
     3. PRICE HISTORY
     ===================================================================== -->
<div class="card mb-4">
    <div class="card-body p-4">
        <h2 class="h5 mb-1">Price Summary by Product</h2>
        <p class="text-muted small">
            Usual price is the average of the recorded prices. The trend compares the latest price with the one before it.
        </p>

        <?php if (!$priceSummary): ?>
            <div class="text-center py-5">
                <h3 class="h6">No price history yet</h3>
                <p class="text-muted mb-0">Prices are recorded automatically when purchases are confirmed.</p>
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="text-end">Lowest</th>
                        <th class="text-end">Usual (avg)</th>
                        <th class="text-end">Highest</th>
                        <th class="text-end">Latest</th>
                        <th>Trend</th>
                        <th>Records</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($priceSummary as $row): ?>
                    <tr>
                        <td>
                            <a class="fw-semibold text-decoration-none"
                               href="<?= e(url('reports/?' . http_build_query(array_filter([
                                   'tab' => 'prices', 'product_id' => $row['product_id'],
                                   'store_type' => $storeTypeFilter, 'from' => $from, 'to' => $to,
                               ])))) ?>"><?= e($row['product_name']) ?></a>
                            <div class="small text-muted">per <?= e($row['default_unit']) ?></div>
                        </td>
                        <td class="money">
                            <span class="text-success fw-semibold"><?= e(format_money($row['lowest_price'])) ?></span>
                            <div class="small text-muted"><?= e($row['lowest_store']) ?></div>
                        </td>
                        <td class="money"><?= e(format_money($row['average_price'])) ?></td>
                        <td class="money">
                            <span class="text-danger"><?= e(format_money($row['highest_price'])) ?></span>
                            <div class="small text-muted"><?= e($row['highest_store']) ?></div>
                        </td>
                        <td class="money fw-semibold"><?= e(format_money($row['latest_price'])) ?></td>
                        <td>
                            <?= $changeBadge($row['latest_price'], $row['previous_price']) ?>
                            <?php if ($row['latest_price'] !== null && (float) $row['latest_price'] > (float) $row['average_price'] + 0.004): ?>
                                <div><span class="badge text-bg-warning mt-1">Above usual</span></div>
                            <?php endif; ?>
                        </td>
                        <td class="small text-muted">
                            <?= e((string) $row['record_count']) ?><br>
                            Last: <?= e(format_date($row['last_recorded'])) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($productFilter !== null && $priceByStore): ?>
<div class="card mb-4">
    <div class="card-body p-4">
        <h2 class="h5 mb-1">Store Comparison</h2>
        <p class="text-muted small">Stores sorted from cheapest to most expensive average price.</p>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Store</th><th>Type</th>
                        <th class="text-end">Lowest</th><th class="text-end">Average</th><th class="text-end">Highest</th>
                        <th>Records</th><th>Last Recorded</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($priceByStore as $index => $store): ?>
                    <tr<?= $index === 0 ? ' class="table-success"' : '' ?>>
                        <td class="fw-semibold">
                            <?= e($store['store_name']) ?>
                            <?php if ($index === 0 && count($priceByStore) > 1): ?>
                                <span class="badge text-bg-success ms-1">Cheapest</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($storeTypeLabel($store['store_type'])) ?></td>
                        <td class="money"><?= e(format_money($store['lowest_price'])) ?></td>
                        <td class="money fw-semibold"><?= e(format_money($store['average_price'])) ?></td>
                        <td class="money"><?= e(format_money($store['highest_price'])) ?></td>
                        <td><?= e((string) $store['record_count']) ?></td>
                        <td class="small"><?= e(format_date($store['last_recorded'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 mb-0">Price Records</h2>
            <span class="small text-muted">Latest 200 records</span>
        </div>

        <?php if (!$priceRecords): ?>
            <p class="text-muted mb-0">No price records match the filters.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Date Recorded</th>
                        <th>Product</th>
                        <th>Store</th>
                        <th>Store Type</th>
                        <th class="text-end">Unit Price</th>
                        <th>vs Previous Record</th>
                        <th>Source</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($priceRecords as $record): ?>
                    <tr>
                        <td class="text-nowrap small"><?= e(format_datetime($record['recorded_at'])) ?></td>
                        <td class="fw-semibold"><?= e($record['product_name']) ?> <span class="small text-muted fw-normal">/ <?= e($record['default_unit']) ?></span></td>
                        <td><?= e($record['store_name']) ?></td>
                        <td><?= e($storeTypeLabel($record['store_type'])) ?></td>
                        <td class="money fw-semibold"><?= e(format_money($record['unit_price'])) ?></td>
                        <td><?= $changeBadge($record['unit_price'], $record['previous_price']) ?></td>
                        <td><span class="badge text-bg-light border"><?= e(ucfirst($record['source'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>


<?php if ($tab === 'pantry'): ?>
<!-- =====================================================================
     4. PANTRY INVENTORY
     ===================================================================== -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Items in Pantry</div>
            <div class="fs-4 fw-semibold"><?= e((string) $pantryTotals['total_items']) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Out of Stock</div>
            <div class="fs-4 fw-semibold <?= (int) $pantryTotals['out_count'] > 0 ? 'text-danger' : '' ?>"><?= e((string) $pantryTotals['out_count']) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Low Stock</div>
            <div class="fs-4 fw-semibold <?= (int) $pantryTotals['low_count'] > 0 ? 'text-warning' : '' ?>"><?= e((string) $pantryTotals['low_count']) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Expiring in 7 Days</div>
            <div class="fs-4 fw-semibold <?= (int) $pantryTotals['expiring_count'] > 0 ? 'text-warning' : '' ?>"><?= e((string) $pantryTotals['expiring_count']) ?></div>
        </div></div>
    </div>
    <div class="col-12 col-md">
        <div class="card h-100"><div class="card-body">
            <div class="small text-muted">Expired</div>
            <div class="fs-4 fw-semibold <?= (int) $pantryTotals['expired_count'] > 0 ? 'text-danger' : '' ?>"><?= e((string) $pantryTotals['expired_count']) ?></div>
        </div></div>
    </div>
</div>

<?php if ($isOwner): ?>
<!-- Add pantry item -->
<div class="card mb-4">
    <div class="card-body p-4">
        <h2 class="h5">Add Pantry Item</h2>
        <p class="text-muted small">
            Each product can appear once in the pantry. Products you already have are marked and cannot be added again;
            update their quantity below instead.
        </p>

        <?php if (!$pantryProducts): ?>
            <p class="text-muted mb-0">There are no active products in your household catalog yet.</p>
        <?php else: ?>
        <form method="post" action="<?= e(url('reports/process.php')) ?>" data-single-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="pantry_product_id" class="form-label">Product</label>
                    <select class="form-select" id="pantry_product_id" name="product_id" required>
                        <option value="">Select a product</option>
                        <?php foreach ($pantryProducts as $product): ?>
                            <?php $alreadyHave = $product['pantry_qty'] !== null; ?>
                            <option value="<?= e($product['product_id']) ?>"
                                <?= $alreadyHave ? 'disabled' : '' ?>
                                <?= selected_attr(old('product_id'), $product['product_id']) ?>>
                                <?= e($product['product_name']) ?> (<?= e($product['default_unit']) ?>)
                                <?php if ($alreadyHave): ?>
                                    &mdash; already in pantry: <?= e(format_qty($product['pantry_qty'])) ?> <?= e($product['default_unit']) ?>
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="pantry_quantity" class="form-label">Quantity</label>
                    <input class="form-control" type="number" id="pantry_quantity" name="quantity"
                           min="0" max="99999999.99" step="0.01" value="<?= e(old('quantity', '1')) ?>" required>
                </div>
                <div class="col-md-2">
                    <label for="pantry_location" class="form-label">Storage</label>
                    <select class="form-select" id="pantry_location" name="storage_location" required>
                        <?php foreach ($storageLocations as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= selected_attr(old('storage_location', 'pantry'), $value) ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="pantry_expiry" class="form-label">Expiry Date</label>
                    <input class="form-control" type="date" id="pantry_expiry" name="expiry_date" value="<?= e(old('expiry_date')) ?>">
                </div>
                <div class="col-md-2">
                    <label for="pantry_reorder" class="form-label">Reorder Level</label>
                    <input class="form-control" type="number" id="pantry_reorder" name="reorder_level"
                           min="0" max="99999999.99" step="0.01" value="<?= e(old('reorder_level', '0')) ?>">
                </div>
            </div>
            <button class="btn btn-primary mt-3" type="submit">Add to Pantry</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php else: ?>
<div class="alert alert-info mb-4">
    You are viewing your household's pantry. Only the Household Owner can change pantry items.
</div>
<?php endif; ?>

<!-- Pantry filters -->
<div class="card mb-4">
    <div class="card-body p-3">
        <form method="get" action="<?= e(url('reports/')) ?>" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="pantry">
            <div class="col-md-3">
                <label for="location" class="form-label">Storage location</label>
                <select class="form-select" id="location" name="location">
                    <option value="">All locations</option>
                    <?php foreach ($storageLocations as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= selected_attr($locationFilter, $value) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="stock" class="form-label">Show</label>
                <select class="form-select" id="stock" name="stock">
                    <option value="">All items</option>
                    <option value="low" <?= selected_attr($stockFilter, 'low') ?>>Low or out of stock</option>
                    <option value="expiring" <?= selected_attr($stockFilter, 'expiring') ?>>Expired or expiring in 7 days</option>
                </select>
            </div>
            <div class="col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a class="btn btn-outline-secondary" href="<?= e(url('reports/?tab=pantry')) ?>">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Pantry table -->
<div class="card">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 mb-0">Pantry Inventory</h2>
            <span class="small text-muted"><?= count($pantryItems) ?> item<?= count($pantryItems) === 1 ? '' : 's' ?> shown</span>
        </div>

        <?php if (!$pantryItems): ?>
            <div class="text-center py-5">
                <h3 class="h6">No pantry items found</h3>
                <p class="text-muted mb-0">
                    Confirmed purchases add stock automatically<?= $isOwner ? ', or add items with the form above' : '' ?>.
                </p>
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Storage</th>
                        <th>Expiry Date</th>
                        <th>Reorder Level</th>
                        <th>Stock</th>
                        <th>Price Info</th>
                        <?php if ($isOwner): ?><th>Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($pantryItems as $item): ?>
                    <?php
                    $qty     = (float) $item['quantity'];
                    $reorder = (float) $item['reorder_level'];
                    $isOut   = $qty <= 0;
                    $isLow   = !$isOut && $reorder > 0 && $qty <= $reorder;
                    $days    = $item['days_to_expiry'] === null ? null : (int) $item['days_to_expiry'];
                    ?>
                    <tr class="<?= $isOut ? 'table-danger' : ($isLow ? 'table-warning' : '') ?>">
                        <td>
                            <div class="fw-semibold"><?= e($item['product_name']) ?></div>
                            <div class="small text-muted"><?= e($item['category_name']) ?></div>
                        </td>
                        <td class="text-nowrap fw-semibold"><?= e(format_qty($item['quantity'])) ?> <?= e($item['default_unit']) ?></td>
                        <td><?= e($storageLocations[$item['storage_location']] ?? $item['storage_location']) ?></td>
                        <td class="text-nowrap">
                            <?php if ($item['expiry_date'] === null): ?>
                                <span class="text-muted">None</span>
                            <?php else: ?>
                                <?= e(format_date($item['expiry_date'])) ?>
                                <?php if ($days < 0): ?>
                                    <div><span class="badge text-bg-danger">Expired</span></div>
                                <?php elseif ($days === 0): ?>
                                    <div><span class="badge text-bg-danger">Expires today</span></div>
                                <?php elseif ($days <= 7): ?>
                                    <div><span class="badge text-bg-warning">In <?= e((string) $days) ?> day<?= $days === 1 ? '' : 's' ?></span></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap"><?= e(format_qty($item['reorder_level'])) ?> <?= e($item['default_unit']) ?></td>
                        <td>
                            <?php if ($isOut): ?>
                                <span class="badge text-bg-danger">Out of stock</span>
                            <?php elseif ($isLow): ?>
                                <span class="badge text-bg-warning">Low stock</span>
                            <?php else: ?>
                                <span class="badge text-bg-success">In stock</span>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <?php if ($item['usual_price'] === null): ?>
                                <span class="text-muted">No price yet</span>
                            <?php else: ?>
                                Usual: <?= e(format_money($item['usual_price'])) ?><br>
                                Lowest: <?= e(format_money($item['lowest_price'])) ?>
                                <span class="text-muted">(<?= e($item['lowest_store']) ?>)</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($isOwner): ?>
                        <td>
                            <details>
                                <summary class="btn btn-sm btn-outline-primary">Edit</summary>
                                <form method="post" action="<?= e(url('reports/process.php')) ?>"
                                      class="border rounded p-3 mt-2 bg-light" style="min-width:240px">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="pantry_id" value="<?= e($item['pantry_id']) ?>">

                                    <label class="form-label" for="qty_<?= e($item['pantry_id']) ?>">Quantity (<?= e($item['default_unit']) ?>)</label>
                                    <input class="form-control form-control-sm mb-2" type="number" id="qty_<?= e($item['pantry_id']) ?>"
                                           name="quantity" min="0" max="99999999.99" step="0.01"
                                           value="<?= e($item['quantity']) ?>" required>

                                    <label class="form-label" for="loc_<?= e($item['pantry_id']) ?>">Storage Location</label>
                                    <select class="form-select form-select-sm mb-2" id="loc_<?= e($item['pantry_id']) ?>" name="storage_location" required>
                                        <?php foreach ($storageLocations as $value => $label): ?>
                                            <option value="<?= e($value) ?>" <?= selected_attr($item['storage_location'], $value) ?>><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>

                                    <label class="form-label" for="exp_<?= e($item['pantry_id']) ?>">Expiry Date</label>
                                    <input class="form-control form-control-sm mb-2" type="date" id="exp_<?= e($item['pantry_id']) ?>"
                                           name="expiry_date" value="<?= e($item['expiry_date']) ?>">
                                    <div class="form-text mt-0 mb-2">Leave blank if it does not expire.</div>

                                    <label class="form-label" for="reo_<?= e($item['pantry_id']) ?>">Reorder Level</label>
                                    <input class="form-control form-control-sm mb-2" type="number" id="reo_<?= e($item['pantry_id']) ?>"
                                           name="reorder_level" min="0" max="99999999.99" step="0.01"
                                           value="<?= e($item['reorder_level']) ?>" required>

                                    <button class="btn btn-primary btn-sm" type="submit">Save Changes</button>
                                </form>
                                <form method="post" action="<?= e(url('reports/process.php')) ?>" class="mt-2"
                                      data-confirm="Remove <?= e($item['product_name']) ?> from the pantry?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="pantry_id" value="<?= e($item['pantry_id']) ?>">
                                    <button class="btn btn-outline-danger btn-sm" type="submit">Remove from Pantry</button>
                                </form>
                            </details>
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
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
