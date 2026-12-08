<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('AWSDS_DEFAULT_SUPPLIER')) {
    define('AWSDS_DEFAULT_SUPPLIER', 'AzanWholeSale');
}

// Function to dynamically get the base URL based on sandbox setting and filters
if (!function_exists('awsds_get_base_url')) {
    function awsds_get_base_url() {
        $default_base_url = (get_option('awsds-sandbox-manage') == '1')
            ? 'https://betaapi.azanwholesale.com'
            //  ? 'http://192.168.68.118:8082'
            : 'https://api.azanwholesale.com';

        return apply_filters('awsds_base_url', defined('AWSDS_API_BASE_URL') ? AWSDS_API_BASE_URL : $default_base_url);
    }
}

global $awsds_base_url;
$awsds_base_url = awsds_get_base_url();

if (!function_exists('awsds_format_api_error_message')) {
    function awsds_format_api_error_message($response_data, $default_prefix = 'Supplier order failed')
    {
        if (empty($response_data)) {
            return $default_prefix . ': Empty response from supplier API.';
        }

        if (is_string($response_data)) {
            return $default_prefix . ': ' . $response_data;
        }

        if (!is_array($response_data)) {
            return $default_prefix . ': ' . print_r($response_data, true);
        }

        $main_msg = '';
        if (!empty($response_data['message'])) {
            $main_msg = trim((string) $response_data['message']);
        } elseif (!empty($response_data['error'])) {
            $main_msg = trim(is_array($response_data['error']) ? implode(', ', $response_data['error']) : (string) $response_data['error']);
        }

        // Map available stock from stock_update (if present) to enrich item failure details
        $available_by_sku = [];
        $available_by_pid = [];
        if (!empty($response_data['stock_update']) && is_array($response_data['stock_update'])) {
            foreach ($response_data['stock_update'] as $su) {
                if (!is_array($su) || !isset($su['quantity'])) {
                    continue;
                }
                if (!empty($su['sku'])) {
                    $available_by_sku[(string) $su['sku']] = (int) $su['quantity'];
                }
                if (!empty($su['product_id'])) {
                    $available_by_pid[(string) $su['product_id']] = (int) $su['quantity'];
                }
            }
        }

        $details = [];

        // Parse structured item errors from errors / failed_products (e.g. 422 Insufficient stock)
        $structured_sources = [];
        if (!empty($response_data['errors']) && is_array($response_data['errors'])) {
            $structured_sources = $response_data['errors'];
        } elseif (!empty($response_data['failed_products']) && is_array($response_data['failed_products'])) {
            $structured_sources = $response_data['failed_products'];
        }

        foreach ($structured_sources as $err_key => $err_item) {
            if (is_array($err_item) && (isset($err_item['reason']) || isset($err_item['data']))) {
                $reason = isset($err_item['reason']) ? trim((string) $err_item['reason']) : '';
                $item_data = (isset($err_item['data']) && is_array($err_item['data'])) ? $err_item['data'] : [];
                $sku = isset($item_data['sku']) ? (string) $item_data['sku'] : '';
                $pid = isset($item_data['supplier_product_id']) ? (string) $item_data['supplier_product_id'] : '';
                $req_qty = $item_data['quantity'] ?? null;
                $avail_qty = ($sku !== '' && isset($available_by_sku[$sku]))
                    ? $available_by_sku[$sku]
                    : (($pid !== '' && isset($available_by_pid[$pid])) ? $available_by_pid[$pid] : null);

                $meta_parts = [];
                if ($sku !== '') {
                    $meta_parts[] = 'SKU: ' . $sku;
                } elseif ($pid !== '') {
                    $meta_parts[] = 'Product ID: ' . $pid;
                }
                if ($req_qty !== null) {
                    $meta_parts[] = 'Requested: ' . $req_qty;
                }
                if ($avail_qty !== null) {
                    $meta_parts[] = 'Available: ' . $avail_qty;
                }

                $meta_str = !empty($meta_parts) ? implode(', ', $meta_parts) : '';
                if ($reason !== '' && stripos($main_msg, $reason) === false) {
                    $details[] = $meta_str !== '' ? "{$reason} ({$meta_str})" : $reason;
                } elseif ($meta_str !== '') {
                    $details[] = $meta_str;
                }
            } elseif (is_array($err_item)) {
                foreach ($err_item as $sub_err) {
                    if (is_scalar($sub_err) && trim((string) $sub_err) !== '') {
                        $details[] = trim((string) $sub_err);
                    }
                }
            } elseif (is_scalar($err_item) && trim((string) $err_item) !== '') {
                $details[] = trim((string) $err_item);
            }
        }

        // Fallback for other error shapes (ignoring non-error metadata keys like stock_update)
        if (empty($details)) {
            $ignored_keys = ['message', 'error', 'status', 'success', 'code', 'stock_update', 'errors', 'failed_products'];
            foreach ($response_data as $key => $val) {
                if (in_array((string) $key, $ignored_keys, true)) {
                    continue;
                }
                if (is_array($val)) {
                    foreach ($val as $sub_key => $sub_val) {
                        if ($key === 'data' && in_array((string) $sub_key, ['order_id', 'attachment_url'], true)) {
                            continue;
                        }
                        if (is_array($sub_val)) {
                            foreach ($sub_val as $sub_sub) {
                                if (is_scalar($sub_sub) && trim((string) $sub_sub) !== '') {
                                    $details[] = trim((string) $sub_sub);
                                }
                            }
                        } elseif (is_scalar($sub_val) && trim((string) $sub_val) !== '') {
                            $details[] = trim((string) $sub_val);
                        }
                    }
                } elseif (is_scalar($val) && trim((string) $val) !== '') {
                    $details[] = trim((string) $val);
                }
            }
        }

        $details = array_unique($details);

        if (!empty($main_msg) && !empty($details)) {
            return sprintf('%s: %s (%s)', $default_prefix, rtrim($main_msg, '.'), implode('; ', $details));
        } elseif (!empty($main_msg)) {
            return sprintf('%s: %s', $default_prefix, $main_msg);
        } elseif (!empty($details)) {
            return sprintf('%s: %s', $default_prefix, implode('; ', $details));
        }

        return $default_prefix . ': ' . wp_json_encode($response_data);
    }
}

