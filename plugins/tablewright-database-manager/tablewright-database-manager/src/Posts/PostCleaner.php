<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Posts;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\Actions\ActionLog;

/**
 * Old auto-drafts and trashed posts, deleted for good through wp_delete_post(), so revisions, meta, term links and
 * comments go the WordPress way and hooks run. Trashed posts are timed from the day they were trashed.
 */
final class PostCleaner {
	public const OPTION = 'tablewright_dm_posts_choices';

	/** @return array{draft:int,trash:int} */
	public static function choices(): array {
		$v = get_option( self::OPTION, array() );
		return Rules::normalize( is_array( $v ) ? $v : array() );
	}

	/** @param array<mixed> $in */
	public static function saveChoices( array $in ): void {
		update_option( self::OPTION, Rules::normalize( $in ), false );
	}

	/** @return list<string> The post types we may touch on this site: only registered ones, so a deactivated plugin's posts are never offered. */
	public static function types(): array {
		$out = array();
		foreach ( get_post_types( array(), 'objects' ) as $name => $o ) {
			if ( Rules::allowedType( (string) $name, ! empty( $o->public ), ! empty( $o->show_ui ) ) ) {
				$out[] = (string) $name;
			}
		}
		return $out;
	}

	/** @return list<int> The front page, the posts page and the privacy page are never offered, even from the trash. */
	private static function protectedIds(): array {
		return array(
			(int) get_option( 'page_on_front' ),
			(int) get_option( 'page_for_posts' ),
			(int) get_option( 'wp_page_for_privacy_policy' ),
		);
	}

	/**
	 * The FROM and WHERE for one kind and age, as a prepared string. Empty when no type may be touched.
	 *
	 * @param string|null $only Limit to this one type, if it is allowed.
	 */
	private static function from( string $kind, int $days, ?string $only = null ): string {
		global $wpdb;
		$types = self::types();
		if ( null !== $only ) {
			$types = in_array( $only, $types, true ) ? array( $only ) : array();
		}
		if ( ! $types ) {
			return '';
		}
		$cutoff = time() - $days * DAY_IN_SECONDS;
		$in     = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		return (string) $wpdb->prepare(
			"FROM %i p WHERE p.post_status = %s AND p.post_type IN ($in) AND p.ID NOT IN ( %d, %d, %d ) AND ( EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND CAST( m.meta_value AS UNSIGNED ) < %d ) OR ( NOT EXISTS ( SELECT 1 FROM %i m2 WHERE m2.post_id = p.ID AND m2.meta_key = %s ) AND p.post_modified_gmt > %s AND p.post_modified_gmt < %s ) )",
			array_merge(
				array( $wpdb->posts, Rules::KINDS[ $kind ]['status'] ),
				$types,
				self::protectedIds(),
				array( $wpdb->postmeta, '_wp_trash_meta_time', $cutoff, $wpdb->postmeta, '_wp_trash_meta_time', '1000-01-01 00:00:00', gmdate( 'Y-m-d H:i:s', $cutoff ) )
			)
		);
	}

