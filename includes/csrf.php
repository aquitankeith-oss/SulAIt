<?php
/**
 * SulAIt! - includes/csrf.php
 *
 * RESPONSIBILITY: CSRF protection for every form that changes data.
 *
 * How it works:
 *   1. The server creates a random secret token and keeps it in the session.
 *   2. Every form carries the same token in a hidden field.
 *   3. On POST, the server compares the submitted token with the session token.
 *      A malicious site cannot read the token, so its forged requests fail.
 */

/**
 * Get the current token (creates it the first time).
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * HTML for the hidden field. Put inside every POST form:  <?= csrf_field() ?>
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * True if the submitted token matches the session token.
 * Also accepts an X-CSRF-Token header (for future JavaScript requests).
 */
function csrf_verify(): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $sentToken    = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    if (!is_string($sessionToken) || !is_string($sentToken) || $sessionToken === '' || $sentToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $sentToken);   // timing-safe comparison
}

/**
 * For process files: stop with a friendly message if the token is wrong.
 */
function csrf_require(string $redirectTo = 'dashboard.php'): void
{
    if (!csrf_verify()) {
        error_log('[SulAIt] CSRF validation failed for ' . ($_SERVER['REQUEST_URI'] ?? 'unknown'));
        flash_error('Your form expired or was invalid. Please try again.');
        redirect($redirectTo);
    }
}

/**
 * Throw the token away (a new one is created on next use).
 */
function csrf_regenerate(): void
{
    unset($_SESSION['csrf_token']);
}