if (!function_exists('awsds_sync_stock_from_api_response')) {
    /**
     * Sync WooCommerce product stock quantities from the `stock_update` array returned by /api/orders/store,
     * and record log entries (both in wp_awsds_logs and debug.log) for every product whose stock changed.
     *
     * @param array         $response_data       Decoded supplier API response.
     * @param WC_Order|null $order               Related WooCommerce order (for order ID & line-item context).
     * @param bool          $mark_reduced_guard  Whether to ensure `_reduced_stock` is marked on synced items.
     * @param bool          $include_wc_reduced  True during checkout status hooks where WC reduced stock milliseconds earlier.
     * @param string        $log_url             API endpoint URL for wp_awsds_logs.
     */
    function awsds_sync_stock_from_api_response(
        $response_data,
        $order = null,
        $mark_reduced_guard = false,
        $include_wc_reduced = false,
        $log_url = ''
    ) {
        if (!is_array($response_data) || empty($response_data['stock_update']) || !is_array($response_data['stock_update'])) {
            return;
        }

        global $wpdb, $awsds_base_url;
        if ($log_url === '') {
            $resolved_base = !empty($awsds_base_url) ? $awsds_base_url : (function_exists('awsds_get_base_url') ? awsds_get_base_url() : '');
            $log_url = rtrim((string) $resolved_base, '/') . '/api/orders/store';
        }

        // Map any stock already reduced by WooCommerce on this order during checkout so "before" stock reflects pre-order stock
        $wc_reduced_by_pid = [];
        $context_order_id = ($order instanceof WC_Order) ? $order->get_id() : 0;
        if ($include_wc_reduced && $order instanceof WC_Order) {
            foreach ($order->get_items() as $item) {
                if (!method_exists($item, 'get_product_id')) {
                    continue;
                }
                $reduced_meta = (int) $item->get_meta('_reduced_stock', true);
                if ($reduced_meta > 0) {
                    $pid = (int) $item->get_product_id();
                    $vid = method_exists($item, 'get_variation_id') ? (int) $item->get_variation_id() : 0;
                    if ($vid > 0) {
                        $wc_reduced_by_pid[$vid] = ($wc_reduced_by_pid[$vid] ?? 0) + $reduced_meta;
                    }
                    if ($pid > 0) {
                        $wc_reduced_by_pid[$pid] = ($wc_reduced_by_pid[$pid] ?? 0) + $reduced_meta;
                    }
                }
            }
        }

        $table_name = $wpdb->prefix . 'awsds_logs';
        $date = current_time('mysql');
        $synced_product_ids = [];

        foreach ($response_data['stock_update'] as $stock_item) {
            if (!is_array($stock_item) || !isset($stock_item['quantity']) || !is_numeric($stock_item['quantity'])) {
                continue;
            }

            $sku = isset($stock_item['sku']) ? sanitize_text_field((string) $stock_item['sku']) : '';
            $supplier_pid = isset($stock_item['product_id']) ? sanitize_text_field((string) $stock_item['product_id']) : '';
            $new_qty = max(0, intval($stock_item['quantity']));

            $wc_product_id = 0;

            if ($sku !== '') {
                $wc_product_id = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT pm1.post_id
                     FROM {$wpdb->postmeta} pm1
                     INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
                     WHERE pm1.meta_key = '_sku' AND pm1.meta_value = %s
                       AND pm2.meta_key = 'supplier' AND pm2.meta_value = %s
                     LIMIT 1",
                    $sku,
                    AWSDS_DEFAULT_SUPPLIER
                ));
            }

            if (!$wc_product_id && $supplier_pid !== '') {
                $wc_product_id = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT pm1.post_id
                     FROM {$wpdb->postmeta} pm1
                     INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
                     WHERE pm1.meta_key = 'supplier_product_id' AND pm1.meta_value = %s
                       AND pm2.meta_key = 'supplier' AND pm2.meta_value = %s
                     LIMIT 1",
                    $supplier_pid,
                    AWSDS_DEFAULT_SUPPLIER
                ));
            }

            if (!$wc_product_id || !function_exists('wc_get_product')) {
                continue;
            }

            $wc_product = wc_get_product($wc_product_id);
            if (!$wc_product) {
                continue;
            }

            $synced_product_ids[$wc_product_id] = true;
            $current_qty = $wc_product->get_stock_quantity();
            $before_qty = $current_qty !== null
                ? ((int) $current_qty + ($wc_reduced_by_pid[$wc_product_id] ?? 0))
                : null;
            $target_status = $new_qty > 0 ? 'instock' : 'outofstock';

            if ($current_qty === null || (int) $current_qty !== $new_qty || $wc_product->get_stock_status() !== $target_status) {
                $wc_product->set_manage_stock(true);
                $wc_product->set_stock_quantity($new_qty);
                $wc_product->set_stock_status($target_status);
                $wc_product->save();
            }

            // Log whenever effective stock changed (either via WC order reduction + API sync, or via API stock drift/out-of-stock)
            if ($before_qty === null || $before_qty !== $new_qty) {
                $product_title = $wc_product->get_name();
                $order_label = $context_order_id ? sprintf(', Order #%d', $context_order_id) : '';
                $stock_log_msg = sprintf(
                    'Stock updated "%s" (SKU: %s, ID: %d%s): Stock: %s → %d',
                    $product_title,
                    $sku !== '' ? $sku : $supplier_pid,
                    $wc_product_id,
                    $order_label,
                    $before_qty !== null ? (string) $before_qty : 'N/A',
                    $new_qty
                );

                if (function_exists('awsds_log_to_file')) {
                    awsds_log_to_file($stock_log_msg);
                }

                $wpdb->insert(
                    $table_name,
                    [
                        'url' => esc_url_raw($log_url),
                        'type' => $new_qty > 0 ? 'info' : 'warning',
                        'message' => $stock_log_msg,
                        'date' => $date,
                    ]
                );
            }
        }

        // Prevent WooCommerce from reducing stock a second time if wc_reduce_stock_levels runs later
        if ($mark_reduced_guard && $order instanceof WC_Order && !empty($synced_product_ids)) {
            foreach ($order->get_items() as $item) {
                if (!method_exists($item, 'get_product_id')) {
                    continue;
                }
                $item_pid = (int) $item->get_product_id();
                $item_vid = method_exists($item, 'get_variation_id') ? (int) $item->get_variation_id() : 0;
                if (isset($synced_product_ids[$item_pid]) || ($item_vid && isset($synced_product_ids[$item_vid]))) {
                    if (!$item->get_meta('_reduced_stock', true)) {
                        $item->add_meta_data('_reduced_stock', $item->get_quantity(), true);
                        $item->save();
                    }
                }
            }
        }
    }
}

