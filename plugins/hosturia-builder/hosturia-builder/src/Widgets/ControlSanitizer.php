<?php
/**
 * Sanitizes setting values by control type.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Icons\IconLibrary;
use Hosturia\Builder\Styling\ClassNameValidator;
use Hosturia\Builder\Styling\StyleTokens;

defined( 'ABSPATH' ) || exit;

/**
 * One sanitize rule per control type. Unknown values fall back to the default.
 */
final class ControlSanitizer {

	private const SPACING_SIDES = array( 'top', 'end', 'bottom', 'start' );

	/**
	 * Constructor.
	 *
	 * @param ClassNameValidator $classes Class name validator.
	 */
	public function __construct( private readonly ClassNameValidator $classes ) {}

	/**
	 * Sanitize a value, per breakpoint for responsive controls.
	 *
	 * @param array<string, mixed> $control Control definition.
	 * @param mixed                $value   Raw value.
	 * @return mixed
	 */
	public function sanitize( array $control, mixed $value ): mixed {
		if ( empty( $control['responsive'] ) ) {
			return $this->sanitize_single( $control, $value );
		}

		$clean = array();
		$value = is_array( $value ) ? $value : array( 'desktop' => $value );

		foreach ( array_keys( (array) Config::get( 'breakpoints' ) ) as $device ) {
			if ( array_key_exists( $device, $value ) && null !== $value[ $device ] && '' !== $value[ $device ] ) {
				$clean[ $device ] = $this->sanitize_single( $control, $value[ $device ] );
			}
		}

		return $clean;
	}

	/**
	 * Sanitize one value.
	 *
	 * @param array<string, mixed> $control Control definition.
	 * @param mixed                $value   Raw value.
	 * @return mixed
	 */
	private function sanitize_single( array $control, mixed $value ): mixed {
		$default = $control['default'] ?? null;

		return match ( $control['type'] ) {
			'text'     => $this->limit( sanitize_text_field( $this->as_string( $value ) ), $control ),
			'textarea' => $this->limit( sanitize_textarea_field( $this->as_string( $value ) ), $control ),
			'richtext' => wp_kses_post( $this->as_string( $value ) ),
			'number'   => $this->number( $value, $control ),
			'select'   => $this->select( $value, $control, $default ),
			'toggle'   => (bool) $value,
			'color'    => $this->alpha_color( $value ),
			'link'     => $this->link( $value ),
			'image'    => $this->image( $value ),
			'spacing'  => $this->spacing( $value ),
			'classes'  => implode( ' ', $this->classes->filter( preg_split( '/\s+/', $this->as_string( $value ), -1, PREG_SPLIT_NO_EMPTY ) ) ),
			'css_id'   => 1 === preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', $this->as_string( $value ) ) ? $this->as_string( $value ) : '',
			'repeater' => $this->repeater( $value, $control ),
			'html'       => $this->html( $this->as_string( $value ) ),
			'length'     => $this->length( $value ),
			'typography' => $this->typography( $value ),
			'background' => $this->background( $value ),
			'border'     => $this->border( $value ),
			'shadow'     => $this->shadow( $value ),
			'icon'       => IconLibrary::has( $this->as_string( $value ) ) ? $this->as_string( $value ) : '',
			'gallery'    => $this->gallery( $value ),
			'menu'       => wp_get_nav_menu_object( absint( $value ) ) instanceof \WP_Term ? absint( $value ) : 0,
			'datetime'   => 1 === preg_match( '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $this->as_string( $value ) ) ? str_replace( ' ', 'T', $this->as_string( $value ) ) : '',
			default    => $default,
		};//end match
	}

	/**
	 * Repeater items: each field sanitized by its own type, plus a stable item id.
	 *
	 * @param mixed                $value   Value.
	 * @param array<string, mixed> $control Control (with normalized fields).
	 * @return array<int, array<string, mixed>>
	 */
	private function repeater( mixed $value, array $control ): array {
		$items = array();
		$max   = (int) ( $control['max_items'] ?? 50 );

		foreach ( array_slice( is_array( $value ) ? array_values( $value ) : array(), 0, $max ) as $item ) {
			$item  = is_array( $item ) ? $item : array();
			$id    = $this->as_string( $item['_id'] ?? '' );
			$clean = array( '_id' => 1 === preg_match( '/^[a-z0-9]{4,16}$/', $id ) ? $id : strtolower( wp_generate_password( 8, false ) ) );

			foreach ( (array) ( $control['fields'] ?? array() ) as $field ) {
				$raw = array_key_exists( $field['id'], $item ) ? $item[ $field['id'] ] : $field['default'];
				if ( null !== $raw ) {
					$clean[ $field['id'] ] = $this->sanitize_single( $field, $raw );
				}
			}

			$items[] = $clean;
		}

		return $items;
	}

	/**
	 * A CSS length such as 24px, 1.5rem, 50%, 80vh, or a unitless number (line height).
	 *
	 * @param mixed $value Value.
	 */
	private function length( mixed $value ): string {
		$value = strtolower( trim( $this->as_string( $value ) ) );

		return 1 === preg_match( '/^-?\d{1,4}(?:\.\d{1,3})?(?:px|rem|em|%|vw|vh)?$/', $value ) ? $value : '';
	}

	/**
	 * One of a list of allowed values, or ''.
	 *
	 * @param mixed    $value   Value.
	 * @param string[] $allowed Allowed values.
	 */
	private function one_of( mixed $value, array $allowed ): string {
		$value = $this->as_string( $value );

		return in_array( $value, $allowed, true ) ? $value : '';
	}

	/**
	 * Hex color with optional alpha (#rrggbb or #rrggbbaa), or a token.
	 *
	 * @param mixed $value Value.
	 */
	private function alpha_color( mixed $value ): string {
		$value = strtolower( $this->as_string( $value ) );
		if ( in_array( $value, StyleTokens::COLOR_TOKENS, true ) ) {
			return $value;
		}

		return 1 === preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value ) ? $value : '';
	}

