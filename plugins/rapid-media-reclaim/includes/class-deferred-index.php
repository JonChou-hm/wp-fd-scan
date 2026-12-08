<?php
/**
 * Durable, revision-bound indexing for visitor source changes.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Source values stay in WordPress; the queue contains only IDs and revisions. */
final class Deferred_Index {
	const HOOK  = 'safe_media_cleaner_deferred_index';
	const FAULT = 'safe_media_cleaner_incremental_fault';

	/** Register the worker without querying the queue on ordinary page loads. */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'step' ) );
	}

	/**
	 * Persist coalesced numeric source IDs. Failure requires a complete rescan.
	 *
	 * @param array $sources Source IDs grouped by scanner phase.
	 * @return bool All jobs were persisted.
	 */
	public static function enqueue( array $sources ): bool {
		global $wpdb;
		$table = Installer::table( 'pending' );
		$rows  = array();
		foreach ( $sources as $phase => $ids ) {
			if ( ! in_array( $phase, array( 'posts', 'terms', 'users', 'files' ), true ) ) {
				self::fault();
				return false;
			}
			foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
				if ( $id ) {
					$rows[] = array( $phase, $id, str_replace( '-', '', wp_generate_uuid4() ), gmdate( 'Y-m-d H:i:s' ) );
				}
			}
		}
		foreach ( array_chunk( $rows, 100 ) as $chunk ) {
			$args = array();
			foreach ( $chunk as $row ) {
				foreach ( $row as $value ) {
					$args[] = $value;
				}
			}
			$sql = "INSERT INTO {$table} (phase,source_id,revision,queued_at) VALUES " . implode( ',', array_fill( 0, count( $chunk ), '(%s,%d,%s,%s)' ) ) . ' ON DUPLICATE KEY UPDATE revision=VALUES(revision),queued_at=VALUES(queued_at),attempts=0';
			if ( false === $wpdb->query( $wpdb->prepare( $sql, $args ) ) ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Internal table; one prepared tuple per bounded source ID, never source values.
				self::fault();
				return false;
			}
		}
		if ( $rows ) {
			self::schedule();
		}
		return true;
	}

	/** Read fresh authoritative pending state; database errors also block cleanup. */
	public static function pending(): bool {
		return self::health()['pending'];
	}

	/** Queue health without exposing source values or database errors. */
	public static function health(): array {
		global $wpdb;
		$table    = Installer::table( 'pending' );
		$attempts = $wpdb->get_var( "SELECT attempts FROM {$table} ORDER BY attempts DESC LIMIT 1" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal identifier and indexed current health; cached negatives could authorize stale cleanup.
		return array(
			'pending' => (bool) $wpdb->last_error || null !== $attempts,
			'failed'  => (bool) $wpdb->last_error || (int) $attempts > 0,
		);
	}

	/** Schedule missing work after activation or maintenance. */
	public static function repair(): void {
		if ( self::pending() ) {
			self::schedule();
		}
	}

	/**
	 * Refresh at most ten sources within a cooperative two-second budget.
	 *
	 * @return array Worker counts; failures retain the revision for retry.
	 * @throws \RuntimeException Internally caught queue failures preserve retry state.
	 * @throws \Throwable Internally caught source failures preserve retry state.
	 */
	public static function step(): array {
		global $wpdb;
		$table  = Installer::table( 'pending' );
		$lock   = 'smc-deferred:' . md5( DB_NAME . ':' . $wpdb->prefix );
		$result = array(
			'processed' => 0,
			'error'     => false,
			'busy'      => false,
		);
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- Live site-scoped worker lock, never cached.
			$result['busy'] = true;
			self::schedule();
			return $result;
		}
		try {
			$deadline = microtime( true ) + 2.0;
			$jobs     = $wpdb->get_results( "SELECT phase,source_id,revision FROM {$table} ORDER BY queued_at,phase,source_id LIMIT 10" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bounded current job snapshot from internal table.
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Could not read pending source IDs.' );
			}
			foreach ( $jobs as $job ) {
				if ( microtime( true ) >= $deadline ) {
					break;
				}
				if ( ! in_array( $job->phase, array( 'posts', 'terms', 'users', 'files' ), true ) || ! (int) $job->source_id ) {
					throw new \RuntimeException( 'Invalid pending source.' );
				}
				// Avoid an object-cache snapshot from before a concurrent publication.
				wp_cache_delete( 'safe_media_cleaner_index_generation', 'options' );
				wp_cache_delete( Scan_Runner::OPTION, 'options' );
				try {
					Scan\Incremental::refresh_sources( array( $job->phase => array( (int) $job->source_id ) ) );
					$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE phase=%s AND source_id=%d AND revision=%s", $job->phase, $job->source_id, $job->revision ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Revision-bound acknowledgement preserves concurrent newer jobs.
					if ( false === $deleted ) {
						throw new \RuntimeException( 'Could not acknowledge pending source.' );
					}
					$result['processed'] += (int) $deleted;
				} catch ( \Throwable $error ) {
					$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET attempts=attempts+1 WHERE phase=%s AND source_id=%d AND revision=%s", $job->phase, $job->source_id, $job->revision ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Best-effort retry counter; the job remains even if this update fails.
					throw $error;
				}
			}
		} catch ( \Throwable $error ) {
			$result['error'] = true;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- Release this connection's advisory lock.
		}
		if ( self::pending() ) {
			self::schedule( $result['error'] ? 60 : 5 );
		}
		return $result;
	}

	/**
	 * Schedule one continuation; hosting cron remains best effort.
	 *
	 * @param int $delay Seconds before next step.
	 */
	private static function schedule( int $delay = 5 ): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK );
		}
	}

	/** Read the fault token directly; an unreadable marker also prevents cleanup. */
	public static function fault_token(): string {
		global $wpdb;
		$token = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::FAULT ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- A cached negative could lose a concurrent persistence fault.
		return $wpdb->last_error ? 'unreadable' : (string) $token;
	}

	/**
	 * Clear only the fault that a successfully completed full scan started with.
	 *
	 * @param string $token Captured startup token.
	 */
	public static function clear_fault( string $token ): void {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", self::FAULT, $token ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- Compare-and-delete cannot erase a later fault; failed deletion preserves protection.
		wp_cache_delete( self::FAULT, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/** Persist a new revision; an older full scan may never clear this fault. */
	private static function fault(): void {
		update_option( self::FAULT, str_replace( '-', '', wp_generate_uuid4() ), false );
	}
}
