<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
/**
 * Class-public.
 *
 * @package WPEXT_Dealpulse
 */
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://wpextender.dev/
 * @since      1.0.0
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/public
 * @author     wpextender
 */
class WPEXT_DEALPULSE_Public {

	/**
	 * Gets an instance of this object.
	 *
	 * @static
	 * @access public
	 * @return object
	 * @since 1.0.0
	 */
	public static function get_instance() {
		/**
		 * @var mixed Summary.
		 */
		static $instance = null;

		if ( null === $instance ) {
			$instance = new self();
		}

		return $instance;
	}

	/**
	 * Register the CSS/JavaScript resources for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 * @access   public
	 */
	public function enqueue_public_resources() {
		$script_path = WPEXT_DEALPULSE_PATH . 'dist/public.js';
		if ( ! file_exists( $script_path ) ) {
			return;
		}

		$product_id = 0;
		if ( class_exists( 'WPEXT_Dealpulse_Theme_Helper' ) ) {
			$product_id = WPEXT_Dealpulse_Theme_Helper::get_viewing_product_id();
		} elseif ( function_exists( 'is_product' ) && is_product() && function_exists( 'wc_get_product' ) ) {
			$queried_id = get_queried_object_id();
			if ( $queried_id && 'product' === get_post_type( $queried_id ) ) {
				$product = wc_get_product( $queried_id );
				if ( $product && is_a( $product, 'WC_Product' ) ) {
					$product_id = (int) $product->get_id();
				}
			}
		}

		$deps_file  = WPEXT_DEALPULSE_PATH . 'dist/public.asset.php';
		$dependency = array();
		$version    = WPEXT_DEALPULSE_VERSION;

		if ( file_exists( $deps_file ) ) {
			$deps_file  = require $deps_file;
			$dependency = $deps_file['dependencies'];
			$version    = $deps_file['version'];
		}

		$handle = WPEXT_DEALPULSE_PLUGIN_NAME . '-public';

		wp_enqueue_script( $handle, WPEXT_DEALPULSE_URL . 'dist/public.js', $dependency, $version, true );

		$css_path = WPEXT_DEALPULSE_PATH . 'dist/public.css';
		if ( file_exists( $css_path ) ) {
			wp_enqueue_style( $handle, WPEXT_DEALPULSE_URL . 'dist/public.css', array(), $version );
			wp_style_add_data( $handle, 'rtl', 'replace' );
		}

		// No server "now" timestamp is localized: pages are often full-page cached, so timers
		// compare the absolute end epoch (data-end-ts) with the browser clock instead.
		$localize = apply_filters(
			'wpext_dealpulse_public_localize',
			array(
				'version'            => $version,
				'nonce'              => wp_create_nonce( 'wp_rest' ),
				'rest_url'           => get_rest_url(),
				'product_id'         => $product_id,
				'store_timezone'     => wp_timezone_string(),
				'current_locale'     => apply_filters(
					'wpext_dealpulse_current_locale',
					WPEXT_Dealpulse_Locale_Registry::get_default_locale(),
					array()
				),
				'is_cart'            => function_exists( 'is_cart' ) && is_cart(),
				'is_checkout'        => function_exists( 'is_checkout' ) && is_checkout(),
				/**
				 * Whether storefront JS should fetch the active-deals REST payload on page load
				 * (fires the `wpext-dealpulse:deals-loaded` event). Off by default.
				 *
				 * @param bool $fetch Default false.
				 */
				'fetch_active_deals' => (bool) apply_filters( 'wpext_dealpulse_fetch_active_deals', false ),
				'white_label'        => WPEXT_Dealpulse_Security::sanitize_white_label_for_js(
					wpext_dealpulse_include()->get_white_label()
				),
			)
		);

		wp_set_script_translations( $handle, 'dealpulse', WPEXT_DEALPULSE_PATH . 'languages' );
		wp_localize_script( $handle, 'wpextDealpulsePublicLocalize', $localize );
	}
}

if ( ! function_exists( 'wpext_dealpulse_public' ) ) {
	/**
	 * Return instance of WPEXT_DEALPULSE_Public class.
	 *
	 * @since 1.0.0
	 * @return WPEXT_DEALPULSE_Public
	 */
	function wpext_dealpulse_public() { // phpcs:ignore
		return WPEXT_DEALPULSE_Public::get_instance();
	}
}
