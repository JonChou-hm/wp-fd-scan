<?php
/**
 * Stored shape of a price list, and the checks that keep it safe to print.
 *
 * @package InsightPricelist
 */

namespace InsightPricelist;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Data {
	const META      = '_iplst_data';
	const POST_TYPE = 'iplst_list';

	public static function roles() {
		return array(
			'list_name'    => 'List name',
			'section_name' => 'Section name',
			'slogan'       => 'Slogan',
			'product_name' => 'Product name',
			'description'  => 'Description',
			'price'        => 'Price',
		);
	}

	public static function defaults() {
		return array(
			'version'           => 1,
			'show_title'        => false,
			'wrapper_class'     => '',
			'layout'            => 'one',
			'width'             => 'container',
			'line'              => 'under',
			'line_color'        => '#d5d5d5',
			'currency'          => '',
			'currency_position' => 'before',
			'styles'            => array(
				'list_name'    => self::style( '#1c1c1c', 28 ),
				'section_name' => self::style( '#1c1c1c', 24 ),
				'slogan'       => self::style( '#9c6b3c', 16 ),
				'product_name' => self::style( '#1c1c1c', 16 ),
				'description'  => self::style( '#8a8a8a', 14 ),
				'price'        => self::style( '#1c1c1c', 16 ),
			),
			'sections'          => array(),
		);
	}

	public static function get( $post_id ) {
		$stored = get_post_meta( (int) $post_id, self::META, true );
		if ( ! is_array( $stored ) ) {
			return self::defaults();
		}
		return self::merge( $stored );
	}

	public static function sanitize( $input ) {
		$clean                     = self::defaults();
		$input                     = is_array( $input ) ? $input : array();
		$clean['show_title']       = ! empty( $input['show_title'] );
		$clean['wrapper_class']    = self::classes( isset( $input['wrapper_class'] ) ? $input['wrapper_class'] : '' );
		$clean['layout']           = ( isset( $input['layout'] ) && 'two' === $input['layout'] ) ? 'two' : 'one';
		$clean['width']            = self::width( isset( $input['width'] ) ? $input['width'] : 'container' );
		$line                      = isset( $input['line'] ) ? (string) $input['line'] : 'under';
		$clean['line']             = in_array( $line, array( 'none', 'under', 'between' ), true ) ? $line : 'under';
		$line_color                = self::color( isset( $input['line_color'] ) ? $input['line_color'] : '' );
		$clean['line_color']       = '' === $line_color ? $clean['line_color'] : $line_color;
		$clean['currency']         = self::currency_symbol( isset( $input['currency'] ) ? $input['currency'] : '' );
		$clean['currency_position'] = ( isset( $input['currency_position'] ) && 'after' === $input['currency_position'] ) ? 'after' : 'before';

		$styles = isset( $input['styles'] ) && is_array( $input['styles'] ) ? $input['styles'] : array();
		foreach ( self::roles() as $role => $label ) {
			$style = isset( $styles[ $role ] ) && is_array( $styles[ $role ] ) ? $styles[ $role ] : array();
			$clean['styles'][ $role ] = array(
				'color' => self::color( isset( $style['color'] ) ? $style['color'] : '' ),
				'size'  => self::size( isset( $style['size'] ) ? $style['size'] : '', $clean['styles'][ $role ]['size'] ),
				'font'  => self::font_family( isset( $style['font'] ) ? $style['font'] : '' ),
				'class' => self::classes( isset( $style['class'] ) ? $style['class'] : '' ),
			);
		}

		$clean['sections'] = self::sanitize_sections( isset( $input['sections'] ) ? $input['sections'] : array() );
		return $clean;
	}

	public static function sections_for_editor( array $data ) {
		if ( ! empty( $data['sections'] ) ) {
			return $data['sections'];
		}
		return array(
			array(
				'name'   => '',
				'slogan' => '',
				'items'  => array(
					array(
						'name'        => '',
						'description' => '',
						'price'       => '',
					),
				),
			),
		);
	}

	public static function format_price( $price, $currency, $position ) {
		$price = trim( (string) $price );
		if ( '' === $price ) {
			return '';
		}
		$currency = trim( (string) $currency );
		if ( '' === $currency ) {
			return $price;
		}
		if ( 'after' === $position ) {
			return $price . ' ' . $currency;
		}
		return $currency . ' ' . $price;
	}

