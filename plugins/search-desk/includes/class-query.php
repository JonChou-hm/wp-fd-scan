<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Query {

	const CONTEXTS = array( 'suggest', 'results', 'admin' );

	public $text = '';

	public $tokens = array();

	public $canonical = '';

	public $phrase = '';

	public $mode = 'any';

	public $lang = 'default';

	public $locale = 'en';

	public $context = 'results';

	public $fuzzy = true;

	public $plural = true;

	public $tag_narrowing = false;

	public static function from_input( $raw, $context = 'results', $lang = null ) {
		$q          = new self();
		$q->context = in_array( $context, self::CONTEXTS, true ) ? $context : 'results';
		$q->lang    = Languages::valid( $lang );
		$q->locale  = Languages::locale( $q->lang );

		$settings         = Settings::all();
		$q->mode          = $settings['match_mode'];
		$q->fuzzy         = (bool) $settings['fuzzy'];
		$q->plural        = (bool) $settings['plural'];
		$q->tag_narrowing = (bool) $settings['tag_narrowing'];

		if ( is_scalar( $raw ) ) {
			$text    = sanitize_text_field( (string) $raw );
			$text    = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
			$q->text = Text::cut( $text, Text::MAX_QUERY_CHARS );
		}
		$q->set_tokens( Text::tokenize( $q->text ) );

		$filtered = apply_filters( 'search_desk_query', $q );
		return $filtered instanceof self ? $filtered : $q;
	}

	public function set_tokens( array $tokens ) {
		$tokens = array_values(
			array_unique(
				array_filter(
					array_map( 'strval', $tokens ),
					static function ( $t ) {
						return '' !== $t;
					}
				)
			)
		);
		$long   = array_filter(
			$tokens,
			static function ( $t ) {
				return Text::length( $t ) > 1 || ctype_digit( $t ) || preg_match( '/[' . Text::CJK . ']/u', $t );
			}
		);
		if ( ! empty( $long ) ) {
			$tokens = array_values( $long );
		}
		$this->tokens    = array_slice( $tokens, 0, Text::MAX_TOKENS );
		$this->canonical = implode( ' ', $this->tokens );
		$this->phrase    = Text::normalize( $this->text );
		if ( '' === $this->phrase ) {
			$this->phrase = $this->canonical;
		}
	}

	public function is_empty() {
		return empty( $this->tokens );
	}

	public function key() {
		return $this->lang . '|' . $this->canonical . '|' . $this->mode . '|' . (int) $this->fuzzy . (int) $this->plural . (int) $this->tag_narrowing . '|' . Settings::generation() . ( 'admin' === $this->context ? '|admin' : '' );
	}
}
