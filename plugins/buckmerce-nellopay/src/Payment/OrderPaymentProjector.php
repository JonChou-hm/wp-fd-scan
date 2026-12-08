<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

use Buckmerce\NelloPay\Logging\Logger;

/**
 * Applies a payment state transition to a WooCommerce order.
 *
 * The state machine decides; this class persists the new state first and then
 * projects it idempotently onto WooCommerce statuses, notes, alerts and hooks.
 * Projection is re-applied on duplicate evidence so a crash between the state
 * write and payment_complete() is repaired by the next replay.
 *
 * An order is marked paid only when Nello Pay confirms the funds (PAYMENT_COMPLETED) or the
 * merchant confirms them explicitly. An approved but unconfirmed payment keeps the order On hold.
 */
final class OrderPaymentProjector
{
    public function __construct(
        private readonly Logger $logger,
        private readonly PaymentAlerts $alerts,
        private readonly ?PaymentMonitor $monitor = null,
        private readonly MerchantNotifier $notifier = new MerchantNotifier()
    ) {
    }

    /**
     * @param array{source:string, checkout_id?:string, status?:string, failure_code?:string, abort_reason?:string, reason?:string, occurred_at?:string} $context
     * @return string PaymentStateMachine decision.
     */
    public function transition(\WC_Order $order, string $to, array $context): string
    {
        $from = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
        if (PaymentState::is_authorized($to) && PaymentStateMachine::APPLY === PaymentStateMachine::decide($from, $to)) {
            if ($order->has_status(array('cancelled', 'refunded'))) {
                // Money is moving for an order WooCommerce already cancelled: never
                // ignore it and never fulfil it automatically.
                $to = PaymentState::MANUAL_REVIEW;
                $context['reason'] = 'payment_for_cancelled_order';
            } elseif ($order->is_paid() && ! PaymentState::is_authorized($from)) {
                // The order was paid by other means while this checkout was open.
                $to = PaymentState::MANUAL_REVIEW;
                $context['reason'] = 'payment_for_paid_order';
            }
        }
        $decision = PaymentStateMachine::decide($from, $to);
        if (PaymentStateMachine::CONFLICT === $decision) {
            $this->logger->log('warning', 'payment_state_conflict', array(
                'order_id' => $order->get_id(),
                'from' => '' === $from ? 'new' : $from,
                'to' => $to,
                'source' => $context['source'],
                'checkout_id' => $context['checkout_id'] ?? '',
                'checkout_status' => $context['status'] ?? '',
            ));
            return $decision;
        }
        if (PaymentStateMachine::APPLY === $decision) {
            $order->update_meta_data(OrderMeta::PAYMENT_STATE, $to);
            if ('' !== ($context['failure_code'] ?? '')) {
                $order->update_meta_data(OrderMeta::FAILURE_CODE, self::code($context['failure_code']));
            }
            if ('' !== ($context['abort_reason'] ?? '')) {
                $order->update_meta_data(OrderMeta::ABORT_REASON, self::code($context['abort_reason']));
            }
            if (PaymentState::MANUAL_REVIEW === $to) {
                $order->update_meta_data(OrderMeta::MANUAL_REVIEW_REASON, self::code($context['reason'] ?? 'manual_review'));
            }
            $this->record_timestamp($order, $to, $context['occurred_at'] ?? '');
            // Persist and verify the new state before any WooCommerce side effect.
            OrderPersistence::save($order, array(OrderMeta::PAYMENT_STATE => $to));
            $order->add_order_note($this->note($to, $context));
            $this->logger->log('info', 'payment_state_changed', array(
                'order_id' => $order->get_id(),
                'from' => '' === $from ? 'new' : $from,
                'to' => $to,
                'source' => $context['source'],
                'checkout_id' => $context['checkout_id'] ?? '',
                'checkout_status' => $context['status'] ?? '',
                'environment' => (string) $order->get_meta(OrderMeta::ENVIRONMENT, true),
            ));
        }
        if (in_array($decision, array(PaymentStateMachine::APPLY, PaymentStateMachine::NOOP), true)) {
            $this->project($order, $from, $to, $context, PaymentStateMachine::APPLY === $decision);
            if (PaymentStateMachine::APPLY === $decision) {
                $this->monitor?->refresh($order);
                do_action('buckmerce_nellopay_payment_state_changed', $order, '' === $from ? 'new' : $from, $to);
            }
        }
        return $decision;
    }

    /** First time of a lifecycle milestone; later duplicates never overwrite it. */
    private function record_timestamp(\WC_Order $order, string $state, string $occurred_at): void
    {
        $key = array(
            PaymentState::PAYMENT_INITIATED => OrderMeta::INITIATED_AT,
            PaymentState::COMPLETED => OrderMeta::COMPLETED_AT,
        )[$state] ?? '';
        if ('' === $key || '' !== (string) $order->get_meta($key, true)) {
            return;
        }
        $time = '' === $occurred_at ? false : strtotime($occurred_at);
        // A provider time in the future (clock skew, missing time zone) must not postpone local checks.
        $order->update_meta_data($key, gmdate('c', false === $time ? time() : min($time, time())));
    }

