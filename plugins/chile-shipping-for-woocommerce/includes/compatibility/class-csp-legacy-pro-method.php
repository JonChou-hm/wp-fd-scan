<?php
namespace ChileShippingPro;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Compatible_Shipping_Method extends \WC_Shipping_Method {
    /**
     * Whether technical debug logging is enabled.
     * Declared explicitly to avoid dynamic property notices on PHP 8.2+.
     *
     * @var string
     */
    protected $debug_mode = 'no';

    public function __construct( $instance_id = 0 ) {
        $this->id                 = 'chileshippingfw_commune_shipping';
        $this->instance_id        = absint( $instance_id );
        $this->method_title       = __( 'Chile Shipping for WooCommerce', 'chile-shipping-for-woocommerce' );
        $this->method_description = __( 'Calcula el costo de envío según comuna, grupos de comunas y reglas por peso/subtotal.', 'chile-shipping-for-woocommerce' );
        $this->supports           = array(
            'shipping-zones',
            'instance-settings',
        );

        $this->init();
    }

    public function init() {
        $this->init_form_fields();
        $this->init_settings();

        $this->title      = $this->get_option( 'title', __( 'Despacho por comuna', 'chile-shipping-for-woocommerce' ) );
        $this->tax_status = $this->get_option( 'tax_status', 'taxable' );
        $this->debug_mode = $this->get_option( 'debug_mode', 'no' );

        add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
    }

    private function feature_enabled( $slug ) {
        return Features::enabled( $slug );
    }

    public function init_form_fields() {
        $this->instance_form_fields = array(
            'title' => array(
                'title'       => __( 'Título', 'chile-shipping-for-woocommerce' ),
                'type'        => 'text',
                'default'     => __( 'Despacho por comuna', 'chile-shipping-for-woocommerce' ),
                'description' => __( 'Texto visible para el cliente.', 'chile-shipping-for-woocommerce' ),
            ),
            'tax_status' => array(
                'title'   => __( 'Estado de impuesto', 'chile-shipping-for-woocommerce' ),
                'type'    => 'select',
                'default' => 'taxable',
                'options' => array(
                    'taxable' => __( 'Imponible', 'chile-shipping-for-woocommerce' ),
                    'none'    => __( 'Ninguno', 'chile-shipping-for-woocommerce' ),
                ),
            ),
            'debug_mode' => array(
                'title'       => __( 'Registro técnico', 'chile-shipping-for-woocommerce' ),
                'type'        => 'checkbox',
                'label'       => __( 'Guardar detalles técnicos en WooCommerce > Estado > Registros solo para soporte.', 'chile-shipping-for-woocommerce' ),
                'default'     => 'no',
            ),
        );
    }

    public function calculate_shipping( $package = array() ) {
        $subtotal = $this->get_package_subtotal();
        $weight = $this->get_package_weight( $package );
        $eligible_subtotal = 0.0;
        foreach ( $package['contents'] ?? array() as $item ) {
            $eligible_subtotal += (float) ( $item['line_total'] ?? 0 );
        }
        $quotes = $this->quote_shipping( $package, $weight, $subtotal, $eligible_subtotal );
        if ( ! $quotes ) {
            return;
        }

        $tax_mode = \ChileShippingFW\Tariff_Tax::mode();
        $registered = false;
        foreach ( $quotes as $quote ) {
            $rate = array_intersect_key( $quote, array_flip( array( 'id', 'label', 'cost', 'description', 'meta_data' ) ) );
            $rate = \ChileShippingFW\Tariff_Tax::rate_args( $rate, $this, $tax_mode, 'pro', $package );
            if ( null !== $rate ) {
                $this->add_rate( $rate );
                $registered = true;
            }
        }
        if ( ! $registered ) {
            return;
        }

        $resolution = array(
            'commune'     => $this->detect_commune( $package ),
            'weight'      => $weight,
            'subtotal'    => $subtotal,
            'source'      => 'courier_rate' === $quotes[0]['source'] ? 'courier_rates' : $quotes[0]['source'],
            'description' => $quotes[0]['description'],
            'cost'        => count( $quotes ) === 1 ? $quotes[0]['cost'] : '',
            'destination' => $package['destination'] ?? array(),
            'rates'       => $quotes,
        );
        if ( WC()->session ) {
            WC()->session->set( 'chileshippingfw_last_resolution', $resolution );
        }
        $this->log_debug( $resolution );
        Logger::add( 'shipping_resolution', __( 'Se calcularon tarifas de envío.', 'chile-shipping-for-woocommerce' ), $resolution );
    }

