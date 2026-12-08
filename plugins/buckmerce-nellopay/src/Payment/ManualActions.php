<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

use Buckmerce\NelloPay\Exception\PaymentException;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\Persistence\DatabaseMutex;
use Buckmerce\NelloPay\Persistence\PaymentLockStatus;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * Explicit merchant actions on a payment. Each runs under the order's payment mutex, is
 * audited with the acting user, and is refused when the payment is not in a state that
 * allows it. Nello Pay offers no API to read, cancel or refund a payment, so these actions
 * record what the merchant verified at the bank; they never contact Nello Pay.
 */
final class ManualActions
{
    public const DECISIONS = array('fulfil', 'refunded', 'contacted_customer', 'other');

    /** States in which only the merchant can settle the outcome. */
    public const AWAITING_MERCHANT = array(PaymentState::PAYMENT_INITIATED, PaymentState::NONTRACKABLE);

    public function __construct(
        private readonly OrderPaymentProjector $projector,
        private readonly PaymentLockStore $locks,
        private readonly PaymentAlerts $alerts,
        private readonly Logger $logger
    ) {
    }

    /**
     * The merchant saw the money on the bank account: the order is paid.
     *
     * @return string confirmed | refused
     * @throws PaymentException
     */
    public function confirm_funds(\WC_Order $order, int $user_id): string
    {
        return $this->settle($order, $user_id, PaymentState::COMPLETED, 'funds_confirmed');
    }

    /**
     * The merchant verified that no money arrived: the payment failed.
     *
     * @return string rejected | refused
     * @throws PaymentException
     */
    public function reject_funds(\WC_Order $order, int $user_id): string
    {
        return $this->settle($order, $user_id, PaymentState::FAILED, 'funds_not_received');
    }

    private function settle(\WC_Order $order, int $user_id, string $to, string $decision): string
    {
        return DatabaseMutex::with(DatabaseMutex::payment_resource($order->get_id()), function () use ($order, $user_id, $to, $decision): string {
            $order = $this->current($order);
            $state = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
            if (! in_array($state, self::AWAITING_MERCHANT, true)) {
                return 'refused';
            }
            $order->update_meta_data(OrderMeta::MERCHANT_DECISION, (string) wp_json_encode(array('decision' => $decision, 'user_id' => $user_id, 'at' => gmdate('c'), 'from' => $state)));
            $order->save();
            $result = $this->projector->transition($order, $to, array(
                'source' => 'merchant',
                'checkout_id' => (string) $order->get_meta(OrderMeta::CHECKOUT_ID, true),
                'failure_code' => PaymentState::FAILED === $to ? 'merchant_not_received' : '',
            ));
            if (PaymentStateMachine::APPLY !== $result) {
                return 'refused';
            }
            $order->add_order_note(sprintf(
                /* translators: 1: decision code, 2: user ID */
                __('Nello Pay: bank payment settled manually (%1$s) by user #%2$d.', 'buckmerce-nellopay'),
                $decision,
                $user_id
            ));
            $this->alerts->dismiss_for_order($order->get_id(), PaymentAlerts::NONTRACKABLE);
            $this->alerts->dismiss_for_order($order->get_id(), PaymentAlerts::CONFIRMATION_OVERDUE);
            $this->logger->log('info', 'payment_settled_manually', array('order_id' => $order->get_id(), 'decision' => $decision, 'user_id' => $user_id));
            return PaymentState::COMPLETED === $to ? 'confirmed' : 'rejected';
        });
    }

