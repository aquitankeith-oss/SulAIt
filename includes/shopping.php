<?php
/**
 * SulAIt! - includes/shopping.php
 * Phase 13: helpers shared by shopping/record.php and shopping/confirm.php.
 *
 * All money is calculated in whole CENTAVOS (integers) so there are no
 * floating-point surprises, then converted to DECIMAL(10,2) text for MySQL.
 */

// Largest value a DECIMAL(10,2) column can hold, in centavos (99,999,999.99).
const SHOP_MAX_CENTS = 9999999999;

/**
 * Allowed store types: database value => label shown to the user.
 * These must match the ENUM in purchases.store_type and price_history.store_type.
 */
function shop_store_types(): array
{
    return [
        'supermarket' => 'Supermarket',
        'palengke'    => 'Palengke',
        'sari_sari'   => 'Sari-sari Store',
        'other'       => 'Other',
    ];
}

/**
 * Subtotal in centavos, or null if the quantity or price is invalid
 * (quantity must be >= 0.01, price must be >= 0, max 2 decimals)
 * or the result is too large for DECIMAL(10,2).
 */
function shop_subtotal_cents($qty, $price): ?int
{
    $q = parse_decimal($qty, 0.01);
    $p = parse_decimal($price, 0.0);
    if ($q === null || $p === null) {
        return null;
    }

    $product = round($q * 100) * round($p * 100);   // centavos x centavos
    $cents   = round($product / 100);               // back to centavos

    if ($cents > SHOP_MAX_CENTS) {
        return null;
    }
    return (int) $cents;
}

/** A DECIMAL string from the database (e.g. "125.50") to centavos (12550). */
function shop_to_cents($amount): int
{
    return (int) round(((float) $amount) * 100);
}

/** Centavos to a DECIMAL string for INSERT/UPDATE (12550 => "125.50"). */
function shop_cents_to_decimal(int $cents): string
{
    return number_format($cents / 100, 2, '.', '');
}

/** Centavos to display text (12550 => ₱125.50). */
function shop_money(int $cents): string
{
    return CURRENCY_SYMBOL . number_format($cents / 100, 2);
}