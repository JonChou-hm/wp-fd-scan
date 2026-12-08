<?php
/**
 * Db_Lock: MySQL advisory lock wrapper.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Callback-based MySQL advisory lock via GET_LOCK() / RELEASE_LOCK().
 *
 * Advantages over transient-based locking:
 *
 * - Atomic: GET_LOCK() is a single atomic operation at the database level,
 *   eliminating the TOCTOU race that exists between get_transient() and
 *   set_transient().
 *
 * - Auto-release: MySQL releases the lock automatically when the database
 *   connection closes — whether due to a PHP crash, a call to exit(), or a
 *   normal request end. No stale TTL records are left in the database.
 *
 * - No side effects: no option rows or transient records are created or
 *   need to be cleaned up.
 *
 * Limitation: requires MySQL / MariaDB with advisory-lock support (available
 * in all WordPress-supported MySQL versions). Sites backed by PostgreSQL or
 * SQLite would need a different implementation.
 *
 * Limitation: nested locks. MySQL 5.7+ and MariaDB 10.0.2+ allow one
 * connection to hold several locks at once; on MySQL < 5.7 a second GET_LOCK()
 * on the same connection silently releases the first, so a callback that calls
 * Db_Lock::request() with another name would drop the outer lock. Keep the
 * callbacks free of other Db_Lock calls where that matters, or rely on a
 * database that supports it (WordPress recommends MySQL 8.0+).
 */
final class Db_Lock {

	/**
	 * Executes a callback while holding a named MySQL advisory lock.
	 *
	 * Acquires the lock, invokes the callback, then always releases it in a
	 * finally block — even if the callback throws, returns early, or calls
	 * exit(). In PHP 7.x+, finally blocks run after exit(); additionally,
	 * MySQL releases the lock automatically when the connection closes, so
	 * the lock is never permanently stranded.
	 *
	 * @param string   $name     Descriptive lock name, unique to this context.
	 *                           Automatically namespaced with the DB name and
	 *                           table prefix so it cannot collide with locks
	 *                           from other WordPress installations on the same
	 *                           MySQL server.
	 * @param callable $callback Work to perform while the lock is held.
	 * @param int      $timeout  Seconds to wait for the lock before giving up.
	 *                           0 (default) means fail immediately if the lock
	 *                           is already held by another connection.
	 * @param mixed    ...$params Optional parameters forwarded to the callback.
	 *
	 * @return mixed Return value of the callback.
	 *
	 * @throws Lock_Acquire_Exception When the lock cannot be acquired within
	 *                                $timeout seconds.
	 */
	public static function request( string $name, callable $callback, int $timeout = 0, ...$params ) {
		if ( ! self::acquire( $name, $timeout ) ) {
			throw new Lock_Acquire_Exception(
				sprintf( 'Could not acquire lock "%s" within %d second(s).', $name, $timeout ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal exception message, never rendered as HTML.
			);
		}

		try {
			return call_user_func_array( $callback, $params );
		} finally {
			self::release( $name );
		}
	}

	/**
	 * Acquires a named MySQL advisory lock.
	 *
	 * @param string $name    Lock name (will be hashed before use).
	 * @param int    $timeout Seconds to wait. 0 = fail immediately if locked.
	 *
	 * @return bool True if the lock was acquired.
	 */
	private static function acquire( string $name, int $timeout ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var(
			$wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::hash( $name ), $timeout )
		);
	}

	/**
	 * Releases a named MySQL advisory lock.
	 *
	 * Calling RELEASE_LOCK on a lock that is not held by the current connection
	 * is a no-op (returns 0); it is therefore safe to call this defensively.
	 *
	 * @param string $name Lock name (will be hashed before use).
	 *
	 * @return void
	 */
	private static function release( string $name ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->get_var(
			$wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::hash( $name ) )
		);
	}

	/**
	 * Returns a unique, fixed-length lock identifier scoped to this WordPress
	 * installation.
	 *
	 * Prefixes the raw name with the database name and table prefix so that two
	 * WordPress installations on the same MySQL server cannot accidentally share
	 * a lock. The result is MD5-hashed to stay within MySQL's 64-character limit
	 * for advisory lock names.
	 *
	 * @param string $name Raw lock name.
	 *
	 * @return string 32-character MD5 hash.
	 */
	private static function hash( string $name ): string {
		global $wpdb;

		return md5( $wpdb->dbname . "\0" . $wpdb->prefix . $name );
	}
}
