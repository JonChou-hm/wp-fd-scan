<?php


if (!defined('ABSPATH')) {
    exit;
}

add_action('woocommerce_blocks_loaded', 'clatree_register_test_gateway_blocks');

function clatree_register_test_gateway_blocks() {
    if (!class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
        return;
    }

    if (!class_exists('Clatree_Test_Gateway_Blocks_Support')) {
        class Clatree_Test_Gateway_Blocks_Support extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType
        {
            protected $name = CLATREE_TEST_GATEWAY_ID;

            public function initialize() {
            }

            public function is_active() {
                return clatree_test_gateway_allowed();
            }

            public function get_payment_method_script_handles() {
                if (!clatree_test_gateway_allowed()) {
                    return [];
                }

                $handle = 'clatree-test-payment-blocks';

                wp_register_script(
                    $handle,
                    plugins_url('assets/blocks-test-gateway.js', CLATREE_PLUGIN_FILE),
                    ['wc-blocks-registry', 'wp-element', 'wc-settings'],
                    CLATREE_CONNECTOR_VERSION,
                    true
                );

                return [$handle];
            }

            public function get_payment_method_data() {
                return [
                    'name' => CLATREE_TEST_GATEWAY_ID,
                    'title' => 'Clatree test payment (no money taken)',
                    'description' => 'Clatree is placing an automated test order. No money is taken and this order is removed shortly.',
                    'supports' => ['products'],
                ];
            }
        }
    }

    add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
        if (is_object($registry) && method_exists($registry, 'register')) {
            $registry->register(new Clatree_Test_Gateway_Blocks_Support());
        }
    });
}
