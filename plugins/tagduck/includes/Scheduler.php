<?php
/**
 * Thin, mockable wrapper around Action Scheduler (group `tagduck`).
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * All background hooks of the plugin are scheduled through this class so
 * they share one group and tests can mock it.
 */
class Scheduler {

	public const GROUP = 'tagduck';

	/** Transient that limits async-runner requests. */
	public const KICK_TRANSIENT = 'tagduck_kick';

	/** Minimum seconds between two async-runner requests. */
	public const KICK_INTERVAL = 3;

	/**
	 * Whether Action Scheduler is loaded (false when vendor/ is missing).
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return function_exists( 'as_schedule_single_action' );
	}

	/**
	 * Whether the Action Scheduler store may be used (after `init`).
	 *
	 * @return bool
	 */
	private function is_ready(): bool {
		return did_action( 'action_scheduler_init' ) > 0 || did_action( 'init' ) > 0;
	}

	/**
	 * Schedules a single action.
	 *
	 * Action Scheduler's data store is only usable after `init`
	 * (`action_scheduler_init`); calling earlier triggers `_doing_it_wrong()`.
	 * Before that this method does nothing and returns 0, so callers must
	 * schedule from `init` or later.
	 *
	 * @param int                     $timestamp Unix time to run at.
	 * @param string                  $hook      Action hook.
	 * @param array<int|string,mixed> $args Arguments (also identify the action for unique/has/unschedule).
	 * @param bool                    $unique    Do not schedule when an identical pending action exists.
	 * @return int Action ID, 0 when not scheduled (unavailable, too early or not unique).
	 */
	public function schedule_single( int $timestamp, string $hook, array $args = array(), bool $unique = true ): int {
		if ( ! $this->is_available() || ! $this->is_ready() ) {
			return 0;
		}

		$action_id = (int) as_schedule_single_action( $timestamp, $hook, $args, self::GROUP, $unique );
		if ( Timing::enabled() ) {
			Timing::event(
				'action_scheduled',
				array(
					'hook'          => $hook,
					'job'           => isset( $args[0] ) && is_int( $args[0] ) ? $args[0] : null,
					'scheduled_for' => $timestamp,
					'delay'         => $timestamp - time(),
					'reason'        => $action_id > 0 ? 'scheduled' : 'not_scheduled',
				)
			);
		}

		return $action_id;
	}

	/**
	 * Asks Action Scheduler's own async runner to start processing due actions right now, instead of waiting for the
	 * next WP-Cron tick (which on low-traffic sites can be minutes away). Non-blocking (the library posts to
	 * admin-ajax without waiting for the answer) and best effort: when the runner class is missing, Action Scheduler
	 * does not want an async run (nothing due, too many batches, filter `action_scheduler_allow_async_request_runner`),
	 * or anything throws, nothing changes and the work is picked up by WP-Cron as before.
	 *
	 * The request is made at most once per KICK_INTERVAL seconds so a burst of calls does not fire a burst of loopbacks.
	 *
	 * @return bool Whether an async run was requested.
	 */
	public function kick(): bool {
		$reason = 'unavailable';
		$done   = false;
		if ( $this->is_available() && $this->is_ready() ) {
			$reason = 'throttled';
			if ( false === get_transient( self::KICK_TRANSIENT ) ) {
				set_transient( self::KICK_TRANSIENT, 1, self::KICK_INTERVAL );
				try {
					$done = $this->dispatch_async();
				} catch ( \Throwable $e ) {
					$done = false;
				}
				$reason = $done ? 'dispatched' : 'failed';
			}
		}
		if ( Timing::enabled() ) {
			Timing::event( 'kick', array( 'reason' => $reason ) );
		}

		return $done;
	}

