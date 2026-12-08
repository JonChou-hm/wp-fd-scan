<?php
/**
 * API client for the Malvyn generation service.
 *
 * Implements the plugin side of API contract v1 + the v1.1 sheet
 * music addendum: Bearer key auth, idempotency keys on every POST,
 * and WP_Error values shaped after the service's error responses
 * (401 / 402 / 422). For 422s the service's machine error code
 * (e.g. audio_too_long) rides along in the WP_Error data so the
 * UI can speak precisely about what was refused.
 *
 * @package Malvyn_AI_Sheet_Music_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin client over wp_remote_* for the generation service.
 */
class Masm_API {

	/**
	 * Get the configured API base URL (no trailing slash).
	 *
	 * @return string
	 */
	public static function base_url() {
		$options = get_option( MASM_OPTION_KEY, array() );
		$base    = isset( $options['api_base_url'] ) && '' !== $options['api_base_url']
			? $options['api_base_url']
			: MASM_DEFAULT_API_BASE;
		return untrailingslashit( $base );
	}

	/**
	 * Get the stored API key, or an empty string when not connected.
	 *
	 * @return string
	 */
	public static function api_key() {
		$options = get_option( MASM_OPTION_KEY, array() );
		return isset( $options['api_key'] ) ? trim( (string) $options['api_key'] ) : '';
	}

	/**
	 * Whether an API key has been saved.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== self::api_key();
	}

	/**
	 * Perform a request against the service.
	 *
	 * @param string     $method HTTP method (GET or POST).
	 * @param string     $path   Path relative to the base URL, e.g. "/account".
	 * @param array|null $body   JSON body for POSTs, or null.
	 * @return array|WP_Error Decoded response body on success, WP_Error on failure.
	 *                        For 402 responses the WP_Error data carries
	 *                        array( 'balance' => int, 'required' => int );
	 *                        for 422 responses it carries
	 *                        array( 'service_error' => string ).
	 */
	protected static function request( $method, $path, $body = null ) {
		$key = self::api_key();
		if ( '' === $key ) {
			return new WP_Error(
				'masm_no_api_key',
				__( 'No API key is configured. An administrator can connect one under Malvyn AI Sheet Music settings.', 'malvyn-ai-sheet-music-generator' )
			);
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Accept'        => 'application/json',
		);

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => $headers,
		);

		if ( 'POST' === $method ) {
			$headers['Content-Type']    = 'application/json';
			$headers['Idempotency-Key'] = wp_generate_uuid4();
			$args['headers']            = $headers;
			$args['body']               = wp_json_encode( null === $body ? new stdClass() : $body );
		}

		$response = wp_remote_request( self::base_url() . $path, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'masm_http_error',
				sprintf(
					/* translators: %s: transport error message from WordPress. */
					__( 'Could not reach the generation service: %s', 'malvyn-ai-sheet-music-generator' ),
					$response->get_error_message()
				)
			);
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$raw     = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			$decoded = array();
		}

		if ( 200 === $code || 201 === $code ) {
			return $decoded;
		}

		switch ( $code ) {
			case 401:
				return new WP_Error(
					'masm_unauthorized',
					__( 'The API key was not accepted. Check the key in Malvyn AI Sheet Music settings and try again.', 'malvyn-ai-sheet-music-generator' )
				);
			case 402:
				return new WP_Error(
					'masm_insufficient_credits',
					__( 'Not enough credits on your account for this song.', 'malvyn-ai-sheet-music-generator' ),
					array(
						'balance'  => isset( $decoded['balance'] ) ? (int) $decoded['balance'] : 0,
						'required' => isset( $decoded['required'] ) ? (int) $decoded['required'] : 0,
					)
				);
			case 422:
				$message = isset( $decoded['message'] ) && '' !== $decoded['message']
					? (string) $decoded['message']
					: __( 'The generation service rejected the request.', 'malvyn-ai-sheet-music-generator' );
				return new WP_Error(
					'masm_invalid_request',
					$message,
					array(
						'service_error' => isset( $decoded['error'] ) ? (string) $decoded['error'] : '',
					)
				);
			default:
				return new WP_Error(
					'masm_service_error',
					sprintf(
						/* translators: %d: HTTP status code returned by the service. */
						__( 'The generation service returned an unexpected response (HTTP %d). Please try again shortly.', 'malvyn-ai-sheet-music-generator' ),
						$code
					)
				);
		}
	}

	/**
	 * GET /account — account name, credit balance, enabled services, rates.
	 *
	 * @return array|WP_Error
	 */
	public static function get_account() {
		return self::request( 'GET', '/account' );
	}

	/**
	 * POST /jobs — submit a sheet music job.
	 *
	 * Sheet Music body (contract v1.1): service "sheetmusic", the
	 * recording's public audio_url, and optional title / words_by /
	 * lyrics pass-through strings. The service probes the recording
	 * before reserving anything and charges a flat 5 credits per
	 * song; the response reports the exact credits_charged.
	 *
	 * @param array $body Job body per the contract.
	 * @return array|WP_Error 201 body: job_id, status, credits_charged.
	 */
	public static function submit_job( array $body ) {
		return self::request( 'POST', '/jobs', $body );
	}

	/**
	 * GET /jobs/{id} — job status, deliverable files, charge and
	 * refund amounts. Sheet-music jobs carry a `files` list
	 * (lead_sheet_pdf, musicxml, midi) and never a result_url.
	 *
	 * @param string $job_id Service-side job identifier.
	 * @return array|WP_Error
	 */
	public static function get_job( $job_id ) {
		return self::request( 'GET', '/jobs/' . rawurlencode( $job_id ) );
	}

	/**
	 * Test the stored key by reading the account. Used by the settings
	 * screen's "Test connection" button.
	 *
	 * @return array|WP_Error Account payload on success.
	 */
	public static function test_connection() {
		return self::get_account();
	}
}
