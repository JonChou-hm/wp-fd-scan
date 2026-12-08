<?php
/**
 * Plugin Name: Fidras by CatalystIQ - Your Growth Partner
 * Description: AI-powered e-commerce analytics, marketing automation, and customer insights for WooCommerce.
 * Version: 1.0.6
 * Author: CatalystIQ
 * Author URI: https://catalystiq.ae
 * Text Domain: fidras-by-catalystiq
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 5.0
 * WC tested up to: 9.0
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants
define( 'FIDRAS_BY_CIQ_VERSION', '1.0.6' );
define( 'FIDRAS_BY_CIQ_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FIDRAS_BY_CIQ_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FIDRAS_BY_CIQ_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'FIDRAS_BY_CIQ_SERVER_URL', 'https://fidras-wordpress-4on9.onrender.com' );

/**
 * Check if WooCommerce is active
 */
function fidras_by_ciq_check_woocommerce() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="error"><p>' . esc_html__( 'Fidras by CatalystIQ requires WooCommerce to be installed and active.', 'fidras-by-catalystiq' ) . '</p></div>';
        } );
        return false;
    }
    return true;
}

/**
 * Plugin activation
 */
function fidras_by_ciq_activate() {
    if ( ! fidras_by_ciq_check_woocommerce() ) {
        deactivate_plugins( FIDRAS_BY_CIQ_PLUGIN_BASENAME );
        wp_die( esc_html__( 'Fidras by CatalystIQ requires WooCommerce to be installed and active.', 'fidras-by-catalystiq' ) );
    }

    // Generate webhook secret if not set
    if ( ! get_option( 'fidras_by_ciq_webhook_secret' ) ) {
        update_option( 'fidras_by_ciq_webhook_secret', wp_generate_password( 32, false ), false );
    }

    // Schedule cart abandonment cron
    if ( ! wp_next_scheduled( 'fidras_by_ciq_check_abandoned_carts' ) ) {
        wp_schedule_event( time(), 'hourly', 'fidras_by_ciq_check_abandoned_carts' );
    }
}
register_activation_hook( __FILE__, 'fidras_by_ciq_activate' );

/**
 * Plugin deactivation
 */
function fidras_by_ciq_deactivate() {
    // Clear scheduled events
    wp_clear_scheduled_hook( 'fidras_by_ciq_check_abandoned_carts' );

    // Notify Fidras server of disconnection
    $auth_token = get_option( 'fidras_by_ciq_auth_token', '' );

    if ( $auth_token ) {
        wp_remote_post( FIDRAS_BY_CIQ_SERVER_URL . '/api/wc/disconnect', array(
            'timeout' => 10,
            'headers' => array(
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $auth_token,
            ),
            'body' => wp_json_encode( array(
                'storeUrl' => get_site_url(),
            ) ),
        ) );
    }
}
register_deactivation_hook( __FILE__, 'fidras_by_ciq_deactivate' );

/**
 * Initialize plugin
 */
function fidras_by_ciq_init() {
    if ( ! fidras_by_ciq_check_woocommerce() ) {
        return;
    }

    // Load includes
    require_once FIDRAS_BY_CIQ_PLUGIN_DIR . 'includes/class-fidras-by-ciq-admin.php';
    require_once FIDRAS_BY_CIQ_PLUGIN_DIR . 'includes/class-fidras-by-ciq-api.php';
    require_once FIDRAS_BY_CIQ_PLUGIN_DIR . 'includes/class-fidras-by-ciq-webhooks.php';
    require_once FIDRAS_BY_CIQ_PLUGIN_DIR . 'includes/class-fidras-by-ciq-cart-tracker.php';

    // Initialize components
    new Fidras_By_CIQ_Admin();
    new Fidras_By_CIQ_API();
    new Fidras_By_CIQ_Webhooks();
    new Fidras_By_CIQ_Cart_Tracker();
}
add_action( 'plugins_loaded', 'fidras_by_ciq_init' );

/**
 * Enqueue admin assets
 */
function fidras_by_ciq_admin_assets( $hook ) {
    if ( false === strpos( $hook, 'fidras-by-ciq' ) ) {
        return;
    }

    wp_enqueue_style(
        'fidras-by-ciq-admin',
        FIDRAS_BY_CIQ_PLUGIN_URL . 'assets/css/admin.css',
        array(),
        FIDRAS_BY_CIQ_VERSION
    );

    wp_enqueue_script(
        'fidras-by-ciq-admin',
        FIDRAS_BY_CIQ_PLUGIN_URL . 'assets/js/admin.js',
        array( 'jquery' ),
        FIDRAS_BY_CIQ_VERSION,
        true
    );

    wp_localize_script( 'fidras-by-ciq-admin', 'fidras_by_ciq_admin', array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'fidras_by_ciq_admin_nonce' ),
    ) );
}
add_action( 'admin_enqueue_scripts', 'fidras_by_ciq_admin_assets' );
