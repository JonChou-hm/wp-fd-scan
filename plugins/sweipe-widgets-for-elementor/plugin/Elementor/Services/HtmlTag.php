<?php
/**
 * HTML tag names from widget settings.
 *
 * A "Title Tag" control is a SELECT, but a SELECT only constrains the editor UI:
 * the saved value is whatever string reached the document, and Elementor lets
 * roles without `unfiltered_html` save widget settings. `esc_attr()` does not make
 * such a string safe to print as an element NAME — `img src=x onerror=alert(1)`
 * survives it intact and becomes `<img src=x onerror=alert(1) data-post-title>`.
 * Every setting printed as a tag name goes through here instead.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Services;

/**
 * Validates tag-name settings against Elementor's wrapper allow-list.
 */
final class HtmlTag {

	/**
	 * The tag to print for a setting, or the control's default when the setting is not an
	 * allowed tag.
	 *
	 * Uses `\Elementor\Utils::validate_html_tag()`, so the allow-list is Elementor's own
	 * (headings, p, div, span, the sectioning elements, a, button). That method answers
	 * `div` for anything it rejects; a rejected value falls back to the control's default
	 * here instead, so a tampered heading is still a heading.
	 *
	 * @param mixed  $tag      The saved setting.
	 * @param string $fallback The control's default. Validated too.
	 * @return string A lower-case tag name that is safe to print unescaped.
	 */
	public static function validate( $tag, string $fallback ): string {
		$fallback = self::allowed( $fallback ) ? strtolower( $fallback ) : 'div';

		if ( ! is_string( $tag ) || ! self::allowed( $tag ) ) {
			return $fallback;
		}

		return strtolower( $tag );
	}

	/**
	 * Whether Elementor accepts the value as a wrapper tag.
	 *
	 * `validate_html_tag()` returns its input unchanged when it accepts it and `div`
	 * otherwise, so "accepted" is "came back unchanged" — with `div` itself accepted.
	 *
	 * @param string $tag Candidate tag.
	 * @return bool
	 */
	private static function allowed( string $tag ): bool {
		if ( '' === $tag ) {
			return false;
		}

		if ( class_exists( '\Elementor\Utils' ) ) {
			return \Elementor\Utils::validate_html_tag( $tag ) === $tag;
		}

		// Elementor is what renders these widgets, so this is only reached by a caller
		// outside it; the same list, kept deliberately short.
		return in_array( strtolower( $tag ), array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span' ), true );
	}
}