    /** @param array<string, string> $context */
    private function project(\WC_Order $order, string $from, string $state, array $context, bool $changed): void
    {
        $checkout_id = (string) $order->get_meta(OrderMeta::CHECKOUT_ID, true);
        switch ($state) {
            case PaymentState::PAYMENT_INITIATED:
                if ($order->has_status(array('pending', 'failed'))) {
                    $order->update_status('on-hold', __('Bank payment approved by the customer; awaiting confirmation of the funds.', 'buckmerce-nellopay'));
                }
                break;
            case PaymentState::COMPLETED:
                $this->confirm($order, $checkout_id);
                if ($changed) {
                    $this->alerts->dismiss_for_order($order->get_id(), PaymentAlerts::NONTRACKABLE);
                    $this->alerts->dismiss_for_order($order->get_id(), PaymentAlerts::CONFIRMATION_OVERDUE);
                }
                break;
            case PaymentState::NONTRACKABLE:
                if ($order->has_status(array('pending', 'failed'))) {
                    $order->update_status('on-hold');
                }
                if ($changed) {
                    $this->alerts->add($order, PaymentAlerts::NONTRACKABLE);
                    $this->notifier->send(
                        $order,
                        /* translators: %s: order number */
                        sprintf(__('Bank payment for order #%s cannot be confirmed automatically', 'buckmerce-nellopay'), $order->get_order_number()),
                        sprintf(
                            /* translators: %s: order number */
                            __('The customer approved the bank payment for order #%s, but the bank stopped reporting on it, so Nello Pay cannot confirm the outcome. The order is On hold. Check your bank account, then open the order and confirm or reject the payment.', 'buckmerce-nellopay'),
                            $order->get_order_number()
                        )
                    );
                    do_action('buckmerce_nellopay_payment_nontrackable', $order);
                }
                break;
            case PaymentState::FAILED:
            case PaymentState::CANCELLED:
            case PaymentState::EXPIRED:
            case PaymentState::ABANDONED:
                $this->project_unpaid($order, $from, $state, $context, $changed);
                break;
            case PaymentState::MANUAL_REVIEW:
                if ($order->has_status(array('pending', 'failed'))) {
                    $order->update_status('on-hold');
                }
                if ($changed) {
                    $reason = (string) $order->get_meta(OrderMeta::MANUAL_REVIEW_REASON, true);
                    $this->alerts->add($order, PaymentAlerts::MANUAL_REVIEW, $reason);
                    $this->notifier->send(
                        $order,
                        /* translators: %s: order number */
                        sprintf(__('Bank payment for order #%s needs review', 'buckmerce-nellopay'), $order->get_order_number()),
                        sprintf(
                            /* translators: 1: order number, 2: reason code */
                            __("Automatic processing of the bank payment for order #%1\$s was stopped (%2\$s). No order was fulfilled automatically. Open the order to see the Nello Pay identifiers and decide how to proceed.", 'buckmerce-nellopay'),
                            $order->get_order_number(),
                            '' === $reason ? 'manual_review' : $reason
                        )
                    );
                    do_action('buckmerce_nellopay_payment_manual_review', $order, $reason);
                }
                break;
        }
    }

    /**
     * The attempt ended without money. An order that was waiting for this payment becomes
     * Failed (payable again); an order the customer never authorized stays as it is, so they
     * can simply try again. An order that was already fulfilled is never changed silently.
     *
     * @param array<string, string> $context
     */
    private function project_unpaid(\WC_Order $order, string $from, string $state, array $context, bool $changed): void
    {
        $was_awaited = PaymentState::is_authorized($from) || PaymentState::MANUAL_REVIEW === $from;
        if ($order->is_paid()) {
            if ($changed && $was_awaited) {
                $status = $context['status'] ?? $state;
                $this->alerts->add($order, PaymentAlerts::FAILED_AFTER_FULFILMENT, $status);
                $this->notifier->send(
                    $order,
                    /* translators: %s: order number */
                    sprintf(__('URGENT: bank payment for paid order #%s was not received', 'buckmerce-nellopay'), $order->get_order_number()),
                    sprintf(
                        /* translators: 1: order number, 2: Nello Pay status */
                        __('The bank payment for order #%1$s ended as %2$s after the order was marked paid. No funds were confirmed for it. The order status was not changed; review the order now.', 'buckmerce-nellopay'),
                        $order->get_order_number(),
                        $status
                    )
                );
            }
        } elseif (PaymentState::FAILED === $state) {
            if (! $order->has_status(array('failed', 'cancelled', 'refunded'))) {
                $order->update_status('failed');
            }
        } elseif ($was_awaited && $order->has_status('on-hold')) {
            $order->update_status('failed');
        }
        if (! $changed) {
            return;
        }
        if (PaymentState::FAILED === $state) {
            do_action('buckmerce_nellopay_payment_failed', $order, $context['abort_reason'] ?? ($context['failure_code'] ?? ''));
        } elseif (PaymentState::CANCELLED === $state) {
            do_action('buckmerce_nellopay_payment_cancelled', $order);
        }
        if (PaymentState::MANUAL_REVIEW === $from) {
            // The quarantined payment ended without money: nothing is left to review.
            $this->alerts->dismiss_for_order($order->get_id(), PaymentAlerts::MANUAL_REVIEW);
        }
        $this->alerts->dismiss_for_order($order->get_id(), PaymentAlerts::NONTRACKABLE);
        $this->alerts->dismiss_for_order($order->get_id(), PaymentAlerts::CONFIRMATION_OVERDUE);
    }

