<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\NelloPay\DTO\WebhookEvent;
use Buckmerce\NelloPay\Persistence\DatabaseMutex;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;
use Buckmerce\NelloPay\Persistence\WebhookEventStore;
use Buckmerce\NelloPay\Support\Money;

/**
 * Applies one stored, authenticated Nello Pay update to the payment attempt it belongs to.
 *
 * The update is matched by checkout ID to an attempt the plugin itself created; what it claims
 * (amount, currency, reference) is compared with the attempt's immutable snapshot before money
 * is acknowledged; the payment state machine decides whether it applies. Safe to repeat.
 */
final class WebhookEventProcessor
{
    public function __construct(
        private readonly OrderLocator $locator,
        private readonly OrderPaymentProjector $projector,
        private readonly PaymentLockStore $locks,
        private readonly PaymentAlerts $alerts,
        private readonly Logger $logger,
        private readonly ?PaymentMonitor $monitor = null,
        private readonly MerchantNotifier $notifier = new MerchantNotifier()
    ) {
    }

    /**
     * @return array{status:string, error_code:string, order_id:int} status: WebhookEventStore::PROCESSED or IGNORED.
     * @throws \Buckmerce\NelloPay\Exception\PaymentAttemptBusyException When the order is being processed (retry later).
     */
    public function process(WebhookEvent $event): array
    {
        if ($event->batch) {
            // The plugin never creates batch checkouts (API v2).
            return self::result(WebhookEventStore::IGNORED, 'batch_checkout');
        }
        $target = PaymentState::from_checkout_status($event->status);
        if (null === $target) {
            // A status added by Nello Pay later must not block the updates behind it.
            $this->logger->log('warning', 'webhook_unknown_status', array('checkout_id' => $event->checkout_id, 'checkout_status' => $event->status));
            return self::result(WebhookEventStore::IGNORED, 'unknown_status');
        }
        $located = $this->locator->by_checkout($event->checkout_id, $event->reference_id);
        if (null === $located) {
            // A checkout of another system that shares the Nello Pay organisation, or a forged ID.
            return self::result(WebhookEventStore::IGNORED, 'unknown_checkout');
        }
        $order_id = $located['order']->get_id();
        return DatabaseMutex::with(DatabaseMutex::payment_resource($order_id), function () use ($event, $target, $order_id): array {
            $order = wc_get_order($order_id);
            // The attempt may have been replaced or restored since it was located: decide again under the lock.
            $match = $order instanceof \WC_Order ? OrderLocator::match($order, $event->checkout_id) : null;
            if (! $order instanceof \WC_Order || null === $match) {
                return self::result(WebhookEventStore::IGNORED, 'unknown_checkout', $order_id);
            }
            if (OrderLocator::MATCH_RETIRED === $match['match']) {
                return $this->apply_to_retired($order, $match['attempt_id'], $event, $target);
            }
            return $this->apply_to_current($order, $event, $target);
        });
    }

