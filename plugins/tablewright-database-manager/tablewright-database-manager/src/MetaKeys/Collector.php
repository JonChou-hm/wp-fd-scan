<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\MetaKeys;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\PrefixGrouper;

/**
 * Counts meta rows and bytes per meta key, in chunks, for the scan. Names, counts and sizes only: a meta value is
 * measured with LENGTH() and never read back. A table is read by meta_id range with a cursor, never in one GROUP BY.
 */
final class Collector {
	public const CHUNK    = 200000; // meta_id values per query.
	public const MAX_KEYS = 20000;  // Distinct keys kept per type. The biggest by size stay.

	// Names WordPress builds from pieces, so no literal string in core matches them.
	public const CORE_PATTERNS = '/^(closedpostboxes_|metaboxhidden_|meta-box-order_|screen_layout_|manage.+columnshidden$|edit_.+_per_page$|.+_capabilities$|.+_user_level$|.+_user-settings(-time)?$|.+_dashboard_quick_press_last_post_id$|.+_persisted_preferences$)/';

	/** @return array<string,array{table:string,pk:string}> User meta is a network table, so it is left out on a network. */
	public static function types(): array {
		global $wpdb;
		$types = array(
			'post'    => array(
				'table' => $wpdb->postmeta,
				'pk'    => 'meta_id',
			),
			'comment' => array(
				'table' => $wpdb->commentmeta,
				'pk'    => 'meta_id',
			),
			'term'    => array(
				'table' => $wpdb->termmeta,
				'pk'    => 'meta_id',
			),
		);
		if ( ! is_multisite() ) {
			$types['user'] = array(
				'table' => $wpdb->usermeta,
				'pk'    => 'umeta_id',
			);
		}
		return $types;
	}

	/** @return array<string,mixed> The scan state fields this phase needs. */
	public static function defaults(): array {
		return array(
			'meta_i'           => 0,
			'meta_cursor'      => 0,
			'meta_max'         => null,
			'meta_rows'        => array(),
			'meta_bytes'       => array(),
			'meta_total_rows'  => array(),
			'meta_total_bytes' => array(),
			'meta_partial'     => array(),
		);
	}

	/** @param array<string,mixed> $state */
	public static function done( array $state ): bool {
		return (int) $state['meta_i'] >= count( self::types() );
	}

	/**
	 * Reads chunks until the deadline or until every type is done.
	 *
	 * @param array<string,mixed> $state
	 * @return array<string,mixed>
	 */
	public static function collect( array $state, float $deadline ): array {
		global $wpdb;
		$defs  = self::types();
		$names = array_keys( $defs );
		$last  = count( $names );
		while ( (int) $state['meta_i'] < $last ) {
			$type = $names[ (int) $state['meta_i'] ];
			$d    = $defs[ $type ];
			if ( null === $state['meta_max'] ) {
				$state['meta_max']    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(%i) FROM %i', $d['pk'], $d['table'] ) );
				$state['meta_cursor'] = 0;
			}
			while ( (int) $state['meta_cursor'] < (int) $state['meta_max'] ) {
				if ( microtime( true ) >= $deadline ) {
					return $state;
				}
				$from = (int) $state['meta_cursor'];
				$to   = min( (int) $state['meta_max'], $from + self::CHUNK );
				$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT meta_key AS k, COUNT(*) AS n, SUM( LENGTH( meta_key ) + IFNULL( LENGTH( meta_value ), 0 ) ) AS b FROM %i WHERE %i > %d AND %i <= %d GROUP BY meta_key', $d['table'], $d['pk'], $from, $d['pk'], $to ) );
				foreach ( $rows as $r ) {
					$k                                  = (string) $r->k;
					$state['meta_rows'][ $type ][ $k ]  = ( $state['meta_rows'][ $type ][ $k ] ?? 0 ) + (int) $r->n;
					$state['meta_bytes'][ $type ][ $k ] = ( $state['meta_bytes'][ $type ][ $k ] ?? 0 ) + (int) $r->b;
					$state['meta_total_rows'][ $type ]  = ( $state['meta_total_rows'][ $type ] ?? 0 ) + (int) $r->n;
					$state['meta_total_bytes'][ $type ] = ( $state['meta_total_bytes'][ $type ] ?? 0 ) + (int) $r->b;
				}
				$state                = self::trim( $state, $type );
				$state['meta_cursor'] = $to;
			}
			++$state['meta_i'];
			$state['meta_max']    = null;
			$state['meta_cursor'] = 0;
		}
		return $state;
	}

	/**
	 * A table with an enormous number of distinct keys keeps only the biggest ones, and says so.
	 *
	 * @param array<string,mixed> $state
	 * @return array<string,mixed>
	 */
	public static function trim( array $state, string $type ): array {
		if ( count( $state['meta_bytes'][ $type ] ?? array() ) <= self::MAX_KEYS * 2 ) {
			return $state;
		}
		arsort( $state['meta_bytes'][ $type ] );
		$state['meta_bytes'][ $type ]   = array_slice( $state['meta_bytes'][ $type ], 0, self::MAX_KEYS, true );
		$state['meta_rows'][ $type ]    = array_intersect_key( $state['meta_rows'][ $type ], $state['meta_bytes'][ $type ] );
		$state['meta_partial'][ $type ] = true;
		return $state;
	}

	/**
	 * Keys that share a prefix as one group, biggest first, with rows and bytes per group.
	 *
	 * @param array<string,int> $rows  Key => rows.
	 * @param array<string,int> $bytes Key => bytes.
	 * @return list<array{prefix:string,keys:int,rows:int,bytes:int,members:list<string>,grouped:bool}>
	 */
	public static function groups( array $rows, array $bytes ): array {
		// The same keys give the same groups whatever the numbers are, so the second call only carries the row counts.
		$rowsBy = array();
		foreach ( PrefixGrouper::group( $rows ) as $g ) {
			$rowsBy[ $g['prefix'] ] = $g['bytes'];
		}
		$out = array();
		foreach ( PrefixGrouper::group( $bytes ) as $g ) {
			$out[] = array(
				'prefix'  => $g['prefix'],
				'keys'    => $g['count'],
				'rows'    => (int) ( $rowsBy[ $g['prefix'] ] ?? 0 ),
				'bytes'   => $g['bytes'],
				'members' => $g['members'],
				'grouped' => $g['grouped'],
			);
		}
		return $out;
	}
}
