<?php

namespace OneGoghPay\Core;

/**
 * What a store does with its order when an invoice's authoritative status arrives. Both
 * plugins call this; they only translate the answer into their own order statuses.
 *
 * Idempotent by construction: an action is returned only when it would change the order's
 * state, so a repeated webhook answers NONE.
 */
class OrderDecision
{
    // The store order's current state, as the platform reports it.
    const ORDER_PENDING = 'pending';
    const ORDER_FAILED = 'failed';
    const ORDER_ON_HOLD = 'on_hold';
    const ORDER_PAID = 'paid';
    const ORDER_REFUNDED = 'refunded';
    const ORDER_OTHER = 'other';

    // What to do.
    const NONE = 'none';
    const COMPLETE = 'complete';
    const HOLD = 'hold';
    const HOLD_AMOUNT_MISMATCH = 'hold_amount_mismatch';
    const FAIL = 'fail';
    const REFUND = 'refund';

    /**
     * @param array<string, mixed> $invoice the invoice as read from the API
     * @param string $expectedUsd the USD amount the order's invoice was issued for
     * @param bool $isLatestInvoice false for an older invoice of a re-placed order
     * @param string $orderState one of ORDER_*
     * @return string one of the action constants
     */
    public static function decide(array $invoice, string $expectedUsd, bool $isLatestInvoice, string $orderState): string
    {
        switch (InvoiceOutcome::forStatus(isset($invoice['status']) ? (string) $invoice['status'] : '')) {
            case InvoiceOutcome::PAID:
                if ($orderState === self::ORDER_PAID || $orderState === self::ORDER_REFUNDED) {
                    return self::NONE;
                }
                if (!InvoiceOutcome::amountMatches($invoice, $expectedUsd)) {
                    return $orderState === self::ORDER_ON_HOLD ? self::NONE : self::HOLD_AMOUNT_MISMATCH;
                }

                // Any invoice of the order, even an older one or after cancellation: the money arrived.
                return self::COMPLETE;

            case InvoiceOutcome::ON_HOLD:
                return $orderState === self::ORDER_PENDING || $orderState === self::ORDER_FAILED ? self::HOLD : self::NONE;

            case InvoiceOutcome::FAILED:
                // An older invoice expiring must not fail an order the buyer is paying with a newer one.
                return $isLatestInvoice && ($orderState === self::ORDER_PENDING || $orderState === self::ORDER_ON_HOLD) ? self::FAIL : self::NONE;

            case InvoiceOutcome::REFUNDED:
                return $orderState === self::ORDER_PAID ? self::REFUND : self::NONE;
        }

        return self::NONE;
    }
}