    /** @return array{status:string, error_code:string, order_id:int} */
    private function apply_to_current(\WC_Order $order, WebhookEvent $event, string $target): array
    {
        $snapshot = PaymentSnapshot::from_json((string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true));
        if (null === $snapshot) {
            return self::result(WebhookEventStore::IGNORED, 'unknown_checkout', $order->get_id());
        }
        // Every checkout is created with a reference and Nello Pay repeats it in every update. An
        // update without one — or with one that is not a reference at all, which the parser
        // reduces to nothing — proves as little as a wrong one.
        if (! hash_equals($snapshot->reference(), $event->reference_id)) {
            $this->logger->security('webhook_reference_mismatch', array('order_id' => $order->get_id(), 'checkout_id' => $event->checkout_id, 'reference' => '' === $event->reference_id ? 'missing' : 'different'));
            return self::result(WebhookEventStore::IGNORED, 'reference_mismatch', $order->get_id());
        }
        $context = array(
            'source' => 'webhook',
            'checkout_id' => $event->checkout_id,
            'status' => $event->status,
            'abort_reason' => $event->abort_reason,
            'occurred_at' => $event->modified_at,
        );
        $mismatch = PaymentState::is_authorized($target) ? self::mismatch($event, $snapshot->amount, $snapshot->currency) : '';
        if ('' !== $mismatch) {
            // Money that does not match the order is never acknowledged as its payment.
            $target = PaymentState::MANUAL_REVIEW;
            $context['reason'] = $mismatch;
        }
        $from = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
        $decision = PaymentStateMachine::decide($from, $target);
        if (in_array($decision, array(PaymentStateMachine::APPLY, PaymentStateMachine::NOOP), true)) {
            $this->record_facts($order, $event, PaymentState::is_awaiting_customer($target));
        }
        $decision = $this->projector->transition($order, $target, $context);
        if (PaymentStateMachine::CONFLICT === $decision) {
            $this->report_conflict($order, $event, $from);
            return self::result(WebhookEventStore::PROCESSED, 'state_conflict', $order->get_id());
        }
        if (PaymentStateMachine::STALE === $decision) {
            return self::result(WebhookEventStore::PROCESSED, 'stale', $order->get_id());
        }
        return self::result(WebhookEventStore::PROCESSED, '', $order->get_id());
    }

    /**
     * An update for an attempt that was replaced. Its own state is kept current in the attempt
     * history. When the customer authorized that checkout after all, it becomes the order's
     * attempt again if it still pays exactly this order; otherwise the merchant is told that a
     * payment arrived that the plugin could not assign.
     *
     * @return array{status:string, error_code:string, order_id:int}
     */
    private function apply_to_retired(\WC_Order $order, string $attempt_id, WebhookEvent $event, string $target): array
    {
        $entry = AttemptHistory::find_by_checkout($order, $event->checkout_id);
        $snapshot = null === $entry ? null : PaymentSnapshot::from_json($entry['snapshot'] ?? '');
        if (null === $entry || null === $snapshot) {
            return self::result(WebhookEventStore::IGNORED, 'unknown_checkout', $order->get_id());
        }
        if (! hash_equals($snapshot->reference(), $event->reference_id)) {
            $this->logger->security('webhook_reference_mismatch', array('order_id' => $order->get_id(), 'checkout_id' => $event->checkout_id, 'reference' => '' === $event->reference_id ? 'missing' : 'different'));
            return self::result(WebhookEventStore::IGNORED, 'reference_mismatch', $order->get_id());
        }
        $from = $entry['payment_state'] ?? '';
        $decision = PaymentStateMachine::decide($from, $target);
        if (PaymentStateMachine::APPLY === $decision && PaymentState::is_authorized($target)) {
            if ($this->can_adopt($order, $snapshot, $event)) {
                $this->adopt($order, $attempt_id, $snapshot, $entry);
                $this->logger->log('warning', 'retired_attempt_adopted', array('order_id' => $order->get_id(), 'attempt_id' => $attempt_id, 'checkout_id' => $event->checkout_id, 'checkout_status' => $event->status));
                $fresh = wc_get_order($order->get_id());
                return $fresh instanceof \WC_Order ? $this->apply_to_current($fresh, $event, $target) : self::result(WebhookEventStore::IGNORED, 'unknown_checkout', $order->get_id());
            }
            $this->record_retired($order, $attempt_id, $event, $target);
            $this->alerts->add($order, PaymentAlerts::DUPLICATE_PAYMENT, $event->status, substr($attempt_id, 0, 16));
            $order->add_order_note(sprintf(
                /* translators: 1: Nello Pay checkout ID, 2: Nello Pay status */
                __('IMPORTANT — Nello Pay reported %2$s for an earlier payment attempt of this order (checkout %1$s). It could not be assigned to the order because the order is already paid, was cancelled or its amount changed. The customer may have paid twice: check your bank account and return the money if needed.', 'buckmerce-nellopay'),
                $event->checkout_id,
                $event->status
            ));
            $this->notifier->send(
                $order,
                /* translators: %s: order number */
                sprintf(__('URGENT: unassigned bank payment for order #%s', 'buckmerce-nellopay'), $order->get_order_number()),
                sprintf(
                    /* translators: 1: order number, 2: Nello Pay status */
                    __('Nello Pay reported %2$s for an earlier payment attempt of order #%1$s. It could not be assigned to the order because the order is already paid, was cancelled or its amount changed. The customer may have paid twice: check your bank account and return the money if needed.', 'buckmerce-nellopay'),
                    $order->get_order_number(),
                    $event->status
                )
            );
            $this->logger->log('warning', 'payment_for_retired_attempt', array('order_id' => $order->get_id(), 'attempt_id' => $attempt_id, 'checkout_id' => $event->checkout_id, 'checkout_status' => $event->status));
            return self::result(WebhookEventStore::PROCESSED, 'retired_attempt_payment', $order->get_id());
        }
        if (PaymentStateMachine::APPLY === $decision) {
            $this->record_retired($order, $attempt_id, $event, $target);
        } elseif (PaymentStateMachine::CONFLICT === $decision) {
            $this->report_conflict($order, $event, $from);
            return self::result(WebhookEventStore::PROCESSED, 'state_conflict', $order->get_id());
        }
        return self::result(WebhookEventStore::PROCESSED, 'retired_attempt', $order->get_id());
    }

