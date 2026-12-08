<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Support;

use Buckmerce\NelloPay\Exception\PaymentException;

/**
 * Converts WooCommerce order totals into the exact two-decimal amount sent to Nello Pay
 * ("12.34") and compares provider amounts with it. Totals that cannot be represented exactly
 * are rejected instead of being rounded through floating point; comparisons are decimal-string
 * comparisons, never float comparisons.
 */
final class Money
{
    /** Local currencies of the Nello Pay markets (docs/api/NELLO_PAY_CHECKOUT.md §7); all have two decimals. */
    public const CURRENCIES = array('NOK', 'SEK', 'DKK', 'EUR');

    /** @throws PaymentException */
    public static function checkout_amount(string $order_total): string
    {
        $normal = Decimal::normalise($order_total);
        if ('' === $normal || 0 === Decimal::compare($normal, '0')) {
            throw new PaymentException('The order total is not a positive decimal amount.');
        }
        if (Decimal::scale($normal) > 2) {
            throw new PaymentException('The order total has more than two decimal places and cannot be charged exactly.');
        }
        [$whole, $fraction] = array_pad(explode('.', $normal, 2), 2, '');
        if (strlen($whole) > 12) {
            throw new PaymentException('The order total is out of range.');
        }
        return $whole . '.' . str_pad($fraction, 2, '0');
    }

    public static function same_amount(string $left, string $right): bool
    {
        return 0 === Decimal::compare($left, $right);
    }

    public static function is_supported_currency(string $currency): bool
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true);
    }
}
