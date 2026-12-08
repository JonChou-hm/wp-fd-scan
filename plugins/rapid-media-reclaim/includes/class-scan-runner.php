<?php
/**
 * Runs a full scan in resumable, time-boxed steps.
 *
 * The admin screen drives the scan by calling step() repeatedly. If the screen
 * is closed, a WP-Cron event keeps the scan going in the background.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

use SafeMediaCleaner\Scan\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Scan Runner service. */
final class Scan_Runner {

	const OPTION         = 'safe_media_cleaner_scan_state';
	const LOCK           = 'safe_media_cleaner_scan_lock';
	const CRON_HOOK      = 'safe_media_cleaner_scan_continue';
	const CLEANUP_HOOK   = 'safe_media_cleaner_index_cleanup';
	const CLEANUP_CURSOR = 'safe_media_cleaner_index_cleanup_cursor';

	/** Seconds of work per step. */
	const STEP_SECONDS = 8.0;

	/** Seconds a lock may be held before it is considered stale. */
	const LOCK_TTL = 120;

	/**
	 * Register WordPress hooks.
	 */
	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'cron_step' ) );
		add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup_old_index' ) );
	}

	/**
	 * Return the current scan state.
	 */
	public static function state(): array {
		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		$state = array_merge(
			array(
				'status'      => 'idle',
				'generation'  => 0,
				'phases'      => array(),
				'phase_index' => 0,
				'cursor'      => null,
				'phase_done'  => 0,
				'started_at'  => null,
				'finished_at' => null,
				'error'       => null,
			),
			$state
		);
		return self::present( $state );
	}

	/**
	 * Generation being built by a running scan, or null.
	 */
	public static function building_generation(): ?int {
		$state = get_option( self::OPTION, array() );
		if ( is_array( $state ) && 'running' === ( $state['status'] ?? '' ) ) {
			return (int) $state['generation'];
		}
		return null;
	}

	/**
	 * Return the active scan generation.
	 */
	public static function current_generation(): int {
		return (int) get_option( 'safe_media_cleaner_index_generation', 0 );
	}

	/**
	 * Start a new scan generation.
	 */
	public static function start(): array {
		if ( 'running' === self::raw()['status'] ) {
			return self::state();
		}
		if ( ! class_exists( Engine::class ) ) {
			return self::fail( __( 'The scan engine is not available.', 'rapid-media-reclaim' ) );
		}

		// A cancelled step may still be finishing its batch; wait for it so it
		// cannot write into the new scan, which reuses the generation number.
		$waited = 0;
		while ( ! self::lock() ) {
			if ( $waited >= 15 ) {
				return self::fail( __( 'The previous scan is still stopping. Try again in a few seconds.', 'rapid-media-reclaim' ) );
			}
			usleep( 250000 );
			$waited += 0.25;
		}

		try {
			$state = self::prepare_scan();
		} finally {
			self::unlock();
		}
		self::schedule_cron();

		return self::present( $state );
	}

	/**
	 * Prepare the sources and coverage for a scan.
	 */
	private static function prepare_scan(): array {
		$generation = self::current_generation() + 1;
		self::delete_generation_rows( $generation );

		$engine = new Engine( $generation );
		$phases = array();
		foreach ( $engine->phases() as $phase ) {
			$info     = $engine->phase_info( $phase );
			$phases[] = array(
				'id'    => $phase,
				'label' => (string) $info['label'],
				'total' => max( 0, (int) $info['total'] ),
				'done'  => 0,
			);
		}

		$state = array(
			'status'            => 'running',
			'generation'        => $generation,
			'phases'            => $phases,
			'phase_index'       => 0,
			'cursor'            => null,
			'phase_done'        => 0,
			'started_at'        => time(),
			'finished_at'       => null,
			'error'             => null,
			'incremental_fault' => Deferred_Index::fault_token(),
		);
		self::save( $state );
		return $state;
	}

	/**
	 * Process the next bounded scan step.
	 */
	public static function step(): array {
		$state = self::raw();
		if ( 'running' !== $state['status'] ) {
			return self::state();
		}
		if ( ! self::lock() ) {
			// Another request is working on the scan right now.
			return self::state();
		}

		try {
			$state = self::work( $state );
		} catch ( \Throwable $e ) {
			if ( self::still_running( (int) $state['generation'] ) ) {
				$state['status'] = 'error';
				$state['error']  = $e->getMessage();
				self::save( $state );
			}
		} finally {
			self::unlock();
		}

		if ( 'running' === $state['status'] ) {
			self::schedule_cron();
		} else {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}

		return self::state();
	}

	/**
	 * Cancel the current scan.
	 */
	public static function cancel(): array {
		$state = self::raw();
		if ( 'running' !== $state['status'] ) {
			return self::state();
		}

		$state['status']      = 'cancelled';
		$state['finished_at'] = time();
		self::save( $state );
		wp_clear_scheduled_hook( self::CRON_HOOK );

		// If a step is running right now it sees the cancellation after its
		// current batch and cleans up itself; never delete rows under it.
		if ( self::lock() ) {
			self::delete_generation_rows( (int) $state['generation'] );
			self::unlock();
		}
		return self::state();
	}

	/**
	 * True while the stored state is still the running scan of this generation.
	 *
	 * @param int $generation Generation.
	 */
	private static function still_running( int $generation ): bool {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$fresh = self::raw();
		return 'running' === $fresh['status'] && (int) ( $fresh['generation'] ?? 0 ) === $generation;
	}

	/**
	 * Run the next scheduled scan step.
	 */
	public static function cron_step(): void {
		// The admin screen may also be stepping; the lock keeps them apart.
		try {
			self::step();
		} finally {
			self::repair_continuation();
		}
	}

	/**
	 * Process sources within the current scan time budget.
	 *
	 * @param array $state State.
	 */
	private static function work( array $state ): array {
		$deadline = microtime( true ) + self::step_seconds();
		$engine   = new Engine( (int) $state['generation'] );
		$count    = count( $state['phases'] );

		while ( $state['phase_index'] < $count && microtime( true ) < $deadline ) {
			$index  = $state['phase_index'];
			$phase  = $state['phases'][ $index ]['id'];
			$result = $engine->run( $phase, $state['cursor'], $deadline );

			$state['phase_done']              += max( 0, (int) ( $result['done'] ?? 0 ) );
			$state['phases'][ $index ]['done'] = $state['phase_done'];
			$state['cursor']                   = $result['cursor'] ?? null;

			if ( null === $state['cursor'] ) {
				$state['phases'][ $index ]['done'] = max( $state['phase_done'], $state['phases'][ $index ]['total'] );
				++$state['phase_index'];
				$state['phase_done'] = 0;
			}

			// The scan may have been cancelled (or restarted) while this batch ran.
			if ( ! self::still_running( (int) $state['generation'] ) ) {
				return self::abandon( (int) $state['generation'] );
			}

			// Save progress after every batch so a timeout loses little work.
			self::save( $state );
		}

		if ( $state['phase_index'] >= $count ) {
			if ( ! self::still_running( (int) $state['generation'] ) ) {
				return self::abandon( (int) $state['generation'] );
			}
			$state = self::finish( $state, $engine, $deadline );
		}

		return $state;
	}

	/**
	 * Clean up after a scan that was cancelled while a step was running.
	 *
	 * @param int $generation Generation.
	 */
	private static function abandon( int $generation ): array {
		if ( self::current_generation() !== $generation ) {
			self::delete_generation_rows( $generation );
		}
		return self::raw();
	}

	/**
	 * Publish a completed scan generation.
	 *
	 * @param array  $state State.
	 * @param Engine $engine Engine.
	 * @param float  $deadline Step deadline.
	 */
	private static function finish( array $state, Engine $engine, float $deadline ): array {
		$generation = (int) $state['generation'];

		if ( microtime( true ) >= $deadline ) {
			return $state;
		}
		if ( empty( $state['watch_replayed'] ) ) {
			Request_Watcher::replay( $generation );
			$state['watch_replayed'] = true;
		}
		do {
			$shared                 = self::link_shared_files( $generation, (int) ( $state['shared_cursor'] ?? 0 ) );
			$state['shared_cursor'] = $shared['cursor'];
			self::save( $state );
			if ( ! self::still_running( $generation ) ) {
				return self::abandon( $generation );
			}
		} while ( ! $shared['done'] && microtime( true ) < $deadline );
		if ( ! $shared['done'] ) {
			return $state;
		}
		update_option( 'safe_media_cleaner_index_generation', $generation, false );
		update_option(
			'safe_media_cleaner_last_scan',
			array(
				'finished_at' => time(),
				'duration'    => time() - (int) $state['started_at'],
				'generation'  => $generation,
				'coverage'    => $engine->coverage(),
			),
			false
		);

		$state['status']      = 'done';
		$state['finished_at'] = time();
		$state['cursor']      = null;
		self::save( $state );

		Deferred_Index::clear_fault( (string) ( $state['incremental_fault'] ?? '' ) );
		self::schedule_cleanup();
		Status_Index::schedule();

		return $state;
	}

	/**
	 * Attachments that share one file (WPML/Polylang translations) are in use
	 * when any of them is: record that as evidence on the others.
	 *
	 * @param int $generation Generation.
	 * @param int $after Last processed file-row ID.
	 * @throws \RuntimeException Database read/write failure.
	 */
	private static function link_shared_files( int $generation, int $after ): array {
		global $wpdb;
		$files = Installer::table( 'files' );
		$refs  = Installer::table( 'refs' );
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table identifiers; live cursor batches, values prepared.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$files} WHERE generation=%d AND kind='original' AND id>%d ORDER BY id LIMIT 500", $generation, $after ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read shared-file inventory.' );
		}
		if ( ! $ids ) {
			return array(
				'cursor' => $after,
				'done'   => true,
			);
		}
		$list    = implode( ',', array_map( 'intval', $ids ) );
		$written = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$refs} (attachment_id,strength,source_type,source_id,source_key,context,match_type,generation)
			SELECT DISTINCT other.attachment_id,'strong','shared_file',used.attachment_id,'',%s,'id',%d
			FROM {$files} used
			STRAIGHT_JOIN {$files} other ON other.generation=%d AND other.kind='original' AND other.path=used.path AND other.attachment_id<>used.attachment_id
			WHERE used.id IN ({$list}) AND used.generation=%d AND used.kind='original'
			AND EXISTS (SELECT 1 FROM {$refs} r WHERE r.attachment_id=used.attachment_id AND r.generation=%d AND r.strength='strong' AND r.source_type<>'shared_file')
			AND NOT EXISTS (SELECT 1 FROM {$refs} r WHERE r.attachment_id=other.attachment_id AND r.generation=%d AND r.source_type='shared_file' AND r.source_id=used.attachment_id)",
				__( 'Shares its file with another media item', 'rapid-media-reclaim' ),
				$generation,
				$generation,
				$generation,
				$generation,
				$generation
			)
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( false === $written ) {
			throw new \RuntimeException( 'Could not preserve shared-file usage evidence.' );
		}
		return array(
			'cursor' => (int) max( $ids ),
			'done'   => count( $ids ) < 500,
		);
	}

	/**
	 * Remove rows of one generation, in chunks.
	 *
	 * @param int $generation Generation.
	 */
	private static function delete_generation_rows( int $generation ): void {
		global $wpdb;
		delete_option( 'safe_media_cleaner_crawl_' . $generation );
		delete_option( 'safe_media_cleaner_scan_coverage_' . $generation );
		delete_option( 'safe_media_cleaner_adapter_coverage_' . $generation );
		delete_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_elementor' );
		delete_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_acf' );
		delete_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_database' );
		foreach ( array( 'files', 'refs', 'status' ) as $name ) {
			$table = Installer::table( $name );
			do {
				$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE generation = %d LIMIT 5000", $generation ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			} while ( $deleted > 0 );
		}
	}

	/** Queue cleanup separately from publishing a completed scan. */
	private static function schedule_cleanup(): void {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::CLEANUP_HOOK );
		}
	}

	/**
	 * Delete obsolete index data with a two-second cooperative budget and four-query cap.
	 *
	 * Each SQL delete is limited to 1,000 rows. The scan lock protects publication
	 * and generation reuse. Failed or busy work is retried without changing scan status.
	 * A single database operation cannot be interrupted by the PHP deadline.
	 *
	 * @return array Cleanup progress, never a media deletion result.
	 */
	public static function cleanup_old_index(): array {
		global $wpdb;
		$result = array(
			'deleted' => 0,
			'pending' => false,
			'error'   => false,
		);
		if ( ! self::lock() ) {
			self::schedule_cleanup();
			$result['pending'] = true;
			return $result;
		}
		try {
			wp_cache_delete( 'safe_media_cleaner_index_generation', 'options' );
			wp_cache_delete( self::OPTION, 'options' );
			$generation = self::current_generation();
			$state      = self::raw();
			$building   = 'running' === $state['status'] ? (int) $state['generation'] : $generation;
			$deadline   = microtime( true ) + 2.0;
			// Both protected generations are reread only after acquiring the scan lock.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table names, prepared values, fresh bounded maintenance queries.
			$delete_queries = 0;
			foreach ( array( 'files', 'refs', 'status' ) as $name ) {
				$table = Installer::table( $name );
				for ( $batch = 0; $batch < 2; ++$batch ) {
					if ( microtime( true ) >= $deadline || $delete_queries >= 4 ) {
						$result['pending'] = true;
						break 2;
					}
					++$delete_queries;
					$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE generation NOT IN (%d,%d) LIMIT 1000", $generation, $building ) );
					if ( false === $deleted ) {
						$result['error']   = true;
						$result['pending'] = true;
						break 2;
					}
					$result['deleted'] += $deleted;
					if ( $deleted < 1000 ) {
						break;
					}
					$result['pending'] = true;
				}
			}
			if ( microtime( true ) >= $deadline ) {
				$result['pending'] = true;
			} else {
				$cursor = (string) get_option( self::CLEANUP_CURSOR, '' );
				$names  = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s) AND option_name>%s ORDER BY option_name LIMIT 50", $wpdb->esc_like( 'safe_media_cleaner_scan_coverage_' ) . '%', $wpdb->esc_like( 'safe_media_cleaner_crawl_' ) . '%', $wpdb->esc_like( 'safe_media_cleaner_adapter_' ) . '%', $cursor ) );
				if ( $wpdb->last_error ) {
					$result['error']   = true;
					$result['pending'] = true;
				} else {
					foreach ( $names as $name ) {
						if ( microtime( true ) >= $deadline ) {
							$result['pending'] = true;
							break;
						}
						$cursor = $name;
						if ( preg_match( '/_(?:coverage|crawl|gap)_(\d+)(?:_[a-z]+)?$/', $name, $match ) && ! in_array( (int) $match[1], array( $generation, $building ), true ) ) {
							delete_option( $name );
						}
					}
					$complete = ! $names || end( $names ) === $cursor;
					update_option( self::CLEANUP_CURSOR, $complete && 50 > count( $names ) ? '' : $cursor, false );
					$result['pending'] = $result['pending'] || ! $complete || 50 === count( $names );
				}
			}
			// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		} finally {
			self::unlock();
		}
		if ( $result['pending'] ) {
			self::schedule_cleanup();
		}
		return $result;
	}

	/**
	 * Return the bounded scan step duration.
	 */
	private static function step_seconds(): float {
		$seconds = self::STEP_SECONDS;
		$max     = (int) ini_get( 'max_execution_time' );
		if ( $max > 0 ) {
			$seconds = min( $seconds, max( 2.0, $max / 3 ) );
		}
		return (float) apply_filters( 'safe_media_cleaner_scan_step_seconds', $seconds );
	}

	/** Repair a missing event without running scan work in the maintenance request. */
	public static function repair_continuation(): void {
		wp_cache_delete( self::OPTION, 'options' );
		if ( 'running' === self::raw()['status'] ) {
			self::schedule_cron();
		}
	}

	/**
	 * Schedule the next background scan step.
	 */
	private static function schedule_cron(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::CRON_HOOK );
		}
	}

	/**
	 * Persist a scan failure without publishing partial results.
	 *
	 * @param string $message Message.
	 */
	private static function fail( string $message ): array {
		$state           = self::raw();
		$state['status'] = 'error';
		$state['error']  = $message;
		self::save( $state );
		return self::state();
	}

	/**
	 * Acquire the scan operation lock.
	 */
	private static function lock(): bool {
		global $wpdb;
		$now = time();
		// add_option() is atomic: it fails if the row already exists.
		if ( add_option( self::LOCK, $now, '', false ) ) {
			return true;
		}
		$held = (int) get_option( self::LOCK, 0 );
		if ( $held && $now - $held > self::LOCK_TTL ) {
			// Take over a stale lock only if nobody else did first.
			$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, self::LOCK, (string) $held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			wp_cache_delete( self::LOCK, 'options' );
			return 1 === (int) $taken;
		}
		return false;
	}

	/**
	 * Release the scan operation lock.
	 */
	private static function unlock(): void {
		delete_option( self::LOCK );
	}

	/**
	 * Read the persisted scan state.
	 */
	private static function raw(): array {
		$state = get_option( self::OPTION, array() );
		return array_merge( array( 'status' => 'idle' ), is_array( $state ) ? $state : array() );
	}

	/**
	 * Persist the scan state.
	 *
	 * @param array $state State.
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Public, UI-friendly view of the state.
	 *
	 * @param array $state State.
	 */
	private static function present( array $state ): array {
		$phases = $state['phases'];
		$total  = 0;
		$done   = 0;
		foreach ( $phases as $phase ) {
			$total += (int) $phase['total'];
			$done  += min( (int) $phase['done'], (int) $phase['total'] );
		}
		$index   = min( (int) $state['phase_index'], max( 0, count( $phases ) - 1 ) );
		$current = $phases[ $index ] ?? null;
		$percent = 'done' === $state['status'] ? 100 : ( $total > 0 ? min( 99, (int) floor( $done / $total * 100 ) ) : 0 );

		return array(
			'status'      => $state['status'],
			'phase'       => $current ? $current['id'] : null,
			'phase_label' => 'running' === $state['status'] && $state['phase_index'] >= count( $phases ) ? __( 'Finalizing shared-file evidence', 'rapid-media-reclaim' ) : ( $current ? $current['label'] : null ),
			'phase_index' => (int) $state['phase_index'],
			'phase_count' => count( $phases ),
			'done'        => $done,
			'total'       => $total,
			'percent'     => $percent,
			'started_at'  => $state['started_at'] ? gmdate( 'c', (int) $state['started_at'] ) : null,
			'finished_at' => $state['finished_at'] ? gmdate( 'c', (int) $state['finished_at'] ) : null,
			'error'       => $state['error'],
		);
	}
}
