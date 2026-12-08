<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Checkout;

use Buckmerce\NelloPay\Payment\CustomerStatus;
use Buckmerce\NelloPay\Payment\OrderMeta;
use Buckmerce\NelloPay\NelloPay\NelloPayEnvironment;
use Buckmerce\NelloPay\REST\RestRoutes;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * The bank payment status on WooCommerce's order-received page. WooCommerce has already
 * decided that the visitor may see the order. Everything shown comes from server-side state;
 * while Nello Pay's confirmation is still on its way the page asks the server again by itself.
 */
final class PaymentStatusView
{
    /** The page asks every POLL_INTERVAL_MS, at most MAX_POLLS times (about two minutes). */
    public const POLL_INTERVAL_MS = 4000;
    public const MAX_POLLS = 30;

    public function register(): void
    {
        add_action('woocommerce_thankyou_' . Settings::GATEWAY_ID, array($this, 'render'), 5);
    }

    /** @param int|string $order_id */
    public function render($order_id): void
    {
        $order = wc_get_order(absint($order_id));
        if (! $order instanceof \WC_Order) {
            return;
        }
        $status = CustomerStatus::for_order($order);
        if (CustomerStatus::NONE === $status) {
            return;
        }
        $final = CustomerStatus::is_final($status);
        $settings = Settings::load();
        $sandbox = NelloPayEnvironment::SANDBOX === (string) $order->get_meta(OrderMeta::ENVIRONMENT, true);
        $this->enqueue($order, $final);
        ?>
        <section class="bmnp-status bmnp-status--<?php echo esc_attr($status); ?>" data-bmnp-status-root data-bmnp-status="<?php echo esc_attr($status); ?>" aria-labelledby="bmnp-status-title">
            <h2 id="bmnp-status-title" class="bmnp-status__title">
                <?php echo esc_html($settings->title()); ?>
                <?php if ($sandbox) : ?>
                    <span class="bmnp-status__sandbox"><?php esc_html_e('Sandbox — test mode, no real money', 'buckmerce-nellopay'); ?></span>
                <?php endif; ?>
            </h2>
            <p class="bmnp-status__message" data-bmnp-status-message role="status" aria-live="polite" aria-atomic="true"><?php echo esc_html(CustomerStatus::message($status)); ?></p>
            <p class="bmnp-status__retry" data-bmnp-status-retry<?php echo CustomerStatus::can_retry($status) && $order->needs_payment() ? '' : ' hidden'; ?>>
                <a class="button" href="<?php echo esc_url($order->get_checkout_payment_url(false)); ?>"><?php esc_html_e('Pay for this order', 'buckmerce-nellopay'); ?></a>
            </p>
            <?php if (! $final) : ?>
                <noscript><p class="bmnp-status__hint"><?php esc_html_e('Reload this page to see the latest payment status.', 'buckmerce-nellopay'); ?></p></noscript>
            <?php endif; ?>
        </section>
        <?php
    }

    private function enqueue(\WC_Order $order, bool $final): void
    {
        wp_enqueue_style('buckmerce-nellopay-status', BUCKMERCE_NELLOPAY_URL . 'assets/payment-status.css', array(), BUCKMERCE_NELLOPAY_VERSION);
        if ($final) {
            return;
        }
        wp_enqueue_script('buckmerce-nellopay-status', BUCKMERCE_NELLOPAY_URL . 'assets/payment-status.js', array(), BUCKMERCE_NELLOPAY_VERSION, true);
        $config = array(
            'orderId' => $order->get_id(),
            'orderKey' => (string) $order->get_order_key(),
            'paymentNonce' => wp_create_nonce(PaymentAccess::nonce_action($order->get_id())),
            // A wp_rest nonce for a guest would fail WordPress' cookie check in REST requests.
            'restNonce' => is_user_logged_in() ? wp_create_nonce('wp_rest') : '',
            'statusUrl' => rest_url(RestRoutes::NAMESPACE . '/payment-status'),
            'interval' => self::POLL_INTERVAL_MS,
            'maxPolls' => self::MAX_POLLS,
        );
        wp_add_inline_script('buckmerce-nellopay-status', 'window.buckmerceNelloPayStatus = ' . wp_json_encode($config) . ';', 'before');
    }
}
