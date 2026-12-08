<?php
/**
 * Maps HTTP responses and transport errors to categories (ADR-008).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure classification rules — no I/O.
 */
final class StatusClassifier {

	/**
	 * Category for a final HTTP status code.
	 *
	 * @param int                  $code    HTTP status.
	 * @param array<string, mixed> $headers Response headers (lowercase keys).
	 * @return array{0:string, 1:string} [ category, reason code ].
	 */
	public static function for_status( $code, array $headers = array() ) {
		$code = (int) $code;

		if ( self::is_bot_challenge( $code, $headers ) ) {
			return array( CheckResult::BLOCKED, 'bot_protection' );
		}

		if ( $code >= 200 && $code < 300 ) {
			return array( CheckResult::OK, '' );
		}

		if ( 304 === $code ) {
			return array( CheckResult::OK, '' );
		}

		if ( 404 === $code ) {
			return array( CheckResult::BROKEN, 'not_found' );
		}

		if ( 410 === $code ) {
			return array( CheckResult::BROKEN, 'gone' );
		}

		if ( in_array( $code, array( 401, 403, 407, 451, 999 ), true ) ) {
			return array( CheckResult::BLOCKED, 'http_' . $code );
		}

		if ( in_array( $code, array( 408, 425, 429 ), true ) ) {
			return array( CheckResult::TEMPORARY, 'http_' . $code );
		}

		if ( $code >= 500 && $code < 600 ) {
			return array( CheckResult::SERVER_ERROR, 'http_' . $code );
		}

		if ( $code >= 400 && $code < 500 ) {
			return array( CheckResult::LIKELY_BROKEN, 'http_' . $code );
		}

		if ( $code >= 300 && $code < 400 ) {
			return array( CheckResult::LIKELY_BROKEN, 'redirect_without_location' );
		}

		return array( CheckResult::TEMPORARY, 'invalid_response' );
	}

	/**
	 * Category for a transport error (WP_Error message from the HTTP API).
	 *
	 * @param string $message Error message.
	 * @return array{0:string, 1:string} [ category, reason code ].
	 */
	public static function for_error( $message ) {
		$message = (string) $message;

		if ( false !== stripos( $message, 'valid URL was not provided' ) ) {
			return array( CheckResult::SKIPPED, 'rejected_by_wordpress' );
		}

		if ( preg_match( '/cURL error (\d+)/i', $message, $m ) ) {
			$curl = (int) $m[1];

			if ( 28 === $curl ) {
				return array( CheckResult::TEMPORARY, 'timeout' );
			}
			if ( 6 === $curl ) {
				return array( CheckResult::TEMPORARY, 'dns_error' );
			}
			if ( 7 === $curl ) {
				return array( CheckResult::TEMPORARY, 'connection_failed' );
			}
			if ( in_array( $curl, array( 35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91 ), true ) ) {
				return array( CheckResult::TEMPORARY, 'tls_error' );
			}
			if ( in_array( $curl, array( 52, 55, 56 ), true ) ) {
				return array( CheckResult::TEMPORARY, 'connection_reset' );
			}

			return array( CheckResult::TEMPORARY, 'curl_' . $curl );
		}//end if

		if ( preg_match( '/timed? ?out/i', $message ) ) {
			return array( CheckResult::TEMPORARY, 'timeout' );
		}
		if ( preg_match( '/getaddrinfo|resolve|name or service not known/i', $message ) ) {
			return array( CheckResult::TEMPORARY, 'dns_error' );
		}
		if ( preg_match( '/ssl|tls|certificate/i', $message ) ) {
			return array( CheckResult::TEMPORARY, 'tls_error' );
		}
		if ( preg_match( '/refused|failed to connect|unreachable/i', $message ) ) {
			return array( CheckResult::TEMPORARY, 'connection_failed' );
		}

		return array( CheckResult::TEMPORARY, 'request_failed' );
	}

	/**
	 * Whether a HEAD result should be confirmed with GET.
	 *
	 * Many servers answer HEAD wrongly (405/501, 403 from WAFs, even 404/500),
	 * so any error other than "auth required" or "rate limited" is re-asked with GET
	 * before it can count against the link.
	 *
	 * @param int $code HEAD status (0 = transport error).
	 * @return bool
	 */
	public static function needs_get_confirmation( $code ) {
		$code = (int) $code;

		if ( 0 === $code ) {
			return true;
		}

		return $code >= 400 && ! in_array( $code, array( 401, 407, 429 ), true );
	}

	/**
	 * Cloudflare-style bot challenges and similar interstitials.
	 *
	 * @param int   $code    HTTP status.
	 * @param array $headers Lowercase headers.
	 * @return bool
	 */
	private static function is_bot_challenge( $code, array $headers ) {
		if ( ! in_array( $code, array( 403, 429, 503 ), true ) ) {
			return false;
		}

		if ( isset( $headers['cf-mitigated'] ) && 'challenge' === \Linkastra\BrokenLinkScanner\Support\Ascii::lower( (string) $headers['cf-mitigated'] ) ) {
			return true;
		}

		$server = isset( $headers['server'] ) ? \Linkastra\BrokenLinkScanner\Support\Ascii::lower( (string) ( is_array( $headers['server'] ) ? reset( $headers['server'] ) : $headers['server'] ) ) : '';

		return in_array( $code, array( 403, 503 ), true ) && ( false !== strpos( $server, 'cloudflare' ) || false !== strpos( $server, 'ddos-guard' ) || false !== strpos( $server, 'sucuri' ) );
	}
}
