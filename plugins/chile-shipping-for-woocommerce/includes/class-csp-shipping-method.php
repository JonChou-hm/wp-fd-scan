<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Shipping_Method extends \WC_Shipping_Method {
    public function __construct( $instance_id = 0 ) {
        $this->id                 = 'chileshippingfw_commune_shipping';
        $this->instance_id        = absint( $instance_id );
        $this->method_title       = __( 'Chile Shipping', 'chile-shipping-for-woocommerce' );
        $this->method_description = __( 'Tarifas manuales de envío por comuna y courier para Chile.', 'chile-shipping-for-woocommerce' );
        $this->supports           = array( 'shipping-zones', 'instance-settings' );

        $this->init();
    }

    public function init() {
        $this->init_form_fields();
        $this->init_settings();

        $this->title   = $this->get_option( 'title', __( 'Envío a domicilio', 'chile-shipping-for-woocommerce' ) );
        $this->enabled = $this->get_option( 'enabled', 'yes' );
        $this->tax_status = $this->get_option( 'tax_status', 'taxable' );

        add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
    }

    public function init_form_fields() {
        $this->instance_form_fields = array(
            'enabled' => array(
                'title'   => __( 'Activar', 'chile-shipping-for-woocommerce' ),
                'type'    => 'checkbox',
                'label'   => __( 'Activar este método de envío', 'chile-shipping-for-woocommerce' ),
                'default' => 'yes',
            ),
            'tax_status' => array(
                'title'   => __( 'Estado de impuesto', 'chile-shipping-for-woocommerce' ),
                'type'    => 'select',
                'default' => 'taxable',
                'options' => array(
                    'taxable' => __( 'Imponible', 'chile-shipping-for-woocommerce' ),
                    'none'    => __( 'Ninguno', 'chile-shipping-for-woocommerce' ),
                ),
                'description' => __( 'Se aplica al confirmar la interpretación tributaria de las tarifas.', 'chile-shipping-for-woocommerce' ),
            ),
            'title' => array(
                'title'       => __( 'Título tarifa general', 'chile-shipping-for-woocommerce' ),
                'type'        => 'text',
                'description' => __( 'Nombre visible para la tarifa general por comuna cuando no hay tarifa por courier.', 'chile-shipping-for-woocommerce' ),
                'default'     => __( 'Envío a domicilio', 'chile-shipping-for-woocommerce' ),
                'desc_tip'    => true,
            ),
        );
    }

    public function calculate_shipping( $package = array() ) {
        $settings = wp_parse_args(
            get_option( 'chileshippingfw_settings', array() ),
            array(
                'enabled'           => 'yes',
                'free_shipping_min' => '',
            )
        );

        if ( ! $this->is_enabled() || ! Shipping_Policy::enabled( $settings ) ) {
            return;
        }

        $destination = isset( $package['destination'] ) && is_array( $package['destination'] ) ? $package['destination'] : array();
        $commune     = isset( $destination['city'] ) ? sanitize_text_field( (string) $destination['city'] ) : '';

        if ( '' === $commune ) {
            return;
        }

        $tax_mode        = Tariff_Tax::mode();
        $subtotal        = $this->package_subtotal( $package );
        $context         = array(
            'settings'    => $settings,
            'destination' => $destination,
            'commune'     => $commune,
            'subtotal'    => $subtotal,
        );
        $rates           = array();
        $courier_matches = $this->match_courier_rates( $commune, $subtotal );

        if ( ! empty( $courier_matches ) ) {
            foreach ( $courier_matches as $match ) {
                $cost    = $this->normalize_cost_for_settings( (float) $match['cost'], $settings, $subtotal );
                $rates[] = array(
                    'id'           => $this->get_rate_id( $match['carrier_slug'] ),
                    'label'        => $this->rate_label( $match['label'], $cost ),
                    'cost'         => max( 0, $cost ),
                    'carrier_slug' => $match['carrier_slug'],
                    'source'       => 'courier_rates',
                );
            }
        } else {
            $cost_map = Data::commune_cost_map();
            $key      = Data::normalize_commune_name( $commune );

            if ( isset( $cost_map[ $key ] ) ) {
                $cost    = $this->normalize_cost_for_settings( (float) $cost_map[ $key ], $settings, $subtotal );
                $rates[] = array(
                    'id'     => $this->get_rate_id(),
                    'label'  => $this->rate_label( $this->title, $cost ),
                    'cost'   => max( 0, $cost ),
                    'source' => 'commune_rates',
                );
            }
        }

        /**
         * Allows add-ons to adjust or replace calculated Chile Shipping rates.
         *
         * Each rate item may contain: id, label, cost, description, meta_data and source.
         *
         * @since 1.6.0
         *
         * @param array<int,array<string,mixed>> $rates Calculated rates.
         * @param array<string,mixed> $package WooCommerce shipping package.
         * @param array<string,mixed> $context Normalized Chile Shipping context.
         * @param Shipping_Method $method Current shipping method instance.
         */
        $rates = apply_filters( 'chileshippingfw_shipping_rates', $rates, $package, $context, $this );
        $rates = is_array( $rates ) ? $rates : array();

        /**
         * Fires before the final rates are registered in WooCommerce.
         *
         * @since 1.6.0
         */
        do_action( 'chileshippingfw_before_add_shipping_rates', $rates, $package, $context, $this );

        foreach ( $rates as $rate ) {
            if ( ! is_array( $rate ) || ! isset( $rate['cost'] ) ) {
                continue;
            }

            $rate_id = isset( $rate['id'] ) && '' !== (string) $rate['id'] ? (string) $rate['id'] : $this->get_rate_id();
            $args    = array(
                'id'    => $rate_id,
                'label' => isset( $rate['label'] ) && '' !== (string) $rate['label'] ? (string) $rate['label'] : $this->title,
                'cost'  => max( 0, (float) $rate['cost'] ),
            );

            if ( isset( $rate['description'] ) && '' !== (string) $rate['description'] ) {
                $args['description'] = sanitize_text_field( (string) $rate['description'] );
            }

            if ( isset( $rate['meta_data'] ) && is_array( $rate['meta_data'] ) ) {
                $args['meta_data'] = $rate['meta_data'];
            }

            if ( $rate_id === $this->get_rate_id() || 0 === strpos( $rate_id, $this->get_rate_id() . ':' ) ) {
                $args = Tariff_Tax::rate_args( $args, $this, $tax_mode, 'free', $package );
            }
            if ( null !== $args ) {
                $this->add_rate( $args );
            }
        }
    }

    private function match_courier_rates( $commune, $subtotal ) {
        $rows = get_option( 'chileshippingfw_courier_rates', array() );
        if ( empty( $rows ) || ! is_array( $rows ) ) {
            return array();
        }

        $carrier_options    = Data::carrier_options();
        $normalized_commune = Data::normalize_commune_name( $commune );
        $matches            = array();

        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $carrier_slug = isset( $row['carrier_slug'] ) ? sanitize_title( $row['carrier_slug'] ) : '';
            if ( '' === $carrier_slug || ! isset( $carrier_options[ $carrier_slug ] ) ) {
                continue;
            }
            if ( 'no' === ( isset( $row['enabled'] ) ? $row['enabled'] : 'yes' ) ) {
                continue;
            }
            if ( empty( $row['commune'] ) || Data::normalize_commune_name( $row['commune'] ) !== $normalized_commune ) {
                continue;
            }
            if ( ! isset( $row['cost'] ) || '' === (string) $row['cost'] ) {
                continue;
            }

            $cost = (float) $row['cost'];
            $cost = $this->apply_carrier_free_shipping( $carrier_slug, $cost, $subtotal );

            $matches[] = array(
                'carrier_slug' => $carrier_slug,
                'label'        => $carrier_options[ $carrier_slug ],
                'cost'         => $cost,
            );
        }

        usort(
            $matches,
            static function( $a, $b ) {
                if ( (float) $a['cost'] === (float) $b['cost'] ) {
                    return strcmp( (string) $a['label'], (string) $b['label'] );
                }
                return ( (float) $a['cost'] < (float) $b['cost'] ) ? -1 : 1;
            }
        );

        return $matches;
    }

    private function apply_carrier_free_shipping( $carrier_slug, $cost, $subtotal ) {
        $thresholds = $this->carrier_free_shipping_thresholds();
        if ( ! isset( $thresholds[ $carrier_slug ] ) ) {
            return $cost;
        }

        $minimum = (float) $thresholds[ $carrier_slug ];
        if ( $minimum > 0 && $subtotal >= $minimum ) {
            return 0.0;
        }

        return $cost;
    }

    private function carrier_free_shipping_thresholds() {
        $rows = get_option( 'chileshippingfw_carrier_free_shipping', array() );
        if ( empty( $rows ) || ! is_array( $rows ) ) {
            return array();
        }

        $thresholds = array();
        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) || 'yes' !== ( isset( $row['enabled'] ) ? $row['enabled'] : 'no' ) ) {
                continue;
            }
            if ( empty( $row['carrier_slug'] ) || '' === (string) ( isset( $row['subtotal_min'] ) ? $row['subtotal_min'] : '' ) ) {
                continue;
            }
            $thresholds[ sanitize_title( $row['carrier_slug'] ) ] = (float) $row['subtotal_min'];
        }

        return $thresholds;
    }

    private function normalize_cost_for_settings( $cost, $settings, $subtotal ) {
        if ( '' !== (string) $settings['free_shipping_min'] && $subtotal >= (float) $settings['free_shipping_min'] ) {
            $cost = 0.0;
        }

        return max( 0, $cost );
    }

    private function rate_label( $label, $cost ) {
        $label = trim( (string) $label );
        if ( $cost <= 0 && false === stripos( $label, __( 'Envío gratis', 'chile-shipping-for-woocommerce' ) ) ) {
            return sprintf(
                '%1$s — %2$s',
                $label,
                __( 'Envío gratis', 'chile-shipping-for-woocommerce' )
            );
        }
        return $label;
    }

    private function package_subtotal( $package ) {
        $subtotal = 0.0;

        if ( empty( $package['contents'] ) || ! is_array( $package['contents'] ) ) {
            return $subtotal;
        }

        foreach ( $package['contents'] as $item ) {
            if ( ! is_array( $item ) || empty( $item['line_total'] ) ) {
                continue;
            }
            $subtotal += (float) $item['line_total'];
        }

        return $subtotal;
    }
}
