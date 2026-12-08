<?php

namespace GTLSS\AI;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Client {

	/**
	 * Default endpoint for OpenAI-compatible Chat Completions.
	 * Filterable for future providers.
	 */
	private const DEFAULT_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

	/**
	 * Default model (can be overridden via filter).
	 */
	private const DEFAULT_MODEL = 'gpt-4o-mini';

	/**
	 * Generate bullets summary (array of strings) from plain text content.
	 *
	 * @param string $plain_text Plain text content.
	 * @return array<int, string>|WP_Error
	 */
	public function generate_bullets( string $plain_text ) {
		$enabled = (bool) get_option( 'gtlss_enabled', false );
		if ( ! $enabled ) {
			return new WP_Error( 'gtlss_disabled', __( 'Opt-in disabled.', 'gtlss' ) );
		}

		$api_key = trim( (string) get_option( 'gtlss_api_key', '' ) );
		if ( '' === $api_key ) {
			return new WP_Error( 'gtlss_missing_key', __( 'Missing API Key.', 'gtlss' ) );
		}

		$plain_text = trim( $plain_text );
		if ( '' === $plain_text ) {
			return new WP_Error( 'gtlss_empty_content', __( 'Empty content.', 'gtlss' ) );
		}

		$endpoint = (string) apply_filters( 'gtlss_provider_endpoint', self::DEFAULT_ENDPOINT );
		$model    = (string) apply_filters( 'gtlss_provider_model', self::DEFAULT_MODEL );

		$headers = [
			'Authorization' => 'Bearer ' . $api_key,
			'Content-Type'  => 'application/json; charset=utf-8',
		];

		/**
		 * Allow providers to override headers.
		 *
		 * @param array  $headers Headers.
		 * @param string $api_key API key.
		 */
		$headers = (array) apply_filters( 'gtlss_provider_headers', $headers, $api_key );

		$body = [
			'model'       => $model,
			'messages'    => Prompt::build_messages( $plain_text ),
			'temperature' => 0.2,
		];

		/**
		 * Allow providers to alter request body.
		 *
		 * @param array  $body Request body.
		 * @param string $model Model.
		 */
		$body = (array) apply_filters( 'gtlss_provider_body', $body, $model );

		$args = [
			'timeout' => 30,
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
		];

		$response = wp_remote_post( $endpoint, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gtlss_http_error', $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );

		if ( 200 !== $status ) {
			// Don't leak sensitive details. Keep message short.
			if ( 401 === $status || 403 === $status ) {
				return new WP_Error( 'gtlss_auth', __( 'Authentication failed (invalid API Key or insufficient permissions).', 'gtlss' ) );
			}
			if ( 429 === $status ) {
				return new WP_Error( 'gtlss_rate_limited', __( 'Provider rate limit (429). Please try again later.', 'gtlss' ) );
			}
			return new WP_Error(
				'gtlss_bad_status',
				sprintf(
					/* translators: %d HTTP status */
					__( 'Unexpected provider response (HTTP %d).', 'gtlss' ),
					$status
				)
			);
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'gtlss_bad_json', __( 'Provider response is not valid JSON.', 'gtlss' ) );
		}

		// Extract assistant content for Chat Completions style responses.
		$content = $this->extract_assistant_content( $data );
		if ( '' === $content ) {
			return new WP_Error( 'gtlss_empty_ai', __( 'AI response empty or unreadable.', 'gtlss' ) );
		}

		$bullets = $this->parse_bullets_json_array( $content );

		if ( is_wp_error( $bullets ) ) {
			return $bullets;
		}

		return $bullets;
	}

	/**
	 * Extract assistant content from a typical chat completions response.
	 *
	 * @param array $data Response decoded.
	 * @return string
	 */
	private function extract_assistant_content( array $data ): string {
		// OpenAI-like: choices[0].message.content
		if ( isset( $data['choices'][0]['message']['content'] ) && is_string( $data['choices'][0]['message']['content'] ) ) {
			return trim( $data['choices'][0]['message']['content'] );
		}

		// Some providers: choices[0].text
		if ( isset( $data['choices'][0]['text'] ) && is_string( $data['choices'][0]['text'] ) ) {
			return trim( $data['choices'][0]['text'] );
		}

		return '';
	}

	/**
	 * Parse JSON array of strings from assistant content and normalize bullets.
	 *
	 * @param string $content Assistant content expected to be JSON array.
	 * @return array<int, string>|WP_Error
	 */
	private function parse_bullets_json_array( string $content ) {
		$content = trim( $content );

		// Defensive: sometimes providers wrap JSON in code fences.
		$content = preg_replace( '/^```(?:json)?\s*/i', '', $content );
		$content = preg_replace( '/\s*```$/', '', $content );
		$content = trim( (string) $content );

		$parsed = json_decode( $content, true );

		if ( ! is_array( $parsed ) ) {
			return new WP_Error( 'gtlss_invalid_format', __( 'Invalid response format: expected JSON array.', 'gtlss' ) );
		}

		$bullets = [];

		foreach ( $parsed as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}

			$line = trim( $item );

			// Normalize leading bullet/numbering markers.
			$line = preg_replace( '/^\s*[-•*]\s*/u', '', $line );
			$line = preg_replace( '/^\s*\d+\.\s*/u', '', $line );
			$line = trim( (string) $line );

			if ( '' === $line ) {
				continue;
			}

			// Soft truncate (140 chars) as per contract.
			if ( mb_strlen( $line ) > 140 ) {
				$line = mb_substr( $line, 0, 140 );
				$line = rtrim( $line ) . '…';
			}

			$bullets[] = $line;

			if ( count( $bullets ) >= 5 ) {
				break;
			}
		}

		if ( empty( $bullets ) ) {
			return new WP_Error( 'gtlss_no_bullets', __( 'Invalid AI response: no valid bullets.', 'gtlss' ) );
		}

		return $bullets;
	}
}
