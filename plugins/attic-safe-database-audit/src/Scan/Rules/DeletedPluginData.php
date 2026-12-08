<?php
namespace Attic\Scan\Rules;

use Attic\Inventory\Installed;
use Attic\Inventory\PrefixMap;
use Attic\Scan\Cursor;
use Attic\Scan\Finding;
use Attic\Support\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Leftovers from deleted plugins.
 *
 * Ground truth comes from Inventory\Installed: a plugin on disk — active,
 * inactive or network-active — means its data is NEVER flagged here. Only
 * map entries whose owning plugin appears in none of the installed sources
 * produce candidates, and only below high confidence until the reference
 * indexer exists.
 */
final class DeletedPluginData implements Rule {

	private const MAX_PER_ENTRY = 200;

	public function id(): string {
		return 'deleted_plugin_data';
	}

	public function label(): string {
		return __( 'Leftovers from deleted plugins', 'attic-safe-database-audit' );
	}

	public function target_type(): string {
		return Finding::TYPE_OPTION;
	}

	public function batch( Cursor $cursor ): array {
		global $wpdb;

		$installed = Installed::instance();
		$map       = PrefixMap::load();
		$entries   = $map->entries();

		$index = $cursor->stat( 'entry_index', 0 );
		if ( $index >= count( $entries ) ) {
			return [ [], $cursor->mark_done() ];
		}

		if ( 0 === $index ) {
			Log::add( 'info', sprintf(
				/* translators: %d: number of map entries */
				__( 'Checking %d plugin attribution entries…', 'attic-safe-database-audit' ),
				count( $entries )
			) );
		}

		$findings = [];

		// Process a slice of map entries per tick to respect the budget.
		$end = min( $index + 5, count( $entries ) );

		for ( ; $index < $end; $index++ ) {
			$entry = $entries[ $index ];
			$slug  = (string) ( $entry['slug'] ?? '' );

			if ( '' === $slug || ! empty( $entry['volatile'] ) ) {
				continue;
			}

			// The core assertion of this whole rule:
			if ( $installed->has_plugin_dir( $slug ) ) {
				continue; // Installed-but-inactive is not deleted.
			}

			foreach ( array_unique( (array) ( $entry['options'] ?? [] ) ) as $prefix ) {
				if ( '' === $prefix ) {
					continue;
				}
				// Size comes from the row itself; the map carries no sizes, so
				// the previous $entry['size_bytes'] always resolved to 0.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- prefix lookup on own analysis target; results are unique per scan.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT option_name, LENGTH(option_value) AS sz FROM {$wpdb->options}
						WHERE option_name LIKE %s
						ORDER BY option_id ASC
						LIMIT %d",
						$wpdb->esc_like( $prefix ) . '%',
						self::MAX_PER_ENTRY
					)
				);

				foreach ( (array) $rows as $option_row ) {
					$option_name = (string) $option_row->option_name;

					if ( AutoloadBloat::is_protected( $option_name ) ) {
						continue;
					}
					Log::add( 'warn', sprintf(
						/* translators: 1: option name, 2: plugin slug */
						__( 'Flagged: %1$s (owner: %2$s — absent from disk)', 'attic-safe-database-audit' ),
						$option_name,
						$slug
					) );
					$findings[] = $this->finding(
						Finding::TYPE_OPTION,
						$option_name,
						$slug,
						(int) $option_row->sz
					);
				}
			}
		}

		$done = $index >= count( $entries );

		if ( ! $done ) {
			Log::add( 'info', sprintf(
				/* translators: 1: entries processed, 2: total entries */
				__( 'Checked %1$d of %2$d plugin attribution entries…', 'attic-safe-database-audit' ),
				$index,
				count( $entries )
			) );
		} else {
			Log::add( 'info', sprintf(
				/* translators: 1: flagged count, 2: total entries */
				__( 'Attribution scan complete: %1$d leftover(s) found across %2$d entries.', 'attic-safe-database-audit' ),
				$cursor->stat( 'found', 0 ) + count( $findings ),
				count( $entries )
			) );
		}

		$new_cursor = new Cursor(
			0,
			$done,
			array_merge( $cursor->stats(), [
				'entry_index' => $index,
				'found'       => $cursor->stat( 'found', 0 ) + count( $findings ),
			] )
		);

		return [ $findings, $new_cursor ];
	}

	private function finding( string $type, string $key, string $slug, int $size ): Finding {
		return new Finding(
			[
				'rule'             => $this->id(),
				'target_type'      => $type,
				'target_key'       => $key,
				'size_bytes'       => $size,
				'confidence'       => Finding::CONF_REVIEW, // Capped: reference scan pending.
				'attributed_slug'  => $slug,
				'attributed_state' => 'absent',
				'evidence'         => [
					'reason'         => 'owner_absent_from_disk',
					'owner'          => $slug,
					'reference_scan' => 'pending',
					'reference_note' => __( 'wp-content has not been searched for this name yet.', 'attic-safe-database-audit' ),
				],
			]
		);
	}
}
