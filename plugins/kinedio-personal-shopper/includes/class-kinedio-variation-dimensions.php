<?php
/**
 * Compact summary of variable-product dimensions, derived from real purchasable variations.
 *
 * Shared by search_catalog and get_product_recommendations so the model can spot, on the
 * first turn, which dimensions it must ask about before add_to_cart — without having to
 * batch get_product_details for every product in the result set.
 *
 * WooCommerce "Any" variations store an empty slug per taxonomy; those map to all terms
 * selected on the parent product attribute (same options as the storefront dropdowns).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Variation_Dimensions
 */
class Kinedio_Variation_Dimensions {

	/**
	 * Dimensions the shopper must choose for the given variable product.
	 *
	 * Returns only taxonomies with more than one distinct value across purchasable variations.
	 * Single-value taxonomies (e.g. one-size) are omitted: there is nothing to ask about.
	 *
	 * @param WC_Product|null $product Product (variable expected).
	 * @return array<int,array{taxonomy:string,label:string,options_count:int}>
	 */
	public static function compact_summary( $product ) {
		if ( ! $product instanceof WC_Product_Variable ) {
			return array();
		}

		$by_tax = self::collect_options_by_taxonomy( $product );
		$out    = array();
		foreach ( $by_tax as $taxonomy => $slug_map ) {
			$count = count( $slug_map );
			if ( $count < 2 ) {
				continue;
			}
			$out[] = array(
				'taxonomy'      => $taxonomy,
				'label'         => (string) wc_attribute_label( $taxonomy ),
				'options_count' => $count,
			);
		}

		return $out;
	}

	/**
	 * Full option lists per taxonomy (for get_product_details variation_attributes_summary).
	 *
	 * @param WC_Product_Variable $parent_product Variable parent.
	 * @return array<int,array<string,mixed>>
	 */
	public static function attributes_summary( WC_Product_Variable $parent_product ) {
		$by_tax = self::collect_options_by_taxonomy( $parent_product );
		$out    = array();

		foreach ( $by_tax as $taxonomy => $slug_map ) {
			$slugs = array_keys( $slug_map );
			if ( count( $slugs ) < 2 ) {
				continue;
			}
			sort( $slugs );
			$labels = array();
			foreach ( $slugs as $slug ) {
				$labels[ $slug ] = self::attribute_option_label( $taxonomy, $slug );
			}
			$out[] = array(
				'taxonomy'      => $taxonomy,
				'label'         => (string) wc_attribute_label( $taxonomy ),
				'options'       => $slugs,
				'option_labels' => $labels,
			);
		}

		return $out;
	}

	/**
	 * Transient name prefix for per-product cached options.
	 */
	const CACHE_PREFIX = 'kinedio_var_dims_';

	/**
	 * Union of purchasable option slugs per taxonomy, with per-product caching.
	 *
	 * Same invalidation pattern as WooCommerce variation price transients: the cached value
	 * embeds WC_Cache_Helper::get_transient_version( 'product' ), which WooCommerce bumps in
	 * wc_delete_product_transients() on every product/variation save and stock change. A stale
	 * version means the entry is recomputed, so no custom invalidation hooks are needed.
	 *
	 * Walking every variation with wc_get_product() is expensive (a 12-result search page of
	 * variable products with 30-50 variations each can trigger hundreds of product reads), so
	 * search_catalog / get_product_recommendations must never pay that cost twice.
	 *
	 * @param WC_Product_Variable $parent_product Variable parent.
	 * @return array<string,array<string,bool>> Taxonomy => slug => true.
	 */
	public static function collect_options_by_taxonomy( WC_Product_Variable $parent_product ) {
		$ttl = (int) apply_filters( 'kinedio_variation_dimensions_cache_ttl', WEEK_IN_SECONDS );
		if ( $ttl <= 0 || ! class_exists( 'WC_Cache_Helper' ) ) {
			return self::compute_options_by_taxonomy( $parent_product );
		}

		$version = (string) WC_Cache_Helper::get_transient_version( 'product' );
		$key     = self::CACHE_PREFIX . (int) $parent_product->get_id();

		$cached = get_transient( $key );
		if ( is_array( $cached )
			&& isset( $cached['version'], $cached['options'] )
			&& $cached['version'] === $version
			&& is_array( $cached['options'] ) ) {
			return $cached['options'];
		}

		$options = self::compute_options_by_taxonomy( $parent_product );
		set_transient(
			$key,
			array(
				'version' => $version,
				'options' => $options,
			),
			$ttl
		);

		return $options;
	}

