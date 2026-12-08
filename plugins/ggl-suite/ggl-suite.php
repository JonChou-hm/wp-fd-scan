<?php

/**
 * Plugin Name: GGL Suite
 * Plugin URI:  https://www.pluginbros.com/ggl-suite/
 * Description: WooCommerce GA4 ecommerce dataLayer, Google Ads purchase tracking, attribution, Consent Mode and GTM debugging tools.
 * Version:     2.0.3
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author:      PluginBros
 * Author URI:  https://www.pluginbros.com/
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ggl-suite
 * Domain Path: /languages
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( function_exists( 'pbggl_fs' ) ) {
    pbggl_fs()->set_basename( false, __FILE__ );
} else {
    /**
     * DO NOT REMOVE THIS IF, IT IS ESSENTIAL FOR THE
     * `function_exists` CALL ABOVE TO PROPERLY WORK.
     */
    if ( !function_exists( 'pbggl_fs' ) ) {
        // Create a helper function for easy SDK access.
        function pbggl_fs() {
            global $pbggl_fs;
            if ( !isset( $pbggl_fs ) ) {
                // Include Freemius SDK.
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $pbggl_fs = fs_dynamic_init( array(
                    'id'               => '29658',
                    'slug'             => 'ggl-suite',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_a703395673fdc0fed9d6f2e76b575',
                    'is_premium'       => false,
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => array(
                        'days'               => 14,
                        'is_require_payment' => false,
                    ),
                    'menu'             => array(
                        'slug'       => 'pbggl-pluginbros',
                        'first-path' => 'admin.php?page=pbggl',
                        'support'    => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $pbggl_fs;
        }

        // Init Freemius.
        pbggl_fs();
        // Signal that SDK was initiated.
        do_action( 'pbggl_fs_loaded' );
    }
    define( 'PBGGL_VERSION', '2.0.3' );
    define( 'PBGGL_MIN_WC_VERSION', '8.2' );
    define( 'PBGGL_PLUGIN_FILE', __FILE__ );
    define( 'PBGGL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'PBGGL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    require_once PBGGL_PLUGIN_DIR . 'includes/pbggl-helpers.php';
    require_once PBGGL_PLUGIN_DIR . 'includes/pbggl-uninstall.php';
    if ( function_exists( 'pbggl_fs' ) ) {
        pbggl_fs()->add_action( 'after_uninstall', 'pbggl_uninstall_cleanup' );
    }
    require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-plugin.php';
    add_action( 'before_woocommerce_init', function () {
        if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
        }
    } );
    register_activation_hook( __FILE__, function () {
        $plugin = \PBGGL\Plugin::instance();
        $plugin->local_scripts->register_rewrite();
        $plugin->audience->register_rewrite();
        $plugin->feed->register_rewrite();
        $plugin->database->install();
        $plugin->logger->install();
        if ( !wp_next_scheduled( 'pbggl_health_check' ) ) {
            wp_schedule_event( time() + 300, 'hourly', 'pbggl_health_check' );
        }
        if ( !wp_next_scheduled( 'pbggl_purge_logs' ) ) {
            wp_schedule_event( time() + 600, 'daily', 'pbggl_purge_logs' );
        }
        if ( !wp_next_scheduled( 'pbggl_feed_cron' ) ) {
            wp_schedule_event( time() + 900, 'daily', 'pbggl_feed_cron' );
        }
        if ( !wp_next_scheduled( 'pbggl_audience_cron' ) ) {
            wp_schedule_event( time() + 1200, 'daily', 'pbggl_audience_cron' );
        }
        do_action( 'pbggl_activate', $plugin );
        flush_rewrite_rules();
    } );
    register_deactivation_hook( __FILE__, function () {
        wp_clear_scheduled_hook( 'pbggl_refresh_scripts' );
        wp_clear_scheduled_hook( 'pbggl_health_check' );
        wp_clear_scheduled_hook( 'pbggl_audience_cron' );
        wp_clear_scheduled_hook( 'pbggl_feed_cron' );
        wp_clear_scheduled_hook( 'pbggl_purge_logs' );
        wp_clear_scheduled_hook( 'pbggl_server_event_retry' );
        wp_clear_scheduled_hook( 'pbggl_server_event_retry_now' );
        wp_clear_scheduled_hook( 'pbggl_free_feed_batch' );
        wp_clear_scheduled_hook( 'pbggl_free_audience_batch' );
        wp_clear_scheduled_hook( 'pbggl_catalog_scan_batch' );
        wp_clear_scheduled_hook( 'pbggl_catalog_advanced_monitor' );
        flush_rewrite_rules();
    } );
    add_action( 'plugins_loaded', function () {
        \PBGGL\Plugin::instance();
    } );
}