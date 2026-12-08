<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

use Buckmerce\NelloPay\Exception\CheckoutStillOpenException;
use Buckmerce\NelloPay\Exception\ConfigurationException;
use Buckmerce\NelloPay\Exception\PaymentAttemptBusyException;
use Buckmerce\NelloPay\Exception\PaymentException;
use Buckmerce\NelloPay\Exception\PersistenceException;
use Buckmerce\NelloPay\Gateway\GatewayAvailability;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\NelloPay\Checkout\CheckoutRequest;
use Buckmerce\NelloPay\NelloPay\Checkout\CheckoutService;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayApiException;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayException;
use Buckmerce\NelloPay\NelloPay\Market;
use Buckmerce\NelloPay\NelloPay\NelloPayEnvironment;
use Buckmerce\NelloPay\Persistence\DatabaseMutex;
use Buckmerce\NelloPay\Persistence\PaymentLockStatus;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;
use Buckmerce\NelloPay\Persistence\PaymentReservation;
use Buckmerce\NelloPay\Settings\Settings;
use Buckmerce\NelloPay\Support\Money;

/**
 * Creates, reuses or safely replaces the single active Nello Pay checkout of a WooCommerce
 * order and tells the gateway where to send the customer.
 *
 * Duplicate-payment safety:
 * - all work for one order runs under a connection-bound DatabaseMutex;
 * - checkout creation is fenced by a durable reservation row (owner token + lease);
 * - a customer can only pay a checkout whose address they received, and an address is only
 *   handed out for the one checkout stored on the order;
 * - repeated requests within the reuse window get the same address instead of a new checkout;
 * - a checkout is replaced only when it ended without money, when its address can no longer
 *   be opened and no bank payment is waiting for approval, or when the customer came back
 *   from Nello Pay without paying;
 * - a replaced checkout stays known: money that still arrives for it is assigned to the order
 *   or reported, never lost (WebhookEventProcessor).
 */
final class PaymentAttemptService
{
    /** The last checkout request Nello Pay definitively refused (time, code, reason) for merchant diagnostics. */
    public const LAST_CHECKOUT_ERROR_OPTION = 'buckmerce_nellopay_last_checkout_error';

    private const REUSE = 'reuse';
    private const REPLACE = 'replace';

    /** @param \Closure(): CheckoutService $checkouts Resolved only when a checkout must be created. */
    public function __construct(
        private readonly Settings $settings,
        private readonly \Closure $checkouts,
        private readonly OrderPaymentProjector $projector,
        private readonly PaymentLockStore $locks,
        private readonly PaymentAlerts $alerts,
        private readonly Logger $logger
    ) {
    }

    /**
     * Called from process_payment(). Ensures the order has a usable checkout.
     *
     * @throws PaymentException
     */
    public function start(\WC_Order $order): StartResult
    {
        return DatabaseMutex::with(DatabaseMutex::payment_resource($order->get_id()), function (DatabaseMutex $mutex) use ($order): StartResult {
            return $this->ensure_active_checkout($this->reload($order->get_id()), $mutex);
        });
    }

