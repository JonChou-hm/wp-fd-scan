<?php
/**
 * Plugin Name:       BajBulk Catalog Editor
 * Plugin URI:        https://wbplugins.netlify.app/
 * Description:       Fast and reliable bulk editor for WooCommerce products. Bulk edit titles, prices, stock, manage categories, duplicate products, and import/export CSV files.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Tested up to:      7.0
 * Requires PHP:      7.4
 * Author:            Bajtimes
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bajbulk-catalog-editor
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:      9.5
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin constants.
 */
if ( ! defined( 'BAJBULK_VERSION' ) ) {
	define( 'BAJBULK_VERSION', '1.0.0' );
}
if ( ! defined( 'BAJBULK_PLUGIN_FILE' ) ) {
	define( 'BAJBULK_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'BAJBULK_PLUGIN_DIR' ) ) {
	define( 'BAJBULK_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'BAJBULK_PLUGIN_URL' ) ) {
	define( 'BAJBULK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'BAJBULK_PLUGIN_BASENAME' ) ) {
	define( 'BAJBULK_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

/**
 * Declare HPOS and Cart/Checkout Blocks compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Check if WooCommerce is active.
 *
 * @return bool
 */
if ( ! function_exists( 'bajbulk_is_woocommerce_active' ) ) {
	function bajbulk_is_woocommerce_active() {
		if ( class_exists( 'WooCommerce' ) || defined( 'WC_PLUGIN_FILE' ) ) {
			return true;
		}
		$active_plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active_plugins = array_merge( $active_plugins, array_keys( get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return in_array( 'woocommerce/woocommerce.php', $active_plugins, true );
	}
}

/**
 * Show notice if WooCommerce is missing.
 */
if ( ! function_exists( 'bajbulk_woocommerce_missing_notice' ) ) {
	function bajbulk_woocommerce_missing_notice() {
		?>
		<div class="notice notice-error">
			<p>
				<?php
				printf(
					/* translators: 1: Plugin Name, 2: WooCommerce */
					esc_html__( '%1$s requires %2$s to be installed and activated.', 'bajbulk-catalog-editor' ),
					'<strong>' . esc_html__( 'BajBulk Catalog Editor', 'bajbulk-catalog-editor' ) . '</strong>',
					'<strong>' . esc_html__( 'WooCommerce', 'bajbulk-catalog-editor' ) . '</strong>'
				);
				?>
			</p>
		</div>
		<?php
	}
}

/**
 * Check if BajBulk Pro is active.
 *
 * @return bool
 */
if ( ! function_exists( 'bajbulk_is_pro_active' ) ) {
	function bajbulk_is_pro_active() {
		return class_exists( 'BajBulk_Pro' ) && class_exists( 'BajBulk\Pro\License' ) && \BajBulk\Pro\License::is_active();
	}
}

// Load core class files.
require_once BAJBULK_PLUGIN_DIR . 'includes/class-activator.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-product-query.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-bulk-editor.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-price-manager.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-stock-manager.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-importer.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-exporter.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-duplicator.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-ajax-handler.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-admin.php';
require_once BAJBULK_PLUGIN_DIR . 'includes/class-plugin.php';

/**
 * Initialize plugin on plugins_loaded.
 */
if ( ! function_exists( 'bajbulk_init' ) ) {
	function bajbulk_init() {
		if ( ! bajbulk_is_woocommerce_active() ) {
			add_action( 'admin_notices', 'bajbulk_woocommerce_missing_notice' );
			return;
		}

		load_plugin_textdomain(
			'bajbulk-catalog-editor',
			false,
			dirname( BAJBULK_PLUGIN_BASENAME ) . '/languages'
		);

		// Boot plugin orchestrator.
		\BajBulk\Plugin::get_instance();
	}
	add_action( 'plugins_loaded', 'bajbulk_init', 10 );
}

// Register activation / deactivation hooks.
register_activation_hook( __FILE__, array( \BajBulk\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \BajBulk\Activator::class, 'deactivate' ) );
