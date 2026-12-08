<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Extend WC Core.
 */
class Pasts_Express_Terminals_Extend_Woo_Core
{
    /**
     * Plugin Identifier, unique to each plugin.
     *
     * @var string
     */
    private $name = 'pasts-express';

    /**
     * Bootstraps the class and hooks required data.
     */
    public function init()
    {
        $this->save_package_terminal();
//        $this->show_post_terminals_in_order();
//        $this->show_post_terminals_in_order_confirmation();
//        $this->show_shipping_instructions_in_order_email();
    }

    /**
     * Saves the shipping instructions to the order's metadata.
     *
     * @return void
     */
    private function save_package_terminal()
    {
        add_action(
            'woocommerce_store_api_checkout_update_order_from_request',
            function ($order, \WP_REST_Request $request) {
                $post_shipping_request_data = $request['extensions'][$this->name];

                if (!isset($post_shipping_request_data['pastsExpressMethod']) || !isset($post_shipping_request_data['pastsExpressTerminalId'])) {
                    return;
                }

                $post_shipping_method = $post_shipping_request_data['pastsExpressMethod'];
                $post_shipping_terminal_id = $post_shipping_request_data['pastsExpressTerminalId'];

                if ($order instanceof WC_Order) {
                    $order->update_meta_data('_pasts_express_method', $post_shipping_method);
                    $order->update_meta_data('_pasts_express_terminal_id', $post_shipping_terminal_id);
                    $order->save();
                } elseif ($order instanceof WP_Post) {
                    update_post_meta($order->ID, '_pasts_express_method', $post_shipping_method);
                    update_post_meta($order->ID, '_pasts_express_terminal_id', $post_shipping_terminal_id);
                }
            },
            10,
            2
        );
    }

    /**
     * Adds the address in the order page in WordPress admin.
     */
    private function show_post_terminals_in_order()
    {
        add_action(
            'woocommerce_admin_order_data_after_shipping_address',
            function ($order) {
                if ($order instanceof WC_Order) {
                    $post_shipping_method = $order->get_meta('_pasts_express_method');
                    $post_shipping_terminal_id = $order->get_meta('_pasts_express_terminal_id');
                } elseif ($order instanceof WP_Post) {
                    $post_shipping_method = get_post_meta($order->ID, '_pasts_express_method', true);
                    $post_shipping_terminal_id = get_post_meta($order->ID, '_pasts_express_terminal_id', true);
                } else {
                    return;
                }

                if ($post_shipping_method !== '' && $post_shipping_terminal_id !== '') {
                    echo '<div>';
                    echo '<strong>' . esc_html__('Package terminal', 'pasts-expresspasts') . '</strong>';
                    echo '<p>' . esc_html($post_shipping_method) . '</p>';
                    echo '<p>' . esc_html($post_shipping_terminal_id) . '</p>';
                    echo '</div>';
                }
            }
        );
    }

    /**
     * Adds the address on the order confirmation page.
     */
    private function show_post_terminals_in_order_confirmation()
    {
        add_action(
            'woocommerce_thankyou',
            function (int $order_id) {
                if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
                    $order = wc_get_order($order_id);
                    $post_shipping_method = $order->get_meta('_pasts_express_method');
                    $post_shipping_terminal_id = $order->get_meta('_pasts_express_terminal_id');
                } else {
                    $post_shipping_method = get_post_meta($order_id, '_pasts_express_method', true);
                    $post_shipping_terminal_id = get_post_meta($order_id, '_pasts_express_terminal_id', true);
                }

                if ($post_shipping_method !== '' && $post_shipping_terminal_id !== '') {
                    echo '<h3 class="wp-block-heading">' . esc_html__('Package terminal', 'pasts-expresspasts') . '</h3>';
                    echo '<p>' . esc_html($post_shipping_method) . '</p>';
                    echo '<p>' . esc_html($post_shipping_terminal_id) . '</p>';
                }
            }
        );
    }

    /**
     * Adds the address on the order confirmation email.
     */
    private function show_shipping_instructions_in_order_email()
    {
        add_action(
            'woocommerce_email_after_order_table',
            function ($order, $sent_to_admin, $plain_text, $email) {
                if ($order instanceof WC_Order) {
                    $post_shipping_method = $order->get_meta('_pasts_express_method');
                    $post_shipping_terminal_id = $order->get_meta('_pasts_express_terminal_id');
                } elseif ($order instanceof WP_Post) {
                    $post_shipping_method = get_post_meta($order->ID, '_pasts_express_method', true);
                    $post_shipping_terminal_id = get_post_meta($order->ID, '_pasts_express_terminal_id', true);
                } else {
                    return;
                }

                if ($post_shipping_method !== '' && $post_shipping_terminal_id !== '') {
                    echo '<h3>' . esc_html__('Package terminal', 'pasts-expresspasts') . '</h3>';
                    echo '<p>' . esc_html($post_shipping_method) . '</p>';
                    echo '<p>' . esc_html($post_shipping_terminal_id) . '</p>';
                }
            },
            10,
            4
        );
    }
}
