<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-csp-confirmed-quote.php';
require_once __DIR__ . '/class-csp-tariff-tax.php';
require_once __DIR__ . '/class-csp-tariff-transition.php';
require_once __DIR__ . '/class-csp-version-compatibility.php';
require_once __DIR__ . '/class-csp-tariff-tax-admin.php';
require_once CHILESHIPPINGFW_PATH . 'includes/class-csp-data.php';
require_once CHILESHIPPINGFW_PATH . 'includes/class-csp-admin.php';
require_once CHILESHIPPINGFW_PATH . 'includes/class-csp-checkout.php';
require_once CHILESHIPPINGFW_PATH . 'includes/class-csp-shipping-policy.php';

class Plugin {
    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        register_activation_hook( CHILESHIPPINGFW_FILE, array( $this, 'activate' ) );
        add_action( 'init', array( $this, 'init' ), 10 );
        add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
    }

    public function declare_hpos_compatibility() {
        if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CHILESHIPPINGFW_FILE, true );
        }
    }

    public function activate() {
        $settings = get_option( 'chileshippingfw_settings', false );
        if ( false === $settings ) {
            if ( false === get_option( 'chileshippingfw_commune_rates', false )
                && false === get_option( 'csp_settings', false )
                && false === get_option( 'csp_commune_rates', false )
                && null === Tariff_Tax::mode() && ! Tariff_Transition::records() ) {
                add_option( Tariff_Tax::ORIGIN_OPTION, array( 'kind' => 'new' ), '', false );
            }
            update_option(
                'chileshippingfw_settings',
                array(
                    'enabled'            => 'yes',
                    'free_shipping_min'  => '',
                    'debug_mode'         => 'no',
                    'tariff_price_mode'  => 'gross',
                )
            );
        }

        $saved_rates = get_option( 'chileshippingfw_commune_rates', array() );
        update_option( 'chileshippingfw_commune_rates', Data::merge_rates_with_catalog( ! empty( $saved_rates ) ? $saved_rates : Data::default_rates() ) );

        if ( false === get_option( 'chileshippingfw_custom_carriers', false ) ) {
            update_option( 'chileshippingfw_custom_carriers', array() );
        }
        if ( false === get_option( 'chileshippingfw_courier_rates', false ) ) {
            update_option( 'chileshippingfw_courier_rates', array() );
        }
        if ( false === get_option( 'chileshippingfw_carrier_free_shipping', false ) ) {
            update_option( 'chileshippingfw_carrier_free_shipping', array() );
        }
    }

    public function init() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
            return;
        }

        $this->maybe_upgrade_settings();
        $this->maybe_sync_rates();

        Admin::init();
        Tariff_Tax_Admin::init();
        Version_Compatibility::init();
        Checkout::init();
        Confirmed_Quote::init( CHILESHIPPINGFW_URL . 'assets/js/confirmed-quote.js' );

        add_action( 'woocommerce_shipping_init', array( $this, 'load_shipping_method' ) );
        add_filter( 'woocommerce_shipping_methods', array( $this, 'register_shipping_method' ) );
        add_filter( 'woocommerce_cart_shipping_packages', array( Shipping_Policy::class, 'stamp_packages' ), PHP_INT_MAX );
        add_filter( 'woocommerce_cart_shipping_method_full_label', array( $this, 'decorate_free_shipping_label' ), 10, 2 );

        /**
         * Fires after the base Chile Shipping plugin has registered its WooCommerce hooks.
         *
         * @since 1.6.0
         */
        do_action( 'chileshippingfw_loaded', $this );
    }

    private function maybe_upgrade_settings() {
        $settings = get_option( 'chileshippingfw_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $defaults = array(
            'enabled'           => 'yes',
            'free_shipping_min' => '',
            'debug_mode'        => 'no',
            'tariff_price_mode' => 'gross',
        );
        $updated = false;

        foreach ( $defaults as $key => $value ) {
            if ( ! array_key_exists( $key, $settings ) ) {
                $settings[ $key ] = $value;
                $updated = true;
            }
        }
        if ( $updated ) {
            update_option( 'chileshippingfw_settings', $settings );
        }
    }

    private function maybe_sync_rates() {
        $saved_rates = get_option( 'chileshippingfw_commune_rates', array() );
        if ( count( (array) $saved_rates ) !== Data::total_communes() ) {
            update_option( 'chileshippingfw_commune_rates', Data::merge_rates_with_catalog( $saved_rates ) );
        }

        if ( false === get_option( 'chileshippingfw_custom_carriers', false ) ) {
            update_option( 'chileshippingfw_custom_carriers', array() );
        }
        if ( false === get_option( 'chileshippingfw_courier_rates', false ) ) {
            update_option( 'chileshippingfw_courier_rates', array() );
        }
        if ( false === get_option( 'chileshippingfw_carrier_free_shipping', false ) ) {
            update_option( 'chileshippingfw_carrier_free_shipping', array() );
        }
    }

    public function load_shipping_method() {
        if ( ! class_exists( 'WC_Shipping_Method' ) ) {
            return;
        }
        require_once CHILESHIPPINGFW_PATH . 'includes/class-csp-shipping-method.php';
    }

    public function register_shipping_method( $methods ) {
        $methods['chileshippingfw_commune_shipping'] = '\\ChileShippingFW\\Shipping_Method';
        return $methods;
    }

    public function decorate_free_shipping_label( $label, $method ) {
        if ( empty( $method->cost ) || (float) $method->cost > 0 ) {
            return $label;
        }

        if ( false === strpos( $label, 'chileshippingfw-free-badge' ) ) {
            $label .= ' <small class="chileshippingfw-free-badge">' . esc_html__( 'gratis', 'chile-shipping-for-woocommerce' ) . '</small>';
        }

        return $label;
    }

    public function woocommerce_missing_notice() {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        echo '<div class="notice notice-error"><p>' . esc_html__( 'Chile Shipping for WooCommerce requiere WooCommerce activo para funcionar.', 'chile-shipping-for-woocommerce' ) . '</p></div>';
    }
}
