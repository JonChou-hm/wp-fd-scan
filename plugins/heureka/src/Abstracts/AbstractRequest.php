<?php

namespace Heureka\Abstracts;

use Heureka\Repositories\SettingsRepository;
use HeurekaDeps\Wpify\Log\RotatingFileLog;

abstract class AbstractRequest {

	const METHOD_POST = 'POST';
	const METHOD_POST_MULTIPART = 'POST_MULTIPART';
	const METHOD_GET = 'GET';
	const METHOD_PUT = 'PUT';

	const REQUEST_TIMEOUT = 30;

	public SettingsRepository $settings_repository;
	protected RotatingFileLog $log;

	public function __construct( SettingsRepository $settings_repository, RotatingFileLog $log ) {
		$this->settings_repository = $settings_repository;
		$this->log                 = $log;
	}

	public function call( string $endpoint, string $method, array $data = array() ) {
		$api_url = $this->settings_repository->get_marketplace_setting( 'api_url' );
		if ( substr( $api_url, - 1 ) !== '/' ) {
			$api_url .= '/';
		}
		$url      = $api_url . $endpoint;
		$response = null;

		// Pre-flight info log — useful for debugging "did the API actually fire?".
		$this->log->info( 'Heureka API call', array(
			'method'   => $method,
			'endpoint' => $endpoint,
			'url'      => $url,
			'payload'  => $this->sanitize_payload_for_log( $data ),
		) );

		if ( $method === self::METHOD_GET ) {
			$response = wp_remote_get( add_query_arg( $data, $url ), array(
				'timeout' => self::REQUEST_TIMEOUT,
			) );
		} elseif ( $method === self::METHOD_POST ) {
			$response = wp_remote_post( $url, array(
				'body'    => $data,
				'timeout' => self::REQUEST_TIMEOUT,
			) );
		} elseif ( $method === self::METHOD_PUT ) {
			$response = wp_remote_request( $url, array(
				'body'    => $data,
				'method'  => self::METHOD_PUT,
				'timeout' => self::REQUEST_TIMEOUT,
			) );
		} elseif ( $method === self::METHOD_POST_MULTIPART ) {
			$response = wp_remote_post( $url, array(
				'timeout' => self::REQUEST_TIMEOUT,
				'body'    => array(
					'order_id' => $data['order_id'],
					'invoice'  => new \CURLStringFile(
						file_get_contents( $data['invoice'] ),
						basename( $data['invoice'] ),
						'application/pdf'
					),
				),
			) );
		}

		if ( is_wp_error( $response ) ) {
			$this->log->error( 'Heureka API request failed', array(
				'url'    => $url,
				'method' => $method,
				'error'  => $response->get_error_message(),
			) );

			return null;
		}

		$status_code  = wp_remote_retrieve_response_code( $response );
		$body         = wp_remote_retrieve_body( $response );
		$content_type = wp_remote_retrieve_header( $response, 'content-type' );

		if ( $status_code < 200 || $status_code >= 300 ) {
			$context = array(
				'url'          => $url,
				'method'       => $method,
				'status_code'  => $status_code,
				'content_type' => $content_type,
				'body'         => $this->format_body_for_log( $body, $content_type ),
			);
			// HTTP 405: spec requires the server to return `Allow:` listing accepted methods.
			// Capture it so we can see exactly what Heureka expects without guessing.
			if ( 405 === (int) $status_code ) {
				$context['allow'] = wp_remote_retrieve_header( $response, 'allow' );
			}
			$this->log->error( 'Heureka API unexpected status', $context );

			return null;
		}

		$decoded = json_decode( $body, ARRAY_A );

		if ( $body && null === $decoded ) {
			$this->log->error( 'Heureka API invalid JSON response', array(
				'url'          => $url,
				'content_type' => $content_type,
				'body'         => $this->format_body_for_log( $body, $content_type ),
			) );

			return null;
		}

		// Success log — confirms the API call completed with 2xx and a parseable response.
		$this->log->info( 'Heureka API success', array(
			'method'      => $method,
			'endpoint'    => $endpoint,
			'status_code' => $status_code,
		) );

		return $decoded;
	}

	/**
	 * Strip large or sensitive fields from a payload before logging.
	 *
	 * Currently just truncates very long string values and replaces uploaded file paths
	 * (POST_MULTIPART) with a placeholder so the log stays readable.
	 *
	 * @param array<string, mixed> $payload
	 */
	private function sanitize_payload_for_log( array $payload ): array {
		$out = array();
		foreach ( $payload as $key => $value ) {
			if ( 'invoice' === $key && is_string( $value ) ) {
				$out[ $key ] = '[file: ' . basename( $value ) . ']';
				continue;
			}
			if ( is_string( $value ) && strlen( $value ) > 200 ) {
				$out[ $key ] = mb_substr( $value, 0, 200, 'UTF-8' ) . '…';
				continue;
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * Produce a human-readable excerpt of an API response body for logging.
	 *
	 * HTML bodies (WAF challenge pages etc.) are reduced to `<title>` plus a
	 * short plain-text excerpt so the log stays readable. Other responses are
	 * truncated to 500 characters.
	 */
	private function format_body_for_log( string $body, string $content_type ): string {
		if ( '' === $body ) {
			return '';
		}

		$is_html = false !== stripos( $content_type, 'html' )
			|| ( isset( $body[0] ) && '<' === $body[0] );

		if ( ! $is_html ) {
			return mb_substr( $body, 0, 500, 'UTF-8' );
		}

		$title = '';
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $body, $m ) ) {
			$title = trim( wp_strip_all_tags( $m[1] ) );
		}

		$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $body ) ) );
		$text = mb_substr( $text, 0, 200, 'UTF-8' );

		return sprintf( '[HTML] title="%s" text="%s"', $title, $text );
	}
}
