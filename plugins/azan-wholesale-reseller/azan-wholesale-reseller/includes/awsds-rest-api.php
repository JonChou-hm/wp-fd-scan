<?php
if (!defined('ABSPATH')) {
    exit;
}

// Register Custom API Endpoint for updating product stock by SKU
add_action('rest_api_init', function () {
    register_rest_route('awsds/v3', '/update-stock', array(
        'methods' => 'POST',
        'callback' => 'update_product_stock_by_sku',
        'permission_callback' => 'validate_custom_api_key',
        'args' => array(
            'sku' => array(
                'required' => true,
                'type' => 'string',
            ),
            'supplier' => array(
                'required' => true,
                'type' => 'string',
            ),
            'stock' => array(
                'required' => false,
                'validate_callback' => function ($param) {
                    return $param === '' || is_null($param) || is_numeric($param);
                },
            ),
        ),
    ));
});

// Callback function to update stock
function update_product_stock_by_sku($request)
{
    $sku = sanitize_text_field($request['sku']);
    $supplier = isset($request['supplier']) ? sanitize_text_field($request['supplier']) : null;
    $stock = (isset($request['stock']) && $request['stock'] !== '') ? intval($request['stock']) : null;

    // Check if SKU exists in DB
    global $wpdb;
    $sku_exists = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value = %s LIMIT 1",
        $sku
    ));

    if (!$sku_exists) {
        return new WP_Error(
            'sku_not_found',
            sprintf('SKU "%s" does not exist in the wordpress database.', $sku),
            array('status' => 404, 'sku' => $sku)
        );
    }

    // Validate supplier
    if ($supplier === null || !defined('AWSDS_DEFAULT_SUPPLIER') || $supplier !== AWSDS_DEFAULT_SUPPLIER) {
        if (get_option('awsds-debug-manage') == 1) {
            global $wpdb;
            $table_name = $wpdb->prefix . 'awsds_logs';
            $api_url = $_SERVER['REQUEST_URI'];
            $message = sprintf(
                'Supplier mismatch: Provided Supplier "%s" does not match AWSDS_DEFAULT_SUPPLIER "%s" (SKU: %s)',
                $supplier,
                defined('AWSDS_DEFAULT_SUPPLIER') ? AWSDS_DEFAULT_SUPPLIER : 'NOT_DEFINED',
                $sku
            );
            $wpdb->insert(
                $table_name,
                [
                    'url' => esc_url_raw($api_url),
                    'type' => 'error',
                    'message' => $message,
                    'date' => current_time('mysql')
                ]
            );
        }
        return new WP_Error(
            'supplier_mismatch',
            sprintf('Provided Supplier "%s" does not match the allowed supplier.', $supplier),
            array('status' => 400, 'sku' => $sku, 'supplier' => $supplier)
        );
    }

    // Find product by SKU and supplier only
    global $wpdb;
    $product_id = $wpdb->get_var($wpdb->prepare(
        "SELECT pm1.post_id
         FROM {$wpdb->postmeta} pm1
         INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
         WHERE pm1.meta_key = '_sku' AND pm1.meta_value = %s
           AND pm2.meta_key = 'supplier' AND pm2.meta_value = %s
         LIMIT 1",
        $sku,
        $supplier
    ));

    // If product ID is not found, return error with SKU and supplier
    if (!$product_id) {
        if (get_option('awsds-debug-manage') == 1) {
            $table_name = $wpdb->prefix . 'awsds_logs';
            $api_url = $_SERVER['REQUEST_URI'];
            $message = sprintf(
                'Update FAILED: Product with this SKU and supplier not found (SKU: %s, Supplier: %s)',
                $sku,
                $supplier
            );
            $wpdb->insert(
                $table_name,
                [
                    'url' => esc_url_raw($api_url),
                    'type' => 'error',
                    'message' => $message,
                    'date' => current_time('mysql')
                ]
            );
        }
        return new WP_Error(
            'no_product',
            sprintf('Product with this SKU  not found (SKU: %s)', $sku),
            array('status' => 404, 'sku' => $sku, 'supplier' => $supplier)
        );
    }

    // Get the product object
    $product = wc_get_product($product_id);
    if (!$product) {
        if (get_option('awsds-debug-manage') == 1) {
            global $wpdb;
            $table_name = $wpdb->prefix . 'awsds_logs';
            $api_url = $_SERVER['REQUEST_URI'];
            $message = sprintf(
                'Update FAILED: Product object not found for SKU: %s (ID: %d)',
                $sku,
                $product_id
            );
            $wpdb->insert(
                $table_name,
                [
                    'url' => esc_url_raw($api_url),
                    'type' => 'error',
                    'message' => $message,
                    'date' => current_time('mysql')
                ]
            );
        }
        return new WP_Error('no_product', 'Product with this SKU not found', array('status' => 404));
    }

    // Store old values for comparison
    $old_stock = $product->get_stock_quantity();

    $changes = [];
    $update_needed = false;

    // Update stock (mandatory)
    if ($stock !== null && $old_stock != $stock) {
        $product->set_stock_quantity($stock);
        $product->set_stock_status($stock > 0 ? 'instock' : 'outofstock');
        $changes[] = sprintf('Stock: %d → %d', $old_stock, $stock);
        $update_needed = true;
    }



    // Only save if something changed
    $saved = $update_needed ? $product->save() : true;

    // Get new values after update
    $new_stock = $product->get_stock_quantity();

    // Debug log if enabled
    if (get_option('awsds-debug-manage') == 1) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'awsds_logs';
        $api_url = $_SERVER['REQUEST_URI'];
        $product_title = $product->get_name();

        if ($saved) {
            if (!empty($changes)) {
                $message = sprintf(
                    'Updated "%s" (SKU: %s, ID: %d): %s',
                    $product_title,
                    $sku,
                    $product_id,
                    implode(', ', $changes)
                );
            } else {
                $message = sprintf(
                    'No changes needed for "%s" (SKU: %s, ID: %d) - all values already current',
                    $product_title,
                    $sku,
                    $product_id
                );
            }
            $type = 'info';
        } else {
            $message = sprintf(
                'Update FAILED for "%s" (SKU: %s, ID: %d): Save operation failed',
                $product_title,
                $sku,
                $product_id
            );
            $type = 'error';
        }

        $wpdb->insert(
            $table_name,
            [
                'url' => esc_url_raw($api_url),
                'type' => $type,
                'message' => $message,
                'date' => current_time('mysql')
            ]
        );
    }

    // API response
    if ($saved) {
        return array(
            'status' => 'success',
            'message' => sprintf('Updated successfully for supplier "%s"', $supplier),
            'sku' => $sku,
            'supplier' => $supplier,
            'product_id' => $product_id,
            'old_stock' => $old_stock,
            'new_stock' => $new_stock,
            'changes' => $changes
        );
    } else {
        return new WP_Error(
            'product_update_failed',
            'Product update failed',
            array(
                'status' => 500,
                'sku' => $sku,
                'product_id' => $product_id,
                'attempted_changes' => $changes
            )
        );
    }
}

