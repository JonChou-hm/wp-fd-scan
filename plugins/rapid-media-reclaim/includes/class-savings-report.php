<?php
/**
 * Truthful, bounded operation history and logical storage reports.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reports cannot authorize cleanup, reset history or backfill past deletions. */
final class Savings_Report {
	/** Return tracked facts; null denotes unknown, never zero. */
	public static function status(): array {
		try {
			return Quarantine::recovery_operation(
				static function () {
					return self::read_status();
				}
			);
		} catch ( \RuntimeException $error ) {
			return array(
				'version'                           => Operation_Ledger::VERSION,
				'status'                            => 'busy',
				'tracking_started_at'               => get_option( Operation_Ledger::STARTED, null ),
				'logical_bytes'                     => true,
				'physical_disk_allocation'          => null,
				'estimated_reclaimable_bytes'       => null,
				'current_quarantine_bytes'          => null,
				'known_quarantine_bytes'            => null,
				'cumulative_quarantined_bytes'      => null,
				'cumulative_restored_bytes'         => null,
				'cumulative_verified_removed_bytes' => null,
				'pending_files'                     => null,
				'pending_bytes'                     => null,
				'pending_records'                   => null,
				'unknown_operation_files'           => null,
				'unknown_operation_bytes'           => null,
				'unknown_storage_files'             => null,
				'unknown_storage_bytes'             => null,
				'legacy_active_records'             => null,
				'untracked_records'                 => null,
				'oldest_storage_observation_at'     => null,
				'coverage'                          => __( 'A media operation is running. Refresh the report after it finishes; totals are currently unknown.', 'rapid-media-reclaim' ),
				'action_required'                   => __( 'Refresh Tools to retry the report.', 'rapid-media-reclaim' ),
			);
		}
	}

	/** Read a consistent report while holding the existing media operation lock. */
	private static function read_status(): array {
		global $wpdb;
		$p = Installer::table( 'ledger_payloads' );
		$e = Installer::table( 'ledger_events' );
		$q = Installer::table( 'quarantine' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal tables; covering journal indexes, no library scan or filesystem walk.
		$events          = $wpdb->get_results( "SELECT operation,result,COUNT(*) AS files,COALESCE(SUM(bytes),0) AS bytes FROM {$e} GROUP BY result,operation", ARRAY_A );
		$error           = (bool) $wpdb->last_error;
		$states          = $wpdb->get_results( "SELECT storage_state,COUNT(*) AS files,COALESCE(SUM(bytes),0) AS bytes,MIN(updated_at) AS observed_at FROM {$p} GROUP BY storage_state", ARRAY_A );
		$error           = $error || (bool) $wpdb->last_error;
		$legacy          = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$q} q WHERE q.status=%s AND q.owner_id=0 AND (SELECT COUNT(*) FROM {$p} p WHERE p.record_id=q.id) < COALESCE((SELECT p.manifest_files FROM {$p} p WHERE p.record_id=q.id LIMIT 1),1)", 'quarantined' ) );
		$error           = $error || (bool) $wpdb->last_error;
		$old             = $wpdb->get_var( "SELECT COUNT(*) FROM {$q} q WHERE q.owner_id=0 AND NOT EXISTS (SELECT 1 FROM {$p} p WHERE p.record_id=q.id)" );
		$error           = $error || (bool) $wpdb->last_error;
		$pending_records = $wpdb->get_var( "SELECT COUNT(*) FROM {$q} WHERE ledger_pending=1" );
		$error           = $error || (bool) $wpdb->last_error;
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$out = array(
			'version'                           => Operation_Ledger::VERSION,
			'status'                            => $error ? 'unavailable' : 'tracked',
			'tracking_started_at'               => get_option( Operation_Ledger::STARTED, null ),
			'logical_bytes'                     => true,
			'physical_disk_allocation'          => null,
			'estimated_reclaimable_bytes'       => null,
			'current_quarantine_bytes'          => null,
			'known_quarantine_bytes'            => 0,
			'cumulative_quarantined_bytes'      => 0,
			'cumulative_restored_bytes'         => 0,
			'cumulative_verified_removed_bytes' => 0,
			'pending_files'                     => 0,
			'pending_bytes'                     => 0,
			'pending_records'                   => $error ? null : (int) $pending_records,
			'unknown_operation_files'           => 0,
			'unknown_operation_bytes'           => 0,
			'unknown_storage_files'             => 0,
			'unknown_storage_bytes'             => 0,
			'legacy_active_records'             => $error ? null : (int) $legacy,
			'untracked_records'                 => $error ? null : (int) $old,
			'oldest_storage_observation_at'     => null,
			'coverage'                          => __( 'Tracking starts with this ledger. Earlier statuses do not prove deletion. Storage is the last identity-checked observation; external changes may remain unknown until reconciliation. Backups and physical disk allocation are not measured.', 'rapid-media-reclaim' ),
			'action_required'                   => __( 'Retry incomplete operations in Quarantine. Database failures require checking writes; hourly maintenance observes up to 20 tracked payloads under the media lock. Large or unsafe payloads remain unknown. Unknown historical removals cannot be reconstructed.', 'rapid-media-reclaim' ),
		);
		if ( $error ) {
			foreach ( array( 'known_quarantine_bytes', 'cumulative_quarantined_bytes', 'cumulative_restored_bytes', 'cumulative_verified_removed_bytes', 'pending_files', 'pending_bytes', 'unknown_storage_bytes', 'unknown_operation_files', 'unknown_operation_bytes', 'unknown_storage_files' ) as $key ) {
				$out[ $key ] = null;
			}
			return $out;
		}
		$names = array(
			'quarantine' => 'quarantined',
			'restore'    => 'restored',
			'remove'     => 'verified_removed',
		);
		foreach ( $events as $event ) {
			if ( 'verified' === $event['result'] ) {
				$out[ 'cumulative_' . $names[ $event['operation'] ] . '_bytes' ] += (int) $event['bytes'];
			} elseif ( 'pending' === $event['result'] ) {
				$out['pending_files'] += (int) $event['files'];
				$out['pending_bytes'] += (int) $event['bytes'];
			} elseif ( 'unknown' === $event['result'] ) {
				$out['unknown_operation_files'] += (int) $event['files'];
				$out['unknown_operation_bytes'] += (int) $event['bytes'];
			}
		}
		foreach ( $states as $state ) {
			if ( 'present' === $state['storage_state'] ) {
				$out['known_quarantine_bytes'] += (int) $state['bytes'];
			} elseif ( 'unknown' === $state['storage_state'] ) {
				$out['unknown_storage_files'] += (int) $state['files'];
				$out['unknown_storage_bytes'] += (int) $state['bytes'];
			}
			$out['oldest_storage_observation_at'] = min( $out['oldest_storage_observation_at'] ?? $state['observed_at'], $state['observed_at'] );
		}
		if ( ! $legacy && ! $out['unknown_storage_files'] && ! $out['pending_files'] && ! $pending_records ) {
			$out['current_quarantine_bytes'] = $out['known_quarantine_bytes'];
		}
		// Dashboard snapshot only: opening a report never scans the media library.
		$estimate                           = get_option( 'safe_media_cleaner_ledger_estimate', array() );
		$out['estimate_observed_at']        = $estimate['observed_at'] ?? null;
		$out['estimated_reclaimable_bytes'] = $estimate['bytes'] ?? null;

		return $out;
	}

