<?php
/**
 * OpenAI API connectivity helper.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI API client for connection tests and AI Improvement Plan generation.
 */
final class Content_Visibility_OpenAI_Client {

	private const MODELS_ENDPOINT    = 'https://api.openai.com/v1/models';
	private const RESPONSES_ENDPOINT = 'https://api.openai.com/v1/responses';
	private const REQUEST_TIMEOUT    = 45;
	private const MAX_OUTPUT_TOKENS  = 2200;
	private const TEMPERATURE        = 0.25;

	/**
	 * Returns the configured OpenAI model slug.
	 */
	public static function get_model(): string {
		$default = defined( 'CONTENT_VISIBILITY_OPENAI_MODEL' )
			? (string) CONTENT_VISIBILITY_OPENAI_MODEL
			: 'gpt-5.4-mini';

		/**
		 * Filter the OpenAI model used for AI Improvement Plan generation.
		 *
		 * @param string $model OpenAI model slug.
		 */
		return (string) apply_filters( 'content_visibility_openai_model', $default );
	}

	/**
	 * Verifies that the supplied API key can reach OpenAI.
	 *
	 * @param string $api_key OpenAI API key.
	 * @return array{success: bool, message: string, code: string, description?: string}
	 */
	public static function test_connection( string $api_key ): array {
		$api_key = trim( $api_key );

		if ( '' === $api_key ) {
			return array(
				'success' => false,
				'message' => __( 'Enter an OpenAI API key before testing.', 'content-publicity' ),
				'code'    => 'missing_key',
			);
		}

		$response = wp_remote_get(
			self::MODELS_ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: WordPress HTTP error message */
					__( 'Could not reach OpenAI: %s', 'content-publicity' ),
					$response->get_error_message()
				),
				'code'    => 'network_error',
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$data        = json_decode( $body, true );
		$error       = is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array();

		if ( 200 === $status_code ) {
			return array(
				'success'     => true,
				'message'     => __( '🟢 OpenAI connection successful', 'content-publicity' ),
				'description' => __( 'Your API key is valid. You can generate an AI Improvement Plan from completed scan findings on the dashboard.', 'content-publicity' ),
				'code'        => 'ok',
			);
		}

		return array(
			'success' => false,
			'message' => self::format_api_error( $status_code, $error ),
			'code'    => self::resolve_error_code( $status_code, $error ),
		);
	}

