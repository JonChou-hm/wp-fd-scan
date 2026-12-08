<?php
/**
 * Google Gemini API client: model catalog, a check of which models the API key can use,
 * automatic fallback to an available model, and text generation.
 * Based on the Gemini client of WebGears AI Product Describer.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WGBP_Gemini_Client {

	const API_BASE     = 'https://generativelanguage.googleapis.com/v1beta/';
	const CACHE_PREFIX = 'wgbp_gemini_models_';

	/** @var string */
	private $api_key;

	/** @var string */
	private $model;

	/**
	 * @param array|null $options Plugin settings (read from the database when null).
	 */
	public function __construct( $options = null ) {
		if ( ! is_array( $options ) ) {
			$options = get_option( 'wgbp_settings', array() );
			$options = is_array( $options ) ? $options : array();
		}
		$this->api_key = trim( (string) ( $options['gemini_api_key'] ?? '' ) );
		$this->model   = self::normalize_model( $options['gemini_model'] ?? '' );
	}

	// ------------------------------------------------------------------ Model catalog

	public static function get_default_model() {
		return 'gemini-3.5-flash-lite';
	}

	/**
	 * Models offered in Settings, in order of preference. The first one available to
	 * the API key is used when the chosen model is not.
	 *
	 * @return array group => array( 'label' => string, 'models' => array( id => array( label, desc ) ) )
	 */
	public static function get_model_catalog() {
		return array(
			'fast'     => array(
				'label'  => __( 'Fast models', 'webgears-ai-blog-publisher' ),
				'models' => array(
					'gemini-3.5-flash-lite' => array(
						'label' => __( 'recommended, fast and economical', 'webgears-ai-blog-publisher' ),
						'desc'  => __( 'A good start for everyday posts: quick and low-cost. Lite models usually get the highest free-tier limits.', 'webgears-ai-blog-publisher' ),
					),
					'gemini-3.6-flash'      => array(
						'label' => __( 'better writing', 'webgears-ai-blog-publisher' ),
						'desc'  => __( 'Better writing for longer, detailed posts. A little slower, and the free-tier limits are usually lower than for Lite.', 'webgears-ai-blog-publisher' ),
					),
					'gemini-2.5-flash'      => array(
						'label' => __( 'older model', 'webgears-ai-blog-publisher' ),
						'desc'  => __( 'Older model, kept for keys that cannot use Gemini 3 yet.', 'webgears-ai-blog-publisher' ),
					),
					'gemini-2.5-flash-lite' => array(
						'label' => __( 'older, economical', 'webgears-ai-blog-publisher' ),
						'desc'  => __( 'Older low-cost model, kept for keys that cannot use Gemini 3 yet.', 'webgears-ai-blog-publisher' ),
					),
				),
			),
			'advanced' => array(
				'label'  => __( 'Advanced (preview)', 'webgears-ai-blog-publisher' ),
				'models' => array(
					'gemini-3.1-pro-preview' => array(
						'label' => __( 'highest quality, preview', 'webgears-ai-blog-publisher' ),
						'desc'  => __( 'The best writing, but slower. Preview models often need billing turned on, have strict limits, and can change or be removed.', 'webgears-ai-blog-publisher' ),
					),
				),
			),
		);
	}

	/**
	 * @return string[] Catalog model IDs in order of preference.
	 */
	public static function get_allowed_models() {
		$ids = array();
		foreach ( self::get_model_catalog() as $group ) {
			$ids = array_merge( $ids, array_keys( $group['models'] ) );
		}
		return $ids;
	}

	/**
	 * Catalog entry of a model, or null when the model is not in the catalog.
	 *
	 * @param string $model Model ID.
	 * @return array|null
	 */
	public static function model_info( $model ) {
		foreach ( self::get_model_catalog() as $group ) {
			if ( isset( $group['models'][ $model ] ) ) {
				return $group['models'][ $model ];
			}
		}
		return null;
	}

	/**
	 * A safe Gemini model ID. Catalog models and other "gemini-…" IDs reported by the API
	 * (offered when no catalog model is available) are kept; anything else becomes the default.
	 *
	 * @param mixed $model Raw value.
	 * @return string
	 */
	public static function normalize_model( $model ) {
		$model = strtolower( sanitize_text_field( (string) $model ) );
		if ( preg_match( '/^gemini-[a-z0-9.\-]{1,60}$/', $model ) ) {
			return $model;
		}
		return self::get_default_model();
	}

	// ------------------------------------------------------------------ Available models

	public function has_key() {
		return '' !== $this->api_key;
	}

	public function get_model() {
		return $this->model;
	}

	private static function cache_key( $api_key ) {
		return self::CACHE_PREFIX . substr( hash( 'sha256', (string) $api_key ), 0, 24 );
	}

	/**
	 * Forget the saved model list of an API key, so the next check asks Google again.
	 *
	 * @param string $api_key API key.
	 */
	public static function clear_models_cache( $api_key ) {
		delete_transient( self::cache_key( trim( (string) $api_key ) ) );
	}

	/**
	 * Models this API key can use for text generation, as reported by Google.
	 * The answer is kept for 6 hours (a failed check for 5 minutes).
	 *
	 * @param bool $force Ask Google again even when a saved answer exists.
	 * @return string[]|WP_Error
	 */
	public function get_available_models( $force = false ) {
		if ( ! $this->has_key() ) {
			return new WP_Error( 'no_api_key', __( 'The Google Gemini API key is not set. Add it in Settings → AI & Writing.', 'webgears-ai-blog-publisher' ) );
		}

		$cache_key = self::cache_key( $this->api_key );
		if ( ! $force ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				if ( isset( $cached['error'] ) ) {
					return new WP_Error( 'gemini_models_error', (string) $cached['error'] );
				}
				return $cached;
			}
		}

		$response = wp_remote_get(
			self::API_BASE . 'models?pageSize=1000',
			array(
				'timeout' => 15,
				'headers' => $this->headers(),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response; // Network problem: not saved, the next page load tries again.
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) || isset( $body['error'] ) ) {
			$error = self::api_error( $code, $body );
			set_transient( $cache_key, array( 'error' => $error->get_error_message() ), 5 * MINUTE_IN_SECONDS );
			return $error;
		}

		$available = array();
		foreach ( (array) ( $body['models'] ?? array() ) as $model ) {
			$methods = (array) ( $model['supportedGenerationMethods'] ?? array() );
			$name    = (string) ( $model['name'] ?? '' );
			if ( in_array( 'generateContent', $methods, true ) && 0 === strpos( $name, 'models/' ) ) {
				$available[] = substr( $name, 7 );
			}
		}

		$available = array_values( array_unique( $available ) );
		set_transient( $cache_key, $available, 6 * HOUR_IN_SECONDS );
		return $available;
	}

	/**
	 * The model to use: the chosen one when the key can use it, otherwise the first
	 * catalog model the key can use, otherwise the newest available "flash" model.
	 * When the list cannot be checked, the chosen model is tried as it is.
	 *
	 * @param string|null $preferred Model to try first (default: the one in Settings).
	 * @return string|WP_Error
	 */
	public function resolve_model( $preferred = null ) {
		$preferred = self::normalize_model( null === $preferred ? $this->model : $preferred );
		$available = $this->get_available_models();
		if ( is_wp_error( $available ) ) {
			return $preferred;
		}

		if ( in_array( $preferred, $available, true ) ) {
			return $preferred;
		}
		foreach ( self::get_allowed_models() as $model ) {
			if ( in_array( $model, $available, true ) ) {
				return $model;
			}
		}
		$other = self::newest_flash_model( $available );
		if ( '' !== $other ) {
			return $other;
		}

		return new WP_Error(
			'no_supported_gemini_model',
			__( 'Your Gemini API key cannot use any of the models this plugin supports. Check the key in Google AI Studio or create a new one.', 'webgears-ai-blog-publisher' )
		);
	}

	/**
	 * Newest stable "gemini-X.Y-flash" or "-flash-lite" model in a list, or ''.
	 * Keeps the plugin working when Google retires the models of the catalog.
	 *
	 * @param string[] $available Model IDs.
	 * @return string
	 */
	public static function newest_flash_model( $available ) {
		$found = array();
		foreach ( (array) $available as $id ) {
			if ( preg_match( '/^gemini-(\d+(?:\.\d+)?)-flash(?:-lite)?$/', (string) $id, $m ) ) {
				$found[ $id ] = (float) $m[1];
			}
		}
		if ( empty( $found ) ) {
			return '';
		}
		arsort( $found );
		return (string) key( $found );
	}

	// ------------------------------------------------------------------ Generation

	/**
	 * Send one prompt to Gemini.
	 *
	 * @param string $system_prompt Instructions (may be empty).
	 * @param string $user_prompt   The request.
	 * @param array  $args {
	 *     @type int        $max_tokens  Output budget. Gemini 2.5+ models think first, and that counts too.
	 *     @type float|null $temperature Used for Gemini 2.x only; Gemini 3+ works best with its default.
	 *     @type bool       $json        Ask for a JSON answer.
	 *     @type array|null $json_schema Shape of the JSON answer (Gemini schema format).
	 *     @type int        $timeout     Seconds.
	 *     @type int        $retries     Extra attempts when Google is busy (HTTP 500/503).
	 * }
	 * @return array|WP_Error array( content, truncated, finish_reason, usage, model )
	 */
	public function generate( $system_prompt, $user_prompt, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'max_tokens'  => 8192,
				'temperature' => 0.7,
				'json'        => false,
				'json_schema' => null,
				'timeout'     => 180,
				'retries'     => 2,
			)
		);

		if ( ! $this->has_key() ) {
			return new WP_Error( 'no_api_key', __( 'The Google Gemini API key is not set. Add it in Settings → AI & Writing.', 'webgears-ai-blog-publisher' ) );
		}

		$model = $this->resolve_model();
		if ( is_wp_error( $model ) ) {
			return $model;
		}

		$config = array( 'maxOutputTokens' => max( 1, (int) $args['max_tokens'] ) );
		if ( null !== $args['temperature'] && ! self::uses_default_temperature( $model ) ) {
			$config['temperature'] = round( (float) $args['temperature'], 2 );
		}
		if ( is_array( $args['json_schema'] ) ) {
			$config['responseMimeType'] = 'application/json';
			$config['responseSchema']   = $args['json_schema'];
		} elseif ( $args['json'] ) {
			$config['responseMimeType'] = 'application/json';
		}

		$body = array(
			'contents'         => array(
				array(
					'role'  => 'user',
					'parts' => array( array( 'text' => (string) $user_prompt ) ),
				),
			),
			'generationConfig' => $config,
		);
		if ( '' !== trim( (string) $system_prompt ) ) {
			$body['system_instruction'] = array( 'parts' => array( array( 'text' => (string) $system_prompt ) ) );
		}

		$url     = self::API_BASE . 'models/' . rawurlencode( $model ) . ':generateContent';
		$request = array(
			'timeout' => max( 10, (int) $args['timeout'] ),
			'headers' => $this->headers(),
			'body'    => wp_json_encode( $body ),
		);

		$attempt = 0;
		do {
			if ( $attempt > 0 ) {
				sleep( 3 * $attempt );
			}
			$response = wp_remote_post( $url, $request );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			++$attempt;
		} while ( in_array( $code, array( 500, 503 ), true ) && $attempt <= (int) $args['retries'] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) || isset( $data['error'] ) ) {
			if ( 404 === $code ) {
				self::clear_models_cache( $this->api_key ); // The model list is out of date.
			}
			return self::api_error( $code, $data );
		}

		$candidate = $data['candidates'][0] ?? array();
		$parts     = array();
		foreach ( (array) ( $candidate['content']['parts'] ?? array() ) as $part ) {
			if ( is_array( $part ) && empty( $part['thought'] ) && isset( $part['text'] ) && is_string( $part['text'] ) ) {
				$parts[] = $part['text'];
			}
		}
		$text   = trim( implode( '', $parts ) );
		$finish = (string) ( $candidate['finishReason'] ?? '' );

		if ( '' === $text ) {
			$reason = (string) ( $data['promptFeedback']['blockReason'] ?? $finish );
			if ( 'MAX_TOKENS' === $reason ) {
				return new WP_Error( 'response_truncated', __( 'Gemini used the whole token budget before writing the answer. Raise "Maximum tokens" in Settings → AI & Writing → Advanced and try again.', 'webgears-ai-blog-publisher' ) );
			}
			return new WP_Error(
				'empty_response',
				'' !== $reason
					/* translators: %s: reason reported by Google, e.g. SAFETY */
					? sprintf( __( 'Gemini returned no text (reason: %s). Try again or choose another model.', 'webgears-ai-blog-publisher' ), $reason )
					: __( 'Gemini returned no text. Try again or choose another model.', 'webgears-ai-blog-publisher' )
			);
		}

		$usage = array();
		if ( isset( $data['usageMetadata'] ) && is_array( $data['usageMetadata'] ) ) {
			$usage = array(
				'prompt_tokens'     => (int) ( $data['usageMetadata']['promptTokenCount'] ?? 0 ),
				'completion_tokens' => (int) ( $data['usageMetadata']['candidatesTokenCount'] ?? 0 ),
				'total_tokens'      => (int) ( $data['usageMetadata']['totalTokenCount'] ?? 0 ),
			);
		}

		return array(
			'content'       => $text,
			'truncated'     => 'MAX_TOKENS' === $finish,
			'finish_reason' => $finish,
			'usage'         => $usage,
			'model'         => $model,
		);
	}

	/**
	 * Gemini 3 and newer are tuned for their default temperature, and Google advises
	 * not to change it, so the "Creativity" setting is sent to Gemini 2.x only.
	 *
	 * @param string $model Model ID.
	 * @return bool
	 */
	public static function uses_default_temperature( $model ) {
		return (bool) preg_match( '/^gemini-(\d+)/', (string) $model, $m ) && (int) $m[1] >= 3;
	}

	/**
	 * The key goes in a header, so it never appears in URLs or server logs.
	 *
	 * @return array
	 */
	private function headers() {
		return array(
			'Content-Type'   => 'application/json',
			'x-goog-api-key' => $this->api_key,
		);
	}

	/**
	 * A clear error for the most common Gemini API answers, with Google's own message kept.
	 *
	 * @param int        $code HTTP status.
	 * @param array|null $data Decoded answer.
	 * @return WP_Error
	 */
	private static function api_error( $code, $data ) {
		$status  = is_array( $data ) ? (string) ( $data['error']['status'] ?? '' ) : '';
		$message = is_array( $data ) ? (string) ( $data['error']['message'] ?? '' ) : '';
		if ( '' === $message ) {
			$message = __( 'Unknown error', 'webgears-ai-blog-publisher' );
		}

		if ( 429 === $code || 'RESOURCE_EXHAUSTED' === $status ) {
			$hint = __( 'Google Gemini limit reached. The free tier allows a set number of requests per minute and per day. Wait a minute and try again; if the daily limit is used up, it resets at midnight Pacific time (US).', 'webgears-ai-blog-publisher' );
		} elseif ( 'FAILED_PRECONDITION' === $status ) {
			$hint = __( 'The Gemini free tier is not available for this project or region. Turn on billing for the project in Google AI Studio, or use OpenAI.', 'webgears-ai-blog-publisher' );
		} elseif ( 401 === $code || ( 400 === $code && false !== stripos( $message, 'API key' ) ) ) {
			$hint = __( 'Google did not accept the Gemini API key. Check the key in Settings → AI & Writing.', 'webgears-ai-blog-publisher' );
		} elseif ( 403 === $code || 'PERMISSION_DENIED' === $status ) {
			$hint = __( 'This key has no access to the Gemini API. Check the key and its project in Google AI Studio.', 'webgears-ai-blog-publisher' );
		} elseif ( 404 === $code ) {
			$hint = __( 'This Gemini model is not available to your key. Choose another model in Settings → AI & Writing.', 'webgears-ai-blog-publisher' );
		} elseif ( $code >= 500 ) {
			$hint = __( 'Google Gemini is busy right now. Try again in a few minutes.', 'webgears-ai-blog-publisher' );
		} else {
			$hint = '';
		}

		/* translators: 1: HTTP status code, 2: error message from Google */
		$detail = sprintf( __( 'Gemini API error %1$d: %2$s', 'webgears-ai-blog-publisher' ), (int) $code, $message );

		return new WP_Error( 'gemini_error_' . (int) $code, '' !== $hint ? $hint . ' (' . $detail . ')' : $detail );
	}
}