	/**
	 * Reuse an already requested dashboard summary; never initiate a library scan.
	 *
	 * @param array $summary Existing inventory summary.
	 */
	public static function remember_estimate( array $summary ): void {
		update_option(
			'safe_media_cleaner_ledger_estimate',
			array(
				'bytes'       => (int) $summary['bytes']['unused'],
				'observed_at' => current_time( 'mysql', true ),
			),
			false
		);
	}

	/**
	 * Indexed, ascending cursor history; no private identities, paths or user values.
	 *
	 * @param int $after Exclusive event ID.
	 * @param int $limit Page limit (1..100).
	 */
	public static function history( int $after = 0, int $limit = 50 ): array {
		global $wpdb;
		$table = Installer::table( 'ledger_events' );
		$limit = max( 1, min( 100, $limit ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id,version,record_id,attachment_id,operation,result,bytes,coverage,created_at,updated_at FROM {$table} WHERE id>%d ORDER BY id LIMIT %d", max( 0, $after ), $limit + 1 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded primary-key cursor.
		if ( $wpdb->last_error ) {
			return array(
				'status' => 'unavailable',
				'items'  => array(),
				'next'   => null,
			);
		}
		$more = count( $rows ) > $limit;
		$rows = array_slice( $rows, 0, $limit );
		foreach ( $rows as &$row ) {
			$row['bytes']          = (int) $row['bytes'];
			$row['verified_bytes'] = 'verified' === $row['result'] ? $row['bytes'] : 0;
			$row['count']          = 1;
		}
		unset( $row );
		return array(
			'status' => 'tracked',
			'items'  => $rows,
			'next'   => $more ? (int) end( $rows )['id'] : null,
		);
	}
	/** Report-only context: no resume/challenge identifiers or freeform errors. */
	public static function context(): array {
		$scan                      = Scan_Runner::state();
		$scan_summary              = array_intersect_key( $scan, array_flip( array( 'status', 'phase', 'phase_index', 'phase_count', 'done', 'total', 'percent', 'started_at', 'finished_at' ) ) );
		$scan_summary['has_error'] = ! empty( $scan['error'] );
		$observation               = array_intersect_key( Server_Watch::status(), array_flip( array( 'mode', 'enabled', 'fallback_mode', 'verified_at', 'expires_at', 'coverage_gap_at', 'elapsed_seconds', 'required_days', 'verified_window_complete', 'coverage' ) ) );
		$merges                    = array();
		foreach ( Merge::recent() as $job ) {
			$merges[] = array_intersect_key( $job, array_flip( array( 'status', 'cursor', 'sources', 'canonical', 'retired', 'created', 'files_retained', 'retirement_allowed' ) ) );
		}
		return array(
			'scan'        => $scan_summary,
			'observation' => $observation,
			'merge_jobs'  => $merges,
		);
	}
}
