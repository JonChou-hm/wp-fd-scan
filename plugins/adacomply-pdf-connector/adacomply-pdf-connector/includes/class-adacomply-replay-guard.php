<?php
/**
 * Refuses a signed delivery that was already received.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * The signature check and the 5-minute delivered_at window let a captured
 * delivery be sent again inside those 5 minutes. This remembers each delivery
 * for 10 minutes and refuses a repeat. ADAComply sends every attempt with a
 * new delivery ID and a new delivered_at, so a real retry is never refused.
 *
 * The X-ADAComply-Delivery header is not signed, so the signature (which
 * covers the whole body) is remembered too: a new delivery ID on an old body
 * is still a repeat.
 *
 * Each key is claimed with one INSERT IGNORE on the options table, whose
 * option_name is unique, so two copies of one delivery that arrive at the
 * same moment cannot both pass. (A read-then-write check let both through.)
 * The value is the time the key runs out.
 */
final class ADAComply_Replay_Guard {

	const TTL_SECONDS = 600;
	const PREFIX      = 'adacomply_seen_';

	/**
	 * Record this delivery. True the first time, false when it was seen
	 * before, null when the database failed (the caller answers "try again").
	 * A refused or failed delivery gives back the keys it took.
	 *
	 * @param string $delivery_id X-ADAComply-Delivery value.
	 * @param string $signature   X-ADAComply-Signature value.
	 * @return bool|null
	 */
	public static function first_time( $delivery_id, $signature ) {
		self::forget_expired();
		$keys = array();
		if ( '' !== trim( (string) $delivery_id ) ) {
			$keys[] = self::PREFIX . 'd' . md5( trim( (string) $delivery_id ) );
		}
		$keys[] = self::PREFIX . 's' . md5( strtolower( trim( (string) $signature ) ) );
		$taken  = array();
		foreach ( $keys as $key ) {
			$claim = self::claim( $key );
			if ( true !== $claim ) {
				self::release( $taken );
				return $claim;
			}
			$taken[] = $key;
		}
		return true;
	}

	/**
	 * Take one key. False when someone holds it and it has not run out,
	 * null when the database failed.
	 *
	 * @param string $key Option name.
	 * @return bool|null
	 */
	private static function claim( $key ) {
		global $wpdb;
		$until = (string) ( time() + self::TTL_SECONDS );
		for ( $try = 0; $try < 2; $try++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic INSERT IGNORE: only one of two same-time deliveries may win; the options API cannot do this.
			$inserted = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
					$key,
					$until
				)
			);
			if ( false === $inserted ) {
				ADAComply_Logger::error( 'Repeat check failed: ' . $wpdb->last_error );
				return null;
			}
			if ( 1 === (int) $inserted ) {
				return true;
			}
			// The key exists. Take it over only if it ran out, with a
			// conditional UPDATE so two takers cannot both win.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must read the stored row itself; a cached value could let two deliveries both win.
			$old = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
			if ( null === $old ) {
				continue; // Deleted after the INSERT; insert again.
			}
			if ( (int) $old > time() ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- conditional UPDATE: only one taker can win the expired key; the options API cannot do this.
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
					$until,
					$key,
					$old
				)
			);
			if ( false === $updated ) {
				ADAComply_Logger::error( 'Repeat check failed: ' . $wpdb->last_error );
				return null;
			}
			return 1 === (int) $updated;
		}
		return null;
	}

	/**
	 * Give back keys this call took.
	 *
	 * @param string[] $keys Option names.
	 */
	private static function release( $keys ) {
		global $wpdb;
		foreach ( $keys as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- deletes this guard's own keys right after use; nothing to cache.
			$wpdb->delete( $wpdb->options, array( 'option_name' => $key ) );
		}
	}

	/**
	 * Delete keys that ran out, so the table does not grow.
	 */
	private static function forget_expired() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one query removes all expired guard keys; the options API has no prefix delete.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( self::PREFIX ) . '%',
				time()
			)
		);
	}
}
