<?php
/**
 * AI provider abstraction.
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider interface.
 */
interface AI_Provider_Interface {
	/**
	 * Analyze article content.
	 *
	 * @param string $content Post content.
	 * @param array  $context Rule-based analysis context.
	 * @return array<string, mixed>|WP_Error
	 */
	public function analyze_content( $content, $context );

	/**
	 * Generate a concise quick answer.
	 *
	 * @param string $content  Post content.
	 * @param string $question Optional editor prompt.
	 * @return array<string, mixed>|WP_Error
	 */
	public function generate_quick_answer( $content, $question = '' );

	/**
	 * Generate FAQ items.
	 *
	 * @param string $content Post content.
	 * @return array<int, array<string, string>>|WP_Error
	 */
	public function generate_faq( $content );

	/**
	 * Apply an AI-guided content fix.
	 *
	 * @param string               $content Article content.
	 * @param array<string, mixed> $action  Action payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function apply_content_fix( $content, $action );
}

/**
 * Shared provider helpers.
 */
abstract class MKAION_CCB_Abstract_AI_Provider implements AI_Provider_Interface {
	/**
	 * Provider settings.
	 *
	 * @var array<string, mixed>
	 */
	protected $settings = array();

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Normalize JSON payload from provider text.
	 *
	 * @param string $content Content that should contain JSON.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function decode_json_payload( $content ) {
		$content = $this->normalize_json_text( $content );
		$decoded = json_decode( $content, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			$json_candidate = $this->extract_json_candidate( $content );
			if ( '' !== $json_candidate ) {
				$decoded = json_decode( $this->normalize_json_text( $json_candidate ), true );
			}
		}

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			$excerpt = wp_html_excerpt( trim( (string) $content ), 240, '...' );
			return new WP_Error(
				'mkaion_ccb_invalid_ai_json',
				sprintf(
					/* translators: %s: response excerpt */
					__( 'The AI provider returned an invalid response. Response excerpt: %s', 'conditional-content-block' ),
					$excerpt
				)
			);
		}

		return $decoded;
	}

	/**
	 * Clean common model-output JSON issues before decoding.
	 *
	 * @param string $content Raw model output.
	 * @return string
	 */
	protected function normalize_json_text( $content ) {
		$content = trim( (string) $content );
		$content = preg_replace( '/^\xEF\xBB\xBF/', '', $content );
		$content = preg_replace( '/^```(?:json)?|```$/mi', '', $content );
		$content = trim( preg_replace( '/^json\s*/i', '', $content ) );
		$content = str_replace(
			array( "\r\n", "\r", '“', '”', '‘', '’' ),
			array( "\n", "\n", '"', '"', "'", "'" ),
			$content
		);
		$content = preg_replace( '/,\s*([}\]])/', '$1', $content );

		return trim( (string) $content );
	}

	/**
	 * Extract the first plausible JSON object or array from model output.
	 *
	 * @param string $content Raw model output.
	 * @return string
	 */
	protected function extract_json_candidate( $content ) {
		$length = strlen( $content );

		for ( $index = 0; $index < $length; $index++ ) {
			$char = $content[ $index ];

			if ( '{' !== $char && '[' !== $char ) {
				continue;
			}

			$stack           = array( $char );
			$in_string       = false;
			$is_escaped      = false;
			$opening_char    = $char;
			$closing_char    = '{' === $opening_char ? '}' : ']';

			for ( $cursor = $index + 1; $cursor < $length; $cursor++ ) {
				$current = $content[ $cursor ];

				if ( $in_string ) {
					if ( $is_escaped ) {
						$is_escaped = false;
						continue;
					}

					if ( '\\' === $current ) {
						$is_escaped = true;
						continue;
					}

					if ( '"' === $current ) {
						$in_string = false;
					}

					continue;
				}

				if ( '"' === $current ) {
					$in_string = true;
					continue;
				}

				if ( '{' === $current || '[' === $current ) {
					$stack[] = $current;
					continue;
				}

				if ( '}' === $current || ']' === $current ) {
					$last = array_pop( $stack );

					if ( ( '{' === $last && '}' !== $current ) || ( '[' === $last && ']' !== $current ) ) {
						break;
					}

					if ( empty( $stack ) && $current === $closing_char ) {
						return substr( $content, $index, $cursor - $index + 1 );
					}
				}
			}
		}

		return '';
	}

