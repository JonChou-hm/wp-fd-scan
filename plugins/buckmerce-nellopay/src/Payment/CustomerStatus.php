<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

/**
 * What a customer is told about their bank payment, derived only from server-side state.
 * The browser shows it; it never supplies it.
 */
final class CustomerStatus
{
    public const NONE = 'none';
    /** No update from Nello Pay yet: the page keeps asking. */
    public const PENDING = 'pending';
    /** The customer approved the payment; the funds are not confirmed yet. */
    public const AUTHORIZED = 'authorized';
    public const PAID = 'paid';
    public const REVIEW = 'review';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const EXPIRED = 'expired';

    public static function for_order(\WC_Order $order): string
    {
        if ($order->is_paid()) {
            return self::PAID;
        }
        return match ((string) $order->get_meta(OrderMeta::PAYMENT_STATE, true)) {
            PaymentState::COMPLETED => self::PAID,
            PaymentState::PAYMENT_INITIATED => self::AUTHORIZED,
            PaymentState::NONTRACKABLE, PaymentState::MANUAL_REVIEW => self::REVIEW,
            PaymentState::CHECKOUT_CREATING, PaymentState::CHECKOUT_CREATED, PaymentState::CHECKOUT_STARTED, PaymentState::PAYMENT_CREATED => self::PENDING,
            PaymentState::FAILED, PaymentState::CHECKOUT_REJECTED, PaymentState::CHECKOUT_UNCERTAIN => self::FAILED,
            PaymentState::CANCELLED => self::CANCELLED,
            PaymentState::EXPIRED, PaymentState::ABANDONED => self::EXPIRED,
            default => self::NONE,
        };
    }

    /** Nothing more will change without an action of the customer or the merchant. */
    public static function is_final(string $status): bool
    {
        return ! in_array($status, array(self::PENDING, self::AUTHORIZED), true);
    }

    public static function can_retry(string $status): bool
    {
        return in_array($status, array(self::FAILED, self::CANCELLED, self::EXPIRED), true);
    }

    public static function message(string $status): string
    {
        return match ($status) {
            self::PAID => __('Your bank payment was received. Thank you!', 'buckmerce-nellopay'),
            self::AUTHORIZED => __('You approved the bank payment. We are waiting for your bank to transfer the money; this can take from a few seconds to a couple of business days. We will update your order as soon as the payment arrives.', 'buckmerce-nellopay'),
            self::PENDING => __('We are confirming your bank payment. This page updates automatically; you do not need to pay again.', 'buckmerce-nellopay'),
            self::REVIEW => __('Your bank payment is being checked by the store. You do not need to do anything; the store will contact you if needed.', 'buckmerce-nellopay'),
            self::FAILED => __('Your bank payment was not completed. No money was taken. You can try again or choose another payment method.', 'buckmerce-nellopay'),
            self::CANCELLED => __('The bank payment was cancelled. No money was taken. You can try again or choose another payment method.', 'buckmerce-nellopay'),
            self::EXPIRED => __('The bank payment was not finished in time. No money was taken. You can try again or choose another payment method.', 'buckmerce-nellopay'),
            default => '',
        };
    }
}