    /** @throws PaymentException */
    private function ensure_active_checkout(\WC_Order $order, DatabaseMutex $mutex): StartResult
    {
        if (Settings::GATEWAY_ID !== $order->get_payment_method()) {
            throw new PaymentException('The order does not use this payment method.');
        }
        $state = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
        if (PaymentState::MANUAL_REVIEW === $state) {
            throw new PaymentException('This payment requires merchant review before it can continue.');
        }
        if (PaymentState::is_authorized($state)) {
            return new StartResult(StartResult::AUTHORIZED);
        }
        if (! $order->needs_payment()) {
            throw new PaymentException('This order cannot be paid.');
        }
        $environment = $this->settings->environment_name();
        $currency = strtoupper((string) $order->get_currency());
        // New money movement requires a gateway that accepts new payments (enabled and complete).
        $problems = GatewayAvailability::problems($this->settings, $currency, GatewayAvailability::site_uses_https());
        $market = $this->settings->market();
        if (array() !== $problems || null === $market) {
            throw new ConfigurationException('Pay by Bank does not accept new payments: ' . esc_html(implode(', ', $problems)));
        }
        $amount = Money::checkout_amount((string) $order->get_total('edit'));

        $checkout_id = (string) $order->get_meta(OrderMeta::CHECKOUT_ID, true);
        if ('' === $checkout_id) {
            $checkout_id = $this->recover_checkout($order);
            $order = $this->reload($order->get_id());
        }
        if ('' !== $checkout_id) {
            $decision = $this->evaluate_existing($order, $checkout_id, $amount, $currency, $environment);
            if (self::REUSE === $decision) {
                return new StartResult(StartResult::REDIRECT, (string) $order->get_meta(OrderMeta::REDIRECT_URL, true));
            }
            $order = $this->reload($order->get_id());
        }
        return new StartResult(StartResult::REDIRECT, $this->create_checkout($order, $mutex, $market, $environment, $amount, $currency));
    }

    /**
     * A crash after the lock row recorded the checkout but before order meta was saved leaves
     * the checkout only in the reservation row. Adopt it when the stored snapshot is exactly
     * the one the reservation was created for.
     */
    private function recover_checkout(\WC_Order $order): string
    {
        $row = $this->locks->row($order->get_id());
        if (null === $row || PaymentLockStatus::CREATED !== $row['status'] || '' === $row['checkout_id']) {
            return '';
        }
        $snapshot = PaymentSnapshot::from_json((string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true));
        if (null === $snapshot || ! hash_equals($row['snapshot_hash'], $snapshot->fingerprint())) {
            $this->projector->transition($order, PaymentState::MANUAL_REVIEW, array('source' => 'recovery', 'reason' => 'reservation_snapshot_mismatch'));
            throw new PaymentException('The saved payment attempt is inconsistent and requires merchant review.');
        }
        $order->update_meta_data(OrderMeta::CHECKOUT_ID, $row['checkout_id']);
        if (NelloPayEnvironment::is_checkout_url($row['redirect_url'])) {
            $order->update_meta_data(OrderMeta::REDIRECT_URL, $row['redirect_url']);
        }
        if ('' === (string) $order->get_meta(OrderMeta::CHECKOUT_CREATED_AT, true)) {
            $order->update_meta_data(OrderMeta::CHECKOUT_CREATED_AT, $snapshot->created_at);
            $order->update_meta_data(OrderMeta::LAST_ACTIVITY_AT, $snapshot->created_at);
        }
        OrderPersistence::save($order, array(OrderMeta::CHECKOUT_ID => $row['checkout_id']));
        if (in_array((string) $order->get_meta(OrderMeta::PAYMENT_STATE, true), array(PaymentState::CHECKOUT_CREATING, PaymentState::CHECKOUT_UNCERTAIN), true)) {
            $this->projector->transition($order, PaymentState::CHECKOUT_CREATED, array('source' => 'recovery', 'checkout_id' => $row['checkout_id']));
        }
        $this->logger->log('warning', 'checkout_recovered', array('order_id' => $order->get_id(), 'checkout_id' => $row['checkout_id']));
        return $row['checkout_id'];
    }

