<?php
/**
 * Plugin Name: CatCode Merchant Image Audit for WooCommerce
 * Plugin URI: https://catcode.com.ua/modules/catcode-merchant-image-audit-for-woocommerce/
 * Description: Finds every product image smaller than 500×500 px — the minimum Google Merchant Center enforces from 31 January 2027 — shows whether a larger original already sits in the media library or in the product gallery, and exports the list to CSV.
 * Version: 1.0.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: CatCode
 * Author URI: https://catcode.com.ua
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: catcode-merchant-image-audit-for-woocommerce
 * Domain Path: /languages
 * WC requires at least: 7.0
 * WC tested up to: 11.2
 *
 * @package CatcodeMia
 */

defined( 'ABSPATH' ) || exit;


if ( defined( 'CATCODE_MIA_FILE' ) ) {
	// Another copy of the plugin in a different folder is already loaded:
	// keep that one running and stay idle instead of declaring the same classes twice.
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Merchant Image Audit is installed twice, in two different folders. Only one copy runs; deactivate and delete the other one.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p></div>';
		}
	);
	return;
}

define( 'CATCODE_MIA_VERSION', '1.0.1' );
define( 'CATCODE_MIA_FILE', __FILE__ );
define( 'CATCODE_MIA_DIR', plugin_dir_path( __FILE__ ) );
define( 'CATCODE_MIA_URL', plugin_dir_url( __FILE__ ) );
define( 'CATCODE_MIA_BASENAME', plugin_basename( __FILE__ ) );

foreach (
	array(
		'includes/Core/Settings.php',
		'includes/Core/Installer.php',
		'includes/Core/Inspector.php',
		'includes/Core/Store.php',
		'includes/Core/Scanner.php',
		'includes/Core/Csv.php',
		'includes/Core/Gla.php',
		'includes/Admin/Page.php',
		'includes/Admin/ProductUi.php',
		'includes/Core/Cli.php',
		'includes/Core/Plugin.php',
	) as $catcode_mia_inc
) {
	require_once CATCODE_MIA_DIR . $catcode_mia_inc;
}
unset( $catcode_mia_inc );


register_activation_hook(
	__FILE__,
	static function () {
		\CatcodeMia\Core\Installer::activate();
	}
);
register_deactivation_hook(
	__FILE__,
	static function () {
		\CatcodeMia\Core\Installer::deactivate();
	}
);

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		\CatcodeMia\Core\Plugin::instance()->boot();
	}
);
