<?php
namespace Attic\Schedule;

use Attic\Scan\Finding;

defined( 'ABSPATH' ) || exit;

/**
 * Compares two scans to identify new and resolved findings.
 *
 * A "fingerprint" is sha1(rule|type|key) — the same finding across scans
 * has the same fingerprint. New = present in current but not previous.
 * Resolved = present in previous but not current.
 */
final class Comparison {

	/**
	 * Compare two scans and return new/resolved/unchanged findings.
	 *
	 * @param int $current_scan_id  The newer scan.
	 * @param int $previous_scan_id The older scan to compare against.
	 * @return array{new: array<int,array>, resolved: array<int,array>, unchanged: array<int,array>}
	 */
	public static function compare( int $current_scan_id, int $previous_scan_id ): array {
		global $wpdb;

		$current  = self::load_fingerprints( $current_scan_id );
		$previous = self::load_fingerprints( $previous_scan_id );

		$current_keys  = array_keys( $current );
		$previous_keys = array_keys( $previous );

		$new_fingerprints      = array_diff( $current_keys, $previous_keys );
		$resolved_fingerprints = array_diff( $previous_keys, $current_keys );
		$unchanged_fingerprints = array_intersect( $current_keys, $previous_keys );

		return [
			'new'       => self::collect_findings( $current, $new_fingerprints ),
			'resolved'  => self::collect_findings( $previous, $resolved_fingerprints ),
			'unchanged' => self::collect_findings( $current, $unchanged_fingerprints ),
		];
	}

	/**
	 * Get the previous completed scan ID before the given scan.
	 *
	 * @param int $scan_id The current scan ID.
	 * @return int|null Previous scan ID, or null if this is the first scan.
	 */
	public static function previous_scan_id( int $scan_id ): ?int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; single row, not cacheable.
		$previous_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}attic_scans
				WHERE status = 'done' AND id < %d
				ORDER BY id DESC LIMIT 1",
				$scan_id
			)
		);

		return $previous_id ? (int) $previous_id : null;
	}

	/**
	 * Load all findings for a scan keyed by fingerprint.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array<string,array> fingerprint => row data.
	 */
	private static function load_fingerprints( int $scan_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; scan findings lookup, not cacheable.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, rule, target_type, target_key, size_bytes, confidence,
				attributed_slug, code_refs, prefix_refs, state, fingerprint
				FROM {$wpdb->prefix}attic_findings
				WHERE scan_id = %d",
				$scan_id
			),
			ARRAY_A
		);

		$by_fingerprint = [];
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$by_fingerprint[ $row['fingerprint'] ] = $row;
			}
		}

		return $by_fingerprint;
	}

	/**
	 * Collect full row data for a set of fingerprints.
	 *
	 * @param array<string,array> $findings    fingerprint => row.
	 * @param \ArrayAccess|array  $fingerprints Fingerprints to collect.
	 * @return array<int,array>
	 */
	private static function collect_findings( array $findings, $fingerprints ): array {
		$collected = [];
		foreach ( $fingerprints as $fp ) {
			if ( isset( $findings[ $fp ] ) ) {
				$collected[] = $findings[ $fp ];
			}
		}
		return $collected;
	}
}
