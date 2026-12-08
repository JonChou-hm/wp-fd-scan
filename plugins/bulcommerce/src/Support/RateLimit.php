<?php
/**
 * Request counters for the public endpoints that ask a courier or VIES on the shop's behalf.
 * Each counter covers a fixed ten-minute window (it does not start again with every request).
 * A visitor is told apart by the address the connection comes from: a forwarded address is only
 * believed when the shop says its proxy sets it (filter "bulcommerce_trust_forwarded_ip"), since
 * any client can send one and would otherwise never reach its own limit.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Support;

final class RateLimit {

	private const WINDOW = 600;
	private const GROUP  = 'bulcom_rl';

	/** The visitor's address. */
	public static function client_ip(): string {
		/**
		 * Whether the shop runs behind a proxy or CDN that sets the visitor's address in a header
		 * (then WooCommerce's reading of it is used).
		 *
		 * @param bool $trust
		 */
		if ( apply_filters( 'bulcommerce_trust_forwarded_ip', false ) && class_exists( \WC_Geolocation::class ) ) {
			$ip = (string) \WC_Geolocation::get_ip_address();
			if ( '' !== $ip ) {
				return $ip;
			}
		}
		return sanitize_text_field( wp_unslash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );
	}

	/**
	 * Counts one request against every limit; false (and nothing counted) when one is used up.
	 *
	 * @param array<string,int> $limits counter name => requests allowed in the window
	 */
	public static function hit( array $limits ): bool {
		$bucket = (int) floor( time() / self::WINDOW );
		// A persistent object cache gives an atomic increment; a plain transient (DB) read-then-write can
		// lose concurrent increments and under-count, letting a burst slip past the limit. Prefer the
		// atomic path where it exists and fall back to transients otherwise.
		$ext  = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
		$keys = array();
		foreach ( $limits as $name => $max ) {
			$key = 'bulcom_rl_' . md5( $name . '|' . $bucket );
			$cur = $ext ? (int) wp_cache_get( $key, self::GROUP ) : (int) get_transient( $key );
			if ( $cur >= $max ) {
				return false;
			}
			$keys[] = $key;
		}
		foreach ( $keys as $key ) {
			if ( $ext ) {
				// add() only writes when the key is absent, so the window's first request seeds 0 once;
				// incr() is atomic, so parallel requests each move it forward without losing a count.
				wp_cache_add( $key, 0, self::GROUP, self::WINDOW + 60 );
				wp_cache_incr( $key, 1, self::GROUP );
			} else {
				set_transient( $key, (int) get_transient( $key ) + 1, self::WINDOW );
			}
		}
		return true;
	}
}
