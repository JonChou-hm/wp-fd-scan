<?php
/**
 * Per-attribute swatch settings (docs/redevelopment/PLAN.md Phase 8): the 1.x option
 * `smart_swatches_smart_swatches_attr_{id}` with 1.x's keys and values, so the 1.x renderer, the free
 * plugin and a rollback read them unchanged.
 *
 * Keys and values:
 *   attr_shape              square | radius | circle   ("Rounded" in the design is `radius`)
 *   attr_shape_size         px, stored as a string as 1.x did
 *   product_page_show_style default | wrap | slider | accordion | vertical_scroll | horizontal_scroll
 *   shop_page_show_style    same ("wrap" is new in 2.0; 1.x shows such attributes in its default style)
 *   tooltip_type            none | text | image | text_image
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

use ShapedPlugin\SmartSwatches\Core\Edition;
use ShapedPlugin\SmartSwatches\Settings\InstallProfile;
use ShapedPlugin\SmartSwatches\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attribute swatch settings.
 */
final class AttributeSettings {

	/**
	 * Option name prefix (1.x).
	 */
	const OPTION = 'smart_swatches_smart_swatches_attr_';

	/**
	 * Allowed values.
	 */
	const SHAPES   = array( 'square', 'radius', 'circle' );
	const STYLES   = array( 'default', 'wrap', 'slider', 'accordion', 'vertical_scroll', 'horizontal_scroll' );
	const TOOLTIPS = array( 'none', 'text', 'image', 'text_image' );

	/**
	 * Shape size limits of the form (1.x allowed 1–100).
	 */
	const SIZE_MIN = 1;
	const SIZE_MAX = 100;

	/**
	 * What an attribute without saved settings uses (edit form, Render\SwatchRenderer). Stores upgraded
	 * from 1.x keep what 1.x rendered for such attributes (square, 30 px); fresh installs use fresh().
	 *
	 * @return array
	 */
	public static function defaults() {
		if ( InstallProfile::UPGRADED !== ( new Repository() )->profile() ) {
			return self::fresh();
		}
		return array(
			'shape'         => 'square',
			'size'          => 30,
			'product_style' => 'default',
			'shop_style'    => 'default',
			'tooltip'       => 'text',
		);
	}

	/**
	 * What a new attribute starts with (add form, setup wizard, import), on every store: Rounded, 32 px.
	 *
	 * @return array
	 */
	public static function fresh() {
		return array(
			'shape'         => 'radius',
			'size'          => 32,
			'product_style' => 'default',
			'shop_style'    => 'default',
			'tooltip'       => 'text',
		);
	}

	/**
	 * Settings of an attribute.
	 *
	 * @param int $attribute_id Attribute id.
	 * @return array { shape, size, product_style, shop_style, tooltip }
	 */
	public static function get( $attribute_id ) {
		return self::for_edition( self::stored( $attribute_id ) );
	}

	/**
	 * The settings as stored (Pro values included, whatever the edition).
	 *
	 * @param int $attribute_id Attribute id.
	 * @return array
	 */
	private static function stored( $attribute_id ) {
		$stored = get_option( self::OPTION . absint( $attribute_id ) );
		$stored = is_array( $stored ) ? $stored : array();
		$map    = array(
			'shape'         => 'attr_shape',
			'size'          => 'attr_shape_size',
			'product_style' => 'product_page_show_style',
			'shop_style'    => 'shop_page_show_style',
			'tooltip'       => 'tooltip_type',
		);
		$values = self::defaults();
		foreach ( $map as $key => $legacy ) {
			if ( isset( $stored[ $legacy ] ) && '' !== $stored[ $legacy ] ) {
				$values[ $key ] = $stored[ $legacy ];
			}
		}
		return self::sanitize( $values );
	}

	/**
	 * Whether the attribute has a size of its own (Swatch Global Size fills in for the others).
	 *
	 * @param int $attribute_id Attribute id.
	 * @return bool
	 */
	public static function has_size( $attribute_id ) {
		$stored = get_option( self::OPTION . absint( $attribute_id ) );
		return is_array( $stored ) && isset( $stored['attr_shape_size'] ) && '' !== $stored['attr_shape_size'];
	}

