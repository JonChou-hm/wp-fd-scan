<?php
/**
 * Product Duplicator.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Duplicator', false ) ) {

/**
 * Class Duplicator
 */
class Duplicator {

	/**
	 * Duplicate one or more products.
	 *
	 * @param array $product_ids Product IDs.
	 * @return array
	 */
	public static function duplicate( $product_ids ) {
		$duplicated = array();

		if ( ! class_exists( 'WC_Admin_Duplicate_Product' ) ) {
			if ( defined( 'WC_ABSPATH' ) && file_exists( WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php' ) ) {
				require_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
			}
		}

		if ( ! class_exists( 'WC_Admin_Duplicate_Product' ) ) {
			return array(
				'success' => false,
				'count'   => 0,
				'message' => __( 'WooCommerce duplicate product component is not available.', 'bajbulk-catalog-editor' ),
			);
		}

		$admin_dup = new \WC_Admin_Duplicate_Product();

		foreach ( (array) $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			$clone = $admin_dup->product_duplicate( $product );
			if ( $clone ) {
				$duplicated[] = $clone->get_id();
			}
		}

		return array(
			'success'    => true,
			'count'      => count( $duplicated ),
			'cloned_ids' => $duplicated,
			'message'    => sprintf(
				/* translators: %d: number of cloned products */
				__( '%d products duplicated successfully.', 'bajbulk-catalog-editor' ),
				count( $duplicated )
			),
		);
	}
}
}
