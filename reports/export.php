<?php
/**
 * SulAIt! - reports/export.php
 * Stage 13: Export the active household's report tab as a CSV file.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$household = require_active_household();
$householdId = (int) $household['household_id'];
require_household_member($householdId);

$type = get_string('type');
$allowedTypes = ['purchases', 'expenses', 'prices', 'pantry'];
if (!in_list($type, $allowedTypes)) {
    abort(400, 'Choose a valid report to export.');
}

/**
 * Prevent spreadsheet formula execution for user-controlled text.
 * Numeric values are kept numeric by the export rows and are not passed here.
 */
function report_csv_text($value): string
{
    $text = (string) ($value ?? '');
    if ($text !== '' && preg_match('/^[\s]*[=+\-@]/u', $text)) {
        return "'" . $text;
    }
    return $text;
}

try {
    if ($type === 'purchases') {
        $stmt = $pdo->prepare(
            "SELECT p.purchase_date, u.full_name AS shopper, p.store_name, p.store_type,
                    COALESCE(est.estimated_total, 0) AS estimated_total,
                    p.total_amount AS actual_total,
                    p.total_amount - COALESCE(est.estimated_total, 0) AS difference
               FROM purchases p
               JOIN users u ON u.user_id = p.shopper_id
               LEFT JOIN (
                    SELECT gl.list_id,
                           SUM(gli.planned_qty * COALESCE(gli.estimated_price, 0)) AS estimated_total
                      FROM grocery_lists gl
                      JOIN grocery_list_items gli ON gli.list_id = gl.list_id
                     WHERE gl.household_id = :estimate_household_id
                     GROUP BY gl.list_id
               ) est ON est.list_id = p.list_id
              WHERE p.household_id = :household_id
              ORDER BY p.purchase_date DESC, p.purchase_id DESC"
        );
        $stmt->execute([
            ':estimate_household_id' => $householdId,
            ':household_id' => $householdId,
        ]);
        $headers = ['Purchase Date', 'Shopper', 'Store', 'Store Type', 'Estimated Total', 'Actual Total', 'Difference'];
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                $row['purchase_date'],
                report_csv_text($row['shopper']),
                report_csv_text($row['store_name']),
                $row['store_type'],
                $row['estimated_total'],
                $row['actual_total'],
                $row['difference'],
            ];
        }
    } elseif ($type === 'expenses') {
        $stmt = $pdo->prepare(
            "SELECT e.expense_date, e.description, e.amount, e.source, b.budget_name
               FROM expenses e
               JOIN budgets b ON b.budget_id = e.budget_id
                             AND b.household_id = e.household_id
              WHERE e.household_id = :household_id
              ORDER BY e.expense_date DESC, e.expense_id DESC"
        );
        $stmt->execute([':household_id' => $householdId]);
        $headers = ['Expense Date', 'Description', 'Amount', 'Source', 'Budget'];
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                $row['expense_date'],
                report_csv_text($row['description']),
                $row['amount'],
                $row['source'],
                report_csv_text($row['budget_name']),
            ];
        }
    } elseif ($type === 'prices') {
        $stmt = $pdo->prepare(
            "SELECT pr.product_name, pr.default_unit, ph.store_name, ph.store_type,
                    ph.unit_price, ph.source, ph.recorded_at
               FROM price_history ph
               JOIN products pr ON pr.product_id = ph.product_id
              WHERE pr.household_id = :household_id
              ORDER BY ph.recorded_at DESC, ph.price_id DESC"
        );
        $stmt->execute([':household_id' => $householdId]);
        $headers = ['Product', 'Unit', 'Store', 'Store Type', 'Unit Price', 'Source', 'Recorded At'];
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                report_csv_text($row['product_name']),
                report_csv_text($row['default_unit']),
                report_csv_text($row['store_name']),
                $row['store_type'],
                $row['unit_price'],
                $row['source'],
                $row['recorded_at'],
            ];
        }
    } else {
        $stmt = $pdo->prepare(
            "SELECT pr.product_name, pr.default_unit, pi.quantity, pi.storage_location,
                    pi.expiry_date, pi.reorder_level, pi.last_updated,
                    CASE WHEN pi.quantity <= pi.reorder_level THEN 'Low stock' ELSE 'In stock' END AS stock_status
               FROM pantry_items pi
               JOIN products pr ON pr.product_id = pi.product_id
                               AND pr.household_id = pi.household_id
              WHERE pi.household_id = :household_id
              ORDER BY pr.product_name"
        );
        $stmt->execute([':household_id' => $householdId]);
        $headers = ['Product', 'Unit', 'Quantity', 'Storage Location', 'Expiry Date', 'Reorder Level', 'Stock Status', 'Last Updated'];
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                report_csv_text($row['product_name']),
                report_csv_text($row['default_unit']),
                $row['quantity'],
                $row['storage_location'],
                $row['expiry_date'],
                $row['reorder_level'],
                $row['stock_status'],
                $row['last_updated'],
            ];
        }
    }
} catch (PDOException $ex) {
    log_exception($ex, 'household report CSV export');
    flash_error('The report could not be exported. Please try again.');
    redirect('reports/?tab=' . $type);
}

$filename = 'sulait-' . $type . '-' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$output = fopen('php://output', 'w');
if ($output === false) {
    abort(500, 'The export could not be generated.');
}

// UTF-8 BOM helps spreadsheet applications recognize Filipino text correctly.
fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, $headers);
foreach ($rows as $row) {
    fputcsv($output, $row);
}
fclose($output);
exit;
