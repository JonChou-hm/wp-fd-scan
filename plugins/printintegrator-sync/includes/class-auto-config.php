<?php
/**
 * Saved connection settings helper.
 *
 * Does not probe or contact any remote server. Administrators enter the
 * Design Studio URL in settings or the store setup form.
 *
 * @package PrintIntegrator
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_Auto_Config {

	const OPTION_KEY          = 'storecanvas_settings';
	const AUTO_CONFIGURED_KEY = 'storecanvas_auto_configured';

	/**
	 * Return saved settings only. Never writes defaults or makes HTTP requests.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$opts = get_option( self::OPTION_KEY, array() );
		return is_array( $opts ) ? $opts : array();
	}

	/**
	 * Backward-compatible alias. Does not auto-fill or contact Odoo.
	 *
	 * @return array
	 */
	public static function ensure_connection_settings() {
		return self::get_settings();
	}

	/**
	 * Always false: connection details are never filled automatically.
	 *
	 * @return bool
	 */
	public static function is_auto_configured() {
		return false;
	}
}
