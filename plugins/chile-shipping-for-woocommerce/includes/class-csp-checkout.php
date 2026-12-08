<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Checkout {
    public static function init() {
        add_filter( 'woocommerce_states', array( __CLASS__, 'add_chile_regions_to_states' ) );
        add_filter( 'woocommerce_default_address_fields', array( __CLASS__, 'tweak_default_address_fields' ) );
        add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'adjust_country_locale' ) );
        add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'adjust_checkout_fields' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_checkout_assets' ) );
        add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_region_commune' ), 10, 2 );
        add_filter( 'rest_pre_dispatch', array( __CLASS__, 'validate_store_api_checkout_request' ), 10, 3 );
        add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_order_meta' ), 20, 2 );
        add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'render_admin_order_meta' ) );
    }

    public static function add_chile_regions_to_states( $states ) {
        $states['CL'] = array();
        foreach ( Data::regions() as $region_code => $region_data ) {
            $states['CL'][ $region_code ] = $region_data['name'];
        }
        return $states;
    }

    public static function adjust_country_locale( $locale ) {
        if ( ! isset( $locale['CL'] ) || ! is_array( $locale['CL'] ) ) {
            $locale['CL'] = array();
        }

        $locale['CL']['state'] = wp_parse_args(
            $locale['CL']['state'] ?? array(),
            array(
                'label'       => __( 'Región', 'chile-shipping-for-woocommerce' ),
                'placeholder' => __( 'Selecciona una región', 'chile-shipping-for-woocommerce' ),
                'priority'    => 70,
                'required'    => true,
            )
        );

        $locale['CL']['city'] = wp_parse_args(
            $locale['CL']['city'] ?? array(),
            array(
                'label'       => __( 'Comuna', 'chile-shipping-for-woocommerce' ),
                'placeholder' => __( 'Selecciona una comuna', 'chile-shipping-for-woocommerce' ),
                'priority'    => 71,
                'required'    => true,
            )
        );

        return $locale;
    }

    public static function tweak_default_address_fields( $fields ) {
        $fields['state']['label']       = __( 'Región', 'chile-shipping-for-woocommerce' );
        $fields['state']['placeholder'] = __( 'Selecciona una región', 'chile-shipping-for-woocommerce' );
        $fields['city']['label']        = __( 'Comuna', 'chile-shipping-for-woocommerce' );
        $fields['city']['placeholder']  = __( 'Selecciona una comuna', 'chile-shipping-for-woocommerce' );
        return $fields;
    }

    public static function adjust_checkout_fields( $fields ) {
        $settings = wp_parse_args(
            get_option( 'chileshippingfw_settings', array() ),
            array( 'enabled' => 'yes' )
        );

        if ( 'yes' !== $settings['enabled'] ) {
            return $fields;
        }

        foreach ( array( 'billing', 'shipping' ) as $group ) {
            if ( empty( $fields[ $group ] ) ) {
                continue;
            }

            if ( isset( $fields[ $group ][ $group . '_state' ] ) ) {
                $fields[ $group ][ $group . '_state' ]['type']        = 'state';
                $fields[ $group ][ $group . '_state' ]['country']     = 'CL';
                $fields[ $group ][ $group . '_state' ]['required']    = true;
                $fields[ $group ][ $group . '_state' ]['label']       = __( 'Región', 'chile-shipping-for-woocommerce' );
                $fields[ $group ][ $group . '_state' ]['placeholder'] = __( 'Selecciona una región', 'chile-shipping-for-woocommerce' );
                $fields[ $group ][ $group . '_state' ]['class']       = array( 'form-row-wide', 'address-field', 'update_totals_on_change', 'chileshippingfw-region-field' );
                $fields[ $group ][ $group . '_state' ]['priority']    = 'billing' === $group ? 120 : 70;
            }

            if ( isset( $fields[ $group ][ $group . '_city' ] ) ) {
                $fields[ $group ][ $group . '_city' ]['type']        = 'select';
                $fields[ $group ][ $group . '_city' ]['required']    = true;
                $fields[ $group ][ $group . '_city' ]['label']       = __( 'Comuna', 'chile-shipping-for-woocommerce' );
                $fields[ $group ][ $group . '_city' ]['placeholder'] = __( 'Selecciona una comuna', 'chile-shipping-for-woocommerce' );
                $fields[ $group ][ $group . '_city' ]['options']     = Data::commune_choices();
                $fields[ $group ][ $group . '_city' ]['class']       = array( 'form-row-wide', 'address-field', 'update_totals_on_change', 'chileshippingfw-commune-field' );
                $fields[ $group ][ $group . '_city' ]['input_class'] = array( 'chileshippingfw-commune-select' );
                $fields[ $group ][ $group . '_city' ]['priority']    = 'billing' === $group ? 121 : 71;
            }
        }

        return $fields;
    }


    public static function enqueue_checkout_assets() {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
            return;
        }

        $settings = wp_parse_args(
            get_option( 'chileshippingfw_settings', array() ),
            array( 'enabled' => 'yes' )
        );

        if ( 'yes' !== $settings['enabled'] ) {
            return;
        }

        $checkout_css_path    = CHILESHIPPINGFW_PATH . 'assets/css/checkout.css';
        $checkout_css_version = file_exists( $checkout_css_path ) ? CHILESHIPPINGFW_VERSION . '.' . filemtime( $checkout_css_path ) : CHILESHIPPINGFW_VERSION;

        wp_enqueue_style(
            'chileshippingfw-checkout',
            CHILESHIPPINGFW_URL . 'assets/css/checkout.css',
            array(),
            $checkout_css_version
        );

        $checkout_js_path    = CHILESHIPPINGFW_PATH . 'assets/js/checkout.js';
        $checkout_js_version = CHILESHIPPINGFW_VERSION . '.' . filemtime( $checkout_js_path );

        wp_enqueue_script(
            'chileshippingfw-checkout',
            CHILESHIPPINGFW_URL . 'assets/js/checkout.js',
            array( 'jquery' ),
            $checkout_js_version,
            true
        );

        wp_localize_script(
            'chileshippingfw-checkout',
            'chileShippingFWCheckout',
            array(
                'communesByRegion' => Data::commune_choices_by_region(),
                'placeholder'      => __( 'Selecciona una comuna', 'chile-shipping-for-woocommerce' ),
                'selectRegionText' => __( 'Primero selecciona una región', 'chile-shipping-for-woocommerce' ),
                'updatingAddressText' => __( 'Actualizando la dirección y las opciones de entrega…', 'chile-shipping-for-woocommerce' ),
                'updateErrorText' => __( 'No se pudo confirmar la dirección. Reintenta antes de realizar el pedido.', 'chile-shipping-for-woocommerce' ),
                'retryAddressText' => __( 'Reintentar', 'chile-shipping-for-woocommerce' ),
            )
        );
    }

    public static function validate_region_commune( $data, $errors ) {
        if ( ! is_array( $data ) || ! is_object( $errors ) || ! is_callable( array( $errors, 'add' ) ) ) {
            return;
        }

        self::validate_address_pair( 'billing', $data, $errors );

        $ship_to_different_address = ! empty( $data['ship_to_different_address'] );
        if ( $ship_to_different_address ) {
            self::validate_address_pair( 'shipping', $data, $errors );
        }
    }

    private static function validate_address_pair( $group, $data, $errors ) {
        $country = isset( $data[ $group . '_country' ] ) ? sanitize_text_field( (string) $data[ $group . '_country' ] ) : '';
        if ( '' !== $country && 'CL' !== $country ) {
            return;
        }

        $region  = isset( $data[ $group . '_state' ] ) ? sanitize_text_field( (string) $data[ $group . '_state' ] ) : '';
        $commune = isset( $data[ $group . '_city' ] ) ? sanitize_text_field( (string) $data[ $group . '_city' ] ) : '';

        if ( '' === $region || '' === $commune ) {
            return;
        }

        if ( ! Data::commune_belongs_to_region( $commune, $region ) ) {
            $message = 'billing' === $group
                ? __( 'La comuna de facturación no corresponde a la región seleccionada.', 'chile-shipping-for-woocommerce' )
                : __( 'La comuna de envío no corresponde a la región seleccionada.', 'chile-shipping-for-woocommerce' );

            $errors->add( 'chileshippingfw_' . $group . '_commune_region_mismatch', $message );
        }
    }



    /**
     * Validate region/commune combinations submitted by the WooCommerce Checkout Block.
     *
     * Classic checkout validation runs through woocommerce_after_checkout_validation, but
     * the block checkout posts to the Store API and does not use the classic fields stack.
     * This keeps the server-side rule active for both checkout experiences.
     *
     * @param mixed            $result  Existing REST pre-dispatch result.
     * @param \WP_REST_Server  $server  REST server instance.
     * @param \WP_REST_Request $request Current request.
     * @return mixed
     */
    public static function validate_store_api_checkout_request( $result, $server, $request ) {
        if ( null !== $result || ! $request instanceof \WP_REST_Request ) {
            return $result;
        }

        $method = strtoupper( (string) $request->get_method() );
        if ( 'POST' !== $method ) {
            return $result;
        }

        $route = (string) $request->get_route();
        if ( false === strpos( $route, '/wc/store/' ) || false === strpos( $route, '/checkout' ) ) {
            return $result;
        }

        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_params();
        }
        if ( ! is_array( $params ) ) {
            return $result;
        }

        $billing_error = self::validate_store_api_address_pair(
            isset( $params['billing_address'] ) && is_array( $params['billing_address'] ) ? $params['billing_address'] : array(),
            'billing'
        );

        if ( is_wp_error( $billing_error ) ) {
            return $billing_error;
        }

        $shipping_error = self::validate_store_api_address_pair(
            isset( $params['shipping_address'] ) && is_array( $params['shipping_address'] ) ? $params['shipping_address'] : array(),
            'shipping'
        );

        if ( is_wp_error( $shipping_error ) ) {
            return $shipping_error;
        }

        return $result;
    }

    private static function validate_store_api_address_pair( $address, $group ) {
        if ( empty( $address ) || ! is_array( $address ) ) {
            return null;
        }

        $country = isset( $address['country'] ) ? sanitize_text_field( (string) $address['country'] ) : '';
        if ( '' !== $country && 'CL' !== $country ) {
            return null;
        }

        $region  = isset( $address['state'] ) ? sanitize_text_field( (string) $address['state'] ) : '';
        $commune = isset( $address['city'] ) ? sanitize_text_field( (string) $address['city'] ) : '';

        if ( '' === $region || '' === $commune ) {
            return null;
        }

        if ( Data::commune_belongs_to_region( $commune, $region ) ) {
            return null;
        }

        $message = 'billing' === $group
            ? __( 'La comuna de facturación no corresponde a la región seleccionada.', 'chile-shipping-for-woocommerce' )
            : __( 'La comuna de envío no corresponde a la región seleccionada.', 'chile-shipping-for-woocommerce' );

        return new \WP_Error(
            'chileshippingfw_' . $group . '_commune_region_mismatch',
            $message,
            array( 'status' => 400 )
        );
    }

    public static function save_order_meta( $order, $data ) {
        $map = array(
            '_billing_region_cl'  => isset( $data['billing_state'] ) ? sanitize_text_field( (string) $data['billing_state'] ) : '',
            '_billing_commune'    => isset( $data['billing_city'] ) ? sanitize_text_field( (string) $data['billing_city'] ) : '',
            '_shipping_region_cl' => isset( $data['shipping_state'] ) ? sanitize_text_field( (string) $data['shipping_state'] ) : '',
            '_shipping_commune'   => isset( $data['shipping_city'] ) ? sanitize_text_field( (string) $data['shipping_city'] ) : '',
        );

        foreach ( $map as $meta_key => $value ) {
            if ( '' !== $value ) {
                $order->update_meta_data( $meta_key, $value );
            }
        }
    }

    public static function render_admin_order_meta( $order ) {
        $settings = wp_parse_args( get_option( 'chileshippingfw_settings', array() ), array( 'debug_mode' => 'no' ) );
        if ( 'yes' !== $settings['debug_mode'] ) {
            return;
        }

        $pairs = array(
            __( 'Región facturación', 'chile-shipping-for-woocommerce' ) => self::region_label( $order->get_meta( '_billing_region_cl' ) ?: $order->get_billing_state() ),
            __( 'Comuna facturación', 'chile-shipping-for-woocommerce' ) => $order->get_meta( '_billing_commune' ) ?: $order->get_billing_city(),
            __( 'Región envío', 'chile-shipping-for-woocommerce' )       => self::region_label( $order->get_meta( '_shipping_region_cl' ) ?: $order->get_shipping_state() ),
            __( 'Comuna envío', 'chile-shipping-for-woocommerce' )       => $order->get_meta( '_shipping_commune' ) ?: $order->get_shipping_city(),
        );

        echo '<div class="address chileshippingfw-admin-address-debug"><p><strong>' . esc_html__( 'Chile Shipping · Diagnóstico', 'chile-shipping-for-woocommerce' ) . '</strong></p>';
        foreach ( $pairs as $label => $value ) {
            if ( '' === (string) $value ) {
                continue;
            }
            echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</p>';
        }
        echo '</div>';
    }

    private static function region_label( $value ) {
        $value = (string) $value;
        if ( '' === $value ) {
            return '';
        }

        $regions = Data::regions();
        return isset( $regions[ $value ]['name'] ) ? $regions[ $value ]['name'] : $value;
    }
}
