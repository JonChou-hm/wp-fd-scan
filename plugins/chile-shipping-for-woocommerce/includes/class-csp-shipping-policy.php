<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Shipping_Policy {
    const METHOD = 'chileshippingfw_commune_shipping';

    public static function enabled( $settings = null ) {
        if ( null === $settings ) {
            $settings = get_option( 'chileshippingfw_settings', array() );
        }
        return 'yes' === ( $settings['enabled'] ?? 'yes' );
    }

    public static function stamp_packages( $packages ) {
        $zones = array();
        $fingerprint = null;
        $pro = null;
        $store = \WC_Data_Store::load( 'shipping-zone' );
        foreach ( $packages as $key => $package ) {
            $zone = \WC_Shipping_Zones::get_zone_matching_package( $package );
            $id = $zone->get_id();
            if ( ! isset( $zones[ $id ] ) ) {
                $instances = array();
                foreach ( $store->get_methods( $id, false ) as $row ) {
                    if ( self::METHOD !== $row->method_id ) {
                        continue;
                    }
                    $instance = (int) $row->instance_id;
                    $instances[] = array( $instance, (int) $row->is_enabled,
                        get_option( 'woocommerce_' . self::METHOD . '_' . $instance . '_settings', array() ) );
                }
                $zones[ $id ] = $instances;
            }
            if ( ! $zones[ $id ] ) {
                continue;
            }
            if ( null === $fingerprint ) {
                $classes = \WC_Shipping::instance()->get_shipping_method_class_names();
                $engine = $classes[ self::METHOD ] ?? '';
                $engine = is_object( $engine ) ? get_class( $engine ) : $engine;
                $pro = in_array( ltrim( (string) $engine, '\\' ), array(
                    'ChileShippingPro\Shipping_Method', 'ChileShippingPro\Compatible_Shipping_Method',
                ), true );
                $fingerprint = self::commercial_fingerprint( $engine, $pro );
                $fingerprint = array( $fingerprint, Tariff_Tax::cache_context( Tariff_Tax::mode(), $engine ) );
            }
            $context = array( $id, $zones[ $id ], $fingerprint );
            if ( $pro ) {
                $context[] = \WC()->cart ? \WC()->cart->get_displayed_subtotal() : 0;
                $context[] = self::weights( $package );
                $context[] = apply_filters( 'chileshippingfw_shipping_policy_cache_context', array_column( $zones[ $id ], 0 ) );
            }
            // Woo includes package attributes in the shipping_for_package session hash.
            $packages[ $key ]['chileshippingfw_shipping_context'] = hash( 'sha256', serialize( $context ) );
        }
        return $packages;
    }

    private static function commercial_fingerprint( $engine, $pro ) {
        $settings = (array) get_option( 'chileshippingfw_settings', array() );
        $keys = array( 'commune_rates', 'courier_rates', 'custom_carriers', 'carrier_free_shipping' );
        $data = array( '1g.2', Tariff_Tax::CONTRACT, $engine, self::enabled( $settings ), array_intersect_key( $settings, array_fill_keys(
            array( 'free_shipping_min', 'tariff_price_mode', 'tariff_price_input_mode',
                'free_shipping_checkout_notice', 'free_shipping_checkout_message' ), true
        ) ) );
        if ( $pro ) {
            $keys = array_merge( $keys, array( 'shipping_rules', 'smart_zones', 'carrier_availability', 'carrier_eta' ) );
            $data[] = get_option( 'woocommerce_weight_unit', 'kg' );
            $features = array();
            foreach ( array( 'advanced_rules', 'smart_zones', 'courier_availability', 'delivery_eta' ) as $feature ) {
                $features[ $feature ] = \ChileShippingPro\Features::enabled( $feature );
            }
            $data[] = $features;
        }
        if ( self::enabled( $settings ) ) {
            foreach ( $keys as $key ) {
                $data[] = get_option( 'chileshippingfw_' . $key, array() );
            }
        }
        return hash( 'sha256', serialize( $data ) );
    }

    private static function weights( $package ) {
        $weights = array();
        foreach ( $package['contents'] ?? array() as $item ) {
            if ( isset( $item['data'] ) && $item['data'] instanceof \WC_Product ) {
                $weights[] = $item['data']->get_weight();
            }
        }
        return $weights;
    }
}
