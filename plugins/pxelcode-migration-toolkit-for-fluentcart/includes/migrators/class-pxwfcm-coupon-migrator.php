<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrates WooCommerce coupons (shop_coupon posts) into fct_coupons.
 * Note: WooCommerce's per-product vs cart-wide `fixed_product` distinction
 * doesn't exist in FluentCart's coupon model, so both fixed types map to
 * FluentCart's single `fixed` type — verify per-product fixed coupons after migration.
 */
class PXWFCM_Coupon_Migrator extends PXWFCM_Migrator_Base {

	public function key() {
		return 'coupon';
	}

	public function total() {
		$counts = wp_count_posts( 'shop_coupon' );
		return (int) ( $counts->publish + $counts->draft );
	}

	public function process_batch( $offset, $batch_size ) {
		$result = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );

		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => $batch_size,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);

		foreach ( $ids as $wc_id ) {
			try {
				if ( PXWFCM_Helper::get_mapped_id( 'coupon', $wc_id ) ) {
					$result['skipped']++;
					continue;
				}
				$coupon = new WC_Coupon( $wc_id );

				$type_map = array(
					'percent'      => 'percentage',
					'fixed_cart'   => 'fixed',
					'fixed_product' => 'fixed',
				);
				$type = isset( $type_map[ $coupon->get_discount_type() ] ) ? $type_map[ $coupon->get_discount_type() ] : 'fixed';

				$included = array_map(
					function ( $pid ) {
						return PXWFCM_Helper::get_mapped_id( 'product', $pid );
					},
					$coupon->get_product_ids()
				);
				$excluded = array_map(
					function ( $pid ) {
						return PXWFCM_Helper::get_mapped_id( 'product', $pid );
					},
					$coupon->get_excluded_product_ids()
				);

				$conditions = array(
					'included_products' => array_values( array_filter( $included ) ),
					'excluded_products' => array_values( array_filter( $excluded ) ),
					'min_amount'        => $coupon->get_minimum_amount(),
					'applies_to'        => 'all', // WC coupons apply to renewals same as first payment by default
				);

				$table = PXWFCM_Helper::table( 'coupons' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$fc_id = PXWFCM_Writer::db_insert(
					$table,
					array(
						'title'            => $coupon->get_code(),
						'code'             => $coupon->get_code(),
						'type'             => $type,
						'conditions'       => wp_json_encode( $conditions ),
						'amount'           => (float) $coupon->get_amount(),
						'use_count'        => (int) $coupon->get_usage_count(),
						'status'           => ( 'publish' === get_post_status( $wc_id ) ) ? 'active' : 'disabled',
						'notes'            => $coupon->get_description(),
						'stackable'        => 'no',
						'show_on_checkout' => 'yes',
						'start_date'       => null,
						'end_date'         => $coupon->get_date_expires() ? $coupon->get_date_expires()->date( 'Y-m-d H:i:s' ) : null,
						'created_at'       => current_time( 'mysql' ),
						'updated_at'       => current_time( 'mysql' ),
					)
				);

				PXWFCM_Helper::set_mapped_id( 'coupon', $wc_id, $fc_id );
				PXWFCM_Writer::update_post_meta( $wc_id, '_fcart_migrated_id', $fc_id );

				if ( PXWFCM_Writer::is_dry_run() ) {
					$this->log( '[DRY RUN] Would migrate coupon "' . $coupon->get_code() . '"' );
				}

				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Coupon #' . $wc_id . ': ' . $e->getMessage(), 'error' );
			}
		}

		return $result;
	}
}
