<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Adapter for the audited public PRO dependency set. The active PRO plugin
 * retains its license, feature flags, options and checkout integrations.
 */
final class Version_Compatibility {
    const LEGACY_PRO = 'ChileShippingPro\\Shipping_Method';
    const BRIDGED_PRO = 'ChileShippingPro\\Compatible_Shipping_Method';

    public static function init() {
        if ( ! defined( 'CHILESHIPPINGPRO_PATH' ) || class_exists( '\\ChileShippingPro\\Commercial_Policy' ) ) {
            return;
        }
        $expected = require __DIR__ . '/compatibility/public-pro-signature.php';
        foreach ( $expected as $file => $digest ) {
            $path = CHILESHIPPINGPRO_PATH . $file;
            if ( ! is_readable( $path ) || hash_file( 'sha256', $path ) !== $digest ) {
                add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
                return;
            }
        }
        require_once __DIR__ . '/compatibility/class-csp-commercial-policy.php';
        \ChileShippingPro\Commercial_Policy::initialize();
        add_action( 'woocommerce_shipping_zone_method_added', array( '\\ChileShippingPro\\Commercial_Policy', 'register_instance' ), 10, 2 );
        add_filter( 'chileshippingfw_shipping_policy_cache_context', array( '\\ChileShippingPro\\Commercial_Policy', 'cache_context' ) );
        add_filter( 'woocommerce_package_rates', array( '\\ChileShippingPro\\Commercial_Policy', 'deduplicate_unified' ), 100 );
        add_filter( 'woocommerce_shipping_methods', array( __CLASS__, 'method' ), 21 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'checkout_assets' ), 90 );
    }

    public static function checkout_assets() {
        if ( ! wp_script_is( 'chileshippingfw-checkout', 'enqueued' ) || ! wp_script_is( 'chileshippingpro-checkout', 'enqueued' ) ) {
            return;
        }
        $file = 'includes/compatibility/assets/pro-checkout.js';
        $script = wp_scripts()->registered['chileshippingpro-checkout'];
        $script->src = CHILESHIPPINGFW_URL . $file;
        $script->ver = substr( hash_file( 'sha256', CHILESHIPPINGFW_PATH . $file ), 0, 16 );
        // The PRO script keeps its settings and loads after the Blocks address owner.
        $script->deps[] = 'chileshippingfw-checkout';
    }

    public static function method( $methods ) {
        $original = $methods[ Shipping_Policy::METHOD ] ?? '';
        if ( ! is_string( $original ) || self::LEGACY_PRO !== ltrim( $original, '\\' )
            || ! class_exists( '\\WC_Shipping_Method' ) ) {
            return $methods;
        }
        require_once __DIR__ . '/compatibility/class-csp-legacy-pro-method.php';
        $methods[ Shipping_Policy::METHOD ] = self::BRIDGED_PRO;
        return $methods;
    }

    public static function notice() {
        if ( current_user_can( 'manage_woocommerce' ) ) {
            echo '<div class="notice notice-warning"><p>';
            esc_html_e( 'La edición de PRO no coincide con el perfil de compatibilidad tributaria verificado. Revisa la transición y coordina los paquetes antes de aplicar un cambio de cobro.', 'chile-shipping-for-woocommerce' );
            echo '</p></div>';
        }
    }
}
