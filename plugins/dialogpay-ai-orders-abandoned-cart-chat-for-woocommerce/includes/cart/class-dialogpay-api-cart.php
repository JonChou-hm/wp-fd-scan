<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

class Dialogpay_API_Cart {
    /**
     * Get cart details.
     */
    public function get_cart() {
        if (!WC()->cart) {
            wc_load_cart();
        }
    
        // Ensure shipping is calculated
        WC()->customer->set_shipping_country(WC()->customer->get_shipping_country());
        WC()->customer->set_shipping_state(WC()->customer->get_shipping_state());
        WC()->customer->set_shipping_postcode(WC()->customer->get_shipping_postcode());
        WC()->customer->set_shipping_city(WC()->customer->get_shipping_city());
        WC()->shipping->calculate_shipping(WC()->cart->get_cart());
        // Get cart items
        $cart_items = WC()->cart->get_cart();
        $formatted_cart = []; 
        foreach ($cart_items as $cart_item_key => $cart_item) {
            $product = wc_get_product($cart_item['product_id']);
            $product_image = wp_get_attachment_url($product->get_image_id());
            $formatted_item = [
                'cart_item_key' => $cart_item_key,
                'product_id' => $cart_item['product_id'],
                'product_name' => $product->get_name(),
                'quantity' => $cart_item['quantity'],
                'price' => floatval($product->get_price()),
                'subtotal' => floatval($cart_item['line_subtotal']),
                'total' => floatval($cart_item['line_total']),
                'image' => $product_image ? $product_image : wc_placeholder_img_src(), // Use placeholder if no image
            ];
    
            // Include variation attributes if the product is a variation
            if ($product->is_type('variation')) {
                $formatted_item['variation'] = $cart_item['variation'];
            }
    
            $formatted_cart[] = $formatted_item;
        }
        // Add cart totals
        $cart_totals = [
            'subtotal' => floatval(WC()->cart->get_subtotal()),
            'total' => floatval(WC()->cart->get_total('edit')),
            'discount_total' => floatval(WC()->cart->get_discount_total()),
            'shipping_total' => floatval(WC()->cart->get_shipping_total()),
            'tax_total' => floatval(WC()->cart->get_total_tax()),
        ];
    
        return new WP_REST_Response([
            'success' => true,
            'message' => 'Cart retrieved successfully',
            'data' => [
                'cart_items' => $formatted_cart,
                'cart_totals' => $cart_totals
            ]
        ], 200);
        
    }
    
    
    
    
    /**
     * Add a product to the cart.
     */
   public function add_to_cart(WP_REST_Request $request) {
    if (!class_exists('WooCommerce')) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'WooCommerce is not installed or activated.',
            'data'    => null
        ], 500);
    }

    // Clear previous WooCommerce notices to avoid unrelated errors
    wc_clear_notices();

    // Get parameters from the request
    $items = $request->get_param('items'); // Array of products

    if (empty($items)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'No items provided.',
            'data'    => null
        ], 400);
    }

    $cart_results = [];
    $error_notices = [];

    // Loop through each item and add to the cart
    foreach ($items as $item) {
        $product_id = absint($item['product_id']);
        $quantity = absint($item['quantity']) ?: 1;
        $variation_id = absint($item['variation_id']);
        $variation_attributes = isset($item['variation_attributes']) ? $item['variation_attributes'] : [];

        // Validate product ID
        if (empty($product_id)) {
            $cart_results[] = [
                'success' => false,
                'message' => 'Product ID is required for product.',
                'product_id' => $product_id,
            ];
            continue;
        }

        $product = wc_get_product($product_id);

        if (!$product) {
            $cart_results[] = [
                'success' => false,
                'message' => 'Product not found.',
                'product_id' => $product_id,
            ];
            continue;
        }

        // Check if the product is a variable product and requires variation details
        if ($product->get_type() === 'variable') {
            if (empty($variation_id) || empty($variation_attributes)) {
                $cart_results[] = [
                    'success' => false,
                    'message' => 'Variation ID and attributes are required for variable products.',
                    'product_id' => $product_id,
                ];
                continue;
            }

            // Attempt to add the variable product to the cart
            $added = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation_attributes);
        } else {
            // Attempt to add the simple product to the cart
            $added = WC()->cart->add_to_cart($product_id, $quantity);
        }

        // If adding the product to the cart fails, store the error
        if (!$added) {
            // Fetch only notices generated during this operation
            $error_notices = wc_get_notices('error');
            wc_clear_notices(); // Clear notices to prevent accumulation in future requests

            $cart_results[] = [
                'success' => false,
                'message' => 'Failed to add the product to the cart.',
                'product_id' => $product_id,
                'errors' => $error_notices,
            ];
        } else {
            // If adding to the cart succeeds, add the success response
            $cart_results[] = [
                'success' => true,
                'message' => 'Product added to cart successfully.',
                'product_id' => $product_id,
            ];
        }
    }

    // Return the results for all products
    return new WP_REST_Response([
        'success' => true,
        'message' => 'Products processed.',
        'data'    => [
            'cart'    => WC()->cart->get_cart(),
            'results' => $cart_results,
        ]
    ], 200);
}

    
    

    /**
     * Remove product from the cart.
     */

     public function remove_from_cart(WP_REST_Request $request) {
        // Retrieve cart_item_key from the request
        $cart_item_key = $request->get_param('cart_item_key');
    
        // Validate cart_item_key
        if (!$cart_item_key) {
            return new WP_REST_Response(['success' => false, 'message' => 'Cart item key is required', 'data' => null], 400);
        }
    
        // Check if the cart is loaded
        if (!WC()->cart) {
            wc_load_cart();
        }
    
        // Check if the cart item exists
        $cart_contents = WC()->cart->get_cart();
        if (!isset($cart_contents[$cart_item_key])) {
            return new WP_REST_Response(['success' => false, 'message' => 'Invalid cart item key', 'data' => null], 404);
        }
    
        // Remove the item from the cart
        $removed = WC()->cart->remove_cart_item($cart_item_key);
    
        if ($removed) {
            // return new WP_REST_Response(['success' => true, 'message' => 'Item removed from cart', 'data' => null], 200);
            
            // L-4: Return the updated cart so callers don't need a separate
            // GET /cart request to see the new state after removal.
            WC()->cart->calculate_totals();
            return new WP_REST_Response([
                'success' => true,
                'message' => 'Item removed from cart',
                'data'    => [
                    'cart_totals' => [
                        'subtotal'       => floatval(WC()->cart->get_subtotal()),
                        'total'          => floatval(WC()->cart->get_total('edit')),
                        'discount_total' => floatval(WC()->cart->get_discount_total()),
                        'shipping_total' => floatval(WC()->cart->get_shipping_total()),
                        'tax_total'      => floatval(WC()->cart->get_total_tax()),
                    ],
                ]
            ], 200);
        }
    
        return new WP_REST_Response(['success' => false, 'message' => 'Failed to remove item from cart', 'data' => null], 400);
    }



    /**
     * Apply Discount to the cart.
     */

    public function apply_discount(WP_REST_Request $request) {
        if (!WC()->cart) {
            wc_load_cart();
        }
        $coupon_code = sanitize_text_field($request->get_param('coupon_code'));
    
        if (empty($coupon_code)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Coupon code is required.',
            'data'    => null
        ], 400);
    }
    
        // Try applying the coupon
        WC()->cart->apply_coupon($coupon_code);
    
        // Check if the coupon was successfully applied
        if (!WC()->cart->has_discount($coupon_code)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Invalid or expired coupon code.',
                'data'    => null
            ], 400);
        }
    
        // Update cart totals
        WC()->cart->calculate_totals();
    
        return new WP_REST_Response([
            'success' => true,
            'message' => 'Coupon applied successfully.',
            'data'    => [
                'cart_totals' => [
                    'subtotal'       => floatval(WC()->cart->get_subtotal()),
                    'total'          => floatval(WC()->cart->get_cart_contents_total()),
                    'discount_total' => floatval(WC()->cart->get_discount_total()),
                    'shipping_total' => floatval(WC()->cart->get_shipping_total()),
                ]
            ]
        ], 200);
    }
    
    
    
    

    public function remove_coupon(WP_REST_Request $request) {
        if (!WC()->cart) {
            wc_load_cart();
        }
    
        $coupon_code = sanitize_text_field($request->get_param('coupon_code'));
    
        if (empty($coupon_code)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Coupon code is required.',
            'data'    => null
        ], 400);
    }
    
        // Check if the coupon is applied
        if (!WC()->cart->has_discount($coupon_code)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Coupon is not applied or invalid.',
                'data'    => null
            ], 400);
        }
    
        // Remove the coupon
        WC()->cart->remove_coupon($coupon_code);

        // Update cart totals
        WC()->cart->calculate_totals();
    
        return new WP_REST_Response([
            'success' => true,
            'message' => 'Coupon removed successfully.',
            'data'    => [
                'cart_totals' => [
                    'subtotal'        => floatval(WC()->cart->get_subtotal()),
                    'total'           => floatval(WC()->cart->get_total('edit')),
                    'discount_total'  => floatval(WC()->cart->get_discount_total()),
                    'shipping_total'  => floatval(WC()->cart->get_shipping_total()),
                    'tax_total'       => floatval(WC()->cart->get_total_tax()),
                    'applied_coupons' => WC()->cart->get_applied_coupons(),
                ],
            ]
        ], 200);
    }
    


    public function calculate_shipping(WP_REST_Request $request) {
        if (!class_exists('WooCommerce')) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'WooCommerce is not installed or activated.',
            'data'    => null
        ], 500);
    }
    
        if (!WC()->cart) {
            wc_load_cart();
        }
    
        // Get address parameters from the request
        $country = sanitize_text_field($request->get_param('country'));
        $state = sanitize_text_field($request->get_param('state'));
        $postcode = sanitize_text_field($request->get_param('postcode'));
        $city = sanitize_text_field($request->get_param('city'));
        $address = sanitize_text_field($request->get_param('address'));
        $selected_shipping_method = sanitize_text_field($request->get_param('shipping_method')); // Pass selected shipping method
    
        // Set the shipping address
        WC()->customer->set_shipping_country($country);
        WC()->customer->set_shipping_state($state);
        WC()->customer->set_shipping_postcode($postcode);
        WC()->customer->set_shipping_city($city);
        WC()->customer->set_shipping_address($address);
    
        // Reset and recalculate shipping packages
        WC()->shipping->reset_shipping();
        WC()->shipping->calculate_shipping(WC()->cart->get_cart());
        $packages = WC()->shipping->get_packages();
    
        // Debug log: Check if packages are populated correctly
        // error_log('Shipping Packages Before Applying Method: ' . print_r($packages, true));
    
        // Apply the selected shipping method
        if ($selected_shipping_method) {
            WC()->session->set('chosen_shipping_methods', [$selected_shipping_method]);
    
            // Update shipping methods for each package
            foreach ($packages as $index => $package) {
                $packages[$index]['chosen_shipping_methods'] = [$selected_shipping_method];
            }
    
            // Save updated packages
            WC()->shipping->set_packages($packages);
    
            // Recalculate totals to include shipping
            WC()->cart->calculate_shipping();
            WC()->cart->calculate_totals();
        }
    
        // Debug log: Check cart totals after applying shipping method
        // error_log('Cart Totals After Applying Shipping: ' . print_r([
        //     'subtotal' => WC()->cart->get_subtotal(),
        //     'total' => WC()->cart->get_total(),
        //     'shipping_total' => WC()->cart->get_shipping_total(),
        // ], true));
    
        
        // Format the shipping rates
        $shipping_methods = [];
        foreach ($packages as $package_index => $package) {
            if (!empty($package['rates'])) {
                foreach ($package['rates'] as $rate_id => $rate) {
                    $shipping_methods[] = [
                        'id' => $rate_id,
                        'label' => $rate->get_label(),
                        'cost' => floatval($rate->get_cost()),
                    ];
                }
            }
        }
    
        if (empty($shipping_methods)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'No shipping methods available for the provided address.',
                'data'    => null
            ], 404);
        }
    
        // Final recalculation of totals
        WC()->cart->calculate_totals();
    
        // Return response
        return new WP_REST_Response([
            'success' => true,
            'message' => 'Shipping methods calculated successfully.',
            'data'    => [
                'shipping_methods' => $shipping_methods,
                'cart_totals'      => [
                    'subtotal'       => floatval(WC()->cart->get_subtotal()),
                    'total'          => floatval(WC()->cart->get_total()),
                    'shipping_total' => floatval(WC()->cart->get_shipping_total()),
                    'discount_total' => floatval(WC()->cart->get_discount_total()),
                    'tax_total'      => floatval(WC()->cart->get_total_tax()),
                ],
            ]
        ], 200);
    }
    
  
}