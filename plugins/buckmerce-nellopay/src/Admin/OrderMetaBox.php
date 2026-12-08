<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Admin;

use Buckmerce\NelloPay\Container;
use Buckmerce\NelloPay\Exception\PaymentAttemptBusyException;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\Payment\AttemptHistory;
use Buckmerce\NelloPay\Payment\AttemptWatchdog;
use Buckmerce\NelloPay\Payment\ManualActions;
use Buckmerce\NelloPay\Payment\OrderMeta;
use Buckmerce\NelloPay\Payment\PaymentAlerts;
use Buckmerce\NelloPay\Payment\PaymentSnapshot;
use Buckmerce\NelloPay\Payment\PaymentState;

/**
 * The plugin's panel on the WooCommerce order screen (HPOS and legacy): current attempt, Nello Pay
 * identifiers and statuses, earlier attempts and alerts, plus explicit actions. Rendering
 * reads local data only, and no action contacts Nello Pay: it has no API to read a payment.
 */
final class OrderMetaBox
{
    public const CONFIRM_ACTION = 'bmnp_confirm_funds';
    public const REJECT_ACTION = 'bmnp_reject_funds';
    public const REVIEW_ACTION = 'bmnp_resolve_review';

    public function register(): void
    {
        add_action('woocommerce_admin_order_data_after_order_details', array($this, 'render'));
        add_action('admin_post_' . self::CONFIRM_ACTION, array($this, 'confirm_funds'));
        add_action('admin_post_' . self::REJECT_ACTION, array($this, 'reject_funds'));
        add_action('admin_post_' . self::REVIEW_ACTION, array($this, 'resolve_review'));
    }

    public function render(\WC_Order $order): void
    {
        if (! AttemptWatchdog::is_buckmerce_order($order) || ! current_user_can('manage_woocommerce')) {
            return;
        }
        $meta = static fn (string $key): string => (string) $order->get_meta($key, true);
        $snapshot = PaymentSnapshot::from_json($meta(OrderMeta::PAYMENT_SNAPSHOT));
        $state = $meta(OrderMeta::PAYMENT_STATE);
        $rows = array(
            __('Payment state', 'buckmerce-nellopay') => $state,
            __('Environment', 'buckmerce-nellopay') => $meta(OrderMeta::ENVIRONMENT),
            __('Payment attempt', 'buckmerce-nellopay') => null !== $snapshot ? $snapshot->attempt_id : '',
            __('Attempt created', 'buckmerce-nellopay') => null !== $snapshot ? $snapshot->created_at : '',
            __('Amount', 'buckmerce-nellopay') => null !== $snapshot ? $snapshot->amount . ' ' . $snapshot->currency : '',
            __('Reference sent to Nello Pay', 'buckmerce-nellopay') => null !== $snapshot ? $snapshot->reference() : '',
            __('Checkout ID', 'buckmerce-nellopay') => $meta(OrderMeta::CHECKOUT_ID),
            __('Checkout status (Nello Pay)', 'buckmerce-nellopay') => $meta(OrderMeta::CHECKOUT_STATUS),
            __('Transaction status (Nello Pay)', 'buckmerce-nellopay') => $meta(OrderMeta::TRANSACTION_STATUS),
            __('End-to-end ID', 'buckmerce-nellopay') => $meta(OrderMeta::END_TO_END_ID),
            __('Checkout created', 'buckmerce-nellopay') => $meta(OrderMeta::CHECKOUT_CREATED_AT),
            __('Approved by the customer', 'buckmerce-nellopay') => $meta(OrderMeta::INITIATED_AT),
            __('Funds confirmed', 'buckmerce-nellopay') => $meta(OrderMeta::COMPLETED_AT),
            __('Last update from Nello Pay', 'buckmerce-nellopay') => $meta(OrderMeta::LAST_EVENT_AT),
            __('Abort reason', 'buckmerce-nellopay') => $meta(OrderMeta::ABORT_REASON),
            __('Failure code', 'buckmerce-nellopay') => $meta(OrderMeta::FAILURE_CODE),
            __('Customer returned', 'buckmerce-nellopay') => $meta(OrderMeta::RETURN_RESULT),
            __('Payee verification', 'buckmerce-nellopay') => $meta(OrderMeta::PAYEE_VERIFICATION),
            __('Manual review reason', 'buckmerce-nellopay') => $meta(OrderMeta::MANUAL_REVIEW_REASON),
            __('Nello Pay correlation ID', 'buckmerce-nellopay') => $meta(OrderMeta::CORRELATION_ID),
            __('Nello Pay account fingerprint', 'buckmerce-nellopay') => $meta(OrderMeta::ACCOUNT_FINGERPRINT),
        );
        echo '<div class="bmnp-order-panel" style="clear:both;padding-top:12px"><h3>' . esc_html__('Nello Pay', 'buckmerce-nellopay') . '</h3>';
        $notice_key = 'bmnp_order_notice_' . get_current_user_id() . '_' . $order->get_id();
        $notice = get_transient($notice_key);
        if (is_array($notice) && isset($notice['type'], $notice['message'])) {
            echo '<div class="notice inline ' . esc_attr('success' === $notice['type'] ? 'notice-success' : 'notice-error') . '"><p>' . esc_html((string) $notice['message']) . '</p></div>';
            delete_transient($notice_key);
        }
        foreach (( new PaymentAlerts() )->for_order($order->get_id()) as $alert) {
            $critical = in_array($alert['type'], PaymentAlerts::CRITICAL, true);
            echo '<div class="notice inline ' . esc_attr($critical ? 'notice-error' : 'notice-warning') . '"><p><strong>' . esc_html(PaymentAlerts::message($alert)) . '</strong></p></div>';
        }
        if (PaymentState::PAYMENT_INITIATED === $state) {
            echo '<p class="bmnp-order-hint">' . esc_html__('The customer approved this payment; Nello Pay reports the funds when the bank transfers them. Fulfil the order after the funds are confirmed.', 'buckmerce-nellopay') . '</p>';
        }
        echo '<table class="widefat striped"><tbody>';
        foreach ($rows as $label => $value) {
            if ('' !== $value) {
                echo '<tr><th scope="row">' . esc_html($label) . '</th><td><code>' . esc_html($value) . '</code></td></tr>';
            }
        }
        echo '</tbody></table>';
        $this->render_attempts(AttemptHistory::all($order));
        $this->render_actions($order, $state);
        echo '<p class="description bmnp-order-refunds">' . esc_html__('Refunds: Nello Pay has no refund function. Send the money back by bank transfer, then record it here with “Refund manually”.', 'buckmerce-nellopay') . '</p>';
        echo '</div>';
    }

