<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * EcommerceCart Core
 */
/**
 * EcommerceCart — Premium WooCommerce Cart Renderer
 *
 * Shortcodes:
 * [ecommercecart_modern_cart]
 * [ecommercecart_cart_summary]
 *
 * WooCommerce Store API provides the cart data.
 */

/* =========================================================
 * SHORTCODE: PRODUCT CART
 * ========================================================= */

add_shortcode( 'ecommercecart_modern_cart', 'glisscart_modern_cart_shortcode' );

function glisscart_modern_cart_shortcode() {

    $cart_api_url = rest_url( 'wc/store/v1/cart' );

    ob_start();
    ?>

    <div
        class="ecommercecart-modern-cart"
        data-cart-endpoint="<?php echo esc_attr( $cart_api_url ); ?>"
    >
        <div class="ecommercecart-modern-cart-loading">
            <span class="ecommercecart-cart-loading-line"></span>
            <span class="ecommercecart-cart-loading-line ecommercecart-cart-loading-line-short"></span>
        </div>
    </div>
<?php

return ob_get_clean();
}

/* =========================================================
 * SHORTCODE: CART SUMMARY
 * ========================================================= */

add_shortcode(
    'ecommercecart_cart_summary',
    'glisscart_cart_summary_shortcode'
);

function glisscart_cart_summary_shortcode() {

    $cart_api_url =
        rest_url(
            'wc/store/v1/cart'
        );

    return
        '<div ' .
        'class="ecommercecart-cart-summary" ' .
        'data-cart-endpoint="' .
        esc_attr($cart_api_url) .
        '" ' .
        'aria-live="polite">' .
            '<div class="ecommercecart-modern-cart-loading">' .
                'Loading…' .
            '</div>' .
        '</div>';
}
