<?php
/**
 * Activation and versioned upgrade routines.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Installs and upgrades the plugin's persistent state (schema version).
 */
final class Installer {

	/**
	 * Option holding the plugin version that last ran install().
	 */
	public const VERSION_OPTION = 'knsrcv_db_version';

	/**
	 * Activation callback. Handles network-wide activation on multisite.
	 *
	 * @param bool $network_wide Whether the plugin is activated for the whole network.
	 * @return void
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( $site_ids as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				self::install();
				restore_current_blog();
			}
			return;
		}

		self::install();
	}

	/**
	 * Deactivation callback: stops scheduled work. Data is kept.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Logger::PURGE_HOOK );
	}

	/**
	 * Runs install() when the stored version differs from the running one.
	 * Also covers sites created after a network-wide activation.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( KNSRCV_VERSION !== get_option( self::VERSION_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Idempotent install/upgrade for the current site.
	 *
	 * @return void
	 */
	private static function install(): void {
		Logger::create_table();

		if ( ! wp_next_scheduled( Logger::PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Logger::PURGE_HOOK );
		}

		update_option( self::VERSION_OPTION, KNSRCV_VERSION, true );
	}
}