	/**
	 * What would be deleted, per kind. Counts, dates and sizes only: never a title, an author or any content.
	 *
	 * @param array<string,int>|null $days Kind => age for the kinds to include. Null means both, at the saved ages.
	 * @param string|null            $only Limit to one post type.
	 * @return array{kinds:array<string,array{count:int,days:int,oldest:string,newest:string,bytes:int,types:array<string,int>}>,total:int}
	 */
	public static function preview( ?array $days = null, ?string $only = null ): array {
		global $wpdb;
		$days  = $days ?? self::choices();
		$out   = array();
		$total = 0;
		foreach ( Rules::KINDS as $kind => $k ) {
			if ( ! isset( $days[ $kind ] ) ) {
				continue;
			}
			$d    = max( $k['min'], (int) $days[ $kind ] );
			$from = self::from( $kind, $d, $only );
			if ( '' === $from ) {
				continue;
			}
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() builds the fragment with $wpdb->prepare().
			$rows = (array) $wpdb->get_results( 'SELECT p.post_type AS t, COUNT(*) AS n, MIN(p.post_modified_gmt) AS a, MAX(p.post_modified_gmt) AS b, SUM(LENGTH(p.post_content)) AS s ' . $from . ' GROUP BY p.post_type' );
			$n    = 0;
			$a    = '';
			$b    = '';
			$s    = 0;
			$by   = array();
			foreach ( $rows as $r ) {
				$by[ (string) $r->t ] = (int) $r->n;
				$n                   += (int) $r->n;
				$s                   += (int) $r->s;
				$a                    = '' === $a || (string) $r->a < $a ? (string) $r->a : $a;
				$b                    = (string) $r->b > $b ? (string) $r->b : $b;
			}
			if ( $n > 0 ) {
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() builds the fragment with $wpdb->prepare().
				$s += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( LENGTH( pm.meta_key ) + LENGTH( pm.meta_value ) ) FROM %i pm WHERE pm.post_id IN ( SELECT p.ID ' . $from . ' )', $wpdb->postmeta ) );
			}
			$out[ $kind ] = array(
				'count'  => $n,
				'days'   => $d,
				'oldest' => substr( $a, 0, 10 ),
				'newest' => substr( $b, 0, 10 ),
				'bytes'  => $s,
				'types'  => $by,
			);
			$total       += $n;
		}
		return array(
			'kinds' => $out,
			'total' => $total,
		);
	}

	/** @return list<int> */
	private static function ids( string $kind, int $days, int $limit, ?string $only ): array {
		global $wpdb;
		$from = self::from( $kind, $days, $only );
		if ( '' === $from ) {
			return array();
		}
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- from() builds the fragment with $wpdb->prepare().
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT p.ID ' . $from . ' ORDER BY p.ID ASC LIMIT %d', $limit ) ) );
	}

	/**
	 * Deletes up to PER_CLICK posts for good, after checking that the count is still what the person saw.
	 *
	 * @param array<string,int>|null $days As in preview().
	 * @return array{ok:bool,reason?:string,deleted:int,skipped:int,left:int}
	 */
	public static function apply( int $expected, float $seconds = 15.0, ?array $days = null, ?string $only = null ): array {
		$now = self::preview( $days, $only )['total'];
		if ( $now !== $expected ) {
			return array(
				'ok'      => false,
				'reason'  => 'changed',
				'deleted' => 0,
				'skipped' => 0,
				'left'    => $now,
			);
		}
		$days     = $days ?? self::choices();
		$deadline = microtime( true ) + $seconds;
		$deleted  = 0;
		$skipped  = 0;
		$allowed  = self::types();
		foreach ( Rules::KINDS as $kind => $k ) {
			if ( ! isset( $days[ $kind ] ) ) {
				continue;
			}
			foreach ( self::ids( $kind, max( $k['min'], (int) $days[ $kind ] ), Rules::PER_CLICK, $only ) as $id ) {
				if ( $deleted >= Rules::PER_CLICK || microtime( true ) > $deadline ) {
					break 2;
				}
				// Look again just before deleting: someone may have restored or published it a moment ago.
				$p = get_post( $id );
				if ( ! $p || $p->post_status !== $k['status'] || ! in_array( $p->post_type, $allowed, true ) ) {
					++$skipped;
					continue;
				}
				if ( wp_delete_post( $id, true ) ) {
					++$deleted;
				}
			}
		}
		if ( $deleted > 0 ) {
			ActionLog::add( 'posts_delete', $deleted, 'Deleted auto-drafts and trashed posts for good.' );
		}
		return array(
			'ok'      => true,
			'deleted' => $deleted,
			'skipped' => $skipped,
			'left'    => self::preview( $days, $only )['total'],
		);
	}

	/** @return array{draft:int,trash:int,ready:int} All auto-drafts and trashed posts of the types we handle, and how many are old enough. */
	public static function totals(): array {
		global $wpdb;
		$types = self::types();
		$out   = array(
			'draft' => 0,
			'trash' => 0,
		);
		if ( $types ) {
			$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			foreach ( Rules::KINDS as $kind => $k ) {
				$out[ $kind ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_status = %s AND post_type IN ($in)", array_merge( array( $wpdb->posts, $k['status'] ), $types ) ) );
			}
		}
		return array(
			'draft' => $out['draft'],
			'trash' => $out['trash'],
			'ready' => self::preview()['total'],
		);
	}
}
