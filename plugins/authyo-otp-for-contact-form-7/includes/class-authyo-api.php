<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CF7_Authyo_API {
	private $app_id;
	private $client_id;
	private $client_secret;

	const SEND_URL   = 'https://app.authyo.io/api/v1/auth/sendotp';
	const VERIFY_URL = 'https://app.authyo.io/api/v1/auth/verifyotp';
	const COUNTRY_LIST_URL = 'https://app.authyo.io/api/v1/user/getcountrylist';

	public function __construct() {
		$s = function_exists( 'authyo_cf7_get_settings' )
			? authyo_cf7_get_settings()
			: ( function_exists( 'cf7_authyo_get_settings' ) ? cf7_authyo_get_settings() : [] );

		$this->app_id        = $s['app_id'] ?? '';
		$this->client_id     = $s['client_id'] ?? '';
		$this->client_secret = $s['client_secret'] ?? '';
	}

	private function headers(): array {
		$h = [
			'clientId'     => $this->client_id,
			'clientSecret' => $this->client_secret,
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		];
		if ( ! empty( $this->app_id ) ) $h['appId'] = $this->app_id;

		// origin is documented as "the web URL the request is coming from" and is
		// matched against the domain registered for the app. Omit it entirely when
		// the host cannot be derived — an empty origin is not the same as no
		// origin, and is more likely to be rejected outright.
		$origin = self::origin();
		if ( '' !== $origin ) {
			$h['origin'] = $origin;
		}

		return $h;
	}

	/**
	 * Derive the site's origin URL to identify the calling site to the Authyo API.
	 *
	 * Uses home_url() (the site's public front-end URL) since that is what would be
	 * registered against the app on the Authyo dashboard. Returns '' if it cannot be
	 * safely determined, so headers() can omit the header rather than send a blank one.
	 */
	private static function origin(): string {
		if ( ! function_exists( 'home_url' ) ) {
			return '';
		}

		$url = home_url();
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return '';
		}

		return $url;
	}

	public function send_otp( string $to, string $channel = 'email', int $otp_length = 6, int $expiry_seconds = 300 ) {
		// Normalize channel to API expected values: email, sms, whatsapp, voicecall
		$normalized = strtolower( trim( $channel ) );
		if ( $normalized === 'voice' ) { $normalized = 'voicecall'; }
		if ( ! in_array( $normalized, [ 'email', 'sms', 'whatsapp', 'voicecall' ], true ) ) {
			$normalized = 'email';
		}
		$args = [
			'headers'     => $this->headers(),
			'timeout'     => 15,
			'redirection' => 2,
		];

		$url = add_query_arg( [
			'to'        => $to,
			'otpLength' => $otp_length,
			'expiry'    => $expiry_seconds,
			'authWay'   => $normalized,
		], self::SEND_URL );

		$res = wp_remote_get( $url, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'http_error', $res->get_error_message(), [
				'error_type' => 'wp_http',
				'request'    => [ 'url' => $url ],
			] );
		}

		$code     = wp_remote_retrieve_response_code( $res );
		$body_raw = wp_remote_retrieve_body( $res );
		$body     = json_decode( $body_raw, true );

		if ( $code >= 200 && $code < 300 && ! empty( $body['data']['results'][0]['maskId'] ) ) {
			return [
				'success' => true,
				'maskId'  => sanitize_text_field( $body['data']['results'][0]['maskId'] ),
				'http'    => [ 'status' => $code ],
			];
		}

		// Check for wallet exhausted/low balance errors
		$results = $body['data']['results'] ?? [];
		$first_result = is_array( $results ) && ! empty( $results ) ? $results[0] : null;
		$fail_message = $first_result['message'] ?? $body['message'] ?? '';
		$wallet_exhausted = ( stripos( $fail_message, 'wallet' ) !== false && stripos( $fail_message, 'low' ) !== false );

		return new WP_Error(
			'authyo_send_failed',
			__( 'Failed to send OTP', 'authyo-otp-for-contact-form-7' ),
			[
				'status'           => $code,
				'message'          => $fail_message,
				'wallet_exhausted' => $wallet_exhausted,
			]
		);
	}

	public function verify_otp( string $maskId, string $otp ) {
		$args = [
			'headers' => $this->headers(),
			'timeout' => 15,
		];
		$url = add_query_arg( [ 'maskId' => $maskId, 'otp' => $otp ], self::VERIFY_URL );

		$res = wp_remote_get( $url, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'http_error', $res->get_error_message(), [
				'error_type' => 'wp_http',
				'request'    => [ 'url' => $url ],
			] );
		}

		$code     = wp_remote_retrieve_response_code( $res );
		$body_raw = wp_remote_retrieve_body( $res );
		$body     = json_decode( $body_raw, true );

		$success = false;
		if ( isset( $body['success'] ) ) {
			if ( is_bool( $body['success'] ) ) {
				$success = $body['success'];
			} else {
				$parsed  = filter_var( $body['success'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
				$success = ( $parsed === true );
			}
		}

		$verified_flag = null;
		if ( isset( $body['data']['verified'] ) ) {
			$verified_flag = (bool) $body['data']['verified'];
		} elseif ( isset( $body['data']['status'] ) ) {
			$verified_flag = ( strtoupper( (string) $body['data']['status'] ) === 'VERIFIED' );
		}

		$ok = ( $code >= 200 && $code < 300 ) && $success === true && ( $verified_flag === true || $verified_flag === null );

		if ( $ok ) {
			return [
				'success' => true,
				'http'    => [ 'status' => $code ],
			];
		}

		return new WP_Error(
			'authyo_verify_failed',
			__( 'OTP Is Wrong', 'authyo-otp-for-contact-form-7' ),
			[
				'status'  => $code,
			]
		);
	}

	public function get_country_list() {
		$args = [
			'headers' => $this->headers(),
			'timeout' => 15,
		];

		$res = wp_remote_get( self::COUNTRY_LIST_URL, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'http_error', $res->get_error_message(), [
				'error_type' => 'wp_http',
				'request'    => [ 'url' => self::COUNTRY_LIST_URL ],
			] );
		}

		$code     = wp_remote_retrieve_response_code( $res );
		$body_raw = wp_remote_retrieve_body( $res );
		$body     = json_decode( $body_raw, true );

		if ( $code >= 200 && $code < 300 && is_array( $body ) ) {
			return [
				'success' => true,
				'data'    => $body,
				'http'    => [ 'status' => $code ],
			];
		}

		return new WP_Error(
			'authyo_country_list_failed',
			__( 'Failed to fetch country list', 'authyo-otp-for-contact-form-7' ),
			[
				'status'  => $code,
			]
		);
	}
}