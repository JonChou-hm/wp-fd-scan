<?php
/**
 * Which product taxonomies and snapshot limits the shopping assistant may use.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Catalog_Visibility
 */
class Kinedio_Catalog_Visibility {

	const OPTION_EXCLUDED                = 'kinedio_excluded_taxonomies';
	const OPTION_SNAPSHOT_MAX_CATEGORIES = 'kinedio_snapshot_max_categories';
	const OPTION_SNAPSHOT_MAX_TAGS       = 'kinedio_snapshot_max_tags';
	const OPTION_SNAPSHOT_MAX_ATTR_TERMS = 'kinedio_snapshot_max_attr_terms';
	const OPTION_SNAPSHOT_MAX_CUSTOM     = 'kinedio_snapshot_max_custom_tax_terms';

	const DEFAULT_SNAPSHOT_MAX_CATEGORIES = 80;
	const DEFAULT_SNAPSHOT_MAX_TAGS       = 80;
	const DEFAULT_SNAPSHOT_MAX_ATTR_TERMS = 30;
	const DEFAULT_SNAPSHOT_MAX_CUSTOM     = 80;

	/**
	 * Whether a product may be surfaced to the shopping assistant (recommended, detailed, carded).
	 *
	 * Single source of truth shared by the catalog tools and the card hydration so a product can
	 * never be described/recommended while its storefront card is silently dropped (or vice versa).
	 * Excludes "hidden" products (catalog_visibility = hidden), password-protected products for
	 * non-editors, and out-of-stock products when the store hides them.
	 *
	 * Outside catalog-only mode, also requires a sellable offer: the product must be purchasable
	 * and have a price set (empty price = excluded). Variable parents need at least one purchasable
	 * variation with a price. In catalog-only mode, products without prices remain eligible so
	 * browse-only stores can still surface them.
	 *
	 * @param WC_Product|mixed $product    Product object.
	 * @param int              $product_id Parent product ID.
	 * @return bool
	 */
	public static function is_product_eligible_for_chat( $product, $product_id ) {
		if ( ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}
		$product_id = absint( $product_id );
		if ( ! $product_id || 'publish' !== get_post_status( $product_id ) ) {
			return false;
		}
		if ( 'hidden' === $product->get_catalog_visibility() ) {
			return false;
		}
		$post = get_post( $product_id );
		if ( $post instanceof WP_Post && '' !== (string) $post->post_password && ! current_user_can( 'edit_post', $product_id ) ) {
			return false;
		}
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items', 'no' ) && ! $product->is_in_stock() ) {
			return false;
		}

		// Catalog-only: allow products without prices (browse / offline sales).
		if ( class_exists( 'Kinedio_Catalog_Config' ) && Kinedio_Catalog_Config::is_catalog_only_mode() ) {
			return true;
		}

