<?php
if (!defined('ABSPATH')) { exit; }

interface EVQRA_Payment_Gateway_Contract {
    public function get_id();
    public function is_ready();
    public function create_payment($booking_id, array $context = []);
    public function capture_payment($booking_id, $provider_reference, array $context = []);
    public function cancel_payment($booking_id, $provider_reference, array $context = []);
    public function refund_payment($booking_id, $provider_reference, $amount = null, array $context = []);
    public function verify_payment($booking_id, $provider_reference, array $context = []);
}

interface EVQRA_Refund_Service_Contract {
    public function request($booking_id, $amount = null, $reason = '');
    public function process($booking_id, $gateway_id, $provider_reference = '', $amount = null);
    public function fail($booking_id, $reason = '');
}

final class EVQRA_Payment_Gateway_Adapter implements EVQRA_Payment_Gateway_Contract {
    private $id;
    private $gateway;

    public function __construct($id, $gateway) {
        $this->id = sanitize_key($id);
        $this->gateway = $gateway;
    }

    public function get_id() { return $this->id; }

    public function is_ready() {
        return $this->gateway && method_exists($this->gateway, 'is_ready') && $this->gateway->is_ready();
    }

    public function create_payment($booking_id, array $context = []) {
        return method_exists($this->gateway, 'create_payment')
            ? $this->gateway->create_payment($booking_id, $context)
            : new WP_Error('gateway_operation_unsupported', __('This gateway does not support payment creation through the Core contract.', 'eventqora'));
    }

    public function capture_payment($booking_id, $provider_reference, array $context = []) {
        return method_exists($this->gateway, 'capture_payment')
            ? $this->gateway->capture_payment($booking_id, $provider_reference, $context)
            : new WP_Error('gateway_operation_unsupported', __('This gateway does not support payment capture through the Core contract.', 'eventqora'));
    }

    public function cancel_payment($booking_id, $provider_reference, array $context = []) {
        return method_exists($this->gateway, 'cancel_payment')
            ? $this->gateway->cancel_payment($booking_id, $provider_reference, $context)
            : new WP_Error('gateway_operation_unsupported', __('This gateway does not support payment cancellation through the Core contract.', 'eventqora'));
    }

    public function refund_payment($booking_id, $provider_reference, $amount = null, array $context = []) {
        return method_exists($this->gateway, 'refund_payment')
            ? $this->gateway->refund_payment($booking_id, $provider_reference, $amount, $context)
            : new WP_Error('gateway_operation_unsupported', __('This gateway does not support refunds through the Core gateway contract.', 'eventqora'));
    }

    public function verify_payment($booking_id, $provider_reference, array $context = []) {
        return method_exists($this->gateway, 'verify_payment')
            ? $this->gateway->verify_payment($booking_id, $provider_reference, $context)
            : new WP_Error('gateway_operation_unsupported', __('This gateway does not support payment verification through the Core contract.', 'eventqora'));
    }

    public function handle_webhook($payload, array $context = []) {
        return method_exists($this->gateway, 'handle_webhook')
            ? $this->gateway->handle_webhook($payload, $context)
            : new WP_Error('gateway_operation_unsupported', __('This gateway does not support webhook handling through the Core contract.', 'eventqora'));
    }
}
