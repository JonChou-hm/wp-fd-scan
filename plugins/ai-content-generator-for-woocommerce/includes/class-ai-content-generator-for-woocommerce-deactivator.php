<?php
/**
 * Fired during plugin deactivation.
 *
 * Handles all cleanup tasks that must run when the plugin is deactivated:
 * unscheduling cron events and any temporary cleanup.
 * Intentionally does NOT delete options or database tables — that is handled
 * by uninstall.php only when the plugin is completely removed.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Includes
 * @since 1.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_Content_Generator_For_WooCommerce_Deactivator
 */
class AI_Content_Generator_For_WooCommerce_Deactivator {

	/**
	 * Runs all deactivation tasks.
	 *
	 * Called via register_deactivation_hook() in the main plugin file.
	 *
	 * @return void
	 */
	public static function deactivate() {
		self::unschedule_cron_events();
	}

	/**
	 * Removes all cron events scheduled by this plugin.
	 *
	 * @return void
	 */
	private static function unschedule_cron_events() {
		$timestamp = wp_next_scheduled( 'wtofe_chatbot_cleanup_cron' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'wtofe_chatbot_cleanup_cron' );
		}
	}
}
