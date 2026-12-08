<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * A time-limited authorization for a recorded price, after the shipping
 * method has already resolved an eligible commercial offer.
 */
final class Tariff_Transition {
    const OPTION = 'chileshippingfw_tax_transition_v1';
    const METHOD = 'chileshippingfw_commune_shipping';

    public static function records() {
        $records = get_option( self::OPTION, array() );
        return is_array( $records ) ? $records : array();
    }

    public static function state() {
        if ( null !== Tariff_Tax::mode() ) {
            return 'confirmed';
        }
        $records = self::records();
        foreach ( $records as $record ) {
            if ( self::valid_record( $record ) ) {
                return 'authorized';
            }
        }
        return $records ? 'deferred' : 'pending';
    }

    public static function cache_context() {
        $records = self::records();
        $applicable = array_filter( $records, array( __CLASS__, 'valid_record' ) );
        return hash( 'sha256', serialize( $applicable ) );
    }

    private static function money( $amount ) {
        return wc_format_decimal( $amount, wc_get_price_decimals() );
    }

    private static function revision( $instance ) {
        $names = array(
            'chileshippingfw_settings', 'chileshippingfw_commune_rates', 'chileshippingfw_courier_rates',
            'chileshippingfw_custom_carriers', 'chileshippingfw_shipping_rules', 'chileshippingfw_smart_zones',
            'chileshippingfw_carrier_availability', 'chileshippingfw_carrier_eta', 'chileshippingfw_carrier_free_shipping',
            'chileshippingpro_shipping_policy_global', 'chileshippingpro_shipping_policy_origin',
            'chileshippingpro_shipping_policy_instance_' . $instance, 'woocommerce_' . self::METHOD . '_' . $instance . '_settings',
            'woocommerce_tax_based_on', 'woocommerce_calc_taxes', 'woocommerce_shipping_tax_class',
            'woocommerce_tax_round_at_subtotal', 'woocommerce_price_num_decimals', 'woocommerce_weight_unit',
        );
        return hash( 'sha256', serialize( array_map( 'get_option', $names ) ) );
    }

    private static function fingerprint( $destination, $items ) {
        sort( $items );
        return hash( 'sha256', serialize( array(
            strtoupper( $destination['country'] ?? '' ),
            strtoupper( $destination['state'] ?? '' ),
            Data::normalize_commune_name( $destination['city'] ?? '' ),
            wc_normalize_postcode( $destination['postcode'] ?? '' ),
            $items,
        ) ) );
    }

    private static function item( $product, $variation, $quantity, $subtotal, $total ) {
        return array( (int) $product, (int) $variation, (float) $quantity, self::money( $subtotal ), self::money( $total ) );
    }

    private static function proof( $order ) {
        if ( ! $order instanceof \WC_Order || ! $order->is_paid() || ! $order->get_date_paid() || $order->get_refunds()
            || $order->get_currency() !== get_woocommerce_currency() || $order->get_coupon_codes() ) {
            return null;
        }
        $shipping = array_values( $order->get_items( 'shipping' ) );
        if ( 1 !== count( $shipping ) || self::METHOD !== $shipping[0]->get_method_id()
            || ! $shipping[0]->get_instance_id() || ! $order->get_shipping_country()
            || ! $order->get_shipping_state() || ! $order->get_shipping_city() ) {
            return null;
        }

        $items = array();
        foreach ( $order->get_items() as $line ) {
            $product = $line->get_product();
            if ( ! $product || ! $product->needs_shipping() ) {
                return null;
            }
            $items[] = self::item( $line->get_product_id(), $line->get_variation_id(), $line->get_quantity(),
                $line->get_subtotal(), $line->get_total() );
        }
        $total = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
        if ( ! $items || $total <= 0 || '' === $shipping[0]->get_method_title() ) {
            return null;
        }
        $taxes = array_filter( $shipping[0]->get_taxes()['total'] ?? array(), static function ( $tax ) {
            return 0.0 !== (float) $tax;
        } );
        $tax_ids = array_map( 'intval', array_keys( $taxes ) );
        sort( $tax_ids );
        return array(
            'order' => $order->get_id(),
            'instance' => (int) $shipping[0]->get_instance_id(),
            'title' => $shipping[0]->get_method_title(),
            'amount' => self::money( $total ),
            'currency' => $order->get_currency(),
            'scope' => self::fingerprint( $order->get_address( 'shipping' ), $items ),
            'tax_ids' => $tax_ids,
        );
    }

