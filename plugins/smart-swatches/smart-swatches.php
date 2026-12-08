<?php
/**
 * Plugin Name:       Smart Swatches
 * Plugin URI:        https://shapedplugin.com/smart-swatches-for-woocommerce/
 * Description:       Generate vibrant color, image, and button variation swatches to showcase product attributes in a visually appealing manner for the WooCommerce shop.
 * Version:           2.0.1
 * Author:            ShapedPlugin, LLC
 * Author URI:        https://shapedplugin.com/
 * License:           GPLv3
 * License URI:       http://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       smart-swatches
 * Domain Path:       /languages
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 5.5.0
 * WC tested up to:   11.3
 *
 * @link              https://shapedplugin.com
 * @since             1.0.0
 * @package           Smart_Swatches
 * @wordpress-plugin
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	exit; // Cannot access directly.
}

if ( ! class_exists( 'ShapedPlugin\SmartSwatches\SmartSwatches' ) ) {
	// An incomplete upload (no vendor/ folder) explains itself instead of stopping the whole site.
	if ( ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
		add_action(
			'admin_notices',
			static function () {
				if ( current_user_can( 'activate_plugins' ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Smart Swatches is missing some of its files. Please delete it and install it again from WordPress.org.', 'smart-swatches' ) . '</p></div>';
				}
			}
		);
		return;
	}
	require_once __DIR__ . '/vendor/autoload.php';
}
// 1.0.13's public helper functions (smart_swatches_get_ui_capability() and the CSS sanitizers).
require_once __DIR__ . '/src/compat.php';

// Define constants.
if ( ! defined( 'SMART_SWATCHES_VERSION' ) ) {
	define( 'SMART_SWATCHES_VERSION', '2.0.1' );
}

if ( ! defined( 'SMART_SWATCHES_FILE' ) ) {
	define( 'SMART_SWATCHES_FILE', __FILE__ );
}

if ( ! defined( 'SMART_SWATCHES_URL' ) ) {
	define( 'SMART_SWATCHES_URL', plugin_dir_url( __FILE__ ) . 'src/' );
}

if ( ! defined( 'SMART_SWATCHES_BASE' ) ) {
	define( 'SMART_SWATCHES_BASE', plugin_basename( __FILE__ ) );
}

if ( ! defined( 'SMART_SWATCHES_PATH' ) ) {
	define( 'SMART_SWATCHES_PATH', plugin_dir_path( __FILE__ ) );
}

use ShapedPlugin\SmartSwatches\SmartSwatches;

// Declare that the plugin is compatible with WooCommerce High-Performance order storage feature.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

if ( ! function_exists( 'smart_swatches_is_woocommerce_active' ) ) {
	/**
	 * Check is WooCommerce active.
	 *
	 * @return bool
	 */
	function smart_swatches_is_woocommerce_active() {
		$active_plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active_plugins = array_merge( $active_plugins, get_site_option( 'active_sitewide_plugins', array() ) );
		}
		return in_array( 'woocommerce/woocommerce.php', $active_plugins, true ) || array_key_exists( 'woocommerce/woocommerce.php', $active_plugins ) || class_exists( 'WooCommerce' );
	}
}

/**
 * Show admin notice if WooCommerce is not activated.
 *
 * @since    1.0.0
 */
function smart_swatches_free_wc_admin_notice() {
	$link    = esc_url(
		add_query_arg(
			array(
				'tab'       => 'plugin-information',
				'plugin'    => 'woocommerce',
				'TB_iframe' => 'true',
				'width'     => '640',
				'height'    => '500',
			),
			admin_url( 'plugin-install.php' )
		)
	);
	$outline = '<div class="error"><p>' . sprintf(
		/* translators: %s: WooCommerce plugin link. */
		__( 'You must install and activate %s plugin to make the <strong>Smart Swatches</strong> work.', 'smart-swatches' ),
		'<a class="thickbox open-plugin-details-modal" href="' . esc_url( $link ) . '"><strong>WooCommerce</strong></a>'
	) . '</p></div>';
	echo wp_kses_post( $outline );
}

/**
 * Init the SmartSwatches plugin.
 *
 * Runs on plugins_loaded, when WooCommerce has loaded whatever its folder is called, so WooCommerce
 * is detected by its class rather than by its plugin path.
 *
 * @since 1.0.0
 */
function smart_swatches_launch_smart_swatches_free() {
	// Smart Swatches Pro includes everything this plugin does and reads the same data: it takes over.
	if ( is_smart_swatches_pro_active() ) {
		return null;
	}

	if ( is_admin() ) {
		/**
		 * Shared ShapedPlugin BFCM notice. Only one notice renders even when
		 * several ShapedPlugin free plugins are active.
		 */
		require_once SMART_SWATCHES_PATH . 'src/Admin/shapedplugin-bfcm-notice.php';

		ShapedPlugin_BFCM_Notice_2026::register(
			array(
				'slug'       => 'smart-swatches',
				'name'       => 'Smart Swatches Pro',
				'image'      => SMART_SWATCHES_URL . 'Admin/assets/images/offer-banner/bfcm-notice-2026.webp',
				'link'       => 'https://shapedplugin.com/smart-swatches-for-woocommerce/?utm_source=dashboard&utm_medium=ss_dealbutton&utm_campaign=bfcm26#pricing',
				'screen_ids' => array( 'toplevel_page_ssp_settings' ),
			)
		);
	}

	// Launch the plugin.
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'smart_swatches_free_wc_admin_notice' );
		return null;
	}
	return SmartSwatches::instance();
}

/**
 * Pro version check.
 *
 * @return boolean
 */
function is_smart_swatches_pro_active() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- 1.x public function.
	// Loaded Pro (whatever its folder is called) defines its version constant before plugins_loaded.
	if ( defined( 'SMART_SWATCHES_PRO_VERSION' ) ) {
		return true;
	}
	include_once ABSPATH . 'wp-admin/includes/plugin.php';
	return is_plugin_active( 'smart-swatches-pro/smart-swatches-pro.php' ) || is_plugin_active_for_network( 'smart-swatches-pro/smart-swatches-pro.php' );
}

// During the activation request plugins_loaded has already fired: boot straight away so the
// activation redirect and the first migration still run.
if ( did_action( 'plugins_loaded' ) ) {
	smart_swatches_launch_smart_swatches_free();
} else {
	add_action( 'plugins_loaded', 'smart_swatches_launch_smart_swatches_free', 5 );
}
