<?php
if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_Abandoned_Cart_Tracker
{
    public function __construct()
    {
        add_action('woocommerce_cart_updated', [$this, 'capture_cart_data']);
        add_action('woocommerce_checkout_update_order_review', [$this, 'capture_checkout_data']);
        add_action('woocommerce_new_order', [$this, 'mark_cart_recovered']);
        add_action('wp_enqueue_scripts', [$this, 'add_checkout_tracking_script']);
        add_action('template_redirect', [$this, 'handle_cart_recovery']);
    }

    public function add_checkout_tracking_script()
    {
        if (function_exists('is_checkout') && is_checkout() && !is_wc_endpoint_url()) {
            wp_add_inline_script('wc-checkout', "
                jQuery(document).ready(function($) {
                    $('#billing_email, #billing_phone').on('blur change', function() {
                        $('body').trigger('update_checkout');
                    });
                });
            ");
        }
    }

    public function handle_cart_recovery()
    {
        if (isset($_GET['recover_cart']) && !empty($_GET['recover_cart'])) {
            $session_id = sanitize_text_field($_GET['recover_cart']);
            
            if (class_exists('Dialogpay_Abandoned_Cart_DB')) {
                global $wpdb;
                $table_name = Dialogpay_Abandoned_Cart_DB::get_table_name();
                $cart = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE session_id = %s", $session_id));
                
                if ($cart && $cart->status !== 'recovered') {
                    $cart_details = json_decode($cart->cart_details, true);
                    
                    if (!empty($cart_details['items'])) {
                        // Empty current cart
                        WC()->cart->empty_cart();
                        
                        // Add items back to cart
                        foreach ($cart_details['items'] as $item) {
                            $product_id = isset($item['product_id']) ? intval($item['product_id']) : 0;
                            $quantity = isset($item['quantity']) ? intval($item['quantity']) : 1;
                            $variation_id = isset($item['variation_id']) ? intval($item['variation_id']) : 0;
                            $variation = isset($item['variation']) ? $item['variation'] : [];
                            
                            if ($product_id > 0) {
                                WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation);
                            }
                        }
                        
                        // Restore customer data into session
                        $customer_details = json_decode($cart->customer_details, true);
                        if (!empty($cart->customer_email)) WC()->customer->set_billing_email($cart->customer_email);
                        if (!empty($cart->customer_phone)) WC()->customer->set_billing_phone($cart->customer_phone);
                        if (!empty($customer_details['first_name'])) WC()->customer->set_billing_first_name($customer_details['first_name']);
                        if (!empty($customer_details['last_name'])) WC()->customer->set_billing_last_name($customer_details['last_name']);
                        if (!empty($customer_details['billing_address_1'])) WC()->customer->set_billing_address_1($customer_details['billing_address_1']);
                        if (!empty($customer_details['billing_city'])) WC()->customer->set_billing_city($customer_details['billing_city']);
                        if (!empty($customer_details['billing_state'])) WC()->customer->set_billing_state($customer_details['billing_state']);
                        if (!empty($customer_details['billing_postcode'])) WC()->customer->set_billing_postcode($customer_details['billing_postcode']);
                        if (!empty($customer_details['billing_country'])) WC()->customer->set_billing_country($customer_details['billing_country']);
                        
                        // Redirect to checkout
                        wp_safe_redirect(wc_get_checkout_url());
                        exit;
                    }
                }
            }
        }
    }

    private function get_formatted_cart()
    {
        if (!WC()->cart || WC()->cart->is_empty()) {
            return null;
        }

        $cart_items = WC()->cart->get_cart();
        $formatted_items = [];

        foreach ($cart_items as $cart_item_key => $cart_item) {
            $product = wc_get_product($cart_item['product_id']);

            // H-7: Product may be null if it was deleted from the store while
            // still sitting in an active cart session. Skip it gracefully.
            if (!$product) {
                continue;
            }

            $product_image = wp_get_attachment_url($product->get_image_id());

            $formatted_item = [
                'product_id' => $cart_item['product_id'],
                'product_name' => $product->get_name(),
                'quantity' => $cart_item['quantity'],
                'price' => floatval($product->get_price()),
                'subtotal' => floatval($cart_item['line_subtotal']),
                'total' => floatval($cart_item['line_total']),
                'image' => $product_image ? $product_image : wc_placeholder_img_src(),
            ];

            if ($product->is_type('variation')) {
                $formatted_item['variation_id'] = $cart_item['variation_id'];
                $formatted_item['variation'] = $cart_item['variation'];
            }

            $formatted_items[] = $formatted_item;
        }

        return [
            'items' => $formatted_items,
            'subtotal' => floatval(WC()->cart->get_subtotal()),
            'total' => floatval(WC()->cart->get_total('edit')),
            'currency' => get_woocommerce_currency()
        ];
    }

    public function capture_cart_data()
    {
        if (!WC()->session || !WC()->cart) {
            return;
        }

        $session_id = WC()->session->get_customer_id();
        if (!$session_id) {
            return;
        }

        $cart_details = $this->get_formatted_cart();

        // If cart is empty, do nothing or we could potentially delete the record
        if (!$cart_details) {
            return;
        }

        $customer_id = get_current_user_id();
        $customer_email = '';
        $customer_phone = '';
        $customer_details = [];

        // If user is logged in, grab their info
        if ($customer_id > 0) {
            $customer = new WC_Customer($customer_id);
            $customer_email = $customer->get_billing_email();
            $customer_phone = $customer->get_billing_phone();
            $customer_details = [
                'first_name' => $customer->get_billing_first_name(),
                'last_name' => $customer->get_billing_last_name(),
                'billing_address_1' => $customer->get_billing_address_1(),
                'billing_city' => $customer->get_billing_city(),
                'billing_state' => $customer->get_billing_state(),
                'billing_postcode' => $customer->get_billing_postcode(),
                'billing_country' => $customer->get_billing_country(),
            ];
        }

        // Only save if we have an email or phone, or if they are logged in
        if ($customer_email || $customer_phone || $customer_id > 0) {
            if (class_exists('Dialogpay_Abandoned_Cart_DB')) {
                Dialogpay_Abandoned_Cart_DB::save_cart(
                    $session_id,
                    $customer_id,
                    $customer_email,
                    $customer_phone,
                    $customer_details,
                    $cart_details
                );
            }
        }
    }

    public function capture_checkout_data($post_data)
    {
        if (!WC()->session || !WC()->cart) {
            return;
        }

        $session_id = WC()->session->get_customer_id();
        if (!$session_id) {
            return;
        }

        $cart_details = $this->get_formatted_cart();
        if (!$cart_details) {
            return;
        }

        parse_str($post_data, $parsed_data);

        $customer_id = get_current_user_id();
        $customer_email = isset($parsed_data['billing_email']) ? sanitize_email($parsed_data['billing_email']) : '';
        $customer_phone = isset($parsed_data['billing_phone']) ? sanitize_text_field($parsed_data['billing_phone']) : '';

        $customer_details = [
            'first_name' => isset($parsed_data['billing_first_name']) ? sanitize_text_field($parsed_data['billing_first_name']) : '',
            'last_name' => isset($parsed_data['billing_last_name']) ? sanitize_text_field($parsed_data['billing_last_name']) : '',
            'billing_address_1' => isset($parsed_data['billing_address_1']) ? sanitize_text_field($parsed_data['billing_address_1']) : '',
            'billing_city' => isset($parsed_data['billing_city']) ? sanitize_text_field($parsed_data['billing_city']) : '',
            'billing_state' => isset($parsed_data['billing_state']) ? sanitize_text_field($parsed_data['billing_state']) : '',
            'billing_postcode' => isset($parsed_data['billing_postcode']) ? sanitize_text_field($parsed_data['billing_postcode']) : '',
            'billing_country' => isset($parsed_data['billing_country']) ? sanitize_text_field($parsed_data['billing_country']) : '',
        ];

        // Save if we have some contact info
        if ($customer_email || $customer_phone) {
            if (class_exists('Dialogpay_Abandoned_Cart_DB')) {
                Dialogpay_Abandoned_Cart_DB::save_cart(
                    $session_id,
                    $customer_id,
                    $customer_email,
                    $customer_phone,
                    $customer_details,
                    $cart_details
                );
            }
        }
    }

    public function mark_cart_recovered($order_id)
    {
        if (!WC()->session) {
            return;
        }

        $session_id = WC()->session->get_customer_id();
        if ($session_id && class_exists('Dialogpay_Abandoned_Cart_DB')) {
            Dialogpay_Abandoned_Cart_DB::recover_cart($session_id);
        }
    }
}
