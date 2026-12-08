<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
// Add custom columns to the product list
add_filter('manage_edit-product_columns', 'awsds_add_supplier_columns_to_product_list');

function awsds_add_supplier_columns_to_product_list($columns)
{
    // Find the position of the 'price' column
    $target_key = 'price'; // Replace 'price' with the key of the target column
    $target_position = array_search($target_key, array_keys($columns));

    // Insert the supplier columns after the target column
    if ($target_position !== false) {
        // Adjust the position to insert after the target column
        $columns = array_slice($columns, 0, $target_position + 1, true) +
            ['supplier' => __('Supplier', 'azan-wholesale-reseller')] +
            ['supplier_product_id' => __('Supplier Product ID', 'azan-wholesale-reseller')] +
            array_slice($columns, $target_position + 1, null, true);
    } else {
        // If the target column doesn't exist, just append at the end
        $columns['supplier'] = __('Supplier', 'azan-wholesale-reseller');
        $columns['supplier_product_id'] = __('Supplier Product ID', 'azan-wholesale-reseller');
    }

    return $columns;
}

// Populate the custom columns with data
add_action('manage_product_posts_custom_column', 'awsds_populate_supplier_columns', 10, 2);

function awsds_populate_supplier_columns($column, $post_id)
{
    switch ($column) {
        case 'supplier':
            $supplier = get_post_meta($post_id, 'supplier', true);
            echo esc_html(ucfirst($supplier));
            break;

        case 'supplier_product_id':
            $supplier_product_id = get_post_meta($post_id, 'supplier_product_id', true);
            echo esc_html($supplier_product_id);
            break;
    }
}

// Make the columns sortable (optional)
add_filter('manage_edit-product_sortable_columns', 'awsds_make_supplier_columns_sortable');

function awsds_make_supplier_columns_sortable($columns)
{
    $columns['supplier'] = 'supplier';
    $columns['supplier_product_id'] = 'supplier_product_id';
    $columns['wholesale_price'] = 'wholesale_price';
    return $columns;
}

// Handle sorting logic (optional)
add_action('pre_get_posts', 'awsds_handle_supplier_column_sorting');

function awsds_handle_supplier_column_sorting($query)
{
    if (!is_admin() || !$query->is_main_query()) {
        return;
    }

    $orderby = $query->get('orderby');

    if ($orderby === 'supplier') {
        $query->set('meta_key', 'supplier');
        $query->set('orderby', 'meta_value');
    } elseif ($orderby === 'supplier_product_id') {
        $query->set('meta_key', 'supplier_product_id');
        $query->set('orderby', 'meta_value_num');
    }
}

// Styles handled via proper enqueuing in main plugin file


// Displaying the Data on the product edit screen
add_action('woocommerce_product_options_general_product_data', 'awsds_display_supplier_data_in_admin');

function awsds_display_supplier_data_in_admin()
{
    global $post;

    // Get the metadata
    $supplier = get_post_meta($post->ID, 'supplier', true);
    $supplier_product_id = get_post_meta($post->ID, 'supplier_product_id', true);
    $wholesale_price = get_post_meta($post->ID, 'wholesale_price', true);

    // Display the data
    echo '<div class="options_group">';
    woocommerce_wp_text_input([
        'id' => 'supplier',
        'label' => __('Supplier', 'azan-wholesale-reseller'),
        'value' => $supplier,
        'custom_attributes' => ['readonly' => 'readonly'],
    ]);
    woocommerce_wp_text_input([
        'id' => 'supplier_product_id',
        'label' => __('Supplier Product ID', 'azan-wholesale-reseller'),
        'value' => $supplier_product_id,
        'custom_attributes' => ['readonly' => 'readonly'],
    ]);
    woocommerce_wp_text_input([
        'id' => 'wholesale_price',
        'label' => __('Wholesale Price', 'azan-wholesale-reseller'),
        'value' => $wholesale_price,
        'custom_attributes' => ['readonly' => 'readonly'],
    ]);
    echo '</div>';
}


// Add a custom column to the WooCommerce products list
add_filter('manage_edit-product_columns', 'add_wholesale_price_column');
function add_wholesale_price_column($columns)
{
    $target_key = 'price';
    $target_position = array_search($target_key, array_keys($columns));

    if ($target_position !== false) {
        $columns = array_slice($columns, 0, $target_position + 1, true) +
            ['wholesale_price' => __('Wholesale Price', 'azan-wholesale-reseller')] +
            array_slice($columns, $target_position + 1, null, true);
    } else {
        $columns['wholesale_price'] = __('Wholesale Price', 'azan-wholesale-reseller');
    }
    return $columns;
}

