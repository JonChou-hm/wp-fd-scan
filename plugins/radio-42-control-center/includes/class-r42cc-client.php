<?php
/**
 * Client for the Radio 42 control API.
 *
 * Every call is made from PHP, server to server: the API token never reaches the
 * browser. The token and URL can be pinned in wp-config.php with the constants
 * R42CC_API_URL and R42CC_API_TOKEN (they then win over the saved settings).
 *
 * @package Radio42ControlCenter
 */

defined( 'ABSPATH' ) || exit;

final class R42CC_Client {

	const OPTION = 'r42cc_settings';

	/**
	 * Saved settings with defaults.
	 *
	 * @return array{api_url:string,api_token:string,live_port:int,verify_ssl:bool}
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$settings = array(
			'api_url'   => isset( $saved['api_url'] ) ? (string) $saved['api_url'] : '',
			'api_token' => isset( $saved['api_token'] ) ? (string) $saved['api_token'] : '',
			'live_port' => isset( $saved['live_port'] ) ? (int) $saved['live_port'] : 8005,
			'verify_ssl' => isset( $saved['verify_ssl'] ) ? (bool) $saved['verify_ssl'] : true,
		);

		if ( defined( 'R42CC_API_URL' ) && R42CC_API_URL ) {
			$settings['api_url'] = (string) R42CC_API_URL;
		}
		if ( defined( 'R42CC_API_TOKEN' ) && R42CC_API_TOKEN ) {
			$settings['api_token'] = (string) R42CC_API_TOKEN;
		}

		return $settings;
	}

	public static function base_url(): string {
		return untrailingslashit( self::settings()['api_url'] );
	}

	public static function is_configured(): bool {
		$settings = self::settings();
		return '' !== $settings['api_url'] && '' !== $settings['api_token'];
	}

	/**
	 * Calls the API and returns the decoded JSON, or a WP_Error.
	 *
	 * @param string     $method  GET, POST, PUT or DELETE.
	 * @param string     $path    Path starting with "/", already URL-encoded.
	 * @param array|null $payload Sent as JSON when not null.
	 * @param bool       $auth    False for the two public routes (/health, /cover/*).
	 * @return array|WP_Error
	 */
	public static function request( string $method, string $path, ?array $payload = null, bool $auth = true ) {
		if ( '' === self::base_url() ) {
			return new WP_Error( 'r42cc_not_configured', __( 'The radio server is not configured yet.', 'radio-42-control-center' ) );
		}

		$args = array(
			'method'  => $method,
			'timeout'   => 10,
			'sslverify' => self::settings()['verify_ssl'],
			'headers'   => array( 'Accept' => 'application/json' ),
		);
		if ( $auth ) {
			$args['headers']['Authorization'] = 'Bearer ' . self::settings()['api_token'];
		}
		if ( null !== $payload ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $payload );
		}

		return self::parse( wp_remote_request( self::base_url() . $path, $args ) );
	}

	/**
	 * Streams a local file to the API (PUT, raw body) without loading it in memory.
	 *
	 * @param string $path         API path, already URL-encoded.
	 * @param string $file         Local file to send.
	 * @param string $content_type MIME type.
	 * @return array|WP_Error
	 */
	public static function upload( string $path, string $file, string $content_type ) {
		if ( '' === self::base_url() ) {
			return new WP_Error( 'r42cc_not_configured', __( 'The radio server is not configured yet.', 'radio-42-control-center' ) );
		}

		$size   = filesize( $file );
		$handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $size || false === $handle ) {
			return new WP_Error( 'r42cc_read', __( 'Could not read the uploaded file.', 'radio-42-control-center' ) );
		}

		$stream = static function ( $curl ) use ( $handle, $size ) {
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt
			curl_setopt( $curl, CURLOPT_UPLOAD, true );
			curl_setopt( $curl, CURLOPT_INFILE, $handle );
			curl_setopt( $curl, CURLOPT_INFILESIZE, $size );
			// phpcs:enable
		};

		add_action( 'http_api_curl', $stream );
		$response = wp_remote_request(
			self::base_url() . $path,
			array(
				'method'    => 'PUT',
				'timeout'   => 900,
				'sslverify' => self::settings()['verify_ssl'],
				'headers' => array(
					'Authorization' => 'Bearer ' . self::settings()['api_token'],
					'Content-Type'  => $content_type,
					'Expect'        => '',
				),
				'body'    => '',
			)
		);
		remove_action( 'http_api_curl', $stream );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return self::parse( $response );
	}

	/**
	 * Fetches a cover image from the API (public route).
	 *
	 * @param string $name File name, e.g. "Song.jpg".
	 * @return string|WP_Error Raw image bytes.
	 */
	public static function cover( string $name ) {
		if ( '' === self::base_url() ) {
			return new WP_Error( 'r42cc_not_configured', __( 'The radio server is not configured yet.', 'radio-42-control-center' ) );
		}
		$response = wp_remote_get(
			self::base_url() . '/cover/' . rawurlencode( $name ),
			array(
				'timeout'             => 10,
				'sslverify'           => self::settings()['verify_ssl'],
				'limit_response_size' => 5 * MB_IN_BYTES,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'r42cc_cover', __( 'Cover not found.', 'radio-42-control-center' ) );
		}
		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Turns an HTTP response into decoded JSON or a readable WP_Error.
	 *
	 * @param array|WP_Error $response Result of wp_remote_request().
	 * @return array|WP_Error
	 */
	private static function parse( $response ) {
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'r42cc_unreachable',
				sprintf(
					/* translators: %s: technical error message. */
					__( 'Cannot reach the radio server (%s).', 'radio-42-control-center' ),
					$response->get_error_message()
				),
				array( 'status' => 502 )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code >= 200 && $code < 300 ) {
			if ( is_array( $data ) ) {
				return $data;
			}
			if ( '' === trim( $body ) ) {
				return array();
			}
			// A 2xx that is not JSON is usually a login page or another site: not the radio API.
			return new WP_Error( 'r42cc_bad_response', __( 'The answer is not from the radio API. Check the API URL.', 'radio-42-control-center' ), array( 'status' => 502 ) );
		}
		if ( 401 === $code ) {
			return new WP_Error( 'r42cc_unauthorized', __( 'The radio server refused the API token.', 'radio-42-control-center' ), array( 'status' => 502 ) );
		}

		// The API's own wording is not shown (it is not translated): the plugin maps the
		// status to a translatable message and keeps the original text as "detail".
		switch ( $code ) {
			case 400:
				$message = __( 'The radio server rejected the request.', 'radio-42-control-center' );
				break;
			case 404:
				$message = __( 'Not found on the radio server.', 'radio-42-control-center' );
				break;
			case 411:
			case 413:
				$message = __( 'The file is too large for the radio server (see max_upload_mb).', 'radio-42-control-center' );
				break;
			case 409:
				$message = __( 'Not possible right now: the sound is in the queue, or a sound with the same name already exists.', 'radio-42-control-center' );
				break;
			case 415:
				$message = __( 'The radio server does not accept this file type.', 'radio-42-control-center' );
				break;
			case 502:
			case 503:
				$message = __( 'The broadcast engine does not answer. Check the radio server.', 'radio-42-control-center' );
				break;
			default:
				$message = sprintf(
					/* translators: %d: HTTP status code. */
					__( 'The radio server answered with an error (HTTP %d).', 'radio-42-control-center' ),
					$code
				);
		}

		return new WP_Error(
			'r42cc_api_error',
			$message,
			array(
				'status' => $code >= 400 && $code < 500 ? $code : 502,
				'detail' => ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) ? $data['error'] : '',
			)
		);
	}
}