    /**
     * @return string REUSE or REPLACE
     * @throws PaymentException
     */
    private function evaluate_existing(\WC_Order $order, string $checkout_id, string $amount, string $currency, string $environment): string
    {
        $snapshot = PaymentSnapshot::from_json((string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true));
        if (null === $snapshot) {
            $this->projector->transition($order, PaymentState::MANUAL_REVIEW, array('source' => 'checkout', 'reason' => 'missing_snapshot'));
            throw new PaymentException('The saved payment attempt is incomplete and requires merchant review.');
        }
        $state = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
        if (! PaymentState::is_awaiting_customer($state)) {
            // The checkout ended without money (failed, cancelled, timed out, abandoned).
            $this->retire($order, $checkout_id, 'checkout_' . ('' === $state ? 'unknown' : $state));
            return self::REPLACE;
        }
        $now = time();
        $returned = (string) $order->get_meta(OrderMeta::RETURN_RESULT, true);
        $unchanged = $snapshot->matches($order->get_id(), $amount, $currency, $environment)
            && hash_equals((string) $order->get_meta(OrderMeta::ACCOUNT_FINGERPRINT, true), $this->settings->account_fingerprint());
        $created_at = PaymentMonitor::time((string) $order->get_meta(OrderMeta::CHECKOUT_CREATED_AT, true));
        if ('' === $returned && $unchanged && MonitoringPolicy::link_reusable($created_at, $now) && NelloPayEnvironment::is_checkout_url((string) $order->get_meta(OrderMeta::REDIRECT_URL, true))) {
            // Double click, repeated process_payment(), browser back: the same checkout again.
            return self::REUSE;
        }
        $last_activity = PaymentMonitor::last_activity($order);
        if ('' === $returned && PaymentState::PAYMENT_CREATED === $state && MonitoringPolicy::session_may_be_open($last_activity, $now)) {
            // A bank payment exists and may be approved at any moment (for example in the bank's
            // app). A second checkout now could make the customer approve two payments.
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An integer; the exception message is a fixed string.
            throw new CheckoutStillOpenException(MonitoringPolicy::session_seconds_left($last_activity, $now));
        }
        if ('' !== $returned) {
            $reason = 'customer_returned_' . $returned;
        } elseif (! $unchanged) {
            $reason = 'order_changed';
        } else {
            $reason = 'checkout_link_expired';
        }
        $this->retire($order, $checkout_id, $reason);
        return self::REPLACE;
    }

