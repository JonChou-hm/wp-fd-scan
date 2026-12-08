<?php
/**
 * Plugin Name: Chile Shipping
 * Plugin URI: https://craftart.cl/
 * Description: Configure WooCommerce shipping rates for Chile by commune and courier.
 * Version: 1.7.0
 * Author: CraftArt
 * Text Domain: chile-shipping-for-woocommerce
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * WC requires at least: 8.9
 * WC tested up to: 10.8
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'CHILESHIPPINGFW_VERSION', '1.7.0' );
define( 'CHILESHIPPINGFW_FILE', __FILE__ );
define( 'CHILESHIPPINGFW_PATH', plugin_dir_path( __FILE__ ) );
define( 'CHILESHIPPINGFW_URL', plugin_dir_url( __FILE__ ) );
define( 'CHILESHIPPINGFW_BASENAME', plugin_basename( __FILE__ ) );

require_once CHILESHIPPINGFW_PATH . 'includes/craftart-suite/class-craftart-suite-ui.php';
require_once CHILESHIPPINGFW_PATH . 'includes/class-csp-plugin.php';

function chileshippingfw_bootstrap() {
    return \ChileShippingFW\Plugin::instance();
}

if ( ! function_exists( 'chileshippingfw' ) ) {
    /**
     * Returns the main Chile Shipping plugin instance.
     *
     * @return \ChileShippingFW\Plugin
     */
    function chileshippingfw() {
        return chileshippingfw_bootstrap();
    }
}

chileshippingfw_bootstrap();
