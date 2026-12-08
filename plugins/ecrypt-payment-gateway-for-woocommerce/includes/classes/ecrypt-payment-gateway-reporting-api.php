<?php

/**
 * Ecrypt Payment Gateway
 * 
 * @package WooEcryptCore
 */

 namespace WooEcryptCore;

 if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
 }

 class Ecrypt_Payment_Gateway_Reporting_Api
 {
    /**
     * Order meta key holding the transaction status last returned by the reporting API.
     */
    const REPORTED_STATUS_META_KEY = '_ecrypt_reporting_transaction_status';

    /**
     * @var WC_Order The WooCommerce Order object.
     */
    protected $order;

    /**
     * @var string The reporting API key used for API authentication.
     */
    protected $api_key;

    public function __construct($order = null)
    {
        $this->order = $order;

        $settings = get_option('woocommerce_ecrypt_payment_gateway_settings', array());
        $this->api_key = isset($settings['reporting_api_key']) ? sanitize_text_field($settings['reporting_api_key']) : '';
    }

    public function update_order_status() {
        if (empty($this->order) || $this->order->get_payment_method() !== 'ecrypt_payment_gateway') {
            return false;
        }

        $transaction_id = $this->order->get_meta('ecrypt_transaction_id');

        if(!$transaction_id) {
            return false;
        }

        $transaction_status = $this->get_order_transaction_status($transaction_id);

        $order_status = $this->order->get_status();

        if (!$transaction_status) {
            return false;
        }

        // Store the raw reporting status for display in the ECRYPT Transaction meta box.
        $this->order->update_meta_data(self::REPORTED_STATUS_META_KEY, sanitize_text_field($transaction_status));

        if ($order_status === 'on-hold' && $transaction_status === 'CAPTURED') {
            $this->order->update_meta_data('_ecrypt_transaction_status', 'captured');
            $this->order->payment_complete();
            $this->order->add_order_note(__('Payment captured successfully.', 'ecrypt-payment-gateway-for-woocommerce'), true);
        } elseif ($transaction_status === 'SETTLED') {
            $this->order->update_meta_data('_ecrypt_transaction_status', 'settled');
        } elseif ($order_status !== 'cancelled' && $transaction_status === 'VOIDED') {
            $this->order->update_meta_data('_ecrypt_transaction_status', 'voided');
            $this->order->update_status('cancelled');
        }
        $this->order->save_meta_data();
    }

    private function get_order_transaction_status($transaction_id)
    {
        if (empty($this->api_key)) {
            return false;
        }

        $url = 'https://reporting.ecrypt.com/api/Transactions/' . $transaction_id;

        $headers = [
            'X-Api-Key' => $this->api_key,
            'Accept' => 'application/json',
        ];

        $request_args = [
            'headers' => $headers,
            'method' => 'GET',
            'timeout' => 45,
        ];

        $response = wp_safe_remote_get($url, $request_args);

        $response_data = $this->handle_response($response);

        if (!$response_data) {
            return false;
        }

        return isset($response_data['status']) ? $response_data['status'] : false;
    }

    private function handle_response($response) {
        if (is_wp_error($response)) {
            return false;
        }

        $http_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        $response_data = json_decode($response_body, true);

        if ($http_code !== 200) {
            return false;
        }

        return $response_data;
    }
 }
 