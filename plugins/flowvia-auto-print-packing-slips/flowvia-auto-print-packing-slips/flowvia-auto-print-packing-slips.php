<?php
/**
 * Plugin Name:          Flowvia Auto Print – Packing Slips
 * Plugin URI:           https://flowvia.dk/auto-print-pro-packing-slips/
 * Description:          Prints a packing slip automatically when a WooCommerce order reaches Processing, on an A4 printer that prints by email (e.g. Epson Connect). No PC or print client needed.
 * Version:              1.0.9
 * Requires at least:    6.5
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * Author:               flowvia
 * Author URI:           https://flowvia.dk
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          flowvia-auto-print-packing-slips
 * WC requires at least: 8.0
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

// Keep this file PHP 5.6-parsable so the version check below can run on old hosts.

defined( 'ABSPATH' ) || exit;

define( 'FLOWVIA_AUTO_PRINT_PACKING_SLIPS_VERSION', '1.0.9' );
define( 'FLOWVIA_AUTO_PRINT_PACKING_SLIPS_FILE', __FILE__ );
define( 'FLOWVIA_AUTO_PRINT_PACKING_SLIPS_MIN_PHP', '8.1' );

if ( version_compare( PHP_VERSION, FLOWVIA_AUTO_PRINT_PACKING_SLIPS_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: plugin name, 2: required PHP version, 3: current PHP version */
						__( '%1$s requires PHP %2$s or newer. You are running %3$s.', 'flowvia-auto-print-packing-slips' ),
						'Flowvia Auto Print – Packing Slips',
						FLOWVIA_AUTO_PRINT_PACKING_SLIPS_MIN_PHP,
						PHP_VERSION
					)
				)
			);
		}
	);
	return;
}

require_once __DIR__ . '/src/Framework/Autoloader.php';
\Flowvia\AutoPrintPackingSlips\Framework\Autoloader::register( 'Flowvia\\AutoPrintPackingSlips\\', __DIR__ . '/src/' );

register_activation_hook( __FILE__, array( \Flowvia\AutoPrintPackingSlips\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Flowvia\AutoPrintPackingSlips\Plugin::class, 'deactivate' ) );
add_action( 'plugins_loaded', array( \Flowvia\AutoPrintPackingSlips\Plugin::class, 'boot' ) );

/**
 * Global accessor, e.g. flowvia_auto_print_packing_slips()->logger()->info( '...' ).
 *
 * @return \Flowvia\AutoPrintPackingSlips\Plugin
 */
function flowvia_auto_print_packing_slips() {
	return \Flowvia\AutoPrintPackingSlips\Plugin::instance();
}
