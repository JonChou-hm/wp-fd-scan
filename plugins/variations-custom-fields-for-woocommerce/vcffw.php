 <?php

/**
 * @wordpress-plugin
 * Plugin Name:       Variations Custom Fields for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/variations-custom-fields-for-woocommerce
 * Description:       Easily manage product variations and provide customers with essential information using WooCommerce Custom Fields for Variations.
 * Version:           1.0
 * Author:            Megha Shah
 * Author URI:        https://https://profiles.wordpress.org/rathimegha/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       variations-custom-fields-for-woocommerce
 * Domain Path:       /languages
 *
 * @package           VCFFW
 */

use VCffw\Config\Vcffw_Config;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Load plugin if woocommerce installed else show notice to install woocommerce.
include_once( ABSPATH . 'wp-admin/includes/plugin.php' );

if ( is_plugin_active( 'woocommerce/woocommerce.php' ) ) {

	// Define required constants.
	if ( ! defined( 'VCFFW_PLUGIN_URL' ) ) {
		define( 'VCFFW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
	}
	if ( ! defined( 'VCFFW_ABSPATH' ) ) {
		define( 'VCFFW_ABSPATH', trailingslashit( plugin_dir_path( __FILE__ ) ) );
	}
	if ( ! defined( 'VCFFW_PLUGIN_DIR' ) ) {
		define( 'VCFFW_PLUGIN_DIR', VCFFW_ABSPATH );
	}
	if ( ! defined( 'VCFFW_PLUGIN_BASENAME' ) ) {
		define( 'VCFFW_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
	}
	if ( ! defined( 'VCFFW_PLUGIN_VERSION' ) ) {
		define( 'VCFFW_PLUGIN_VERSION', '1.0.0' );
	}

	if ( ! function_exists( 'vcffw_plugin' ) ) {
		/**
		 * Variations Custom Fields for WooCommerce function.
		 */
		function vcffw_plugin() {

			// Load the autoloader from it's own file.
			require_once VCFFW_ABSPATH . 'autoload.php';
			/**
			 * The code that runs during plugin activation.
			 * This action is documented in includes/class-custom-mf-activator.php
			 */

			if ( ! function_exists( 'vcffw_activate' ) ) {
				/**
				 * The code that runs during plugin activation.
				 */
				function vcffw_activate() {
					\VCffw\Core\Vcffw_Activator::activate();
				}
				register_activation_hook( __FILE__, 'vcffw_activate' );
			}
			/**
			 * The code that runs during plugin deactivation.
			 * This action is documented in includes/class-custom-mf-deactivator.php
			 */

			if ( ! function_exists( 'vcffw_deactivate' ) ) {
				/**
				 * The code that runs during plugin deactivation.
				 */
				function vcffw_deactivate() {
					\VCffw\Core\Vcffw_Deactivator::deactivate();
				}
				register_deactivation_hook( __FILE__, 'vcffw_deactivate' );
			}

			if ( ! function_exists( 'vcffw_enqueue_admin_custom_style' ) ) {
				/**
				 * Admin Enqueue Styles and Scripts.
				 */
				function vcffw_enqueue_admin_custom_style() {

					wp_register_style( 'custom-admin-css', VCFFW_PLUGIN_URL . 'css/vcffw-admin-custom.css',null, VCFFW_PLUGIN_VERSION );
					wp_enqueue_style( 'custom-admin-css' );

					wp_register_script( 'custom-admin-js', VCFFW_PLUGIN_URL . 'js/vcffw-admin-custom.js?time='.time(), array( 'jquery' ), VCFFW_PLUGIN_VERSION, true );
					wp_enqueue_script( 'custom-admin-js' );
				}

				add_action( 'admin_enqueue_scripts', 'vcffw_enqueue_admin_custom_style' );
			}

			if ( ! function_exists( 'vcffw_action_links' ) ) {
				/**
				 * VCFFW Settings Page function
				 * @param mixed $links
				 * @return array
				 */
				function vcffw_action_links( $links ) {

					$url = 'admin.php?page=vcffw-fields';

					$settings_link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'variations-custom-fields-for-woocommerce' ) . '</a>';

					array_unshift( $links, $settings_link );

					return $links;
				}

				add_filter( 'plugin_action_links_' . VCFFW_PLUGIN_BASENAME, 'vcffw_action_links' );
			}

			// Load session if it is not created.
			add_action( 'woocommerce_init', function () {
				if (function_exists( 'WC' ) && class_exists( 'woocommerce' ) && is_plugin_active( 'woocommerce/woocommerce.php' ) && isset( WC()->session ) && !WC()->session->has_session() ) {
					WC()->session->set_customer_session_cookie( true );
				}
			}, 9999 );

			if ( ! function_exists( 'vcffw_run_plugin' ) ) {
				/**
				 * Begins execution of the plugin.
				 *
				 * Since everything within the plugin is registered via hooks,
				 * then kicking off the plugin from this point in the file does
				 * not affect the page life cycle.
				 *
				 * @since    1.0.0
				 */
				function vcffw_run_plugin() {
					return VCffw\Vcffw_Run::instance();
				}
				vcffw_run_plugin();
			}
		}

		add_action( 'plugins_loaded', 'vcffw_plugin', 999);
	}
} else {

	// Deactivate Plugin Conditional if Woocommerce is not installed.
	if ( ! function_exists( 'vcffw_deactivate' ) ) {

		function vcffw_deactivate() {

			if ( ! ( function_exists( 'WC' ) && class_exists( 'woocommerce' ) && is_plugin_active( 'woocommerce/woocommerce.php' ) )) {

				add_action( 'admin_notices', function () {
					echo '<div class="error"><p><strong>' . sprintf( esc_html__( 'Variations Custom Fields for WooCommerce plugin requires WooCommerce to be installed and active. You can download %s here.', 'variations-custom-fields-for-woocommerce' ), '<a href="https://woocommerce.com/" target="_blank">'. esc_html__( 'WooCommerce', 'variations-custom-fields-for-woocommerce' ). '</a>' ) . '</strong></p></div>';
				}); 
				deactivate_plugins( plugin_basename( __FILE__ ) );
				if (isset( $_GET['activate'] ) )
					unset( $_GET['activate'] );
			}
		}

		add_action( 'admin_init', 'vcffw_deactivate' );
	}
}
