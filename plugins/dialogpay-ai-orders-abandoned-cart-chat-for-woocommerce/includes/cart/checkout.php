<?php
if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_API_Checkout
{

    /**
     * Process the checkout.
     */

    public function processCheckout(WP_REST_Request $request)
    {
        try {

            // Get the session token from the custom header
            $session_token = $request->get_header('session_token');
            $user_id = null;

            if ($session_token) {
                // P7: only valid, unexpired customer tokens are accepted.
                $user = Dialogpay_API_Login::get_user_by_session_token($session_token);
                if ($user) {
                    $user_id = $user->ID;
                }
            }

            // Ensure WooCommerce cart is loaded
            if (!WC()->cart) {
                wc_load_cart();
            }

            // If the cart is empty, attempt to load items from the request payload.
            // This allows direct order placement without a prior cart/add call.
            if (WC()->cart->is_empty()) {
                $request_items = $request->get_param('items');

                if (empty($request_items) || !is_array($request_items)) {
                    return new WP_REST_Response([
                        'success' => false,
                        'message' => 'Cart is empty and no items were provided in the request. Pass an "items" array with at least one product.',
                        'data'    => null
                    ], 400);
                }

                $added = 0;
                foreach ($request_items as $item) {
                    $product_id   = absint($item['product_id'] ?? 0);
                    $quantity     = absint($item['quantity']   ?? 1);
                    $variation_id = absint($item['variation_id'] ?? 0);

                    if (!$product_id || $quantity < 1) {
                        continue; // skip malformed entries
                    }

                    $product = wc_get_product($product_id);
                    if (!$product || $product->get_status() !== 'publish') {
                        return new WP_REST_Response([
                            'success' => false,
                            'message' => "Product ID {$product_id} not found or not available.",
                            'data'    => null
                        ], 400);
                    }

                    $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id);
                    if ($cart_item_key) {
                        $added++;
                    }
                }

                if ($added === 0) {
                    return new WP_REST_Response([
                        'success' => false,
                        'message' => 'No valid products could be added to the cart. Check product IDs and quantities.',
                        'data'    => null
                    ], 400);
                }
            }

            // Parse and validate external amounts (discount, tax, delivery)
            $external_discount = null;
            $raw_discount = $request->get_param('discount_amount');
            if ($raw_discount !== null && $raw_discount !== '') {
                if (!is_numeric($raw_discount) || floatval($raw_discount) < 0) {
                    return new WP_REST_Response([
                        'success' => false,
                        'message' => 'discount_amount must be a non-negative number.',
                        'data'    => null
                    ], 400);
                }
                $external_discount = round(floatval($raw_discount), 4);
            }

            $external_tax = null;
            $raw_tax = $request->get_param('tax_amount');
            if ($raw_tax !== null && $raw_tax !== '') {
                if (!is_numeric($raw_tax) || floatval($raw_tax) < 0) {
                    return new WP_REST_Response([
                        'success' => false,
                        'message' => 'tax_amount must be a non-negative number.',
                        'data'    => null
                    ], 400);
                }
                $external_tax = round(floatval($raw_tax), 4);
            }

            $external_delivery = null;
            $raw_delivery = $request->get_param('delivery_charge');
            if ($raw_delivery !== null && $raw_delivery !== '') {
                if (!is_numeric($raw_delivery) || floatval($raw_delivery) < 0) {
                    return new WP_REST_Response([
                        'success' => false,
                        'message' => 'delivery_charge must be a non-negative number.',
                        'data'    => null
                    ], 400);
                }
                $external_delivery = round(floatval($raw_delivery), 4);
            }

            // If external discount is provided, remove any cart coupons to prevent double discount
            if ($external_discount !== null) {
                foreach (WC()->cart->get_applied_coupons() as $coupon_code) {
                    WC()->cart->remove_coupon($coupon_code);
                }
                WC()->cart->calculate_totals();

                // Validate that discount does not exceed cart subtotal
                $cart_subtotal = (float) WC()->cart->get_subtotal();
                if ($cart_subtotal <= 0) {
                    foreach (WC()->cart->get_cart() as $cart_item) {
                        $p = !empty($cart_item['variation_id']) ? wc_get_product($cart_item['variation_id']) : wc_get_product($cart_item['product_id']);
                        if ($p) {
                            $cart_subtotal += (float) $p->get_price() * $cart_item['quantity'];
                        }
                    }
                }

                if ($external_discount > $cart_subtotal) {
                    return new WP_REST_Response([
                        'success' => false,
                        'message' => "discount_amount ({$external_discount}) cannot exceed the order subtotal ({$cart_subtotal}).",
                        'data'    => null
                    ], 400);
                }
            }

            // Check if cart contains physical products (requires shipping)
            $needs_shipping = false;
            foreach (WC()->cart->get_cart() as $cart_item) {
                $product = wc_get_product($cart_item['product_id']);
                if ($product && $product->needs_shipping()) {
                    $needs_shipping = true;
                    break;
                }
            }

            // Helper to resolve 2-letter ISO country code from code or country name (e.g. 'Pakistan' -> 'PK')
            $normalize_country = function ($country_input, $default = '') {
                if (empty($country_input)) {
                    return $default;
                }
                $country_input = trim($country_input);
                if (strlen($country_input) === 2) {
                    return strtoupper($country_input);
                }
                if (function_exists('WC') && WC()->countries) {
                    $all_countries = WC()->countries->get_countries();
                    $input_lower = strtolower($country_input);
                    foreach ($all_countries as $code => $name) {
                        if (strtolower($name) === $input_lower) {
                            return $code;
                        }
                    }
                }
                return $country_input;
            };

            // Default values for city and country
            $default_country = WC()->countries->get_base_country();
            $default_state = WC()->countries->get_base_state();

            // Fetch or create billing data based on user authentication or guest checkout
            if ($user_id) {
                $customer = new WC_Customer($user_id);
                $billing_data = [
                    'billing_first_name' => $customer->get_billing_first_name(),
                    'billing_last_name' => $customer->get_billing_last_name(),
                    'billing_country' => $normalize_country($customer->get_billing_country(), $default_country),
                    'billing_address_1' => $customer->get_billing_address_1(),
                    'billing_city' => $customer->get_billing_city(),
                    'billing_state' => $customer->get_billing_state(),
                    'billing_postcode' => $customer->get_billing_postcode(),
                    'billing_phone' => $customer->get_billing_phone(),
                    'billing_email' => $customer->get_billing_email(),
                ];
            } else {
                // Guest Checkout: Only require essential fields
                $required_fields = ['billing_phone'];

                foreach ($required_fields as $field) {
                    if (!$request->get_param($field)) {
                        return new WP_REST_Response([
                            'success' => false,
                            'message' => "Missing required field: $field",
                            'data' => null
                        ], 400);
                    }
                }

                // Validate email format if provided
                $billing_email = sanitize_email($request->get_param('billing_email'));
                if (!empty($billing_email) && !is_email($billing_email)) {
                    return new WP_REST_Response([
                        'success' => false,
                        'message' => 'Invalid email address.',
                        'data' => null
                    ], 400);
                }

                // Build billing data with optional fields
                $billing_data = [
                    'billing_first_name' => sanitize_text_field($request->get_param('billing_first_name')) ?: 'Customer',
                    'billing_last_name' => sanitize_text_field($request->get_param('billing_last_name')) ?: '',
                    'billing_country' => $normalize_country(sanitize_text_field($request->get_param('billing_country')), $default_country),
                    'billing_address_1' => sanitize_text_field($request->get_param('billing_address_1')) ?: '',
                    'billing_address_2' => sanitize_text_field($request->get_param('billing_address_2')) ?: '',
                    'billing_city' => sanitize_text_field($request->get_param('billing_city')) ?: '',
                    'billing_state' => sanitize_text_field($request->get_param('billing_state')) ?: $default_state,
                    'billing_postcode' => sanitize_text_field($request->get_param('billing_postcode')) ?: '',
                    'billing_phone' => sanitize_text_field($request->get_param('billing_phone')),
                    'billing_email' => $billing_email ?: '',
                ];
            }

            // If cart needs shipping, validate shipping address fields
            if ($needs_shipping) {
                $shipping_required_fields = ['billing_country'];
                foreach ($shipping_required_fields as $field) {
                    // Check against the billing data, not directly from the request
                    if (empty($billing_data[$field])) {
                        return new WP_REST_Response([
                            'success' => false,
                            'message' => "Physical products require shipping address. Missing field: $field",
                            'data' => null
                        ], 400);
                    }
                }
                // Update billing data with provided values
                if (!$user_id) {
                    $billing_data['billing_address_1'] = sanitize_text_field($request->get_param('billing_address_1')) ?: $billing_data['billing_address_1'];
                    $billing_data['billing_city'] = sanitize_text_field($request->get_param('billing_city')) ?: $billing_data['billing_city'];
                    $billing_data['billing_country'] = sanitize_text_field($request->get_param('billing_country')) ?: $billing_data['billing_country'];
                }
            }

            // Handle Shipping Details
            $ship_to_different_address = filter_var($request->get_param('ship_to_different_address'), FILTER_VALIDATE_BOOLEAN);
            $shipping_data = [];

            if ($ship_to_different_address) {
                // Optional: Only validate if shipping is needed
                $shipping_fields = [
                    'shipping_first_name',
                    'shipping_last_name',
                    'shipping_country',
                    'shipping_address_1',
                    'shipping_city',
                    'shipping_state',
                    'shipping_postcode'
                ];

                $required_shipping_fields = [
                    'shipping_first_name',
                    'shipping_last_name',
                    'shipping_country'
                ];

                if ($needs_shipping) {
                    // Validate required shipping fields for physical products
                    foreach ($required_shipping_fields as $field) {
                        if (!$request->get_param($field)) {
                            return new WP_REST_Response([
                                'success' => false,
                                'message' => "Missing required shipping field: $field",
                                'data' => null
                            ], 400);
                        }
                    }
                }

                // Build $shipping_data with unprefixed keys so set_address() receives
                // the field names WooCommerce expects, e.g. 'first_name', 'address_1'.
                // Request parameters arrive prefixed ('shipping_first_name'), so the
                // 'shipping_' prefix is stripped here.
                foreach ($shipping_fields as $field) {
                    $unprefixed_key             = str_replace( 'shipping_', '', $field );
                    $shipping_data[ $unprefixed_key ] = sanitize_text_field( $request->get_param( $field ) ) ?: '';
                }
                $shipping_data['country'] = $normalize_country($shipping_data['country'], $billing_data['billing_country']);
            } else {
                // Use billing details as shipping details
                $shipping_data = [
                    'first_name' => $billing_data['billing_first_name'],
                    'last_name' => $billing_data['billing_last_name'],
                    'country' => $billing_data['billing_country'],
                    'address_1' => $billing_data['billing_address_1'],
                    'city' => $billing_data['billing_city'],
                    'state' => $billing_data['billing_state'],
                    'postcode' => $billing_data['billing_postcode']
                ];
            }

            // Sync customer session location for shipping packages calculation
            if (function_exists('WC') && WC()->customer) {
                WC()->customer->set_billing_country($billing_data['billing_country']);
                WC()->customer->set_billing_state($billing_data['billing_state']);
                WC()->customer->set_billing_city($billing_data['billing_city']);
                WC()->customer->set_billing_postcode($billing_data['billing_postcode']);
                WC()->customer->set_shipping_country($shipping_data['country']);
                WC()->customer->set_shipping_state($shipping_data['state']);
                WC()->customer->set_shipping_city($shipping_data['city']);
                WC()->customer->set_shipping_postcode($shipping_data['postcode']);
            }

            // Validate payment method
            $payment_gateways = WC()->payment_gateways->get_available_payment_gateways();
            $chosen_method = sanitize_text_field($request->get_param('payment_method'));

            if (!$chosen_method || !array_key_exists($chosen_method, $payment_gateways)) {
                return new WP_REST_Response([
                    'success' => false,
                    'message' => 'Invalid payment method.',
                    'data' => [
                        'available_methods' => array_keys($payment_gateways)
                    ]
                ], 400);
            }


            // Create order
            $order = wc_create_order();

            // Handle Origin Tracking
            $origin = sanitize_text_field($request->get_param('origin'));
            if (!empty($origin)) {
                $order->update_meta_data('origin', $origin);
                // WooCommerce 8.5+ Order Attribution
                $order->update_meta_data('_wc_order_attribution_source_type', 'utm');
                $order->update_meta_data('_wc_order_attribution_utm_source', $origin);
                $order->set_created_via($origin);
            } else {
                $order->update_meta_data('origin', 'Dialogpay API');
                // Set as Direct so it doesn't show as Unknown
                $order->update_meta_data('_wc_order_attribution_source_type', 'type_direct');
                $order->set_created_via('dialogpay_api');
            }

            // Add cart items to order
            foreach (WC()->cart->get_cart() as $cart_item) {
                $product = !empty($cart_item['variation_id'])
                    ? wc_get_product($cart_item['variation_id'])
                    : wc_get_product($cart_item['product_id']);

                if ($product) {
                    $order->add_product(
                        $product,
                        $cart_item['quantity'],
                        ['variation' => $cart_item['variation'] ?? []]
                    );
                }
            }

            // Apply external discount to order if provided
            if ($external_discount !== null) {
                // Ensure no coupon line items exist on order to avoid double discount
                foreach ($order->get_items('coupon') as $coupon_item_id => $coupon_item) {
                    $order->remove_item($coupon_item_id);
                }

                if ($external_discount > 0) {
                    $discount_fee = new WC_Order_Item_Fee();
                    $discount_fee->set_name('Discount');
                    $discount_fee->set_amount(-$external_discount);
                    $discount_fee->set_total(-$external_discount);
                    $discount_fee->set_tax_status('none'); // Do not recalculate tax on external discount
                    $order->add_item($discount_fee);
                }
            }

            // Set billing details
            // M-7: Use is_callable() instead of method_exists() so that only
            // publicly accessible methods on WC_Order can be invoked.
            foreach ($billing_data as $key => $value) {
                $method = 'set_' . $key;
                if (is_callable([$order, $method])) {
                    $order->$method($value);
                }
            }

            // Set shipping address via WooCommerce's official API.
            // $shipping_data always holds unprefixed keys (e.g. 'first_name',
            // 'address_1') regardless of which branch populated it, so
            // set_address() receives exactly what it expects.
            // Individual dynamic setters are intentionally avoided here because
            // when keys carry a 'shipping_' prefix the generated method name
            // would be set_shipping_shipping_first_name() — an invalid method.
            $order->set_address( $shipping_data, 'shipping' );

            // Assign Shipping Method / Delivery Charge
            $chosen_shipping_method = sanitize_text_field($request->get_param('shipping_method'));
            $shipping_packages = WC()->shipping->get_packages();
            $shipping_cost = 0.00;
            $shipping_method_title = null;

            // Handle shipping method matching or external delivery charge
            if ($chosen_shipping_method && !empty($shipping_packages)) {
                $chosen_rate_id = null;

                // Loop through available shipping methods and find the selected one
                foreach ($shipping_packages as $package) {
                    if (!empty($package['rates'])) {
                        foreach ($package['rates'] as $rate_id => $rate) {
                            $get_method_id = $rate->get_method_id();

                            if ($get_method_id === $chosen_shipping_method || $rate_id === $chosen_shipping_method || $rate->get_id() === $chosen_shipping_method) {
                                $chosen_rate_id = $rate_id;
                                // If external delivery charge is provided, use it instead of the rate cost (prevent double charge)
                                $shipping_cost = $external_delivery !== null ? $external_delivery : (float) $rate->get_cost();
                                $shipping_method_title = $rate->get_label();
                                break 2; // Exit both loops if a match is found
                            }
                        }
                    }
                }

                if ($chosen_rate_id) {
                    // Create Shipping Item
                    $item = new WC_Order_Item_Shipping();
                    $item->set_method_title($shipping_method_title);
                    $item->set_method_id($chosen_shipping_method);
                    $item->set_total($shipping_cost);

                    // Add shipping item to order
                    $order->add_item($item);
                    $order->set_shipping_total($shipping_cost);
                } elseif ($external_delivery !== null) {
                    // Method not found in WooCommerce zone rates, but external delivery charge was explicitly provided:
                    // Use chosen method title/id and apply the external delivery charge without blocking checkout
                    $shipping_cost = $external_delivery;
                    $shipping_method_title = ucwords(str_replace(['_', '-'], ' ', $chosen_shipping_method));

                    $item = new WC_Order_Item_Shipping();
                    $item->set_method_title($shipping_method_title);
                    $item->set_method_id($chosen_shipping_method);
                    $item->set_total($shipping_cost);

                    $order->add_item($item);
                    $order->set_shipping_total($shipping_cost);
                } else {
                    // Collect actual available methods for error reporting
                    $available_methods = [];
                    foreach ($shipping_packages as $package) {
                        if (!empty($package['rates'])) {
                            foreach ($package['rates'] as $r_id => $r) {
                                $available_methods[] = $r->get_method_id();
                            }
                        }
                    }
                    $available_methods = array_values(array_unique($available_methods));

                    return new WP_REST_Response([
                        'success' => false,
                        'message' => 'Invalid shipping method. Chosen: ' . $chosen_shipping_method,
                        'data' => [
                            'available_methods' => $available_methods
                        ]
                    ], 400);
                }
            } elseif ($external_delivery !== null) {
                // External delivery charge provided directly without a specific WooCommerce shipping method
                $shipping_cost = $external_delivery;
                $shipping_method_title = 'Delivery Charge';
                $chosen_shipping_method = !empty($chosen_shipping_method) ? $chosen_shipping_method : 'external_delivery';

                $item = new WC_Order_Item_Shipping();
                $item->set_method_title($shipping_method_title);
                $item->set_method_id($chosen_shipping_method);
                $item->set_total($shipping_cost);

                $order->add_item($item);
                $order->set_shipping_total($shipping_cost);
            } elseif ($needs_shipping && !$chosen_shipping_method) {
                // Physical products require a shipping method or delivery_charge
                $available_methods = [];
                foreach ($shipping_packages as $package) {
                    if (!empty($package['rates'])) {
                        foreach ($package['rates'] as $r_id => $r) {
                            $available_methods[] = $r->get_method_id();
                        }
                    }
                }
                return new WP_REST_Response([
                    'success' => false,
                    'message' => 'Shipping method or delivery_charge is required for physical products.',
                    'data' => [
                        'available_methods' => array_values(array_unique($available_methods))
                    ]
                ], 400);
            }

            // Set payment method
            $order->set_payment_method($payment_gateways[$chosen_method]);

            // Calculate totals and apply external amounts
            if ($external_tax !== null) {
                // Skip WooCommerce internal tax calculation to prevent double tax application
                $order->calculate_totals(false);

                // Remove any automatically created tax items
                foreach ($order->get_items('tax') as $tax_item_id => $tax_item) {
                    $order->remove_item($tax_item_id);
                }

                // Add external tax item if > 0
                if ($external_tax > 0) {
                    $tax_item = new WC_Order_Item_Tax();
                    $tax_item->set_rate_id(0);
                    $tax_item->set_label('Tax');
                    $tax_item->set_tax_total($external_tax);
                    $tax_item->set_shipping_tax_total(0);
                    $order->add_item($tax_item);
                }

                $order->set_cart_tax($external_tax);
                $order->set_shipping_tax(0);
            } else {
                // Calculate totals including taxes according to WooCommerce store rules
                $order->calculate_totals(true);
            }

            // Sync discount_total property
            if ($external_discount !== null) {
                $order->set_discount_total($external_discount);
            }

            // Calculate exact final total: Subtotal - Discount + Shipping + Tax
            $order_subtotal = (float) $order->get_subtotal();
            $order_discount = $external_discount !== null ? $external_discount : (float) $order->get_discount_total();
            $order_shipping = (float) $order->get_shipping_total();
            $order_tax      = $external_tax !== null ? $external_tax : (float) $order->get_total_tax();

            $final_total = max(0, round($order_subtotal - $order_discount + $order_shipping + $order_tax, wc_get_price_decimals()));
            $order->set_total($final_total);
            $order->save();

            // Process payment
            $result = $payment_gateways[$chosen_method]->process_payment($order->get_id());

            if (isset($result['result']) && $result['result'] === 'success' && isset($result['redirect'])) {
                // Get order items details
                $order_items = [];
                foreach ($order->get_items() as $item_id => $item) {
                    $product = $item->get_product();
                    $order_items[] = [
                        'product_id' => $product ? $product->get_id() : null,
                        'product_name' => $item->get_name(),
                        'quantity' => $item->get_quantity(),
                        'price' => $product ? $product->get_price() : 0,
                        'subtotal' => $item->get_subtotal(),
                        'total' => $item->get_total(),
                    ];
                }

                return new WP_REST_Response([
                    'success' => true,
                    'message' => 'Payment successful, redirecting...',
                    'data' => [
                        'payment_url' => $result['redirect'],
                        'order_id' => $order->get_id(),
                        'order_key' => $order->get_order_key(),
                        'order_status' => dialogpay_get_mapped_status($order->get_status()),
                        'order_status_label' => wc_get_order_status_name($order->get_status()),
                        'date_created' => $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : null,
                        'currency' => $order->get_currency(),
                        'total' => floatval($order->get_total()),
                        'subtotal' => floatval($order->get_subtotal()),
                        'discount_total' => floatval($order->get_discount_total()),
                        'tax_total' => floatval($order->get_total_tax()),
                        'shipping_total' => floatval($order->get_shipping_total()),
                        'payment_method' => $order->get_payment_method_title(),
                        'billing' => $billing_data,
                        'shipping' => $shipping_data,
                        'shipping_method' => $shipping_method_title ?? null,
                        'shipping_cost' => floatval($shipping_cost),
                        'items' => $order_items
                    ]
                ], 200);
            }

            return new WP_REST_Response([
                'success' => false,
                'message' => 'Payment failed',
                'data' => [
                    'gateway_response' => $result,
                    'order_id' => $order->get_id()
                ]
            ], 400);
        } catch (Throwable $e) {
            error_log('Checkout Error: ' . $e->getMessage() . ' | Stack: ' . $e->getTraceAsString());
            return new WP_REST_Response([
                'success' => false,
                'message' => 'An error occurred during checkout: ' . $e->getMessage(),
                'data' => null
            ], 400);
        }
    }



    /**
     * Retrieve order details by order ID.
     */
    public function getOrderDetails(WP_REST_Request $request)
    {
        // Get the order ID from the request
        $order_id = absint($request->get_param('order_id'));

        if (!$order_id) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Order ID is required.',
                'data' => null
            ], 400);
        }

        // Load the order
        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Order not found.',
                'data' => null
            ], 404);
        }



        // Get order data
        $order_data = [
            'id' => $order->get_id(),
            'order_key' => $order->get_order_key(),
            'status' => dialogpay_get_mapped_status($order->get_status()),
            'status_label' => wc_get_order_status_name($order->get_status()),
            'total' => floatval($order->get_total()),
            'subtotal' => floatval($order->get_subtotal()),
            'discount_total' => floatval($order->get_discount_total()),
            'shipping_total' => floatval($order->get_shipping_total()),
            'tax_total' => floatval($order->get_total_tax()),
            'date_created' => $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : null,
            'payment_method' => $order->get_payment_method_title(),
        ];

        // Get customer details
        $customer_details = [
            'email' => $order->get_billing_email(),
            'phone' => $order->get_billing_phone(),
        ];

        // Get billing and shipping addresses
        $billing_address = [
            'billing_first_name' => $order->get_billing_first_name(),
            'billing_last_name' => $order->get_billing_last_name(),
            'billing_address_1' => $order->get_billing_address_1(),
            'billing_address_2' => $order->get_billing_address_2(),
            'billing_city' => $order->get_billing_city(),
            'billing_state' => $order->get_billing_state(),
            'billing_postcode' => $order->get_billing_postcode(),
            'billing_country' => $order->get_billing_country(),
        ];

        $shipping_address = [
            'shipping_first_name' => $order->get_shipping_first_name(),
            'shipping_last_name' => $order->get_shipping_last_name(),
            'shipping_address_1' => $order->get_shipping_address_1(),
            'shipping_address_2' => $order->get_shipping_address_2(),
            'shipping_city' => $order->get_shipping_city(),
            'shipping_state' => $order->get_shipping_state(),
            'shipping_postcode' => $order->get_shipping_postcode(),
            'shipping_country' => $order->get_shipping_country(),
        ];

        // Get order items
        $items = [];
        foreach ($order->get_items() as $item_id => $item) {
            $product = $item->get_product();
            $items[] = [
                'product_id' => $product ? $product->get_id() : null,
                'product_name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'total' => floatval($item->get_total()),
            ];
        }

        // L-3: Replaced 44-line copy-pasted block with the shared helper in functions.php.
        $tracking_info = dialogpay_extract_tracking_info( $order );
        // Prepare response
        $response = [
            'order_data' => $order_data,
            'customer_details' => $customer_details,
            'billing_address' => $billing_address,
            'shipping_address' => $shipping_address,
            'items' => $items,
            'tracking_info' => $tracking_info,
        ];

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Order details retrieved successfully.',
            'data' => $response
        ], 200);
    }
}