	/**
	 * Return plugin model fallback.
	 *
	 * @param string $fallback Default model.
	 * @return string
	 */
	protected function get_model( $fallback ) {
		return ! empty( $this->settings['model_name'] ) ? (string) $this->settings['model_name'] : $fallback;
	}

	/**
	 * Return common generation configuration.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_generation_config() {
		return array(
			'temperature' => isset( $this->settings['temperature'] ) ? (float) $this->settings['temperature'] : 0.2,
			'max_tokens'  => isset( $this->settings['max_tokens'] ) ? (int) $this->settings['max_tokens'] : 800,
		);
	}

	/**
	 * Check whether an invalid JSON error likely came from truncated output.
	 *
	 * @param WP_Error|mixed $error Error instance.
	 * @return bool
	 */
	protected function is_likely_truncated_json_error( $error ) {
		return is_wp_error( $error ) && 'mkaion_ccb_invalid_ai_json' === $error->get_error_code();
	}

	/**
	 * Retry a JSON request with a compact fallback prompt when needed.
	 *
	 * @param callable $callback Callback that accepts a prompt string.
	 * @param string   $prompt Primary prompt.
	 * @param string   $fallback_prompt Compact fallback prompt.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function request_json_with_retry( $callback, $prompt, $fallback_prompt ) {
		$result = call_user_func( $callback, $prompt );

		if ( $this->is_likely_truncated_json_error( $result ) ) {
			return call_user_func( $callback, $fallback_prompt );
		}

		return $result;
	}

	/**
	 * Normalize AI actions.
	 *
	 * @param array<int, array<string, mixed>> $actions Action list.
	 * @return array<int, array<string, mixed>>
	 */
	protected function normalize_actions( $actions ) {
		return mkaion_ccb_normalize_ai_actions( $actions );
	}
}

/**
 * Normalize AI action payloads.
 *
 * @param array<int, array<string, mixed>> $actions Action list.
 * @return array<int, array<string, mixed>>
 */
function mkaion_ccb_normalize_ai_actions( $actions ) {
	$normalized = array();

	foreach ( $actions as $action ) {
		if ( empty( $action['label'] ) || empty( $action['type'] ) ) {
			continue;
		}

		$normalized[] = array(
			'type'           => sanitize_key( (string) $action['type'] ),
			'label'          => sanitize_text_field( (string) $action['label'] ),
			'mode'           => ! empty( $action['mode'] ) ? sanitize_key( (string) $action['mode'] ) : 'ai',
			'instruction'    => ! empty( $action['instruction'] ) ? sanitize_text_field( (string) $action['instruction'] ) : '',
			'target_excerpt' => ! empty( $action['target_excerpt'] ) ? wp_kses_post( (string) $action['target_excerpt'] ) : '',
		);
	}

	return $normalized;
}

/**
 * Instantiate the configured provider.
 *
 * @return AI_Provider_Interface|false
 */
function mkaion_ccb_get_ai_provider() {
	$settings = mkaion_ccb_get_settings();
	$source   = ! empty( $settings['ai_source'] ) ? $settings['ai_source'] : 'auto';

	if ( in_array( $source, array( 'auto', 'core' ), true ) && mkaion_ccb_is_core_ai_connector_available() ) {
		$core_provider = new MKAION_CCB_Core_Connector_Provider( $settings );

		if ( 'core' === $source || $core_provider->is_available_for_generation() ) {
			return $core_provider;
		}
	}

	if ( 'core' === $source ) {
		return false;
	}

	if ( empty( $settings['ai_provider'] ) || empty( $settings['api_key'] ) ) {
		return false;
	}

	switch ( $settings['ai_provider'] ) {
		case 'openai':
			return new OpenAI_Provider( $settings );
		case 'anthropic':
			return new Anthropic_Provider( $settings );
		case 'gemini':
			return new Gemini_Provider( $settings );
		default:
			return false;
	}
}