	/**
	 * Save settings (merged into the stored option, so keys 2.0 does not know are kept).
	 *
	 * @param int   $attribute_id Attribute id.
	 * @param array $values       { shape?, size?, product_style?, shop_style?, tooltip? }.
	 * @return array The saved settings.
	 */
	public static function save( $attribute_id, array $values ) {
		$current = self::stored( $attribute_id );
		if ( ! Edition::is_pro() ) {
			// The free edition shows Pro values as their free fallback. Sending that fallback back means
			// "unchanged", so a Pro value saved earlier stays; a Pro value is never written.
			$shown = self::for_edition( $current );
			foreach ( array( 'product_style', 'shop_style', 'tooltip' ) as $key ) {
				if ( ! array_key_exists( $key, $values ) ) {
					continue;
				}
				$value = 'tooltip' === $key && 'both' === $values[ $key ] ? 'text_image' : (string) $values[ $key ];
				$free  = self::for_edition( array( $key => $value ) + $shown )[ $key ];
				if ( 'shop_style' === $key || $shown[ $key ] === $value || $free !== $value ) {
					unset( $values[ $key ] );
				}
			}
		}
		$clean  = self::sanitize( array_merge( $current, $values ) );
		$stored = get_option( self::OPTION . absint( $attribute_id ) );
		$stored = is_array( $stored ) ? $stored : array();
		$stored = array_merge(
			$stored,
			array(
				'attr_shape'              => $clean['shape'],
				'attr_shape_size'         => (string) $clean['size'],
				'product_page_show_style' => $clean['product_style'],
				'shop_page_show_style'    => $clean['shop_style'],
				'tooltip_type'            => $clean['tooltip'],
			)
		);
		update_option( self::OPTION . absint( $attribute_id ), $stored );
		return $clean;
	}

	/**
	 * Settings as this edition renders them. Free: Wrap (+N more) shows as Default, shop cards use the
	 * Default style, and Text & Image tooltips show text.
	 *
	 * @param array $values Sanitized settings.
	 * @return array
	 */
	public static function for_edition( array $values ) {
		if ( Edition::is_pro() ) {
			return $values;
		}
		$values['product_style'] = Edition::product_style( $values['product_style'] );
		$values['shop_style']    = 'default';
		$values['tooltip']       = Edition::tooltip_type( $values['tooltip'] );
		return $values;
	}

	/**
	 * Forget an attribute's settings (WooCommerce deleted it).
	 *
	 * @param int $attribute_id Attribute id.
	 */
	public static function delete( $attribute_id ) {
		delete_option( self::OPTION . absint( $attribute_id ) );
	}

	/**
	 * Clamp every value to what the storefront understands; unknown values fall back to the defaults.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function sanitize( array $values ) {
		$defaults = self::defaults();
		$pick     = static function ( $value, array $allowed, $fallback ) {
			return in_array( $value, $allowed, true ) ? $value : $fallback;
		};
		$shape    = isset( $values['shape'] ) ? (string) $values['shape'] : '';
		$size     = isset( $values['size'] ) && is_numeric( $values['size'] ) ? (int) $values['size'] : $defaults['size'];
		return array(
			// The design calls it "rounded"; 1.x stored "radius".
			'shape'         => $pick( 'rounded' === $shape ? 'radius' : $shape, self::SHAPES, $defaults['shape'] ),
			'size'          => max( self::SIZE_MIN, min( self::SIZE_MAX, $size ) ),
			'product_style' => $pick( isset( $values['product_style'] ) ? (string) $values['product_style'] : '', self::STYLES, $defaults['product_style'] ),
			'shop_style'    => $pick( isset( $values['shop_style'] ) ? (string) $values['shop_style'] : '', self::STYLES, $defaults['shop_style'] ),
			// Export files say "both"; 1.x stored "text_image".
			'tooltip'       => $pick( isset( $values['tooltip'] ) && 'both' === $values['tooltip'] ? 'text_image' : ( isset( $values['tooltip'] ) ? (string) $values['tooltip'] : '' ), self::TOOLTIPS, $defaults['tooltip'] ),
		);
	}
}
