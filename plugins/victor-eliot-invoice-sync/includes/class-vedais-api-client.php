<?php
/**
 * Doklad.ai HTTP client.
 *
 * @package VictorEliotInvoiceSync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small API adapter that keeps HTTP and response handling out of order logic.
 */
final class VEDAIS_API_Client {

	/** @var string */
	private $base_url;

	/** @var string */
	private $token;

	/** @var callable|null */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param string        $base_url API base URL.
	 * @param string        $token Bearer token.
	 * @param callable|null $logger Logger callback.
	 */
	public function __construct( $base_url, $token, $logger = null ) {
		$this->base_url = untrailingslashit( (string) $base_url );
		$this->token    = (string) $token;
		$this->logger   = is_callable( $logger ) ? $logger : null;
	}

	/**
	 * Make an API request and decode JSON responses.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path Relative API path.
	 * @param array|null $payload Optional JSON payload.
	 * @param string     $idempotency_key Optional idempotency key.
	 * @return array|WP_Error
	 */
	public function request( $method, $path, $payload = null, $idempotency_key = '' ) {
		if ( '' === $this->token ) {
			return new WP_Error( 'vedais_missing_token', __( 'Missing Doklad.ai API token.', 'victor-eliot-invoice-sync' ) );
		}

		$headers = array(
			'Accept'        => 'application/json',
			'Authorization' => 'Bearer ' . $this->token,
			'User-Agent'    => 'Victor-Eliot-Invoice-Sync/' . VEDAIS_VERSION . '; ' . home_url( '/' ),
		);

		if ( null !== $payload ) {
			$headers['Content-Type'] = 'application/json; charset=utf-8';
		}

		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = sanitize_text_field( $idempotency_key );
		}

		$args = array(
			'method'      => strtoupper( $method ),
			'timeout'     => 25,
			'redirection' => 2,
			'headers'     => $headers,
		);

		if ( null !== $payload ) {
			$args['body'] = wp_json_encode( $payload );
		}

		$url      = $this->base_url . '/' . ltrim( $path, '/' );
		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'vedais_transport_error',
				$response->get_error_message(),
				array( 'retryable' => true )
			);
		}

		$status       = (int) wp_remote_retrieve_response_code( $response );
		$body         = (string) wp_remote_retrieve_body( $response );
		$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		$data         = false !== stripos( $content_type, 'json' ) || '' === $content_type ? json_decode( $body, true ) : null;

		if ( $status >= 200 && $status < 300 ) {
			return array(
				'status'   => $status,
				'data'     => is_array( $data ) ? $data : array(),
				'body'     => $body,
				'headers'  => wp_remote_retrieve_headers( $response ),
				'response' => $response,
			);
		}

		$message = $this->extract_error_message( $data, $body );
		$in_progress_conflict = 409 === $status && is_array( $data ) && isset( $data['error'] ) && 'IDEMPOTENCY_IN_PROGRESS' === $data['error'];
		$retry_after_header   = absint( wp_remote_retrieve_header( $response, 'retry-after' ) );
		$error                = new WP_Error(
			'vedais_api_error',
			sprintf(
				/* translators: 1: HTTP status, 2: Doklad.ai error message. */
				__( 'Doklad.ai returned HTTP %1$d: %2$s', 'victor-eliot-invoice-sync' ),
				$status,
				$message
			),
			array(
				'status'      => $status,
				'retryable'   => 408 === $status || 425 === $status || 429 === $status || $status >= 500 || $in_progress_conflict,
				'retry_after' => $in_progress_conflict ? max( 5, $retry_after_header ) : $retry_after_header,
			)
		);

		$this->write_log( strtoupper( $method ) . ' ' . $path . ' failed with HTTP ' . $status, 'error' );

		return $error;
	}

	/**
	 * Download a PDF response.
	 *
	 * @param string $invoice_id Invoice ID.
	 * @return array|WP_Error
	 */
	public function download_pdf( $invoice_id ) {
		$response = $this->request( 'GET', '/invoices/' . rawurlencode( (string) $invoice_id ) . '/pdf' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$raw_response = $response['response'];
		$content_type = (string) wp_remote_retrieve_header( $raw_response, 'content-type' );
		$body         = (string) wp_remote_retrieve_body( $raw_response );

		if ( false === stripos( $content_type, 'application/pdf' ) || '' === $body || 0 !== strpos( ltrim( $body ), '%PDF-' ) ) {
			return new WP_Error( 'vedais_invalid_pdf', __( 'Doklad.ai did not return a PDF document.', 'victor-eliot-invoice-sync' ) );
		}

		return array(
			'body'         => $body,
			'content_type' => 'application/pdf',
		);
	}

	/**
	 * Build a browser-facing Doklad.ai URL derived from the configured API base URL.
	 *
	 * @param string $path Relative web path, e.g. /invoices/123.
	 * @return string
	 */
	public function get_web_url( $path ) {
		$web_base = preg_replace( '#/api$#i', '', $this->base_url );
		if ( ! is_string( $web_base ) || '' === trim( $web_base ) ) {
			$web_base = 'https://doklad.ai';
		}

		return untrailingslashit( $web_base ) . '/' . ltrim( (string) $path, '/' );
	}

	/**
	 * Extract a human-readable API error without exposing secrets.
	 *
	 * @param mixed  $data Decoded response.
	 * @param string $body Raw response body.
	 * @return string
	 */
	private function extract_error_message( $data, $body ) {
		$message = '';

		if ( is_array( $data ) ) {
			foreach ( array( 'message', 'error', 'detail' ) as $key ) {
				if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
					$message = (string) $data[ $key ];
					break;
				}
			}

			foreach ( array( 'details', 'errors' ) as $list_key ) {
				if ( isset( $data[ $list_key ] ) && is_array( $data[ $list_key ] ) ) {
					$detail_messages = array();
					foreach ( $data[ $list_key ] as $item ) {
						if ( is_array( $item ) && isset( $item['message'] ) && is_scalar( $item['message'] ) ) {
							$detail_messages[] = (string) $item['message'];
						} elseif ( is_scalar( $item ) ) {
							$detail_messages[] = (string) $item;
						}
					}
					if ( ! empty( $detail_messages ) ) {
						$joined  = implode( '; ', array_unique( $detail_messages ) );
						$message = ( '' === $message || 'Validation error' === $message )
							? $joined
							: $message . ' (' . $joined . ')';
						break;
					}
				}
			}
		}

		if ( '' === $message && '' !== $body ) {
			$message = wp_strip_all_tags( substr( $body, 0, 500 ) );
		}

		return '' !== $message ? sanitize_text_field( $message ) : __( 'Unknown API error.', 'victor-eliot-invoice-sync' );
	}

	/**
	 * Send an internal log message.
	 *
	 * @param string $message Message.
	 * @param string $level Log level.
	 */
	private function write_log( $message, $level ) {
		if ( $this->logger ) {
			call_user_func( $this->logger, $message, $level );
		}
	}
}