    public static function proposal( $order_id, $edition, $entered, $expiry ) {
        if ( null !== Tariff_Tax::mode() || ! in_array( $edition, array( 'free', 'pro' ), true )
            || 'shipping' !== get_option( 'woocommerce_tax_based_on', 'shipping' )
            || 'inherit' === get_option( 'woocommerce_shipping_tax_class', 'inherit' )
            || ! preg_match( '/\A[0-9]{1,12}(\.[0-9]{1,6})?\z/D', $entered ) || (float) $entered <= 0 ) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $expiry, wp_timezone() );
        if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $expiry || $date->getTimestamp() <= time() ) {
            return null;
        }
        $order = wc_get_order( $order_id );
        $proof = self::proof( $order );
        if ( ! $proof ) {
            return null;
        }
        $destination = $order->get_address( 'shipping' );
        $instance = get_option( 'woocommerce_' . self::METHOD . '_' . $proof['instance'] . '_settings', array() );
        $tax_status = $instance['tax_status'] ?? 'taxable';
        $net = Tariff_Tax::preview( $entered, Tariff_Tax::NET, $tax_status, $destination );
        $gross = Tariff_Tax::preview( $entered, Tariff_Tax::FINAL_PRICE, $tax_status, $destination );
        if ( ! in_array( $proof['amount'], array( self::money( $net['total'] ), self::money( $gross['total'] ) ), true ) ) {
            return null;
        }
        return array_merge( $proof, array(
            'revision' => self::revision( $proof['instance'] ),
            'edition' => $edition,
            'entered' => wc_format_decimal( $entered ),
            'expires' => $date->getTimestamp(),
            'expected_net' => self::money( $net['total'] ),
            'expected_final' => self::money( $gross['total'] ),
        ) );
    }

    public static function token( $proposal ) {
        return hash( 'sha256', serialize( $proposal ) );
    }

    private static function valid_record( $record ) {
        if ( ( $record['expires'] ?? 0 ) <= time() || self::revision( $record['instance'] ) !== $record['revision'] ) {
            return false;
        }
        $proof = self::proof( wc_get_order( $record['order'] ) );
        return $proof && array_intersect_key( $record, $proof ) === $proof;
    }

    /**
     * Compare the option bytes so simultaneous approvals cannot overwrite one another.
     * Existing registrations are idempotent for the same evidence and expiration.
     */
    public static function authorize( $proposal, $actor ) {
        global $wpdb;
        if ( null !== Tariff_Tax::mode() || ! $actor
            || $proposal['revision'] !== self::revision( $proposal['instance'] ) ) {
            return false;
        }
        $key = self::token( $proposal );
        $current = $wpdb->get_var( $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION
        ) );
        if ( $wpdb->last_error ) {
            return false;
        }
        $records = null === $current ? array() : maybe_unserialize( $current );
        if ( ! is_array( $records ) ) {
            return false;
        }
        if ( isset( $records[ $key ] ) ) {
            return true;
        }
        $records[ $key ] = $proposal + array( 'actor' => (int) $actor );
        $next = maybe_serialize( $records );
        if ( null === $current ) {
            $changed = $wpdb->query( $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
                self::OPTION, $next
            ) );
        } else {
            $changed = $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND HEX(option_value)=HEX(%s)",
                $next, self::OPTION, $current
            ) );
        }
        wp_cache_delete( self::OPTION, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        return 1 === $changed || isset( self::records()[ $key ] );
    }

    public static function target( $args, $method, $edition, $package, $rates ) {
        $records = self::records();
        $cart = \WC()->cart;
        $customer = \WC()->customer;
        if ( ! $records || ! $cart || ! $customer || $customer->get_is_vat_exempt() || $cart->has_discount()
            || $args['id'] !== $method->get_rate_id() || ! isset( $package['contents'], $package['destination'] )
            || count( $cart->get_cart() ) !== count( $package['contents'] ) ) {
            return null;
        }
        $items = array();
        foreach ( $package['contents'] as $line ) {
            $items[] = self::item( $line['product_id'], $line['variation_id'], $line['quantity'],
                $line['line_subtotal'], $line['line_total'] );
        }
        $scope = self::fingerprint( $package['destination'], $items );
        $revision = self::revision( $method->get_instance_id() );
        $amount = (float) $args['cost'];
        $net = Tariff_Tax::summary( Tariff_Tax::split( $amount, Tariff_Tax::NET, $rates ) )['total'];
        $taxes = Tariff_Tax::split( $amount, Tariff_Tax::FINAL_PRICE, $rates )['taxes'];
        $tax_ids = array_map( 'intval', array_keys( array_filter( $taxes ) ) );
        sort( $tax_ids );
        $targets = array();
        foreach ( $records as $record ) {
            if ( ( $record['expires'] ?? 0 ) <= time() || $record['revision'] !== $revision
                || $record['instance'] !== (int) $method->get_instance_id() || $record['edition'] !== $edition
                || $record['currency'] !== get_woocommerce_currency() || $record['scope'] !== $scope
                || $record['title'] !== $args['label'] || $record['tax_ids'] !== $tax_ids
                || (float) $record['entered'] !== $amount
                || ! in_array( $record['amount'], array( self::money( $amount ), self::money( $net ) ), true ) ) {
                continue;
            }
            if ( self::valid_record( $record ) ) {
                $targets[ $record['amount'] ] = (float) $record['amount'];
            }
        }
        return 1 === count( $targets ) ? reset( $targets ) : null;
    }
}