		return self::has_sellable_offer( $product );
	}

	/**
	 * Whether the product has at least one purchasable offer with a price set.
	 *
	 * Empty price (not set) is excluded; price "0" (free) is allowed when purchasable.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	private static function has_sellable_offer( WC_Product $product ) {
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $vid ) {
				$variation = wc_get_product( (int) $vid );
				if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
					continue;
				}
				if ( ! $variation->is_purchasable() ) {
					continue;
				}
				if ( self::has_price_set( $variation ) ) {
					return true;
				}
			}
			return false;
		}

		return $product->is_purchasable() && self::has_price_set( $product );
	}

	/**
	 * Whether WooCommerce has a price value set (including free "0").
	 *
	 * @param WC_Product $product Product or variation.
	 * @return bool
	 */
	private static function has_price_set( WC_Product $product ) {
		$price = $product->get_price();
		return null !== $price && '' !== $price;
	}

	/**
	 * WooCommerce/system taxonomies never exposed to the assistant (not configurable).
	 *
	 * @return string[]
	 */
	public static function system_excluded_taxonomies() {
		$list = array(
			'product_type',
			'product_visibility',
			'product_shipping_class',
			'pos_product_visibility',
		);
		return array_map( 'sanitize_key', (array) apply_filters( 'kinedio_catalog_visibility_system_exclude', $list ) );
	}

	/**
	 * Slugs the store owner excluded via admin (denylist).
	 *
	 * @return string[]
	 */
	public static function get_admin_excluded_taxonomies() {
		$raw = get_option( self::OPTION_EXCLUDED, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $tax ) {
			$tax = sanitize_key( (string) $tax );
			if ( '' !== $tax ) {
				$out[] = $tax;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether the assistant may use this taxonomy in snapshot, search, and discovery tools.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return bool
	 */
	public static function is_taxonomy_allowed( $taxonomy ) {
		$taxonomy = sanitize_key( (string) $taxonomy );
		if ( '' === $taxonomy ) {
			return false;
		}
		if ( in_array( $taxonomy, self::system_excluded_taxonomies(), true ) ) {
			return false;
		}
		if ( ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( 'product', $taxonomy ) ) {
			return false;
		}
		if ( in_array( $taxonomy, self::get_admin_excluded_taxonomies(), true ) ) {
			return false;
		}
		return (bool) apply_filters( 'kinedio_catalog_visibility_taxonomy_allowed', true, $taxonomy );
	}

	/**
	 * Product taxonomies the assistant may query (subset of discoverable).
	 *
	 * @return string[]
	 */
	public static function allowed_product_taxonomies() {
		$out = array();
		foreach ( self::discover_product_taxonomy_slugs() as $tax ) {
			if ( self::is_taxonomy_allowed( $tax ) ) {
				$out[] = $tax;
			}
		}
		return $out;
	}

	/**
	 * All product-linked taxonomy slugs for admin UI and save (includes currently excluded).
	 *
	 * @return string[]
	 */
	public static function discover_product_taxonomy_slugs() {
		$slugs = array( 'product_cat', 'product_tag' );

		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( wc_get_attribute_taxonomies() as $attr ) {
				$tax = wc_attribute_taxonomy_name( $attr->attribute_name );
				if ( taxonomy_exists( $tax ) ) {
					$slugs[] = $tax;
				}
			}
		}

		foreach ( get_object_taxonomies( 'product', 'names' ) as $tax ) {
			$tax = sanitize_key( (string) $tax );
			if ( '' === $tax || in_array( $tax, $slugs, true ) ) {
				continue;
			}
			if ( in_array( $tax, self::system_excluded_taxonomies(), true ) ) {
				continue;
			}
			if ( 0 === strpos( $tax, 'pa_' ) ) {
				continue;
			}
			$slugs[] = $tax;
		}

		$slugs = array_values( array_unique( array_map( 'sanitize_key', $slugs ) ) );
		return (array) apply_filters( 'kinedio_catalog_visibility_discover_taxonomies', $slugs );
	}

	/**
	 * Taxonomies grouped for the admin settings UI.
	 *
	 * @return array<string, array<int, array{slug:string,label:string,term_count:int,public:bool}>>
	 */
	public static function discover_grouped_for_admin() {
		$brand_slugs = array_map( 'sanitize_key', (array) apply_filters( 'kinedio_catalog_visibility_brand_taxonomies', array( 'product_brand', 'pwb-brand', 'yith_product_brand' ) ) );

		$groups = array(
			'categories_tags' => array(),
			'brand'           => array(),
			'attributes'      => array(),
			'other'           => array(),
		);

		foreach ( self::discover_product_taxonomy_slugs() as $slug ) {
			$row = self::admin_row_for_taxonomy( $slug );
			if ( null === $row ) {
				continue;
			}
			if ( in_array( $slug, array( 'product_cat', 'product_tag' ), true ) ) {
				$groups['categories_tags'][] = $row;
			} elseif ( in_array( $slug, $brand_slugs, true ) ) {
				$groups['brand'][] = $row;
			} elseif ( 0 === strpos( $slug, 'pa_' ) ) {
				$groups['attributes'][] = $row;
			} else {
				$groups['other'][] = $row;
			}
		}

		return $groups;
	}

	/**
	 * Build an admin row for one product taxonomy.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return array{slug:string,label:string,term_count:int,public:bool}|null
	 */
	private static function admin_row_for_taxonomy( $taxonomy ) {
		$taxonomy = sanitize_key( (string) $taxonomy );
		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return null;
		}
		$obj   = get_taxonomy( $taxonomy );
		$label = $obj && ! empty( $obj->labels->singular_name ) ? (string) $obj->labels->singular_name : $taxonomy;
		$count = 0;
		if ( function_exists( 'wp_count_terms' ) ) {
			$c = wp_count_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);
			if ( ! is_wp_error( $c ) ) {
				$count = (int) $c;
			}
		}
		$public = self::is_taxonomy_publicly_viewable( $taxonomy );
		return array(
			'slug'       => $taxonomy,
			'label'      => $label,
			'term_count' => $count,
			'public'     => $public,
		);
	}

	/**
	 * Whether a product taxonomy is publicly viewable on the storefront.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return bool
	 */
	public static function is_taxonomy_publicly_viewable( $taxonomy ) {
		if ( function_exists( 'is_taxonomy_viewable' ) ) {
			return (bool) is_taxonomy_viewable( $taxonomy );
		}
		$obj = get_taxonomy( $taxonomy );
		return $obj && ! empty( $obj->public );
	}

	/**
	 * Snapshot term cap for a bucket (admin option + filter fallback).
	 *
	 * @param string $kind categories|tags|attr|custom.
	 * @return int
	 */
	public static function snapshot_limit( $kind ) {
		$kind = sanitize_key( (string) $kind );
		$map  = array(
			'categories' => array( self::OPTION_SNAPSHOT_MAX_CATEGORIES, self::DEFAULT_SNAPSHOT_MAX_CATEGORIES, 'kinedio_snapshot_max_categories', 10, 200 ),
			'tags'       => array( self::OPTION_SNAPSHOT_MAX_TAGS, self::DEFAULT_SNAPSHOT_MAX_TAGS, 'kinedio_snapshot_max_tags', 10, 200 ),
			'attr'       => array( self::OPTION_SNAPSHOT_MAX_ATTR_TERMS, self::DEFAULT_SNAPSHOT_MAX_ATTR_TERMS, 'kinedio_snapshot_max_attr_terms', 5, 100 ),
			'custom'     => array( self::OPTION_SNAPSHOT_MAX_CUSTOM, self::DEFAULT_SNAPSHOT_MAX_CUSTOM, 'kinedio_snapshot_max_custom_tax_terms', 10, 200 ),
		);
		if ( ! isset( $map[ $kind ] ) ) {
			return 80;
		}
		list( $option, $default, $filter, $min, $max ) = $map[ $kind ];
		$v = (int) get_option( $option, $default );
		$v = max( $min, min( $max, $v ) );
		// $filter is one of the hard-coded kinedio_-prefixed names defined in $map above (no user input).
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		return (int) apply_filters( $filter, $v );
	}

	/**
	 * Sanitize excluded list from admin POST (included checkboxes).
	 *
	 * @param mixed $included_raw Posted kinedio_taxonomy_include[] values.
	 * @return string[] Excluded taxonomy slugs.
	 */
	public static function sanitize_excluded_from_included_post( $included_raw ) {
		$all      = self::discover_product_taxonomy_slugs();
		$included = array();
		if ( is_array( $included_raw ) ) {
			foreach ( $included_raw as $tax ) {
				$tax = sanitize_key( (string) $tax );
				if ( '' !== $tax && in_array( $tax, $all, true ) ) {
					$included[] = $tax;
				}
			}
		}
		$included = array_values( array_unique( $included ) );
		$excluded = array_values( array_diff( $all, $included ) );
		return $excluded;
	}

	/**
	 * Sanitize the snapshot max-categories admin option.
	 *
	 * @param mixed $value Raw option value.
	 * @return int
	 */
	public static function sanitize_snapshot_limit_categories( $value ) {
		return max( 10, min( 200, absint( $value ) ) );
	}

	/**
	 * Sanitize the snapshot max-tags admin option.
	 *
	 * @param mixed $value Raw option value.
	 * @return int
	 */
	public static function sanitize_snapshot_limit_tags( $value ) {
		return max( 10, min( 200, absint( $value ) ) );
	}

	/**
	 * Sanitize the snapshot max-attribute-terms admin option.
	 *
	 * @param mixed $value Raw option value.
	 * @return int
	 */
	public static function sanitize_snapshot_limit_attr( $value ) {
		return max( 5, min( 100, absint( $value ) ) );
	}

	/**
	 * Sanitize the snapshot max-custom-taxonomy-terms admin option.
	 *
	 * @param mixed $value Raw option value.
	 * @return int
	 */
	public static function sanitize_snapshot_limit_custom( $value ) {
		return max( 10, min( 200, absint( $value ) ) );
	}
}
