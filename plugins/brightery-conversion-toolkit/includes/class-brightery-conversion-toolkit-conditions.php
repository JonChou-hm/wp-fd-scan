<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Conditions {
    public static function is_wc_active() {
        return class_exists( 'WooCommerce' );
    }

    public static function is_wc_page() {
        if ( ! self::is_wc_active() ) {
            return false;
        }

        if ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) {
            return true;
        }

        if ( function_exists( 'is_cart' ) && is_cart() ) {
            return true;
        }

        if ( function_exists( 'is_checkout' ) && is_checkout() ) {
            return true;
        }

        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            return true;
        }

        return false;
    }

    public static function is_product_page() {
        if ( ! self::is_wc_active() ) {
            return false;
        }

        if ( function_exists( 'is_product' ) ) {
            return is_product();
        }

        return false;
    }
}
