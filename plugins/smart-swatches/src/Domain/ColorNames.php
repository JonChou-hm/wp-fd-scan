<?php
/**
 * Colour names → hex (appendix C §0.5, D §12): the table the admin screens use
 * (resources/js/admin/terms/names.js reads the same file), for "Match from term names".
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Colour names.
 */
final class ColorNames {

	/**
	 * Name (lower case) => '#RRGGBB', in table order.
	 *
	 * @var array|null
	 */
	private static $names;

	/**
	 * The table.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$names ) {
			$json        = file_get_contents( __DIR__ . '/data/color-names.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$names       = json_decode( (string) $json, true );
			self::$names = is_array( $names ) ? $names : array();
		}
		return self::$names;
	}

	/**
	 * The colour of a name: exact match, else a known colour at the start or end ("Dark Navy" → navy).
	 * Same rule as nameToHex() in names.js.
	 *
	 * @param string $name Term name.
	 * @return string '#RRGGBB' or ''.
	 */
	public static function to_hex( $name ) {
		$key = strtolower( trim( (string) $name ) );
		if ( '' === $key ) {
			return '';
		}
		$names = self::all();
		if ( isset( $names[ $key ] ) ) {
			return $names[ $key ];
		}
		foreach ( $names as $known => $hex ) {
			$known  = (string) $known;
			$suffix = ' ' . $known;
			if ( substr( $key, -strlen( $suffix ) ) === $suffix || 0 === strpos( $key, $known . ' ' ) ) {
				return $hex;
			}
		}
		return '';
	}

	/**
	 * The two colours of a Dual term's name. Same rule as namePair() in names.js:
	 * - split at / & + , | " - " " and " " with " ("Black / White", "Navy & Hot Pink"): each part
	 *   as to_hex(), in order ("Navy / Midnight" → navy and nothing);
	 * - else two known colours side by side ("Black White", "Black-White", "Navy Hot Pink"), unless
	 *   the whole name is one ("Hot Pink");
	 * - else the name's one colour first.
	 *
	 * @param string $name Term name.
	 * @return array [ '#RRGGBB' or '', '#RRGGBB' or '' ].
	 */
	public static function to_pair( $name ) {
		$key = strtolower( trim( (string) $name ) );
		if ( '' === $key ) {
			return array( '', '' );
		}
		$parts = array_values( array_filter( array_map( 'trim', preg_split( '/[\/&+,|]|\s-\s|\s(?:and|with)\s/', $key ) ), 'strlen' ) );
		if ( count( $parts ) > 1 ) {
			$pair = array( self::to_hex( $parts[0] ), self::to_hex( $parts[1] ) );
			if ( '' !== $pair[0] || '' !== $pair[1] ) {
				return $pair;
			}
		}
		$names = self::all();
		$words = preg_split( '/[\s-]+/', $key );
		if ( ! isset( $names[ $key ] ) ) {
			for ( $i = 1, $n = count( $words ); $i < $n; $i++ ) {
				$left  = implode( ' ', array_slice( $words, 0, $i ) );
				$right = implode( ' ', array_slice( $words, $i ) );
				if ( isset( $names[ $left ], $names[ $right ] ) ) {
					return array( $names[ $left ], $names[ $right ] );
				}
			}
		}
		return array( self::to_hex( $key ), '' );
	}

	/**
	 * The second colour of a Dual term with one colour: the tone strip's light (35 % towards white)
	 * or dark (30 % towards black) tile of it, whichever stands out more against it (WCAG
	 * contrast). Same as dualTone() in names.js.
	 *
	 * @param string $hex '#RRGGBB'.
	 * @return string '#RRGGBB' or ''.
	 */
	public static function dual_tone( $hex ) {
		if ( ! preg_match( '/^#[0-9a-f]{6}$/i', (string) $hex ) ) {
			return '';
		}
		$rgb       = array_map( 'hexdec', str_split( substr( $hex, 1 ), 2 ) );
		$mix       = static function ( $to, $amount ) use ( $rgb ) {
			$out = '#';
			foreach ( $rgb as $c ) {
				$out .= sprintf( '%02X', (int) round( min( 255, max( 0, $c + ( $to - $c ) * $amount ) ) ) );
			}
			return $out;
		};
		$luminance = static function ( $color ) {
			$sum     = 0;
			$weights = array( 0.2126, 0.7152, 0.0722 );
			foreach ( str_split( substr( $color, 1 ), 2 ) as $i => $channel ) {
				$v    = hexdec( $channel ) / 255;
				$sum += $weights[ $i ] * ( $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ) );
			}
			return $sum;
		};
		$contrast  = static function ( $other ) use ( $hex, $luminance ) {
			$a = $luminance( $hex );
			$b = $luminance( $other );
			return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
		};
		$light     = $mix( 255, 0.35 );
		$dark      = $mix( 0, 0.3 );
		return $contrast( $light ) >= $contrast( $dark ) ? $light : $dark;
	}

	/**
	 * Auto colours of a Dual term, into its empty slots only. The first is the name's colour, as
	 * Single gets. The second comes from the name too: its second colour ("Black / White"), else
	 * dual_tone() of its one colour ("Navy", even when the first colour was picked by hand), else,
	 * for a name that names no colour, dual_tone() of the first. Same as fillDual() in names.js.
	 *
	 * @param string $name   Term name.
	 * @param string $color  Current first colour.
	 * @param string $color2 Current second colour.
	 * @return array [ color, color2 ].
	 */
	public static function fill_dual( $name, $color, $color2 ) {
		$pair = self::to_pair( $name );
		$one  = '' !== (string) $color ? (string) $color : $pair[0];
		if ( '' !== (string) $color2 ) {
			return array( $one, (string) $color2 );
		}
		return array( $one, '' !== $pair[1] ? $pair[1] : self::dual_tone( '' !== $pair[0] ? $pair[0] : $one ) );
	}
}