    /**
     * The replaced attempt may pay the order when nothing else has, the order is still the
     * order it was created for, and Nello Pay reports the amount the attempt was created with.
     */
    private function can_adopt(\WC_Order $order, PaymentSnapshot $snapshot, WebhookEvent $event): bool
    {
        if ($order->is_paid() || ! $order->has_status(array('pending', 'failed', 'on-hold'))) {
            return false;
        }
        $current = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
        if (PaymentState::is_authorized($current) || PaymentState::MANUAL_REVIEW === $current) {
            return false;
        }
        try {
            $total = Money::checkout_amount((string) $order->get_total('edit'));
        } catch (\Throwable $exception) {
            return false;
        }
        return $snapshot->order_id === $order->get_id()
            && Money::same_amount($snapshot->amount, $total)
            && $snapshot->currency === strtoupper((string) $order->get_currency())
            && '' === self::mismatch($event, $snapshot->amount, $snapshot->currency);
    }

    /**
     * Swaps the attempts: the current one is archived, the replaced one becomes current again
     * (order meta and payment index), still in the state it had before this update.
     *
     * @param array<string, string> $entry
     */
    private function adopt(\WC_Order $order, string $attempt_id, PaymentSnapshot $snapshot, array $entry): void
    {
        $current_checkout = (string) $order->get_meta(OrderMeta::CHECKOUT_ID, true);
        if ('' !== (string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true)) {
            if ('' !== $current_checkout) {
                $this->locks->retire($order->get_id(), $current_checkout);
            }
            AttemptHistory::archive($order, 'superseded_by_paid_attempt');
        }
        if (null === AttemptHistory::restore($order, $attempt_id)) {
            throw new \Buckmerce\NelloPay\Exception\PersistenceException('The earlier payment attempt could not be restored.');
        }
        if (! $this->locks->adopt($order->get_id(), $snapshot->environment, $entry['account_fp'] ?? '', $attempt_id, $snapshot->fingerprint(), $entry['checkout_id'] ?? '')) {
            throw new \Buckmerce\NelloPay\Exception\PersistenceException('The payment index could not be updated for the adopted attempt.');
        }
        OrderPersistence::save($order, array(
            OrderMeta::PAYMENT_SNAPSHOT => $snapshot->to_json(),
            OrderMeta::CHECKOUT_ID => $entry['checkout_id'] ?? '',
        ));
        $order->add_order_note(sprintf(
            /* translators: %s: Nello Pay checkout ID */
            __('Nello Pay: the customer paid through an earlier payment attempt of this order (checkout %s). That attempt is the order\'s payment again; the newer, unpaid attempt was moved to the payment history.', 'buckmerce-nellopay'),
            $entry['checkout_id'] ?? ''
        ));
        $this->monitor?->refresh($order);
    }

