<?php
/**
 * How often one caller may ask in a minute.
 *
 * Both public addresses do work for anyone who asks, so each caller has a count of its own: a caller that uses up
 * its minute is refused, and everyone else is still answered.
 *
 * The counts of the current minute are one row in the options table, written over in place. No row is ever added
 * for a request or for a caller, so there is nothing to pile up and nothing to clean.
 *
 * That row is read and written here only, straight in the table and not through the Options API, because the count
 * must hold when requests arrive at the same instant: the row is written only if nobody else wrote it since it was
 * read (the UPDATE names the value that was read), which the Options API cannot ask for.
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Opnet_Limit {

	const OPTION = 'opnet_window';

	/**
	 * How many callers are counted in one minute, so the row stays small. When a minute brings more, a new caller
	 * takes the place of the one that asked least and goes on from that count: a count can then be too high, never
	 * too low, so changing address does not buy a fresh minute. For others to be refused, the callers together must
	 * send this many times one caller's share.
	 */
	const CALLERS = 100;

	/** How many times one request tries to write its count when others write at the same instant. */
	const ROUNDS = 6;

	/**
	 * Count one more request of this caller in this minute; true when the caller's minute is already full, and then
	 * nothing is written. A request that cannot write its count in ROUNDS tries is refused too, so no request is ever
	 * answered without being counted.
	 *
	 * @param string $what Which address is asked: "offers" or "receipts".
	 * @param int    $most How many requests one caller may send in a minute.
	 */
	public static function reached( $what, $most ) {
		global $wpdb;

		$minute = (int) floor( time() / MINUTE_IN_SECONDS );
		$who    = self::caller();
		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- This row is kept out of the options cache on purpose, see the top of the file.
			$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
			if ( ! is_string( $stored ) ) {
				// The row is made once, empty, and never loaded with the other options. From then on it is only written over.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As above.
				$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::OPTION, maybe_serialize( array( 'minute' => 0 ) ) ) );
				continue;
			}
			$window = maybe_unserialize( $stored );
			if ( ! is_array( $window ) || ! isset( $window['minute'] ) || (int) $window['minute'] !== $minute ) {
				$window = array( 'minute' => $minute );
			}
			$counts = isset( $window[ $what ] ) && is_array( $window[ $what ] ) ? array_map( 'intval', $window[ $what ] ) : array();
			if ( ! isset( $counts[ $who ] ) ) {
				$from = 0;
				if ( count( $counts ) >= self::CALLERS ) {
					$least = array_search( min( $counts ), $counts, true );
					$from  = $counts[ $least ];
					unset( $counts[ $least ] );
				}
				$counts[ $who ] = $from;
			}
			if ( $counts[ $who ] >= $most ) {
				return true;
			}
			++$counts[ $who ];
			$window[ $what ] = $counts;
			// Written only if the row still holds what was read: when another request wrote meanwhile, nothing changes and this one reads again.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As above.
			$written = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $window ), self::OPTION, $stored ) );
			if ( $written ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The caller's name in the count: a keyed hash of the address the request came from. The address itself is not
	 * kept. An IPv6 caller is its /64 network, because one caller holds all of it.
	 */
	public static function caller() {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filters the address a request is counted under.
		 *
		 * It is the address the connection came from. A header that names another address is not read, because
		 * any caller can write one. A store behind a proxy that does not hand PHP the visitor's address can
		 * return it here, from the header its own proxy sets.
		 *
		 * @param string $address An IPv4 or IPv6 address.
		 */
		$address = apply_filters( 'opnet_caller_address', $address );
		$network = '';
		if ( is_string( $address ) && false !== filter_var( $address, FILTER_VALIDATE_IP ) ) {
			$bytes = function_exists( 'inet_pton' ) ? inet_pton( $address ) : false;
			if ( ! is_string( $bytes ) ) {
				$network = strtolower( $address );
			} elseif ( 16 !== strlen( $bytes ) ) {
				$network = bin2hex( $bytes );
			} elseif ( 0 === strpos( $bytes, "\0\0\0\0\0\0\0\0\0\0\xff\xff" ) ) {
				// An IPv4 address written as IPv6 is that IPv4 address.
				$network = bin2hex( substr( $bytes, 12 ) );
			} else {
				$network = bin2hex( substr( $bytes, 0, 8 ) );
			}
		}
		// Callers whose address cannot be read are counted together. The letter keeps the name from being a number.
		return 'c' . substr( wp_hash( 'opnet_caller|' . $network ), 0, 15 );
	}
}
