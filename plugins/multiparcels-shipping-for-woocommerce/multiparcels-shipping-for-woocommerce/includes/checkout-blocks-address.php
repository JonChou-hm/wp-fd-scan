<?php
/**
 * MultiParcels: Checkout Blocks address visibility and validation.
 * Classic Checkout is handled by the existing plugin code.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function mp_blocks_address_feature_enabled() {
    if ( ! function_exists( 'wc_get_page_id' ) || ! function_exists( 'has_block' ) ) {
        return false;
    }
    $checkout_id = wc_get_page_id( 'checkout' );
    if ( $checkout_id < 1 || ! has_block( 'woocommerce/checkout', $checkout_id ) ) {
        return false;
    }
    return (bool) ( MultiParcels()->options->get_other_setting( 'checkout', 'enabled' ) ||
        MultiParcels()->options->get_other_setting( 'checkout', 'hide_for_local_pickup' ) );
}

function mp_blocks_address_is_active_context() {
    if ( ! mp_blocks_address_feature_enabled() ) {
        return false;
    }
    if ( function_exists( 'is_checkout' ) && is_checkout() ) {
        return true;
    }
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
        return false !== strpos( $uri, '/wc/store/' ) ||
            false !== strpos( $uri, 'wc%2Fstore%2F' );
    }
    return false;
}

function mp_blocks_is_collection_method( $rate_id ) {
    $id = explode( ':', (string) $rate_id, 2 )[0];
    if ( 'local_pickup' === $id ) {
        return (bool) MultiParcels()->options->get_other_setting( 'checkout', 'hide_for_local_pickup' );
    }
    if ( ! MultiParcels()->options->get_other_setting( 'checkout', 'enabled' ) ||
        0 !== strpos( $id, 'multiparcels_' ) ) {
        return false;
    }
    $collection = (bool) preg_match( '/_(pickup_point|terminal|bus_station)$/', $id ) ||
        'multiparcels_post_lv_post' === $id;
    if ( ! $collection ) {
        return false;
    }
    if ( 0 === strpos( $id, 'multiparcels_lp_express_' ) &&
        function_exists( 'multiparcels_is_storage_shipping_method_enabled' ) &&
        multiparcels_is_storage_shipping_method_enabled( $rate_id ) ) {
        return false;
    }
    return true;
}

function mp_blocks_all_chosen_are_collection( $chosen_methods ) {
    if ( ! is_array( $chosen_methods ) || ! $chosen_methods ) {
        return false;
    }
    foreach ( $chosen_methods as $method ) {
        if ( ! mp_blocks_is_collection_method( $method ) ) {
            return false;
        }
    }
    return true;
}

/** Keep a copy of locale requirements before our overrides. */
function mp_blocks_optional_country_locale( $locales ) {
    if ( ! mp_blocks_address_is_active_context() ) {
        return $locales;
    }
    $GLOBALS['mp_blocks_original_locales'] = $locales;
    $codes = array_keys( WC()->countries->get_allowed_countries() + WC()->countries->get_shipping_countries() );
    foreach ( $codes as $country ) {
        foreach ( array( 'address_1', 'address_2', 'city', 'state', 'postcode' ) as $field ) {
            $locales[ $country ][ $field ]['required'] = false;
        }
    }
    return $locales;
}
add_filter( 'woocommerce_get_country_locale', 'mp_blocks_optional_country_locale', 9999 );

function mp_blocks_optional_default_locale( $locale ) {
    if ( mp_blocks_address_is_active_context() ) {
        foreach ( array( 'address_1', 'address_2', 'city', 'state', 'postcode' ) as $field ) {
            $locale[ $field ]['required'] = false;
        }
    }
    return $locale;
}
add_filter( 'woocommerce_get_country_locale_default', 'mp_blocks_optional_default_locale', 9999 );
add_filter( 'woocommerce_get_country_locale_base', 'mp_blocks_optional_default_locale', 9999 );

