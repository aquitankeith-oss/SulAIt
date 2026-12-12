<?php
/**
 * SulAIt! - includes/functions.php
 *
 * RESPONSIBILITY: small reusable helpers used by every page.
 * Sections: 1 Output/URLs, 2 Flash messages, 3 Old form input,
 *           4 Reading input, 5 Validation, 6 Formatting, 7 Utilities.
 */

/* ================================================================
   1. OUTPUT AND URLS
   ================================================================ */

/**
 * Escape text for safe display in HTML. Use e() on EVERY value you echo.
 */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build a URL inside the project. url('lists/view.php?id=5') => /sulait/lists/view.php?id=5
 */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * Redirect to a page INSIDE the project and stop the script.
 * Because it always prefixes BASE_URL, it can never redirect to another website.
 */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function is_post_request(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * For process files: if the page was opened with GET, send the visitor away.
 */
function require_post_request(string $redirectTo = 'dashboard.php'): void
{
    if (!is_post_request()) {
        redirect($redirectTo);
    }
}

/* ================================================================
   2. FLASH MESSAGES (one-time messages shown after a redirect)
   ================================================================ */

function flash_set(string $type, string $message): void
{
    $allowed = ['success', 'danger', 'warning', 'info'];
    if (!in_array($type, $allowed, true)) {
        $type = 'info';
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_success(string $message): void
{
    flash_set('success', $message);
}

function flash_error(string $message): void
{
    flash_set('danger', $message);
}

/**
 * Save a list of validation errors as separate red messages.
 */
function flash_errors(array $errors): void
{
    foreach ($errors as $error) {
        flash_set('danger', (string) $error);
    }
}

/**
 * Return all flash messages and clear them (they show only once).
 */
function flash_get_all(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/**
 * Print one-time messages using SulAIt's shared system notification design.
 * Called by includes/header.php.
 */
function flash_display(): void
{
    $icons = ['success' => '✓', 'danger' => '!', 'warning' => '!', 'info' => 'i'];
    $titles = [
        'success' => 'Success',
        'danger'  => 'Something went wrong',
        'warning' => 'Please note',
        'info'    => 'Information',
    ];

    foreach (flash_get_all() as $flash) {
        $type = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true)
            ? $flash['type']
            : 'info';

        echo '<div class="system-alert system-alert--' . e($type) . '" role="'
           . ($type === 'danger' ? 'alert' : 'status') . '" data-auto-dismiss>'
           . '<span class="system-alert__icon" aria-hidden="true">' . e($icons[$type]) . '</span>'
           . '<span class="system-alert__content"><strong>' . e($titles[$type]) . '</strong>'
           . '<span>' . e($flash['message']) . '</span></span>'
           . '<button type="button" class="system-alert__close" data-system-alert-close aria-label="Dismiss notification">&times;</button>'
           . '</div>';
    }
}

/* ================================================================
   3. OLD FORM INPUT (refill a form after a validation error)
   ================================================================ */

/**
 * Save submitted values before redirecting back to the form.
 * Passwords and the CSRF token are never saved.
 */
function old_input_save(array $data): void
{
    foreach (array_keys($data) as $key) {
        if (stripos((string) $key, 'password') !== false || $key === 'csrf_token') {
            unset($data[$key]);
        }
    }
    $_SESSION['old_input'] = $data;
}

/**
 * Called once per request by bootstrap.php: move saved input out of the
 * session so it is available for this request only.
 */
function load_old_input(): void
{
    $GLOBALS['sulait_old_input'] = $_SESSION['old_input'] ?? [];
    unset($_SESSION['old_input']);
}

/**
 * Get one old value for a form field. Always wrap with e(): value="<?= e(old('email')) ?>"
 */
function old(string $key, $default = '')
{
    return $GLOBALS['sulait_old_input'][$key] ?? $default;
}

/* ================================================================
   4. READING INPUT
   ================================================================ */

function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function get_string(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/**
 * Convert a value to an integer, or null if it is not a whole number >= $min.
 */
function to_int($value, int $min = 1): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $result = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]);
    return $result === false ? null : $result;
}

function post_int(string $key, int $min = 1): ?int
{
    return to_int($_POST[$key] ?? null, $min);
}

function get_int(string $key, int $min = 1): ?int
{
    return to_int($_GET[$key] ?? null, $min);
}

/**
 * Parse a money or quantity value (max 2 decimals, e.g. "1,250.50").
 * Returns a float, or null if invalid or outside $min..$max.
 */
function parse_decimal($value, float $min = 0.0, float $max = 99999999.99): ?float
{
    if (!is_string($value) && !is_numeric($value)) {
        return null;
    }
    $value = str_replace(',', '', trim((string) $value));
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $value)) {
        return null;
    }
    $number = round((float) $value, 2);
    if ($number < $min || $number > $max) {
        return null;
    }
    return $number;
}

function post_decimal(string $key, float $min = 0.0, float $max = 99999999.99): ?float
{
    return parse_decimal($_POST[$key] ?? null, $min, $max);
}

