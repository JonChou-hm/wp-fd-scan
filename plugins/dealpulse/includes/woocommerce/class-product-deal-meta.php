<?php
/**
 * Stores which deal discount is applied on a product (single winner by priority).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product post meta for active deal discount attribution.
 */
class WPEXT_Dealpulse_Product_Deal_Meta {

	/** @var string */
	const META_DEAL_ID = '_wpext_dealpulse_discount_deal_id';

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		add_action( 'wpext_dealpulse_after_deal_finished', array( __CLASS__, 'on_deal_finished' ), 10, 1 );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return bool
	 */
	public static function deal_has_product_discount( $deal ) {
		if ( ! is_array( $deal ) ) {
			return false;
		}

		$discount = $deal['settings']['discount'] ?? array();
		if ( class_exists( 'WPEXT_Dealpulse_Discount_Module' ) ) {
			$discount = WPEXT_Dealpulse_Discount_Module::normalize_discount_settings( $discount );
		}
		if ( ! class_exists( 'WPEXT_Dealpulse_Discount_Module' ) || ! WPEXT_Dealpulse_Discount_Module::is_discount_enabled( $discount ) ) {
			return false;
		}

		/** This filter is documented in includes/woocommerce/class-discount-module.php */
		if ( apply_filters( 'wpext_dealpulse_skip_product_discount', false, $deal ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Record winning deal on product (only one deal id per product).
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $deal   Winning deal.
	 * @return void
	 */
	public static function stamp_product( $product_id, $deal ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 || ! self::deal_has_product_discount( $deal ) ) {
			return;
		}

		$deal_id = (int) ( $deal['id'] ?? 0 );
		if ( $deal_id <= 0 ) {
			return;
		}

		$existing = (int) get_post_meta( $product_id, self::META_DEAL_ID, true );
		if ( $existing === $deal_id ) {
			return;
		}

		update_post_meta( $product_id, self::META_DEAL_ID, $deal_id );
	}

	/**
	 * Remove deal meta when product no longer receives a discount.
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	public static function clear_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return;
		}

		delete_post_meta( $product_id, self::META_DEAL_ID );
	}

	/**
	 * Remove meta from all products tagged with a deal.
	 *
	 * @param int $deal_id Deal id.
	 * @return void
	 */
	public static function clear_deal( $deal_id ) {
		$deal_id = absint( $deal_id );
		if ( $deal_id <= 0 ) {
			return;
		}

		// Remove this deal's meta from every product (also clears the meta cache).
		delete_metadata( 'post', 0, self::META_DEAL_ID, (string) $deal_id, true );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return void
	 */
	public static function on_deal_finished( $deal ) {
		$deal_id = (int) ( $deal['id'] ?? 0 );
		if ( $deal_id <= 0 ) {
			return;
		}

		self::clear_deal( $deal_id );
	}

	/**
	 * Count products currently tagged with a deal discount.
	 *
	 * @param int|null $deal_id Optional deal filter.
	 * @return int
	 */
	public static function count_tagged_products( $deal_id = null ) {
		global $wpdb;

		if ( null !== $deal_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(DISTINCT post_id) FROM %i WHERE meta_key = %s AND meta_value = %s",
				$wpdb->postmeta,
					self::META_DEAL_ID,
					(string) absint( $deal_id )
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM %i WHERE meta_key = %s AND meta_value != ''",
				$wpdb->postmeta,
				self::META_DEAL_ID
			)
		);
	}

	/**
	 * List products currently tagged with a deal discount.
	 *
	 * @param int|null $deal_id Optional deal filter.
	 * @param int      $limit       Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_tagged_products( $deal_id = null, $limit = 100 ) {
		global $wpdb;

		$limit = max( 1, min( 500, absint( $limit ) ) );

		if ( null !== $deal_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id AS product_id, meta_value AS deal_id
					FROM %i
					WHERE meta_key = %s AND meta_value = %s
					ORDER BY post_id DESC
					LIMIT %d",
				$wpdb->postmeta,
					self::META_DEAL_ID,
					(string) absint( $deal_id ),
					$limit
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id AS product_id, meta_value AS deal_id
					FROM %i
					WHERE meta_key = %s AND meta_value != ''
					ORDER BY post_id DESC
					LIMIT %d",
				$wpdb->postmeta,
					self::META_DEAL_ID,
					$limit
				),
				ARRAY_A
			);
		}

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$products = array();
		foreach ( $rows as $row ) {
			$product_id  = (int) ( $row['product_id'] ?? 0 );
			$deal_id = (int) ( $row['deal_id'] ?? 0 );
			if ( $product_id <= 0 ) {
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			$products[] = array(
				'id'          => $product_id,
				'name'        => $product->get_name(),
				'sku'         => (string) $product->get_sku(),
				'price_html'  => $product->get_price_html(),
				'price_plain' => wp_strip_all_tags( $product->get_price_html() ),
				'deal_id' => $deal_id,
				'edit_url'    => get_edit_post_link( $product_id, 'raw' ),
				'view_url'    => get_permalink( $product_id ),
			);
		}

		return $products;
	}
}
