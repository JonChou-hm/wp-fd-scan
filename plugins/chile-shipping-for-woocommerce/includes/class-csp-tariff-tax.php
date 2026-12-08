<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Tariff_Tax {
    const CONTRACT = 'shipping-tax-v1';
    const OPTION = 'chileshippingfw_confirmed_tariff_input';
    const ORIGIN_OPTION = 'chileshippingfw_tariff_migration_origin';
    const NET = 'net';
    const FINAL_PRICE = 'gross';

    public static function mode() {
        $value = get_option( self::OPTION, null );
        return in_array( $value, array( self::NET, self::FINAL_PRICE ), true ) ? $value : null;
    }

    public static function label( $mode ) {
        if ( self::NET === $mode ) {
            return __( 'Precio neto antes de impuestos', 'chile-shipping-for-woocommerce' );
        }
        if ( self::FINAL_PRICE === $mode ) {
            return __( 'Precio final con impuestos incluidos', 'chile-shipping-for-woocommerce' );
        }
        return __( 'Interpretación histórica pendiente de confirmar', 'chile-shipping-for-woocommerce' );
    }

    /**
     * Keep the input mode local to this rate. WooCommerce still supplies the
     * matching shipping rates and applies its own tax amounts, precision and hooks.
     */
    public static function split( $amount, $mode, $rates ) {
        $amount = (float) $amount;
        $taxes  = array();
        $cost   = $amount;
        if ( $amount > 0 && $rates ) {
            $taxes = self::FINAL_PRICE === $mode
                ? \WC_Tax::calc_inclusive_tax( $amount, $rates )
                : \WC_Tax::calc_exclusive_tax( $amount, $rates );
            $taxes = apply_filters( 'woocommerce_calc_shipping_tax', $taxes, $amount, $rates );
            if ( self::FINAL_PRICE === $mode ) {
                $cost -= array_sum( $taxes );
            }
        }
        // Both supported WC lines honor this argument. Cart/Store API and orders
        // apply their own currency and rounding rules once the rate is selected.
        return array( 'cost' => $cost, 'taxes' => $taxes, 'price_decimals' => false );
    }

    public static function historical_preference( $settings ) {
        $free = $settings['tariff_price_mode'] ?? null;
        $pro  = $settings['tariff_price_input_mode'] ?? null;
        $valid = array( self::NET, self::FINAL_PRICE );
        if ( ( null !== $free && ! in_array( $free, $valid, true ) ) ||
            ( null !== $pro && ! in_array( $pro, $valid, true ) ) ||
            ( null !== $free && null !== $pro && $free !== $pro ) ) {
            return null;
        }
        // A non-default value is evidence. The stored defaults alone are not.
        return self::NET === $free ? self::NET : ( self::FINAL_PRICE === $pro ? self::FINAL_PRICE : null );
    }

    /**
     * The selected interpretation and its provenance are separate from consent.
     * The historical price exception is still evaluated on the individual rate.
     */
    public static function resolution( $engine = null ) {
        $confirmed = self::mode();
        if ( null !== $confirmed ) {
            return array( 'mode' => $confirmed, 'source' => 'confirmed' );
        }

        $settings = (array) get_option( 'chileshippingfw_settings', array() );
        $historical = self::historical_preference( $settings );
        if ( null !== $historical ) {
            return array( 'mode' => $historical, 'source' => 'inherited' );
        }

        $origin = (array) get_option( self::ORIGIN_OPTION, array() );
        if ( 'new' === ( $origin['kind'] ?? '' ) ) {
            return array( 'mode' => self::FINAL_PRICE, 'source' => 'default' );
        }

        $legacy = array( $settings['tariff_price_mode'] ?? null, $settings['tariff_price_input_mode'] ?? null );
        if ( 'legacy-pro' === ( $origin['kind'] ?? '' ) && $legacy === ( $origin['inputs'] ?? null )
            && in_array( $legacy[1], array( self::NET, self::FINAL_PRICE ), true ) ) {
            return array( 'mode' => $legacy[1], 'source' => 'inherited', 'evidence' => 'legacy-pro' );
        }

        if ( self::has_effective_legacy_pro( $legacy, $settings, $engine ) ) {
            // Preserve a reconstructed source across an edition change without writing the
            // confirmation option. The snapshot is valid only for the same legacy inputs.
            if ( ! $origin ) {
                add_option( self::ORIGIN_OPTION, array( 'kind' => 'legacy-pro', 'inputs' => $legacy ), '', false );
            }
            return array( 'mode' => $legacy[1], 'source' => 'inherited', 'evidence' => 'legacy-pro' );
        }

        return array( 'mode' => self::FINAL_PRICE, 'source' => 'provisional' );
    }

    private static function has_effective_legacy_pro( $legacy, $settings, $engine ) {
        $valid = array( self::NET, self::FINAL_PRICE );
        if ( $legacy[0] === $legacy[1] || ! in_array( $legacy[0], $valid, true ) || ! in_array( $legacy[1], $valid, true )
            || 'historic' !== get_option( 'chileshippingpro_shipping_policy_origin' )
            || ! isset( $settings['autocomplete_mode'], $settings['courier_compat_mode'], $settings['default_delivery_eta'] )
            || false === get_option( 'chileshippingfw_shipping_rules', false )
            || false === get_option( 'chileshippingfw_smart_zones', false ) ) {
            return false;
        }

        if ( null === $engine && class_exists( '\\WC_Shipping' ) ) {
            $methods = \WC_Shipping::instance()->get_shipping_method_class_names();
            $engine = $methods[ Shipping_Policy::METHOD ] ?? '';
            $engine = is_object( $engine ) ? get_class( $engine ) : $engine;
        }
        // The public PRO provider is accepted only through the existing audited bridge.
        return in_array( ltrim( (string) $engine, '\\\\' ), array(
            'ChileShippingPro\\Shipping_Method', 'ChileShippingPro\\Compatible_Shipping_Method',
        ), true );
    }

    public static function source_label( $source ) {
        $labels = array(
            'confirmed'   => __( 'Confirmada', 'chile-shipping-for-woocommerce' ),
            'inherited'   => __( 'Heredada', 'chile-shipping-for-woocommerce' ),
            'provisional' => __( 'Provisional', 'chile-shipping-for-woocommerce' ),
            'default'     => __( 'Predeterminada para nuevas instalaciones', 'chile-shipping-for-woocommerce' ),
        );
        return $labels[ $source ];
    }

    public static function rate_args( $args, $method, $mode, $edition, $package = array() ) {
        $amount = (float) $args['cost'];
        $rates = wc_tax_enabled() && \WC()->customer && $amount > 0 && $method->is_taxable()
            ? \WC_Tax::get_shipping_tax_rates() : array();
        if ( null === $mode && $amount > 0 ) {
            $target = Tariff_Transition::target( $args, $method, $edition, $package, $rates );
            if ( null !== $target ) {
                return array_replace( $args, self::split( $target, self::FINAL_PRICE, $rates ) );
            }
            $mode = self::resolution( get_class( $method ) )['mode'];
        }
        return array_replace( $args, self::split( $amount, $mode, $rates ) );
    }

    public static function summary( $line ) {
        $tax = array_sum( $line['taxes'] );
        return array( 'net' => $line['cost'], 'tax' => $tax, 'total' => $line['cost'] + $tax );
    }

    /**
     * Reconstruct the pre-1F charge for comparison only. This historical
     * multiplier never determines the price or tax of an offered 1F rate.
     */
    public static function historical( $amount, $edition, $settings, $status, $enabled, $exempt, $rates ) {
        $cost = (float) $amount;
        if ( 'free' === $edition && self::NET === ( $settings['tariff_price_mode'] ?? self::FINAL_PRICE ) ) {
            $cost *= 1.19;
        }
        if ( 'pro' === $edition && self::FINAL_PRICE === ( $settings['tariff_price_input_mode'] ?? self::NET ) &&
            $enabled && 'taxable' === $status && $rates ) {
            $cost -= array_sum( \WC_Tax::calc_inclusive_tax( $cost, $rates ) );
            $cost = (float) wc_format_decimal( $cost, wc_get_price_decimals() + 4 );
        }
        $modern = version_compare( WC_VERSION, '10.6.0', '>=' );
        $taxes = array();
        if ( $cost > 0 && $enabled && ! $exempt && ( 'free' === $edition || 'taxable' === $status ) ) {
            $taxes = \WC_Tax::calc_shipping_tax( $cost, $rates );
            if ( $modern && wc_string_to_bool( apply_filters( 'woocommerce_shipping_prices_include_tax', false ) ) ) {
                $cost -= array_sum( $taxes );
            }
        }
        $cost = (float) wc_format_decimal( $cost, $modern ? false : wc_get_price_decimals() );
        return array( 'cost' => $cost, 'taxes' => $taxes );
    }

    public static function cache_context( $mode, $engine = null ) {
        $customer = \WC()->customer;
        $enabled = wc_tax_enabled() && $customer;
        return array(
            'tariff-migration-1g22',
            null === $mode ? self::resolution( $engine ) : $mode,
            null === $mode ? Tariff_Transition::cache_context() : '',
            $enabled,
            $enabled && $customer->get_is_vat_exempt(),
            $enabled ? \WC_Tax::get_shipping_tax_rates( null, $customer ) : array(),
            $enabled && wc_string_to_bool( apply_filters( 'woocommerce_shipping_prices_include_tax', false ) ),
            wc_get_price_decimals(),
            get_option( 'woocommerce_tax_round_at_subtotal' ),
        );
    }

    public static function preview_rates( $tax_class, $customer ) {
        // The preview represents our delivery rate, without a selected pickup.
        // Its simulated customer does not have a WooCommerce cart or session.
        $delivery = static function () {
            return false;
        };
        add_filter( 'woocommerce_apply_base_tax_for_local_pickup', $delivery, PHP_INT_MAX );
        try {
            return \WC_Tax::get_shipping_tax_rates( $tax_class, $customer );
        } finally {
            remove_filter( 'woocommerce_apply_base_tax_for_local_pickup', $delivery, PHP_INT_MAX );
        }
    }

    public static function preview( $amount, $mode, $tax_status, $destination ) {
        $amount = (float) $amount;
        $result = array( 'mode' => $mode, 'configured' => $amount, 'net' => null, 'tax' => null, 'total' => null, 'taxes' => array(), 'notice' => '' );
        if ( null === $mode ) {
            $result['notice'] = __( 'La interpretación histórica requiere confirmar el modo de entrada antes de estimar el desglose.', 'chile-shipping-for-woocommerce' );
            return $result;
        }
        if ( 0.0 === $amount || ! wc_tax_enabled() || 'taxable' !== $tax_status ) {
            return array_replace( $result, array( 'net' => $amount, 'tax' => 0.0, 'total' => $amount ) );
        }

        $based_on = get_option( 'woocommerce_tax_based_on', 'shipping' );
        if ( 'billing' === $based_on || 'inherit' === get_option( 'woocommerce_shipping_tax_class', 'inherit' ) ) {
            $result[ self::FINAL_PRICE === $mode ? 'total' : 'net' ] = $amount;
            $result['notice'] = 'billing' === $based_on
                ? __( 'El cálculo de impuestos necesita una dirección de facturación.', 'chile-shipping-for-woocommerce' )
                : __( 'La clase tributaria de envío depende de los productos del carrito.', 'chile-shipping-for-woocommerce' );
            return $result;
        }

        $customer = new \WC_Customer();
        $customer->set_shipping_country( $destination['country'] ?? '' );
        $customer->set_shipping_state( $destination['state'] ?? '' );
        $customer->set_shipping_city( $destination['city'] ?? '' );
        $customer->set_shipping_postcode( $destination['postcode'] ?? '' );
        $values = self::split( $amount, $mode, self::preview_rates( null, $customer ) );
        $tax = array_sum( $values['taxes'] );
        return array_replace( $result, array(
            'net'   => $values['cost'],
            'tax'   => $tax,
            'total' => $values['cost'] + $tax,
            'taxes' => $values['taxes'],
        ) );
    }
}