    /** @param list<array<string, string>> $attempts */
    private function render_attempts(array $attempts): void
    {
        if (array() === $attempts) {
            return;
        }
        echo '<h4>' . esc_html__('Earlier payment attempts', 'buckmerce-nellopay') . '</h4><table class="widefat striped"><thead><tr>';
        foreach (array(__('Created', 'buckmerce-nellopay'), __('Amount', 'buckmerce-nellopay'), __('State', 'buckmerce-nellopay'), __('Checkout ID', 'buckmerce-nellopay'), __('Nello Pay status', 'buckmerce-nellopay'), __('Replaced', 'buckmerce-nellopay')) as $heading) {
            echo '<th scope="col">' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach (array_reverse($attempts) as $attempt) {
            $outcome = trim(($attempt['checkout_status'] ?? '') . ' ' . ($attempt['abort_reason'] ?? '') . ' ' . ($attempt['failure_code'] ?? ''));
            echo '<tr><td>' . esc_html($attempt['created_at'] ?? '') . '</td><td>' . esc_html(($attempt['amount'] ?? '') . ' ' . ($attempt['currency'] ?? '')) . '</td>';
            echo '<td>' . esc_html($attempt['payment_state'] ?? '') . '</td><td><code>' . esc_html($attempt['checkout_id'] ?? '') . '</code></td>';
            echo '<td>' . esc_html($outcome) . '</td><td>' . esc_html(($attempt['retired_at'] ?? '') . ' (' . ($attempt['reason'] ?? '') . ')') . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    private function render_actions(\WC_Order $order, string $state): void
    {
        $links = array();
        if (in_array($state, ManualActions::AWAITING_MERCHANT, true)) {
            $confirm = __('Mark this order as paid? Do this only after you saw the money on your bank account.', 'buckmerce-nellopay');
            $reject = __('Record that this payment was not received? The order becomes Failed and the customer can pay again.', 'buckmerce-nellopay');
            $links[] = '<a class="button button-primary" href="' . esc_url(self::action_url(self::CONFIRM_ACTION, $order)) . '" onclick="return window.confirm(' . esc_attr((string) wp_json_encode($confirm)) . ');">' . esc_html__('Funds received: mark as paid', 'buckmerce-nellopay') . '</a>';
            $links[] = '<a class="button" href="' . esc_url(self::action_url(self::REJECT_ACTION, $order)) . '" onclick="return window.confirm(' . esc_attr((string) wp_json_encode($reject)) . ');">' . esc_html__('Funds not received', 'buckmerce-nellopay') . '</a>';
        }
        if (PaymentState::MANUAL_REVIEW === $state) {
            foreach (array('fulfil' => __('Reviewed: fulfil manually', 'buckmerce-nellopay'), 'refunded' => __('Reviewed: refunded', 'buckmerce-nellopay'), 'contacted_customer' => __('Reviewed: customer contacted', 'buckmerce-nellopay')) as $decision => $label) {
                $links[] = '<a class="button" href="' . esc_url(self::action_url(self::REVIEW_ACTION, $order, array('decision' => $decision))) . '">' . esc_html($label) . '</a>';
            }
            if (ManualActions::can_release($order)) {
                $links[] = '<a class="button" href="' . esc_url(self::action_url(self::REVIEW_ACTION, $order, array('decision' => 'other', 'release' => '1'))) . '">' . esc_html__('Let the customer pay again', 'buckmerce-nellopay') . '</a>';
            }
        }
        if (array() !== $links) {
            echo '<p class="bmnp-order-actions">' . implode(' ', $links) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped above.
        }
    }

    /** @param array<string, string> $args */
    private static function action_url(string $action, \WC_Order $order, array $args = array()): string
    {
        return wp_nonce_url(add_query_arg(array('action' => $action, 'order_id' => $order->get_id()) + $args, admin_url('admin-post.php')), $action . '_' . $order->get_id());
    }

    public function confirm_funds(): void
    {
        $order = $this->authorize(self::CONFIRM_ACTION);
        try {
            $result = ( new Container() )->manual_actions()->confirm_funds($order, get_current_user_id());
            $notice = 'confirmed' === $result
                ? array('type' => 'success', 'message' => __('The order was marked as paid.', 'buckmerce-nellopay'))
                : array('type' => 'error', 'message' => __('This payment is not waiting for your confirmation any more. Reload the order to see its current state.', 'buckmerce-nellopay'));
        } catch (PaymentAttemptBusyException $exception) {
            $notice = array('type' => 'error', 'message' => __('The payment is being processed right now. Try again in a moment.', 'buckmerce-nellopay'));
        } catch (\Throwable $exception) {
            ( new Logger() )->log('warning', 'manual_confirmation_failed', array('order_id' => $order->get_id(), 'error_code' => Logger::fingerprint($exception->getMessage())));
            $notice = array('type' => 'error', 'message' => __('The confirmation could not be saved. Nothing was changed; see the Nello Pay logs.', 'buckmerce-nellopay'));
        }
        $this->finish($order, $notice);
    }

    public function reject_funds(): void
    {
        $order = $this->authorize(self::REJECT_ACTION);
        try {
            $result = ( new Container() )->manual_actions()->reject_funds($order, get_current_user_id());
            $notice = 'rejected' === $result
                ? array('type' => 'success', 'message' => __('The payment was recorded as not received.', 'buckmerce-nellopay'))
                : array('type' => 'error', 'message' => __('This payment is not waiting for your confirmation any more. Reload the order to see its current state.', 'buckmerce-nellopay'));
        } catch (PaymentAttemptBusyException $exception) {
            $notice = array('type' => 'error', 'message' => __('The payment is being processed right now. Try again in a moment.', 'buckmerce-nellopay'));
        } catch (\Throwable $exception) {
            ( new Logger() )->log('warning', 'manual_rejection_failed', array('order_id' => $order->get_id(), 'error_code' => Logger::fingerprint($exception->getMessage())));
            $notice = array('type' => 'error', 'message' => __('The decision could not be saved. Nothing was changed; see the Nello Pay logs.', 'buckmerce-nellopay'));
        }
        $this->finish($order, $notice);
    }

    public function resolve_review(): void
    {
        $order = $this->authorize(self::REVIEW_ACTION);
        $decision = isset($_GET['decision']) && is_string($_GET['decision']) ? sanitize_key(wp_unslash($_GET['decision'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in authorize().
        $release = isset($_GET['release']) && '1' === $_GET['release']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in authorize().
        if (! in_array($decision, ManualActions::DECISIONS, true)) {
            wp_die(esc_html__('Unknown decision.', 'buckmerce-nellopay'), '', array('response' => 400));
        }
        try {
            $result = ( new Container() )->manual_actions()->resolve_review($order, $decision, $release, get_current_user_id());
            $notice = match ($result) {
                'released' => array('type' => 'success', 'message' => __('Review recorded. The customer can pay for this order again.', 'buckmerce-nellopay')),
                'recorded' => array('type' => 'success', 'message' => __('Review decision recorded.', 'buckmerce-nellopay')),
                default => array('type' => 'error', 'message' => __('This payment cannot be released: the customer approved it or may still be paying.', 'buckmerce-nellopay')),
            };
        } catch (\Throwable $exception) {
            ( new Logger() )->log('warning', 'manual_review_action_failed', array('order_id' => $order->get_id(), 'error_code' => Logger::fingerprint($exception->getMessage())));
            $notice = array('type' => 'error', 'message' => __('The review could not be recorded. See the Nello Pay logs.', 'buckmerce-nellopay'));
        }
        $this->finish($order, $notice);
    }

    private function authorize(string $action): \WC_Order
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to manage payments.', 'buckmerce-nellopay'), '', array('response' => 403));
        }
        $order_id = isset($_GET['order_id']) ? absint(wp_unslash($_GET['order_id'])) : 0;
        check_admin_referer($action . '_' . $order_id);
        $order = wc_get_order($order_id);
        if (! $order instanceof \WC_Order || ! AttemptWatchdog::is_buckmerce_order($order)) {
            wp_die(esc_html__('The order has no Nello Pay payment.', 'buckmerce-nellopay'), '', array('response' => 404));
        }
        return $order;
    }

    /** @param array{type:string, message:string} $notice */
    private function finish(\WC_Order $order, array $notice): void
    {
        set_transient('bmnp_order_notice_' . get_current_user_id() . '_' . $order->get_id(), $notice, 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect($order->get_edit_order_url());
        exit;
    }
}
