<?php
/**
 * Generated response cache safety.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

/**
 * Rejects non-HTML, personalized, private, or oversized responses.
 */
final class ResponseEligibility {

	public const MAX_BODY_BYTES = 10485760;

	/**
	 * Determine whether a completed response may be stored.
	 *
	 * @param int    $status_code  HTTP response status.
	 * @param string $content_type Response content type.
	 * @param array  $headers      Complete response header lines.
	 * @param int    $body_length  Final body size in bytes.
	 * @phpstan-param list<string> $headers
	 */
	public function allows(
		int $status_code,
		string $content_type,
		array $headers,
		int $body_length
	): bool {
		if ( 200 !== $status_code || 0 > $body_length || self::MAX_BODY_BYTES < $body_length ) {
			return false;
		}

		if (
			1 !== preg_match(
				'/\Atext\/html(?:\s*;\s*charset=[A-Za-z0-9._-]+)?\z/Di',
				$content_type
			)
		) {
			return false;
		}

		foreach ( $headers as $header ) {
			if ( 1 === preg_match( '/[\x00-\x08\x0A-\x1F\x7F]/', $header ) ) {
				return false;
			}

			$separator = strpos( $header, ':' );
			if ( false === $separator ) {
				return false;
			}

			$name  = strtolower( trim( substr( $header, 0, $separator ) ) );
			$value = trim( substr( $header, $separator + 1 ) );
			if ( in_array( $name, array( 'set-cookie', 'set-cookie2' ), true ) ) {
				return false;
			}

			if (
				'cache-control' === $name
				&& 1 === preg_match(
					'/(?:\A|,)\s*(?:private|no-store|no-cache)(?:\s*(?:=|,|\z))/Di',
					$value
				)
			) {
				return false;
			}

			if (
				'pragma' === $name
				&& 1 === preg_match( '/(?:\A|,)\s*no-cache\s*(?:,|\z)/Di', $value )
			) {
				return false;
			}

			if ( 'vary' === $name ) {
				$dimensions = array_map( 'trim', explode( ',', strtolower( $value ) ) );
				if (
					array( 'accept-encoding' ) !== $dimensions
				) {
					return false;
				}
			}
		}

		return true;
	}
}
