<?php
/**
 * Handles plugin activation and deactivation.
 *
 * @package DevlinGeoPulse
 */

declare(strict_types=1);

namespace DevlinGeoPulse;

defined( 'ABSPATH' ) || exit;

final class Installer {

	/**
	 * Runs on plugin activation.
	 *
	 * Use this to set default options, create custom database tables,
	 * flush rewrite rules, or schedule cron events.
	 */
	public static function activate(): void {
		update_option( 'devlin_geo_pulse_version', DEVLIN_GEO_PULSE_VERSION );
		add_option( 'devlin_geo_pulse_enable', 'yes' );
		add_option( 'devlin_geo_pulse_heartbeat_interval', 15 );
		add_option(
			'devlin_geo_pulse_privacy_notice',
			'This store uses a real-time visitor presence tool that shows how many visitors are currently active and the country they are visiting from at a coarse level. No personally identifiable information, IP addresses, or persistent visit history are stored.'
		);

		flush_rewrite_rules();
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * Only clean up temporary data here. Permanent data removal
	 * should happen in uninstall.php.
	 */
	public static function deactivate(): void {
		delete_transient( 'devlin_geo_pulse_presence_state' );
		wp_cache_delete( 'presence_state', 'devlin_geo_pulse' );

		flush_rewrite_rules();
	}
}
