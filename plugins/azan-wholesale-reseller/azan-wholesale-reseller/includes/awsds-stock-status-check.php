<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

// Include Supplier functionality and api url
require_once plugin_dir_path(dirname(__FILE__)) . "config/config.php";

// Add hook for admin product edit page load
add_action('load-post.php', 'awsds_update_supplier_on_edit');

function awsds_update_supplier_on_edit()
{
    global $typenow;

    // Check if we're on product edit page
    if ($typenow !== 'product' || !isset($_GET['action']) || $_GET['action'] !== 'edit') {
        return;
    }

    // Verify nonce and capability
    if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'edit-post_product')) {
        return;
    }

    if (!current_user_can('edit_products')) {
        return;
    }

    // Get product ID from URL parameter
    $product_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
    if (!$product_id) {
        return;
    }

    $supplier_product_id = get_post_meta($product_id, 'supplier_product_id', true);
    if (!$supplier_product_id) {
        return;
    }

    // Update supplier information from config
    update_post_meta($product_id, 'supplier', AWSDS_DEFAULT_SUPPLIER);
}
