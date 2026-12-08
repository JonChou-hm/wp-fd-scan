<?php
namespace Attic\Scan\Rules;

use Attic\Inventory\Installed;
use Attic\Inventory\PrefixMap;
use Attic\Scan\Cursor;
use Attic\Scan\Finding;
use Attic\Support\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Tables outside core's list, unclaimed by any installed plugin, attributed
 * by prefix. Quarantine for a table is a RENAME, never a drop — but that is
 * the action layer; the scan only reports.
 */
final class OrphanTables implements Rule {

	public function id(): string {
		return 'orphan_tables';
	}

	public function label(): string {
		return __( 'Orphaned tables', 'attic-safe-database-audit' );
	}

	public function target_type(): string {
		return Finding::TYPE_TABLE;
	}

	/** Our own storage, by logical suffix. */
	private const OWN_TABLES = [
		'attic_scans',
		'attic_findings',
		'attic_quarantine_batches',
		'attic_quarantine',
		'attic_usage',
	];

	/**
	 * Is this table outside the scope of the current site entirely?
	 *
	 * SHOW TABLE STATUS returns every table in the database, which includes
	 * things this site has no business reporting on:
	 *
	 *  - other sites in a multisite network ($base_prefix . <digits> . '_'),
	 *  - a second WordPress install sharing the database under a different
	 *    prefix, which is common on cheap shared hosting.
	 *
	 * Both look exactly like "unattributable tables" to the attribution map,
	 * and renaming wp_2_posts because it was flagged is the single worst
	 * outcome this plugin could produce. So: only tables under this site's
	 * own prefix are ever candidates.
	 */
	private static function out_of_scope( string $name ): bool {
		global $wpdb;

		if ( 0 !== strncmp( $name, $wpdb->prefix, strlen( $wpdb->prefix ) ) ) {
			return true; // Different install, or a non-WordPress table.
		}

		if ( is_multisite() ) {
			// On the main site $wpdb->prefix === $base_prefix, so subsite
			// tables (wp_2_posts, …) still pass the check above.
			$suffix = substr( $name, strlen( $wpdb->base_prefix ) );
			if ( preg_match( '/^[0-9]+_/', $suffix ) && $wpdb->prefix === $wpdb->base_prefix ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array[] name, bytes, rows
	 */
	public static function candidate_tables(): array {
		global $wpdb;

		$core = array_fill_keys( $wpdb->tables( 'all' ), true );
		foreach ( $wpdb->tables( 'global' ) as $global ) {
			$core[ $global ] = true;
		}
		// Core's own historical tables are not orphans either.
		foreach ( $wpdb->tables( 'old' ) as $old ) {
			$core[ $old ] = true;
		}
		// Our own storage is never a finding — match on the logical suffix
		// regardless of the site's table prefix (e.g. wp_pc_attic_*).
		foreach ( self::OWN_TABLES as $own ) {
			$core[ $wpdb->prefix . $own ] = true;
		}
		// Also exclude anything we quarantined ourselves, plus non-standard
		// nested prefixes (e.g. wp_pc_attic_*).
		$attic_suffix_match = static fn( string $name ) => false !== strpos( $name, '_attic_' )
			|| 0 === strncmp( $name, $wpdb->prefix . 'attic_', strlen( $wpdb->prefix . 'attic_' ) );

		$core = apply_filters( 'attic_protected_tables', $core );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection has no core API; read-only and unique per scan.
		$rows = $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return [];
		}

		$candidates = [];
		foreach ( $rows as $row ) {
			$name = (string) ( $row['Name'] ?? '' );
			if ( '' === $name
				|| isset( $core[ $name ] )
				|| $attic_suffix_match( $name )
				|| self::out_of_scope( $name ) ) {
				continue;
			}
			$candidates[] = [
				'name'  => $name,
				'bytes' => (int) ( $row['Data_length'] ?? 0 ) + (int) ( $row['Index_length'] ?? 0 ),
				'rows'  => (int) ( $row['Rows'] ?? 0 ),
			];
		}

		return $candidates;
	}

	public function batch( Cursor $cursor ): array {
		$installed = Installed::instance();
		$map       = PrefixMap::load();

		$findings = [];

		// Single-pass rule: table counts are small; everything fits one batch.
		if ( $cursor->done ) {
			return [ [], $cursor ];
		}

		$candidate = self::candidate_tables();
		Log::add( 'info', sprintf(
			/* translators: %d: number of tables */
			__( 'Scanning %d database tables…', 'attic-safe-database-audit' ),
			count( $candidate )
		) );

		foreach ( $candidate as $table ) {
			$name       = $table['name'];
			$suffix     = 0 === strncmp( $name, $GLOBALS['wpdb']->prefix, strlen( $GLOBALS['wpdb']->prefix ) )
				? substr( $name, strlen( $GLOBALS['wpdb']->prefix ) )
				: $name;

			$attributed = $map->attribute( $suffix ) ?? $map->attribute( $name );

			// A table you cannot attribute at all is review — unattributable
			// is not the same as unused.
			if ( null === $attributed ) {
				$confidence = Finding::CONF_REVIEW;
				$slug       = null;
				$state      = 'unknown';
			} elseif ( $installed->has_plugin_dir( $attributed['slug'] ) || $attributed['volatile'] ) {
				continue; // Owned by something present on disk: not orphaned.
			} else {
				// Owner absent from disk. Code refs still pending in v1 scan,
				// so honesty caps this at review until reference scanning runs.
				$confidence = Finding::CONF_REVIEW;
				$slug       = $attributed['slug'];
				$state      = 'absent';
			}

			Log::add( 'warn', sprintf(
				/* translators: 1: table name, 2: human-readable size */
				__( 'Flagged: %1$s (%2$s)', 'attic-safe-database-audit' ),
				$name,
				size_format( $table['bytes'] )
			) );

			$findings[] = new Finding(
				[
					'rule'             => $this->id(),
					'target_type'      => Finding::TYPE_TABLE,
					'target_key'       => $name,
					'size_bytes'       => $table['bytes'],
					'confidence'       => $confidence,
					'attributed_slug'  => $slug,
					'attributed_state' => $state,
					'evidence'         => [
						'reason'           => $state,
						'estimated_rows'   => $table['rows'],
						'reclaimable'      => size_format( $table['bytes'] ),
						'reference_scan'   => 'pending',
						'reference_note'   => __( 'Table suffix was not searched against wp-content yet.', 'attic-safe-database-audit' ),
					],
				]
			);
		}

		$total_bytes = array_sum( array_column( $findings, 'size_bytes' ) );

		Log::add( 'info', sprintf(
			/* translators: %d: number of flagged tables */
			__( 'Table scan complete: %d orphaned tables found.', 'attic-safe-database-audit' ),
			count( $findings )
		) );

		$new_cursor = new Cursor(
			0,
			true,
			[
				'total_bytes' => $total_bytes,
				'found'       => count( $findings ),
			]
		);

		return [ $findings, $new_cursor ];
	}
}
