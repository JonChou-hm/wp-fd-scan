<?php
namespace Attic\Scan\Rules;

use Attic\Inventory\PrefixMap;
use Attic\Reference\Index;
use Attic\Reference\Indexer;
use Attic\Support\Log;
use Attic\Support\Settings;
use Attic\Scan\Cursor;
use Attic\Scan\Finding;

defined( 'ABSPATH' ) || exit;

/**
 * The differentiator, as a scan phase. Collects the needle set from the
 * current scan's open findings, streams wp-content once (budgeted across
 * ticks), then promotes or demotes each finding on code evidence.
 *
 * Promotion rule: high confidence requires no literal AND no prefix hit,
 * plus whatever per-rule conditions already hold. Any weak signal is enough
 * to keep a finding at review — a false "orphaned" costs more than a missed
 * one.
 *
 * Degrade honestly: if the filesystem is unreadable every finding is marked
 * unverified and stays at review.
 */
final class ReferenceScan implements Rule {

	private const FILES_PER_TICK = 80;

	/**
	 * Ceiling on the cached file inventory, in bytes of serialized payload.
	 *
	 * Without a persistent object cache a transient is a row in wp_options,
	 * so caching a 30k-file inventory means writing megabytes into the very
	 * table this plugin exists to keep tidy — and on hosts with a small
	 * max_allowed_packet the write fails outright. Past this size we re-walk
	 * the tree each tick instead: slower, but honest and bounded.
	 */
	private const MAX_CACHED_INVENTORY_BYTES = 262144; // 256 KB.

	public function id(): string {
		return 'reference_scan';
	}

	public function label(): string {
		return __( 'Reference scanning', 'attic-safe-database-audit' );
	}

	public function target_type(): string {
		return 'reference';
	}

