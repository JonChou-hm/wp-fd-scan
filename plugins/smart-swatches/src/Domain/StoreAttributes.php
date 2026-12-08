<?php
/**
 * The store's global product attributes, as the 2.0 admin and the card resolver see them.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Global attributes.
 */
final class StoreAttributes {

	/**
	 * Swatch types that show colours or images: cards prefer these (prototype: Colour and Material).
	 */
	const VISUAL_TYPES = array( 'color', 'image', 'img_with_label' );

	/**
	 * Attributes in WooCommerce order (by slug).
	 *
	 * @param bool $with_counts Include term counts (one query per attribute).
	 * @return array[] { id, name, slug, taxonomy, type, terms? }
	 */
	public static function all( $with_counts = false ) {
		$out = array();
		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );
			$item     = array(
				'id'       => (int) $attribute->attribute_id,
				'name'     => $attribute->attribute_label ? $attribute->attribute_label : $attribute->attribute_name,
				'slug'     => $attribute->attribute_name,
				'taxonomy' => $taxonomy,
				'type'     => $attribute->attribute_type ? $attribute->attribute_type : 'select',
			);
			if ( $with_counts ) {
				$count         = taxonomy_exists( $taxonomy ) ? wp_count_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => false,
					)
				) : 0;
				$item['terms'] = is_wp_error( $count ) ? 0 : (int) $count;
			}
			$out[] = $item;
		}
		return $out;
	}
}
