<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay;

/**
 * Checkout statuses Nello Pay reports through its webhook
 * (docs/api/nello-pay/webhook-payment-status-updates.md, "Status definitions").
 */
final class CheckoutStatus
{
    /** The customer was redirected to Nello Pay. */
    public const STARTED = 'STARTED';
    /** The customer cancelled inside Nello Pay. Final. */
    public const CANCELLED = 'CANCELLED';
    /** The payment failed inside Nello Pay. Final. */
    public const FAILED = 'FAILED';
    /** The hosted session reached its time limit. Final. */
    public const TIMED_OUT = 'TIMED_OUT';
    /** The customer started the payment but has not authorized it yet. */
    public const PAYMENT_CREATED = 'PAYMENT_CREATED';
    /** The customer authorized the payment at the bank. Last step of the customer. */
    public const PAYMENT_INITIATED = 'PAYMENT_INITIATED';
    /** Nello Pay detected that the funds were settled. Final. */
    public const PAYMENT_COMPLETED = 'PAYMENT_COMPLETED';
    /** Nello Pay detected that the payment failed. Final. */
    public const PAYMENT_FAILED = 'PAYMENT_FAILED';
    /** The customer or the bank cancelled the payment after it was initiated. Final. */
    public const PAYMENT_CANCELLED = 'PAYMENT_CANCELLED';
    /** The payment was initiated, but the bank stopped reporting on it. Final. */
    public const PAYMENT_NONTRACKABLE = 'PAYMENT_NONTRACKABLE';

    public const ALL = array(
        self::STARTED,
        self::CANCELLED,
        self::FAILED,
        self::TIMED_OUT,
        self::PAYMENT_CREATED,
        self::PAYMENT_INITIATED,
        self::PAYMENT_COMPLETED,
        self::PAYMENT_FAILED,
        self::PAYMENT_CANCELLED,
        self::PAYMENT_NONTRACKABLE,
    );

    private function __construct()
    {
    }

    public static function is_known(string $status): bool
    {
        return in_array($status, self::ALL, true);
    }
}
