<?php
/**
 * Card permalink with attribute query parameters valid for WooCommerce variable products.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Product_Card_Url
 */
class Kinedio_Product_Card_Url {

	/**
	 * Keep only taxonomy => slug pairs valid for this variable product's variation attributes.
	 *
	 * @param int   $product_id Product parent id.
	 * @param array $requested  Map of taxonomy => term slug (e.g. pa_color => blue).
	 * @return array<string,string> Taxonomy => matched WooCommerce slug.
	 */
	public static function filter_requested_for_product( $product_id, array $requested ) {
		$product_id = absint( $product_id );
		$out        = array();
		if ( $product_id <= 0 || empty( $requested ) ) {
			return $out;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return $out;
		}

		/**
		 * Variable product instance.
		 *
		 * @var WC_Product_Variable $product
		 */
		$variation_attrs = $product->get_variation_attributes();
		if ( empty( $variation_attrs ) || ! is_array( $variation_attrs ) ) {
			return $out;
		}

		foreach ( $requested as $taxonomy => $slug ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$slug_in  = sanitize_title( (string) $slug );
			if ( '' === $taxonomy || '' === $slug_in ) {
				continue;
			}
			if ( ! isset( $variation_attrs[ $taxonomy ] ) ) {
				continue;
			}
			$allowed = (array) $variation_attrs[ $taxonomy ];
			$matched = '';
			foreach ( $allowed as $a ) {
				if ( sanitize_title( (string) $a ) === $slug_in ) {
					$matched = (string) $a;
					break;
				}
			}
			if ( '' !== $matched ) {
				$out[ $taxonomy ] = $matched;
			}
		}

		return $out;
	}

	/**
	 * Return the product URL with attribute_* query args only for pairs allowed by the variations.
	 *
	 * @param int   $product_id Product parent id.
	 * @param array $requested  Map of taxonomy => term slug (e.g. pa_color => blue).
	 * @return string
	 */
	public static function build_url( $product_id, array $requested ) {
		$product_id = absint( $product_id );
		$base       = Kinedio_I18n::provider()->get_product_permalink( $product_id );
		if ( $product_id <= 0 ) {
			return $base;
		}

		$filtered = self::filter_requested_for_product( $product_id, $requested );
		if ( empty( $filtered ) ) {
			return $base;
		}

		$query_args = array();
		foreach ( $filtered as $taxonomy => $matched ) {
			$query_args[ 'attribute_' . sanitize_key( (string) $taxonomy ) ] = $matched;
		}

		return add_query_arg( $query_args, $base );
	}
}
