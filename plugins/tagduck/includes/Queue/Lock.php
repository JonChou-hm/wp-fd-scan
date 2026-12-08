<?php
/**
 * Atomic single-instance lock for the dispatcher.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Options;

defined( 'ABSPATH' ) || exit;

/**
 * The lock is one row in the options table. Taking it is atomic at the
 * database level: a single `INSERT IGNORE` (the option name is unique) and
 * the row count says who won. A lock older than the TTL (a crashed run) is
 * taken over with a conditional `UPDATE ... WHERE option_value = <old value>`,
 * so of two racing takers exactly one changes the row. The object cache is
 * never trusted; every statement goes straight to the database.
 */
class Lock {

	public const TTL = 120;

	/**
	 * Constructor.
	 *
	 * @param string $name Option name of the lock row (the dispatcher's by default).
	 * @param int    $ttl  Seconds after which a held lock counts as stale (a crashed run).
	 */
	public function __construct( private readonly string $name = Options::DISPATCH_LOCK, private readonly int $ttl = self::TTL ) {}

	/**
	 * Value written by this instance (null when not held).
	 *
	 * @var int|null
	 */
	private ?int $held = null;

	/**
	 * Tries to take the lock.
	 *
	 * @param int|null $now Current time (tests).
	 * @return bool
	 */
	public function acquire( ?int $now = null ): bool {
		global $wpdb;

		$now   = $now ?? time();
		$name  = $this->name;
		$table = $wpdb->options;

		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic lock row; the object cache must not be involved.
			$inserted = (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) $now ) );
			if ( 1 === $inserted ) {
				return $this->taken( $now );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same.
			$current = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s", $name ) );
			if ( null === $current ) {
				// Released between the two statements: try to insert again.
				continue;
			}
			$since = (int) $current;
			if ( $since > 0 && ( $now - $since ) < $this->ttl ) {
				return false;
			}
			// Stale (a crashed run): only the taker whose UPDATE still matches the old value changes the row.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same.
			$updated = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, $name, (string) $current ) );

			return 1 === $updated ? $this->taken( $now ) : false;
		}

		return false;
	}

	/**
	 * Releases the lock if this instance still owns it.
	 *
	 * @return void
	 */
	public function release(): void {
		global $wpdb;

		if ( null === $this->held ) {
			return;
		}
		$table = $wpdb->options;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only the row this instance wrote is removed.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE option_name = %s AND option_value = %s", $this->name, (string) $this->held ) );
		wp_cache_delete( $this->name, 'options' );
		$this->held = null;
	}

	/**
	 * Remembers a successful acquisition.
	 *
	 * @param int $now Value written.
	 * @return bool Always true.
	 */
	private function taken( int $now ): bool {
		wp_cache_delete( $this->name, 'options' );
		$this->held = $now;

		return true;
	}
}
