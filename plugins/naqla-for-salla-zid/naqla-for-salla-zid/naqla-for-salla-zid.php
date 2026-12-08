<?php
/**
 * Plugin Name:       Naqla Store Migrator for Salla and Zid
 * Plugin URI:        https://ahmed-abdelhamed.com/naqla-for-salla-zid
 * Description:       Migrate Salla and Zid stores to WooCommerce from raw Excel/CSV exports: Arabic encoding repair, variable products, WebP images, HPOS orders, customers, coupons and 301 SEO redirects.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Ahmed Abdelhamed
 * Author URI:        https://ahmed-abdelhamed.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       naqla-for-salla-zid
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package NaqlaSallaZid
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NAQLA_SZ_VERSION', '1.0.0' );
define( 'NAQLA_SZ_DB_VERSION', '1.0.0' );
define( 'NAQLA_SZ_FILE', __FILE__ );
define( 'NAQLA_SZ_DIR', plugin_dir_path( __FILE__ ) );
define( 'NAQLA_SZ_URL', plugin_dir_url( __FILE__ ) );
define( 'NAQLA_SZ_BASENAME', plugin_basename( __FILE__ ) );
define( 'NAQLA_SZ_TEXT_DOMAIN', 'naqla-for-salla-zid' );
define( 'NAQLA_SZ_PLUGIN_URI', 'https://ahmed-abdelhamed.com/naqla-for-salla-zid' );

/**
 * PSR-4 Autoloader for NaqlaSallaZid namespace.
 */
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'NaqlaSallaZid\\';
		$len    = strlen( $prefix );

		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		$relative = substr( $class, $len );
		$file     = NAQLA_SZ_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Declare WooCommerce HPOS & Cart/Checkout Blocks compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', NAQLA_SZ_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', NAQLA_SZ_FILE, true );
		}
	}
);

/**
 * Activation hook.
 */
register_activation_hook(
	NAQLA_SZ_FILE,
	static function (): void {
		\NaqlaSallaZid\Core\Database::install();
		\NaqlaSallaZid\Core\Settings::ensure_defaults();
		set_transient( 'naqla_sz_activation_redirect', 1, 60 );
	}
);

/**
 * Boot plugin modules.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		\NaqlaSallaZid\Core\Plugin::instance()->boot();
	},
	15
);
