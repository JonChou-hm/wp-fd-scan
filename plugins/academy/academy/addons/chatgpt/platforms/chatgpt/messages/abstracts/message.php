<?php
namespace AcademyChatgpt\Platforms\Chatgpt\Messages\Abstracts;

use AcademyChatgpt\Exceptions\{ PlaceholderMissingException, InvalidValueException };
use Academy\Classes\Sanitizer;
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
abstract class Message {
	protected string $role;
	protected string $content;
	protected array $placeholders;
	protected array $defaults = [];
	/**
	 * Sanitizer type per placeholder. Placeholders not listed are `string`
	 * (sanitize_text_field). Use `prompt` for text the user wrote for the AI.
	 */
	protected array $types = [];
	protected bool $is_filled = false;

	/**
	 * Longest prompt accepted, in characters. A detailed lesson brief is a few
	 * thousand characters; this only stops runaway payloads.
	 */
	public const MAX_PROMPT_LENGTH = 20000;

	public function __construct() {
		$this->find_placeholders();
	}

	protected function find_placeholders(): void {
		preg_match_all( '|\{(.+?)\}|mi', $this->content, $matches );
		$this->placeholders = array_filter( array_unique( $matches[1] ?? [] ) );
	}

	public function get( array $input ): array {
		$raw    = $input;
		$schema = [];
		foreach ( $this->placeholders as $placeholder ) {
			$schema[ $placeholder ] = $this->types[ $placeholder ] ?? 'string';
		}
		$input = Sanitizer::sanitize_payload(
			array_filter( $schema, fn( $type ) => 'prompt' !== $type ),
			$raw
		);
		foreach ( $schema as $key => $type ) {
			if ( 'prompt' === $type && isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ) {
				$input[ $key ] = self::sanitize_prompt( (string) $raw[ $key ] );
			}
		}
		$input = array_merge( $this->defaults, $input );
		$missing_keys = array_diff( $this->placeholders, array_keys( $input ) );
		if ( ! $this->is_filled && count( $missing_keys ) === 0 ) {
			$replacements = [];
			foreach ( $this->placeholders as $placeholder ) {
				if ( method_exists( $this, "validate_{$placeholder}" ) &&
					false === boolval( call_user_func( [ $this, "validate_{$placeholder}" ], $input[ $placeholder ] ?? '' ) )
				) {
					/* translators: %s: prompt placeholder name. */
					throw new InvalidValueException( esc_html( sprintf( __( 'Invalid value is provided for: %s.', 'academy' ), $placeholder ) ) );
				}
				$replacements[ '{' . $placeholder . '}' ] = (string) ( $input[ $placeholder ] ?? '' );
			}
			// One pass, so a value that contains "{tone}" etc. is not replaced again.
			$this->content = strtr( $this->content, $replacements );

			$this->is_filled = true;
		} else {
			/* translators: %s: comma-separated list of missing field names. */
			throw new PlaceholderMissingException( esc_html( sprintf( __( '%s fields are missing.', 'academy' ), implode( ',', $missing_keys ) ) ) );
		}
		return [
			'role' => trim( $this->role ),
			'content' => trim( $this->content ),
		];
	}

	/**
	 * Cleans text the user wrote for the AI without changing what it says.
	 *
	 * sanitize_text_field() is wrong here: it removes line breaks and every
	 * HTML tag, so a brief like "## 1. Objectives\n- 3 bullets\nUse <h2> and
	 * <table>" reached the model as one line reading "Use , HTML tags". The
	 * prompt is only JSON-encoded into the OpenAI request. It is never printed,
	 * stored or run, so its tags and line breaks are kept. The model's answer
	 * is sanitized instead (see Prompt::format_response()).
	 */
	public static function sanitize_prompt( string $prompt ): string {
		$prompt = wp_check_invalid_utf8( $prompt, true );
		$prompt = str_replace( [ "\r\n", "\r" ], "\n", $prompt );
		// Control characters other than tab and newline.
		$prompt = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $prompt );
		$prompt = trim( $prompt );
		if ( mb_strlen( $prompt ) > self::MAX_PROMPT_LENGTH ) {
			$prompt = mb_substr( $prompt, 0, self::MAX_PROMPT_LENGTH );
		}
		return $prompt;
	}
}
