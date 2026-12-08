<?php
/**
 * HttpTransport over the WordPress HTTP API, as HTTP/1.1 with a kept-alive connection: asked to
 * close it (WordPress's default), some servers (VIES, some courier hosts) end the connection without
 * closing TLS properly, and cURL built on OpenSSL 3 (common on hosting) then reports "unexpected eof
 * while reading" instead of their answer.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Transport;

final class WpHttpTransport implements HttpTransport {

	/** Headers every request carries (see above). */
	public static function keep_alive( array $headers ): array {
		return $headers + array( 'Connection' => 'keep-alive' );
	}

	public function post_json( string $url, string $json, array $headers, int $timeout ): array {
		return $this->result(
			wp_remote_post(
				$url,
				array(
					'timeout'     => $timeout,
					'httpversion' => '1.1',
					'redirection' => 0, // these are direct JSON API endpoints; never follow a redirect, which would forward the API credentials to wherever it points.
					'headers' => self::keep_alive(
						$headers + array(
							'Content-Type' => 'application/json; charset=utf-8',
							'Accept'       => 'application/json',
						)
					),
					'body'    => $json,
				)
			)
		);
	}

	public function get( string $url, array $headers, int $timeout, int $redirects = 0 ): array {
		return $this->result(
			wp_remote_get(
				$url,
				array(
					'timeout'     => $timeout,
					'httpversion' => '1.1',
					// Default 0: an API GET carries the credentials, so never follow a redirect that would
					// forward them. A credential-less download (a label PDF) may pass a small allowance.
					'redirection' => max( 0, $redirects ),
					'headers' => self::keep_alive( $headers ),
				)
			)
		);
	}

	public function send( string $method, string $url, ?string $body, array $headers, int $timeout ): array {
		return $this->result(
			wp_remote_request(
				$url,
				array(
					'method'  => strtoupper( $method ),
					'timeout'     => $timeout,
					'httpversion' => '1.1',
					'redirection' => 0, // direct JSON API endpoint; do not follow redirects (would forward the API credentials).
					'headers' => self::keep_alive( $headers ),
					'body'    => $body,
				)
			)
		);
	}

	/** @param array|\WP_Error $response */
	private function result( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'status'       => null,
				'body'         => null,
				'error'        => $response->get_error_message(),
				'content_type' => '',
			);
		}
		return array(
			'status'       => (int) wp_remote_retrieve_response_code( $response ),
			'body'         => (string) wp_remote_retrieve_body( $response ),
			'error'        => '',
			'content_type' => (string) wp_remote_retrieve_header( $response, 'content-type' ),
		);
	}
}
