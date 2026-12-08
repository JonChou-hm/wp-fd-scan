<?php
/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      2.0.0
 * @package    Arik_Admin_Screen_Customizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The deactivator class.
 */
class ArikASC_Deactivator {

	/**
	 * The main deactivation method.
	 *
	 * User settings are intentionally kept so that re-activating the plugin
	 * restores the previous configuration. Removing the data is handled by
	 * uninstall.php, and only when the site owner opted in.
	 *
	 * @since 2.0.0
	 */
	public static function deactivate() {
		// Clear any cached update transients the "disable updates" option may have replaced.
		delete_site_transient( 'update_plugins' );
		delete_site_transient( 'update_themes' );
		delete_site_transient( 'update_core' );
	}
}
