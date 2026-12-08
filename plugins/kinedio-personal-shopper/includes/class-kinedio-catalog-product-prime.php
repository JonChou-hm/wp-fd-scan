<?php
/**
 * Batch prime WordPress post caches before loading WC_Product objects from ID lists.
 *
 * Used after WP_Query with fields=ids so wc_get_product() avoids N+1 post/meta reads.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Catalog_Product_Prime
 */
class Kinedio_Catalog_Product_Prime {

	/**
	 * Prime post, term, and meta caches for a list of product IDs.
	 *
	 * @param int[] $product_ids Product post IDs (parent products).
	 * @return void
	 */
	public static function prime_by_ids( array $product_ids ) {
		$product_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $product_ids ),
					static function ( $id ) {
						return $id > 0;
					}
				)
			)
		);

		if ( empty( $product_ids ) || ! function_exists( '_prime_post_caches' ) ) {
			return;
		}

		_prime_post_caches( $product_ids, true, true );
	}
}
