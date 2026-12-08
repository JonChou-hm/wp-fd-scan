<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

use Buckmerce\NelloPay\NelloPay\CheckoutStatus;

/**
 * Payment states of one payment attempt (one Nello Pay checkout request).
 * NEW is represented by an absent order meta value. See docs/STATE_MACHINE.md.
 */
final class PaymentState
{
    public const NEW = '';
    /** POST /api/v1/checkout-requests may be in flight. */
    public const CHECKOUT_CREATING = 'checkout_creating';
    /** The create request had an unknown outcome; its checkout address was never given to the customer. */
    public const CHECKOUT_UNCERTAIN = 'checkout_uncertain';
    /** Nello Pay definitively rejected the create request. */
    public const CHECKOUT_REJECTED = 'checkout_rejected';
    /** The checkout exists and the customer was sent to it. */
    public const CHECKOUT_CREATED = 'checkout_created';
    /** Nello Pay confirmed that the customer opened the checkout (STARTED). */
    public const CHECKOUT_STARTED = 'checkout_started';
    /** The customer started the payment at the bank but has not authorized it (PAYMENT_CREATED). */
    public const PAYMENT_CREATED = 'payment_created';
    /** The customer authorized the payment; the funds are not confirmed yet (PAYMENT_INITIATED). */
    public const PAYMENT_INITIATED = 'payment_initiated';
    /** Nello Pay confirmed that the funds were settled (PAYMENT_COMPLETED). */
    public const COMPLETED = 'completed';
    /** Initiated, but the bank stopped reporting: the outcome must be verified by the merchant. */
    public const NONTRACKABLE = 'nontrackable';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    /** The hosted session timed out (TIMED_OUT). */
    public const EXPIRED = 'expired';
    /** Local conclusion: no update arrived long after the hosted session must have ended. */
    public const ABANDONED = 'abandoned';
    public const MANUAL_REVIEW = 'manual_review';

    /** Explicitly allowed transitions. Anything not listed fails closed. */
    public const TRANSITIONS = array(
        self::NEW => array(self::CHECKOUT_CREATING),
        self::CHECKOUT_CREATING => array(self::CHECKOUT_CREATED, self::CHECKOUT_REJECTED, self::CHECKOUT_UNCERTAIN, self::MANUAL_REVIEW),
        self::CHECKOUT_UNCERTAIN => array(self::CHECKOUT_CREATED, self::MANUAL_REVIEW),
        self::CHECKOUT_REJECTED => array(),
        self::CHECKOUT_CREATED => array(self::CHECKOUT_STARTED, self::PAYMENT_CREATED, self::PAYMENT_INITIATED, self::COMPLETED, self::NONTRACKABLE, self::FAILED, self::CANCELLED, self::EXPIRED, self::ABANDONED, self::MANUAL_REVIEW),
        self::CHECKOUT_STARTED => array(self::PAYMENT_CREATED, self::PAYMENT_INITIATED, self::COMPLETED, self::NONTRACKABLE, self::FAILED, self::CANCELLED, self::EXPIRED, self::ABANDONED, self::MANUAL_REVIEW),
        self::PAYMENT_CREATED => array(self::PAYMENT_INITIATED, self::COMPLETED, self::NONTRACKABLE, self::FAILED, self::CANCELLED, self::EXPIRED, self::ABANDONED, self::MANUAL_REVIEW),
        self::PAYMENT_INITIATED => array(self::COMPLETED, self::NONTRACKABLE, self::FAILED, self::CANCELLED, self::MANUAL_REVIEW),
        self::NONTRACKABLE => array(self::COMPLETED, self::FAILED, self::CANCELLED, self::MANUAL_REVIEW),
        // A local conclusion never outranks what Nello Pay reports afterwards.
        self::ABANDONED => array(self::PAYMENT_INITIATED, self::COMPLETED, self::NONTRACKABLE, self::FAILED, self::CANCELLED, self::EXPIRED, self::MANUAL_REVIEW),
        self::COMPLETED => array(),
        self::FAILED => array(),
        self::CANCELLED => array(),
        self::EXPIRED => array(),
        self::MANUAL_REVIEW => array(self::FAILED, self::CANCELLED, self::EXPIRED),
    );

    /** Monotonic progress of a checkout; used to recognise stale or replayed updates. */
    public const LIFECYCLE_RANK = array(
        self::CHECKOUT_CREATED => 1,
        self::CHECKOUT_STARTED => 2,
        self::PAYMENT_CREATED => 3,
        self::PAYMENT_INITIATED => 4,
        self::COMPLETED => 5,
    );

    /** Nello Pay checkout status → payment state. */
    public const FROM_CHECKOUT_STATUS = array(
        CheckoutStatus::STARTED => self::CHECKOUT_STARTED,
        CheckoutStatus::PAYMENT_CREATED => self::PAYMENT_CREATED,
        CheckoutStatus::PAYMENT_INITIATED => self::PAYMENT_INITIATED,
        CheckoutStatus::PAYMENT_COMPLETED => self::COMPLETED,
        CheckoutStatus::PAYMENT_NONTRACKABLE => self::NONTRACKABLE,
        CheckoutStatus::FAILED => self::FAILED,
        CheckoutStatus::PAYMENT_FAILED => self::FAILED,
        CheckoutStatus::CANCELLED => self::CANCELLED,
        CheckoutStatus::PAYMENT_CANCELLED => self::CANCELLED,
        CheckoutStatus::TIMED_OUT => self::EXPIRED,
    );

    /** The customer has not authorized anything yet; the hosted checkout may still be open. */
    public const AWAITING_CUSTOMER = array(self::CHECKOUT_CREATED, self::CHECKOUT_STARTED, self::PAYMENT_CREATED);

    /** The bank accepted the customer's authorization: money is moving, moved, or may have moved. */
    public const AUTHORIZED = array(self::PAYMENT_INITIATED, self::COMPLETED, self::NONTRACKABLE);

    /** Attempts whose outcome still depends on Nello Pay (diagnostics, webhook key guard). */
    public const OPEN = array(self::CHECKOUT_CREATED, self::CHECKOUT_STARTED, self::PAYMENT_CREATED, self::PAYMENT_INITIATED);

    private function __construct()
    {
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::TRANSITIONS);
    }

    public static function is_known(string $state): bool
    {
        return array_key_exists($state, self::TRANSITIONS);
    }

    /** Final provider outcomes without money. */
    public static function is_negative(string $state): bool
    {
        return in_array($state, array(self::FAILED, self::CANCELLED, self::EXPIRED), true);
    }

    public static function is_awaiting_customer(string $state): bool
    {
        return in_array($state, self::AWAITING_CUSTOMER, true);
    }

    public static function is_authorized(string $state): bool
    {
        return in_array($state, self::AUTHORIZED, true);
    }

    public static function from_checkout_status(string $status): ?string
    {
        return self::FROM_CHECKOUT_STATUS[$status] ?? null;
    }
}
