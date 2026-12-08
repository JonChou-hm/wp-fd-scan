<?php
/**
 * Plain-text helpers for evidence fields.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Support;

defined( 'ABSPATH' ) || exit;

/**
 * HTML → readable plain text, and word-boundary truncation.
 */
final class Text {

	/**
	 * Convert HTML/post content into readable plain text, keeping paragraph breaks.
	 *
	 * @param string $html HTML.
	 */
	public static function plain( string $html ): string {
		if ( function_exists( 'strip_shortcodes' ) ) {
			$html = strip_shortcodes( $html );
		}
		// Block comments, scripts and styles carry no readable text.
		$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$html = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', $html );
		// Preserve structure as line breaks.
		$html = (string) preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = (string) preg_replace( '#</(p|div|li|h[1-6]|tr|blockquote|section|article)>#i', "\n\n", $html );
		$html = (string) preg_replace( '#<li\b[^>]*>#i', '- ', $html );

		$text = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $html ) : strip_tags( $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( array( "\r\n", "\r", "\xC2\xA0" ), array( "\n", "\n", ' ' ), $text );
		$text = (string) preg_replace( '/[ \t]+/', ' ', $text );
		$text = (string) preg_replace( '/ *\n */', "\n", $text );
		$text = (string) preg_replace( "/\n{3,}/", "\n\n", $text );

		return trim( $text );
	}

	/**
	 * Truncate to at most $max characters at a word boundary, appending $suffix when cut.
	 *
	 * @param string $text   Text.
	 * @param int    $max    Maximum length in characters (including suffix).
	 * @param string $suffix Appended when truncated.
	 */
	public static function truncate( string $text, int $max, string $suffix = '…' ): string {
		$text = trim( $text );
		if ( self::length( $text ) <= $max ) {
			return $text;
		}

		$limit = max( 0, $max - self::length( $suffix ) );
		$cut   = self::substr( $text, 0, $limit );

		// Back up to the last whitespace if it does not throw away too much.
		$space = self::last_whitespace( $cut );
		if ( false !== $space && $space > (int) ( $limit * 0.7 ) ) {
			$cut = self::substr( $cut, 0, $space );
		}

		return rtrim( $cut, " \t\n.,;:-" ) . $suffix;
	}

	/**
	 * Multibyte-safe length.
	 *
	 * @param string $text Text.
	 */
	public static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Multibyte-safe substr.
	 *
	 * @param string $text   Text.
	 * @param int    $start  Start.
	 * @param int    $length Length.
	 */
	private static function substr( string $text, int $start, int $length ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, $start, $length, 'UTF-8' ) : substr( $text, $start, $length );
	}

	/**
	 * Character offset of the last whitespace, or false.
	 *
	 * @param string $text Text.
	 * @return int|false
	 */
	private static function last_whitespace( string $text ) {
		if ( ! preg_match_all( '/\s/u', $text, $matches, PREG_OFFSET_CAPTURE ) || empty( $matches[0] ) ) {
			return false;
		}
		$last = end( $matches[0] );
		// Convert byte offset to character offset.
		return self::length( substr( $text, 0, $last[1] ) );
	}

	/**
	 * Collapse a string to one line (for list-style evidence text).
	 *
	 * @param string $text Text.
	 */
	public static function one_line( string $text ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	}
}
