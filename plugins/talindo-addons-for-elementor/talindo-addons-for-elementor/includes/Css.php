<?php
namespace Xtra\Addons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Values that go into a style attribute. Widget settings are untrusted: anything that is not a plain colour or a
 * web address is dropped, so a setting can never add CSS declarations of its own.
 */
final class Css {

	/**
	 * A hex, rgb(a), hsl(a), CSS variable or named colour; an empty string for anything else.
	 *
	 * @param mixed $value Raw colour.
	 */
	public static function color( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';

		return preg_match( '/\A(#[0-9a-fA-F]{3,8}|(rgb|hsl)a?\(\s*[0-9.,%\s\/deg-]+\)|var\(\s*--[a-zA-Z0-9_-]+\s*\)|[a-zA-Z]{3,25})\z/', $value ) ? $value : '';
	}

	/**
	 * `url("…")` for a web address, or an empty string. esc_url() removes quotes, backslashes and line breaks, so the
	 * value cannot leave the quoted string. Escape the result with esc_attr() when printing it.
	 *
	 * @param mixed $url Raw URL.
	 */
	public static function url( $url ): string {
		$url = is_string( $url ) ? esc_url( $url, array( 'http', 'https' ) ) : '';

		return '' === $url ? '' : 'url("' . $url . '")';
	}
}
