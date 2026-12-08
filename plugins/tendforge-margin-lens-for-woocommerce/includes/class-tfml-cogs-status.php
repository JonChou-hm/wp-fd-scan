<?php
/**
 * Detects and manages the state of WooCommerce's Cost of Goods Sold feature.
 */

defined( 'ABSPATH' ) || exit;

class TFML_Cogs_Status {

	const FEATURE_OPTION = 'woocommerce_feature_cost_of_goods_sold_enabled';

	/**
	 * Whether the WooCommerce COGS feature is enabled on this site.
	 */
	public static function is_enabled(): bool {
		// FeaturesController is in WooCommerce's Internal namespace (no BC guarantee),
		// so read the documented option directly and fall back to the controller.
		$option = get_option( self::FEATURE_OPTION, null );
		if ( null !== $option ) {
			return 'yes' === $option;
		}

		try {
			$controller = wc_get_container()->get( \Automattic\WooCommerce\Internal\Features\FeaturesController::class );
			return $controller->feature_is_enabled( 'cost_of_goods_sold' );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Enable the COGS feature. Caller must check capability first.
	 */
	public static function enable(): bool {
		return update_option( self::FEATURE_OPTION, 'yes' );
	}

	/**
	 * Number of published products that have no cost defined, neither on
	 * themselves nor on any of their variations.
	 */
	public static function count_products_missing_cost(): int {
		global $wpdb;

		$count = $wpdb->get_var(
			"SELECT COUNT(*)
			 FROM {$wpdb->posts} p
			 WHERE p.post_type = 'product'
			   AND p.post_status = 'publish'
			   AND NOT EXISTS (
			       SELECT 1 FROM {$wpdb->postmeta} pm
			       WHERE pm.post_id = p.ID
			         AND pm.meta_key = '_cogs_total_value'
			         AND pm.meta_value <> ''
			   )
			   AND NOT EXISTS (
			       SELECT 1
			       FROM {$wpdb->posts} v
			       INNER JOIN {$wpdb->postmeta} vm
			           ON vm.post_id = v.ID
			          AND vm.meta_key = '_cogs_total_value'
			          AND vm.meta_value <> ''
			       WHERE v.post_parent = p.ID
			         AND v.post_type = 'product_variation'
			   )"
		);

		return (int) $count;
	}

	/**
	 * Total number of published products.
	 */
	public static function count_products(): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts}
			 WHERE post_type = 'product' AND post_status = 'publish'"
		);
	}
}
