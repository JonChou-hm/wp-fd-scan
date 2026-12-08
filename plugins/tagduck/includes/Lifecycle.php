<?php
/**
 * Deactivation: stops the background work; nothing is deleted.
 *
 * @package TagDuck
 */

namespace TagDuck;

use TagDuck\Queue\Runtime;
use TagDuck\Queue\Watchdog;

defined( 'ABSPATH' ) || exit;

/**
 * While the plugin is inactive its Action Scheduler actions have no handler (and some other plugin may still run
 * Action Scheduler), so they are cancelled on deactivation. Queue state, jobs and imports stay in the database; the
 * first request after the plugin is active again restarts the engine through the watchdog.
 */
class Lifecycle {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// After Action Scheduler's own `init` (priority 1): its data store is usable.
		add_action( 'init', array( $this, 'restart_if_needed' ), 30 );
	}

	/**
	 * Deactivation hook: cancels every pending action of the plugin (current site, or every site when the plugin
	 * is deactivated for the whole network). Nothing is deleted.
	 *
	 * @param bool $network_wide Whether deactivated for the whole network.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::stop_current_site();
				restore_current_blog();
			}
			return;
		}

		self::stop_current_site();
	}

	/**
	 * Cancels the actions of the current site and remembers to restart.
	 *
	 * @return void
	 */
	private static function stop_current_site(): void {
		( new Scheduler() )->unschedule_all();
		update_option( Options::RESTART, 1, false );
	}

	/**
	 * First request after reactivation: wakes the queue (the watchdog re-creates the dispatcher, upload and poll
	 * actions of unfinished jobs and its own successor).
	 *
	 * @return void
	 */
	public function restart_if_needed(): void {
		if ( ! get_option( Options::RESTART ) ) {
			return;
		}
		delete_option( Options::RESTART );
		$this->wake();
	}

	/**
	 * Runs the watchdog once.
	 *
	 * @return void
	 */
	protected function wake(): void {
		( new Watchdog( new Runtime() ) )->run();
	}
}