    /**
     * Resolve the options for an instance already selected by WooCommerce.
     * The simulator uses the same resolver without writing to the buyer session.
     */
    public function quote_shipping( $package, $weight, $subtotal, $eligible_subtotal ) {
        $settings = wp_parse_args( get_option( 'chileshippingfw_settings', array() ), array( 'free_shipping_min' => '' ) );
        if ( ! $this->is_enabled() || ! \ChileShippingFW\Shipping_Policy::enabled( $settings ) ) {
            return array();
        }

        $mode = Commercial_Policy::global_mode();
        $minimum = '' !== (string) $settings['free_shipping_min'] ? (float) $settings['free_shipping_min'] : null;
        $global_free = null !== $minimum && ( 'legacy' === $mode ? $subtotal : $eligible_subtotal ) >= $minimum;
        if ( $global_free && 'legacy' === $mode ) {
            return array( $this->free_quote( $this->make_quote( array(
                'source' => 'free_shipping', 'cost' => 0.0,
            ) ), $minimum ) );
        }

        $commune = $this->detect_commune( $package );
        $matches = $this->match_courier_rates( $commune, $weight, $subtotal, $package );
        if ( ! $matches ) {
            $match = $this->match_global_rule( $weight, $subtotal )
                ?? $this->match_smart_zone( $commune, $weight, $subtotal )
                ?? $this->match_commune_rate( $commune )
                ?? $this->match_fallback( $package, $commune );

            // Preserve the previous handling of unrelated zero commune/group/rule values.
            if ( ! $match || ( empty( $match['cost'] ) && 'fallback_explicit' !== $match['source'] ) ) {
                return array();
            }
            $matches = array( $match );
        }

        if ( $global_free && 'unified' === $mode ) {
            return array( $this->free_quote( $this->make_quote( array(
                'source' => 'free_shipping', 'cost' => 0.0,
                'meta_data' => array( '_chileshippingfw_unified_eligible' => 'yes' ),
            ) ), $minimum ) );
        }

        $quotes = array();
        foreach ( $matches as $match ) {
            $quote = $this->make_quote( $match );
            if ( $global_free ) {
                $quote = $this->free_quote( $quote, $minimum );
            } elseif ( $this->is_free_shipping_match( $match ) ) {
                $quote = $this->free_quote( $quote, $match['free_min'] ?? null, false );
            }
            $quotes[] = $quote;
        }
        return $quotes;
    }

    private function make_quote( $match ) {
        return array(
            'id'          => isset( $match['carrier_slug'] ) ? $this->get_rate_id( sanitize_title( $match['carrier_slug'] ) ) : $this->get_rate_id(),
            'label'       => ! empty( $match['label'] ) ? $match['label'] : $this->title,
            'cost'        => (float) $match['cost'],
            'description' => $match['description'] ?? '',
            'meta_data'   => $match['meta_data'] ?? array(),
            'source'      => $match['source'],
            'instance_id' => $this->get_instance_id(),
            'tax_status'  => $this->tax_status,
        );
    }

    private function free_quote( $quote, $minimum, $global = true ) {
        $quote['cost'] = 0.0;
        $quote['label'] = $this->get_free_shipping_rate_label( $quote['label'] );
        $quote['meta_data']['_chileshippingfw_free_shipping'] = 'yes';
        $quote['meta_data']['_chileshippingfw_free_min'] = $minimum ?? '';
        $quote['meta_data']['_chileshippingfw_free_message'] = $this->get_free_shipping_checkout_message( $minimum );
        if ( $global ) {
            $quote['global_free'] = true;
        }
        return $quote;
    }

