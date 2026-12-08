<?php

namespace OneGoghPay\Core;

/**
 * Maps a 1GOGH invoice status to what the store should do with the order — the one mapping
 * both plugins share.
 */
class InvoiceOutcome
{
    const PAID = 'paid';
    const ON_HOLD = 'on_hold';
    const FAILED = 'failed';
    const REFUNDED = 'refunded';
    const PENDING = 'pending';

    /** @var array<string, string> */
    const BY_STATUS = [
        'paid' => self::PAID,
        'settled' => self::PAID,
        'overpaid' => self::PAID,
        'underpaid' => self::ON_HOLD,
        'aml_review' => self::ON_HOLD,
        'expired' => self::FAILED,
        'cancelled' => self::FAILED,
        'rejected' => self::FAILED,
        'failed' => self::FAILED,
        'refunded' => self::REFUNDED,
    ];

    /**
     * Unknown and in-flight statuses (awaiting_payment, detecting, confirming, refunding, ...)
     * are PENDING: the order is left alone until a status that decides it arrives.
     *
     * @param string $status
     * @return string
     */
    public static function forStatus(string $status): string
    {
        return isset(self::BY_STATUS[$status]) ? self::BY_STATUS[$status] : self::PENDING;
    }

    /**
     * The invoice must still be for the amount the order was issued at — a paid invoice for a
     * different sum (another order's, or a tampered one) never completes this order.
     *
     * @param array<string, mixed> $invoice
     * @param string $expectedUsd
     * @return bool
     */
    public static function amountMatches(array $invoice, string $expectedUsd): bool
    {
        return isset($invoice['amount_usd']) && RateTable::formatUsd($invoice['amount_usd']) === RateTable::formatUsd($expectedUsd);
    }
}
