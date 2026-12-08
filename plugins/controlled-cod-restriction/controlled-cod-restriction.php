<?php

/*
* Plugin Name: Controlled COD Restriction
* Plugin URI:  https://wordpress.org/plugins/controlled-cod-restriction/
* Description: Custom WooCommerce COD gateway with category, order value, and customer blocking rules. Shows reason if COD unavailable.
* Version: 1.1.1
* Requires at least: 5.8
* Requires PHP: 7.4
* License:     GPLv2 or later
* License URI: https://www.gnu.org/licenses/gpl-2.0.html
* Author: Anything Makers
* Requires plugins: woocommerce
* Text-domain: controlled-cod-restriction
* WC requires at least: 8.0
* WC tested up to: 10.3
*/

if ( !function_exists( 'ccodr_fs' ) ) {
  
    function ccodr_fs() {
        global $ccodr_fs;
        if ( !isset( $ccodr_fs ) ) {
            
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
            $ccodr_fs = fs_dynamic_init( array(
                'id'               => '21089',
                'slug'             => 'controlled-cod-restriction',
                'premium_slug'     => 'controlled-cod-restriction-master',
                'type'             => 'plugin',
                'public_key'       => 'pk_396c2c9b8496e9c92b6bc28a119a0',
                'is_premium'       => false,
                'premium_suffix'   => '(Master)',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'menu'             => array(
                    'slug'    => 'controlled-cod',
                    'support' => false,
                ),
                'is_org_compliant' => true,
                'is_live'          => true,
            ) );
        }
        return $ccodr_fs;
    }

    
    ccodr_fs();
    
    do_action( 'ccodr_fs_loaded' );
}
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
define( 'CCODR_VERSION', '1.1.1' );
define( 'CCODR_PATH', plugin_dir_path( __FILE__ ) );
define( 'CCODR_URL', plugin_dir_url( __FILE__ ) );
require_once CCODR_PATH . 'inc/class-ccodr-gateway.php';
require_once CCODR_PATH . 'inc/class-ccodr-restrictions.php';
require_once CCODR_PATH . 'inc/class-ccodr-render.php';
require_once CCODR_PATH . 'inc/class-ccodr-plan-handler.php';
require_once CCODR_PATH  . 'inc/class-ccodr-ui.php';
require_once CCODR_PATH  . 'inc/class-ccodr-admin-notices.php';
require_once CCODR_PATH  . 'inc/class-ccodr-helper.php';

// Load WooCommerce Blocks integration if available.
add_action( 'woocommerce_blocks_loaded', function() {
    if ( class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
        require_once CCODR_PATH . 'inc/class-ccodr-blocks-bridge.php';
    }
});

add_action( 'wp_enqueue_scripts', 'ccodr_enqueue_front_scripts' );
function ccodr_enqueue_front_scripts() {
    if ( is_checkout() ) {
        wp_enqueue_style(
            'ccodr-checkout_styles',
            CCODR_URL . 'public/css/ccodr_checkout.css',
            '',
            CCODR_VERSION
        );
    }
}

add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables', // This is the HPOS feature flag
            __FILE__,
            true
        );
    }
});

add_action( 'admin_enqueue_scripts', 'ccodr_enqueue_admin_scripts' );
function ccodr_enqueue_admin_scripts(  $hook  ) {
    wp_enqueue_style(
        'ccodr-notice-styles',
        CCODR_URL . 'admin/css/ccodr-admin-notice.css',
        [],
        CCODR_VERSION
    );
    
    if ( strpos( $hook, 'controlled-cod' ) === false ) {
        return;
    }
    
    wp_enqueue_style(
        'select2-css',
        CCODR_URL . '/admin/css/select2.min.css',
        array(),
        '4.0.13'
    );
    
    wp_enqueue_script(
        'select2-js',
        CCODR_URL . 'admin/js/select2.min.js',
        array('jquery'),
        '4.0.13',
        true
    );
    wp_enqueue_style(
        'ccodr-ui-styles',
        CCODR_URL . 'admin/css/ccodr-admin.css',
        [],
        CCODR_VERSION
    );
    wp_enqueue_script(
        'ccodr-admin.js',
        CCODR_URL . 'admin/js/ccodr-admin.js',
        array('jquery'),
        CCODR_VERSION,
        true
    );
}

register_activation_hook( __FILE__, function () {
    if ( !get_option( 'ccodr_install_date' ) ) {
        update_option( 'ccodr_install_date', time() );
    }
} );

add_action( 'wp_ajax_ccodr_remind_later', function () {
    update_option( 'ccodr_review_remind_later', time() + 4 * DAY_IN_SECONDS );
    wp_die();
} );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
    $settings_url = admin_url( 'admin.php?page=controlled-cod' );
    $settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'controlled-cod-restriction' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
} );

add_action( 'wp_ajax_ccodr_dismiss_review_notice', function () {
    update_option( 'ccodr_review_dismissed', true );
    wp_die();
} );

