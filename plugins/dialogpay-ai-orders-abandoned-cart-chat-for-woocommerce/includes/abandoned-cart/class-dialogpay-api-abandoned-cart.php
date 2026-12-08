<?php
if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_API_Abandoned_Cart
{
    public function get_abandoned_carts(WP_REST_Request $request)
    {
        // H-6: Cap limit at 100 to prevent memory exhaustion on large stores;
        // ensure offset is non-negative.
        $limit  = max(1, min(100, absint($request->get_param('limit') ?: 50)));
        $offset = max(0, absint($request->get_param('offset')));

        $carts = [];
        if (class_exists('Dialogpay_Abandoned_Cart_DB')) {
            $carts = Dialogpay_Abandoned_Cart_DB::get_all($limit, $offset);
        }

        $formatted_carts = [];
        foreach ($carts as $cart) {
            $formatted_carts[] = [
                'id' => $cart->id,
                'session_id' => $cart->session_id,
                'customer_id' => $cart->customer_id,
                'customer_email' => $cart->customer_email,
                'customer_phone' => $cart->customer_phone,
                'customer_details' => json_decode($cart->customer_details, true),
                'cart_details' => json_decode($cart->cart_details, true),
                'status' => $cart->status,
                'recovery_url' => site_url('/checkout/?recover_cart=' . $cart->session_id),
                'created_at' => $cart->created_at,
                'updated_at' => $cart->updated_at
            ];
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Abandoned carts retrieved successfully.',
            'data' => [
                'abandoned_carts' => $formatted_carts
            ]
        ], 200);
    }
}