    private function record_retired(\WC_Order $order, string $attempt_id, WebhookEvent $event, string $target): void
    {
        $changes = array(
            'payment_state' => $target,
            'checkout_status' => $event->status,
            'last_event_at' => $event->modified_at,
        );
        if ('' !== $event->transaction_status) {
            $changes['transaction_status'] = $event->transaction_status;
        }
        if ('' !== $event->abort_reason) {
            $changes['abort_reason'] = $event->abort_reason;
        }
        if ('' !== $event->end_to_end_id) {
            $changes['end_to_end_id'] = $event->end_to_end_id;
        }
        if (AttemptHistory::update($order, $attempt_id, $changes)) {
            $order->save();
        }
    }

    /** Provider facts of the current attempt (identifiers and statuses only). */
    private function record_facts(\WC_Order $order, WebhookEvent $event, bool $customer_active): void
    {
        $order->update_meta_data(OrderMeta::CHECKOUT_STATUS, $event->status);
        if ('' !== $event->transaction_status) {
            $order->update_meta_data(OrderMeta::TRANSACTION_STATUS, $event->transaction_status);
        }
        if ('' !== $event->end_to_end_id) {
            $order->update_meta_data(OrderMeta::END_TO_END_ID, $event->end_to_end_id);
        }
        if ('' !== $event->modified_at) {
            $order->update_meta_data(OrderMeta::LAST_EVENT_AT, $event->modified_at);
        }
        if ($customer_active) {
            // The hosted session is alive now, whatever the provider's clock says.
            $order->update_meta_data(OrderMeta::LAST_ACTIVITY_AT, gmdate('c'));
        }
        $order->save();
    }

    private function report_conflict(\WC_Order $order, WebhookEvent $event, string $from): void
    {
        $this->alerts->add($order, PaymentAlerts::STATUS_CONFLICT, $event->status, substr($event->checkout_id, 0, 16));
        $order->add_order_note(sprintf(
            /* translators: 1: Nello Pay status, 2: Payment state, 3: Nello Pay checkout ID */
            __('IMPORTANT — Nello Pay reported %1$s for checkout %3$s, which contradicts the recorded outcome (%2$s). Nothing was changed automatically. Check the payment in the Nello Pay Merchant Portal and your bank account.', 'buckmerce-nellopay'),
            $event->status,
            '' === $from ? 'new' : $from,
            $event->checkout_id
        ));
        $this->notifier->send(
            $order,
            /* translators: %s: order number */
            sprintf(__('Contradictory bank payment update for order #%s', 'buckmerce-nellopay'), $order->get_order_number()),
            sprintf(
                /* translators: 1: Nello Pay status, 2: order number, 3: Payment state */
                __('Nello Pay reported %1$s for order #%2$s, which contradicts the outcome already recorded (%3$s). Nothing was changed automatically. Check the payment in the Nello Pay Merchant Portal and your bank account.', 'buckmerce-nellopay'),
                $event->status,
                $order->get_order_number(),
                '' === $from ? 'new' : $from
            )
        );
    }

    /** '' when the update agrees with the attempt, otherwise the reason code of the mismatch. */
    private static function mismatch(WebhookEvent $event, string $amount, string $currency): string
    {
        if ('' !== $event->currency && $event->currency !== $currency) {
            return 'currency_mismatch';
        }
        if (WebhookEvent::AMOUNT_UNREADABLE === $event->amount) {
            return 'amount_unreadable';
        }
        // The bank does not always report the amount; the checkout was created for the snapshot amount.
        if ($event->has_amount() && ! Money::same_amount($event->amount, $amount)) {
            return 'amount_mismatch';
        }
        return '';
    }

    /** @return array{status:string, error_code:string, order_id:int} */
    private static function result(string $status, string $error_code, int $order_id = 0): array
    {
        return array('status' => $status, 'error_code' => $error_code, 'order_id' => $order_id);
    }
}
