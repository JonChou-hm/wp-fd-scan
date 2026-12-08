<?php
/**
 * Google Ads click ids from Google's own first-party cookies.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the Google Ads click ids that Google's tags (the conversion linker)
 * store in first-party cookies, at form submission time, on the server.
 *
 * Google's tags write these cookies only while ad_storage is granted, so a
 * click id exists only when the visitor's consent allowed it. The plugin
 * sets no cookie of its own and never takes a click id from a URL.
 *
 * Each cookie holds "GCL.<unix time>.<id>". The value is parsed strictly:
 * exactly three parts, a 10 digit time that is not in the future, and an id
 * of URL safe characters within a length cap. Anything else is dropped.
 */
class AEFF_Click_Ids {

	/**
	 * Cookie per click id: gclid (web clicks), gbraid (app to web, iOS) and
	 * wbraid (web to app, iOS).
	 */
	const COOKIES = array(
		'gclid'  => '_gcl_aw',
		'gbraid' => '_gcl_gb',
		'wbraid' => '_gcl_ag',
	);

	/**
	 * Accepted id: URL safe base64 characters, 8 to 300 of them.
	 */
	const ID_PATTERN = '/^[A-Za-z0-9_-]{8,300}$/';

	/**
	 * Longest cookie value read at all.
	 */
	const MAX_COOKIE = 400;

	/**
	 * Parse one cookie value.
	 *
	 * @param mixed $value Raw cookie value.
	 * @param int   $now   Current Unix time.
	 * @return array|null array( 'id' => string, 'time' => int ), or null.
	 */
	public static function parse( $value, $now ) {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > self::MAX_COOKIE ) {
			return null;
		}
		$parts = explode( '.', $value );
		if ( 3 !== count( $parts ) || 'GCL' !== $parts[0] || ! preg_match( '/^[0-9]{10}$/', $parts[1] ) || ! preg_match( self::ID_PATTERN, $parts[2] ) ) {
			return null;
		}
		$time = (int) $parts[1];
		if ( $time > $now + DAY_IN_SECONDS ) {
			return null;
		}
		return array(
			'id'   => $parts[2],
			'time' => $time,
		);
	}

	/**
	 * The click ids of the current request's cookies.
	 *
	 * @param array $cookies Cookies ($_COOKIE).
	 * @param int   $now     Current Unix time.
	 * @return array gclid, gbraid, wbraid (string or null) and click_time
	 *               (Unix time of the first id found, in that order, or null).
	 */
	public static function from_cookies( array $cookies, $now ) {
		$ids = array(
			'gclid'      => null,
			'gbraid'     => null,
			'wbraid'     => null,
			'click_time' => null,
		);
		foreach ( self::COOKIES as $key => $cookie ) {
			if ( ! isset( $cookies[ $cookie ] ) ) {
				continue;
			}
			$parsed = self::parse( wp_unslash( $cookies[ $cookie ] ), $now );
			if ( null === $parsed ) {
				continue;
			}
			$ids[ $key ] = $parsed['id'];
			if ( null === $ids['click_time'] ) {
				$ids['click_time'] = $parsed['time'];
			}
		}
		return $ids;
	}
}
