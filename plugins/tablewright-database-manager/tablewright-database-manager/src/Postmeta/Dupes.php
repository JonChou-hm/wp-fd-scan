<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Postmeta;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\Actions\ActionLog;
use Tablewright\DatabaseManager\MetaKeys\Meta;
use Tablewright\DatabaseManager\Trash\Trash;

/**
 * Exact duplicate post meta: the same post, the same key and the same value, compared as binary so that a collation
 * can never call "ABC" and "abc", or "x" and "x ", the same. The row with the lowest meta_id stays. One key at a time,
 * on a click, and everything that moves goes to the plugin trash first. Values are never shown.
 */
final class Dupes {
	public const CACHE = 'tablewright_dm_dupes';

	/** @return list<string> The keys offered on the screen: the biggest single post meta keys of the last scan. */
	public static function candidates(): array {
		$d = Meta::data();
		return Rules::pickKeys( (array) ( $d['post']['rows'] ?? array() ) );
	}

	/** "prefix*" means every key that starts with prefix, each compared on its own. */
	private static function isPrefix( string $key ): bool {
		return strlen( $key ) > 1 && str_ends_with( $key, '*' );
	}

	/**
	 * The SQL test and its value for a key or a prefix group. Binary, so a collation never calls "Foo" and "foo" the same key.
	 *
	 * @return array{0:string,1:string}
	 */
	private static function keyTest( string $column, string $key ): array {
		global $wpdb;
		if ( self::isPrefix( $key ) ) {
			$like = $wpdb->esc_like( substr( $key, 0, -1 ) ) . '%';
			return array( "$column LIKE %s AND BINARY $column LIKE BINARY %s", $like );
		}
		return array( "$column = %s AND BINARY $column = BINARY %s", $key );
	}

	/** Rows with a bigger value than this are neither counted nor moved: the trash could not copy them in one insert. */
	public static function byteCap(): int {
		global $wpdb;
		static $cap = null;
		if ( null === $cap ) {
			$packet = (int) $wpdb->get_var( 'SELECT @@max_allowed_packet' );
			$cap    = max( 262144, min( Rules::DUPE_MAX_BYTES, intdiv( $packet > 0 ? $packet : 4194304, 4 ) ) );
		}
		return $cap;
	}

	/** True for a key (or "prefix*") that is in post meta right now. The CLI accepts any such key. */
	public static function exists( string $key ): bool {
		global $wpdb;
		if ( '' === $key ) {
			return false;
		}
		[ $test, $v ] = self::keyTest( 'meta_key', $key );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $test is one of two fixed fragments from keyTest(), and every value goes through prepare().
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM %i WHERE $test LIMIT 1", $wpdb->postmeta, $v, $v ) );
	}

