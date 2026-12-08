<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CCODR_Restrictions {

    /**
     *
     *
     * @param float $max_cod_total Maximum allowed COD order total.
     * @param array $allowed_cats  Allowed category slugs for COD.
     * @return array List of error messages (empty if all checks passed).
     */
    public static function get_restriction_messages( $max_cod_total, $allowed_cats ) {
    $errors   = [];
    $cart     = WC()->cart;
    

    if ( ! $cart || ! method_exists( $cart, 'get_cart' ) ) {
        return $errors;
    }

    $cod_cart_total = $cart->total;
    $cart_cats = [];

        foreach ( $cart->get_cart() as $cart_item ) {
            $terms = get_the_terms( $cart_item['product_id'], 'product_cat' );
            if ( $terms && ! is_wp_error( $terms ) ) {
                foreach ( $terms as $term ) {
                    $cart_cats[] = $term->slug;
                }
            }
        }

    $cart_cats = array_unique( $cart_cats, SORT_STRING );

    if ( ! ccodr_order_total_check( $max_cod_total, $cod_cart_total ) ) {
        $errors[] = sprintf(
            /* translators: %s: maximum allowed COD order total */
            __( "Order price limit reached. COD is only available for orders under %s.", 'controlled-cod-restriction' ),
            wc_price( $max_cod_total )
        );
    }

    if ( ! ccodr_category_check( $allowed_cats, $cart_cats ) ) {
        $errors[] = __( "Cash on Delivery is not available for this product category.", 'controlled-cod-restriction' );
    }

    return $errors;
}


}

add_action( 'woocommerce_new_order', function( $order_id ) {

    $order = wc_get_order( $order_id );
    if ( ! $order instanceof WC_Order ) {
        return;
    }

    if ( 'controlled_cod' !== $order->get_payment_method() ) {
        return;
    }

    $settings = get_option( 'ccodr_settings', [] );
    $max_cod_total = isset( $settings['max_cod_total'] ) ? (float) $settings['max_cod_total'] : 0;
    $allowed_cats  = isset( $settings['allowed_categories'] ) ? (array) $settings['allowed_categories'] : [];

    $errors = [];
    $order_total = (float) $order->get_total();
    if ( ! ccodr_order_total_check( $max_cod_total, $order_total ) ) {
        $errors[] = sprintf(
            /* translators: %s: maximum allowed COD order total */
            __( "Order price limit reached. COD is only available for orders under %s.", 'controlled-cod-restriction' ),
            wc_price( $max_cod_total )
        );
    }
    $order_cats = [];
    foreach ( $order->get_items() as $item ) {
        $product_id = $item->get_product_id();
        if ( ! $product_id ) continue;

        $terms = get_the_terms( $product_id, 'product_cat' );
        if ( $terms && ! is_wp_error( $terms ) ) {
            foreach ( $terms as $term ) {
                $order_cats[] = $term->slug;
            }
        }
    }

    $order_cats = array_unique( $order_cats, SORT_STRING );

    if ( ! ccodr_category_check( $allowed_cats, $order_cats ) ) {
        $errors[] = __( 'Cash on Delivery is not available for this product category.', 'controlled-cod-restriction' );
    }
    if ( ! empty( $errors ) ) {
        $order->update_status( 'failed', 'Controlled COD restriction: ' . implode( '; ', $errors ) );


    }

}, 10, 1 );
