<?php

/**
 * Plugin Name:       LakesideDigital Lowest Price 30 Days & Price History for Online Shops
 * Plugin URI:        https://wordpress.org/plugins/lakesidedigital-lowest-price-30-days/
 * Description:       Records every price change and shows the lowest price of the last 30 days next to discounted products, as the EU Omnibus Directive requires.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Lakeside Digital
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lakesidedigital-lowest-price-30-days
 * WC requires at least: 8.0
 * WC tested up to:   11.2
 *
 * @package LowestPrice30Days
 */
defined( 'ABSPATH' ) || exit;
define( 'LDLP_VERSION', '1.0.0' );
define( 'LDLP_FILE', __FILE__ );
define( 'LDLP_DIR', plugin_dir_path( __FILE__ ) );
if ( !function_exists( 'ldlp_fs' ) ) {
    /**
     * Freemius SDK instance.
     *
     * @return Freemius
     */
    function ldlp_fs() {
        global $ldlp_fs;
        if ( !isset( $ldlp_fs ) ) {
            require_once LDLP_DIR . 'vendor/freemius/start.php';
            $ldlp_fs = fs_dynamic_init( array(
                'id'               => '47668',
                'public_key'       => 'pk_3d42108ff1b503327e30d8b3c1bec',
                'slug'             => 'lakesidedigital-lowest-price-30-days',
                'premium_slug'     => 'lakesidedigital-lowest-price-30-days-premium',
                'type'             => 'plugin',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'slug'    => 'ldlp-price-history',
                    'support' => false,
                    'parent'  => array(
                        'slug' => 'woocommerce',
                    ),
                ),
                'is_live'          => true,
            ) );
        }
        return $ldlp_fs;
    }

    ldlp_fs();
    do_action( 'ldlp_fs_loaded' );
}
require_once LDLP_DIR . 'includes/class-ldlp-history.php';
require_once LDLP_DIR . 'includes/class-ldlp-settings.php';
require_once LDLP_DIR . 'includes/class-ldlp-display.php';
require_once LDLP_DIR . 'includes/class-ldlp-admin.php';
require_once LDLP_DIR . 'includes/class-ldlp-uninstall.php';
ldlp_fs()->add_action( 'after_uninstall', array('LDLP_Uninstall', 'cleanup') );
/**
 * Declare compatibility with WooCommerce features (HPOS, cart/checkout blocks).
 */
function ldlp_declare_wc_compatibility() {
    if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
}

add_action( 'before_woocommerce_init', 'ldlp_declare_wc_compatibility' );
/**
 * Create the history table and record the current prices.
 */
function ldlp_activate() {
    LDLP_History::install();
    LDLP_History::schedule_seed();
}

register_activation_hook( __FILE__, 'ldlp_activate' );
/**
 * Remove scheduled events.
 */
function ldlp_deactivate() {
    wp_clear_scheduled_hook( LDLP_History::SEED_HOOK );
    wp_clear_scheduled_hook( LDLP_History::PRUNE_HOOK );
}

register_deactivation_hook( __FILE__, 'ldlp_deactivate' );
/**
 * Boot the plugin once all plugins are loaded and WooCommerce is available.
 */
function ldlp_init() {
    if ( !class_exists( 'WooCommerce' ) ) {
        return;
    }
    LDLP_History::init();
    LDLP_Settings::init();
    LDLP_Display::init();
    LDLP_Admin::init();
    // ldlp-premium-end.
}

add_action( 'plugins_loaded', 'ldlp_init' );