<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clear cached products and categories when products or taxonomies change.
 */
function clear_dialogpay_products_cache_on_product_change()
{
    delete_transient('dialogpay_products_cache');
    delete_transient('dialogpay_categories_cache');
}

add_action('save_post_product', 'clear_dialogpay_products_cache_on_product_change');
add_action('woocommerce_delete_product', 'clear_dialogpay_products_cache_on_product_change');
add_action('woocommerce_after_product_object_save', 'clear_dialogpay_products_cache_on_product_change');
add_action('woocommerce_product_quick_edit_save', 'clear_dialogpay_products_cache_on_product_change');
add_action('create_product_cat', 'clear_dialogpay_products_cache_on_product_change');
add_action('edit_product_cat', 'clear_dialogpay_products_cache_on_product_change');
add_action('delete_product_cat', 'clear_dialogpay_products_cache_on_product_change');
