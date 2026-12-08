<?php
/**
 * Branded order notices (admin + customer account) for key Mozzeno order statuses.
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Order_Messages {

    /**
     * @var array<string, bool>
     */
    private static $postbox_class_filter_done = array();

    public function __construct() {
        add_action('add_meta_boxes', array($this, 'register_admin_financing_meta_box'), 30);
        add_action('woocommerce_order_details_before_order_table', array($this, 'render_customer_order_notice'), 5);
    }

    /**
     * Full-width order meta box (classic + HPOS) — not squeezed into the shipping column.
     *
     * @return void
     */
    public function register_admin_financing_meta_box() {
        if (!function_exists('get_current_screen')) {
            return;
        }

        $order = $this->get_order_from_admin_screens();
        if (!$this->should_show_admin_financing_panel($order)) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen) {
            return;
        }

        if (!in_array($screen->id, array('shop_order', 'woocommerce_page_wc-orders'), true)) {
            return;
        }

        if (empty(self::$postbox_class_filter_done[$screen->id])) {
            add_filter('postbox_classes_' . $screen->id . '_mozzeno-finance-shipment', array($this, 'filter_mozzeno_postbox_class'));
            self::$postbox_class_filter_done[$screen->id] = true;
        }

        add_meta_box(
            'mozzeno-finance-shipment',
            __('Financing (mozzeno)', 'mozzeno-installment-payment'),
            array($this, 'output_admin_financing_meta_box'),
            $screen->id,
            'normal',
            'high'
        );
    }

    /**
     * @param array<int, string> $classes
     * @return array<int, string>
     */
    public function filter_mozzeno_postbox_class($classes) {
        $classes[] = 'mozzeno-finance-shipment--branded';
        return $classes;
    }

    /**
     * @return WC_Order|null
     */
    private function get_order_from_admin_screens() {
        if (!function_exists('get_current_screen')) {
            return null;
        }

        $sc = get_current_screen();
        if (!$sc) {
            return null;
        }

        if ($sc->id === 'shop_order') {
            global $post;
            if ($post && $post->post_type === 'shop_order') {
                return wc_get_order((int) $post->ID);
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading HPOS order ID from admin URL, not processing form data.
        if ($sc->id === 'woocommerce_page_wc-orders' && isset($_GET['id'])) {
            return wc_get_order(absint($_GET['id'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        return null;
    }

    /**
     * @param WC_Order|null $order
     * @return bool
     */
    private function should_show_admin_financing_panel($order) {
        if (!is_a($order, 'WC_Order', true) || $order->get_payment_method() !== 'mozzeno') {
            return false;
        }
        $status = $order->get_status();
        // Normalize status to handle both 'wc-' prefixed and non-prefixed formats
        $status = $this->normalize_status($status);
        return in_array($status, array('mozzeno-granted', 'mozzeno-grant'), true);
    }

    /**
     * @param WP_Post|WC_Order|mixed $data Metabox $object: post or order depending on screen.
     * @return void
     */
    public function output_admin_financing_meta_box($data) {
        $order = is_a($data, 'WC_Order', true) ? $data : $this->get_order_from_admin_screens();
        if (!$order || !$this->should_show_admin_financing_panel($order)) {
            return;
        }

        $status = $order->get_status();
        $status = $this->normalize_status($status);

        if ($status === 'mozzeno-granted') {
            $this->print_notice_block(
                'success',
                __('Financing confirmed — you can ship this order', 'mozzeno-installment-payment'),
                __(
                    'mozzeno has validated the payment for this order. You can prepare and ship it as usual. Payout will follow your agreement with mozzeno.',
                    'mozzeno-installment-payment'
                ),
                false,
                true
            );
        } elseif ($status === 'mozzeno-grant') {
            $this->print_notice_block(
                'info',
                __('Financing almost finalized', 'mozzeno-installment-payment'),
                __(
                    'This order is awaiting final confirmation from mozzeno. Wait for the "financing granted" status before shipping if your workflow requires the definitive validation.',
                    'mozzeno-installment-payment'
                ),
                false,
                true
            );
        }
    }

    /**
     * @param WC_Order $order
     * @return void
     */
    public function render_customer_order_notice($order) {
        if (!is_a($order, 'WC_Order', true) || $order->get_payment_method() !== 'mozzeno') {
            return;
        }

        $status = $order->get_status();
        // Normalize status to handle both 'wc-mozzeno-granted' and 'mozzeno-granted' formats
        $status = $this->normalize_status($status);

        if ($status === 'mozzeno-granted') {
            $this->print_notice_block(
                'success',
                __('Your payment with mozzeno is confirmed', 'mozzeno-installment-payment'),
                __(
                    'We have received confirmation of your instalment plan. We will process your order and ship it according to the usual lead times.',
                    'mozzeno-installment-payment'
                ),
                true
            );
        } elseif ($status === 'mozzeno-grant') {
            $this->print_notice_block(
                'info',
                __('We are finalizing your payment with mozzeno', 'mozzeno-installment-payment'),
                __(
                    'Your file is in the last validation step. You will be notified as soon as your order is ready to be prepared for shipment.',
                    'mozzeno-installment-payment'
                ),
                true
            );
        }
    }

    /**
     * Normalize order status by removing 'wc-' prefix if present.
     * Handles both 'wc-mozzeno-granted' and 'mozzeno-granted' formats.
     *
     * @param string $status Order status (may include 'wc-' prefix).
     * @return string Normalized status without 'wc-' prefix.
     */
    private function normalize_status($status) {
        if (strpos($status, 'wc-') === 0) {
            return substr($status, 3);
        }
        return $status;
    }

    /**
     * @param string $variant success|info
     * @param string $title
     * @param string $body
     * @param bool   $is_frontend
     * @param bool   $is_wp_admin_postbox
     * @return void
     */
    private function print_notice_block($variant, $title, $body, $is_frontend = false, $is_wp_admin_postbox = false) {
        $classes = 'mozzeno-order-notice mozzeno-order-notice--' . sanitize_html_class($variant);
        if ($is_frontend) {
            $classes .= ' mozzeno-order-notice--customer mozzeno-order-notice--flag';
        }
        if ($is_wp_admin_postbox) {
            $classes .= ' mozzeno-order-notice--admin-postbox mozzeno-order-notice--flag';
        }
        echo '<div class="' . esc_attr($classes) . '" role="status">';
        echo '<p class="mozzeno-order-notice__label">' . esc_html__('mozzeno', 'mozzeno-installment-payment') . '</p>';
        echo '<p class="mozzeno-order-notice__title">' . esc_html($title) . '</p>';
        echo '<p class="mozzeno-order-notice__text">' . esc_html($body) . '</p>';
        echo '</div>';
    }
}

new Mozzeno_Order_Messages();