	/**
	 * @param array<string, mixed> $error OpenAI error payload.
	 */
	private static function format_api_error( int $status_code, array $error ): string {
		$code    = isset( $error['code'] ) ? sanitize_text_field( (string) $error['code'] ) : '';
		$message = isset( $error['message'] ) ? sanitize_text_field( (string) $error['message'] ) : '';

		if ( 401 === $status_code || 'invalid_api_key' === $code ) {
			return __( 'Invalid API key. Check your OpenAI key and try again.', 'content-publicity' );
		}

		if ( 'insufficient_quota' === $code || ( str_contains( strtolower( $message ), 'insufficient' ) && str_contains( strtolower( $message ), 'quota' ) ) ) {
			return __( 'Insufficient OpenAI credits or quota. Check billing in your OpenAI account.', 'content-publicity' );
		}

		if ( 429 === $status_code ) {
			return __( 'OpenAI rate limit reached. Wait a moment and try again, or check your usage limits.', 'content-publicity' );
		}

		if ( 403 === $status_code ) {
			return __( 'OpenAI rejected this request. The key may lack permission for API access.', 'content-publicity' );
		}

		if ( '' !== $message ) {
			return sprintf(
				/* translators: %s: OpenAI error message */
				__( 'OpenAI returned an error: %s', 'content-publicity' ),
				$message
			);
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'OpenAI returned an unexpected response (HTTP %d).', 'content-publicity' ),
			$status_code
		);
	}

	/**
	 * @param array<string, mixed> $error OpenAI error payload.
	 */
	private static function resolve_error_code( int $status_code, array $error ): string {
		$code = isset( $error['code'] ) ? sanitize_key( (string) $error['code'] ) : '';

		if ( 'insufficient_quota' === $code ) {
			return 'insufficient_quota';
		}

		if ( 'invalid_api_key' === $code || 401 === $status_code ) {
			return 'invalid_api_key';
		}

		if ( 429 === $status_code ) {
			return 'rate_limited';
		}

		return 'api_error';
	}

	/**
	 * Generates an AI Improvement Plan from a compact scan report payload.
	 *
	 * @param string $api_key      OpenAI API key.
	 * @param string $instructions System instructions.
	 * @param string $input        Compact scan report JSON.
	 * @return array{success: bool, message: string, code: string, text?: string}
	 */
	public static function generate_improvement_plan( string $api_key, string $instructions, string $input ): array {
		$api_key = trim( $api_key );

		if ( '' === $api_key ) {
			return array(
				'success' => false,
				'message' => __( 'Enter an OpenAI API key before generating an AI Improvement Plan.', 'content-publicity' ),
				'code'    => 'missing_key',
			);
		}

		$body = wp_json_encode(
			array(
				'model'             => self::get_model(),
				'instructions'      => $instructions,
				'input'             => $input,
				'store'             => false,
				'max_output_tokens' => self::MAX_OUTPUT_TOKENS,
				'temperature'       => self::TEMPERATURE,
			)
		);

		if ( false === $body ) {
			return array(
				'success' => false,
				'message' => __( 'Could not prepare the OpenAI request.', 'content-publicity' ),
				'code'    => 'request_error',
			);
		}

		$response = wp_remote_post(
			self::RESPONSES_ENDPOINT,
			array(
				'timeout' => self::REQUEST_TIMEOUT,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => __( 'Could not reach OpenAI. Check your connection and try again.', 'content-publicity' ),
				'code'    => 'network_error',
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = wp_remote_retrieve_body( $response );
		$data        = json_decode( $raw_body, true );
		$error       = is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array();

		if ( $status_code < 200 || $status_code >= 300 ) {
			return array(
				'success' => false,
				'message' => self::format_api_error( $status_code, $error ),
				'code'    => self::resolve_error_code( $status_code, $error ),
			);
		}

		$text = self::extract_response_text( is_array( $data ) ? $data : array() );

		if ( '' === trim( $text ) ) {
			return array(
				'success' => false,
				'message' => __( 'OpenAI returned an empty response. Please try again.', 'content-publicity' ),
				'code'    => 'empty_response',
			);
		}

		return array(
			'success' => true,
			'message' => __( 'AI Improvement Plan generated successfully.', 'content-publicity' ),
			'code'    => 'ok',
			'text'    => $text,
		);
	}

	/**
	 * @param array<string, mixed> $data OpenAI response payload.
	 */
	private static function extract_response_text( array $data ): string {
		if ( ! empty( $data['output_text'] ) && is_string( $data['output_text'] ) ) {
			return trim( $data['output_text'] );
		}

		if ( empty( $data['output'] ) || ! is_array( $data['output'] ) ) {
			return '';
		}

		$parts = array();

		foreach ( $data['output'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( ! empty( $item['content'] ) && is_array( $item['content'] ) ) {
				foreach ( $item['content'] as $content ) {
					if ( ! is_array( $content ) ) {
						continue;
					}

					if ( ! empty( $content['text'] ) && is_string( $content['text'] ) ) {
						$parts[] = $content['text'];
					}
				}
				continue;
			}

			if ( ! empty( $item['text'] ) && is_string( $item['text'] ) ) {
				$parts[] = $item['text'];
			}
		}

		return trim( implode( "\n", $parts ) );
	}

	/**
	 * Optionally polishes a locally generated AI-readable summary.
	 *
	 * @param string               $api_key OpenAI API key.
	 * @param array<string, mixed> $payload Compact summary payload.
	 * @return array{success: bool, message: string, code: string, text?: string}
	 */
	public static function enhance_ai_readable_summary( string $api_key, array $payload ): array {
		$input = wp_json_encode( $payload );
		if ( false === $input ) {
			return array(
				'success' => false,
				'message' => __( 'Could not prepare the OpenAI request.', 'content-publicity' ),
				'code'    => 'request_error',
			);
		}

		$instructions = 'You are improving a concise AI-readable Markdown summary for a public WordPress page. '
			. 'Use only the provided local summary and metadata. Do not invent facts. Do not include private data, prices, orders, customer data, emails, secrets, or full page dumps. '
			. 'Return Markdown only with the same general sections when possible. Keep it concise and advisory.';

		return self::generate_improvement_plan( $api_key, $instructions, (string) $input );
	}
}
