<?php
/**
 * Small stateless helpers.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless helpers shared by the Receiver components.
 */
final class Utils {

	/**
	 * Checks whether a string looks like a UUID (any version).
	 *
	 * @param string $value Candidate value.
	 * @return bool
	 */
	public static function is_uuid( string $value ): bool {
		return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value );
	}

	/**
	 * Lower-cased host of a URL, or an empty string when it cannot be determined.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function host_of( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Converts an ISO 8601 date (or "Y-m-d H:i:s") to GMT and site-local MySQL datetimes.
	 * Values without a timezone are interpreted as UTC, which is what the protocol mandates.
	 *
	 * @param string $value Date string from the payload.
	 * @return array{gmt: string, local: string}|null Null when the value cannot be parsed.
	 */
	public static function parse_date( string $value ): ?array {
		$value = trim( $value );

		if ( '' === $value ) {
			return null;
		}

		try {
			$date = new \DateTimeImmutable( $value, new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception $e ) {
			return null;
		}

		$gmt = $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );

		return array(
			'gmt'   => $gmt,
			'local' => get_date_from_gmt( $gmt ),
		);
	}

	/**
	 * Current time as a GMT MySQL datetime.
	 *
	 * @return string
	 */
	public static function now_gmt(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Milliseconds elapsed since $start (a microtime(true) value).
	 *
	 * @param float $start Start timestamp.
	 * @return int
	 */
	public static function elapsed_ms( float $start ): int {
		return (int) round( ( microtime( true ) - $start ) * 1000 );
	}
}