    private function match_fallback( $package, $commune ) {
        $policy = Commercial_Policy::fallback_policy( $this->get_instance_id() );
        $mode = $policy['mode'];
        if ( 'disabled' === $mode ) {
            return null;
        }
        if ( 'enabled' === $mode ) {
            $destination = $package['destination'] ?? array();
            $catalog = Data::commune_catalog_row( $commune );
            if ( 'CL' !== ( $destination['country'] ?? '' ) || ! $catalog ||
                $catalog['region_code'] !== ( $destination['state'] ?? '' ) ||
                ! isset( \WC_Shipping_Zones::get_zone_matching_package( $package )->get_shipping_methods( true )[ $this->get_instance_id() ] ) ) {
                return null;
            }
        }

        $amount = $policy['amount'];
        if ( 'legacy' === $mode ) {
            $amount = apply_filters( 'woocommerce_shipping_' . $this->id . '_instance_option', $amount, 'fallback_cost', $this );
            if ( '' === $amount || null === $amount ) {
                return null;
            }
        }
        return array(
            'source'      => 'enabled' === $mode ? 'fallback_explicit' : 'fallback',
            'description' => __( 'Tarifa de respaldo', 'chile-shipping-for-woocommerce' ),
            'cost'        => (float) $amount,
        );
    }

    private function match_global_rule( $weight, $subtotal ) {
        if ( ! $this->feature_enabled( 'advanced_rules' ) ) {
            return null;
        }

        $rules = get_option( 'chileshippingfw_shipping_rules', array() );
        foreach ( $rules as $rule ) {
            if ( 'yes' !== ( $rule['enabled'] ?? 'no' ) ) {
                continue;
            }
            if ( '' === ( $rule['cost'] ?? '' ) ) {
                continue;
            }
            if ( ! $this->matches_thresholds( $rule, $weight, $subtotal ) ) {
                continue;
            }
            return array(
                'source'      => 'global_rule',
                'label'       => $this->title,
                /* translators: %s: shipping rule label */
                'description' => ! empty( $rule['label'] ) ? sprintf(
					/* translators: %s: matched shipping rule label. */
					__( 'Regla aplicada: %s', 'chile-shipping-for-woocommerce' ),
					$rule['label']
				) : __( 'Regla global aplicada', 'chile-shipping-for-woocommerce' ),
                'cost'        => (float) $rule['cost'],
            );
        }
        return null;
    }

    private function match_smart_zone( $commune, $weight, $subtotal ) {
        if ( ! $commune || ! $this->feature_enabled( 'smart_zones' ) ) {
            return null;
        }
        $zones = get_option( 'chileshippingfw_smart_zones', array() );
        $normalized_commune = Data::normalize_commune_name( $commune );

        foreach ( $zones as $zone ) {
            if ( 'yes' !== ( $zone['enabled'] ?? 'no' ) ) {
                continue;
            }
            if ( '' === ( $zone['cost'] ?? '' ) ) {
                continue;
            }
            $zone_communes = Data::commune_lines_to_normalized_array( $zone['communes'] ?? '' );
            if ( empty( $zone_communes ) || ! in_array( $normalized_commune, $zone_communes, true ) ) {
                continue;
            }
            if ( ! $this->matches_thresholds( $zone, $weight, $subtotal ) ) {
                continue;
            }
            return array(
                'source'      => 'smart_zone',
                'label'       => $this->title,
                /* translators: %s: smart zone label */
                'description' => ! empty( $zone['label'] ) ? sprintf(
					/* translators: %s: matched smart zone label. */
					__( 'Zona inteligente: %s', 'chile-shipping-for-woocommerce' ),
					$zone['label']
				) : __( 'Zona inteligente aplicada', 'chile-shipping-for-woocommerce' ),
                'cost'        => (float) $zone['cost'],
            );
        }
        return null;
    }

