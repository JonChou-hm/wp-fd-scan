<?php
/**
 * Value normalisation shared by the settings schema and repository.
 *
 * Stored values come in several historical formats (booleans or '1'/'0' strings, numbers as
 * strings, 'transparent', short hex). These helpers turn any of them into one typed shape.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalisers for every field type in Schema.
 */
final class Types {

	/**
	 * Sides used by four-side spacing values.
	 */
	const SIDES = array( 'top', 'right', 'bottom', 'left' );

	/**
	 * Units allowed for spacing values.
	 */
	const SPACING_UNITS = array( 'px', 'em', '%' );

	/**
	 * Normalise a value for a field definition.
	 *
	 * @param array $field Field definition from Schema.
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function normalize( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'bool':
				return self::to_bool( $value );
			case 'int':
				return self::to_int( $value, $field['default'] );
			case 'enum':
				$value = is_scalar( $value ) ? (string) $value : '';
				if ( in_array( $value, self::enum_values( $field ), true ) ) {
					return $value;
				}
				// Open enums (image sizes) keep any non-empty value a 1.x store saved.
				return ! empty( $field['open'] ) && '' !== $value ? $value : $field['default'];
			case 'string':
			case 'css':
				return is_scalar( $value ) ? (string) $value : (string) $field['default'];
			case 'color':
				return self::color( $value, $field['default'] );
			case 'color_set':
				return self::color_set( $value, $field['default'] );
			case 'sides':
				return self::sides( $value, $field['default'] );
			case 'size':
				return self::size( $value, $field['default'] );
			case 'length':
				return self::length( $value, $field['default'], isset( $field['units'] ) ? $field['units'] : array( 'px' ) );
			case 'list':
				return is_array( $value ) ? array_values( $value ) : $field['default'];
			default:
				return $value;
		}
	}

	/**
	 * Clamp/validate a value coming from the admin UI before it is stored.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Incoming value.
	 * @return mixed|\WP_Error
	 */
	public static function sanitize( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'int':
				if ( ! is_numeric( $value ) ) {
					return new \WP_Error( 'ssw_invalid_number', sprintf( '"%s" must be a number.', $field['key'] ) );
				}
				return self::clamp( (int) round( (float) $value ), $field );
			case 'enum':
				if ( ! empty( $field['open'] ) && ImageSizes::exists( $value ) ) {
					return $value;
				}
				if ( ! in_array( (string) $value, self::enum_values( $field ), true ) ) {
					return new \WP_Error( 'ssw_invalid_choice', sprintf( '"%s" is not a valid choice for "%s".', is_scalar( $value ) ? $value : gettype( $value ), $field['key'] ) );
				}
				return (string) $value;
			case 'string':
				$value = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
				return isset( $field['max_length'] ) ? mb_substr( $value, 0, $field['max_length'] ) : $value;
			case 'css':
				// Stylesheet text, not HTML: strip tags only, keep ">" and quotes intact.
				return wp_strip_all_tags( is_scalar( $value ) ? (string) $value : '' );
			case 'color':
				$color = self::parse_color( $value );
				return null === $color ? new \WP_Error( 'ssw_invalid_color', sprintf( '"%s" is not a valid color.', $field['key'] ) ) : $color;
			case 'color_set':
				$out = array();
				foreach ( array_keys( $field['default'] ) as $state ) {
					$color = self::parse_color( isset( $value[ $state ] ) ? $value[ $state ] : null );
					if ( null === $color ) {
						return new \WP_Error( 'ssw_invalid_color', sprintf( '"%s.%s" is not a valid color.', $field['key'], $state ) );
					}
					$out[ $state ] = $color;
				}
				return $out;
			case 'sides':
				$out = array();
				foreach ( self::SIDES as $side ) {
					$out[ $side ] = self::clamp( self::to_int( isset( $value[ $side ] ) ? $value[ $side ] : 0, 0 ), $field );
				}
				$out['unit'] = isset( $value['unit'] ) && in_array( $value['unit'], self::SPACING_UNITS, true ) ? $value['unit'] : 'px';
				return $out;
			case 'size':
				return array(
					'width'  => self::clamp( self::to_int( isset( $value['width'] ) ? $value['width'] : 0, 0 ), $field ),
					'height' => self::clamp( self::to_int( isset( $value['height'] ) ? $value['height'] : 0, 0 ), $field ),
				);
			case 'length':
				$units = isset( $field['units'] ) ? $field['units'] : array( 'px' );
				$unit  = isset( $value['unit'] ) && in_array( $value['unit'], $units, true ) ? $value['unit'] : $units[0];
				$max   = '%' === $unit ? 100 : ( isset( $field['max'] ) ? $field['max'] : PHP_INT_MAX );
				return array(
					'value' => max( 0, min( $max, self::to_int( isset( $value['value'] ) ? $value['value'] : 0, 0 ) ) ),
					'unit'  => $unit,
				);
			case 'list':
				if ( ! is_array( $value ) ) {
					return new \WP_Error( 'ssw_invalid_list', sprintf( '"%s" must be a list.', $field['key'] ) );
				}
				return isset( $field['items'] ) ? self::list_items( $value, $field['items'] ) : array_values( $value );
			case 'bool':
			default:
				return self::normalize( $field, $value );
		}
	}

	/**
	 * Keep list entries that are objects, reduced to the declared keys and types (`int`, `bool`, and
	 * `slug`: sanitize_title(), left out when empty, so entries without it keep their shape).
	 *
	 * @param array $items Entries.
	 * @param array $shape Key => type.
	 * @return array
	 */
	private static function list_items( array $items, array $shape ) {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$clean = array();
			foreach ( $shape as $key => $type ) {
				$raw = isset( $item[ $key ] ) ? $item[ $key ] : null;
				if ( 'slug' === $type ) {
					$slug = is_scalar( $raw ) ? sanitize_title( (string) $raw ) : '';
					if ( '' !== $slug ) {
						$clean[ $key ] = $slug;
					}
					continue;
				}
				$clean[ $key ] = 'bool' === $type ? self::to_bool( $raw ) : self::to_int( $raw, 0 );
			}
			$out[] = $clean;
		}
		return $out;
	}

	/**
	 * Truthiness across the stored formats: true, 1, '1', 'on', 'yes', 'true'.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function to_bool( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return 0 !== (int) $value;
		}
		return is_string( $value ) && in_array( strtolower( trim( $value ) ), array( '1', 'on', 'yes', 'true' ), true );
	}

	/**
	 * Integer from a number or numeric string.
	 *
	 * @param mixed $value    Value.
	 * @param int   $fallback Fallback for non-numeric input.
	 * @return int
	 */
	public static function to_int( $value, $fallback ) {
		return is_numeric( $value ) ? (int) round( (float) $value ) : (int) $fallback;
	}

	/**
	 * Canonical CSS colour: '#RRGGBB' (upper case) or 'rgba(r, g, b, a)'. Unparseable → fallback.
	 *
	 * @param mixed  $value    Value.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function color( $value, $fallback ) {
		$color = self::parse_color( $value );
		return null === $color ? $fallback : $color;
	}

	/**
	 * Parse a stored colour. Accepts #rgb, #rrggbb, #rrggbbaa, rgb(), rgba() and 'transparent'.
	 *
	 * @param mixed $value Value.
	 * @return string|null Canonical colour or null.
	 */
	public static function parse_color( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = strtolower( trim( $value ) );
		if ( 'transparent' === $value ) {
			return 'rgba(0, 0, 0, 0)';
		}
		if ( preg_match( '/^#([0-9a-f]{3})$/', $value, $m ) ) {
			$value = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
		}
		if ( preg_match( '/^#[0-9a-f]{6}$/', $value ) ) {
			return strtoupper( $value );
		}
		if ( preg_match( '/^#([0-9a-f]{6})([0-9a-f]{2})$/', $value, $m ) ) {
			$alpha = hexdec( $m[2] ) / 255;
			return 1.0 === $alpha ? '#' . strtoupper( $m[1] ) : self::rgba( hexdec( substr( $m[1], 0, 2 ) ), hexdec( substr( $m[1], 2, 2 ) ), hexdec( substr( $m[1], 4, 2 ) ), $alpha );
		}
		if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*([\d.]+)\s*)?\)$/', $value, $m ) ) {
			$alpha = isset( $m[4] ) ? max( 0.0, min( 1.0, (float) $m[4] ) ) : 1.0;
			if ( 1.0 === $alpha ) {
				return sprintf( '#%02X%02X%02X', min( 255, (int) $m[1] ), min( 255, (int) $m[2] ), min( 255, (int) $m[3] ) );
			}
			return self::rgba( (int) $m[1], (int) $m[2], (int) $m[3], $alpha );
		}
		return null;
	}

	/**
	 * Format an rgba() colour.
	 *
	 * @param int   $r     Red.
	 * @param int   $g     Green.
	 * @param int   $b     Blue.
	 * @param float $alpha Alpha 0-1.
	 * @return string
	 */
	private static function rgba( $r, $g, $b, $alpha ) {
		return sprintf( 'rgba(%d, %d, %d, %s)', min( 255, $r ), min( 255, $g ), min( 255, $b ), rtrim( rtrim( number_format( $alpha, 3, '.', '' ), '0' ), '.' ) );
	}

	/**
	 * Named colours (default / hover / active, or the keys of the field's default, e.g. a stock
	 * badge's in / low / out).
	 *
	 * @param mixed $value    Value with the fallback's keys.
	 * @param array $fallback Fallback colours.
	 * @return array
	 */
	public static function color_set( $value, array $fallback ) {
		$out = array();
		foreach ( array_keys( $fallback ) as $state ) {
			$out[ $state ] = self::color( is_array( $value ) && isset( $value[ $state ] ) ? $value[ $state ] : null, $fallback[ $state ] );
		}
		return $out;
	}

	/**
	 * Four-side spacing { top, right, bottom, left, unit }.
	 *
	 * @param mixed $value    Value.
	 * @param array $fallback Fallback.
	 * @return array
	 */
	public static function sides( $value, array $fallback ) {
		$value = is_array( $value ) ? $value : array();
		$out   = array();
		foreach ( self::SIDES as $side ) {
			$out[ $side ] = self::to_int( isset( $value[ $side ] ) ? $value[ $side ] : null, $fallback[ $side ] );
		}
		$out['unit'] = isset( $value['unit'] ) && in_array( $value['unit'], self::SPACING_UNITS, true ) ? $value['unit'] : $fallback['unit'];
		return $out;
	}

	/**
	 * Width × height in px.
	 *
	 * @param mixed $value    Value.
	 * @param array $fallback Fallback.
	 * @return array
	 */
	public static function size( $value, array $fallback ) {
		$value = is_array( $value ) ? $value : array();
		return array(
			'width'  => self::to_int( isset( $value['width'] ) ? $value['width'] : null, $fallback['width'] ),
			'height' => self::to_int( isset( $value['height'] ) ? $value['height'] : null, $fallback['height'] ),
		);
	}

	/**
	 * A single length with unit { value, unit }.
	 *
	 * @param mixed $value    Value.
	 * @param array $fallback Fallback.
	 * @param array $units    Allowed units.
	 * @return array
	 */
	public static function length( $value, array $fallback, array $units ) {
		$value = is_array( $value ) ? $value : array();
		return array(
			'value' => self::to_int( isset( $value['value'] ) ? $value['value'] : null, $fallback['value'] ),
			'unit'  => isset( $value['unit'] ) && in_array( $value['unit'], $units, true ) ? $value['unit'] : $fallback['unit'],
		);
	}

	/**
	 * Allowed stored values of an enum field (legacy-only values included).
	 *
	 * @param array $field Field definition.
	 * @return string[]
	 */
	public static function enum_values( array $field ) {
		$values = array_keys( $field['options'] );
		return isset( $field['legacy_options'] ) ? array_merge( $values, array_keys( $field['legacy_options'] ) ) : $values;
	}

	/**
	 * Clamp a number to the field range.
	 *
	 * @param int   $value Value.
	 * @param array $field Field definition.
	 * @return int
	 */
	private static function clamp( $value, array $field ) {
		if ( isset( $field['min'] ) ) {
			$value = max( (int) $field['min'], $value );
		}
		if ( isset( $field['max'] ) ) {
			$value = min( (int) $field['max'], $value );
		}
		return $value;
	}
}
