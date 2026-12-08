<?php


if (!defined('ABSPATH')) {
    exit;
}

define('CLATREE_TEST_GATEWAY_ID', 'clatree_test_payment');

function clatree_test_gateway_allowed() {
    $session = clatree_current_test_session();

    return is_array($session) && !empty($session['test_gateway']);
}

add_action('plugins_loaded', 'clatree_define_test_gateway', 11);

function clatree_define_test_gateway() {
    if (!class_exists('WC_Payment_Gateway') || class_exists('Clatree_Test_Gateway')) {
        return;
    }

    class Clatree_Test_Gateway extends WC_Payment_Gateway
    {
        public function __construct() {
            $this->id = CLATREE_TEST_GATEWAY_ID;
            $this->has_fields = false;
            $this->method_title = __('Clatree test payment', 'clatree-connector');
            $this->method_description = __('Used only by Clatree\'s automated order test, and visible only to it. Your customers will not see this method.', 'clatree-connector');

            $this->title = __('Clatree test payment (no money taken)', 'clatree-connector');
            $this->description = '';

            $this->form_fields = [];

            $this->enabled = 'no';

            $this->supports = ['products'];
        }

        public function is_available() {
            return clatree_test_gateway_allowed();
        }

        public function process_payment($order_id) {
            $order = wc_get_order($order_id);

            if (!$order) {
                return ['result' => 'failure'];
            }

            if (!clatree_test_gateway_allowed()) {
                wc_add_notice(__('That payment method is not available.', 'clatree-connector'), 'error');

                return ['result' => 'failure'];
            }

            $order->update_status(
                'on-hold',
                __('Clatree test payment - no money was taken. This order exists only to prove the checkout works, and Clatree removes it shortly.', 'clatree-connector')
            );

            wc_maybe_reduce_stock_levels($order_id);

            if (WC()->cart) {
                WC()->cart->empty_cart();
            }

            return [
                'result' => 'success',
                'redirect' => $this->get_return_url($order),
            ];
        }
    }
}

add_filter('woocommerce_payment_gateways', 'clatree_add_test_gateway');

function clatree_add_test_gateway($gateways) {
    if (class_exists('Clatree_Test_Gateway')) {
        $gateways[] = 'Clatree_Test_Gateway';
    }

    return $gateways;
}
