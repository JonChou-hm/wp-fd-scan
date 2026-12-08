<?php
/**
 * OpenRouter chat client with free-model fallback chain.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Ai_Client {

	/** Built-in free models tried after the Settings preferred model (deduped). */
	public const DEFAULT_FREE_MODELS = array(
		'inclusionai/ling-3.0-flash:free',
		'cohere/north-mini-code:free',
		'poolside/laguna-xs-2.1:free',
		'nvidia/nemotron-nano-9b-v2:free',
	);

	/**
	 * Free slugs OpenRouter retired. Never requested; paid slugs without :free stay allowed.
	 */
	public const RETIRED_FREE_MODELS = array(
		'openai/gpt-oss-20b:free',
	);

	/** Per-attempt timeouts (seconds). Preferred + up to four free fallbacks. */
	private const ATTEMPT_TIMEOUTS = array( 45, 45, 45, 45, 60 );

	public static function is_retired_free_model( string $model ): bool {
		$model = strtolower( trim( $model ) );
		if ( '' === $model ) {
			return false;
		}

		foreach ( self::RETIRED_FREE_MODELS as $retired ) {
			if ( $model === strtolower( (string) $retired ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array<int, string>
	 */
	public static function model_candidates( string $preferred = '' ): array {
		if ( '' === trim( $preferred ) ) {
			$preferred = Settings::get_preferred_ai_model();
		}

		$preferred = trim( $preferred );
		$list      = array();
		if ( '' !== $preferred && ! self::is_retired_free_model( $preferred ) ) {
			$list[] = $preferred;
		}
		foreach ( self::DEFAULT_FREE_MODELS as $model ) {
			$list[] = $model;
		}

		$out = array();
		foreach ( $list as $model ) {
			$model = trim( (string) $model );
			if ( '' === $model || self::is_retired_free_model( $model ) || in_array( $model, $out, true ) ) {
				continue;
			}
			$out[] = $model;
		}

		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $messages
	 * @param callable|null                   $accept
	 * @return array<string, mixed>
	 */
	public static function chat( array $messages, float $temperature = 0.2, $accept = null ): array {
		$settings  = Settings::get();
		$key       = Settings::get_ai_api_key();
		$url       = Http_Guard::sanitize_ai_base_url( (string) ( $settings['ai_api_base_url'] ?? '' ) );
		$models    = self::model_candidates( Settings::get_preferred_ai_model() );
		$use_proxy = Settings::should_use_ai_proxy();

		if ( ( ! $use_proxy && ( '' === $key || '' === $url ) ) || empty( $models ) ) {
			return array(
				'ok'      => false,
				'reason'  => 'missing_config',
				'message' => __( 'AI is not configured.', 'boorsuc-seo' ),
			);
		}

		$max_attempts = min( count( $models ), count( self::ATTEMPT_TIMEOUTS ) );
		$tried        = array();
		$last         = array(
			'ok'      => false,
			'reason'  => 'exhausted',
			'message' => __( 'All AI models failed.', 'boorsuc-seo' ),
		);

		for ( $i = 0; $i < $max_attempts; $i++ ) {
			$model   = $models[ $i ];
			$timeout = self::ATTEMPT_TIMEOUTS[ $i ];
			$tried[] = $model;

			$attempt = $use_proxy
				? self::request_via_proxy( $model, $messages, $temperature, $timeout )
				: self::request_once( $url, $key, $model, $messages, $temperature, $timeout );
			$last    = $attempt;

			if ( ! empty( $attempt['ok'] ) ) {
				$content = (string) ( $attempt['content'] ?? '' );
				if ( is_callable( $accept ) && ! (bool) call_user_func( $accept, $content ) ) {
					$last = array(
						'ok'        => false,
						'reason'    => 'unacceptable',
						'message'   => __( 'AI returned an empty suggestion.', 'boorsuc-seo' ),
						'timed_out' => false,
						'model'     => $model,
					);
					continue;
				}
				$attempt['tried'] = $tried;
				return $attempt;
			}

			if ( ! self::should_try_next( $attempt ) ) {
				$attempt['tried'] = $tried;
				return $attempt;
			}
		}

		$last['tried'] = $tried;
		if ( count( $tried ) > 1 ) {
			$last['message'] = self::format_chain_failure( $tried, (string) ( $last['message'] ?? '' ), ! empty( $last['timed_out'] ) );
		}

		return $last;
	}

	/**
	 * @param array<int, array<string, mixed>> $messages
	 * @return array<string, mixed>
	 */
	private static function request_via_proxy( string $model, array $messages, float $temperature, int $timeout ): array {
		$proxy = Ai_Proxy::chat( $model, $messages, $temperature, $timeout );
		if ( empty( $proxy['ok'] ) ) {
			return array(
				'ok'        => false,
				'reason'    => ! empty( $proxy['timed_out'] ) ? 'timeout' : 'http_error',
				'message'   => (string) ( $proxy['message'] ?? '' ),
				'timed_out' => ! empty( $proxy['timed_out'] ),
				'model'     => $model,
				'http_code' => (int) ( $proxy['http_code'] ?? 0 ),
			);
		}

		$data    = is_array( $proxy['response'] ?? null ) ? $proxy['response'] : array();
		$content = (string) ( $data['choices'][0]['message']['content'] ?? '' );
		if ( '' === trim( $content ) ) {
			$content = (string) ( $data['choices'][0]['text'] ?? '' );
		}

		return array(
			'ok'      => true,
			'content' => $content,
			'model'   => $model,
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $messages
	 * @return array<string, mixed>
	 */
	private static function request_once(
		string $url,
		string $key,
		string $model,
		array $messages,
		float $temperature,
		int $timeout
	): array {
		$body = array(
			'model'       => $model,
			'messages'    => $messages,
			'temperature' => $temperature,
		);

		$encoded = wp_json_encode( $body );
		if ( false === $encoded ) {
			return array(
				'ok'      => false,
				'reason'  => 'encode_error',
				'message' => __( 'Could not build AI request (invalid characters in page content).', 'boorsuc-seo' ),
				'model'   => $model,
			);
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Content-Type'  => 'application/json',
		);
		$site_url = home_url( '/' );
		if ( is_string( $site_url ) && '' !== $site_url ) {
			$headers['HTTP-Referer'] = $site_url;
			$headers['X-Title']      = 'Boorsuc SEO';
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => $headers,
				'body'    => $encoded,
			)
		);

		if ( is_wp_error( $response ) ) {
			$msg   = $response->get_error_message();
			$timed = false !== stripos( $msg, 'timed out' ) || false !== stripos( $msg, 'cURL error 28' );
			return array(
				'ok'        => false,
				'reason'    => $timed ? 'timeout' : 'http_error',
				'message'   => $msg,
				'timed_out' => $timed,
				'model'     => $model,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$detail = is_array( $data ) && isset( $data['error']['message'] )
				? (string) $data['error']['message']
				: sprintf( 'HTTP %d', $code );

			return array(
				'ok'        => false,
				'reason'    => 'api_error',
				'message'   => $detail,
				'timed_out' => false,
				'http_code' => $code,
				'model'     => $model,
			);
		}

		$content = (string) ( $data['choices'][0]['message']['content'] ?? '' );
		if ( '' === trim( $content ) ) {
			$content = (string) ( $data['choices'][0]['text'] ?? '' );
		}
		if ( '' === trim( $content ) ) {
			return array(
				'ok'        => false,
				'reason'    => 'empty_content',
				'message'   => __( 'AI returned no suggestion text.', 'boorsuc-seo' ),
				'timed_out' => false,
				'model'     => $model,
			);
		}

		return array(
			'ok'      => true,
			'content' => $content,
			'model'   => (string) ( $data['model'] ?? $model ),
			'raw'     => $data,
		);
	}

	/**
	 * Model gone from the free tier, unknown slug, or no provider — try the next model.
	 */
	public static function is_model_unavailable_error( string $message, int $http_code = 0 ): bool {
		if ( 404 === $http_code ) {
			return true;
		}

		$needles = array(
			'unavailable for free',
			'use this slug instead',
			'no endpoints',
			'not a valid model',
			'no such model',
			'model not found',
			'is not a valid model',
		);

		foreach ( $needles as $needle ) {
			if ( false !== stripos( $message, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $attempt
	 */
	public static function should_try_next( array $attempt ): bool {
		if ( ! empty( $attempt['ok'] ) ) {
			return false;
		}

		$reason = (string) ( $attempt['reason'] ?? '' );
		$code   = (int) ( $attempt['http_code'] ?? 0 );
		$msg    = (string) ( $attempt['message'] ?? '' );

		if ( self::is_model_unavailable_error( $msg, $code ) ) {
			return true;
		}

		if ( 401 === $code || 403 === $code ) {
			return false;
		}
		if ( false !== stripos( $msg, 'API key' ) || false !== stripos( $msg, 'Unauthorized' ) || false !== stripos( $msg, 'invalid_api_key' ) ) {
			return false;
		}

		if ( in_array( $reason, array( 'timeout', 'empty_content', 'unacceptable', 'api_error' ), true ) ) {
			return true;
		}

		if ( in_array( $code, array( 404, 408, 429, 402, 502, 503, 504 ), true ) ) {
			return true;
		}

		if ( false !== stripos( $msg, 'rate' ) || false !== stripos( $msg, 'overloaded' ) || false !== stripos( $msg, 'capacity' ) ) {
			return true;
		}

		return 'http_error' === $reason;
	}

	/**
	 * @param array<int, string> $tried
	 */
	public static function format_chain_failure( array $tried, string $last_detail, bool $timed_out ): string {
		$short = array_map(
			static function ( string $m ): string {
				$parts = explode( '/', $m );
				$tail  = end( $parts );
				return is_string( $tail ) ? preg_replace( '/:free$/', '', $tail ) : $m;
			},
			$tried
		);
		$chain = implode( ' → ', $short );

		if ( $timed_out ) {
			return sprintf(
				/* translators: 1: model chain, 2: last error detail */
				__( 'AI: all tried models timed out or failed (%1$s). Last error: %2$s.', 'boorsuc-seo' ),
				$chain,
				trim( $last_detail )
			);
		}

		return sprintf(
			/* translators: 1: model chain, 2: last error detail */
			__( 'AI: tried %1$s. Last error: %2$s.', 'boorsuc-seo' ),
			$chain,
			trim( $last_detail )
		);
	}
}
