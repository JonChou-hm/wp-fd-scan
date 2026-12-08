<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * EcommerceCart — Add to Cart Notification
 */
/**
 * EcommerceCart — Add to Cart Notification
 *
 * Displays a compact product notification when
 * an item has been successfully added to the cart.
 *
 * Supports:
 * - WooCommerce AJAX add-to-cart
 * - WooCommerce Blocks add-to-cart
 * - Normal single-product form submission
 *
 * Separate from the main EcommerceCart Integration.
 */


/**
 * EcommerceCart — Disable WooCommerce Default Add-to-Cart Notice
 *
 * The custom EcommerceCart notification replaces
 * WooCommerce's standard success notice.
 */
add_filter(
    'wc_add_to_cart_message_html',
    function () {
        return '';
    },
    10
);


/* =========================================================
 * SERVER-SIDE SINGLE PRODUCT ADD DETECTION
 * ========================================================= */

/**
 * Store a tiny temporary marker when a product is added
 * through WooCommerce's normal non-AJAX form submission.
 *
 * This allows the notification to survive the page reload.
 */

add_action(
    'woocommerce_add_to_cart',
    'glisscart_store_pending_notification',
    10,
    6
);

function glisscart_store_pending_notification(
    $cart_item_key,
    $product_id,
    $quantity,
    $variation_id,
    $variation,
    $cart_item_data
) {

    /*
     * Do not create this marker during a normal AJAX request.
     * AJAX additions are already handled by the JavaScript
     * added_to_cart event below.
     */

    if ( wp_doing_ajax() ) {
        return;
    }


    /*
     * Store the variation ID when available.
     * Otherwise store the normal product ID.
     */

    $notification_product_id =
        $variation_id
            ? (int) $variation_id
            : (int) $product_id;


    if ( ! $notification_product_id ) {
        return;
    }


    $notification_data = wp_json_encode(
        array(
            'product_id' => $notification_product_id,
            'quantity'   => (int) $quantity,
            'timestamp'  => time()
        )
    );


    setcookie(
        'ecommercecart_pending_notification',
        $notification_data,
        time() + 30,
        COOKIEPATH ? COOKIEPATH : '/',
        COOKIE_DOMAIN,
        is_ssl(),
        false
    );

}