	/**
	 * Uncached computation: iterate purchasable variations (explicit slugs + "Any" → parent terms).
	 *
	 * @param WC_Product_Variable $parent_product Variable parent.
	 * @return array<string,array<string,bool>> Taxonomy => slug => true.
	 */
	private static function compute_options_by_taxonomy( WC_Product_Variable $parent_product ) {
		$parent_allowed = $parent_product->get_variation_attributes();
		if ( ! is_array( $parent_allowed ) ) {
			$parent_allowed = array();
		}

		$by_tax = array();

		foreach ( $parent_product->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			if ( ! $v || ! $v->is_type( 'variation' ) || ! $v->is_purchasable() ) {
				continue;
			}
			$var_attrs = $v->get_attributes();
			if ( ! is_array( $var_attrs ) ) {
				$var_attrs = array();
			}

			if ( ! empty( $parent_allowed ) ) {
				foreach ( $parent_allowed as $taxonomy => $allowed_slugs ) {
					$taxonomy = (string) $taxonomy;
					if ( '' === $taxonomy ) {
						continue;
					}
					if ( ! isset( $by_tax[ $taxonomy ] ) ) {
						$by_tax[ $taxonomy ] = array();
					}
					$var_slug = self::variation_attribute_slug( $var_attrs, $taxonomy );
					if ( '' === $var_slug ) {
						self::merge_parent_option_slugs( $by_tax[ $taxonomy ], $allowed_slugs );
					} else {
						$by_tax[ $taxonomy ][ $var_slug ] = true;
					}
				}
				continue;
			}

			// Fallback when parent has no variation attribute map: explicit slugs only.
			foreach ( $var_attrs as $taxonomy => $slug ) {
				$taxonomy = self::normalize_attribute_taxonomy( (string) $taxonomy );
				$slug     = sanitize_title( (string) $slug );
				if ( '' === $taxonomy || '' === $slug ) {
					continue;
				}
				if ( ! isset( $by_tax[ $taxonomy ] ) ) {
					$by_tax[ $taxonomy ] = array();
				}
				$by_tax[ $taxonomy ][ $slug ] = true;
			}
		}

		return $by_tax;
	}

	/**
	 * Slug set on a variation row for one taxonomy (empty = WooCommerce "Any").
	 *
	 * @param array<string,string> $var_attrs Variation get_attributes().
	 * @param string               $taxonomy  pa_* taxonomy.
	 * @return string Sanitized slug or '' for Any.
	 */
	private static function variation_attribute_slug( array $var_attrs, $taxonomy ) {
		$taxonomy = self::normalize_attribute_taxonomy( $taxonomy );
		if ( '' === $taxonomy ) {
			return '';
		}
		if ( array_key_exists( $taxonomy, $var_attrs ) ) {
			return sanitize_title( (string) $var_attrs[ $taxonomy ] );
		}
		$key = 'attribute_' . $taxonomy;
		if ( array_key_exists( $key, $var_attrs ) ) {
			return sanitize_title( (string) $var_attrs[ $key ] );
		}
		return '';
	}

	/**
	 * Normalize a raw attribute taxonomy key to a pa_* slug.
	 *
	 * @param string $taxonomy Raw attribute key from WC.
	 * @return string pa_* taxonomy slug.
	 */
	private static function normalize_attribute_taxonomy( $taxonomy ) {
		$taxonomy = sanitize_key( (string) $taxonomy );
		if ( '' === $taxonomy ) {
			return '';
		}
		if ( 0 === strpos( $taxonomy, 'attribute_' ) ) {
			$taxonomy = substr( $taxonomy, strlen( 'attribute_' ) );
		} elseif ( 0 !== strpos( $taxonomy, 'pa_' ) ) {
			$taxonomy = 'pa_' . $taxonomy;
		}
		return $taxonomy;
	}

	/**
	 * Merge parent variation option slugs into the slug map.
	 *
	 * @param array<string,bool> $into          Slug map to merge into.
	 * @param array<int,string>  $allowed_slugs Parent get_variation_attributes() row.
	 * @return void
	 */
	private static function merge_parent_option_slugs( array &$into, $allowed_slugs ) {
		if ( ! is_array( $allowed_slugs ) ) {
			return;
		}
		foreach ( $allowed_slugs as $slug ) {
			$slug = sanitize_title( (string) $slug );
			if ( '' !== $slug ) {
				$into[ $slug ] = true;
			}
		}
	}

	/**
	 * Human-readable option label for a global attribute term slug.
	 *
	 * @param string $taxonomy Attribute taxonomy (e.g. pa_colore).
	 * @param string $slug     Term slug.
	 * @return string
	 */
	public static function attribute_option_label( $taxonomy, $slug ) {
		$taxonomy = (string) $taxonomy;
		$slug     = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return '';
		}
		if ( 0 === strpos( $taxonomy, 'pa_' ) && taxonomy_exists( $taxonomy ) ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term && ! is_wp_error( $term ) && ! empty( $term->name ) ) {
				return (string) $term->name;
			}
		}
		return $slug;
	}
}
