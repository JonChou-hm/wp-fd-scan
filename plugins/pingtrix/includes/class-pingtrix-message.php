<?php
/**
 * Message building: templates, form fields, escaping and length limits.
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns event data into message text.
 */
class Pingtrix_Message {

	/** Longest value of a single form field kept in a message. */
	const FIELD_MAX = 1000;

	/**
	 * Field types that are never sent.
	 *
	 * @var string[]
	 */
	const SKIP_TYPES = array( 'password', 'credit-card', 'stripe-credit-card', 'square', 'authorize_net', 'paypal-commerce', 'captcha', 'recaptcha', 'recaptcha_v3', 'hcaptcha', 'turnstile', 'honeypot', 'html', 'step', 'pagebreak', 'divider', 'content', 'file', 'file-upload', 'upload' );

	/**
	 * Replaces {placeholders} in a template. A line whose placeholders are all empty is removed,
	 * so "Phone: {customer_phone}" disappears when there is no phone.
	 *
	 * @param string $template Template.
	 * @param array  $vars     Placeholder values (key without braces => string).
	 * @return string Plain text.
	 */
	public static function render( $template, array $vars ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $template );
		$out   = array();
		foreach ( $lines as $line ) {
			$found = 0;
			$empty = 0;
			$line  = preg_replace_callback(
				'/\{([a-z0-9_]+)\}/',
				static function ( $m ) use ( $vars, &$found, &$empty ) {
					if ( ! array_key_exists( $m[1], $vars ) ) {
						return $m[0];
					}
					++$found;
					$value = trim( (string) $vars[ $m[1] ] );
					if ( '' === $value ) {
						++$empty;
					}
					return $value;
				},
				$line
			);
			if ( $found > 0 && $found === $empty ) {
				continue;
			}
			$out[] = rtrim( $line );
		}
		$text = implode( "\n", $out );
		// No more than one empty line in a row.
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}

	/**
	 * Whether a form field must never be sent (passwords, card data, captcha tokens).
	 *
	 * @param string $name  Field name or ID.
	 * @param string $label Field label.
	 * @param string $type  Field type.
	 * @return bool
	 */
	public static function is_sensitive( $name, $label = '', $type = '' ) {
		if ( in_array( strtolower( (string) $type ), self::SKIP_TYPES, true ) ) {
			return true;
		}
		if ( '' !== (string) $name && '_' === substr( (string) $name, 0, 1 ) ) {
			return true;
		}
		$pattern = '/pass|pwd|пароль|card|карты|cvv|cvc|ccnum|cc[-_ ]?num|cc[-_ ]?exp|iban|secret|token|captcha|turnstile|honeypot|nonce/iu';
		/**
		 * Filters the regular expression for field names and labels that are never sent.
		 *
		 * @param string $pattern PCRE pattern.
		 */
		$pattern = (string) apply_filters( 'pingtrix_sensitive_pattern', $pattern );
		return 1 === preg_match( $pattern, $name . ' ' . $label );
	}

	/**
	 * Whether a value looks like a payment card number (13–19 digits passing the Luhn check).
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function looks_like_card( $value ) {
		$value = (string) $value;
		if ( ! preg_match( '/^[\d\s\-]{13,23}$/', trim( $value ) ) ) {
			return false;
		}
		$digits = preg_replace( '/\D/', '', $value );
		$len    = strlen( $digits );
		if ( $len < 13 || $len > 19 ) {
			return false;
		}
		$sum = 0;
		for ( $i = 0; $i < $len; $i++ ) {
			$d = (int) $digits[ $len - 1 - $i ];
			if ( 1 === $i % 2 ) {
				$d *= 2;
				if ( $d > 9 ) {
					$d -= 9;
				}
			}
			$sum += $d;
		}
		return 0 === $sum % 10;
	}

	/**
	 * Normalizes form fields into "Label: value" lines, skipping sensitive and empty fields.
	 *
	 * @param array $fields List of arrays with keys name, label, value, type.
	 * @return array List of array( label, value ).
	 */
	public static function clean_fields( array $fields ) {
		$out = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$name  = isset( $field['name'] ) ? (string) $field['name'] : '';
			$label = isset( $field['label'] ) && '' !== trim( (string) $field['label'] ) ? (string) $field['label'] : $name;
			$type  = isset( $field['type'] ) ? (string) $field['type'] : '';
			$value = isset( $field['value'] ) ? $field['value'] : '';
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
			}
			$value = trim( wp_strip_all_tags( (string) $value ) );
			if ( '' === $value || self::is_sensitive( $name, $label, $type ) || self::looks_like_card( $value ) ) {
				continue;
			}
			$out[] = array( trim( wp_strip_all_tags( $label ) ), self::cut( $value, self::FIELD_MAX ) );
		}
		return $out;
	}

	/**
	 * Formats cleaned fields as text lines.
	 *
	 * @param array $fields Output of clean_fields().
	 * @return string
	 */
	public static function fields_text( array $fields ) {
		$lines = array();
		foreach ( $fields as $field ) {
			$value   = false !== strpos( $field[1], "\n" ) ? "\n" . $field[1] : $field[1];
			$lines[] = $field[0] . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Length of a string in UTF-16 code units (Telegram counts message length this way).
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function length( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return 0;
		}
		preg_match_all( '/./us', $text, $m );
		$len = 0;
		foreach ( $m[0] as $char ) {
			$len += strlen( $char ) >= 4 ? 2 : 1;
		}
		return $len;
	}

	/**
	 * Cuts text to the limit (in UTF-16 code units) and adds an ellipsis when it was cut.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Maximum length.
	 * @return string
	 */
	public static function cut( $text, $limit ) {
		$text = (string) $text;
		if ( self::length( $text ) <= $limit ) {
			return $text;
		}
		preg_match_all( '/./us', $text, $m );
		$out = '';
		$len = 0;
		foreach ( $m[0] as $char ) {
			$w = strlen( $char ) >= 4 ? 2 : 1;
			if ( $len + $w > $limit - 1 ) {
				break;
			}
			$out .= $char;
			$len += $w;
		}
		return rtrim( $out ) . '…';
	}

	/**
	 * Escapes text for the Telegram HTML parse mode (only <, > and & are special).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function escape_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * Builds Telegram HTML: the first line is bold, everything is escaped, the visible text
	 * fits the limit (tags do not count towards it).
	 *
	 * @param string $text  Plain text.
	 * @param int    $limit Visible length limit.
	 * @return string
	 */
	public static function to_telegram_html( $text, $limit ) {
		$text  = self::cut( $text, $limit );
		$parts = explode( "\n", $text, 2 );
		$html  = '<b>' . self::escape_html( $parts[0] ) . '</b>';
		if ( isset( $parts[1] ) ) {
			$html .= "\n" . self::escape_html( $parts[1] );
		}
		return $html;
	}
}
