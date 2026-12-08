<?php
/**
 * Build the variation attribute map for WC()->cart->add_to_cart().
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Variation_Cart_Attributes
 */
class Kinedio_Variation_Cart_Attributes {

	/**
	 * Attribute map for WC()->cart->add_to_cart( $parent_id, $qty, $variation_id, $map ).
	 *
	 * Uses slugs stored on the variation row when present. When the row uses WooCommerce "Any"
	 * (empty slugs), falls back to $taxonomy_slugs (e.g. from resolve_variation in the same turn).
	 *
	 * @param WC_Product_Variation $variation      Variation product.
	 * @param array<string,string> $taxonomy_slugs pa_* taxonomy => term slug.
	 * @return array<string,string> attribute_* keys => slugs.
	 */
	public static function build_for_cart( WC_Product_Variation $variation, array $taxonomy_slugs = array() ) {
		$map       = array();
		$var_attrs = $variation->get_variation_attributes();
		if ( is_array( $var_attrs ) ) {
			foreach ( $var_attrs as $tax_name => $term_slug ) {
				$slug = sanitize_title( (string) $term_slug );
				if ( '' === $slug ) {
					continue;
				}
				$map[ self::wc_attribute_key( (string) $tax_name ) ] = $slug;
			}
		}

		if ( ! empty( $map ) || empty( $taxonomy_slugs ) ) {
			return $map;
		}

		$parent_id = (int) $variation->get_parent_id();
		$parent    = $parent_id > 0 ? wc_get_product( $parent_id ) : null;
		$allowed   = ( $parent instanceof WC_Product_Variable ) ? $parent->get_variation_attributes() : array();

		foreach ( $taxonomy_slugs as $tax => $slug ) {
			$tax  = sanitize_key( (string) $tax );
			$slug = sanitize_title( (string) $slug );
			if ( '' === $tax || '' === $slug ) {
				continue;
			}
			if ( ! self::slug_allowed_on_parent( $tax, $slug, $allowed ) ) {
				continue;
			}
			$map[ self::wc_attribute_key( $tax ) ] = $slug;
		}

		return $map;
	}

	/**
	 * Whether a variation slug is allowed on the parent product.
	 *
	 * @param string              $taxonomy pa_* slug.
	 * @param string              $slug     Term slug.
	 * @param array<string,array> $allowed  Parent get_variation_attributes().
	 * @return bool
	 */
	private static function slug_allowed_on_parent( $taxonomy, $slug, array $allowed ) {
		if ( empty( $allowed ) || ! isset( $allowed[ $taxonomy ] ) ) {
			return true;
		}
		foreach ( (array) $allowed[ $taxonomy ] as $candidate ) {
			if ( sanitize_title( (string) $candidate ) === $slug ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build the WooCommerce attribute_* cart key for a taxonomy.
	 *
	 * @param string $taxonomy Raw attribute key from a variation row.
	 * @return string attribute_* key for the cart.
	 */
	private static function wc_attribute_key( $taxonomy ) {
		$taxonomy = sanitize_key( $taxonomy );
		if ( 0 === strpos( $taxonomy, 'attribute_' ) ) {
			return $taxonomy;
		}
		if ( 0 === strpos( $taxonomy, 'pa_' ) ) {
			return 'attribute_' . $taxonomy;
		}
		return 'attribute_pa_' . $taxonomy;
	}
}
