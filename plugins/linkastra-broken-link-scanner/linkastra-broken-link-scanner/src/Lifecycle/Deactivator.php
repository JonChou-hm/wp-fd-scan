<?php
/**
 * Deactivation: stop all background work. Data is kept (removed only on uninstall).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Lifecycle;

use Linkastra\BrokenLinkScanner\Keys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles register_deactivation_hook().
 */
final class Deactivator {

	/**
	 * Deactivation callback.
	 *
	 * @param bool $network_wide True when network-deactivated on multisite.
	 * @return void
	 */
	public function deactivate( $network_wide = false ) {
		Sites::each( array( __CLASS__, 'stop_current_site' ), (bool) $network_wide );
	}

	/**
	 * Unschedule cron events and clear runtime transients for the current site.
	 *
	 * @return void
	 */
	public static function stop_current_site() {
		foreach ( Keys::cron_hooks() as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		Cleanup::delete_transients();
	}
}
