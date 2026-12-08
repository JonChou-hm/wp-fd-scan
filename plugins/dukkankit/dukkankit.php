<?php

/**
 * Plugin Name: DükkanKit
 * Plugin URI:  https://dukkankit.com
 * Description: Essential WooCommerce tools for merchants selling in Türkiye.
 * Version:     0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Requires Plugins: woocommerce
 * Author:      Ahmet Özdemir
 * Text Domain: dukkankit
 * Domain Path: /languages
 * WC requires at least: 10.9
 * WC tested up to: 11.0
 * License:     GPL-2.0-or-later
 *
 * @package DukkanKit
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'dk_freemius' ) ) {
    dk_freemius()->set_basename( true, __FILE__ );
} elseif ( function_exists( 'wtt_freemius' ) ) {
    // Reuse the existing licensed product during a cross-name replacement.
    /** @return Freemius */
    function dk_freemius() {
        // @phpstan-ignore function.notFound (The guarded legacy plugin defines this accessor.)
        return wtt_freemius();
    }

    wtt_freemius()->set_basename( true, __FILE__ );
} elseif ( function_exists( 'dukkankit_freemius' ) ) {
    // Reuse the accessor shipped by the initial DükkanKit source.
    /** @return Freemius */
    function dk_freemius() {
        return dukkankit_freemius();
    }

    dukkankit_freemius()->set_basename( false, __FILE__ );
} else {
    // Keep the nested guard: Freemius requires conditional accessor declaration.
    // @phpstan-ignore booleanNot.alwaysTrue (Freemius requires this nested guard for replacement.)
    if ( !function_exists( 'dk_freemius' ) ) {
        /**
         * Return the Freemius SDK instance for this product.
         *
         * @return Freemius
         */
        function dk_freemius() {
            global $dk_freemius;
            if ( !isset( $dk_freemius ) ) {
                require_once __DIR__ . '/vendor/freemius/start.php';
                $dk_freemius = fs_dynamic_init( array(
                    'id'               => '37777',
                    'slug'             => 'dukkankit',
                    'premium_slug'     => 'dukkan-kit-pro',
                    'premium_suffix'   => '(Pro)',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_c5d5c7cc316b078a48b8dd8c11f11',
                    'is_premium'       => false,
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'anonymous_mode'   => true,
                    'trial'            => array(
                        'days'               => 3,
                        'is_require_payment' => true,
                    ),
                    'menu'             => array(
                        'slug'           => 'dukkankit',
                        'override_exact' => true,
                        'support'        => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $dk_freemius;
        }

        /** @return Freemius */
        function dukkankit_freemius() {
            return dk_freemius();
        }

        /**
         * Return the canonical DükkanKit settings URL after Freemius onboarding.
         */
        function dk_freemius_settings_url() : string {
            return admin_url( 'admin.php?page=dukkankit' );
        }

        dk_freemius();
        dk_freemius()->add_filter( 'plugin_icon', static fn(): string => __DIR__ . '/vendor/freemius/assets/img/dukkankit.png' );
        do_action( 'dk_freemius_loaded' );
        dk_freemius()->add_filter( 'connect_url', 'dk_freemius_settings_url' );
        dk_freemius()->add_filter( 'after_skip_url', 'dk_freemius_settings_url' );
        dk_freemius()->add_filter( 'after_connect_url', 'dk_freemius_settings_url' );
        dk_freemius()->add_filter( 'after_pending_connect_url', 'dk_freemius_settings_url' );
    }
    define( 'DUKKANKIT_VERSION', '0.1.0' );
    define( 'DUKKANKIT_PLUGIN_FILE', __FILE__ );
    $dukkankit_autoloader = __DIR__ . '/vendor/autoload.php';
    if ( file_exists( $dukkankit_autoloader ) ) {
        require_once $dukkankit_autoloader;
        DukkanKit\Plugin::boot();
    }
}