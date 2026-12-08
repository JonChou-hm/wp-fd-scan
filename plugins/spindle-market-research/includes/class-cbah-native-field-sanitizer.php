<?php
/**
 * Value cleaning for the native field editor (no output).
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CBAH_Native_Field_Sanitizer {

	/** Converts a known ACF (Ymd) or ISO date into the browser date-input format. */
	public static function date_to_iso( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Plain-text view of a value stored in a plain-text field.
	 *
	 * Older sample data or pasted content can hold wrapper tags such as <p>...</p>
	 * in a plain-text field. Paragraph and line breaks become newlines (so two
	 * paragraphs never merge into one word on the next save) and other tags are
	 * dropped. Stored data is untouched until the record is saved again.
	 *
	 * @param mixed $value Stored value.
	 * @return string
	 */
	public static function plain_text( $value ) {
		$value = (string) $value;
		if ( false === strpos( $value, '<' ) ) {
			return $value;
		}
		$value = preg_replace( '#</p>\s*<p[^>]*>#i', "\n\n", $value );
		$value = preg_replace( '#<br\s*/?>#i', "\n", $value );

		return trim( wp_strip_all_tags( $value ) );
	}

	/** Cleans one submitted value (already unslashed by the caller) according to its field type. */
	public static function sanitize_value( $value, $field ) {
		if ( ! is_scalar( $value ) ) { return ''; }
		$value = (string) $value; // Callers pass already-unslashed input.
		switch ( $field['type'] ) {
			case 'url': return esc_url_raw( $value );
			case 'number': return is_numeric( $value ) ? (string) $value : '';
			case 'textarea': return sanitize_textarea_field( $value );
			case 'wysiwyg': return wp_kses_post( $value );
			case 'select': return sanitize_text_field( $value );
			case 'date_picker':
				if ( preg_match( '/^\d{8}$/', $value ) ) { return '' !== self::date_to_iso( $value ) ? $value : sanitize_text_field( $value ); }
				if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) { return str_replace( '-', '', $value ); }
				return sanitize_text_field( $value ); // Preserve pre-ACF/legacy formats rather than erasing them.
			default: return sanitize_text_field( $value );
		}
	}
}
