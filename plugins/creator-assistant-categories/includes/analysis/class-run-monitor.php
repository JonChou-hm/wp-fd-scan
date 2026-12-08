<?php
/**
 * Notices an analysis that will never get its result.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Analysis;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Run_State;
use CreatorAssistantHub\Clients\Clustering_Client;
use CreatorAssistantHub\Utils\Db_Lock;
use CreatorAssistantHub\Utils\Lock_Acquire_Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gets the analysis out of an intermediate state that will not end on its
 * own. While an analysis is pending, asks the trigger Lambda whether the
 * clustering task is still alive. Same rules as Planner's
 * Pending_Run_Monitor (.agents/generate-now-clustering-wait.md): a failed
 * lookup never ends the wait; a stopped or missing task ends it only after
 * a grace period, since a job that just posted its result is seen stopped
 * before the result is processed; a day is the ceiling.
 */
final class Run_Monitor {

	public const CHECK_INTERVAL  = 5 * MINUTE_IN_SECONDS;
	public const STOPPED_GRACE   = 10 * MINUTE_IN_SECONDS;
	public const MAX_WAIT        = DAY_IN_SECONDS;
	public const TRIGGER_GRACE   = 2 * MINUTE_IN_SECONDS;
	public const NAMING_MAX_WAIT = HOUR_IN_SECONDS;
	public const APPLYING_MAX    = 15 * MINUTE_IN_SECONDS;
	public const THROTTLE        = 'creator_assistant_categories_check_throttle';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( Config::CHECK_HOOK, array( self::class, 'check' ) );
	}

	/**
	 * Queues the next check of the running analysis, unless one is queued.
	 *
	 * @return void
	 */
	public static function schedule_next(): void {
		if ( false === wp_next_scheduled( Config::CHECK_HOOK ) ) {
			wp_schedule_single_event( time() + self::CHECK_INTERVAL, Config::CHECK_HOOK );
		}
	}

	/**
	 * Runs check(), at most every 30 seconds: for the admin page, which runs
	 * it on load so a dead task shows up even when WP-Cron is slow.
	 *
	 * @return void
	 */
	public static function check_throttled(): void {
		if ( false !== get_transient( self::THROTTLE ) ) {
			return;
		}

		set_transient( self::THROTTLE, 1, 30 );
		self::check();
	}

	/**
	 * Watches the analysis while it is in an intermediate state: pending
	 * (waiting for the clustering job), received (waiting for the naming) or
	 * applying. Design decision: no intermediate state may block the plugin
	 * for good, since the only way out for the user would be editing the
	 * database; so every one of them gets a deadline, and the check keeps
	 * re-scheduling itself until the state leaves it.
	 *
	 * @return void
	 */
	public static function check(): void {
		$state = Run_State::get();

		switch ( $state['status'] ) {
			case Run_State::PENDING:
				self::check_pending( $state );
				break;
			case Run_State::RECEIVED:
				self::check_received( $state );
				break;
			case Run_State::APPLYING:
				self::check_applying( $state );
				break;
		}
	}

	/**
	 * Decides whether the pending analysis keeps waiting or failed.
	 *
	 * @param array<string, mixed> $state The current state.
	 *
	 * @return void
	 */
	private static function check_pending( array $state ): void {
		$started_at = (int) ( $state['started_at'] ?? 0 );

		// The task lookup below takes up to 15 seconds: every write is for the
		// analysis read here, not for a new one started meanwhile.
		$run_id = is_string( $state['run_id'] ?? null ) ? $state['run_id'] : null;

		if ( time() - $started_at > self::MAX_WAIT ) {
			Run_State::fail( array( Run_State::PENDING ), 'timeout', array(), $run_id );
			return;
		}

		// The starter claims the state, then calls the trigger Lambda (15-second
		// timeout) and records triggered_at: two minutes without it mean the
		// request that started the analysis died in between, and no job will
		// ever answer. Without this the run would wait a whole day.
		if ( ! isset( $state['triggered_at'] ) ) {
			if ( time() - $started_at > self::TRIGGER_GRACE ) {
				Run_State::fail( array( Run_State::PENDING ), 'trigger_lost', array(), $run_id );
				return;
			}

			self::schedule_next();
			return;
		}

		$task_arn = $state['task_arn'] ?? null;
		$status   = is_string( $task_arn ) && '' !== $task_arn ? Clustering_Client::task_status( $task_arn ) : null;

		if ( null === $status ) {
			self::schedule_next();
			return;
		}

		if ( 'active' === $status['state'] ) {
			Run_State::transition( array( Run_State::PENDING ), array( 'task_stopped_at' => null ), $run_id );
			self::schedule_next();
			return;
		}

		$stopped_at = (int) ( $state['task_stopped_at'] ?? 0 );

		if ( 0 === $stopped_at ) {
			Run_State::transition( array( Run_State::PENDING ), array( 'task_stopped_at' => time() ), $run_id );
			self::schedule_next();
			return;
		}

		if ( time() - $stopped_at < self::STOPPED_GRACE ) {
			self::schedule_next();
			return;
		}

		Run_State::fail(
			array( Run_State::PENDING ),
			'missing' === $status['state'] ? 'task_missing' : 'task_stopped',
			array(
				'exit_code' => $status['exit_code'],
				'reason'    => $status['reason'],
			),
			$run_id
		);
	}

	/**
	 * Keeps the naming of a received tree going, or gives up on it.
	 *
	 * @param array<string, mixed> $state The current state.
	 *
	 * @return void
	 */
	private static function check_received( array $state ): void {
		// One naming run lasts a few minutes at most (one LLM request with a
		// 120-second timeout, a second one only after a malformed answer), and
		// Naming_Job gives up after three runs that were cut short. An hour
		// leaves room for a WP-Cron that only runs on visits; past it, the
		// naming is not coming.
		if ( time() - (int) ( $state['received_at'] ?? 0 ) > self::NAMING_MAX_WAIT && self::end_naming( $state ) ) {
			return;
		}

		// A received tree whose naming event got lost (lock busy, WP-Cron
		// off, a process killed by the host) would wait forever: queue the
		// naming again.
		if ( false === wp_next_scheduled( Config::NAME_HOOK ) ) {
			wp_schedule_single_event( time(), Config::NAME_HOOK );
		}

		self::schedule_next();
	}

	/**
	 * Fails a naming past its deadline, holding the naming lock so no naming
	 * can be running meanwhile: a naming still waiting for the model is left
	 * to finish (its LLM request ends within minutes), instead of being
	 * failed under it. Same technique as recover_application().
	 *
	 * @param array<string, mixed> $state The received state.
	 *
	 * @return bool False while the lock is busy (a naming is running), true otherwise.
	 */
	private static function end_naming( array $state ): bool {
		$run_id = is_string( $state['run_id'] ?? null ) ? $state['run_id'] : null;

		try {
			Db_Lock::request(
				Config::LOCK . '_naming',
				static function () use ( $run_id ): bool {
					return Run_State::fail( array( Run_State::RECEIVED ), 'naming_timeout', array(), $run_id );
				}
			);

			return true;
		} catch ( Lock_Acquire_Exception $e ) {
			// Still naming: look again at the next check.
			return false;
		}
	}

	/**
	 * Puts a preview back to ready when its application died halfway.
	 *
	 * @param array<string, mixed> $state The current state.
	 *
	 * @return void
	 */
	private static function check_applying( array $state ): void {
		// A live application raises its time limit to 5 minutes: 15 minutes
		// without an end is a dead one (killed by the host, out of memory)
		// on any host that honours the limit. The lock is the proof: MySQL
		// releases it when the applying request's connection closes, so a
		// free lock means nobody is applying. Both are needed, because the
		// claim happens a moment before the lock is taken. Re-applying is
		// safe: categories are reused by name and assignments replaced. A
		// state without applying_at (saved before it existed) counts as stale.
		if ( time() - (int) ( $state['applying_at'] ?? 0 ) > self::APPLYING_MAX && self::recover_application() ) {
			return;
		}

		self::schedule_next();
	}

	/**
	 * Moves a stale application back to ready, holding the apply lock so no
	 * application can be running meanwhile.
	 *
	 * @return bool Whether the state went back to ready; false while the lock is busy.
	 */
	private static function recover_application(): bool {
		try {
			return (bool) Db_Lock::request(
				Config::LOCK . '_apply',
				static function (): bool {
					return Run_State::transition(
						array( Run_State::APPLYING ),
						array(
							'status'      => Run_State::READY,
							'applying_at' => null,
						)
					);
				}
			);
		} catch ( Lock_Acquire_Exception $e ) {
			// Still applying: look again at the next check.
			return false;
		}
	}
}
