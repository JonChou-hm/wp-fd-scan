<?php
/**
 * Site-wide worker lock with expiry (only one scan worker at a time).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Jobs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Atomic lease stored as one row in the options table (ADR-009).
 *
 * Acquire = INSERT IGNORE (wins only if no row exists), or a compare-and-swap
 * UPDATE that only succeeds when the current lease has expired. Both are
 * single SQL statements, so two workers (WP-Cron, WP-CLI, an admin's browser)
 * can never hold it at once. The row is never read through get_option(), so a
 * persistent object cache cannot serve a stale value; it is not autoloaded.
 *
 * A worker that dies simply stops renewing; its lease expires and the next
 * worker takes over.
 */
final class Lease {

	const OPTION = 'linkastra_bls_worker_lease';

	/** Default lease length (seconds); renewed while work continues. */
	const DEFAULT_TTL = 300;

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * This worker's owner token.
	 *
	 * @var string
	 */
	private $owner;

	/**
	 * Lease length in seconds.
	 *
	 * @var int
	 */
	private $ttl;

	/**
	 * Clock: callable(): int.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null $wpdb  Database object.
	 * @param int               $ttl   Lease length.
	 * @param callable|null     $clock Clock (tests).
	 * @param string|null       $owner Owner token (tests); random by default.
	 */
	public function __construct( $wpdb = null, $ttl = self::DEFAULT_TTL, $clock = null, $owner = null ) {
		$this->wpdb  = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
		$this->ttl   = max( 10, (int) $ttl );
		$this->clock = $clock ? $clock : 'time';
		$this->owner = null === $owner ? bin2hex( random_bytes( 8 ) ) : (string) $owner;
	}

	/**
	 * This worker's token.
	 *
	 * @return string
	 */
	public function owner() {
		return $this->owner;
	}

	/**
	 * Try to take the lease.
	 *
	 * @return bool True if this worker now holds it.
	 */
	public function acquire() {
		$wpdb  = $this->wpdb;
		$now   = (int) call_user_func( $this->clock );
		$value = $this->owner . '|' . ( $now + $this->ttl );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock; must bypass the options cache.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::OPTION, $value ) );

		if ( 1 === (int) $inserted ) {
			return true;
		}

		$current = $this->current();

		if ( null === $current ) {
			return false;
		}

		if ( $current['owner'] === $this->owner ) {
			return $this->renew();
		}

		if ( $current['expires'] > $now ) {
			return false;
			// Held by a live worker.
		}

		// Expired: take over only if nobody else did in the meantime (compare-and-swap).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock.
		$swapped = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, self::OPTION, $current['raw'] ) );

		return 1 === (int) $swapped;
	}

	/**
	 * Extend the lease (only if still held by this worker).
	 *
	 * @return bool
	 */
	public function renew() {
		$wpdb    = $this->wpdb;
		$current = $this->current();

		if ( null === $current || $current['owner'] !== $this->owner ) {
			return false;
		}

		$value = $this->owner . '|' . ( (int) call_user_func( $this->clock ) + $this->ttl );

		if ( $value === $current['raw'] ) {
			return true;
			// Same second; nothing to extend.
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock.
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, self::OPTION, $current['raw'] ) );
	}

	/**
	 * Give the lease back (only if held by this worker).
	 *
	 * @return void
	 */
	public function release() {
		$wpdb    = $this->wpdb;
		$current = $this->current();

		if ( null !== $current && $current['owner'] === $this->owner ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::OPTION, $current['raw'] ) );
		}
	}

	/**
	 * Whether any live worker holds the lease.
	 *
	 * @return bool
	 */
	public function is_held() {
		$current = $this->current();

		return null !== $current && $current['expires'] > (int) call_user_func( $this->clock );
	}

	/**
	 * Current lease row.
	 *
	 * @return array{owner:string, expires:int, raw:string}|null
	 */
	private function current() {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock state must come from the database.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );

		if ( null === $raw ) {
			return null;
		}

		$parts = explode( '|', (string) $raw, 2 );

		return array(
			'owner'   => $parts[0],
			'expires' => isset( $parts[1] ) ? (int) $parts[1] : 0,
			'raw'     => (string) $raw,
		);
	}
}
