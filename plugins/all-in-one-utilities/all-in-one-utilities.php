<?php
/**
 * Plugin Name:       All-in-One Utilities
 * Plugin URI:        https://wordtenance.com/plugins/all-in-one-utilities
 * Description:       A focused, extensible WordPress utilities toolkit from WordTenance. Username updater, default featured image, and more.
 * Version:           2.2.1
 * Requires at least: 6.6
 * Requires PHP:      7.2
 * Author:            WordTenance
 * Author URI:        https://wordtenance.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * WC tested up to:   11.3
 * Text Domain:       all-in-one-utilities
 * Domain Path:       /languages
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AIOU_VERSION', '2.2.1' );
define( 'AIOU_FILE', __FILE__ );
define( 'AIOU_PATH', plugin_dir_path( __FILE__ ) );
define( 'AIOU_URL', plugin_dir_url( __FILE__ ) );

// Prefer Composer's autoloader; fall back to the minimal PSR-4 loader so the
// plugin still runs on a checkout where `composer install` hasn't been run.
if ( file_exists( AIOU_PATH . 'vendor/autoload.php' ) ) {
	require_once AIOU_PATH . 'vendor/autoload.php';
} else {
	require_once AIOU_PATH . 'src/autoload.php';
}

require_once AIOU_PATH . 'src/functions.php';

register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

/*
 * Random Content (WordPress 7.2+): hooked at load, not when modules boot on
 * `init`, because core may read this filter earlier. It only reads the
 * saved setting; see Modules\RandomContent\Feature.
 */
add_filter( 'wp_enable_random_content_redirect', array( \WordTenance\AllInOneUtilities\Modules\RandomContent\Feature::class, 'filter_enabled' ) );

/*
 * Declare compatibility with WooCommerce's High-Performance Order Storage
 * and the Cart and Checkout blocks. Free's only WooCommerce feature
 * (Country States) just adds address states through WooCommerce's own
 * filters, so it works with both. Guarded so Free runs without WooCommerce.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AIOU_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', AIOU_FILE, true );
		}
	}
);

/*
 * Boot on `init` (priority 0), not `plugins_loaded`: modules register their
 * settings with translated labels as they boot, and since WordPress 6.7
 * translating before `init` triggers a "_load_textdomain_just_in_time was
 * called incorrectly" notice. Priority 0 keeps every module's own `init`
 * (default priority 10), `wp_loaded`, and later hooks firing as before.
 * Pro/Woo/Tools still add their modules from their own main files, via
 * the `aiou_register_modules` filter, long before this runs.
 */
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'all-in-one-utilities', false, dirname( plugin_basename( AIOU_FILE ) ) . '/languages' );
		Plugin::instance()->boot();
	},
	0
);
