<?php
/**
 * Short-lived atomic lock.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Mutual exclusion on top of wp_options, using the same atomic INSERT IGNORE technique as WP_Upgrader::create_lock().
 *
 * Two concurrent requests for the same (source site, central post) would otherwise both fail to find an existing
 * post and both create one. The lock makes the second request wait for the first, then find its result.
 */
final class Lock {

	/**
	 * Seconds after which a lock is considered abandoned (crashed request).
	 */
	private const TTL = 60;

	/**
	 * Tries to acquire the lock, waiting up to $wait_seconds.
	 *
	 * @param string $name         Logical lock name.
	 * @param int    $wait_seconds Max seconds to wait.
	 * @return bool Whether the lock is now held by the caller.
	 */
	public static function acquire( string $name, int $wait_seconds = 10 ): bool {
		global $wpdb;

		$option   = self::option_name( $name );
		$deadline = microtime( true ) + $wait_seconds;

		do {
			$inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock, must bypass caches.
				$wpdb->prepare(
					"INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'off' ) /* WNS LOCK */", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$option,
					(string) time()
				)
			);

			if ( $inserted ) {
				return true;
			}

			if ( self::take_over_if_stale( $option ) ) {
				return true;
			}

			usleep( 100000 );
		} while ( microtime( true ) < $deadline );

		return false;
	}

	/**
	 * Releases the lock.
	 *
	 * @param string $name Logical lock name.
	 * @return void
	 */
	public static function release( string $name ): void {
		global $wpdb;

		$wpdb->delete( $wpdb->options, array( 'option_name' => self::option_name( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock, must bypass caches.
	}

	/**
	 * Option name for a lock. Hashed to stay within the 191 character option_name index.
	 *
	 * @param string $name Logical lock name.
	 * @return string
	 */
	private static function option_name( string $name ): string {
		return 'knsrcv_lock_' . md5( $name );
	}

	/**
	 * Takes over a lock left behind by a crashed request. The UPDATE only matches the exact stale timestamp we
	 * read, so of several waiting processes exactly one succeeds and nobody can steal a fresh lock.
	 *
	 * @param string $option Lock option name.
	 * @return bool Whether the lock was stale and is now held by the caller.
	 */
	private static function take_over_if_stale( string $option ): bool {
		global $wpdb;

		$since = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock, must bypass caches.
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( null === $since || (int) $since >= time() - self::TTL ) {
			return false;
		}

		$taken = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock, must bypass caches.
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(string) time(),
				$option,
				$since
			)
		);

		return 1 === $taken;
	}
}
