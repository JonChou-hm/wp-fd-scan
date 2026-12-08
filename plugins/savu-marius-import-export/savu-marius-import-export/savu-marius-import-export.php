<?php
/**
 * Plugin Name:          Savu Marius CSV & Excel Import Export
 * Description:          Import and export WooCommerce products (simple and variable) with any CSV or Excel file: drag & drop column mapping, a safe preview, undo and background processing.
 * Version:              1.0.1
 * Author:               Savu Marius
 * Author URI:           https://savu-marius.ro/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least:    6.4
 * Requires PHP:         8.0
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * Text Domain:          savu-marius-import-export
 *
 * @package SavuMarius\ImportExport
 */

defined( 'ABSPATH' ) || exit;

define( 'SMIE_VERSION', '1.0.1' );

if ( ! is_file( __DIR__ . '/vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			// Doar pe ecranul Plugins, unde se rezolvă problema.
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Savu Marius CSV & Excel Import Export is incomplete: the vendor/ folder is missing. Run “composer install” or install the distribution zip.', 'savu-marius-import-export' ) . '</p></div>';
		}
	);
	return;
}
require_once __DIR__ . '/vendor/autoload.php';

register_activation_hook( __FILE__, array( \SavuMarius\ImportExport\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \SavuMarius\ImportExport\Jobs\Cleanup::class, 'unschedule' ) );

// Compatibilitate cu HPOS (High-Performance Order Storage): plugin-ul nu atinge comenzile.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		\SavuMarius\ImportExport\Plugin::boot( __FILE__ );
	}
);
