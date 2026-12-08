<?php
/**
 * Klaviyo connection: which key to use, and the event request itself.
 */

defined( 'ABSPATH' ) || exit;

class SCFK_Klaviyo {

	/** Klaviyo API revision the payloads below are written for. */
	const API_REVISION = '2026-10-15';

	const CLIENT_URL = 'https://a.klaviyo.com/client/events';
	const SERVER_URL = 'https://a.klaviyo.com/api/events';

	/**
	 * Names of required plugins that are not active.
	 */
	public static function missing_dependencies() {
		$missing = array();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$missing[] = 'WooCommerce';
		}
		if ( ! function_exists( 'WCK' ) ) {
			$missing[] = 'Klaviyo';
		}
		return $missing;
	}

	public static function is_private_key( $key ) {
		// Same formats the Klaviyo plugin accepts: legacy pk_ + 34 hex, or pk_ + company id + _ + 34 hex.
		return (bool) preg_match( '/^pk_([0-9a-f]{34}|[A-Za-z0-9]+_[0-9a-f]{34})$/', (string) $key );
	}

	/**
	 * Public API key (company ID) saved by the Klaviyo plugin when the store was connected.
	 */
	public static function public_key() {
		$key = '';
		if ( function_exists( 'WCK' ) && isset( WCK()->options ) && method_exists( WCK()->options, 'get_klaviyo_option' ) ) {
			$key = (string) WCK()->options->get_klaviyo_option( 'klaviyo_public_api_key' );
		}
		if ( '' === $key ) {
			$settings = (array) get_option( 'klaviyo_settings', array() );
			$key      = (string) ( $settings['klaviyo_public_api_key'] ?? ( $settings['public_api_key'] ?? '' ) );
		}
		$key = trim( $key );
		// The Klaviyo plugin purges private keys pasted in the public field; never send one to a client endpoint.
		return ( '' === $key || self::is_private_key( $key ) ) ? '' : $key;
	}

	/**
	 * Private key: SCFK_KLAVIYO_PRIVATE_KEY in wp-config.php wins over the settings field.
	 */
	public static function private_key() {
		if ( defined( 'SCFK_KLAVIYO_PRIVATE_KEY' ) && self::is_private_key( SCFK_KLAVIYO_PRIVATE_KEY ) ) {
			return SCFK_KLAVIYO_PRIVATE_KEY;
		}
		$key = (string) SCFK_Settings::get( 'private_key' );
		return self::is_private_key( $key ) ? $key : '';
	}

	public static function private_key_from_constant() {
		return defined( 'SCFK_KLAVIYO_PRIVATE_KEY' ) && self::is_private_key( SCFK_KLAVIYO_PRIVATE_KEY );
	}

	/**
	 * How events will be sent: 'private', 'public' or '' (not connected).
	 */
	public static function mode() {
		if ( self::private_key() ) {
			return 'private';
		}
		return self::public_key() ? 'public' : '';
	}

	/**
	 * Sends one event.
	 *
	 * @param array $attributes data.attributes of a Klaviyo event (properties, metric, profile, time, value...).
	 * @return array { ok: bool, code: int, message: string, retry_after: int, retryable: bool }
	 */
	public static function send_event( array $attributes ) {
		$headers = array(
			'revision'     => self::API_REVISION,
			'Content-Type' => 'application/vnd.api+json',
			'Accept'       => 'application/vnd.api+json',
		);

		$mode = self::mode();
		if ( 'private' === $mode ) {
			$url                      = self::SERVER_URL;
			$headers['Authorization'] = 'Klaviyo-API-Key ' . self::private_key();
		} elseif ( 'public' === $mode ) {
			$url = add_query_arg( 'company_id', rawurlencode( self::public_key() ), self::CLIENT_URL );
		} else {
			return array(
				'ok'          => false,
				'code'        => 0,
				'message'     => __( 'Klaviyo is not connected: connect the Klaviyo plugin or add a private API key.', 'statuscast-for-klaviyo' ),
				'retry_after' => 0,
				'retryable'   => false,
			);
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => $headers,
				'body'    => wp_json_encode(
					array(
						'data' => array(
							'type'       => 'event',
							'attributes' => $attributes,
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'          => false,
				'code'        => 0,
				'message'     => $response->get_error_message(),
				'retry_after' => 0,
				'retryable'   => true,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 202 === $code ) {
			return array(
				'ok'          => true,
				'code'        => $code,
				'message'     => '',
				'retry_after' => 0,
				'retryable'   => false,
			);
		}

		$message = '';
		$body    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! empty( $body['errors'][0] ) ) {
			$error   = $body['errors'][0];
			$message = (string) ( ! empty( $error['detail'] ) ? $error['detail'] : ( $error['title'] ?? '' ) );
		}

		return array(
			'ok'          => false,
			'code'        => $code,
			'message'     => '' !== $message ? $message : wp_remote_retrieve_response_message( $response ),
			'retry_after' => (int) wp_remote_retrieve_header( $response, 'retry-after' ),
			'retryable'   => 429 === $code || $code >= 500,
		);
	}
}
