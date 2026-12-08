<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
/**
 * class-deactivator.
 *
 * @package WPEXT_Dealpulse
 */
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during plugin deactivation
 *
 * @link       https://wpextender.dev/
 * @since      1.0.0
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes
 */

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      1.0.0
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes
 * @author     wpextender
 */
class WPEXT_DEALPULSE_Deactivator {

	/**
	 * Cron hooks registered by DealPulse.
	 *
	 * @var string[]
	 */
	const CRON_HOOKS = array(
		'wpext_dealpulse_lifecycle_cron',
	);

	/**
	 * Fired during plugin deactivation.
	 *
	 * Only clears scheduled events. Deactivation never deletes data: data
	 * removal (when opted in) happens in uninstall.php.
	 *
	 * @since    1.0.0
	 */
	public static function deactivate() {
		foreach ( self::CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
