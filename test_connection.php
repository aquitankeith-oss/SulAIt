<?php
/**
 * SulAIt! - test_connection.php
 * TEMPORARY Phase 3 test page. DELETE IT when the checks pass.
 * It proves: PDO connects, the schema exists, prepared statements and
 * exception handling work, sessions + CSRF + flash messages work.
 */
require_once __DIR__ . '/includes/bootstrap.php';

/* ---------- Handle the CSRF test buttons (POST) ---------- */
if (is_post_request()) {
    if (csrf_verify()) {
        flash_success('CSRF test PASSED: the submitted token was valid.');
    } else {
        flash_error('CSRF test REJECTED: the token was invalid. This is the CORRECT result for the bad-token button.');
    }
    redirect('test_connection.php');
}

/* ---------- Run the database checks ---------- */
$checks = [];   // each item: [label, passed (true/false), details]

// 1-3. Connection, charset, time zone
try {
    $info = $pdo->query(
        'SELECT VERSION() AS version, DATABASE() AS db_name,
                @@character_set_connection AS charset, @@time_zone AS tz'
    )->fetch();
    $checks[] = ['PDO connected to the database', true,
        'Server ' . $info['version'] . ' | database ' . $info['db_name']];
    $checks[] = ['Connection charset is utf8mb4', $info['charset'] === 'utf8mb4',
        'Charset: ' . $info['charset']];
    $checks[] = ['Session time zone is +08:00 (Philippines)', $info['tz'] === '+08:00',
        'Time zone: ' . $info['tz']];
} catch (PDOException $ex) {
    log_exception($ex, 'test_connection info');
    $checks[] = ['PDO connected to the database', false, $ex->getMessage()];
}

// 4. Exception error mode
$checks[] = ['PDO error mode is EXCEPTION',
    $pdo->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_EXCEPTION,
    'ATTR_ERRMODE = ' . $pdo->getAttribute(PDO::ATTR_ERRMODE)];

// 5. 13 tables exist
try {
    $tableCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
    )->fetchColumn();
    $checks[] = ['All 13 tables exist', $tableCount === 13, 'Tables found: ' . $tableCount];
} catch (PDOException $ex) {
    log_exception($ex, 'test_connection tables');
    $checks[] = ['All 13 tables exist', false, $ex->getMessage()];
}

// 6. 10 seeded categories
try {
    $categoryCount = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $checks[] = ['10 categories are seeded', $categoryCount === 10, 'Categories found: ' . $categoryCount];
} catch (PDOException $ex) {
    log_exception($ex, 'test_connection categories');
    $checks[] = ['10 categories are seeded', false, $ex->getMessage()];
}

// 7. Prepared statement with a placeholder
try {
    $stmt = $pdo->prepare('SELECT category_name FROM categories WHERE category_id = :id');
    $stmt->execute([':id' => 1]);
    $name = $stmt->fetchColumn();
    $checks[] = ['Prepared statement works', $name === 'Rice and Grains',
        'Category #1 = ' . ($name === false ? '(not found)' : $name)];
} catch (PDOException $ex) {
    log_exception($ex, 'test_connection prepared');
    $checks[] = ['Prepared statement works', false, $ex->getMessage()];
}

// 8. A deliberately wrong query must throw an exception we can catch
try {
    $pdo->query('SELECT * FROM table_that_does_not_exist');
    $checks[] = ['Exceptions are catchable', false, 'The bad query did not throw an error.'];
} catch (PDOException $ex) {
    $checks[] = ['Exceptions are catchable', true, 'The bad query threw PDOException (expected).'];
}

// 9-10. Session and CSRF token
$checks[] = ['PHP session is active', session_status() === PHP_SESSION_ACTIVE,
    'Session name: ' . session_name()];
$checks[] = ['CSRF token is generated (64 characters)', strlen(csrf_token()) === 64,
    'Token starts with: ' . substr(csrf_token(), 0, 8) . '...'];

/* ---------- Helper function demonstrations ---------- */
$show = function ($value): string {
    if ($value === true)  { return 'true'; }
    if ($value === false) { return 'false'; }
    if ($value === null)  { return 'null'; }
    return (string) $value;
};

$helperTests = [
    ["e('<script>alert(1)</script>')",      e('<script>alert(1)</script>')],
    ["format_money(1234.5)",                 format_money(1234.5)],
    ["format_money(null)",                   format_money(null)],
    ["format_qty('2.50')",                   format_qty('2.50')],
    ["format_date('2026-12-09')",            format_date('2026-12-09')],
    ["is_valid_email('juan@example.com')",   is_valid_email('juan@example.com')],
    ["is_valid_email('not-an-email')",       is_valid_email('not-an-email')],
    ["is_valid_date('2026-02-30')",          is_valid_date('2026-02-30')],
    ["parse_decimal('1,250.50')",            parse_decimal('1,250.50')],
    ["parse_decimal('12.345')",              parse_decimal('12.345')],
    ["generate_invite_code()",               generate_invite_code()],
    ["is_logged_in()",                       is_logged_in()],
];

$pageTitle = 'Connection Test';
require_once BASE_PATH . '/includes/header.php';
?>

<h1 class="page-title">
    Phase 3 Connection Test
    <span class="badge text-bg-warning fs-6 align-middle">temporary</span>
</h1>

<div class="card mb-4">
    <div class="card-header bg-white fw-bold">1. Database and PDO checks</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr><th>Check</th><th>Result</th><th>Details</th></tr>
            </thead>
            <tbody>
            <?php foreach ($checks as $check): ?>
                <tr>
                    <td><?= e($check[0]) ?></td>
                    <td>
                        <?php if ($check[1]): ?>
                            <span class="badge text-bg-success">PASS</span>
                        <?php else: ?>
                            <span class="badge text-bg-danger">FAIL</span>
                        <?php endif; ?>
                    </td>
                    <td class="small text-muted"><?= e($check[2]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header bg-white fw-bold">2. CSRF and flash message test</div>
    <div class="card-body">
        <p class="text-muted">
            The first button sends the real token and should show a green message.
            The second sends a fake token and should show a red message.
        </p>

        <form method="post" action="<?= e(url('test_connection.php')) ?>" class="d-inline">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary">Submit with VALID token</button>
        </form>

        <form method="post" action="<?= e(url('test_connection.php')) ?>" class="d-inline">
            <input type="hidden" name="csrf_token" value="this-is-a-fake-token">
            <button type="submit" class="btn btn-outline-danger">Submit with BAD token</button>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header bg-white fw-bold">3. Helper functions</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Call</th><th>Output</th></tr></thead>
            <tbody>
            <?php foreach ($helperTests as $test): ?>
                <tr>
                    <td><code><?= e($test[0]) ?></code></td>
                    <td><?= e($show($test[1])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once BASE_PATH . '/includes/footer.php'; ?>