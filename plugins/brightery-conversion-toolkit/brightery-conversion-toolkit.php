<?php
/**
 * Plugin Name: Brightery Conversion Toolkit for WooCommerce
 * Description: All-in-one conversion optimization toolkit for WooCommerce stores.
 * Version: 0.1.1
 * Author: Brightery.com
 * Author URI: https://www.brightery.com/en/
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: brightery-conversion-toolkit
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 6.0
 * WC tested up to: 10.5
 * Tested up to: 6.9
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'BRIGHTERY_CONVERSION_TOOLKIT_VERSION' ) ) {
    define( 'BRIGHTERY_CONVERSION_TOOLKIT_VERSION', '0.1.1' );
}

if ( ! defined( 'BRIGHTERY_CONVERSION_TOOLKIT_FILE' ) ) {
    define( 'BRIGHTERY_CONVERSION_TOOLKIT_FILE', __FILE__ );
}

if ( ! defined( 'BRIGHTERY_CONVERSION_TOOLKIT_PATH' ) ) {
    define( 'BRIGHTERY_CONVERSION_TOOLKIT_PATH', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'BRIGHTERY_CONVERSION_TOOLKIT_URL' ) ) {
    define( 'BRIGHTERY_CONVERSION_TOOLKIT_URL', plugin_dir_url( __FILE__ ) );
}

require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/class-brightery-conversion-toolkit.php';

Brightery_Conversion_Toolkit::instance();