/* ================================================================
   5. VALIDATION (each returns true or false)
   ================================================================ */

function text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function length_between(string $value, int $min, int $max): bool
{
    $length = text_length($value);
    return $length >= $min && $length <= $max;
}

function is_valid_email(string $email): bool
{
    return text_length($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * True only for a real calendar date in the given format (default Y-m-d).
 */
function is_valid_date(string $date, string $format = 'Y-m-d'): bool
{
    $parsed = DateTime::createFromFormat($format, $date);
    return $parsed !== false && $parsed->format($format) === $date;
}

/**
 * Check a value against an allowed list (used for ENUM fields).
 */
function in_list($value, array $allowed): bool
{
    return in_array($value, $allowed, true);
}

/* ================================================================
   6. FORMATTING
   ================================================================ */

/**
 * format_money(1234.5) => ₱1,234.50   |   format_money(null) => No price yet
 */
function format_money($amount, string $none = 'No price yet'): string
{
    if ($amount === null || $amount === '') {
        return $none;
    }
    return CURRENCY_SYMBOL . number_format((float) $amount, 2);
}

/**
 * format_qty('2.50') => 2.5   |   format_qty(10) => 10
 */
function format_qty($quantity): string
{
    return rtrim(rtrim(number_format((float) $quantity, 2, '.', ''), '0'), '.');
}

function format_date(?string $date, string $format = 'M j, Y'): string
{
    if ($date === null || $date === '') {
        return '';
    }
    $timestamp = strtotime($date);
    return $timestamp === false ? '' : date($format, $timestamp);
}

function format_datetime(?string $dateTime): string
{
    return format_date($dateTime, 'M j, Y g:i A');
}

/**
 * Return a Bootstrap badge for a status, e.g. status_badge('ready').
 */
function status_badge(string $status): string
{
    $colors = [
        'draft'     => 'secondary', 'ready'    => 'primary',   'completed' => 'success',
        'cancelled' => 'danger',    'pending'  => 'warning',   'purchased' => 'success',
        'skipped'   => 'secondary', 'active'   => 'success',   'closed'    => 'secondary',
        'owner'     => 'success',   'member'   => 'info',
        'essential' => 'danger',    'optional' => 'secondary',
    ];
    $color = $colors[$status] ?? 'secondary';
    $label = ucwords(str_replace('_', ' ', $status));
    return '<span class="badge text-bg-' . $color . '">' . e($label) . '</span>';
}

/**
 * For <select>: <option value="x"<?= selected_attr($current, 'x') ?>>
 */
function selected_attr($current, $value): string
{
    return ((string) $current === (string) $value) ? ' selected' : '';
}

/* ================================================================
   7. UTILITIES
   ================================================================ */

/**
 * Random household invite code, e.g. "K7M2QX9A" (no confusing 0/O/1/I).
 */
function generate_invite_code(int $length = 8): string
{
    $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($characters) - 1;
    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= $characters[random_int(0, $max)];
    }
    return $code;
}

/**
 * Write an exception to the PHP/Apache error log (never shown to the user).
 */
function log_exception(Throwable $e, string $context = ''): void
{
    error_log(
        '[SulAIt] ' . ($context !== '' ? $context . ' | ' : '')
        . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine()
    );
}

/**
 * Check whether a parameterized query returns at least one row.
 * SQL structure must be authored by the application; values are bound.
 */
function db_exists(string $sql, array $params = []): bool
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn() !== false;
}

/**
 * Identify MySQL foreign-key RESTRICT failures (error 1451).
 */
function is_foreign_key_delete_error(PDOException $e): bool
{
    $driverCode = $e->errorInfo[1] ?? null;
    return $e->getCode() === '23000' && (int) $driverCode === 1451;
}

/**
 * Stop the request with an error page (403, 404, 500).
 * Call it BEFORE the page includes header.php, so no HTML is sent twice.
 */
function abort(int $status, string $message = ''): void
{
    $titles = [403 => 'Access Denied', 404 => 'Not Found', 500 => 'Something Went Wrong'];
    $defaults = [
        403 => 'You do not have permission to do that.',
        404 => 'The page or record you asked for could not be found.',
        500 => 'An unexpected error occurred. Please try again.',
    ];

    if (!headers_sent()) {
        http_response_code($status);
    }

    $pageTitle    = $titles[$status] ?? 'Error';
    $errorMessage = $message !== '' ? $message : ($defaults[$status] ?? 'An error occurred.');

    require BASE_PATH . '/includes/header.php';

    echo '<div class="text-center py-5">'
       . '<h1 class="display-6">' . e($pageTitle) . '</h1>'
       . '<p class="lead text-muted">' . e($errorMessage) . '</p>'
       . '<a class="btn btn-primary" href="' . e(url('dashboard.php')) . '">Back to Dashboard</a>'
       . '</div>';

    require BASE_PATH . '/includes/footer.php';
    exit;
}