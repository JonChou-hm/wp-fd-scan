<?php
/**
 * Plugin Name:       Tablewright Database Manager
 * Plugin URI:        https://amazingplugins.com/plugins/tablewright-database-manager/
 * Description:       See what is making your database big, which plugin or theme owns it, and what is safe to do about it.
 * Version:           0.16.5
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            AmazingPlugins
 * Author URI:        https://amazingplugins.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tablewright-database-manager
 *
 * @package Tablewright\DatabaseManager
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'TABLEWRIGHT_DM_VERSION', '0.16.5' );
define( 'TABLEWRIGHT_DM_FILE', __FILE__ );
// WooCommerce asks every plugin whether it works with custom order tables. This one only uses WooCommerce's own order functions.
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
// Version of the public hooks that add-ons use. Goes up only when a hook changes in a way that breaks add-ons.
define( 'TABLEWRIGHT_DM_API', 1 );

// Classes load from src/ by their namespace (PSR-4). No Composer at run time, so nothing from vendor/ ships.
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Tablewright\\DatabaseManager\\';
		if ( str_starts_with( $class_name, $prefix ) ) {
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
			}
		}
	}
);

register_activation_hook( __FILE__, array( \Tablewright\DatabaseManager\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Tablewright\DatabaseManager\Plugin::class, 'deactivate' ) );
Tablewright\DatabaseManager\Plugin::boot();
