<?php
/**
 * Add-on loader hook point.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fires the add-on bootstrap action once the engine is ready.
 *
 * DealPulse itself ships no add-on modules; extensions hook
 * `wpext_dealpulse_addons_loaded` to register their own runtime.
 */
class WPEXT_Dealpulse_Addon_Loader {

	/**
	 * Fire the add-ons loaded action.
	 *
	 * @return void
	 */
	public static function init() {
		/**
		 * Fires after the DealPulse engine has booted so add-ons can register modules.
		 */
		do_action( 'wpext_dealpulse_addons_loaded' );
	}
}
