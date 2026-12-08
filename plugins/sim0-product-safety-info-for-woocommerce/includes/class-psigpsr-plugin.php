<?php
/**
 * Bootstrap.
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class PSIGPSR_Plugin {

	/**
	 * Start the plugin once WooCommerce is available.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		PSIGPSR_Frontend::init();

		if ( is_admin() ) {
			PSIGPSR_Admin::init();
			PSIGPSR_Settings::init();
			PSIGPSR_Onboarding::init();
		}
	}
}
