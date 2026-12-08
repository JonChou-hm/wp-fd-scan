<?php
/**
 * HMAC checks for deliveries and the private PDF list.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signature and replay checks (contract section 4).
 */
final class ADAComply_Signature {

	const MAX_SKEW_SECONDS = 300;

	/**
	 * Check the X-ADAComply-Signature header against the raw body.
	 *
	 * @param string $raw_body Raw request body bytes.
	 * @param string $header   Header value, "sha256=<hex>".
	 * @return bool
	 */
	public static function verify_body( $raw_body, $header ) {
		$header = trim( (string) $header );
		if ( 0 !== strpos( $header, 'sha256=' ) ) {
			return false;
		}
		return self::matches_any_secret( (string) $raw_body, strtolower( substr( $header, 7 ) ) );
	}

	/**
	 * Check the sig parameter of the PDF list URL.
	 *
	 * @param string $expires Unix time as digits.
	 * @param string $sig     Hex HMAC.
	 * @return bool
	 */
	public static function verify_list( $expires, $sig ) {
		return self::matches_any_secret( 'pdfs:' . $expires, strtolower( (string) $sig ) );
	}

	/**
	 * Whether delivered_at is within 5 minutes of now, either direction.
	 *
	 * @param mixed    $delivered_at ISO8601 string.
	 * @param int|null $now          Current time (for tests).
	 * @return bool
	 */
	public static function is_fresh( $delivered_at, $now = null ) {
		if ( ! is_string( $delivered_at ) || '' === $delivered_at ) {
			return false;
		}
		$time = strtotime( $delivered_at );
		if ( false === $time ) {
			return false;
		}
		$now = null === $now ? time() : (int) $now;
		return abs( $now - $time ) <= self::MAX_SKEW_SECONDS;
	}

	/**
	 * Constant-time compare against the current and previous secret.
	 *
	 * @param string $message Signed message.
	 * @param string $given   Hex digest from the caller.
	 * @return bool
	 */
	private static function matches_any_secret( $message, $given ) {
		if ( '' === $given ) {
			return false;
		}
		$ok = false;
		foreach ( ADAComply_Settings::accepted_secrets() as $secret ) {
			// Check every secret so timing does not show which one matched.
			if ( hash_equals( hash_hmac( 'sha256', $message, $secret ), $given ) ) {
				$ok = true;
			}
		}
		return $ok;
	}
}
