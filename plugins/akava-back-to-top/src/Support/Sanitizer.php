<?php
/**
 * Typed sanitizers used by the settings model.
 *
 * @package AkavaBackToTop
 */

namespace Akava\BackToTop\Support;

defined( 'ABSPATH' ) || exit;

final class Sanitizer {

	/**
	 * Return an allowed value or its fallback.
	 *
	 * @param mixed  $value Raw value.
	 * @param array  $allowed Allowed scalar values.
	 * @param string $fallback Fallback value.
	 * @return string
	 */
	public static function choice( $value, array $allowed, $fallback ) {
		$value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Clamp an integer to a known range.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $minimum Minimum.
	 * @param int   $maximum Maximum.
	 * @param int   $fallback Fallback.
	 * @return int
	 */
	public static function integer( $value, $minimum, $maximum, $fallback ) {
		if ( is_array( $value ) || is_object( $value ) || '' === (string) $value ) {
			return (int) $fallback;
		}

		$value = (int) $value;
		return max( (int) $minimum, min( (int) $maximum, $value ) );
	}

	/**
	 * Sanitize a boolean checkbox.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function boolean( $value ) {
		return ! empty( $value );
	}

	/**
	 * Sanitize a hex colour and preserve a valid fallback.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $fallback Fallback colour.
	 * @return string
	 */
	public static function color( $value, $fallback ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		$color = sanitize_hex_color( $value );
		return $color ? $color : $fallback;
	}

	/**
	 * Sanitize a compact plain-text UI label.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $fallback Fallback label.
	 * @param int    $maximum Maximum Unicode characters.
	 * @return string
	 */
	public static function label( $value, $fallback = '', $maximum = 80 ) {
		$value   = is_scalar( $value ) ? sanitize_text_field( wp_unslash( (string) $value ) ) : '';
		$maximum = max( 1, min( 160, (int) $maximum ) );
		$value   = self::truncate_unicode( $value, $maximum );
		return '' !== $value ? $value : $fallback;
	}

	/**
	 * Sanitize one CSS selector used to identify the reading-content scope.
	 *
	 * @param mixed $value Raw selector.
	 * @return string
	 */
	public static function selector( $value ) {
		$selectors = self::selector_lines( $value );
		if ( '' === $selectors ) {
			return '';
		}

		$lines = explode( "\n", $selectors );
		return isset( $lines[0] ) ? $lines[0] : '';
	}

	/**
	 * Sanitize a newline-separated list of CSS selectors.
	 *
	 * Selectors are used only with querySelectorAll(). Expensive :has() selectors,
	 * global document selectors and plugin-internal selectors are rejected to keep
	 * collision checks predictable and inexpensive.
	 *
	 * @param mixed $value Raw textarea value.
	 * @return string
	 */
	public static function selector_lines( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = sanitize_textarea_field( wp_unslash( (string) $value ) );
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		$lines = array_filter( array_map( 'trim', explode( "\n", $value ) ) );
		$clean = array();

		foreach ( $lines as $line ) {
			if ( count( $clean ) >= 24 ) {
				break;
			}

			$line = self::truncate_unicode( $line, 160 );
			$line = str_replace( array( '{', '}', ';', '<' ), '', $line );
			$lower = strtolower( trim( $line ) );

			if (
				'' === $line ||
				in_array( $lower, array( '*', 'html', 'body', ':root' ), true ) ||
				false !== strpos( $lower, ':has(' ) ||
				false !== strpos( $lower, '.akava-btt' ) ||
				false !== strpos( $lower, '#akava-btt' ) ||
				false !== strpos( $lower, '::before' ) ||
				false !== strpos( $lower, '::after' )
			) {
				continue;
			}

			$clean[] = $line;
		}

		$clean = array_values( array_unique( $clean ) );
		return implode( "\n", $clean );
	}

	/**
	 * Truncate UTF-8 text safely even when the optional mbstring extension is absent.
	 *
	 * @param string $value Text.
	 * @param int    $maximum Maximum characters.
	 * @return string
	 */
	private static function truncate_unicode( $value, $maximum ) {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $maximum );
		}

		if ( preg_match( '//u', $value ) ) {
			$characters = preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY );
			if ( is_array( $characters ) ) {
				return implode( '', array_slice( $characters, 0, $maximum ) );
			}
		}

		return substr( $value, 0, $maximum );
	}

	/**
	 * Accept image attachments already admitted by the WordPress media system.
	 *
	 * The plugin never enables a MIME type itself and never inlines uploaded SVG.
	 * When another trusted component enables sanitized SVG uploads, the selected
	 * file is rendered through an ordinary img element instead of being rejected.
	 *
	 * @param mixed $attachment_id Raw attachment ID.
	 * @return int
	 */
	public static function image_attachment_id( $attachment_id ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return 0;
		}

		$mime = (string) get_post_mime_type( $attachment_id );
		$url  = wp_get_attachment_url( $attachment_id );

		if ( 0 !== strpos( $mime, 'image/' ) || ! $url ) {
			return 0;
		}

		/**
		 * Filter whether an existing WordPress image attachment can be used.
		 *
		 * @param bool   $allowed Current decision.
		 * @param int    $attachment_id Attachment ID.
		 * @param string $mime Attachment MIME type.
		 */
		$allowed = (bool) apply_filters( 'akava_btt_allow_image_attachment', true, $attachment_id, $mime );
		return $allowed ? $attachment_id : 0;
	}
}