	public static function style_attr( array $style ) {
		$parts = array();
		if ( ! empty( $style['color'] ) && preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $style['color'] ) ) {
			$parts[] = 'color:' . strtolower( $style['color'] ) . ' !important';
		}
		if ( ! empty( $style['size'] ) ) {
			$parts[] = 'font-size:' . (int) $style['size'] . 'px !important';
			$parts[] = 'line-height:1.35 !important';
		}
		if ( ! empty( $style['font'] ) ) {
			$parts[] = 'font-family:' . $style['font'] . ' !important';
		}
		return implode( ';', $parts );
	}

	public static function font_family( $value ) {
		$generics = array( 'serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'ui-sans-serif', 'ui-serif', 'inherit' );
		$families = array();
		foreach ( explode( ',', (string) $value ) as $part ) {
			$part = trim( $part, " \t\n\r\0\x0B\"'" );
			if ( '' === $part ) {
				continue;
			}
			$lower = strtolower( $part );
			if ( in_array( $lower, $generics, true ) ) {
				$families[] = $lower;
				continue;
			}
			if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9 \-]{0,60}$/', $part ) ) {
				continue;
			}
			$families[] = false === strpos( $part, ' ' ) ? $part : '"' . $part . '"';
		}
		return implode( ', ', $families );
	}

	public static function classes( $value ) {
		$out = array();
		foreach ( preg_split( '/\s+/', trim( (string) $value ) ) as $part ) {
			$part = preg_replace( '/[^A-Za-z0-9_-]/', '', $part );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		return implode( ' ', array_unique( $out ) );
	}

	public static function size( $value, $fallback ) {
		$number = (int) $value;
		if ( $number < 8 || $number > 96 ) {
			return (int) $fallback;
		}
		return $number;
	}

	public static function width( $value ) {
		$value = (string) $value;
		return in_array( $value, array( 'container', 'wide' ), true ) ? $value : 'container';
	}

	public static function color( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value ) ) {
			return strtolower( $value );
		}
		return '';
	}

	private static function style( $color, $size ) {
		return array(
			'color' => $color,
			'size'  => $size,
			'font'  => '',
			'class' => '',
		);
	}

	private static function merge( array $stored ) {
		$clean = self::defaults();
		$clean['show_title']        = ! empty( $stored['show_title'] );
		$clean['wrapper_class']     = self::classes( isset( $stored['wrapper_class'] ) ? $stored['wrapper_class'] : '' );
		$clean['layout']            = ( isset( $stored['layout'] ) && 'two' === $stored['layout'] ) ? 'two' : 'one';
		$clean['width']             = self::width( isset( $stored['width'] ) ? $stored['width'] : 'container' );
		$line                       = isset( $stored['line'] ) ? (string) $stored['line'] : 'under';
		$clean['line']              = in_array( $line, array( 'none', 'under', 'between' ), true ) ? $line : 'under';
		$line_color                 = self::color( isset( $stored['line_color'] ) ? $stored['line_color'] : '' );
		$clean['line_color']        = '' === $line_color ? $clean['line_color'] : $line_color;
		$clean['currency']          = self::currency_symbol( isset( $stored['currency'] ) ? $stored['currency'] : '' );
		$clean['currency_position'] = ( isset( $stored['currency_position'] ) && 'after' === $stored['currency_position'] ) ? 'after' : 'before';

		$styles = isset( $stored['styles'] ) && is_array( $stored['styles'] ) ? $stored['styles'] : array();
		foreach ( self::roles() as $role => $label ) {
			$style = isset( $styles[ $role ] ) && is_array( $styles[ $role ] ) ? $styles[ $role ] : array();
			$clean['styles'][ $role ]['color'] = self::color( isset( $style['color'] ) ? $style['color'] : $clean['styles'][ $role ]['color'] );
			if ( '' === $clean['styles'][ $role ]['color'] && ! empty( $style['color'] ) ) {
				$clean['styles'][ $role ]['color'] = self::defaults()['styles'][ $role ]['color'];
			}
			$clean['styles'][ $role ]['size']  = self::size( isset( $style['size'] ) ? $style['size'] : $clean['styles'][ $role ]['size'], $clean['styles'][ $role ]['size'] );
			$clean['styles'][ $role ]['font']  = self::font_family( isset( $style['font'] ) ? $style['font'] : '' );
			$clean['styles'][ $role ]['class'] = self::classes( isset( $style['class'] ) ? $style['class'] : '' );
		}

		$clean['sections'] = self::sanitize_sections( isset( $stored['sections'] ) ? $stored['sections'] : array() );
		return $clean;
	}

	private static function sanitize_sections( $sections ) {
		if ( ! is_array( $sections ) ) {
			return array();
		}
		$clean = array();
		foreach ( $sections as $section ) {
			if ( count( $clean ) >= 100 || ! is_array( $section ) ) {
				continue;
			}
			$name   = self::plain( isset( $section['name'] ) ? $section['name'] : '', 200 );
			$slogan = self::plain( isset( $section['slogan'] ) ? $section['slogan'] : '', 300 );
			$items  = array();
			$raw    = isset( $section['items'] ) && is_array( $section['items'] ) ? $section['items'] : array();
			foreach ( $raw as $item ) {
				if ( count( $items ) >= 300 || ! is_array( $item ) ) {
					continue;
				}
				$clean_item = array(
					'name'        => self::plain( isset( $item['name'] ) ? $item['name'] : '', 200 ),
					'description' => self::multiline( isset( $item['description'] ) ? $item['description'] : '', 2000 ),
					'price'       => self::plain( isset( $item['price'] ) ? $item['price'] : '', 40 ),
				);
				if ( '' === $clean_item['name'] && '' === $clean_item['description'] && '' === $clean_item['price'] ) {
					continue;
				}
				$items[] = $clean_item;
			}
			if ( '' === $name && '' === $slogan && ! $items ) {
				continue;
			}
			$clean[] = array(
				'name'   => $name,
				'slogan' => $slogan,
				'items'  => $items,
			);
		}
		return $clean;
	}

	private static function currency_symbol( $value ) {
		$value = trim( wp_strip_all_tags( (string) $value ) );
		$value = preg_replace( '/[\x00-\x1F\x7F]/', '', $value );
		$value = preg_replace( '/\s+/', ' ', $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, 12 );
		}
		return substr( $value, 0, 12 );
	}

	private static function plain( $value, $max ) {
		$value = trim( wp_strip_all_tags( (string) $value ) );
		$value = preg_replace( '/[\x00-\x1F\x7F]/', '', $value );
		$value = preg_replace( '/\s+/', ' ', $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max );
		}
		return substr( $value, 0, $max );
	}

	private static function multiline( $value, $max ) {
		$value = str_replace( array( "\r\n", "\r" ), "\n", wp_strip_all_tags( (string) $value ) );
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value );
		$value = trim( $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max );
		}
		return substr( $value, 0, $max );
	}
}
