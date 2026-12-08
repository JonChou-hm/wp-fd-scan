<?php
/**
 * Server-side client for the 96Astro API. The key never leaves the server.
 *
 * @package Astro96_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calls one capability: POST {base}/{family}/{capability} with the site's key.
 */
class Astro96_Client {

	/**
	 * Run a capability and return its `data`, or a WP_Error with the API's message.
	 *
	 * @param string $family     Family id, e.g. "panchang".
	 * @param string $capability Capability id, e.g. "daily-panchang".
	 * @param array  $body       Request body.
	 * @param int    $cache_ttl  Seconds to cache a successful answer (0 = no cache). Same body, same answer:
	 *                           a cached call spends no credits.
	 * @return array|WP_Error
	 */
	public static function call( $family, $capability, array $body, $cache_ttl = 0 ) {
		$key = Astro96_Settings::get( 'api_key' );
		if ( '' === $key ) {
			return new WP_Error( 'astro96_no_key', __( 'The site owner has not added a 96Astro API key yet.', 'astro96-api' ) );
		}

		$cache_key = 'astro96_' . md5( $family . '/' . $capability . wp_json_encode( $body ) . substr( $key, 0, 8 ) );
		if ( $cache_ttl > 0 ) {
			$hit = get_transient( $cache_key );
			if ( is_array( $hit ) ) {
				return $hit;
			}
		}

		$response = wp_remote_post(
			trailingslashit( ASTRO96_API_BASE ) . rawurlencode( $family ) . '/' . rawurlencode( $capability ),
			array(
				'timeout' => 45,
				'headers' => self::headers( $key ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'astro96_unreachable', __( 'The astrology service could not be reached. Please try again in a moment.', 'astro96-api' ) );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 && is_array( $decoded ) && isset( $decoded['data'] ) && is_array( $decoded['data'] ) ) {
			if ( $cache_ttl > 0 ) {
				set_transient( $cache_key, $decoded['data'], $cache_ttl );
			}
			return $decoded['data'];
		}

		$error   = is_array( $decoded ) && isset( $decoded['error'] ) && is_array( $decoded['error'] ) ? $decoded['error'] : array();
		$code    = isset( $error['code'] ) ? (string) $error['code'] : 'error';
		$message = isset( $error['message'] ) ? (string) $error['message'] : __( 'The calculation could not be completed.', 'astro96-api' );
		// Account problems are the site owner's to fix; a visitor sees a neutral message.
		if ( in_array( $code, array( 'invalid_key', 'quota_exhausted', 'payment_required', 'spend_cap_reached' ), true ) ) {
			$message = __( 'This calculator is temporarily unavailable.', 'astro96-api' );
		}
		return new WP_Error( 'astro96_' . $code, $message, array( 'status' => $status, 'field' => isset( $error['field'] ) ? $error['field'] : null ) );
	}

	/**
	 * A raw API request for jobs: POST /jobs/{kind} or GET /jobs/{id}. Returns the decoded `data`, or a WP_Error that
	 * keeps the API's error code (the WooCommerce fulfilment decides from it whether to retry).
	 *
	 * @param string     $method          GET or POST.
	 * @param string     $path            Path under the API base, e.g. "jobs/pdf".
	 * @param array|null $body            JSON body for POST.
	 * @param string     $idempotency_key Optional Idempotency-Key, so a repeated POST makes the same job.
	 * @return array|WP_Error
	 */
	/**
	 * Headers for every API call. `X-Astro-App` names this site (WordPress version and the site's address; the API keeps
	 * only the host) so the account's dashboard can show which websites use the key. The key itself is only ever in
	 * Authorization.
	 *
	 * @param string $key The API key.
	 * @return array
	 */
	private static function headers( $key ) {
		$wp_version = preg_replace( '/[^0-9A-Za-z.\-]/', '', (string) get_bloginfo( 'version' ) );
		$site       = esc_url_raw( home_url() );
		$app        = 'WordPress' . ( '' !== $wp_version ? '/' . substr( $wp_version, 0, 40 ) : '' );
		if ( '' !== $site && strlen( $site ) <= 120 ) {
			$app .= ' (+' . $site . ')';
		}
		return array(
			'Authorization' => 'Bearer ' . $key,
			'Content-Type'  => 'application/json',
			'User-Agent'    => 'astro96-wordpress/' . ASTRO96_VERSION . ' plt/web ' . $site,
			'X-Astro-App'   => $app,
		);
	}

	public static function request( $method, $path, $body = null, $idempotency_key = '' ) {
		$key = Astro96_Settings::get( 'api_key' );
		if ( '' === $key ) {
			return new WP_Error( 'astro96_no_key', __( 'No 96Astro API key is set.', 'astro96-api' ) );
		}
		$headers = self::headers( $key );
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = $idempotency_key;
		}
		$args     = array( 'method' => $method, 'timeout' => 45, 'headers' => $headers );
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( trailingslashit( ASTRO96_API_BASE ) . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'astro96_unreachable', __( 'The 96Astro API could not be reached.', 'astro96-api' ), array( 'retryable' => true ) );
		}
		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 && is_array( $decoded ) && isset( $decoded['data'] ) && is_array( $decoded['data'] ) ) {
			return $decoded['data'];
		}
		$error = is_array( $decoded ) && isset( $decoded['error'] ) && is_array( $decoded['error'] ) ? $decoded['error'] : array();
		return new WP_Error(
			'astro96_' . ( isset( $error['code'] ) ? (string) $error['code'] : 'error' ),
			isset( $error['message'] ) ? (string) $error['message'] : __( 'The request failed.', 'astro96-api' ),
			array( 'status' => $status, 'retryable' => $status >= 500 || 429 === $status, 'field' => isset( $error['field'] ) ? $error['field'] : null )
		);
	}

	/**
	 * Download a finished file from its signed URL (no key needed). Returns the bytes, or a WP_Error.
	 *
	 * @param string $url The job's download_url.
	 * @return string|WP_Error
	 */
	public static function download( $url ) {
		$response = wp_remote_get( $url, array( 'timeout' => 120, 'redirection' => 3 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'astro96_download', __( 'The finished file could not be downloaded.', 'astro96-api' ) );
		}
		return (string) wp_remote_retrieve_body( $response );
	}
}
