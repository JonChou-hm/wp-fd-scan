<?php
namespace ProdScribe_AI\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Sanitizer
 *
 * Helper class for sanitization.
 */
class Sanitizer {

	/**
	 * Sanitize text field.
	 *
	 * @param string $data Input data.
	 * @return string Sanitized data.
	 */
	public static function sanitize_text( $data ) {
		return sanitize_text_field( $data );
	}

	/**
	 * Sanitize textarea.
	 *
	 * @param string $data Input data.
	 * @return string Sanitized data.
	 */
	public static function sanitize_textarea( $data ) {
		return sanitize_textarea_field( $data );
	}
}
