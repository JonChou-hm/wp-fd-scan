<?php

use SkyVerge\WooCommerce\PluginFramework\v5_15_12 as Framework;

defined('ABSPATH') || exit;

class WC_PayArc_Gateway_Blocks extends Framework\Payment_Gateway\Blocks\Gateway_Checkout_Block_Integration
{

    public function get_payment_method_data(): array
    {
        $payment_method_data = parent::get_payment_method_data();
        $payment_method_data['ajax_nonce'] = wp_create_nonce('wc_' . $this->gateway->get_id() . '_init_payarc_order');
        return $payment_method_data;
    }
}