function mp_blocks_address_required_fields( $country ) {
    $locale = isset( $GLOBALS['mp_blocks_original_locales'][ $country ] )
        ? $GLOBALS['mp_blocks_original_locales'][ $country ] : array();
    // Core defaults; country-specific overrides can disable or require any field.
    $defaults = array( 'address_1' => true, 'city' => true, 'postcode' => true, 'state' => true );
    $required = array();
    foreach ( $defaults as $field => $default ) {
        $config = isset( $locale[ $field ] ) ? $locale[ $field ] : array();
        $is_required = array_key_exists( 'required', $config ) ? (bool) $config['required'] : $default;
        if ( ! empty( $config['hidden'] ) ||
            ( 'state' === $field && ! WC()->countries->get_states( $country ) ) ) {
            $is_required = false;
        }
        if ( $is_required ) {
            $required[] = $field;
        }
    }
    return $required;
}

/** Server-side safety check: courier and address delivery must have an address. */
add_action( 'woocommerce_store_api_checkout_update_order_from_request', function ( $order, $request ) {
    if ( ! mp_blocks_address_feature_enabled() ||
        ! WC()->cart || ! WC()->cart->needs_shipping() || ! WC()->session ) {
        return;
    }
    $chosen = WC()->session->get( 'chosen_shipping_methods', array() );
    if ( mp_blocks_all_chosen_are_collection( $chosen ) ) {
        return;
    }
    // Load locale, ensuring that our original country overrides have been captured.
    WC()->countries->get_country_locale();
    foreach ( array( 'shipping_address', 'billing_address' ) as $address_key ) {
        $address = $request->get_param( $address_key );
        if ( ! is_array( $address ) ) {
            $address = array();
        }
        $country = isset( $address['country'] ) ? (string) $address['country'] : '';
        foreach ( mp_blocks_address_required_fields( $country ) as $field ) {
            if ( ! isset( $address[ $field ] ) || '' === trim( (string) $address[ $field ] ) ) {
                throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(                    'multiparcels_missing_address',                    esc_html__( 'Please enter your full address for courier delivery.', 'multiparcels-shipping-for-woocommerce' ),
                    400
                );
            }
        }
    }
}, 10, 2 );

add_action( 'wp_enqueue_scripts', function () {
    if ( ! mp_blocks_address_feature_enabled() || ! is_checkout() ) {
        return;
    }
    WC()->countries->get_country_locale();
    $rules = array();
    foreach ( array_keys( WC()->countries->get_allowed_countries() + WC()->countries->get_shipping_countries() ) as $country ) {
        $rules[ $country ] = mp_blocks_address_required_fields( $country );
    }
    // Enqueue the visibility rules with the feature. Do not rely on theme CSS.
    wp_enqueue_style(
        'mp-blocks-address-visibility',
        plugins_url( '../public/css/checkout-blocks-address.css', __FILE__ ),
        array( 'wp-mp-shipping-css' ),
        MultiParcels()->version
    );
    wp_enqueue_script(
        'mp-blocks-address-validation',
        plugins_url( '../public/js/checkout-blocks-address.js', __FILE__ ),
        array( 'wp-data', 'wc-blocks-checkout', 'wc-blocks-data-store', 'wp-mp-shipping-js' ),
        MultiParcels()->version,
        true
    );
    wp_localize_script( 'mp-blocks-address-validation', 'mpBlocksAddress', array(
        'hidePickups' => (bool) MultiParcels()->options->get_other_setting( 'checkout', 'enabled' ),
        'hideLocalPickup' => (bool) MultiParcels()->options->get_other_setting( 'checkout', 'hide_for_local_pickup' ),
        'requiredByCountry' => $rules,
        'errorMessage' => __( 'Please enter your full address for courier delivery.', 'multiparcels-shipping-for-woocommerce' ),
    ) );
}, 20 );