	public function batch( Cursor $cursor ): array {
		global $wpdb;

		$scan_id   = $cursor->stat( 'scan_id' );
		$transient = 'attic_ref_files_' . $scan_id;
		$cached    = get_transient( $transient );

		// Reuse the file inventory and cache key across ticks instead of
		// re-walking wp-content and stat()'ing every file on each tick.
		if ( is_array( $cached ) && isset( $cached['files'], $cached['key'] ) ) {
			$files     = $cached['files'];
			$cache_key = $cached['key'];
		} else {
			$indexer = new Indexer();

			if ( $indexer->unreadable ) {
				Log::add( 'error', __( 'Filesystem unreadable; skipping code reference scan.', 'attic-safe-database-audit' ) );
				self::mark_all_unverified();
				return [ [], new Cursor( 0, true, [ 'unverified' => true ] ) ];
			}

			$files     = $indexer->files;
			$cache_key = Index::cache_key( $files );

			$payload = [
				'files' => $files,
				'key'   => $cache_key,
			];

			// Only cache an inventory small enough to belong in an option.
			if ( strlen( (string) maybe_serialize( $payload ) ) <= self::MAX_CACHED_INVENTORY_BYTES ) {
				set_transient( $transient, $payload, HOUR_IN_SECONDS );
			} elseif ( 0 === $cursor->last_id ) {
				Log::add( 'info', sprintf(
					/* translators: %d: number of files */
					__( 'Large code base (%d files); scanning without caching the file list.', 'attic-safe-database-audit' ),
					count( $files )
				) );
			}
		}

		// A matching cached index means zero re-scanning.
		if ( ! $cursor->stat( 'resumed_from_cache' ) && Index::matches( $cache_key ) && $cursor->last_id === 0 ) {
			Log::add( 'info', __( 'Reference index is up to date; using cached results.', 'attic-safe-database-audit' ) );
			$index = Index::get();
			self::apply(
				$index['literal'] ?? [],
				$index['prefix'] ?? [],
				false
			);
			delete_transient( $transient );
			return [ [], new Cursor( 0, true, [
				'resumed_from_cache' => true,
				'files'              => count( $files ),
				'cached_at'          => $index['built'] ?? '',
			] ) ];
		}

		// Load needles once.
		$needles = $cursor->stat( 'needles' );
		if ( null === $needles ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables; no core API reaches custom rows.
			$rows    = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT target_type, target_key FROM {$wpdb->prefix}attic_findings WHERE scan_id = %d",
					$scan_id
				),
				ARRAY_A
			);
			$needles = Indexer::needles_for( is_array( $rows ) ? $rows : [] );
		}

		$offset = $cursor->last_id;
		if ( $offset >= count( $files ) ) {
			delete_transient( $transient );
			return [ [], $cursor->mark_done() ];
		}

		if ( 0 === $offset ) {
			Log::add( 'info', sprintf(
				/* translators: %d: number of files */
				__( 'Scanning %d files for code references…', 'attic-safe-database-audit' ),
				count( $files )
			) );
		} else {
			Log::add( 'info', sprintf(
				/* translators: 1: files processed, 2: total files */
				__( 'Checked %1$d of %2$d files…', 'attic-safe-database-audit' ),
				$offset,
				count( $files )
			) );
		}

		[ 'hits' => $hits, 'next' => $next, 'done' => $done ] =
			Indexer::scan_slice( $files, $offset, self::FILES_PER_TICK, $needles );

		$literal_total = $cursor->stat( 'literal_hits', [] );
		$prefix_total  = $cursor->stat( 'prefix_hits', [] );

		foreach ( $hits['literal'] as $needle => $_ ) {
			$literal_total[ $needle ] = 1;
		}
		foreach ( $hits['prefix'] as $needle => $_ ) {
			$prefix_total[ $needle ] = 1;
		}

		if ( $done ) {
			Index::save( $cache_key, $literal_total, $prefix_total );
			self::apply( $literal_total, $prefix_total, false );
			delete_transient( $transient );
			Log::add( 'info', sprintf(
				/* translators: 1: literal reference count, 2: prefix reference count */
				__( 'Reference scan complete: %1$d literal, %2$d prefix references found.', 'attic-safe-database-audit' ),
				count( $literal_total ),
				count( $prefix_total )
			) );
		}

		$new_cursor = new Cursor(
			$next,
			$done,
			array_merge( $cursor->stats(), [
				'needles'      => $needles,
				'literal_hits' => $literal_total,
				'prefix_hits'  => $prefix_total,
				'files_total'  => count( $files ),
			] )
		);

		return [ [], $new_cursor ];
	}

	/**
	 * Fold reference results back into findings: update ref counts and
	 * recompute confidence.
	 */
	private static function apply( array $literal, array $prefix, bool $unverified ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables; bulk confidence pass has no core API.
		$rows = $wpdb->get_results(
			"SELECT id, rule, target_type, target_key, attributed_slug, attributed_state, evidence
			FROM {$wpdb->prefix}attic_findings
			WHERE state = 'open'",
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return;
		}

		$volatile_slugs = [];
		foreach ( PrefixMap::load()->entries() as $entry ) {
			if ( ! empty( $entry['volatile'] ) ) {
				$volatile_slugs[] = $entry['slug'];
			}
		}

		foreach ( $rows as $row ) {
			$key         = (string) $row['target_key'];
			$type        = (string) $row['target_type'];
			$table_check = 0 === strncmp( $key, $GLOBALS['wpdb']->prefix, strlen( $GLOBALS['wpdb']->prefix ) )
				? substr( $key, strlen( $GLOBALS['wpdb']->prefix ) )
				: $key;

			$code_refs  = isset( $literal[ $key ] ) || ( 'table' === $type && isset( $literal[ $table_check ] ) ) ? 1 : 0;
			$prefix_ref = 0;
			foreach ( $prefix as $pfx ) {
				if ( 0 === strncmp( $key, $pfx, strlen( $pfx ) ) || 0 === strncmp( $table_check, $pfx, strlen( $pfx ) ) ) {
					$prefix_ref = 1;
					break;
				}
			}

			$evidence = json_decode( (string) $row['evidence'], true );
			if ( ! is_array( $evidence ) ) {
				$evidence = [];
			}
			$evidence['code_refs']        = max( $code_refs, (int) ( $evidence['code_refs'] ?? 0 ) );
			$evidence['prefix_refs_found'] = $prefix_ref;
			$evidence['reference_scan']   = 'done';

			$confidence = Finding::CONF_REVIEW;

			switch ( $row['rule'] ) {
				case 'stranded_transients':
					// An expired timeout makes a transient safe by
					// definition — code references are irrelevant here.
					if ( in_array(
						$evidence['reason'] ?? '',
						[ 'timeout_passed', 'timeout_row_without_value' ],
						true
					) ) {
						$confidence = Finding::CONF_HIGH;
					}
					break;
				case 'orphaned_meta':
					// The parent row is gone. That is a structural fact about
					// the database, not a guess about code, so a reference
					// sweep can neither confirm nor refute it. Keep it high
					// instead of demoting it on absent needles.
					if ( 'parent_row_missing' === ( $evidence['reason'] ?? '' ) ) {
						$confidence = Finding::CONF_HIGH;
					}
					break;
				default:
					if ( ! $unverified && 0 === $code_refs && 0 === $prefix_ref ) {
						switch ( $row['rule'] ) {
							case 'autoload_bloat':
								if ( self::option_unread( $key ) ) {
									$confidence = Finding::CONF_HIGH;
								}
								break;
							case 'ghost_cron':
							case 'orphan_tables':
							case 'deleted_plugin_data':
								if ( 'absent' === $row['attributed_state']
									&& ! in_array( (string) $row['attributed_slug'], $volatile_slugs, true ) ) {
									$confidence = Finding::CONF_HIGH;
								}
								break;
						}
					}
			}

			if ( $unverified ) {
				$evidence['unverified'] = true;
				$evidence['note']       = __( 'The filesystem could not be read; this finding was not verified against your code.', 'attic-safe-database-audit' );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- targeted update of one finding row.
			$wpdb->update(
				"{$wpdb->prefix}attic_findings",
				[
					'code_refs'   => $code_refs,
					'prefix_refs' => $prefix_ref,
					'evidence'    => wp_json_encode( $evidence ),
					'confidence'  => $confidence,
				],
				[ 'id' => (int) $row['id'] ]
			);
		}
	}

	private static function option_unread( string $name ): bool {
		global $wpdb;

		$settings = Settings::load();

		// Not enough tracked requests yet: the denominator is missing, so
		// "unread" would be a guess. Stay at review.
		$tracked = (int) get_option( 'attic_usage_requests', 0 );
		if ( $tracked < $settings->usage_min_requests() ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- usage table lookup; no core API reaches custom rows.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT last_seen_at FROM {$wpdb->prefix}attic_usage WHERE option_name = %s",
				$name
			)
		);

		if ( null === $row ) {
			return true; // Tracked for long enough, never seen being read.
		}

		$age_days = ( time() - (string) strtotime( (string) $row->last_seen_at ) ) / DAY_IN_SECONDS;

		return $age_days >= $settings->usage_min_days();
	}

	private static function mark_all_unverified(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- bulk honesty pass over own rows.
		$rows = $wpdb->get_results(
			"SELECT id, evidence FROM {$wpdb->prefix}attic_findings WHERE state = 'open'",
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			$evidence               = json_decode( (string) $row['evidence'], true );
			$evidence               = is_array( $evidence ) ? $evidence : [];
			$evidence['unverified'] = true;
			$evidence['note']       = __( 'The filesystem could not be read; nothing was verified against your code.', 'attic-safe-database-audit' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above.
			$wpdb->update(
				"{$wpdb->prefix}attic_findings",
				[
					'evidence'   => wp_json_encode( $evidence ),
					'confidence' => Finding::CONF_REVIEW,
				],
				[ 'id' => (int) $row['id'] ]
			);
		}
	}
}
