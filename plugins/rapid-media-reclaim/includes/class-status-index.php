<?php
/**
 * Rebuildable admin-query projection; evidence tables remain authoritative.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Serializes projection building with evidence writes; never authorizes deletion. */
final class Status_Index {
	const HOOK  = 'safe_media_cleaner_status_continue';
	const READY = 'safe_media_cleaner_status_ready';
	const JOB   = 'safe_media_cleaner_status_job';
	const FAULT = 'safe_media_cleaner_status_fault';

	/**
	 * Nested evidence writers share one advisory lock.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/** Register the rebuild worker. */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'step' ) );
	}

	/** Schedule best-effort rebuilding without delaying a list request. */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::HOOK );
		}
	}

	/**
	 * A failed writer lock disables this generation until the next full scan.
	 *
	 * @param int|null $generation Generation used by the calling query.
	 */
	public static function usable( ?int $generation = null ): bool {
		wp_cache_delete( self::READY, 'options' );
		wp_cache_delete( self::FAULT, 'options' );
		$generation = null === $generation ? Scan_Runner::current_generation() : $generation;
		if ( $generation && (int) get_option( self::FAULT, 0 ) !== $generation && (int) get_option( self::READY, 0 ) === $generation ) {
			return true;
		}
		if ( $generation && (int) get_option( self::FAULT, 0 ) !== $generation ) {
			self::schedule();
		}
		return false;
	}

	/**
	 * Invalidate before writing evidence/inventory, including nested writers.
	 *
	 * If the projection lock is busy, evidence may proceed but acceleration stays
	 * disabled for this generation. This avoids trusting a concurrently built copy.
	 *
	 * @param array    $generations Target generations.
	 * @param callable $write Authoritative writer.
	 * @return mixed Writer result.
	 * @throws \RuntimeException Invalidating the old projection failed.
	 */
	public static function write( array $generations, callable $write ) {
		if ( self::$depth ) {
			return $write(); }
		wp_cache_delete( 'safe_media_cleaner_index_generation', 'options' );
		$generation = Scan_Runner::current_generation();
		if ( self::$depth || ! $generation || ! in_array( $generation, array_map( 'intval', $generations ), true ) ) {
			return $write();
		}
		$locked = self::lock();
		if ( ! $locked ) {
			update_option( self::FAULT, $generation, false );
			if ( (int) get_option( self::FAULT, 0 ) !== $generation ) {
				throw new \RuntimeException( 'Could not disable an unavailable status projection.' );
			}
		}
		try {
			delete_option( self::READY );
			delete_option( self::JOB );
			if ( false !== get_option( self::READY, false ) || false !== get_option( self::JOB, false ) ) {
				throw new \RuntimeException( 'Could not invalidate the admin status projection.' );
			}
			++self::$depth;
			try {
				return $write();
			} finally {
				--self::$depth;
			}
		} finally {
			if ( $locked ) {
				self::unlock();
			}
			self::schedule();
		}
	}

	/**
	 * Build at most twenty 500-attachment batches within two cooperative seconds.
	 *
	 * No partially built projection is exposed. Mutations erase the cursor under
	 * the same lock, so rebuilding restarts rather than publishing mixed evidence.
	 *
	 * @return array Worker state.
	 * @throws \RuntimeException Internal read/write failures are caught and returned as error state.
	 */
	public static function step(): array {
		global $wpdb;
		$result = array(
			'done'      => false,
			'error'     => false,
			'processed' => 0,
		);
		if ( ! self::lock() ) {
			self::schedule();
			return $result;
		}
		try {
			foreach ( array( self::READY, self::JOB, self::FAULT, 'safe_media_cleaner_index_generation' ) as $option ) {
				wp_cache_delete( $option, 'options' ); }
			$generation = Scan_Runner::current_generation();
			if ( ! $generation || (int) get_option( self::FAULT, 0 ) === $generation ) {
				$result['error'] = true;
				return $result;
			}
			if ( (int) get_option( self::READY, 0 ) === $generation ) {
				$result['done'] = true;
				return $result;
			}
			$job      = get_option( self::JOB, array() );
			$cursor   = (int) ( is_array( $job ) && (int) ( $job['generation'] ?? 0 ) === $generation ? $job['cursor'] : 0 );
			$deadline = microtime( true ) + 2.0;
			for ( $batch = 0; $batch < 20; ++$batch ) {
				if ( microtime( true ) >= $deadline ) {
					break; }
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table identifiers, bounded fresh projection work, prepared values.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND ID>%d ORDER BY ID LIMIT 500", $cursor ) );
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Could not read status projection sources.' );
				}
				if ( ! $ids ) {
					// Publication of another generation makes this snapshot unusable automatically.
					if ( Scan_Runner::current_generation() === $generation ) {
						update_option( self::READY, $generation, false );
						$result['done'] = (int) get_option( self::READY, 0 ) === $generation;
					}
					break;
				}
				$list    = implode( ',', array_map( 'intval', $ids ) );
				$files   = Installer::table( 'files' );
				$refs    = Installer::table( 'refs' );
				$status  = Installer::table( 'status' );
				$written = $wpdb->query(
					$wpdb->prepare(
						"REPLACE INTO {$status} (generation,attachment_id,used,weak_ref,weak_name,bytes,is_copy)
					SELECT %d,p.ID,COALESCE(r.used,0),COALESCE(r.weak_ref,0),COALESCE(r.weak_name,0),COALESCE(f.b,0),
					EXISTS(SELECT 1 FROM {$files} o STRAIGHT_JOIN {$files} lower_file ON lower_file.generation=o.generation AND lower_file.kind='original' AND lower_file.path=o.path AND lower_file.attachment_id<o.attachment_id WHERE o.generation=%d AND o.kind='original' AND o.attachment_id=p.ID)
					FROM {$wpdb->posts} p
					LEFT JOIN (SELECT attachment_id,MAX(strength='strong') AS used,MAX(strength='weak' AND match_type IN ('id','url')) AS weak_ref,MAX(strength='weak' AND match_type='filename') AS weak_name FROM {$refs} WHERE generation=%d AND attachment_id IN ({$list}) GROUP BY attachment_id) r ON r.attachment_id=p.ID
					LEFT JOIN (SELECT attachment_id,SUM(bytes) AS b FROM {$files} WHERE generation=%d AND attachment_id IN ({$list}) GROUP BY attachment_id) f ON f.attachment_id=p.ID
					WHERE p.ID IN ({$list})",
						$generation,
						$generation,
						$generation,
						$generation
					)
				);
				if ( false === $written ) {
					throw new \RuntimeException( 'Could not write status projection.' );
				}
				// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$cursor = (int) end( $ids );
				$next   = array(
					'generation' => $generation,
					'cursor'     => $cursor,
				);
				update_option( self::JOB, $next, false );
				if ( get_option( self::JOB ) !== $next ) {
					throw new \RuntimeException( 'Could not preserve status projection progress.' );
				}
				$result['processed'] += count( $ids );
			}
		} catch ( \Throwable $error ) {
			$result['error'] = true;
		} finally {
			self::unlock();
			if ( ! $result['done'] && Scan_Runner::current_generation() !== (int) get_option( self::FAULT, 0 ) ) {
				self::schedule();
			}
		}
		return $result;
	}

	/** Acquire the shared builder/writer advisory lock. */
	private static function lock(): bool {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Connection-scoped advisory synchronization cannot be cached.
	}

	/** Release only this connection's advisory lock. */
	private static function unlock(): void {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Connection-scoped advisory synchronization cannot be cached.
	}

	/** Stable per-site lock name, within MySQL's 64-byte bound. */
	private static function lock_name(): string {
		global $wpdb;
		return 'safe_media_cleaner_status_' . md5( DB_NAME . ':' . $wpdb->prefix );
	}
}
