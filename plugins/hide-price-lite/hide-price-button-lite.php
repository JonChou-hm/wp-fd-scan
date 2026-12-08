<?php
/**
 * Plugin Name: Hide Price Button Lite for WooCommerce
 * Plugin URI: https://woocommerce.com/products/hide-price-button/
 * Description: Hide WooCommerce prices and the Add to Cart button for guests or a selected user role. Show custom replacement text. Lite version of Hide Price & Show Custom Button by WPKoders.
 * Version: 1.0.0
 * Author: WPKoders
 * Author URI: https://wpkoders.com
 * Text Domain: hide-price-lite
 * Requires Plugins: woocommerce
 *
 * Requires at least: 5.0
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 10.7
 *
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HIDEPBL_VERSION', '1.0.0' );
define( 'HIDEPBL_DIR_PATH', plugin_dir_path( __FILE__ ) );
define( 'HIDEPBL_DIR_URL', plugin_dir_url( __FILE__ ) );
define( 'HIDEPBL_OPTION_KEY', 'hidepbl_settings' );
define( 'HIDEPBL_PRO_URL', 'https://woocommerce.com/products/hide-price-button/' );

if ( ! class_exists( 'HIDEPBL_Hide_Price_Button_Lite' ) ) {

	class HIDEPBL_Hide_Price_Button_Lite {

		private static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __clone() {}

		public function __wakeup() {}

		public function __construct() {
			if ( class_exists( 'WooCommerce' ) ) {
				self::hidepbl_init();
			} else {
				add_action( 'admin_notices', array( __CLASS__, 'hidepbl_woocommerce_missing_notice' ) );
			}
			add_action( 'before_woocommerce_init', array( __CLASS__, 'hidepbl_woocommerce_hpos_compatible' ) );
		}

		public static function hidepbl_woocommerce_hpos_compatible() {
			if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
			}
		}

		public static function hidepbl_init() {
			if ( is_admin() ) {
				require_once HIDEPBL_DIR_PATH . 'includes/class-hidepbl-settings.php';
				require_once HIDEPBL_DIR_PATH . 'includes/class-hidepbl-admin-notice.php';
			}
			require_once HIDEPBL_DIR_PATH . 'includes/class-hidepbl-frontend.php';
		}

		public static function hidepbl_woocommerce_missing_notice() {
			global $pagenow;
			if ( 'plugins.php' === $pagenow ) {
				printf(
					'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
					esc_html__( 'Hide Price Button Lite for WooCommerce needs WooCommerce to be installed and active.', 'hide-price-lite' )
				);
			}
		}

		public static function hidepbl_default_settings() {
			return array(
				'hide_prices_for_guests' => 'yes',
				'hide_button_for_guests' => 'yes',
				'replacement_text'       => __( 'Login to see price', 'hide-price-lite' ),
				'extra_role'             => '',
			);
		}

		public static function hidepbl_get_settings() {
			$stored   = get_option( HIDEPBL_OPTION_KEY, array() );
			$defaults = self::hidepbl_default_settings();
			if ( ! is_array( $stored ) ) {
				$stored = array();
			}
			return array_merge( $defaults, $stored );
		}
	}

	add_action( 'plugins_loaded', array( 'HIDEPBL_Hide_Price_Button_Lite', 'instance' ), 20 );
}
