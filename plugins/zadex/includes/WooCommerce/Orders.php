<?php
namespace Zadex\WooCommerce;

defined('ABSPATH') || exit;

/**
 * Orders for the purchase-summary widget (T154).
 *
 *  - received(): the order of the `order-received` endpoint (query var, or `?order=` on a custom thank-you page),
 *    only when `?key=` matches its order key (what WooCommerce's own thank-you page requires).
 *  - preview():  the latest order, for editor previews by users who can manage_woocommerce.
 */
final class Orders
{
    /** @return \WC_Order|null */
    public static function received(): ?object
    {
        $id = 0;
        if (function_exists('get_query_var')) {
            $id = absint(get_query_var('order-received'));
        }
        // WooCommerce's "order received" URL (?order=ID&key=wc_order_…): read-only, and the order is shown only when
        // the secret order key matches (hash_equals below), exactly like WooCommerce's own thank-you page. A nonce
        // cannot be used: the link comes from WooCommerce's checkout redirect and payment gateways.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if ($id <= 0 && isset($_GET['order'])) {
            $id = absint(wp_unslash($_GET['order']));
        }
        $key = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($id <= 0 || $key === '') {
            return null;
        }
        $order = wc_get_order($id);
        if (!self::is_order($order) || !hash_equals((string) $order->get_order_key(), $key)) {
            return null;
        }
        return $order;
    }

    /** @return \WC_Order|null */
    public static function preview(): ?object
    {
        if (!current_user_can('manage_woocommerce') || !function_exists('wc_get_orders')) {
            return null;
        }
        $orders = wc_get_orders(['limit' => 1, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order']);
        $order = is_array($orders) && $orders ? reset($orders) : null;
        return self::is_order($order) ? $order : null;
    }

    public static function is_order($value): bool
    {
        return is_object($value) && method_exists($value, 'get_order_key') && method_exists($value, 'get_id');
    }

    /** WooCommerce's order overview list (number, date, email, total, payment method). */
    public static function overview(object $order): string
    {
        $items = [
            'order' => [__('Order number:', 'zadex'), esc_html((string) $order->get_order_number())],
            'date'  => [__('Date:', 'zadex'), esc_html(function_exists('wc_format_datetime') ? (string) wc_format_datetime($order->get_date_created()) : '')],
        ];
        $email = (string) $order->get_billing_email();
        if ($email !== '' && ((is_user_logged_in() && (int) $order->get_user_id() === get_current_user_id()) || current_user_can('manage_woocommerce'))) {
            $items['email'] = [__('Email:', 'zadex'), esc_html($email)];
        }
        $items['total'] = [__('Total:', 'zadex'), wp_kses_post((string) $order->get_formatted_order_total())];
        $method = (string) $order->get_payment_method_title();
        if ($method !== '') {
            $items['method'] = [__('Payment method:', 'zadex'), wp_kses_post($method)];
        }
        $html = '<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details">';
        foreach ($items as $class => [$label, $value]) {
            $html .= '<li class="woocommerce-order-overview__' . esc_attr($class === 'method' ? 'payment-method' : $class) . ' ' . esc_attr($class) . '">' . esc_html($label) . ' <strong>' . $value . '</strong></li>';
        }
        return $html . '</ul>';
    }
}
