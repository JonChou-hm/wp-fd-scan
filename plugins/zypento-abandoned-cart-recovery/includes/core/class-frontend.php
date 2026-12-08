<?php
/**
 * The file that defines the core plugin class
 *
 * @link       http://zypento.com
 * @since      1.0.0
 *
 * @package    zypento
 * @subpackage zypento/includes
 */

namespace Zypento_Abandoned_Cart\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 *
 * @since      1.0.0
 * @package    zypento
 * @subpackage zypento/includes
 * @author     Zypento <dev@zypento.com>
 */
class Frontend {

	/**
	 * Define the core functionality of the plugin.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {

		global $zypento_ac_objects;

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

	}

	/**
	 * Register the JavaScript/CSS for the frontend.
	 *
	 * @since    1.0.0
	 * @param    string $hook current page.
	 */
	public function enqueue_assets( $hook ) {

		global $zypento_ac_objects;

		// Gate to checkout-only for now. The bundle's only frontend
		// behaviour is the checkout email-capture shim, so loading it
		// on every page is wasted bandwidth. is_checkout() returns
		// true on the checkout page and the order-received page; the
		// latter has no #billing_email, so the shim is a no-op there.
		// Add more gates here as new frontend modules land.
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		// Privacy gate. When the "Collect shopper email at checkout"
		// toggle is OFF (the default), don't load the JS shim at all
		// — keeps the checkout page lighter when the merchant hasn't
		// opted in, and makes "is the capture pipeline running?"
		// answerable from view-source alone.
		if ( ! \Zypento_Abandoned_Cart\Features\Abandoned_Cart::is_email_capture_enabled() ) {
			return;
		}

		$variables                         = array();
		$variables['nonce']                = esc_html( wp_create_nonce( 'zypento-abandoned-cart-recovery' ) );
		$variables['wpRestNonce']          = esc_html( wp_create_nonce( 'wp_rest' ) );
		$variables['api']                  = array();
		$variables['api']['checkoutEmail'] = esc_url_raw( rest_url( ZYPENTO_AC_NAMESPACE . '/checkout-email-captured' ) );

		$variables['labels'] = array();

		$variables = apply_filters( 'zypento_ac_js_variables', $variables );

		wp_register_script( ZYPENTO_AC_NAME, ZYPENTO_AC_PLUGIN_URL . '/assets/js/public.js', array( 'jquery' ), ZYPENTO_AC_VERSION, true );
		wp_localize_script( ZYPENTO_AC_NAME, 'zypentoAcVariables', $variables );
		wp_enqueue_script( ZYPENTO_AC_NAME );

	}

}
