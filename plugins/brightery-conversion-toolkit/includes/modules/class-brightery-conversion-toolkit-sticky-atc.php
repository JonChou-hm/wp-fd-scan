<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Sticky_ATC {
    public static function get_product_data() {
        if ( ! Brightery_Conversion_Toolkit_Conditions::is_product_page() ) {
            return array();
        }

        if ( ! Brightery_Conversion_Toolkit_Conditions::is_wc_active() ) {
            return array();
        }

        $product_id = get_the_ID();
        if ( ! $product_id ) {
            $product_id = get_queried_object_id();
        }

        $product = $product_id ? wc_get_product( $product_id ) : false;
        if ( ! $product ) {
            return array();
        }

        // to prevent "Invalid Product ID" errors during Add to Cart.
        if ( $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) || $product->is_type( 'external' ) ) {
            return array();
        }

        return array(
            'id'         => $product->get_id(),
            'title'      => sanitize_text_field( $product->get_name() ),
            'price_html' => wp_kses_post( $product->get_price_html() ),
            'url'        => esc_url_raw( get_permalink( $product->get_id() ) ),
        );
    }
}
