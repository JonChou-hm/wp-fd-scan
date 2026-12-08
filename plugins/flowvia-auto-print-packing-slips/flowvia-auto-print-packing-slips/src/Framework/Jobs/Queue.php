<?php
/**
 * Background jobs and recurring tasks.
 *
 * Uses Action Scheduler when available (bundled with WooCommerce - retries, logs, admin UI under
 * Tools > Scheduled Actions) and falls back to WP-Cron otherwise. Job names are auto-prefixed.
 *
 *   $queue->handle( 'import_batch', fn( array $payload ) => ... );   // in a provider's boot()
 *   $queue->dispatch( 'import_batch', [ 'run_id' => 5, 'offset' => 0 ] );
 *   $queue->recurring( 'cleanup', DAY_IN_SECONDS, fn() => ... );
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Jobs;

use Flowvia\AutoPrintPackingSlips\Framework\Logger;

defined( 'ABSPATH' ) || exit;

final class Queue {

	/** @var array<string, int> hook => interval seconds */
	private array $recurring = array();

	public function __construct( private string $prefix, private Logger $logger ) {}

	public function listen(): void {
		add_filter( 'cron_schedules', array( $this, 'register_intervals' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( 'init', array( $this, 'ensure_recurring' ), 20 );
	}

	public function hook( string $job ): string {
		return $this->prefix . '_job_' . $job;
	}

	/** Register the callback for a job. The callback receives the payload array. */
	public function handle( string $job, callable $callback ): void {
		add_action(
			$this->hook( $job ),
			function ( $payload = array() ) use ( $job, $callback ): void {
				$payload = is_array( $payload ) ? $payload : array();
				try {
					$callback( $payload );
				} catch ( \Throwable $e ) {
					$this->logger->error(
						'Job {job} failed.',
						array(
							'job'       => $job,
							'payload'   => $payload,
							'exception' => $e,
						)
					);
					if ( $this->uses_action_scheduler() ) {
						throw $e; // Lets Action Scheduler mark the action as failed.
					}
				}
			}
		);
	}

	/**
	 * Run a job in the background, optionally after $delay seconds.
	 * $unique: skip when an identical job (same payload) is already pending.
	 */
	public function dispatch( string $job, array $payload = array(), int $delay = 0, bool $unique = false ): void {
		$hook = $this->hook( $job );
		$args = array( $payload );

		if ( $this->uses_action_scheduler() ) {
			if ( $unique && function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, $this->group() ) ) {
				return;
			}
			if ( $delay > 0 ) {
				as_schedule_single_action( time() + $delay, $hook, $args, $this->group() );
			} else {
				as_enqueue_async_action( $hook, $args, $this->group() );
			}
			return;
		}
		if ( $unique && wp_next_scheduled( $hook, $args ) ) {
			return;
		}

		wp_schedule_single_event( time() + $delay, $hook, $args );
	}

	/** Declare a recurring job (scheduled on init; unscheduled on deactivation). */
	public function recurring( string $job, int $interval, ?callable $callback = null ): void {
		$this->recurring[ $this->hook( $job ) ] = max( 60, $interval );
		if ( $callback ) {
			$this->handle( $job, $callback );
		}
	}

	public function ensure_recurring(): void {
		if ( ! $this->recurring ) {
			return;
		}
		$signature = md5( (string) wp_json_encode( $this->recurring ) . ( $this->uses_action_scheduler() ? 'as' : 'cron' ) );
		$check_key = $this->prefix . '_recurring_checked';
		if ( get_transient( $check_key ) === $signature ) {
			return;
		}

		foreach ( $this->recurring as $hook => $interval ) {
			if ( $this->uses_action_scheduler() ) {
				if ( ! as_has_scheduled_action( $hook, null, $this->group() ) ) {
					as_schedule_recurring_action( time() + 60, $interval, $hook, array( array() ), $this->group() );
				}
			} elseif ( ! wp_next_scheduled( $hook, array( array() ) ) ) {
				wp_schedule_event( time() + 60, $this->interval_name( $interval ), $hook, array( array() ) );
			}
		}

		set_transient( $check_key, $signature, HOUR_IN_SECONDS );
	}

	/** @param array<string, array{interval: int, display: string}> $schedules */
	public function register_intervals( array $schedules ): array {
		foreach ( array_unique( $this->recurring ) as $interval ) {
			$schedules[ $this->interval_name( $interval ) ] = array(
				'interval' => $interval,
				/* translators: %d: seconds */
				'display'  => sprintf( __( 'Every %d seconds', 'flowvia-auto-print-packing-slips' ), $interval ),
			);
		}
		return $schedules;
	}

	/** Remove every scheduled job of this plugin (called on deactivation/uninstall). */
	public function clear_all(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), $this->group() );
		}

		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( str_starts_with( (string) $hook, $this->prefix . '_job_' ) ) {
					wp_unschedule_hook( $hook );
				}
			}
		}

		delete_transient( $this->prefix . '_recurring_checked' );
	}

	public function uses_action_scheduler(): bool {
		return function_exists( 'as_enqueue_async_action' ) && (bool) apply_filters( 'flowvia_auto_print_packing_slips_use_action_scheduler', true );
	}

	private function group(): string {
		return $this->prefix;
	}

	private function interval_name( int $interval ): string {
		return $this->prefix . '_every_' . $interval;
	}
}