	/**
	 * The later copies of an exact duplicate inside one range of post ids: every row that has an identical row with a lower meta_id.
	 *
	 * @return list<array{id:int,len:int}>
	 */
	private static function inRange( string $key, int $from, int $to ): array {
		global $wpdb;
		[ $test, $v ] = self::keyTest( 'm.meta_key', $key );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $test is one of two fixed fragments from keyTest(), and every value goes through prepare().
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.meta_id AS id, MAX( LENGTH( m.meta_value ) ) AS len FROM %i m INNER JOIN %i d ON d.post_id = m.post_id AND BINARY d.meta_key = BINARY m.meta_key AND d.meta_id < m.meta_id AND BINARY d.meta_value <=> BINARY m.meta_value WHERE $test AND m.post_id BETWEEN %d AND %d GROUP BY m.meta_id HAVING MAX( LENGTH( m.meta_value ) ) <= %d OR MAX( LENGTH( m.meta_value ) ) IS NULL ORDER BY m.meta_id ASC",
				$wpdb->postmeta,
				$wpdb->postmeta,
				$v,
				$v,
				$from,
				$to,
				self::byteCap()
			)
		);
		return array_map(
			static fn( $r ): array => array(
				'id'  => (int) $r->id,
				'len' => (int) $r->len,
			),
			$rows
		);
	}

	/** @return array{min:int,max:int} */
	private static function span( string $key ): array {
		global $wpdb;
		[ $test, $v ] = self::keyTest( 'meta_key', $key );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $test is one of two fixed fragments from keyTest(), and every value goes through prepare().
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT MIN(post_id) AS a, MAX(post_id) AS b FROM %i WHERE $test", $wpdb->postmeta, $v, $v ), ARRAY_A );
		return array(
			'min' => (int) ( $r['a'] ?? 0 ),
			'max' => (int) ( $r['b'] ?? 0 ),
		);
	}

	/**
	 * Counts the duplicates of a key, a chunk of posts at a time, until the budget runs out.
	 *
	 * @return array{count:int,complete:bool}
	 */
	public static function count( string $key, float $seconds = Rules::DUPE_BUDGET ): array {
		$span     = self::span( $key );
		$deadline = microtime( true ) + $seconds;
		$count    = 0;
		for ( $from = $span['min']; $from <= $span['max']; $from += Rules::DUPE_CHUNK ) {
			if ( microtime( true ) >= $deadline ) {
				return array(
					'count'    => $count,
					'complete' => false,
				);
			}
			$count += count( self::inRange( $key, $from, $from + Rules::DUPE_CHUNK - 1 ) );
		}
		return array(
			'count'    => $count,
			'complete' => true,
		);
	}

	/** Checks one key and remembers the answer for ten minutes. @return array{count:int,complete:bool} */
	public static function check( string $key, float $seconds = Rules::DUPE_BUDGET ): array {
		$r                  = self::count( $key, $seconds );
		$map                = self::map();
		$map[ md5( $key ) ] = $r + array( 'time' => time() );
		set_transient( self::CACHE, array_slice( $map, -50, null, true ), HOUR_IN_SECONDS );
		return $r;
	}

	/** @return array<string,array{count:int,complete:bool,time:int}> Fresh answers only, by md5 of the key. */
	private static function map(): array {
		$m = get_transient( self::CACHE );
		if ( ! is_array( $m ) ) {
			return array();
		}
		return array_filter( $m, static fn( $e ): bool => is_array( $e ) && isset( $e['count'], $e['complete'], $e['time'] ) && time() - (int) $e['time'] < 10 * MINUTE_IN_SECONDS );
	}

	/** @return array{count:int,complete:bool,time:int}|null What the last check said, if it is still fresh. */
	public static function cached( string $key ): ?array {
		return self::map()[ md5( $key ) ] ?? null;
	}

	public static function forget( string $key ): void {
		$map = self::map();
		unset( $map[ md5( $key ) ] );
		set_transient( self::CACHE, $map, HOUR_IN_SECONDS );
	}

	/**
	 * Moves up to DUPE_PER_CLICK duplicates (or DUPE_MAX_BYTES of values) to the trash, after counting again.
	 *
	 * @return array{ok:bool,reason?:string,moved:int,left:int,group_key?:string}
	 */
	public static function apply( string $key, int $expected, float $seconds = Rules::DUPE_BUDGET, bool $recount = true ): array {
		global $wpdb;
		$now = $recount ? self::count( $key, $seconds ) : array(
			'count'    => $expected,
			'complete' => true,
		);
		if ( ! $now['complete'] ) {
			return array(
				'ok'     => false,
				'reason' => 'toobig',
				'moved'  => 0,
				'left'   => $now['count'],
			);
		}
		if ( $now['count'] !== $expected ) {
			return array(
				'ok'     => false,
				'reason' => 'changed',
				'moved'  => 0,
				'left'   => $now['count'],
			);
		}
		$span  = self::span( $key );
		$ids   = array();
		$bytes = 0;
		$full  = false;
		for ( $from = $span['min']; $from <= $span['max'] && ! $full; $from += Rules::DUPE_CHUNK ) {
			foreach ( self::inRange( $key, $from, $from + Rules::DUPE_CHUNK - 1 ) as $r ) {
				if ( count( $ids ) >= Rules::DUPE_PER_CLICK || ( $ids && $bytes + $r['len'] > self::byteCap() ) ) {
					$full = true;
					break;
				}
				$ids[]  = $r['id'];
				$bytes += $r['len'];
			}
		}
		if ( ! $ids ) {
			return array(
				'ok'    => true,
				'moved' => 0,
				'left'  => 0,
			);
		}
		$in            = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		[ $test, $kv ] = self::keyTest( 'm.meta_key', $key );
		// Look again just before moving: only a row that still has an identical earlier row goes.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $test is one of two fixed fragments from keyTest(), and every value goes through prepare().
		$still = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT m.meta_id FROM %i m WHERE m.meta_id IN ($in) AND $test AND EXISTS ( SELECT 1 FROM %i d WHERE d.post_id = m.post_id AND BINARY d.meta_key = BINARY m.meta_key AND d.meta_id < m.meta_id AND BINARY d.meta_value <=> BINARY m.meta_value )", array_merge( array( $wpdb->postmeta ), $ids, array( $kv, $kv, $wpdb->postmeta ) ) ) ) );
		if ( ! $still ) {
			return array(
				'ok'    => true,
				'moved' => 0,
				'left'  => $now['count'],
			);
		}
		$in2  = implode( ',', array_fill( 0, count( $still ), '%d' ) );
		$full = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE meta_id IN ($in2)", array_merge( array( $wpdb->postmeta ), $still ) ), ARRAY_A );
		$pack = array();
		foreach ( $full as $row ) {
			$pack[] = array(
				'table' => $wpdb->postmeta,
				'row'   => $row,
			);
		}
		$groupKey = 'd' . bin2hex( random_bytes( 8 ) );
		if ( ! $pack || 0 === Trash::add( 'meta', 'Duplicate meta: ' . $key, $groupKey, count( $pack ), array( 'rows' => $pack ) ) ) {
			return array(
				'ok'     => false,
				'reason' => 'trash_failed',
				'moved'  => 0,
				'left'   => $now['count'],
			);
		}
		foreach ( $pack as $p ) {
			delete_metadata_by_mid( 'post', (int) $p['row']['meta_id'] );
		}
		if ( $recount ) {
			self::forget( $key );
		}
		ActionLog::add( 'dupes_trash', count( $pack ), 'Moved duplicate post meta rows to the trash.' );
		return array(
			'ok'        => true,
			'moved'     => count( $pack ),
			'left'      => max( 0, $now['count'] - count( $pack ) ),
			'group_key' => $groupKey,
		);
	}
}
