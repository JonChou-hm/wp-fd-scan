<?php
/**
 * WCAG contrast helpers for custom button colors.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Color {

	/**
	 * Contrast ratio of white text on the given hex color.
	 */
	public static function contrast_with_white( $hex ) {
		$l = self::luminance( $hex );
		return 1.05 / ( $l + 0.05 );
	}

	/**
	 * Return the color, or the nearest darker shade with ≥ 4.5:1 for white text.
	 */
	public static function accessible( $hex, $min = 4.5 ) {
		$rgb = self::rgb( $hex );
		if ( ! $rgb ) {
			return '#232439';
		}
		for ( $i = 0; $i < 40 && self::contrast_with_white( self::hex( $rgb ) ) < $min; $i++ ) {
			$rgb = array_map(
				static function ( $c ) {
					return (int) floor( $c * 0.95 );
				},
				$rgb
			);
		}
		return self::hex( $rgb );
	}

	public static function luminance( $hex ) {
		$rgb = self::rgb( $hex );
		if ( ! $rgb ) {
			return 0;
		}
		$lin = array_map(
			static function ( $c ) {
				$c = $c / 255;
				return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			},
			$rgb
		);
		return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
	}

	private static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return null;
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	private static function hex( array $rgb ) {
		return sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
	}
}
