<?php
/**
 * Plugin Name:       Nexoy Order Tracker for WooCommerce
 * Plugin URI:        https://thenexoy.com/
 * Description:       A premium, high-performance order tracking system for WooCommerce. Allow customers to track their orders via a luxury timeline UI using their Order ID and Email/Phone.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * WC tested up to:   11.0
 * Author:            The Nexoy
 * Author URI:        https://thenexoy.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nexoy-order-tracker-for-woocommerce
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define Plugin Constants
define( 'NEXOY_OT_VERSION', '1.1.0' );
define( 'NEXOY_OT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEXOY_OT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare compatibility with WooCommerce HPOS and Cart/Checkout blocks.
 */
add_action( 'before_woocommerce_init', 'nexoy_ot_declare_wc_compatibility' );

function nexoy_ot_declare_wc_compatibility() {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
}

/**
 * Initialize and include core plugin files
 */
function nexoy_ot_init_plugin() {
    // Check if WooCommerce is active
    if ( ! class_exists( 'WooCommerce' ) ) {
        return;
    }

    require_once NEXOY_OT_PLUGIN_DIR . 'includes/admin-settings.php';
    require_once NEXOY_OT_PLUGIN_DIR . 'includes/order-meta.php';
    require_once NEXOY_OT_PLUGIN_DIR . 'includes/ajax-handler.php';
    require_once NEXOY_OT_PLUGIN_DIR . 'includes/frontend-shortcode.php';
}
// Priority 99 ensures WooCommerce loads before our plugin
add_action( 'plugins_loaded', 'nexoy_ot_init_plugin', 99 );

/**
 * Register frontend assets. They are enqueued only where the tracker is shown.
 */
function nexoy_ot_register_scripts() {
    wp_register_style( 'nexoy-ot-style', NEXOY_OT_PLUGIN_URL . 'assets/css/style.css', array(), NEXOY_OT_VERSION );
    wp_register_script( 'nexoy-ot-script', NEXOY_OT_PLUGIN_URL . 'assets/js/script.js', array( 'jquery' ), NEXOY_OT_VERSION, true );

    wp_localize_script( 'nexoy-ot-script', 'nexoy_ot_params', array(
        'ajax_url' => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( 'nexoy_ot_search_nonce' ),
        'i18n'     => array(
            'fetching'     => __( 'Fetching order details...', 'nexoy-order-tracker-for-woocommerce' ),
            'conn_error'   => __( 'Connection error. Please try again.', 'nexoy-order-tracker-for-woocommerce' ),
            'carrier'      => __( 'Carrier:', 'nexoy-order-tracker-for-woocommerce' ),
            'track_order'  => __( 'Track Order', 'nexoy-order-tracker-for-woocommerce' ),
            'current'      => __( 'Current status:', 'nexoy-order-tracker-for-woocommerce' ),
            /* translators: %s: order status name */
            'updated_to'   => __( 'Your order has been updated to %s.', 'nexoy-order-tracker-for-woocommerce' ),
        ),
    ) );

    // Load early on regular pages that contain the shortcode (avoids a flash of unstyled content)
    if ( is_singular() ) {
        $post = get_post();
        if ( $post && has_shortcode( $post->post_content, 'nexoy_order_tracker' ) ) {
            nexoy_ot_enqueue_assets();
        }
    }
}
add_action( 'wp_enqueue_scripts', 'nexoy_ot_register_scripts' );

/**
 * Enqueue frontend assets (also called from the shortcode, for page builders).
 */
function nexoy_ot_enqueue_assets() {
    wp_enqueue_style( 'nexoy-ot-style' );
    wp_enqueue_script( 'nexoy-ot-script' );
}


/**
 * Add Settings link to the plugins page
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'nexoy_ot_add_settings_link' );

function nexoy_ot_add_settings_link( $links ) {
    $settings_url  = admin_url( 'admin.php?page=nexoy-order-tracker' );
    $settings_link = '<a href="' . esc_url( $settings_url ) . '" style="font-weight: bold; color: #2271b1;">' . esc_html__( 'Settings', 'nexoy-order-tracker-for-woocommerce' ) . '</a>';

    array_unshift( $links, $settings_link );

    return $links;
}
