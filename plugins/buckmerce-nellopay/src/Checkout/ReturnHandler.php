<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Checkout;

use Buckmerce\NelloPay\Payment\MonitoringPolicy;
use Buckmerce\NelloPay\Payment\OrderMeta;
use Buckmerce\NelloPay\Payment\PaymentMonitor;
use Buckmerce\NelloPay\Payment\PaymentSnapshot;
use Buckmerce\NelloPay\Payment\PaymentState;
use Buckmerce\NelloPay\Payment\ReturnUrls;
use Buckmerce\NelloPay\Persistence\DatabaseMutex;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * The customer's way back from Nello Pay.
 *
 * Nello Pay redirects to the order's own WooCommerce pages: the order-received page after a
 * payment, the order-pay page after a failure or a cancellation. The result named in the
 * address is never evidence about the payment — only the webhook is. A "fail" or "cancel"
 * return is remembered as a hint that lets the customer start a new attempt at once instead
 * of being sent back to a checkout that Nello Pay already ended.
 */
final class ReturnHandler
{
    public function register(): void
    {
        add_action('template_redirect', array($this, 'handle'), 5);
        add_filter('woocommerce_cancel_unpaid_order', array($this, 'keep_order_during_checkout'), 10, 2);
    }

    public function handle(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- A redirect from Nello Pay carries no nonce; the order key and the attempt ID are verified in process().
        if (! isset($_GET[ReturnUrls::RESULT_ARG]) || ! function_exists('is_wc_endpoint_url') || ! is_wc_endpoint_url('order-pay')) {
            return;
        }
        $result = is_string($_GET[ReturnUrls::RESULT_ARG]) ? sanitize_key(wp_unslash($_GET[ReturnUrls::RESULT_ARG])) : '';
        $attempt = isset($_GET[ReturnUrls::ATTEMPT_ARG]) && is_string($_GET[ReturnUrls::ATTEMPT_ARG]) ? sanitize_key(wp_unslash($_GET[ReturnUrls::ATTEMPT_ARG])) : '';
        $order_key = isset($_GET['key']) && is_string($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $redirect = $this->process(absint(get_query_var('order-pay')), $order_key, $result, $attempt);
        if ('' !== $redirect) {
            wp_safe_redirect($redirect);
            exit;
        }
    }

    /**
     * Handles a "fail" or "cancel" return.
     *
     * @return string The order-pay address without the return arguments, or '' when the request is not a valid return.
     */
    public function process(int $order_id, string $order_key, string $result, string $attempt_id): string
    {
        if (! in_array($result, array(ReturnUrls::FAIL, ReturnUrls::CANCEL), true) || 1 !== preg_match('/^[a-f0-9]{32}$/', $attempt_id)) {
            return '';
        }
        $order = $order_id > 0 ? wc_get_order($order_id) : null;
        if (! $order instanceof \WC_Order || '' === $order_key || ! hash_equals((string) $order->get_order_key(), $order_key)) {
            return '';
        }
        $this->remember($order->get_id(), $result, $attempt_id);
        if (function_exists('wc_add_notice')) {
            wc_add_notice(
                ReturnUrls::CANCEL === $result
                    ? __('You cancelled the bank payment. No money was taken. You can try again or choose another payment method.', 'buckmerce-nellopay')
                    : __('The bank payment was not completed. No money was taken. You can try again or choose another payment method.', 'buckmerce-nellopay'),
                'notice'
            );
        }
        return $order->get_checkout_payment_url(false);
    }

    /**
     * Remembers that the customer came back without paying. Only for the order's current
     * attempt and only while the customer has not authorized anything; the payment state
     * itself never changes here.
     */
    private function remember(int $order_id, string $result, string $attempt_id): void
    {
        $mutex = new DatabaseMutex();
        try {
            if (! $mutex->acquire(DatabaseMutex::payment_resource($order_id))) {
                // The order is being processed; the hint is optional.
                return;
            }
        } catch (\Throwable $exception) {
            return;
        }
        try {
            $order = wc_get_order($order_id);
            if (! $order instanceof \WC_Order) {
                return;
            }
            $snapshot = PaymentSnapshot::from_json((string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true));
            if (
                null === $snapshot
                || ! hash_equals($snapshot->attempt_id, $attempt_id)
                || ! PaymentState::is_awaiting_customer((string) $order->get_meta(OrderMeta::PAYMENT_STATE, true))
            ) {
                return;
            }
            $order->update_meta_data(OrderMeta::RETURN_RESULT, $result);
            $order->save();
        } finally {
            $mutex->release();
        }
    }

    /**
     * WooCommerce cancels unpaid checkout orders after the hold-stock window. While the
     * customer may still be paying inside Nello Pay, cancelling would let them pay for a
     * cancelled order, so the order stays pending until the hosted session has certainly ended.
     */
    public function keep_order_during_checkout(bool $cancel, \WC_Order $order): bool
    {
        if (! $cancel || Settings::GATEWAY_ID !== $order->get_payment_method()) {
            return $cancel;
        }
        if (
            PaymentState::is_awaiting_customer((string) $order->get_meta(OrderMeta::PAYMENT_STATE, true))
            && '' === (string) $order->get_meta(OrderMeta::RETURN_RESULT, true)
            && MonitoringPolicy::session_may_be_open(PaymentMonitor::last_activity($order), time())
        ) {
            return false;
        }
        return $cancel;
    }
}