// Register Custom API Endpoint for updating product details by SKU
add_action('rest_api_init', function () {
    register_rest_route('awsds/v3', '/update-product', array(
        'methods' => 'POST',
        'callback' => 'update_product',
        'permission_callback' => 'validate_custom_api_key',
        'args' => array(
            'sku' => array(
                'required' => true,
                'type' => 'string',
            ),
            'supplier' => array(
                'required' => true,
                'type' => 'string',
            ),
            'name' => array(
                'required' => false,
                'type' => 'string',
            ),
            'price' => array(
                'required' => false,
                'validate_callback' => function ($param) {
                    return $param === '' || is_null($param) || is_numeric($param);
                },
            ),
            'wholesale_price' => array(
                'required' => false,
                'validate_callback' => function ($param) {
                    return $param === '' || is_null($param) || is_numeric($param);
                },
            ),
        ),
    ));
});

function update_product($request)
{
    $sku = sanitize_text_field($request['sku']);
    $supplier = isset($request['supplier']) ? sanitize_text_field($request['supplier']) : null;
    $name = (isset($request['name']) && $request['name'] !== '') ? sanitize_text_field($request['name']) : null;
    $price = (isset($request['price']) && $request['price'] !== '') ? floatval($request['price']) : null;
    $wholesale_price = (isset($request['wholesale_price']) && $request['wholesale_price'] !== '') ? floatval($request['wholesale_price']) : null;

    // Check if SKU exists in DB
    global $wpdb;
    $sku_exists = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value = %s LIMIT 1",
        $sku
    ));

    if (!$sku_exists) {
        return new WP_Error(
            'sku_not_found',
            sprintf('SKU "%s" does not exist in the wordpress database.', $sku),
            array('status' => 404, 'sku' => $sku)
        );
    }


    // Validate supplier
    if ($supplier === null || !defined('AWSDS_DEFAULT_SUPPLIER') || $supplier !== AWSDS_DEFAULT_SUPPLIER) {
        if (get_option('awsds-debug-manage') == 1) {
            global $wpdb;
            $table_name = $wpdb->prefix . 'awsds_logs';
            $api_url = $_SERVER['REQUEST_URI'];
            $message = sprintf(
                'Supplier mismatch: Provided Supplier "%s" does not match AWSDS_DEFAULT_SUPPLIER "%s" (SKU: %s)',
                $supplier,
                defined('AWSDS_DEFAULT_SUPPLIER') ? AWSDS_DEFAULT_SUPPLIER : 'NOT_DEFINED',
                $sku
            );
            $wpdb->insert(
                $table_name,
                [
                    'url' => esc_url_raw($api_url),
                    'type' => 'error',
                    'message' => $message,
                    'date' => current_time('mysql')
                ]
            );
        }
        return new WP_Error(
            'supplier_mismatch',
            sprintf('Provided Supplier "%s" does not match the allowed supplier.', $supplier),
            array('status' => 400, 'sku' => $sku, 'supplier' => $supplier)
        );
    }

    // Find product by SKU and supplier only
    global $wpdb;
    $product_id = $wpdb->get_var($wpdb->prepare(
        "SELECT pm1.post_id
         FROM {$wpdb->postmeta} pm1
         INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
         WHERE pm1.meta_key = '_sku' AND pm1.meta_value = %s
           AND pm2.meta_key = 'supplier' AND pm2.meta_value = %s
         LIMIT 1",
        $sku,
        $supplier
    ));

    // If product ID is not found, return error with SKU and supplier
    if (!$product_id) {
        if (get_option('awsds-debug-manage') == 1) {
            $table_name = $wpdb->prefix . 'awsds_logs';
            $api_url = $_SERVER['REQUEST_URI'];
            $message = sprintf(
                'Update FAILED: Product with this SKU and supplier not found (SKU: %s, Supplier: %s)',
                $sku,
                $supplier
            );
            $wpdb->insert(
                $table_name,
                [
                    'url' => esc_url_raw($api_url),
                    'type' => 'error',
                    'message' => $message,
                    'date' => current_time('mysql')
                ]
            );
        }
        return new WP_Error(
            'no_product',
            sprintf('Product with this SKU (SKU: %s)', $sku),
            array('status' => 404, 'sku' => $sku, 'supplier' => $supplier)
        );
    }

    // Get the product object
    $product = wc_get_product($product_id);
    if (!$product) {
        if (get_option('awsds-debug-manage') == 1) {
            global $wpdb;
            $table_name = $wpdb->prefix . 'awsds_logs';
            $api_url = $_SERVER['REQUEST_URI'];
            $message = sprintf(
                'Update FAILED: Product object not found for SKU: %s (ID: %d)',
                $sku,
                $product_id
            );
            $wpdb->insert(
                $table_name,
                [
                    'url' => esc_url_raw($api_url),
                    'type' => 'error',
                    'message' => $message,
                    'date' => current_time('mysql')
                ]
            );
        }
        return new WP_Error('no_product', 'Product with this SKU not found', array('status' => 404));
    }

    // Store old values for comparison
    $old_name = $product->get_name();
    $old_price = $product->get_price(); // Current price
    $old_wholesale_price = get_post_meta($product_id, 'wholesale_price', true); // Regular price

    $changes = [];
    $update_needed = false;

    // Update name if provided and different
    if ($name !== '' && $name !== $old_name) {
        $product->set_name($name);
        $changes[] = sprintf('Name: "%s" → "%s"', $old_name, $name);
        $update_needed = true;
    }

    // Update wholesale price in custom meta if provided and different
    if ($wholesale_price !== null && $wholesale_price != $old_wholesale_price) {
        update_post_meta($product_id, 'wholesale_price', $wholesale_price);
        $changes[] = sprintf('Wholesale Price: %s → %s', $old_wholesale_price, $wholesale_price);
        $update_needed = true;
    }

    // Update sale price if provided and different
    if ($price !== null && $price != $old_price) {
        $product->set_regular_price($price);
        $changes[] = sprintf('Sale Price: %s → %s', $old_price, $price);
        $update_needed = true;
    }


    // Only save if something changed
    $saved = $update_needed ? $product->save() : true;

    // Get new values after update
    $new_name = $product->get_name();
    $new_price = $product->get_price();
    $new_regular_price = $product->get_regular_price();
    $new_stock = $product->get_stock_quantity();

    // Debug log if enabled
    if (get_option('awsds-debug-manage') == 1) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'awsds_logs';
        $api_url = $_SERVER['REQUEST_URI'];
        $product_title = $product->get_name();

        if ($saved) {
            if (!empty($changes)) {
                $message = sprintf(
                    'Updated "%s" (SKU: %s, ID: %d): %s',
                    $product_title,
                    $sku,
                    $product_id,
                    implode(', ', $changes)
                );
            } else {
                $message = sprintf(
                    'No changes needed for "%s" (SKU: %s, ID: %d) - all values already current',
                    $product_title,
                    $sku,
                    $product_id
                );
            }
            $type = 'info';
        } else {
            $message = sprintf(
                'Update FAILED for "%s" (SKU: %s, ID: %d): Save operation failed',
                $product_title,
                $sku,
                $product_id
            );
            $type = 'error';
        }

        $wpdb->insert(
            $table_name,
            [
                'url' => esc_url_raw($api_url),
                'type' => $type,
                'message' => $message,
                'date' => current_time('mysql')
            ]
        );
    }

    // API response
    if ($saved) {
        return array(
            'status' => 'success',
            'message' => sprintf('Updated successfully for supplier "%s"', $supplier),
            'sku' => $sku,
            'supplier' => $supplier,
            'name' => $new_name,
            'price' => $new_price,
            // 'wholesale_price' => $new_regular_price,
            'product_id' => $product_id,
            'new_stock' => $new_stock,
            'changes' => $changes
        );
    } else {
        return new WP_Error(
            'product_update_failed',
            'Product update failed',
            array(
                'status' => 500,
                'sku' => $sku,
                'product_id' => $product_id,
                'attempted_changes' => $changes
            )
        );
    }
}

// Security check with custom API key
function validate_custom_api_key($request)
{
    //--> $provided_key = $request->get_header('X-API-KEY');
    $request_app_id = $request->get_header('App-ID');
    $request_secret_key = $request->get_header('Secret-Key');
    // Log the received App-ID and Secret-Key
    $valid_app_id = get_option('awsds_app_id_key');
    $valid_secret_key = get_option('awsds_api_key');
    
    return $request_app_id && $request_secret_key && $request_app_id === $valid_app_id && $request_secret_key === $valid_secret_key;
}