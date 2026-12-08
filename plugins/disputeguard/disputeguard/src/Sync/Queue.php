<?php
/**
 * Action Scheduler wrapper (group "disputeguard").
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Sync;

use DisputeGuard\WooCommerce\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues background jobs with per-args de-duplication and exponential backoff.
 */
class Queue {

	/**
	 * Retry delays in seconds (mirrors the platform's callback backoff).
	 *
	 * @var int[]
	 */
	const BACKOFF = array( 60, 300, 1800, 7200, 21600 );

	const MAX_ATTEMPTS = 5;

	/**
	 * Whether Action Scheduler is loaded.
	 */
	public function available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_schedule_single_action' );
	}

	/**
	 * Enqueue an async action unless an identical one is already pending.
	 *
	 * @param string               $hook Hook.
	 * @param array<string, mixed> $args Args.
	 * @return bool True when a new action was enqueued.
	 */
	public function enqueue( string $hook, array $args = array() ): bool {
		if ( ! $this->available() || $this->is_pending( $hook, $args ) ) {
			return false;
		}
		return (bool) as_enqueue_async_action( $hook, $args, Config::AS_GROUP );
	}

	/**
	 * Schedule an action in $delay seconds.
	 *
	 * @param string               $hook  Hook.
	 * @param array<string, mixed> $args  Args.
	 * @param int                  $delay Seconds from now.
	 */
	public function schedule( string $hook, array $args, int $delay ): bool {
		if ( ! $this->available() ) {
			return false;
		}
		return (bool) as_schedule_single_action( time() + max( 1, $delay ), $hook, $args, Config::AS_GROUP );
	}

	/**
	 * Whether a pending (not yet running) action exists for hook + args.
	 *
	 * @param string               $hook Hook.
	 * @param array<string, mixed> $args Args.
	 */
	public function is_pending( string $hook, array $args = array() ): bool {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return false;
		}
		$ids = as_get_scheduled_actions(
			array(
				'hook'     => $hook,
				'args'     => $args,
				'group'    => Config::AS_GROUP,
				'status'   => 'pending',
				'per_page' => 1,
			),
			'ids'
		);
		return ! empty( $ids );
	}

	/**
	 * Cancel all pending actions for a hook in the plugin's group, whatever their args.
	 *
	 * @param string $hook Hook.
	 */
	public function cancel( string $hook ): void {
		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! class_exists( '\ActionScheduler' ) ) {
			return;
		}
		for ( $guard = 0; $guard < 20; $guard++ ) {
			$ids = as_get_scheduled_actions(
				array(
					'hook'     => $hook,
					'group'    => Config::AS_GROUP,
					'status'   => 'pending',
					'per_page' => 100,
				),
				'ids'
			);
			if ( empty( $ids ) ) {
				return;
			}
			foreach ( $ids as $id ) {
				\ActionScheduler::store()->cancel_action( (int) $id );
			}
		}
	}

	/**
	 * Cancel everything in the plugin's group.
	 */
	public function cancel_all(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), Config::AS_GROUP );
		}
	}

	/**
	 * Delay before retry number $attempt (1-based), honouring Retry-After when larger.
	 *
	 * @param int $attempt     Attempt number that just failed (1 = first failure).
	 * @param int $retry_after Server Retry-After seconds.
	 */
	public static function backoff( int $attempt, int $retry_after = 0 ): int {
		$index = min( max( 1, $attempt ), count( self::BACKOFF ) ) - 1;
		return max( self::BACKOFF[ $index ], $retry_after );
	}
}
