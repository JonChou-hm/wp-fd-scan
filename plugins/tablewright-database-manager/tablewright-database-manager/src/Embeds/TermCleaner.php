<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Embeds;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\ActionLog;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

/**
 * Term relationships whose post no longer exists. Only taxonomies that belong to post types are checked: a taxonomy
 * a plugin uses for something else (users, links, its own tables) is skipped. Once rows are gone WordPress recounts the
 * affected terms with its own function. The rows point at nothing, so there is nothing to put back.
 */
final class TermCleaner {
	public const PER_CLICK = 2000;

	/** @return list<string> Registered taxonomies whose object types are all post types. */
	public static function taxonomies(): array {
		$out = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $name => $tax ) {
			$types = (array) $tax->object_type;
			if ( $types && ! array_filter( $types, static fn( $t ) => ! post_type_exists( (string) $t ) ) ) {
				$out[] = (string) $name;
			}
		}
		return $out;
	}

	/** @return string The FROM and WHERE, prepared. Empty when there is no taxonomy to check. */
	private static function from(): string {
		global $wpdb;
		$tax = self::taxonomies();
		if ( ! $tax ) {
			return '';
		}
		return (string) $wpdb->prepare(
			'FROM %i tr INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN %i p ON p.ID = tr.object_id WHERE p.ID IS NULL AND tt.taxonomy IN (' . implode( ',', array_fill( 0, count( $tax ), '%s' ) ) . ')',
			array_merge( array( $wpdb->term_relationships, $wpdb->term_taxonomy, $wpdb->posts ), $tax )
		);
	}

	/** @return array{rows:int,terms:int} Orphan rows, and how many terms WordPress will recount afterwards. */
	public static function preview(): array {
		global $wpdb;
		$from = self::from();
		if ( '' === $from ) {
			return array(
				'rows'  => 0,
				'terms' => 0,
			);
		}
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $from is built by from() with $wpdb->prepare().
		$row = $wpdb->get_row( "SELECT COUNT(*) AS n, COUNT(DISTINCT tr.term_taxonomy_id) AS t $from", ARRAY_A );
		return array(
			'rows'  => (int) ( $row['n'] ?? 0 ),
			'terms' => (int) ( $row['t'] ?? 0 ),
		);
	}

	/** @return array{ok:bool,reason?:string,deleted:int,left:int} */
	public static function apply( int $expected ): array {
		global $wpdb;
		$now = self::preview()['rows'];
		if ( $now !== $expected ) {
			return array(
				'ok'      => false,
				'reason'  => 'changed',
				'deleted' => 0,
				'left'    => $now,
			);
		}
		$from = self::from();
		if ( '' === $from ) {
			return array(
				'ok'      => true,
				'deleted' => 0,
				'left'    => 0,
			);
		}
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $from is built by from() with $wpdb->prepare().
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id AS o, tr.term_taxonomy_id AS t, tt.taxonomy AS x $from ORDER BY tr.object_id ASC LIMIT %d", self::PER_CLICK ) );
		$byTerm = array();
		$taxOf  = array();
		foreach ( $rows as $r ) {
			$byTerm[ (int) $r->t ][] = (int) $r->o;
			$taxOf[ (int) $r->t ]    = (string) $r->x;
		}
		$deleted = 0;
		foreach ( $byTerm as $ttid => $objects ) {
			foreach ( array_chunk( $objects, 500 ) as $chunk ) {
				// The post must still be missing at the moment of the delete.
				$n        = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE term_taxonomy_id = %d AND object_id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ') AND NOT EXISTS ( SELECT 1 FROM %i p WHERE p.ID = %i.object_id )', array_merge( array( $wpdb->term_relationships, $ttid ), $chunk, array( $wpdb->posts, $wpdb->term_relationships ) ) ) );
				$deleted += is_int( $n ) ? $n : 0;
			}
		}
		$perTax = array();
		foreach ( $taxOf as $ttid => $taxonomy ) {
			$perTax[ $taxonomy ][] = $ttid;
		}
		foreach ( $perTax as $taxonomy => $ttids ) {
			wp_update_term_count_now( $ttids, $taxonomy );
			clean_term_cache( $ttids, $taxonomy );
		}
		if ( $deleted > 0 ) {
			ActionLog::add( 'orphan_terms', $deleted, 'Deleted term relationships that pointed at posts that no longer exist, and recounted the terms.' );
		}
		return array(
			'ok'      => true,
			'deleted' => $deleted,
			'left'    => self::preview()['rows'],
		);
	}
}
