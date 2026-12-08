<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly.
}

/**
 * Plugin Name: Ecrypt Payment Gateway for WooCommerce
 * Description: Ecrypt Payment Gateway accepting Credit Card payments for WooCommerce orders.
 * Author: Ecrypt Payments
 * Author URI: https://www.ecrypt.com/
 * Plugin URI: https://woo.com/products/
 * Version: 1.1.7
 * Text-domain: ecrypt
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * @package WooEcryptCore
 */

// Useful global constants.
define( 'WOO_ECRYPT_CORE_VERSION', '1.1.7' );
define( 'WOO_ECRYPT_CORE_OPTION', 'woo_ecrypt_core_version' );
define( 'WOO_ECRYPT_CORE_URL', plugin_dir_url( __FILE__ ) );
define( 'WOO_ECRYPT_CORE_PATH', plugin_dir_path( __FILE__ ) );
define( 'WOO_ECRYPT_CORE_INC', WOO_ECRYPT_CORE_PATH . 'includes/' );
define( 'WOO_ECRYPT_PLUGIN_BASE', plugin_basename( __FILE__ ) );

// Require Composer autoloader if it exists.
if ( file_exists( WOO_ECRYPT_CORE_PATH . '/vendor/autoload.php' ) ) {
  require_once WOO_ECRYPT_CORE_PATH . 'vendor/autoload.php';
}

//include the files
require_once WOO_ECRYPT_CORE_INC . 'functions/ecrypt-payment-gateway-core-init.php';

// Bootstrap.
WooEcryptCore\Core\setup();

