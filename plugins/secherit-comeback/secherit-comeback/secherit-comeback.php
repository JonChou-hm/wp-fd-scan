<?php
/**
 * Plugin Name: Secherit Comeback – Win Back Customers for WooCommerce
 * Plugin URI: https://secherit.dk/product/secherit-comeback-premium/
 * Description: See which customers are about to stop buying, based on each customer's own buying rhythm, and win them back with a personal email and a one-time coupon.
 * Version: 1.1.2
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Secherit
 * Author URI: https://secherit.dk/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: secherit-comeback
 * Domain Path: /languages
 * WC requires at least: 8.0
 * WC tested up to: 11.3
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'COMEBACK_VERSION', '1.1.2' );
define( 'COMEBACK_FILE', __FILE__ );
define( 'COMEBACK_DIR', plugin_dir_path( __FILE__ ) );
define( 'COMEBACK_URL', plugin_dir_url( __FILE__ ) );

require_once COMEBACK_DIR . 'includes/class-comeback-store.php';
require_once COMEBACK_DIR . 'includes/class-comeback-mailer.php';
require_once COMEBACK_DIR . 'includes/class-comeback-admin.php';
require_once COMEBACK_DIR . 'includes/class-comeback-privacy.php';
require_once COMEBACK_DIR . 'includes/class-comeback-feedback.php';

// Declare compatibility with WooCommerce High-Performance Order Storage.
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', COMEBACK_FILE, true );
    }
} );

register_activation_hook( __FILE__, array( 'Comeback_Store', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Comeback_Store', 'deactivate' ) );

/**
 * Bundled translations (Danish). A translation from WordPress.org, when there is one, is used first.
 */
add_action( 'init', function () {
    if ( is_readable( WP_LANG_DIR . '/plugins/secherit-comeback-' . determine_locale() . '.mo' ) ) { return; }
    $mo = COMEBACK_DIR . 'languages/secherit-comeback-' . determine_locale() . '.mo';
    if ( is_readable( $mo ) ) { load_textdomain( 'secherit-comeback', $mo ); }
}, 1 );

add_action( 'plugins_loaded', function () {
    if ( is_admin() ) { Comeback_Feedback::init(); }
    if ( ! class_exists( 'WooCommerce' ) ) { return; }
    Comeback_Store::init();
    Comeback_Mailer::init();
    Comeback_Privacy::init();
    if ( is_admin() ) { Comeback_Admin::init(); }
} );
