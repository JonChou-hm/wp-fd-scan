<?php
/**
 * "Has this happened before?" answered atomically.
 *
 * The replay guard (`Client\Auth`) and the one-click sign-in link
 * (`Client\Hub_Login`) both asked it as a read followed by a write — a
 * transient checked, then set or deleted — so two requests arriving together
 * could both read "not yet" and both proceed: one signed request accepted
 * twice, one sign-in link used twice (September 2026 security review, C3).
 *
 * `claim()` asks it as one operation: an `INSERT IGNORE` of a row of its own in
 * the options table, whose unique key on `option_name` makes the database the
 * arbiter — and not `add_option()`, which since WordPress 4.x writes with `ON
 * DUPLICATE KEY UPDATE` and so succeeds for the second caller too.
 *
 * **The database is the authority even with a persistent object cache.** Through
 * 1.71.0 such a site used `wp_cache_add()` alone, and a cache forgets: a flush
 * (a restore calls `wp_cache_flush()`, so does many a cache plugin's button),
 * an eviction under memory pressure or a cache per web node each reopened the
 * replay window of every nonce spent in it (security review of December 2026).
 * The object cache is not consulted at all: a hit could only refuse, which the
 * row does anyway, and a miss proves nothing. Only without a database handle
 * (the standalone tests) does it fall back to `wp_cache_add()` or the old
 * transient read and write.
 *
 * The rows are never read through `get_option()` and never autoloaded; each
 * carries its own expiry as its value, and a claim now and then sweeps the
 * expired ones.
 *
 * @package JGMaintenance
 */

namespace JGMaintenance\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Atomic single-use markers.
 */
class Once {

	/** Option-name prefix of the database rows. */
	const PREFIX = 'bulw_once_';

	/** One claim in this many also sweeps expired rows. */
	const SWEEP_ONE_IN = 50;

	/**
	 * Claim `$key` for `$ttl` seconds. True for exactly one caller.
	 *
	 * @param string $key Marker name (short, `[a-z0-9_]`).
	 * @param int    $ttl Seconds the claim holds.
	 * @return bool Whether this call made the claim (false: it was already held).
	 */
	public static function claim( $key, $ttl ) {
		$key = (string) $key;
		$ttl = max( 1, (int) $ttl );

		global $wpdb;
		if ( ! self::has_db() ) {
			if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
				return (bool) wp_cache_add( $key, 1, 'bulw_once', $ttl );
			}
			// No database handle: the check-then-set this replaced.
			if ( false !== get_transient( self::PREFIX . $key ) ) {
				return false;
			}
			set_transient( self::PREFIX . $key, 1, $ttl );
			return true;
		}

		if ( 1 === wp_rand( 1, self::SWEEP_ONE_IN ) ) {
			self::sweep();
		}

		$name = self::PREFIX . $key;
		if ( self::insert( $name, time() + $ttl ) ) {
			return true;
		}
		// Held — unless the holder has expired and nothing has swept it yet.
		// Deleted only with the value read, so a fresh claim somebody else
		// made in between is never the one removed.
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( null !== $held && (int) $held < time() ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, (string) $held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return self::insert( $name, time() + $ttl );
		}
		return false;
	}

	/**
	 * Give a claim back before it expires, so the next `claim()` of `$key` wins.
	 *
	 * For a claim taken ahead of work that then failed in a way the person
	 * may retry (`Help_Request`). Never for a replay nonce.
	 *
	 * @param string $key Marker name, as given to `claim()`.
	 * @return void
	 */
	public static function release( $key ) {
		$key = (string) $key;
		global $wpdb;
		if ( ! self::has_db() ) {
			if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
				wp_cache_delete( $key, 'bulw_once' );
			}
			delete_transient( self::PREFIX . $key );
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::PREFIX . $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Whether a database handle is there to be the arbiter.
	 *
	 * @return bool
	 */
	private static function has_db() {
		global $wpdb;
		return is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && ! empty( $wpdb->options );
	}

	/**
	 * Insert one marker row; true only when this call created it.
	 *
	 * @param string $name    Option name.
	 * @param int    $expires Unix time it expires.
	 * @return bool
	 */
	private static function insert( $name, $expires ) {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				$name,
				(string) (int) $expires
			)
		);
		return 1 === (int) $wpdb->rows_affected;
	}

	/**
	 * Delete expired marker rows, a bounded batch at a time.
	 */
	public static function sweep() {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 500",
				$wpdb->esc_like( self::PREFIX ) . '%',
				time()
			)
		);
	}
}
