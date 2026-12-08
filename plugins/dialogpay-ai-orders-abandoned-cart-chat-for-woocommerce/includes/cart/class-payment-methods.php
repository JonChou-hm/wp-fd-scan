<?php
if ( ! defined( 'ABSPATH' ) ) {exit;}

class Dialogpay_API_Payment_Methods {

    /**
     * Get available payment methods.
     */
    public function get_payment_methods(WP_REST_Request $request) {
        // Ensure WooCommerce is loaded
        if (!function_exists('WC')) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'WooCommerce is not active.',
                'data' => null
            ], 500);
        }

        // Get all available payment gateways
        $payment_gateways = WC()->payment_gateways->get_available_payment_gateways();

        if (empty($payment_gateways)) {
            return new WP_REST_Response([
                'success' => true,
                'message' => 'No payment methods are currently available.',
                'data' => []
            ], 200);
        }

        // Format payment methods data
        $payment_methods = [];
        foreach ($payment_gateways as $gateway_id => $gateway) {
            $payment_methods[] = [
                'id' => $gateway_id,
                'title' => $gateway->get_title(),
                'description' => $gateway->get_description(),
                'enabled' => $gateway->is_available(),
                'icon' => $gateway->get_icon(),
                'method_title' => $gateway->get_method_title(),
                'method_description' => $gateway->get_method_description(),
                'supports' => $gateway->supports,
            ];
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Payment methods retrieved successfully.',
            'data' => [
                'payment_methods' => $payment_methods
            ]
        ], 200);
    }
}