	/**
	 * Drop empty fields so stored settings stay small.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed>
	 */
	private function compact( array $values ): array {
		return array_filter( $values, static fn( $v ): bool => '' !== $v && false !== $v && array() !== $v && null !== $v );
	}

	/**
	 * Typography group.
	 *
	 * @param mixed $value Value.
	 * @return array<string, string>
	 */
	private function typography( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();

		return $this->compact(
			array(
				'family'         => $this->one_of( $value['family'] ?? '', array( 'heading', 'body', 'sans', 'serif', 'mono' ) ),
				'size'           => $this->length( $value['size'] ?? '' ),
				'weight'         => $this->one_of( $value['weight'] ?? '', array( 'thin', 'extralight', 'light', 'normal', 'medium', 'semibold', 'bold', 'extrabold', 'black' ) ),
				'transform'      => $this->one_of( $value['transform'] ?? '', array( 'uppercase', 'lowercase', 'capitalize', 'normal-case' ) ),
				'style'          => $this->one_of( $value['style'] ?? '', array( 'italic', 'not-italic' ) ),
				'decoration'     => $this->one_of( $value['decoration'] ?? '', array( 'underline', 'line-through', 'no-underline' ) ),
				'line_height'    => $this->length( $value['line_height'] ?? '' ),
				'letter_spacing' => $this->length( $value['letter_spacing'] ?? '' ),
			)
		);
	}

	/**
	 * Background group: color, gradient or image (with overlay).
	 *
	 * @param mixed $value Value.
	 * @return array<string, mixed>
	 */
	private function background( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();
		$type  = $this->one_of( $value['type'] ?? '', array( 'color', 'gradient', 'image' ) );

		$clean = array( 'type' => $type );
		if ( 'color' === $type ) {
			$clean['color'] = $this->alpha_color( $value['color'] ?? '' );
		} elseif ( 'gradient' === $type ) {
			$clean['from']  = $this->alpha_color( $value['from'] ?? '' );
			$clean['to']    = $this->alpha_color( $value['to'] ?? '' );
			$clean['angle'] = (string) ( absint( $value['angle'] ?? 180 ) % 360 );
		} elseif ( 'image' === $type ) {
			$clean['image']    = $this->image( $value['image'] ?? array() );
			$clean['position'] = $this->one_of( $value['position'] ?? '', array( 'center', 'top', 'bottom' ) );
			$clean['size']     = $this->one_of( $value['size'] ?? '', array( 'cover', 'contain', 'auto' ) );
			$clean['repeat']   = $this->one_of( $value['repeat'] ?? '', array( 'no-repeat', 'repeat', 'repeat-x', 'repeat-y' ) );
			$clean['fixed']    = ! empty( $value['fixed'] );
			$clean['overlay']  = $this->alpha_color( $value['overlay'] ?? '' );
			$clean['opacity']  = (string) min( 100, absint( $value['opacity'] ?? 50 ) );
		}

		return '' === $type ? array() : $this->compact( $clean );
	}

	/**
	 * Border group: style, width per side, color, radius per corner (logical).
	 *
	 * @param mixed $value Value.
	 * @return array<string, mixed>
	 */
	private function border( mixed $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$sides  = array();
		$radius = array();

		foreach ( array( 'top', 'end', 'bottom', 'start' ) as $side ) {
			$sides[ $side ] = $this->length( $value['width'][ $side ] ?? '' );
		}
		foreach ( array( 'ss', 'se', 'ee', 'es' ) as $corner ) {
			$radius[ $corner ] = $this->length( $value['radius'][ $corner ] ?? '' );
		}

		return $this->compact(
			array(
				'style'  => $this->one_of( $value['style'] ?? '', array( 'solid', 'dashed', 'dotted', 'double', 'none' ) ),
				'width'  => $this->compact( $sides ),
				'color'  => $this->alpha_color( $value['color'] ?? '' ),
				'radius' => $this->compact( $radius ),
			)
		);
	}

