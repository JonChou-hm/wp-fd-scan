<?php
namespace ChileShippingPro;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Commercial_Policy {
    const METHOD = 'chileshippingfw_commune_shipping';
    const ORIGIN = 'chileshippingpro_shipping_policy_origin';
    const GLOBAL_POLICY = 'chileshippingpro_shipping_policy_global';
    const INSTANCE_PREFIX = 'chileshippingpro_shipping_policy_instance_';

    public static function initialize( $first_activation = false ) {
        if ( false !== get_option( self::ORIGIN, false ) ) {
            return;
        }

        // Read the footprint before the existing installer initializes the PRO options.
        $legacy = 'cs' . 'p_';
        $settings = (array) get_option( 'chileshippingfw_settings', array() );
        $features = false !== get_option( 'chileshippingfw_shipping_rules', false )
            && false !== get_option( 'chileshippingfw_smart_zones', false );
        $settings_signature = isset( $settings['autocomplete_mode'], $settings['courier_compat_mode'], $settings['default_delivery_eta'] );
        $license_record = false !== get_option( License::OPTION_NAME, false )
            || false !== get_option( License::LEGACY_OPTION_NAME, false );
        $legacy_record = false !== get_option( $legacy . 'shipping_rules', false )
            || false !== get_option( $legacy . 'smart_zones', false )
            || false !== get_option( $legacy . 'license_data', false );

        $single_feature = false !== get_option( 'chileshippingfw_shipping_rules', false )
            || false !== get_option( 'chileshippingfw_smart_zones', false )
            || false !== get_option( 'chileshippingfw_carrier_eta', false )
            || false !== get_option( 'chileshippingfw_carrier_availability', false );
        if ( $legacy_record || ( $features && ( $settings_signature || $license_record ) ) ) {
            $origin = 'historic';
        } elseif ( ! $first_activation || $single_feature || $settings_signature || $license_record || self::has_legacy_instance() ) {
            $origin = 'ambiguous';
        } else {
            $origin = 'new';
        }
        self::write( self::ORIGIN, null, $origin );
    }

    private static function has_legacy_instance() {
        global $wpdb;
        $prefix = $wpdb->esc_like( 'woocommerce_' . self::METHOD . '_' );
        $suffix = $wpdb->esc_like( '_settings' );
        $field = $wpdb->esc_like( '"fallback_cost";' );
        $found = $wpdb->get_var( $wpdb->prepare(
            "SELECT 1 FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s LIMIT 1",
            $prefix . '%' . $suffix, '%' . $field . '%'
        ) );
        // A database error prevents treating an installation as safely new.
        return (bool) $found || ! empty( $wpdb->last_error );
    }

    public static function origin() {
        return get_option( self::ORIGIN, 'ambiguous' );
    }

    public static function global_mode() {
        $choice = get_option( self::GLOBAL_POLICY, '' );
        if ( in_array( $choice, array( 'eligible', 'unified' ), true ) ) {
            return $choice;
        }
        return 'new' === self::origin() ? 'eligible' : 'legacy';
    }

    public static function instance_key( $instance ) {
        return self::INSTANCE_PREFIX . (int) $instance;
    }

    public static function fallback_policy( $instance ) {
        $choice = get_option( self::instance_key( $instance ), '' );
        if ( 'disabled' === $choice ) {
            return array( 'mode' => 'disabled', 'amount' => '' );
        }
        if ( is_string( $choice ) && 0 === strpos( $choice, 'enabled:' ) ) {
            $amount = substr( $choice, 8 );
            if ( self::valid_amount( $amount ) ) {
                return array( 'mode' => 'enabled', 'amount' => $amount );
            }
        }
        if ( 'new' === self::origin() ) {
            return array( 'mode' => 'disabled', 'amount' => '' );
        }
        $settings = (array) get_option( 'woocommerce_' . self::METHOD . '_' . (int) $instance . '_settings', array() );
        $previous = $settings['fallback_cost'] ?? '';
        return array( 'mode' => 'legacy', 'amount' => '' === $previous ? '4990' : $previous );
    }

    public static function valid_amount( $amount ) {
        return is_string( $amount ) && 1 === preg_match( '/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/D', $amount );
    }

    public static function register_instance( $instance_id, $method_id ) {
        if ( self::METHOD === $method_id ) {
            self::write( self::instance_key( $instance_id ), null, 'disabled' );
        }
    }

    public static function cache_context( $instance_ids ) {
        $pro = array( self::origin(), self::global_mode() );
        foreach ( $instance_ids as $id ) {
            $pro[] = self::fallback_policy( $id );
        }
        return $pro;
    }

    public static function deduplicate_unified( $rates ) {
        $found = false;
        foreach ( $rates as $id => $rate ) {
            if ( self::METHOD !== $rate->get_method_id() || empty( $rate->get_meta_data()['_chileshippingfw_unified_eligible'] ) ) {
                continue;
            }
            if ( $found ) {
                unset( $rates[ $id ] );
            }
            $found = true;
        }
        return $rates;
    }

    public static function snapshot( $name ) {
        global $wpdb;
        $value = $wpdb->get_var( $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $name
        ) );
        return $wpdb->last_error ? new \WP_Error( 'persistence', __( 'No se pudo consultar la política guardada.', 'chile-shipping-for-woocommerce' ), 500 ) : $value;
    }

    public static function write( $name, $previous, $next ) {
        global $wpdb;
        if ( is_wp_error( $previous ) ) {
            return $previous;
        }
        if ( $previous === $next ) {
            return true;
        }
        // Compare the stored bytes, rather than a possibly cached WordPress option.
        if ( null === $previous ) {
            $affected = $wpdb->query( $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                $name, $next
            ) );
        } else {
            $affected = $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND HEX(option_value) = HEX(%s)",
                $next, $name, $previous
            ) );
        }
        if ( false === $affected ) {
            return new \WP_Error( 'persistence', __( 'No se pudo guardar la política.', 'chile-shipping-for-woocommerce' ), 500 );
        }
        wp_cache_delete( $name, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        if ( self::snapshot( $name ) !== $next ) {
            return new \WP_Error( 'conflict', __( 'La política cambió en otra sesión. Revisa el valor actual antes de confirmar.', 'chile-shipping-for-woocommerce' ), 409 );
        }
        return true;
    }
}