    /**
     * @return string The address of the hosted checkout.
     * @throws PaymentException
     */
    private function create_checkout(\WC_Order $order, DatabaseMutex $mutex, Market $market, string $environment, string $amount, string $currency): string
    {
        $snapshot = PaymentSnapshot::create($order->get_id(), $amount, $currency, $environment);
        $account = $this->settings->account_fingerprint();
        $reservation = $this->locks->acquire($order->get_id(), $environment, $snapshot->attempt_id, $account);
        if (PaymentReservation::ERROR === $reservation->status) {
            throw new PersistenceException('The payment reservation could not be created.');
        }
        if (PaymentReservation::BUSY === $reservation->status) {
            throw new PaymentAttemptBusyException('A bank payment for this order is already being prepared. Please retry shortly.');
        }
        if (PaymentReservation::ACTIVE_CHECKOUT === $reservation->status) {
            $this->projector->transition($order, PaymentState::MANUAL_REVIEW, array('source' => 'checkout', 'reason' => 'orphaned_reservation'));
            throw new PaymentException('An unrecorded bank payment exists for this order and requires merchant review.');
        }
        $token = $reservation->owner_token;

        try {
            $from = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
            if (PaymentState::CHECKOUT_CREATING === $from) {
                // The reservation was reclaimable, so the previous creator is gone and its
                // outcome is unknown. Record that before starting a new attempt.
                $this->projector->transition($order, PaymentState::CHECKOUT_UNCERTAIN, array('source' => 'checkout', 'failure_code' => 'abandoned_attempt'));
                $order = $this->reload($order->get_id());
                $from = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
            }
            if ('' !== (string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true)) {
                // A previous attempt that never got a checkout (rejected or unknown creation) stays auditable.
                AttemptHistory::archive($order, 'replaced_' . ('' === $from ? 'new' : $from));
            }
            foreach (AttemptHistory::attempt_keys() as $key) {
                $order->delete_meta_data($key);
            }
            $order->update_meta_data(OrderMeta::PAYMENT_STATE, PaymentState::CHECKOUT_CREATING);
            $order->update_meta_data(OrderMeta::PAYMENT_SNAPSHOT, $snapshot->to_json());
            $order->update_meta_data(OrderMeta::ENVIRONMENT, $environment);
            $order->update_meta_data(OrderMeta::ACCOUNT_FINGERPRINT, $account);
            // The snapshot must be durable before any remote side effect.
            OrderPersistence::save($order, array(
                OrderMeta::PAYMENT_STATE => PaymentState::CHECKOUT_CREATING,
                OrderMeta::PAYMENT_SNAPSHOT => $snapshot->to_json(),
                OrderMeta::CHECKOUT_ID => null,
            ));
        } catch (\Throwable $exception) {
            $this->locks->mark_failed($order->get_id(), $token, 'order_save_failed');
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Chained previous exception for diagnostics; the message is a fixed string.
            throw new PersistenceException('The payment attempt could not be saved.', 0, $exception);
        }

        // Last local checks before the remote side effect; any failure here fails closed.
        try {
            $mutex->assert_owned();
            if (! $this->locks->begin_creation($order->get_id(), $token, $snapshot->fingerprint())) {
                throw new PersistenceException('The payment reservation changed before creation.');
            }
            $mutex->assert_owned();
        } catch (\Throwable $exception) {
            $this->locks->mark_failed($order->get_id(), $token, 'reservation_lost');
            $this->record_state($order->get_id(), PaymentState::CHECKOUT_REJECTED, 'reservation_lost');
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Chained previous exception for diagnostics; the message is a fixed string.
            throw new PaymentException('The payment could not be reserved safely. Please retry.', 0, $exception);
        }

        try {
            $request = CheckoutRequest::build(
                $snapshot,
                $market,
                Market::language_for_locale(function_exists('determine_locale') ? (string) determine_locale() : ''),
                CheckoutRequest::remittance_info($this->settings->remittance_template(), (string) $order->get_order_number(), $market->remittance_max),
                $this->settings->client_name(),
                ReturnUrls::for_order($order, $snapshot->attempt_id),
                /**
                 * Optional checkout fields: a receiving account other than the one saved in the
                 * Nello Pay Merchant Portal ("creditorAccount", "creditorAddress") and the branding
                 * identifiers issued by Neonomics ("customerLogoName", "whiteLabel"). Any other key
                 * and any malformed value is ignored (CheckoutRequest::optional_fields()).
                 *
                 * @param array<string, mixed> $options Empty by default.
                 * @param \WC_Order            $order   The order being paid.
                 */
                CheckoutRequest::optional_fields(apply_filters('buckmerce_nellopay_checkout_options', array(), $order))
            );
            $session = ($this->checkouts)()->create($request);
        } catch (NelloPayException $exception) {
            if ($exception->is_ambiguous()) {
                $this->locks->mark_uncertain($order->get_id(), $token, $exception->safe_code());
                $this->record_state($order->get_id(), PaymentState::CHECKOUT_UNCERTAIN, $exception->safe_code());
            } else {
                $this->locks->mark_failed($order->get_id(), $token, $exception->safe_code());
                $this->record_state($order->get_id(), PaymentState::CHECKOUT_REJECTED, $exception->safe_code());
                // e.g. "Mismatch between country and creditor account": the merchant must fix the configuration.
                update_option(self::LAST_CHECKOUT_ERROR_OPTION, array(
                    'at' => gmdate('c'),
                    'code' => $exception->safe_code(),
                    'message' => $exception instanceof NelloPayApiException ? $exception->error_message : '',
                    'correlation_id' => $exception->correlation_id(),
                ), false);
            }
            $this->logger->log('error', 'checkout_create_failed', array(
                'order_id' => $order->get_id(),
                'correlation_id' => $exception->correlation_id(),
                'error_code' => $exception->safe_code(),
                'ambiguous' => $exception->is_ambiguous(),
            ));
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Chained previous exception for diagnostics; the message is a fixed string.
            throw new PaymentException('The bank payment could not be started.', 0, $exception);
        } catch (ConfigurationException $exception) {
            $this->locks->mark_failed($order->get_id(), $token, 'configuration');
            $this->record_state($order->get_id(), PaymentState::CHECKOUT_REJECTED, 'configuration');
            throw $exception;
        }

        if (! $this->locks->mark_created($order->get_id(), $token, $session->id, $session->redirect_url)) {
            // Another worker owns the reservation now; the address of this checkout is never handed out.
            $this->logger->log('warning', 'checkout_orphaned', array('order_id' => $order->get_id(), 'checkout_id' => $session->id, 'correlation_id' => $session->correlation_id));
            throw new PaymentAttemptBusyException('The payment reservation was taken over by another request. Please retry.');
        }
        try {
            $order = $this->reload($order->get_id());
            $now = gmdate('c');
            $order->update_meta_data(OrderMeta::CHECKOUT_ID, $session->id);
            $order->update_meta_data(OrderMeta::REDIRECT_URL, $session->redirect_url);
            $order->update_meta_data(OrderMeta::CHECKOUT_CREATED_AT, $now);
            $order->update_meta_data(OrderMeta::LAST_ACTIVITY_AT, $now);
            $order->update_meta_data(OrderMeta::CORRELATION_ID, $session->correlation_id);
            if ('' !== $session->payee_status) {
                $order->update_meta_data(OrderMeta::PAYEE_VERIFICATION, $session->payee_status);
            }
            OrderPersistence::save($order, array(OrderMeta::CHECKOUT_ID => $session->id));
            $this->projector->transition($order, PaymentState::CHECKOUT_CREATED, array('source' => 'checkout', 'checkout_id' => $session->id));
        } catch (\Throwable $exception) {
            // The checkout is durable in the reservation row and will be adopted by the next request.
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Chained previous exception for diagnostics; the message is a fixed string.
            throw new PaymentException('The bank payment was prepared but could not be saved. Please retry.', 0, $exception);
        }
        delete_option(self::LAST_CHECKOUT_ERROR_OPTION);
        if ($session->payee_needs_attention()) {
            // Nello Pay still created the checkout, but the receiving account needs the merchant's attention.
            $this->alerts->add_global($order, PaymentAlerts::PAYEE_VERIFICATION, $session->payee_status);
        }
        $this->logger->log('info', 'checkout_created', array('order_id' => $order->get_id(), 'checkout_id' => $session->id, 'correlation_id' => $session->correlation_id, 'environment' => $environment));
        do_action('buckmerce_nellopay_checkout_created', $order, $session->id);
        return $session->redirect_url;
    }

