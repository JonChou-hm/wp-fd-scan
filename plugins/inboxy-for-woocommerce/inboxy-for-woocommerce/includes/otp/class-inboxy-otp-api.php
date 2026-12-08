<?php
/**
 * Inboxy OTP API Communication
 *
 * Handles all communication with the Inboxy API for OTP operations.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thin HTTP client for the Inboxy OTP endpoints (setup, send, verify), used
 * by both the AJAX login flow and the admin settings screen.
 */
class Inboxy_OTP_Api {

	/**
	 * Base URL of the Inboxy API. Not filterable — the OTP flow requires
	 * talking to Inboxy's own WhatsApp sending infrastructure. It is the same
	 * INBOXY_API_URL the rest of the plugin uses; this module hard-coded the
	 * production host on its own, so a site pointed at another API (the local
	 * e2e harness) still sent its OTP calls to production.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Decrypted API token used to authenticate every request, or null if the
	 * site has none stored.
	 *
	 * @var string|null
	 */
	private $token;

	/**
	 * Builds the client, decrypting the stored token unless one is supplied.
	 *
	 * @param string|null $token Explicit API token to use instead of the one stored in options; pass null (the default) to read and decrypt the site's saved token via Inboxy_Security.
	 */
	public function __construct( $token = null ) {
		$this->base_url = INBOXY_API_URL;

		if ( $token ) {
			$this->token = $token;
		} else {
			$security    = new Inboxy_Security();
			$this->token = $security->get_api_token();
		}
	}

	/**
	 * Sends one authenticated request to the Inboxy API and normalises the
	 * result into a plain array so callers never have to branch on
	 * WP_Error vs. decoded JSON.
	 *
	 * @param string     $method   HTTP method, e.g. 'GET' or 'POST'.
	 * @param string     $endpoint API path beginning with a slash, appended to $base_url.
	 * @param array|null $body     Request payload to JSON-encode as the body, or null to send no body.
	 * @return array Always contains 'success' (bool); on failure also 'error' (string), 'status' (int|null) and 'errorCode' (mixed|null).
	 */
	private function request( $method, $endpoint, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization'              => 'Bearer ' . $this->token,
				'Content-Type'               => 'application/json',
				'Accept'                     => 'application/json',
				'X-Inboxy-Connector-Version' => INBOXY_WC_VERSION,
			),
		);

		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $this->base_url . $endpoint, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => $response->get_error_message(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 ) {
			if ( is_array( $data ) ) {
				$data['success'] = ! isset( $data['success'] ) || true === $data['success'];
				return $data;
			}
			return array( 'success' => true );
		}

		$error    = 'Request failed';
		$envelope = Inboxy_API::envelope_error_text( $data );
		if ( null !== $envelope ) {
			$error = $envelope;
		} elseif ( isset( $data['details'] ) && is_string( $data['details'] ) ) {
			// Meta/API detail is the actionable reason (for example a WABA
			// permission denial); do not hide it behind a generic wrapper.
			$error = $data['details'];
		} elseif ( isset( $data['error'] ) && is_string( $data['error'] ) ) {
			$error = $data['error'];
		} elseif ( isset( $data['message'] ) && is_string( $data['message'] ) ) {
			$error = $data['message'];
		}

		// EC-06: the API explains a template refusal in English and Arabic
		// (`guidance`), at the top level for a flat body and under
		// error.details for the envelope API-token callers get.
		$guidance = null;
		if ( isset( $data['guidance'] ) && is_array( $data['guidance'] ) ) {
			$guidance = $data['guidance'];
		} elseif ( isset( $data['error']['details']['guidance'] ) && is_array( $data['error']['details']['guidance'] ) ) {
			$guidance = $data['error']['details']['guidance'];
		}

		return array(
			'success'   => false,
			'error'     => $error,
			'status'    => $code,
			'errorCode' => isset( $data['errorCode'] ) ? $data['errorCode'] : ( isset( $data['error']['details']['errorCode'] ) ? $data['error']['details']['errorCode'] : null ),
			'guidance'  => $guidance,
		);
	}

	/**
	 * Validate the API token.
	 *
	 * @return array { valid: bool, company: { id, name, slug }, permissions: string[] }
	 */
	public function validate_token() {
		return $this->request( 'GET', '/api/v1/api-tokens/validate' );
	}

	/**
	 * Set up OTP: create WhatsApp template and enable OTP.
	 *
	 * @param string $language Template language, 'en' or 'ar'; selects which pre-approved WhatsApp OTP template Inboxy creates and enables.
	 * @return array Response from Inboxy_OTP_Api::request().
	 */
	public function setup_otp( $language = 'en' ) {
		return $this->request(
			'POST',
			'/api/v1/otp/setup',
			array(
				'language' => $language,
			)
		);
	}

	/**
	 * Send OTP to a phone number.
	 *
	 * @param string $phone   Full international phone number with no leading plus or symbols, e.g. 201012345678.
	 * @param string $purpose Reason for the OTP, VERIFICATION (phone login) or CUSTOM; controls which template copy Inboxy sends.
	 * @return array Response from Inboxy_OTP_Api::request().
	 */
	public function send_otp( $phone, $purpose = 'VERIFICATION' ) {
		return $this->request(
			'POST',
			'/api/v1/otp/send',
			array(
				'phone'   => $phone,
				'purpose' => $purpose,
			)
		);
	}

	/**
	 * Verify an OTP code.
	 *
	 * @param string $phone   Full international phone number, exactly as passed to send_otp(), used to look up the outstanding code at Inboxy.
	 * @param string $code    6-digit code the shopper typed in, checked against the one Inboxy sent.
	 * @param string $purpose Reason the OTP was sent, VERIFICATION or CUSTOM; must match the purpose used in send_otp().
	 * @return array Response from Inboxy_OTP_Api::request().
	 */
	public function verify_otp( $phone, $code, $purpose = 'VERIFICATION' ) {
		$result            = $this->request(
			'POST',
			'/api/v1/otp/verify',
			array(
				'phone'   => $phone,
				'code'    => $code,
				'purpose' => $purpose,
			)
		);
		$result['success'] = ! empty( $result['success'] ) && true === ( $result['verified'] ?? false );
		return $result;
	}
}