if (!function_exists('awsds_build_supplier_order_payload')) {
    /**
     * Build the /api/orders/store request payload for a WooCommerce order.
     * Returns null if the order contains no products from AWSDS_DEFAULT_SUPPLIER.
     */
    function awsds_build_supplier_order_payload(WC_Order $order)
    {
        $has_supplier_products = false;
        $all_products_from_supplier = true;
        $supplier_products = [];
        $total_products = 0;

        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product) {
                continue;
            }

            $total_products++;
            $product_id = $product->get_id();
            $supplier = get_post_meta($product_id, 'supplier', true);
            if ($supplier === '' && $product->get_parent_id()) {
                $supplier = get_post_meta($product->get_parent_id(), 'supplier', true);
            }

            if ($supplier === AWSDS_DEFAULT_SUPPLIER) {
                $has_supplier_products = true;
                $supplier_products[] = $product_id;
            } else {
                $all_products_from_supplier = false;
            }
        }

        if (!$has_supplier_products) {
            return null;
        }

        $created_via = $order->get_created_via();
        switch ($created_via) {
            case 'checkout':
                $order_source = 'web';
                break;
            case 'admin':
                $order_source = 'admin';
                break;
            case 'rest-api':
                $order_source = 'app';
                break;
            default:
                $order_source = 'unknown';
        }

        $reseller_package_type = ($all_products_from_supplier && count($supplier_products) === $total_products)
            ? get_option('awsds-full-order-manage')
            : null;

        $delivery_method = get_option('awsds-order-manage') ? 1 : 0;
        $shipping_cost = get_option('awsds-shipping-charge') ? (float) $order->get_shipping_total() : 0.0;

        $user_id = $order->get_user_id();
        $user = $user_id ? get_user_by('id', $user_id) : false;
        $reward_point_used = (int) get_post_meta($order->get_id(), '_reward_points_used', true);

        $payment_method = (string) $order->get_payment_method();
        $order_status = ltrim((string) $order->get_status(), 'wc-');
        $payment_status = (strtolower($payment_method) === 'cod' && $order_status !== 'completed')
            ? 'COD'
            : ($order->is_paid() ? 'Paid' : ucfirst($order_status));

        $shipping_first = trim((string) $order->get_shipping_first_name());
        $shipping_last = trim((string) $order->get_shipping_last_name());
        $billing_first = trim((string) $order->get_billing_first_name());
        $billing_last = trim((string) $order->get_billing_last_name());
        $name = trim($shipping_first . ' ' . $shipping_last);
        $name = $name !== '' ? $name : trim($billing_first . ' ' . $billing_last);
        $name = sanitize_text_field($name);

        $email = sanitize_email($order->get_billing_email());

        $address_1 = trim((string) $order->get_shipping_address_1());
        $address_2 = trim((string) $order->get_shipping_address_2());
        if ($address_1 === '' && $address_2 === '') {
            $address_1 = trim((string) $order->get_billing_address_1());
            $address_2 = trim((string) $order->get_billing_address_2());
        }
        $address = trim($address_1 . ' ' . $address_2);
        $address = $address !== '' ? sanitize_text_field($address) : null;

        $country = (string) ($order->get_shipping_country() ?: $order->get_billing_country());
        $state_code = (string) ($order->get_shipping_state() ?: $order->get_billing_state());
        $states = function_exists('WC') ? WC()->countries->get_states($country) : [];
        $lookup_code = preg_replace('/^[A-Z]{2}-/i', '', $state_code);
        $resolved_state = (is_array($states) && isset($states[$state_code])) ? $states[$state_code]
            : ((is_array($states) && isset($states[$lookup_code])) ? $states[$lookup_code] : $state_code);

        $state = sanitize_text_field((string) $resolved_state);
        $city = sanitize_text_field((string) ($order->get_shipping_city() ?: $order->get_billing_city()));
        $postal_code = sanitize_text_field((string) ($order->get_shipping_postcode() ?: $order->get_billing_postcode()));

        $phone_raw = (string) $order->get_billing_phone();
        $phone = preg_replace('/\s+/', '', $phone_raw);
        $phone = preg_replace('/[^0-9+]/', '', $phone);
        $phone = $phone !== '' ? $phone : null;

        $address_parts = array_filter([$address, $city], function ($v) {
            return $v !== null && $v !== '';
        });
        $full_address = !empty($address_parts) ? implode(', ', $address_parts) : null;

        $order_details = [];
        $supplier_subtotal = 0.0;
        $supplier_total_after_discount = 0.0;
        $supplier_discount_total = 0.0;

        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product) {
                continue;
            }

            $product_id = $product->get_id();
            $meta_source_id = $product_id;
            $supplier = get_post_meta($product_id, 'supplier', true);
            if ($supplier === '' && $product->get_parent_id()) {
                $meta_source_id = $product->get_parent_id();
                $supplier = get_post_meta($meta_source_id, 'supplier', true);
            }

            if ($supplier !== AWSDS_DEFAULT_SUPPLIER) {
                continue;
            }

            $qty = max(1, (int) $item->get_quantity());
            $supplier_product_id = get_post_meta($meta_source_id, 'supplier_product_id', true);
            $wholesale_price = get_post_meta($meta_source_id, 'wholesale_price', true);
            $mrp_price = get_post_meta($product_id, '_price', true);
            if ($mrp_price === '' && $meta_source_id !== $product_id) {
                $mrp_price = get_post_meta($meta_source_id, '_price', true);
            }

            $line_subtotal = (float) $item->get_subtotal();
            $line_total = (float) $item->get_total();
            $unit_price = $line_subtotal / $qty;
            $line_discount = max(0.0, round($line_subtotal - $line_total));

            $order_details[] = [
                'supplier_product_id' => is_numeric($supplier_product_id) ? (int) $supplier_product_id : $supplier_product_id,
                'sku' => (string) $product->get_sku(),
                'supplier' => AWSDS_DEFAULT_SUPPLIER,
                'product_id' => (int) $product_id,
                'quantity' => $qty,
                'wholesale_price' => (float) $wholesale_price,
                'unit_price' => (float) $unit_price,
                'mrp_price' => (float) $mrp_price,
                'total_price' => $line_total,
                'discount' => $line_discount,
                'reward_point_used' => $reward_point_used,
            ];

            $supplier_subtotal += $line_subtotal;
            $supplier_total_after_discount += $line_total;
            $supplier_discount_total += $line_discount;
        }

        if (empty($order_details)) {
            return null;
        }

        $user_payload = [];
        if (get_option('awsds-order-manage')) {
            $user_email = $user ? $user->user_email : $order->get_billing_email();
            $user_payload = [
                'id' => $user_id,
                'name' => $user ? $user->display_name : trim($billing_first . ' ' . $billing_last),
                'email' => $user_email !== '' ? $user_email : null,
            ];
        }

        return [
            'reseller_package_type' => $reseller_package_type,
            'platform_source' => home_url(),
            'platform_user_id' => get_current_user_id() ?: (int) $user_id,
            'platform_order_id' => $order->get_id(),
            'order_source' => $order_source,
            'delivery_method' => $delivery_method,
            'delivary_method' => $delivery_method,
            'payment_type' => $payment_method,
            'payment_status' => $payment_status,
            'delivery_status' => ucfirst($order_status),
            'date' => current_time('Y-m-d H:i:s'),
            'is_recurring' => '',
            'note' => $order->get_customer_note(),
            'subtotal' => (float) $supplier_subtotal,
            'total' => (float) $supplier_total_after_discount,
            'grand_total' => (float) ($supplier_total_after_discount + $shipping_cost),
            'shipping_cost' => $shipping_cost,
            'discount' => (float) round($supplier_discount_total),
            'reward_point_used' => $reward_point_used,
            'order_details' => $order_details,
            'user' => $user_payload,
            'shipping_address' => [
                'name' => $name,
                'phone' => $phone,
                'email' => $email !== '' ? $email : null,
                'address' => $full_address,
                'area' => null,
                'District' => $city !== '' ? $city : null,
                'state' => ($postal_code !== '' ? $state . '-' . $postal_code : $state),
                'area_id' => null,
                'district_id' => null,
                'city_id' => null,
                'zone_id' => null,
            ],
        ];
    }
}