	/**
	 * Box shadow group.
	 *
	 * @param mixed $value Value.
	 * @return array<string, mixed>
	 */
	private function shadow( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();
		$color = $this->alpha_color( $value['color'] ?? '' );

		if ( '' === $color ) {
			return array();
		}

		$clean = array( 'color' => $color );
		foreach ( array(
			'x'      => array( -100, 100 ),
			'y'      => array( -100, 100 ),
			'blur'   => array( 0, 200 ),
			'spread' => array( -100, 100 ),
		) as $key => $range ) {
			$clean[ $key ] = (string) max( $range[0], min( $range[1], (int) ( $value[ $key ] ?? 0 ) ) );
		}
		$clean['inset'] = ! empty( $value['inset'] );

		return $clean;
	}

	/**
	 * Gallery: up to 60 images.
	 *
	 * @param mixed $value Value.
	 * @return array<int, array<string, mixed>>
	 */
	private function gallery( mixed $value ): array {
		$images = array();
		foreach ( array_slice( is_array( $value ) ? array_values( $value ) : array(), 0, 60 ) as $item ) {
			$image = $this->image( $item );
			if ( '' !== $image['url'] ) {
				$images[] = $image;
			}
		}

		return $images;
	}

	/**
	 * HTML is filtered like post content for everyone, administrators
	 * included: no scripts, event handlers or javascript: links. The builder
	 * never lets anyone insert code that runs (WordPress.org guideline).
	 *
	 * @param string $value Value.
	 */
	private function html( string $value ): string {
		return wp_kses_post( $value );
	}

	/**
	 * Scalar to string.
	 *
	 * @param mixed $value Value.
	 */
	private function as_string( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Cut text to the allowed length.
	 *
	 * @param string               $value   Value.
	 * @param array<string, mixed> $control Control.
	 */
	private function limit( string $value, array $control ): string {
		return mb_substr( $value, 0, (int) ( $control['max_length'] ?? Config::get( 'limits.max_text_length' ) ) );
	}

	/**
	 * Number within min/max, or '' when empty.
	 *
	 * @param mixed                $value   Value.
	 * @param array<string, mixed> $control Control.
	 * @return float|int|string
	 */
	private function number( mixed $value, array $control ): float|int|string {
		if ( ! is_numeric( $value ) ) {
			return '';
		}

		$number = $value + 0;
		if ( isset( $control['min'] ) ) {
			$number = max( $control['min'], $number );
		}
		if ( isset( $control['max'] ) ) {
			$number = min( $control['max'], $number );
		}

		return $number;
	}

	/**
	 * A known option key, '' for "not set", or the default.
	 *
	 * @param mixed                $value   Value.
	 * @param array<string, mixed> $control Control.
	 * @param mixed                $fallback Default.
	 * @return mixed
	 */
	private function select( mixed $value, array $control, mixed $fallback ): mixed {
		$value = $this->as_string( $value );

		$options = (array) ( $control['options'] ?? array() );

		// An empty value is kept only when it is one of the choices (for example "none").
		if ( '' === $value && ! array_key_exists( '', $options ) ) {
			return '' === $this->as_string( $fallback ) || array_key_exists( $this->as_string( $fallback ), $options ) ? $fallback : '';
		}

		return array_key_exists( $value, $options ) ? $value : $fallback;
	}

	/**
	 * Link object.
	 *
	 * @param mixed $value Value.
	 * @return array{url: string, new_tab: bool}
	 */
	private function link( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();

		return array(
			'url'     => esc_url_raw( $this->as_string( $value['url'] ?? '' ) ),
			'new_tab' => ! empty( $value['new_tab'] ),
		);
	}

	/**
	 * Image object. The URL must belong to the attachment when an id is given.
	 *
	 * @param mixed $value Value.
	 * @return array{id: int, url: string, alt: string, width: int, height: int}
	 */
	private function image( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();
		$id    = absint( $value['id'] ?? 0 );
		$url   = esc_url_raw( $this->as_string( $value['url'] ?? '' ) );
		$alt   = sanitize_text_field( $this->as_string( $value['alt'] ?? '' ) );

		$width  = absint( $value['width'] ?? 0 );
		$height = absint( $value['height'] ?? 0 );

		if ( $id > 0 ) {
			$source = wp_get_attachment_image_src( $id, 'full' );
			if ( false === $source ) {
				$id = 0;
			} else {
				list( $url, $width, $height ) = array( (string) $source[0], (int) $source[1], (int) $source[2] );
			}
		}

		return array(
			'id'     => $id,
			'url'    => $url,
			'alt'    => $alt,
			'width'  => $width,
			'height' => $height,
		);
	}

	/**
	 * Spacing box: each side is a key of the spacing scale or ''.
	 *
	 * @param mixed $value Value.
	 * @return array<string, string>
	 */
	private function spacing( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();
		$scale = (array) Config::get( 'spacing' );
		$clean = array();

		foreach ( self::SPACING_SIDES as $side ) {
			$side_value = $this->as_string( $value[ $side ] ?? '' );
			if ( in_array( $side_value, $scale, true ) ) {
				$clean[ $side ] = $side_value;
			}
		}

		return $clean;
	}
}
