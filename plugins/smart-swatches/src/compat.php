<?php
/**
 * Public helper functions of Smart Swatches 1.0.13, kept for themes and snippets that call them.
 *
 * 1.0.13 defined them in its settings framework (src/Admin/framework/functions), which 2.0 replaces.
 * Each one behaves as it did in 1.0.13 and is defined only when nothing else defines it.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

use ShapedPlugin\SmartSwatches\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'smart_swatches_get_ui_capability' ) ) {
	/**
	 * Capability needed to change the Smart Swatches settings (`smart_swatches_ui_capability`, kept to
	 * a minimum strength).
	 *
	 * @since 1.0.13
	 *
	 * @return string
	 */
	function smart_swatches_get_ui_capability() {
		return Capabilities::save();
	}
}

if ( ! function_exists( 'smart_swatches_sanitize_css_color' ) ) {
	/**
	 * A CSS colour that cannot break out of its declaration (hex, rgb()/rgba()/hsl()/hsla() with
	 * numbers only, or a CSS-wide keyword), or ''.
	 *
	 * @since 1.0.13
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	function smart_swatches_sanitize_css_color( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		$keywords = array( 'transparent', 'inherit', 'initial', 'currentcolor', 'unset', 'revert' );
		if ( in_array( strtolower( $value ), $keywords, true ) ) {
			return $value;
		}
		$hex = ltrim( $value, '#' );
		if ( 1 === preg_match( '/^([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $hex ) ) {
			return '#' . $hex;
		}
		$number = '\s*[0-9]*\.?[0-9]+%?\s*';
		if ( 1 === preg_match( '/^(rgb|hsl)a?\(' . $number . ',' . $number . ',' . $number . '(,' . $number . ')?\)$/i', $value ) ) {
			return $value;
		}
		return '';
	}
}

if ( ! function_exists( 'smart_swatches_sanitize_css_int' ) ) {
	/**
	 * A non-negative integer for CSS output.
	 *
	 * @since 1.0.13
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	function smart_swatches_sanitize_css_int( $value ) {
		return absint( $value );
	}
}
