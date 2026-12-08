<?php
/**
 * Content of the tabs of the plugin page.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tabs of the plugin page.
 */
class Dotes_Fiscal_Admin_Tabs {

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'diagnostic', 'catalog', 'certificate', 'settings', 'nfe', 'support' ) as $tab ) {
			add_action( 'dotes_fiscal_admin_tab_content_' . $tab, array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Prints the template of the current tab (from the action name).
	 */
	public static function render() {
		$tab = substr( current_action(), strlen( 'dotes_fiscal_admin_tab_content_' ) );
		$tab = sanitize_key( $tab );
		$file = DOTES_FISCAL_PLUGIN_PATH . 'templates/tab-' . $tab . '.php';
		if ( is_readable( $file ) ) {
			include $file;
		}
	}
}
