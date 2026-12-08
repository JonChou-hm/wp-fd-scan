<?php
/**
 * A term's swatch (docs/redevelopment/PLAN.md Phase 8): the 1.x term meta
 * `ssp_attribute_options_{taxonomy}`, read and written with 1.x's keys so the 1.x screens, the
 * renderer and a rollback keep working.
 *
 * Keys:
 *   color_type          single_color | multi_color
 *   single_color        hex
 *   multi_color         { color-1, color-2 }
 *   smart_swatch_image  image URL (or attachment id)
 *   tooltip_text        text
 *   tooltip_image       image URL (or attachment id)
 *   ssw_dual            1 when Dual is chosen but the two colours are not both set yet (2.0 only;
 *                       1.x's keys keep describing a colour 1.x can draw)
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

use ShapedPlugin\SmartSwatches\Core\Edition;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Term swatch data.
 */
final class TermSwatch {

	/**
	 * Key of the "Dual, colours still missing" flag.
	 */
	const DUAL = 'ssw_dual';

	/**
	 * Meta key of a taxonomy's terms.
	 *
	 * @param string $taxonomy Taxonomy (pa_x).
	 * @return string
	 */
	public static function meta_key( $taxonomy ) {
		return 'ssp_attribute_options_' . $taxonomy;
	}

	/**
	 * A term's swatch.
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Taxonomy.
	 * @return array { color, color2, dual, image, tooltip, tooltip_image }
	 */
	public static function get( $term_id, $taxonomy ) {
		$swatch = self::stored( $term_id, $taxonomy );
		if ( ! Edition::is_pro() ) {
			// Dual-colour swatches are a Pro feature: the free edition shows (and edits) the first colour.
			$swatch['color2'] = '';
			$swatch['dual']   = false;
		}
		return $swatch;
	}

	/**
	 * The swatch exactly as stored, dual colours included (whatever the edition).
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Attribute taxonomy.
	 * @return array
	 */
	private static function stored( $term_id, $taxonomy ) {
		$meta  = get_term_meta( $term_id, self::meta_key( $taxonomy ), true );
		$meta  = is_array( $meta ) ? $meta : array();
		$multi = isset( $meta['color_type'] ) && 'multi_color' === $meta['color_type'];
		$pair  = isset( $meta['multi_color'] ) && is_array( $meta['multi_color'] ) ? $meta['multi_color'] : array();
		return array(
			'color'         => self::hex( $multi ? ( isset( $pair['color-1'] ) ? $pair['color-1'] : '' ) : ( isset( $meta['single_color'] ) ? $meta['single_color'] : '' ) ),
			'color2'        => $multi ? self::hex( isset( $pair['color-2'] ) ? $pair['color-2'] : '' ) : '',
			'dual'          => $multi || ! empty( $meta[ self::DUAL ] ),
			'image'         => isset( $meta['smart_swatch_image'] ) ? self::image_url( $meta['smart_swatch_image'] ) : '',
			'tooltip'       => isset( $meta['tooltip_text'] ) ? (string) $meta['tooltip_text'] : '',
			'tooltip_image' => isset( $meta['tooltip_image'] ) ? self::image_url( $meta['tooltip_image'] ) : '',
		);
	}

