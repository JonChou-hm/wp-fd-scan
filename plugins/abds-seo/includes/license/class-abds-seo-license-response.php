<?php
/**
 * Pure normalization of a license-server HTTP response into a verdict.
 *
 * This is where the honest distinction the whole grace period depends on is
 * decided: a DEFINITIVE answer (the server replied 2xx with our {status} body)
 * versus a TRANSPORT FAILURE (WP_Error, timeout, 5xx, a non-2xx code, or a body
 * we can't parse). Only a definitive answer may change what the client
 * believes about the license; a transport failure must never be mistaken for
 * "license invalid" — it keeps the last known-good status alive under the grace
 * window (see ABDS_SEO_License_Grace, #80).
 *
 * Kept pure and unit-tested: it takes the three facts a caller can extract from
 * wp_remote_* (did the transport fail, the HTTP code, the body string) and
 * returns a normalized array. No WordPress, no network.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License-server response parser.
 */
class ABDS_SEO_License_Response {

	/**
	 * Normalizes a raw HTTP result into a verdict.
	 *
	 * @param bool   $transport_failed True when wp_remote_* returned a WP_Error.
	 * @param int    $code             HTTP status code (0 when none).
	 * @param string $body             Response body.
	 * @return array{transport_error:bool, status:?string, tier:?string, max_sites:?int, active_sites:?int, expires_at:?string, licensed:?bool}
	 */
	public static function parse( bool $transport_failed, int $code, string $body ): array {
		$fail = array(
			'transport_error' => true,
			'status'          => null,
			'tier'            => null,
			'max_sites'       => null,
			'active_sites'    => null,
			'expires_at'      => null,
			'licensed'        => null,
		);

		// A WP_Error, a 5xx, or any non-2xx: we did not get a verdict we can
		// trust. Grace, not a false "invalid".
		if ( $transport_failed || $code < 200 || $code >= 300 ) {
			return $fail;
		}

		$data = json_decode( $body, true );

		// 2xx but not our contract (no parseable {status}) — treat as a soft
		// failure rather than inventing a verdict.
		if ( ! is_array( $data ) || ! isset( $data['status'] ) || ! is_string( $data['status'] ) ) {
			return $fail;
		}

		return array(
			'transport_error' => false,
			'status'          => $data['status'],
			'tier'            => isset( $data['tier'] ) ? (string) $data['tier'] : null,
			'max_sites'       => isset( $data['max_sites'] ) ? (int) $data['max_sites'] : null,
			'active_sites'    => isset( $data['active_sites'] ) ? (int) $data['active_sites'] : null,
			'expires_at'      => array_key_exists( 'expires_at', $data ) ? ( null === $data['expires_at'] ? null : (string) $data['expires_at'] ) : null,
			'licensed'        => isset( $data['licensed'] ) ? (bool) $data['licensed'] : null,
		);
	}
}
