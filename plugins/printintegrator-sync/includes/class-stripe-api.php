<?php
/**
 * Minimal Stripe API client for Checkout Sessions.
 *
 * @package PrintIntegrator
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_Stripe_API {

	/**
	 * Stripe secret key.
	 *
	 * @var string
	 */
	private $secret_key;

	/**
	 * @param string $secret_key Stripe secret key.
	 */
	public function __construct( $secret_key ) {
		$this->secret_key = (string) $secret_key;
	}

	/**
	 * @param array $params Session parameters.
	 * @return array|WP_Error
	 */
	public function create_checkout_session( $params ) {
		return $this->request( 'POST', 'checkout/sessions', $params );
	}

	/**
	 * @param string $session_id Checkout session id.
	 * @return array|WP_Error
	 */
	public function retrieve_checkout_session( $session_id ) {
		return $this->request( 'GET', 'checkout/sessions/' . rawurlencode( $session_id ), array() );
	}

	/**
	 * @param string $method HTTP method.
	 * @param string $path   API path without leading slash.
	 * @param array  $params Request body or query.
	 * @return array|WP_Error
	 */
	private function request( $method, $path, $params ) {
		$url = 'https://api.stripe.com/v1/' . ltrim( $path, '/' );

		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->secret_key,
			),
		);

		if ( 'GET' === $method && ! empty( $params ) ) {
			$url = add_query_arg( $params, $url );
		} else {
			$args['body'] = $this->build_body( $params );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $body ) ? ( $body['error']['message'] ?? 'Stripe API error' ) : 'Stripe API error';
			return new WP_Error( 'stripe_api_error', $message );
		}

		return is_array( $body ) ? $body : array();
	}

	/**
	 * Flatten nested arrays for Stripe's form encoding.
	 *
	 * @param array  $params Parameters.
	 * @param string $prefix Key prefix.
	 * @return array
	 */
	private function build_body( $params, $prefix = '' ) {
		$body = array();
		foreach ( $params as $key => $value ) {
			$full_key = $prefix ? $prefix . '[' . $key . ']' : (string) $key;
			if ( is_array( $value ) ) {
				$body = array_merge( $body, $this->build_body( $value, $full_key ) );
			} elseif ( null !== $value && '' !== $value ) {
				$body[ $full_key ] = is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value;
			}
		}
		return $body;
	}
}
