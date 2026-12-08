<?php
/**
 * Style helper — Elementor-shaped control values to CSS declarations.
 *
 * Renderers take the same settings array the Elementor widget passes to its own
 * render(), so the widget adapter stays a one-liner. Elementor expresses styling
 * through `selectors` (it generates the CSS itself), which a block render has no
 * access to — so for the block path a renderer composes the declarations from the
 * same settings with the helpers here and emits them inline (see inline_styles()
 * on each renderer).
 *
 * Only the shapes Control values actually take are handled: sliders are
 * `array( 'size' => 42, 'unit' => 'px' )`, dimensions are keyed top/right/bottom/
 * left, borders are `array( 'width' => …, 'style' => …, 'color' => … )`. A plain
 * scalar passes through, so a block attribute may store `42` or `'42px'`.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Class StyleHelper
 */
class StyleHelper {

	/**
	 * Slider / size value to a CSS length.
	 *
	 * @param mixed  $value        Slider array, number, or CSS length string.
	 * @param string $default_unit Unit for bare numbers; Elementor slider defaults to px.
	 * @return string
	 */
	public static function length( $value, string $default_unit = 'px' ): string {
		if ( is_array( $value ) ) {
			$size = isset( $value['size'] ) && '' !== $value['size'] ? (string) $value['size'] : '';
			if ( '' === $size ) {
				return '';
			}
			$unit = isset( $value['unit'] ) && '' !== $value['unit'] ? (string) $value['unit'] : $default_unit;
			return $size . $unit;
		}

		if ( is_numeric( $value ) ) {
			return (string) $value . $default_unit;
		}

		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Dimensions value (top right bottom left) to a CSS shorthand.
	 *
	 * @param mixed $value Dimensions array or shorthand string.
	 * @return string Empty when any side is missing — a partial shorthand would be a lie.
	 */
	public static function dimensions( $value ): string {
		if ( ! is_array( $value ) ) {
			return is_string( $value ) ? trim( $value ) : '';
		}

		// A dimensions control keeps one unit for every side; a bare number per side
		// (22, not '22px') must inherit it, or a % control would emit px.
		$unit = isset( $value['unit'] ) && '' !== $value['unit'] ? (string) $value['unit'] : 'px';

		$sides = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$sides[] = self::length( $value[ $side ] ?? null, $unit );
		}

		return in_array( '', $sides, true ) ? '' : implode( ' ', $sides );
	}

	/**
	 * Border value to a `width style color` shorthand.
	 *
	 * @param mixed $value Border array or shorthand string.
	 * @return string
	 */
	public static function border( $value ): string {
		if ( ! is_array( $value ) ) {
			return is_string( $value ) ? trim( $value ) : '';
		}

		$width = self::length( $value['width'] ?? null );
		if ( '' === $width ) {
			return '';
		}

		$style = isset( $value['style'] ) && '' !== $value['style'] ? (string) $value['style'] : 'solid';
		$color = self::color( $value['color'] ?? '' );

		return trim( $width . ' ' . $style . ' ' . ( '' !== $color ? ' ' . $color : '' ) );
	}

	/**
	 * Colour value to a CSS colour string.
	 *
	 * @param mixed $value Colour string.
	 * @return string
	 */
	public static function color( $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * A map of property => value to one inline declaration list.
	 *
	 * @param array<string,string> $map Property to value; empty values are dropped.
	 * @return string e.g. `min-height:350px;background-color:#000`
	 */
	public static function declarations( array $map ): string {
		$out = array();
		foreach ( $map as $property => $value ) {
			$value = is_string( $value ) ? trim( $value ) : '';
			if ( '' === $value ) {
				continue;
			}
			$out[] = $property . ':' . $value;
		}

		return implode( ';', $out );
	}

	/**
	 * Typography group value to a token map.
	 *
	 * The group stores font-size as a slider array and the rest as scalars; a group
	 * member the buyer never touched is absent, so nothing is emitted for it.
	 *
	 * @param mixed                $value    Typography group array.
	 * @param array<string,string> $tokens   Group key => custom property name.
	 * @return array<string,string> Property => value.
	 */
	public static function typography( $value, array $tokens ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();
		$length_keys = array( 'font_size', 'letter_spacing', 'word_spacing' );
		foreach ( $tokens as $key => $property ) {
			if ( ! isset( $value[ $key ] ) || '' === $value[ $key ] ) {
				continue;
			}

			// Sizes and spacings are lengths: a bare `1` would be an invalid
			// `letter-spacing: 1` in the browser, so it becomes `1px` here.
			$member = in_array( $key, $length_keys, true ) ? self::length( $value[ $key ] ) : (string) $value[ $key ];
			if ( '' !== $member ) {
				$out[ $property ] = $member;
			}
		}

		return $out;
	}
}
