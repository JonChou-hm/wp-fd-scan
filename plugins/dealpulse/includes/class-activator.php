<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
/**
 * class-activator.
 *
 * @package WPEXT_Dealpulse
 */
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during plugin activation
 *
 * @link       https://wpextender.dev/
 * @since      1.0.0
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes
 * @author     wpextender
 */
class WPEXT_DEALPULSE_Activator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function activate() {
		require_once WPEXT_DEALPULSE_PATH . 'includes/notices/class-wpext-dealpulse-notice-schedule.php';
		WPEXT_Dealpulse_Notice_Schedule::touch_activation_time();

		require_once WPEXT_DEALPULSE_PATH . 'includes/storage/class-db-installer.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/storage/class-deal-table.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/storage/class-counter-table.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/storage/class-migrator.php';

		WPEXT_Dealpulse_DB_Installer::install();
		WPEXT_Dealpulse_Migrator::maybe_rename_legacy_storage();
		WPEXT_Dealpulse_Migrator::maybe_fix_spelling_storage();
		WPEXT_Dealpulse_Migrator::maybe_migrate();
	}
}