// Populate the custom column
add_action('manage_product_posts_custom_column', 'show_wholesale_price_column', 10, 2);
function show_wholesale_price_column($column, $post_id)
{
    if ($column === 'wholesale_price') {
        $wholesale_price = get_post_meta($post_id, 'wholesale_price', true);
        echo $wholesale_price ? esc_html($wholesale_price) : esc_html__('N/A', 'azan-wholesale-reseller');
    }
}

// Column width handled via proper CSS enqueuing

// Handle sorting logic for Wholesale Price
add_action('pre_get_posts', 'awsds_handle_wholesale_price_sorting');

function awsds_handle_wholesale_price_sorting($query)
{
    if (!is_admin() || !$query->is_main_query()) {
        return;
    }

    $orderby = $query->get('orderby');

    if ($orderby === 'wholesale_price') {
        $query->set('meta_key', 'wholesale_price'); // Use the same meta key as for updating
        $query->set('orderby', 'meta_value_num'); // Sort as a numeric value
    }
}

// Handle sorting logic for Unit Price
add_action('pre_get_posts', 'awsds_handle_unit_price_sorting');
function awsds_handle_unit_price_sorting($query)
{
    if (!is_admin() || !$query->is_main_query()) {
        return;
    }

    $orderby = $query->get('orderby');

    if ($orderby === 'unit_price') {
        $query->set('meta_key', '_regular_price'); // Use correct meta key
        $query->set('orderby', 'meta_value_num');
    }
}


// Step 1: Add custom column after the "Date" column in ADMIN order list (HPOS + Legacy CPT)
add_filter('manage_woocommerce_page_wc-orders_columns', 'coc_add_order_id_column');
add_filter('manage_edit-shop_order_columns', 'coc_add_order_id_column');

function coc_add_order_id_column($columns)
{
    $new_columns = [];

    foreach ($columns as $key => $value) {
        $new_columns[$key] = $value;
        if ($key === 'order_date') { // Insert after "Date" column
            $new_columns['supplier_order_id'] = __('Order ID', 'azan-wholesale-reseller');
        }
    }

    return $new_columns;
}

// Step 2: Populate the column with the stored supplier_order_id value (HPOS + Legacy CPT)
add_action('manage_woocommerce_page_wc-orders_custom_column', 'coc_display_order_id_column_data', 10, 2);
add_action('manage_shop_order_posts_custom_column', 'coc_display_order_id_column_data', 10, 2);

function coc_display_order_id_column_data($column, $order)
{
    if ($column === 'supplier_order_id') {
        $supplier_order_id = function_exists('awsds_get_order_supplier_id')
            ? awsds_get_order_supplier_id($order)
            : get_post_meta($order instanceof WC_Order ? $order->get_id() : intval($order), 'supplier_order_id', true);
        echo !empty($supplier_order_id) ? esc_html($supplier_order_id) : '—'; // Show stored value or a dash if empty
    }
}
// Make the custom column sortable (optional)
add_filter('manage_woocommerce_page_wc-orders_sortable_columns', 'rudr_make_new_column_sortable');
function rudr_make_new_column_sortable($columns)
{
    $columns['supplier_order_id'] = 'supplier_order_id';
    return $columns;
}

// Handle sorting logic for the custom column (optional)
add_action('pre_get_posts', 'rudr_handle_new_column_sorting');
function rudr_handle_new_column_sorting($query)
{
    if (!is_admin() || !$query->is_main_query()) {
        return;
    }

    if ($query->get('orderby') === 'supplier_order_id') {
        $query->set('meta_key', 'supplier_order_id');
        $query->set('orderby', 'meta_value');
    }
}


// Hide SKU from frontend
add_filter( 'wc_product_sku_enabled', function ( $enabled ) {
	return is_admin() ? $enabled : false;
} );

// Hide product categories on the frontend (Single Product Page Only)
add_filter( 'woocommerce_get_product_category_list', function ( $html ) {
	return is_product() ? '' : $html;
}, 10, 1 );

// Remove product meta from the single product page
add_action( 'template_redirect', function () {
	if ( is_product() ) {
		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );
	}
} );
// Product meta hiding handled via proper CSS enqueuing

// Hide SKU and category handled via proper CSS enqueuing