    private function match_courier_rates( $commune, $weight, $subtotal, $package = array() ) {
        if ( ! $commune ) {
            return array();
        }

        $rows = get_option( 'chileshippingfw_courier_rates', array() );
        if ( empty( $rows ) || ! is_array( $rows ) ) {
            return array();
        }

        $carrier_options      = class_exists( 'ChileShippingPro\Admin' ) ? Admin::available_carrier_options() : array();
        $normalized_commune   = Data::normalize_commune_name( $commune );
        $catalog_row          = Data::commune_catalog_row( $commune );
        $destination          = array(
            'region'             => $package['destination']['state'] ?? ( $catalog_row['region_code'] ?? '' ),
            'commune'            => $commune,
            'normalized_commune' => $normalized_commune,
        );
        $matches              = array();

        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            if ( 'no' === ( $row['enabled'] ?? 'yes' ) ) {
                continue;
            }
            if ( '' === ( $row['cost'] ?? '' ) ) {
                continue;
            }
            if ( empty( $row['carrier_slug'] ) || empty( $row['commune'] ) ) {
                continue;
            }
            if ( Data::normalize_commune_name( $row['commune'] ) !== $normalized_commune ) {
                continue;
            }
            if ( ! $this->matches_thresholds( $row, $weight, $subtotal ) ) {
                continue;
            }

            $carrier_slug = sanitize_title( $row['carrier_slug'] );
            if ( class_exists( 'ChileShippingPro\Couriers' ) && ! Couriers::is_carrier_available( $carrier_slug, $destination ) ) {
                continue;
            }

            $carrier_label = isset( $carrier_options[ $carrier_slug ] ) ? $carrier_options[ $carrier_slug ] : ucfirst( str_replace( '-', ' ', $carrier_slug ) );
            $eta           = class_exists( 'ChileShippingPro\Couriers' ) ? Couriers::resolve_eta( $carrier_slug, $destination ) : null;
            $description   = sprintf(
				/* translators: %s: destination commune name. */
				__( 'Entrega para %s', 'chile-shipping-for-woocommerce' ),
				$commune
			);
            if ( is_array( $eta ) && ! empty( $eta['eta_short'] ) ) {
                $description .= ' · ' . $eta['eta_short'];
            }

            $match = array(
                'source'       => 'courier_rate',
                'carrier_slug' => $carrier_slug,
                'label'        => $carrier_label,
                'description'  => $description,
                'cost'         => (float) $row['cost'],
            );

            $matches[] = $this->apply_carrier_free_shipping( $match, $subtotal );
        }

        usort( $matches, static function( $a, $b ) {
            if ( (float) $a['cost'] === (float) $b['cost'] ) {
                return strcmp( (string) $a['label'], (string) $b['label'] );
            }
            return ( (float) $a['cost'] < (float) $b['cost'] ) ? -1 : 1;
        } );