    /**
     * Records the merchant's decision about a payment in manual review. The payment state stays
     * quarantined (nothing is fulfilled automatically); the decision is audited and the alert
     * cleared. A review of a checkout the customer never authorized can be released so the
     * customer can pay again — only when its hosted session can no longer be open.
     *
     * @return string recorded | released | refused
     * @throws PaymentException
     */
    public function resolve_review(\WC_Order $order, string $decision, bool $allow_new_attempt, int $user_id): string
    {
        if (! in_array($decision, self::DECISIONS, true)) {
            throw new PaymentException('Unknown review decision.');
        }
        return DatabaseMutex::with(DatabaseMutex::payment_resource($order->get_id()), function () use ($order, $decision, $allow_new_attempt, $user_id): string {
            $order = $this->current($order);
            if (PaymentState::MANUAL_REVIEW !== (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true)) {
                return 'refused';
            }
            $result = 'recorded';
            if ($allow_new_attempt) {
                // The payment index may know a checkout the order lost (an interrupted save).
                $row = $this->locks->row($order->get_id());
                $indexed = null !== $row && PaymentLockStatus::CREATED === $row['status'] ? $row['checkout_id'] : '';
                if (! self::can_release($order, null, $indexed)) {
                    return 'refused';
                }
                if ('' === (string) $order->get_meta(OrderMeta::CHECKOUT_ID, true) && '' !== $indexed) {
                    // Keep the checkout findable: Nello Pay may still report on it.
                    $order->update_meta_data(OrderMeta::CHECKOUT_ID, $indexed);
                }
                // A checkout that was never created (quarantined before) left a claimable reservation.
                if ('' !== $indexed && ! $this->locks->retire($order->get_id(), $indexed)) {
                    throw new PaymentException('The payment attempt could not be released.');
                }
                AttemptHistory::archive($order, 'review_released');
                OrderPersistence::save($order, array(OrderMeta::PAYMENT_STATE => null, OrderMeta::CHECKOUT_ID => null));
                if (! $order->is_paid() && $order->has_status('on-hold')) {
                    // The review put the unpaid order on hold; the merchant now lets the customer pay it.
                    $order->update_status('pending', __('Nello Pay: order reopened for payment after manual review.', 'buckmerce-nellopay'));
                }
                $result = 'released';
            }
            $order->update_meta_data(OrderMeta::MANUAL_REVIEW_RESOLUTION, (string) wp_json_encode(array('decision' => $decision, 'user_id' => $user_id, 'at' => gmdate('c'), 'released' => 'released' === $result)));
            $order->save();
            $order->add_order_note(sprintf(
                /* translators: 1: decision code, 2: user ID */
                'released' === $result ? __('Nello Pay: manual review resolved (%1$s) by user #%2$d. The unused payment attempt was released; the customer can pay again.', 'buckmerce-nellopay') : __('Nello Pay: manual review resolved (%1$s) by user #%2$d. Automatic processing of this payment stays stopped.', 'buckmerce-nellopay'),
                $decision,
                $user_id
            ));
            $this->alerts->dismiss_for_order($order->get_id(), PaymentAlerts::MANUAL_REVIEW);
            $this->logger->log('info', 'manual_review_resolved', array('order_id' => $order->get_id(), 'decision' => $decision, 'result' => $result, 'user_id' => $user_id));
            return $result;
        });
    }

    /**
     * A reviewed attempt may be released when the customer never authorized its checkout and
     * the hosted session cannot still be open; an order that is paid or closed is never reopened.
     */
    public static function can_release(\WC_Order $order, ?int $now = null, string $indexed_checkout_id = ''): bool
    {
        if ($order->is_paid() || $order->has_status(array('cancelled', 'refunded'))) {
            return false;
        }
        $status = (string) $order->get_meta(OrderMeta::CHECKOUT_STATUS, true);
        $reported = PaymentState::from_checkout_status($status);
        if (null !== $reported && PaymentState::is_authorized($reported)) {
            return false;
        }
        if ('' === (string) $order->get_meta(OrderMeta::CHECKOUT_ID, true) && '' === $indexed_checkout_id) {
            // No checkout was ever created for the attempt: nothing can be paid.
            return true;
        }
        $snapshot = PaymentSnapshot::from_json((string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true));
        $last_activity = PaymentMonitor::last_activity($order) ?? (null === $snapshot ? null : PaymentMonitor::time($snapshot->created_at));
        // Without any known time the session cannot be proven closed.
        return null !== $last_activity && ! MonitoringPolicy::session_may_be_open($last_activity, $now ?? time());
    }

    private function current(\WC_Order $order): \WC_Order
    {
        $fresh = wc_get_order($order->get_id());
        if (! $fresh instanceof \WC_Order || ! AttemptWatchdog::is_buckmerce_order($fresh)) {
            throw new PaymentException('The order has no Nello Pay payment.');
        }
        return $fresh;
    }
}
