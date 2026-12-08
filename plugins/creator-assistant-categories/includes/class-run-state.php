<?php
/**
 * State of the current analysis.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories;

use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Db_Lock;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One analysis at a time, as a small state machine in an option:
 * idle → pending → received → ready → applying → applied, with failed
 * reachable from pending and received, and applying back to ready when an
 * application fails or dies (Run_Monitor). Design decision: every change goes through
 * transition(), which re-reads the row under a lock and checks the current
 * status, because three actors write it concurrently (the admin, the REST
 * callback from the clustering job, the cron monitor) and a late writer
 * must not undo a newer state. A new analysis starts with begin() (claim the
 * state before any external call) and may be undone with restore();
 * replace() is a plain overwrite, for test fixtures and full resets only.
 */
final class Run_State {

	public const IDLE     = 'idle';
	public const PENDING  = 'pending';
	public const RECEIVED = 'received';
	public const READY    = 'ready';
	public const APPLYING = 'applying';
	public const APPLIED  = 'applied';
	public const FAILED   = 'failed';

	/**
	 * The current state, fresh from the database.
	 *
	 * @return array<string, mixed> Always has 'status'.
	 */
	public static function get(): array {
		// Not autoloaded, so get_option() caches it alone under 'options':
		// drop that copy, another request may have written the row.
		wp_cache_delete( Config::RUN_OPTION, 'options' );

		// A request that saw the option missing cached that in 'notoptions'
		// and would keep reading the default after another request created it.
		$notoptions = wp_cache_get( 'notoptions', 'options' );

		if ( is_array( $notoptions ) && isset( $notoptions[ Config::RUN_OPTION ] ) ) {
			unset( $notoptions[ Config::RUN_OPTION ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}

		$state = get_option( Config::RUN_OPTION, array() );

		return is_array( $state ) && is_string( $state['status'] ?? null ) ? $state : array( 'status' => self::IDLE );
	}

	/**
	 * Replaces the whole state (a new analysis starts from scratch).
	 *
	 * @param array<string, mixed> $state The new state, with 'status'.
	 *
	 * @return void
	 */
	public static function replace( array $state ): void {
		update_option( Config::RUN_OPTION, $state, false );
	}

	/**
	 * Claims the state for a new run: if the status is one of $from, replaces
	 * the WHOLE state (nothing of the old run is kept) and returns the old one.
	 * Done under the lock so two requests cannot both start a run.
	 *
	 * @param string[]             $from  Statuses a run may start from.
	 * @param array<string, mixed> $state The new state, with 'status'.
	 *
	 * @return array<string, mixed>|null The previous state, or null when not claimed (also when the lock is busy).
	 */
	public static function begin( array $from, array $state ): ?array {
		$previous = self::locked(
			'begin',
			static function () use ( $from, $state ): ?array {
				$current = self::get();

				if ( ! in_array( $current['status'], $from, true ) ) {
					return null;
				}

				self::replace( $state );

				return $current;
			},
			null
		);

		return is_array( $previous ) ? $previous : null;
	}

	/**
	 * Puts back the state saved by begin(), if the status still is one of
	 * $from_statuses (nobody moved it on in the meantime).
	 *
	 * @param string[]             $from_statuses Statuses the restore is allowed from.
	 * @param array<string, mixed> $previous      The state begin() returned.
	 *
	 * @return bool Whether the state was restored.
	 */
	public static function restore( array $from_statuses, array $previous ): bool {
		return (bool) self::locked(
			'restore',
			static function () use ( $from_statuses, $previous ): bool {
				if ( ! in_array( self::get()['status'], $from_statuses, true ) ) {
					return false;
				}

				self::replace( $previous );

				return true;
			},
			false
		);
	}

	/**
	 * Merges $changes into the state if its current status is one of $from
	 * and, when $run_id is given, the state still belongs to that analysis.
	 *
	 * Design decision: the status alone cannot tell two analyses apart. A
	 * writer that worked for a long time (the naming of a tree, a check of the
	 * clustering task) can find the same status again, but belonging to a new
	 * analysis started meanwhile, and would write its old result into it. Such
	 * a writer passes the run_id it read when it started. Batch_Receiver passes
	 * none: the clustering job's batch does not say which analysis it is for.
	 *
	 * @param string[]             $from    Statuses the change is allowed from.
	 * @param array<string, mixed> $changes Keys to set; a null value removes the key.
	 * @param string|null          $run_id  Optional. The analysis the change is for; null to check the status only. Default null.
	 *
	 * @return bool Whether the change was applied.
	 */
	public static function transition( array $from, array $changes, ?string $run_id = null ): bool {
		return (bool) self::locked(
			'transition',
			static function () use ( $from, $changes, $run_id ): bool {
				$state = self::get();

				if ( ! in_array( $state['status'], $from, true ) ) {
					return false;
				}

				if ( null !== $run_id && ( $state['run_id'] ?? null ) !== $run_id ) {
					return false;
				}

				foreach ( $changes as $key => $value ) {
					if ( null === $value ) {
						unset( $state[ $key ] );
					} else {
						$state[ $key ] = $value;
					}
				}

				self::replace( $state );

				return true;
			},
			false
		);
	}

	/**
	 * Runs a read-check-write of the state under the state lock. Waits up to
	 * 5 seconds for the lock: the other writers hold it for a moment only.
	 * Any failure (lock busy, database error) is logged and gives $fallback,
	 * so a caller never has to tell the two apart.
	 *
	 * @param string   $context  Name of the calling method, for the log.
	 * @param callable $work     The work under the lock.
	 * @param mixed    $fallback What to return when the work could not run or failed.
	 *
	 * @return mixed What $work returned, or $fallback.
	 */
	private static function locked( string $context, callable $work, $fallback ) {
		try {
			return Db_Lock::request( Config::LOCK . '_state', $work, 5 );
		} catch ( Throwable $e ) {
			Plugin::log( '[creator-assistant-categories] Run_State::' . $context . ': ' . $e->getMessage() );

			return $fallback;
		}
	}

	/**
	 * Moves the analysis to failed with an error code.
	 *
	 * @param string[]             $from   Statuses the failure is allowed from.
	 * @param string               $error  Error code shown by the admin page.
	 * @param array<string, mixed> $detail Optional. Extra data for the message. Default none.
	 * @param string|null          $run_id Optional. The analysis that failed, see transition(). Default null.
	 *
	 * @return bool Whether the state changed.
	 */
	public static function fail( array $from, string $error, array $detail = array(), ?string $run_id = null ): bool {
		$failed = self::transition(
			$from,
			array(
				'status'       => self::FAILED,
				'error'        => $error,
				'error_detail' => $detail,
				'failed_at'    => time(),
				// The received tree can be large and a failed analysis never
				// uses it again: do not keep it in the option.
				'raw_tree'     => null,
			),
			$run_id
		);

		// Log only a failure that really happened, not a late caller that lost the race.
		if ( $failed ) {
			Plugin::log( '[creator-assistant-categories] analysis failed: ' . $error . ' ' . wp_json_encode( $detail ) );
		}

		return $failed;
	}
}