	/**
	 * Runs Action Scheduler's async request runner (the same class its own `shutdown` hook uses, minus the admin-only
	 * and once-a-minute guards that make it useless for a REST request).
	 *
	 * @return bool False when the runner is not there or threw.
	 */
	protected function dispatch_async(): bool {
		$runner_class = 'ActionScheduler_AsyncRequest_QueueRunner';
		if ( ! class_exists( $runner_class ) || ! class_exists( 'ActionScheduler' ) ) {
			return false;
		}
		try {
			$store  = call_user_func( array( 'ActionScheduler', 'store' ) );
			$runner = new $runner_class( $store );
			if ( ! is_callable( array( $runner, 'maybe_dispatch' ) ) ) {
				return false;
			}
			$runner->maybe_dispatch();

			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Cancels the next pending action matching hook + args.
	 *
	 * @param string                  $hook Action hook.
	 * @param array<int|string,mixed> $args Arguments.
	 * @return void
	 */
	public function unschedule( string $hook, array $args = array() ): void {
		if ( $this->is_available() ) {
			as_unschedule_action( $hook, $args, self::GROUP );
		}
	}

	/**
	 * Cancels every pending action of a hook (or of the whole group when empty).
	 *
	 * @param string                  $hook Action hook ('' = all hooks of the group).
	 * @param array<int|string,mixed> $args Arguments.
	 * @return void
	 */
	public function unschedule_all( string $hook = '', array $args = array() ): void {
		if ( $this->is_available() ) {
			as_unschedule_all_actions( $hook, $args, self::GROUP );
		}
	}

	/**
	 * Whether a pending or running action matches.
	 *
	 * @param string                  $hook Action hook.
	 * @param array<int|string,mixed> $args Arguments.
	 * @return bool
	 */
	public function has_scheduled( string $hook, array $args = array() ): bool {
		return $this->is_available() && as_has_scheduled_action( $hook, $args, self::GROUP );
	}

	/**
	 * Timestamp of the next pending action (now when one is running), or null.
	 *
	 * @param string                  $hook Action hook.
	 * @param array<int|string,mixed> $args Arguments.
	 * @return int|null
	 */
	public function next_scheduled( string $hook, array $args = array() ): ?int {
		if ( ! $this->is_available() ) {
			return null;
		}
		$next = as_next_scheduled_action( $hook, $args, self::GROUP );
		if ( true === $next ) {
			return time();
		}

		return is_int( $next ) ? $next : null;
	}

	/**
	 * Whether a PENDING (not running) action matches. A running action is
	 * ignored on purpose: Action Scheduler keeps the unique key of running
	 * actions, so the `unique` flag would reject a worker re-scheduling itself
	 * (or an event arriving while it runs) and the wake-up would be lost.
	 *
	 * @param string                  $hook Action hook.
	 * @param array<int|string,mixed> $args Arguments.
	 * @return bool
	 */
	public function has_pending( string $hook, array $args = array() ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}
		$query = array(
			'hook'     => $hook,
			'group'    => self::GROUP,
			'status'   => 'pending',
			'per_page' => 1,
		);
		if ( array() !== $args ) {
			$query['args'] = $args;
		}

		return array() !== as_get_scheduled_actions( $query, 'ids' );
	}

	/**
	 * Whether an action of the hook + args is running right now.
	 *
	 * @param string                  $hook Action hook.
	 * @param array<int|string,mixed> $args Arguments.
	 * @return bool
	 */
	public function has_in_progress( string $hook, array $args = array() ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}
		$query = array(
			'hook'     => $hook,
			'group'    => self::GROUP,
			'status'   => 'in-progress',
			'per_page' => 1,
		);
		if ( array() !== $args ) {
			$query['args'] = $args;
		}

		return array() !== as_get_scheduled_actions( $query, 'ids' );
	}

	/**
	 * Schedules the action unless one is already pending (an earlier or later
	 * pending one is left alone).
	 *
	 * @param int                     $timestamp Unix time to run at.
	 * @param string                  $hook      Action hook.
	 * @param array<int|string,mixed> $args      Arguments.
	 * @return int Action ID, 0 when not scheduled.
	 */
	public function ensure( int $timestamp, string $hook, array $args = array() ): int {
		if ( $this->has_pending( $hook, $args ) ) {
			return 0;
		}

		return $this->schedule_single( $timestamp, $hook, $args, false );
	}

	/**
	 * Replaces any pending action of the same hook + args by one at `$timestamp`.
	 *
	 * @param int                     $timestamp Unix time to run at.
	 * @param string                  $hook      Action hook.
	 * @param array<int|string,mixed> $args      Arguments.
	 * @return int Action ID, 0 when not scheduled.
	 */
	public function replace( int $timestamp, string $hook, array $args = array() ): int {
		if ( ! $this->is_available() || ! $this->is_ready() ) {
			return 0;
		}
		as_unschedule_all_actions( $hook, $args, self::GROUP );

		return $this->schedule_single( $timestamp, $hook, $args, false );
	}

	/**
	 * Makes sure the action runs no later than `$timestamp`: nothing happens when a pending
	 * action is already due at or before that time (a deliberate later backoff is therefore
	 * only replaced by an earlier wake-up, and an earlier one is never pushed back).
	 *
	 * @param int                     $timestamp Unix time to run at the latest.
	 * @param string                  $hook      Action hook.
	 * @param array<int|string,mixed> $args      Arguments.
	 * @return int Action ID, 0 when not scheduled.
	 */
	public function ensure_by( int $timestamp, string $hook, array $args = array() ): int {
		$next = $this->earliest_pending( $hook, $args );
		if ( null !== $next && $next <= $timestamp ) {
			return 0;
		}

		return $this->replace( $timestamp, $hook, $args );
	}

	/**
	 * Timestamp of the earliest PENDING action matching hook + args, or null. Unlike
	 * next_scheduled() a running action is ignored (it would otherwise count as "now" and hide
	 * a later pending one).
	 *
	 * @param string                  $hook Action hook.
	 * @param array<int|string,mixed> $args Arguments.
	 * @return int|null
	 */
	public function earliest_pending( string $hook, array $args = array() ): ?int {
		if ( ! $this->is_available() ) {
			return null;
		}
		$query = array(
			'hook'     => $hook,
			'group'    => self::GROUP,
			'status'   => 'pending',
			'orderby'  => 'date',
			'order'    => 'ASC',
			'per_page' => 1,
		);
		if ( array() !== $args ) {
			$query['args'] = $args;
		}
		foreach ( as_get_scheduled_actions( $query ) as $action ) {
			$date = $action->get_schedule()->get_date();

			return null === $date ? null : $date->getTimestamp();
		}

		return null;
	}

	/**
	 * Whether any pending action of the group is overdue by more than `$seconds`
	 * (WP-Cron / the Action Scheduler runner is not running).
	 *
	 * @param int $seconds Tolerated delay.
	 * @param int $now     Current time.
	 * @return bool
	 */
	public function has_overdue( int $seconds, int $now ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		return array() !== as_get_scheduled_actions(
			array(
				'group'        => self::GROUP,
				'status'       => 'pending',
				'date'         => $now - $seconds,
				'date_compare' => '<=',
				'per_page'     => 1,
			),
			'ids'
		);
	}
}