	/**
	 * Write swatch fields into a term. Fields left out keep their stored value, and keys of other
	 * swatch types are never touched (a colour attribute later switched to images keeps its colours).
	 * With `$clear`, a field given as '' is removed (Bulk Edit); otherwise '' means "leave as is"
	 * (imports merge only what they bring).
	 *
	 * Two colours are stored as 1.x's `multi_color` with `single_color` kept on the first one, so
	 * code that knows single colours only (Free 1.0.12) still shows a colour.
	 *
	 * `dual` is the chosen Color Type (given alone, it applies to the stored colours). Without it, a
	 * second colour means Dual and a term already marked Dual stays so. Dual with a colour missing
	 * is stored as the single colour there is (or none) plus the DUAL flag: 1.x draws a
	 * `multi_color` with an empty colour as a broken gradient.
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Taxonomy.
	 * @param array  $values   { color?, color2?, dual?, image?, tooltip?, tooltip_image? }.
	 * @param bool   $clear    Remove fields given as ''.
	 */
	public static function save( $term_id, $taxonomy, array $values, $clear = false ) {
		if ( ! Edition::is_pro() ) {
			// The free edition never changes a term's dual-colour setting: a second colour saved with Pro
			// stays, so it is back as soon as Pro is active again.
			unset( $values['dual'], $values['color2'] );
			if ( array_key_exists( 'color', $values ) ) {
				$current = self::stored( $term_id, $taxonomy );
				if ( $current['dual'] ) {
					$values['color2'] = $current['color2'];
					$values['dual']   = true;
				}
			}
		}
		if ( array_key_exists( 'dual', $values ) && ! array_key_exists( 'color', $values ) ) {
			$values += array_intersect_key( self::get( $term_id, $taxonomy ), array_flip( array( 'color', 'color2' ) ) );
		}
		$meta = get_term_meta( $term_id, self::meta_key( $taxonomy ), true );
		$meta = is_array( $meta ) ? $meta : array();

		if ( array_key_exists( 'color', $values ) ) {
			$chosen = array_key_exists( 'dual', $values );
			$color  = self::hex( $values['color'] );
			$color2 = isset( $values['color2'] ) ? self::hex( $values['color2'] ) : '';
			$dual   = $chosen ? rest_sanitize_boolean( $values['dual'] ) : ( '' !== $color2 || ! empty( $meta[ self::DUAL ] ) );
			$color2 = $dual ? $color2 : '';
			if ( '' !== $color && '' !== $color2 ) {
				$meta['color_type']   = 'multi_color';
				$meta['single_color'] = $color;
				$meta['multi_color']  = array(
					'color-1' => $color,
					'color-2' => $color2,
				);
			} elseif ( '' !== $color ) {
				$meta['color_type']   = 'single_color';
				$meta['single_color'] = $color;
			} elseif ( $clear ) {
				unset( $meta['color_type'], $meta['single_color'], $meta['multi_color'] );
			}
			if ( '' !== $color || $clear || $chosen ) {
				if ( $dual && ( '' === $color || '' === $color2 ) ) {
					$meta[ self::DUAL ] = 1;
				} else {
					unset( $meta[ self::DUAL ] );
				}
			}
		}
		$fields = array(
			'image'         => 'smart_swatch_image',
			'tooltip'       => 'tooltip_text',
			'tooltip_image' => 'tooltip_image',
		);
		foreach ( $fields as $key => $stored ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$value = 'tooltip' === $key ? sanitize_text_field( (string) $values[ $key ] ) : self::url( $values[ $key ] );
			if ( '' !== trim( $value ) ) {
				$meta[ $stored ] = $value;
			} elseif ( $clear ) {
				unset( $meta[ $stored ] );
			}
		}
		update_term_meta( $term_id, self::meta_key( $taxonomy ), $meta );
	}

	/**
	 * An http(s) URL, or ''.
	 *
	 * @param mixed $value URL.
	 * @return string
	 */
	private static function url( $value ) {
		$value  = trim( (string) $value );
		$scheme = '' === $value ? '' : wp_parse_url( $value, PHP_URL_SCHEME );
		return in_array( $scheme, array( 'http', 'https' ), true ) ? esc_url_raw( $value ) : '';
	}

	/**
	 * A URL as it may go inside a quoted CSS `url('…')`: http(s) only, with the characters that could
	 * end the string or the function (quotes, brackets, backslash, spaces) percent-encoded. Real image
	 * URLs come out unchanged (WordPress strips those characters from uploaded file names).
	 *
	 * @param mixed $value URL.
	 * @return string
	 */
	public static function css_url( $value ) {
		$url = self::url( is_scalar( $value ) ? $value : '' );
		return strtr(
			$url,
			array(
				"'"  => '%27',
				'"'  => '%22',
				'('  => '%28',
				')'  => '%29',
				'\\' => '%5C',
				' '  => '%20',
			)
		);
	}

	/**
	 * A valid #RGB / #RRGGBB colour in upper case, or ''.
	 *
	 * @param mixed $value Colour.
	 * @return string
	 */
	public static function hex( $value ) {
		$value = trim( (string) $value );
		if ( '' !== $value && '#' !== $value[0] ) {
			$value = '#' . $value;
		}
		return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value ) ? strtoupper( $value ) : '';
	}

	/**
	 * A stored colour as it may go inside a `style` attribute, unchanged, or '' when it isn't one.
	 *
	 * Swatch colours are printed as saved (hex, rgb/rgba, hsl/hsla, named colours, as 1.x, the free
	 * plugin and the colour picker store them), so this only refuses what could add CSS of its own: any
	 * `;`, `:`, braces, quotes or `@`, and functions that load something (`url(`, `image-set(`, …).
	 *
	 * @param mixed $value Stored colour.
	 * @return string
	 */
	public static function css_color( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value || strlen( $value ) > 100 || ! preg_match( '/^[#a-z0-9(),.%\s\/+-]+$/i', $value ) ) {
			return '';
		}
		return preg_match( '/(url|image|image-set|element|expression|cross-fade|paint|src)\s*\(/i', $value ) ? '' : $value;
	}

	/**
	 * URL of an image stored as URL (1.x) or attachment id.
	 *
	 * @param mixed $value Stored value.
	 * @return string
	 */
	private static function image_url( $value ) {
		if ( is_numeric( $value ) && (int) $value > 0 ) {
			$url = wp_get_attachment_url( (int) $value );
			return $url ? $url : '';
		}
		return is_string( $value ) ? $value : '';
	}
}