if (!function_exists('awsds_save_order_supplier_meta')) {
    /**
     * Save supplier metadata to BOTH WooCommerce HPOS (wc_orders_meta) and legacy wp_postmeta
     * so HPOS DataSynchronizer / backfill_post_record never wipes supplier_order_id.
     */
    function awsds_save_order_supplier_meta($order_or_id, array $meta_values, $live_order = null)
    {
        $order = null;
        if ($live_order instanceof WC_Order) {
            $order = $live_order;
        } elseif ($order_or_id instanceof WC_Order) {
            $order = $order_or_id;
        }

        $order_id = $order ? $order->get_id() : intval($order_or_id);
        if (!$order_id) {
            return;
        }

        if (!$order && function_exists('wc_get_order')) {
            $order = wc_get_order($order_id);
        }

        foreach ($meta_values as $meta_key => $meta_val) {
            update_post_meta($order_id, $meta_key, $meta_val);
            if ($order instanceof WC_Order && method_exists($order, 'update_meta_data')) {
                $order->update_meta_data($meta_key, $meta_val);
            }
        }

        if ($order instanceof WC_Order && method_exists($order, 'save_meta_data')) {
            $order->save_meta_data();
        }

        wp_cache_delete($order_id, 'post_meta');
    }
}

if (!function_exists('awsds_get_order_supplier_id')) {
    /**
     * Read supplier_order_id reliably across HPOS (wc_orders_meta), WC_Order object, and legacy wp_postmeta.
     */
    function awsds_get_order_supplier_id($order_or_id)
    {
        global $wpdb;

        $order = ($order_or_id instanceof WC_Order) ? $order_or_id : null;
        $order_id = $order ? $order->get_id() : intval($order_or_id);
        if (!$order_id) {
            return '';
        }

        if ($order && method_exists($order, 'get_meta')) {
            $val = $order->get_meta('supplier_order_id', true);
            if ($val !== '' && $val !== null && $val !== false) {
                return (string) $val;
            }
        }

        if (!$order && function_exists('wc_get_order')) {
            $loaded_order = wc_get_order($order_id);
            if ($loaded_order && method_exists($loaded_order, 'get_meta')) {
                $val = $loaded_order->get_meta('supplier_order_id', true);
                if ($val !== '' && $val !== null && $val !== false) {
                    return (string) $val;
                }
            }
        }

        $val = get_post_meta($order_id, 'supplier_order_id', true);
        if ($val !== '' && $val !== null && $val !== false) {
            return (string) $val;
        }

        // Direct DB fallback for HPOS wc_orders_meta (bypasses any stale object cache)
        $hpos_meta_table = $wpdb->prefix . 'wc_orders_meta';
        static $has_hpos_meta_table = null;
        if ($has_hpos_meta_table === null) {
            $has_hpos_meta_table = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hpos_meta_table)) === $hpos_meta_table);
        }
        if ($has_hpos_meta_table) {
            $db_val = $wpdb->get_var($wpdb->prepare(
                "SELECT meta_value FROM {$hpos_meta_table} WHERE order_id = %d AND meta_key = 'supplier_order_id' AND meta_value != '' ORDER BY id DESC LIMIT 1",
                $order_id
            ));
            if ($db_val !== null && $db_val !== '') {
                return (string) $db_val;
            }
        }

        // Direct DB fallback for wp_postmeta
        $post_val = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'supplier_order_id' AND meta_value != '' ORDER BY meta_id DESC LIMIT 1",
            $order_id
        ));
        if ($post_val !== null && $post_val !== '') {
            return (string) $post_val;
        }

        return '';
    }
}