    /** Archives the active attempt and releases the reservation for exactly one new attempt. */
    private function retire(\WC_Order $order, string $checkout_id, string $reason): void
    {
        if (! $this->locks->retire($order->get_id(), $checkout_id)) {
            throw new PersistenceException('The previous payment attempt could not be retired.');
        }
        $entry = AttemptHistory::archive($order, $reason);
        OrderPersistence::save($order, array(OrderMeta::PAYMENT_STATE => null, OrderMeta::CHECKOUT_ID => null));
        $order->add_order_note(sprintf(
            /* translators: 1: Nello Pay checkout ID, 2: reason code */
            __('Nello Pay: previous bank payment attempt replaced (checkout %1$s, %2$s). Its details are kept in the payment history; a later update for it is not lost.', 'buckmerce-nellopay'),
            $checkout_id,
            $reason
        ));
        $this->logger->log('info', 'payment_attempt_retired', array('order_id' => $order->get_id(), 'attempt_id' => $entry['attempt_id'], 'checkout_id' => $checkout_id, 'reason' => $reason));
    }

    private function record_state(int $order_id, string $state, string $code): void
    {
        try {
            $this->projector->transition($this->reload($order_id), $state, array('source' => 'checkout', 'failure_code' => $code));
        } catch (\Throwable $exception) {
            // The reservation row remains the authoritative fail-closed record.
            $this->logger->log('error', 'payment_state_record_failed', array('order_id' => $order_id, 'error_code' => Logger::fingerprint($exception->getMessage())));
        }
    }

    private function reload(int $order_id): \WC_Order
    {
        $order = wc_get_order($order_id);
        if (! $order instanceof \WC_Order) {
            throw new PaymentException('The order could not be loaded.');
        }
        return $order;
    }
}