        return $matches;
    }


    private function is_free_shipping_match( $match ) {
        return is_array( $match ) && 'yes' === ( $match['free_shipping'] ?? 'no' );
    }

    private function get_free_shipping_rate_label( $label ) {
        $label = trim( (string) $label );
        $free_text = __( 'Envío gratis', 'chile-shipping-for-woocommerce' );

        if ( false !== stripos( $label, $free_text ) ) {
            return $label;
        }

        return sprintf( '%s — %s', $label, $free_text );
    }

    private function get_free_shipping_checkout_message( $free_min = null ) {
        $settings = wp_parse_args(
            get_option( 'chileshippingfw_settings', array() ),
            array(
                'free_shipping_checkout_message' => __( 'Envío gratis aplicado automáticamente.', 'chile-shipping-for-woocommerce' ),
            )
        );

        $message = trim( (string) ( $settings['free_shipping_checkout_message'] ?? '' ) );
        if ( '' === $message ) {
            $message = __( 'Envío gratis aplicado automáticamente.', 'chile-shipping-for-woocommerce' );
        }

        return $message;
    }


    private function apply_carrier_free_shipping( $match, $subtotal ) {
        if ( empty( $match['carrier_slug'] ) ) {
            return $match;
        }

        $thresholds   = $this->get_carrier_free_shipping_thresholds();
        $carrier_slug = sanitize_title( $match['carrier_slug'] );

        if ( ! isset( $thresholds[ $carrier_slug ] ) ) {
            return $match;
        }

        $free_min = (float) $thresholds[ $carrier_slug ];
        if ( $free_min <= 0 || $subtotal < $free_min ) {
            return $match;
        }

        $match['original_cost']  = isset( $match['cost'] ) ? (float) $match['cost'] : 0;
        $match['cost']           = 0;
        $match['free_shipping']  = 'yes';
        $match['free_min']       = $free_min;
        $free_shipping_text = sprintf(
			/* translators: %s: formatted minimum subtotal for carrier free shipping. */
			__( 'Envío gratis desde %s', 'chile-shipping-for-woocommerce' ),
			wc_price( $free_min )
		);
		$match['description']    = trim( ( $match['description'] ?? '' ) . ' · ' . $free_shipping_text );

        return $match;
    }

    private function get_carrier_free_shipping_thresholds() {
        $rows = get_option( 'chileshippingfw_carrier_free_shipping', array() );
        if ( empty( $rows ) || ! is_array( $rows ) ) {
            return array();
        }

        $thresholds = array();
        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) || 'yes' !== ( $row['enabled'] ?? 'no' ) ) {
                continue;
            }
            if ( empty( $row['carrier_slug'] ) || '' === (string) ( $row['subtotal_min'] ?? '' ) ) {
                continue;
            }
            $thresholds[ sanitize_title( $row['carrier_slug'] ) ] = (float) $row['subtotal_min'];
        }

        return $thresholds;
    }

    private function match_commune_rate( $commune ) {
        if ( ! $commune ) {
            return null;
        }
        $costs = Data::commune_cost_map();
        $key   = Data::normalize_commune_name( $commune );
        if ( ! isset( $costs[ $key ] ) ) {
            return null;
        }
        return array(
            'source'      => 'commune_table',
            'label'       => $this->title,
            /* translators: %s: commune name */
            'description' => sprintf(
				/* translators: %s: destination commune name. */
				__( 'Entrega para %s', 'chile-shipping-for-woocommerce' ),
				$commune
			),
            'cost'        => (float) $costs[ $key ],
        );
    }

    private function matches_thresholds( $row, $weight, $subtotal ) {
        $weight_min   = isset( $row['weight_min'] ) && '' !== $row['weight_min'] ? (float) $row['weight_min'] : null;
        $weight_max   = isset( $row['weight_max'] ) && '' !== $row['weight_max'] ? (float) $row['weight_max'] : null;
        $subtotal_min = isset( $row['subtotal_min'] ) && '' !== $row['subtotal_min'] ? (float) $row['subtotal_min'] : null;
        $subtotal_max = isset( $row['subtotal_max'] ) && '' !== $row['subtotal_max'] ? (float) $row['subtotal_max'] : null;

        if ( null !== $weight_min && $weight < $weight_min ) {
            return false;
        }
        if ( null !== $weight_max && $weight > $weight_max ) {
            return false;
        }
        if ( null !== $subtotal_min && $subtotal < $subtotal_min ) {
            return false;
        }
        if ( null !== $subtotal_max && $subtotal > $subtotal_max ) {
            return false;
        }
        return true;
    }

    private function get_package_subtotal() {
        if ( isset( WC()->cart ) && is_object( WC()->cart ) ) {
            return (float) WC()->cart->get_displayed_subtotal();
        }
        return 0.0;
    }

    private function get_package_weight( $package ) {
        $weight = 0.0;
        if ( empty( $package['contents'] ) || ! is_array( $package['contents'] ) ) {
            return $weight;
        }

        foreach ( $package['contents'] as $item ) {
            if ( empty( $item['data'] ) || ! is_object( $item['data'] ) ) {
                continue;
            }
            $product_weight = (float) wc_get_weight( $item['data']->get_weight(), 'kg' );
            $quantity       = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
            $weight        += $product_weight * max( 1, $quantity );
        }

        return (float) $weight;
    }

    private function detect_commune( $package ) {
        $destination = $package['destination'] ?? array();
        foreach ( array( 'city', 'shipping_commune', 'shipping_city' ) as $key ) {
            $value = sanitize_text_field( $destination[ $key ] ?? '' );
            if ( '' !== $value ) {
                return $value;
            }
        }
        return '';
    }

    private function log_debug( $data ) {
        if ( 'yes' !== $this->debug_mode ) {
            return;
        }
        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->debug( wp_json_encode( $data, JSON_UNESCAPED_UNICODE ), array( 'source' => 'chile-shipping-pro' ) );
        }
    }
}
