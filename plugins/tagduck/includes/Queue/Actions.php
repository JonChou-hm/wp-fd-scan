<?php
/**
 * Action Scheduler callbacks.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Import\ImportPoller;
use TagDuck\Scheduler;
use TagDuck\Timing;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks registered on every request (Action Scheduler runs them from cron or
 * an async request); services are built when an action actually runs.
 */
class Actions {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( Worker::HOOK_DISPATCH, array( $this, 'dispatch' ) );
		add_action( Worker::HOOK_UPLOAD, array( $this, 'upload' ) );
		add_action( Worker::HOOK_POLL, array( $this, 'poll' ) );
		add_action( Watchdog::HOOK, array( $this, 'watchdog' ) );
		add_action( Worker::HOOK_CANCEL, array( $this, 'cancel_remote' ), 10, 3 );
		add_action( ImportPoller::HOOK, array( $this, 'poll_import' ), 10, 1 );
		if ( Timing::enabled() ) {
			add_action( 'action_scheduler_begin_execute', array( $this, 'log_ran' ), 10, 1 );
		}
	}

	/**
	 * Timing log only (`TAGDUCK_DEBUG_TIMING`): an action of the plugin's group starts; lag = now - scheduled time.
	 *
	 * @param mixed $action_id Action Scheduler action id.
	 * @return void
	 */
	public function log_ran( $action_id ): void {
		try {
			if ( ! class_exists( '\\ActionScheduler' ) || ! is_numeric( $action_id ) ) {
				return;
			}
			// Action Scheduler is not analysed by PHPStan: the store comes back untyped.
			$store  = call_user_func( array( '\\ActionScheduler', 'store' ) );
			$action = $store->fetch_action( (string) $action_id );
			if ( Scheduler::GROUP !== $action->get_group() ) {
				return;
			}
			$date = $action->get_schedule()->get_date();
			$args = $action->get_args();
			$now  = time();
			Timing::event(
				'action_ran',
				array(
					'hook'          => $action->get_hook(),
					'job'           => isset( $args[0] ) && is_int( $args[0] ) ? $args[0] : null,
					'scheduled_for' => null === $date ? null : $date->getTimestamp(),
					'ran_at'        => $now,
					'lag'           => null === $date ? null : $now - $date->getTimestamp(),
				)
			);
		} catch ( \Throwable $e ) {
			return; // Logging must never fail an action.
		}
	}

	/**
	 * `tagduck_dispatch`.
	 *
	 * @return void
	 */
	public function dispatch(): void {
		( new Dispatcher( new Runtime() ) )->run();
	}

	/**
	 * `tagduck_upload`.
	 *
	 * @param mixed $job_id Local job id.
	 * @return void
	 */
	public function upload( $job_id = 0 ): void {
		( new Uploader( new Runtime() ) )->run( (int) $job_id );
	}

	/**
	 * `tagduck_poll`.
	 *
	 * @param mixed $job_id Local job id.
	 * @return void
	 */
	public function poll( $job_id = 0 ): void {
		( new Poller( new Runtime() ) )->run( (int) $job_id );
	}

	/**
	 * `tagduck_watchdog`.
	 *
	 * @return void
	 */
	public function watchdog(): void {
		( new Watchdog( new Runtime() ) )->run();
	}

	/**
	 * `tagduck_import_poll`.
	 *
	 * @param mixed $import_id Local import id.
	 * @return void
	 */
	public function poll_import( $import_id = 0 ): void {
		( new ImportPoller( new Runtime() ) )->run( (int) $import_id );
	}

	/**
	 * `tagduck_cancel_remote`: best-effort cancel of TagDuck jobs after "Cancel all" or dismissing an import,
	 * retried up to three times (1 / 5 / 15 min) and, while the gates are closed, every 15 minutes for up to 7 days. Actions scheduled before the retry counter existed carry only
	 * the job id (counter 0).
	 *
	 * @param mixed $remote_job_id TagDuck job id.
	 * @param mixed $attempt       Retries already made.
	 * @param mixed $deferrals     Times the cancel already waited for closed gates (absent on actions scheduled before this existed).
	 * @return void
	 */
	public function cancel_remote( $remote_job_id = '', $attempt = 0, $deferrals = 0 ): void {
		( new Manager( new Runtime() ) )->run_remote_cancel( is_string( $remote_job_id ) ? $remote_job_id : '', is_numeric( $attempt ) ? (int) $attempt : 0, is_numeric( $deferrals ) ? (int) $deferrals : 0 );
	}
}
