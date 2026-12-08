<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Embeds;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\ActionLog;
use Tablewright\DatabaseManager\Trash\Trash;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

/**
 * The oEmbed cache. WordPress rebuilds it on the next view, with one risk: when the source is gone (a deleted video or
 * post) the embed can't be rebuilt and shows a plain link.
 *
 * - Cache meta (`_oembed_<md5>` with its `_oembed_time_<md5>`) goes to the plugin's trash first, so it can be restored.
 * - `oembed_cache` posts are deleted for good, which needs the typed word.
 * Only entries older than the chosen number of days (at least 30) are offered.
 */
final class EmbedCleaner {
	public const PER_CLICK = 500;

	/** @return list<array{time:int,value:int}> Pairs of meta ids, oldest first. A value id of 0 means the HTML row is already gone. */
	private static function pairs( int $days, int $limit ): array {
		global $wpdb;
		$cutoff = time() - Keys::days( $days ) * DAY_IN_SECONDS;
		$rows   = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.meta_id AS t, v.meta_id AS v FROM %i t LEFT JOIN %i v ON v.post_id = t.post_id AND v.meta_key = CONCAT( '_oembed_', SUBSTRING( t.meta_key, 14 ) ) WHERE t.meta_key LIKE %s AND t.meta_key REGEXP '^_oembed_time_[0-9a-f]{32}$' AND t.meta_value REGEXP '^[0-9]{1,12}$' AND CAST( t.meta_value AS UNSIGNED ) > 0 AND CAST( t.meta_value AS UNSIGNED ) < %d ORDER BY t.meta_id ASC LIMIT %d",
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->esc_like( '_oembed_time_' ) . '%',
				$cutoff,
				$limit
			)
		);
		return array_map(
			static fn( $r ): array => array(
				'time'  => (int) $r->t,
				'value' => (int) $r->v,
			),
			$rows
		);
	}

	/** @return array{entries:int,bytes:int} Cache entries old enough, and the size of their HTML. */
	public static function previewMeta( int $days ): array {
		global $wpdb;
		$cutoff = time() - Keys::days( $days ) * DAY_IN_SECONDS;
		$row    = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE( SUM( LENGTH( v.meta_value ) ), 0 ) AS b FROM %i t LEFT JOIN %i v ON v.post_id = t.post_id AND v.meta_key = CONCAT( '_oembed_', SUBSTRING( t.meta_key, 14 ) ) WHERE t.meta_key LIKE %s AND t.meta_key REGEXP '^_oembed_time_[0-9a-f]{32}$' AND t.meta_value REGEXP '^[0-9]{1,12}$' AND CAST( t.meta_value AS UNSIGNED ) > 0 AND CAST( t.meta_value AS UNSIGNED ) < %d",
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->esc_like( '_oembed_time_' ) . '%',
				$cutoff
			),
			ARRAY_A
		);
		return array(
			'entries' => (int) ( $row['n'] ?? 0 ),
			'bytes'   => (int) ( $row['b'] ?? 0 ),
		);
	}

	/** @return array{entries:int,bytes:int} All cache entries, of any age. */
	public static function totalMeta(): array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE( SUM( LENGTH( meta_value ) ), 0 ) AS b FROM %i WHERE meta_key LIKE %s AND meta_key REGEXP '^_oembed_[0-9a-f]{32}$'", $wpdb->postmeta, $wpdb->esc_like( '_oembed_' ) . '%' ), ARRAY_A );
		return array(
			'entries' => (int) ( $row['n'] ?? 0 ),
			'bytes'   => (int) ( $row['b'] ?? 0 ),
		);
	}

	/**
	 * Moves old cache entries to the trash. Refuses if the count moved since it was shown.
	 *
	 * @return array{ok:bool,reason?:string,moved:int,left:int,group_key?:string}
	 */
	public static function trashMeta( int $expected, int $days ): array {
		global $wpdb;
		$now = self::previewMeta( $days )['entries'];
		if ( $now !== $expected ) {
			return array(
				'ok'     => false,
				'reason' => 'changed',
				'moved'  => 0,
				'left'   => $now,
			);
		}
		$pairs = self::pairs( $days, self::PER_CLICK );
		if ( ! $pairs ) {
			return array(
				'ok'    => true,
				'moved' => 0,
				'left'  => 0,
			);
		}
		$ids = array();
		foreach ( $pairs as $p ) {
			$ids[] = $p['time'];
			if ( $p['value'] > 0 ) {
				$ids[] = $p['value'];
			}
		}
		$full = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE meta_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->postmeta ), $ids ) ), ARRAY_A );
		$pack = array();
		foreach ( $full as $row ) {
			// Look again at the key itself: only a cache key is ever stored here and then removed.
			if ( Keys::isTimeKey( (string) $row['meta_key'] ) || Keys::isValueKey( (string) $row['meta_key'] ) ) {
				$pack[] = array(
					'table' => $wpdb->postmeta,
					'row'   => $row,
				);
			}
		}
		$groupKey = 'e' . bin2hex( random_bytes( 8 ) );
		if ( ! $pack || 0 === Trash::add( 'meta', 'oEmbed cache', $groupKey, count( $pack ), array( 'rows' => $pack ) ) ) {
			return array(
				'ok'     => false,
				'reason' => 'trash_failed',
				'moved'  => 0,
				'left'   => $now,
			);
		}
		foreach ( $pack as $p ) {
			delete_metadata_by_mid( 'post', (int) $p['row']['meta_id'] );
		}
		ActionLog::add( 'embed_cache', count( $pairs ), 'Moved oEmbed cache entries to the trash.' );
		return array(
			'ok'        => true,
			'moved'     => count( $pairs ),
			'left'      => self::previewMeta( $days )['entries'],
			'group_key' => $groupKey,
		);
	}

	/** @return array{entries:int,bytes:int} oembed_cache posts old enough. */
	public static function previewPosts( int $days ): array {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - Keys::days( $days ) * DAY_IN_SECONDS );
		$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n, COALESCE( SUM( LENGTH( post_content ) ), 0 ) AS b FROM %i WHERE post_type = %s AND post_modified_gmt < %s', $wpdb->posts, 'oembed_cache', $cutoff ), ARRAY_A );
		return array(
			'entries' => (int) ( $row['n'] ?? 0 ),
			'bytes'   => (int) ( $row['b'] ?? 0 ),
		);
	}

	/** @return array{entries:int,bytes:int} All oembed_cache posts. */
	public static function totalPosts(): array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n, COALESCE( SUM( LENGTH( post_content ) ), 0 ) AS b FROM %i WHERE post_type = %s', $wpdb->posts, 'oembed_cache' ), ARRAY_A );
		return array(
			'entries' => (int) ( $row['n'] ?? 0 ),
			'bytes'   => (int) ( $row['b'] ?? 0 ),
		);
	}

	/**
	 * Deletes old oembed_cache posts for good. The caller has checked the typed word.
	 *
	 * @return array{ok:bool,reason?:string,deleted:int,left:int}
	 */
	public static function deletePosts( int $expected, int $days, float $seconds = 15.0 ): array {
		global $wpdb;
		$now = self::previewPosts( $days )['entries'];
		if ( $now !== $expected ) {
			return array(
				'ok'      => false,
				'reason'  => 'changed',
				'deleted' => 0,
				'left'    => $now,
			);
		}
		$cutoff   = gmdate( 'Y-m-d H:i:s', time() - Keys::days( $days ) * DAY_IN_SECONDS );
		$ids      = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND post_modified_gmt < %s ORDER BY ID ASC LIMIT %d', $wpdb->posts, 'oembed_cache', $cutoff, self::PER_CLICK ) ) );
		$deadline = microtime( true ) + $seconds;
		$deleted  = 0;
		foreach ( $ids as $id ) {
			if ( microtime( true ) > $deadline ) {
				break;
			}
			$p = get_post( $id );
			if ( $p && 'oembed_cache' === $p->post_type && wp_delete_post( $id, true ) ) {
				++$deleted;
			}
		}
		if ( $deleted > 0 ) {
			ActionLog::add( 'embed_posts', $deleted, 'Deleted oEmbed cache posts for good.' );
		}
		return array(
			'ok'      => true,
			'deleted' => $deleted,
			'left'    => self::previewPosts( $days )['entries'],
		);
	}
}