    private function confirm(\WC_Order $order, string $checkout_id): void
    {
        if ($order->is_paid() || $order->has_status(array('cancelled', 'refunded'))) {
            return;
        }
        // WooCommerce decides processing vs completed and handles stock/emails.
        $order->payment_complete($checkout_id);
        do_action('buckmerce_nellopay_payment_confirmed', $order, $checkout_id);
    }

    /** @param array<string, string> $context */
    private function note(string $state, array $context): string
    {
        $checkout = '' !== ($context['checkout_id'] ?? '') ? ' ' . sprintf(/* translators: %s: Nello Pay checkout ID */ __('Checkout ID: %s.', 'buckmerce-nellopay'), $context['checkout_id']) : '';
        $code = self::code($context['abort_reason'] ?? ($context['failure_code'] ?? ''));
        $reason = '' !== $code ? ' (' . $code . ')' : '';
        $merchant = 'merchant' === $context['source'];
        switch ($state) {
            case PaymentState::CHECKOUT_CREATED:
                return __('Nello Pay checkout created. Waiting for the customer to pay at their bank.', 'buckmerce-nellopay') . $checkout;
            case PaymentState::CHECKOUT_STARTED:
                return __('Nello Pay: the customer opened the checkout.', 'buckmerce-nellopay');
            case PaymentState::PAYMENT_CREATED:
                return __('Nello Pay: the customer started the bank payment and still has to approve it at the bank.', 'buckmerce-nellopay');
            case PaymentState::PAYMENT_INITIATED:
                return __('Nello Pay: the customer approved the bank payment. Waiting for confirmation that the funds were received.', 'buckmerce-nellopay') . $checkout;
            case PaymentState::COMPLETED:
                return ($merchant ? __('Nello Pay: receipt of the funds was confirmed manually.', 'buckmerce-nellopay') : __('Nello Pay confirmed that the funds were received.', 'buckmerce-nellopay')) . $checkout;
            case PaymentState::NONTRACKABLE:
                return __('Nello Pay: the customer approved the bank payment, but the bank stopped reporting on it. The outcome cannot be confirmed automatically: check your bank account, then confirm or reject the payment on this order.', 'buckmerce-nellopay') . $checkout;
            case PaymentState::FAILED:
                return ($merchant ? __('Nello Pay: the bank payment was recorded as not received', 'buckmerce-nellopay') : __('Nello Pay: the bank payment failed; no funds were received', 'buckmerce-nellopay')) . $reason . '.' . $checkout;
            case PaymentState::CANCELLED:
                return __('Nello Pay: the bank payment was cancelled; no funds were received', 'buckmerce-nellopay') . $reason . '.' . $checkout;
            case PaymentState::EXPIRED:
                return __('Nello Pay: the checkout timed out before the payment was approved', 'buckmerce-nellopay') . $reason . '.' . $checkout;
            case PaymentState::ABANDONED:
                return __('Nello Pay: no update arrived for this checkout, so it is recorded as abandoned. A later update is still applied.', 'buckmerce-nellopay') . $checkout;
            case PaymentState::CHECKOUT_REJECTED:
                return __('Nello Pay rejected the checkout request', 'buckmerce-nellopay') . $reason . '. ' . __('The customer can retry.', 'buckmerce-nellopay');
            case PaymentState::CHECKOUT_UNCERTAIN:
                return __('Nello Pay: the checkout request had an unknown outcome. Its address was never given to the customer, so it cannot be paid; a retry creates a new checkout.', 'buckmerce-nellopay');
            case PaymentState::MANUAL_REVIEW:
                return __('Nello Pay: payment requires manual review', 'buckmerce-nellopay') . ' (' . self::code($context['reason'] ?? 'manual_review') . ').' . $checkout;
        }
        return sprintf(/* translators: %s: payment state */ __('Nello Pay: payment state changed to %s.', 'buckmerce-nellopay'), $state);
    }

    public static function code(string $code): string
    {
        return substr(preg_replace('/[^A-Za-z0-9_\-]/', '', $code) ?? '', 0, 64);
    }
}
