<?php
/**
 * The AI service chosen in Settings (OpenAI or Google Gemini) behind one call.
 * Used for posts and image search words; public so the Pro add-on can use the same
 * service, key and model.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WGBP_AI {

	/**
	 * @param array|null $options Plugin settings (read from the database when null).
	 * @return array
	 */
	private static function options( $options = null ) {
		if ( ! is_array( $options ) ) {
			$options = get_option( 'wgbp_settings', array() );
		}
		return is_array( $options ) ? $options : array();
	}

	/**
	 * The chosen service: 'openai' (default, also for sites set up before 1.2.0) or 'gemini'.
	 *
	 * @param array|null $options Plugin settings.
	 * @return string
	 */
	public static function provider( $options = null ) {
		$options = self::options( $options );
		return 'gemini' === ( $options['ai_provider'] ?? '' ) ? 'gemini' : 'openai';
	}

	/**
	 * @param string $provider openai | gemini.
	 * @return string
	 */
	public static function provider_name( $provider ) {
		return 'gemini' === $provider ? 'Google Gemini' : 'OpenAI';
	}

	/**
	 * Whether the chosen service has an API key.
	 *
	 * @param array|null $options Plugin settings.
	 * @return bool
	 */
	public static function has_key( $options = null ) {
		$options = self::options( $options );
		$field   = 'gemini' === self::provider( $options ) ? 'gemini_api_key' : 'openai_api_key';
		return '' !== trim( (string) ( $options[ $field ] ?? '' ) );
	}

	/**
	 * The model chosen for the current service.
	 *
	 * @param array|null $options Plugin settings.
	 * @return string
	 */
	public static function model( $options = null ) {
		$options = self::options( $options );
		if ( 'gemini' === self::provider( $options ) ) {
			return WGBP_Gemini_Client::normalize_model( $options['gemini_model'] ?? '' );
		}
		return (string) ( $options['model'] ?? 'gpt-4o-mini' );
	}

	/**
	 * Send one prompt to the chosen service and return its text.
	 *
	 * @param string     $system_prompt Instructions (may be empty).
	 * @param string     $user_prompt   The request.
	 * @param array      $args {
	 *     @type int        $max_tokens  Output budget (default 4000).
	 *     @type int        $min_tokens  Minimum budget for models that think before they write
	 *                                   (GPT-5, o-series, every Gemini model). 0 = none.
	 *     @type float      $temperature Creativity (default 0.7).
	 *     @type bool       $json_object Ask for a JSON object.
	 *     @type array|null $json_schema Shape of the JSON answer, used by Gemini.
	 *     @type int        $timeout     Seconds (0 = automatic).
	 *     @type int        $retries     Extra attempts when the service is busy.
	 *     @type bool       $fast        Short helper task: OpenAI thinking models are swapped for gpt-4.1-mini.
	 * }
	 * @param array|null $options Plugin settings.
	 * @return array|WP_Error array( content, truncated, finish_reason, usage, model, provider )
	 */
	public static function complete( $system_prompt, $user_prompt, $args = array(), $options = null ) {
		$options = self::options( $options );
		$args    = wp_parse_args(
			$args,
			array(
				'max_tokens'  => 4000,
				'min_tokens'  => 0,
				'temperature' => 0.7,
				'json_object' => false,
				'json_schema' => null,
				'timeout'     => 0,
				'retries'     => 2,
				'fast'        => false,
			)
		);

		if ( 'gemini' === self::provider( $options ) ) {
			$client = new WGBP_Gemini_Client( $options );
			$result = $client->generate(
				$system_prompt,
				$user_prompt,
				array(
					'max_tokens'  => max( (int) $args['max_tokens'], (int) $args['min_tokens'] ),
					'temperature' => $args['temperature'],
					'json'        => (bool) $args['json_object'],
					'json_schema' => $args['json_schema'],
					'timeout'     => $args['timeout'] ? (int) $args['timeout'] : 180,
					'retries'     => (int) $args['retries'],
				)
			);
			if ( ! is_wp_error( $result ) ) {
				$result['provider'] = 'gemini';
			}
			return $result;
		}

		return self::openai_complete( $system_prompt, $user_prompt, $args, $options );
	}

	/**
	 * OpenAI Chat Completions, with retries when OpenAI is busy (HTTP 429 / 5xx).
	 *
	 * @param string $system_prompt Instructions.
	 * @param string $user_prompt   The request.
	 * @param array  $args          See complete().
	 * @param array  $options       Plugin settings.
	 * @return array|WP_Error
	 */
	private static function openai_complete( $system_prompt, $user_prompt, $args, $options ) {
		$api_key = trim( (string) ( $options['openai_api_key'] ?? '' ) );
		if ( '' === $api_key ) {
			return new WP_Error( 'no_api_key', __( 'The OpenAI API key is not set. Add it in Settings → AI & Writing.', 'webgears-ai-blog-publisher' ) );
		}

		$model = (string) ( $options['model'] ?? 'gpt-4o-mini' );
		// A small budget is not enough for thinking models: they can spend it all before
		// writing anything. Short helper tasks use a fast regular model instead.
		if ( $args['fast'] && WGBP_Content_Generator::is_reasoning_model( $model ) ) {
			$model = 'gpt-4.1-mini';
		}
		$thinking = WGBP_Content_Generator::is_reasoning_model( $model );

		$messages = array();
		if ( '' !== trim( (string) $system_prompt ) ) {
			$messages[] = array(
				'role'    => 'system',
				'content' => (string) $system_prompt,
			);
		}
		$messages[] = array(
			'role'    => 'user',
			'content' => (string) $user_prompt,
		);

		$body = array_merge(
			array(
				'model'    => $model,
				'messages' => $messages,
			),
			WGBP_Content_Generator::get_token_params( $model, (int) $args['max_tokens'], (float) $args['temperature'], (int) $args['min_tokens'] )
		);
		if ( $args['json_object'] ) {
			$body['response_format'] = array( 'type' => 'json_object' );
		}

		$timeout  = $args['timeout'] ? (int) $args['timeout'] : ( $thinking ? 180 : 120 );
		$attempts = 1 + max( 0, (int) $args['retries'] );
		$delay    = 2;
		$error    = null;

		for ( $attempt = 1; $attempt <= $attempts; $attempt++ ) {
			if ( $attempt > 1 ) {
				sleep( $delay );
				$delay *= 2;
			}

			$response = wp_remote_post(
				'https://api.openai.com/v1/chat/completions',
				array(
					'timeout' => $timeout,
					'headers' => array(
						'Authorization' => 'Bearer ' . $api_key,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode( $body ),
				)
			);

			if ( is_wp_error( $response ) ) {
				$error = $response;
				continue;
			}

			$code    = (int) wp_remote_retrieve_response_code( $response );
			$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( 200 !== $code ) {
				$error = new WP_Error(
					'openai_error_' . $code,
					sprintf(
						/* translators: 1: HTTP status code, 2: error message */
						__( 'OpenAI API error %1$d: %2$s', 'webgears-ai-blog-publisher' ),
						$code,
						$decoded['error']['message'] ?? __( 'Unknown error', 'webgears-ai-blog-publisher' )
					)
				);
				if ( 429 === $code || $code >= 500 ) {
					continue;
				}
				return $error;
			}

			$finish = (string) ( $decoded['choices'][0]['finish_reason'] ?? '' );
			return array(
				'content'       => trim( (string) ( $decoded['choices'][0]['message']['content'] ?? '' ) ),
				'truncated'     => 'length' === $finish,
				'finish_reason' => $finish,
				'usage'         => is_array( $decoded['usage'] ?? null ) ? $decoded['usage'] : array(),
				'model'         => $model,
				'provider'      => 'openai',
			);
		}

		return $error ? $error : new WP_Error( 'max_retries', __( 'Maximum retries exceeded.', 'webgears-ai-blog-publisher' ) );
	}
}
