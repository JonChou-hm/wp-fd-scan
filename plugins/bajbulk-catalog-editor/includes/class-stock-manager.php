<?php
/**
 * Bulk Stock Manager.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Stock_Manager', false ) ) {

/**
 * Class Stock_Manager
 */
class Stock_Manager {

	/**
	 * Preview stock changes before applying.
	 *
	 * @param array $args
	 * @return array
	 */
	public static function preview( $args = array() ) {
		$target_type = sanitize_text_field( $args['target_type'] ?? 'selected' );
		$target_ids  = array_map( 'absint', (array) ( $args['product_ids'] ?? array() ) );
		$filters     = (array) ( $args['filters'] ?? array() );
		$action_type = sanitize_text_field( $args['action_type'] ?? 'set_quantity' );
		$value       = intval( $args['value'] ?? 0 );

		$product_ids = Price_Manager::resolve_product_ids( $target_type, $target_ids, $filters );
		if ( 'selected' === $target_type && empty( $target_ids ) ) {
			return array(
				'preview' => array(),
				'total'   => 0,
				'message' => __( 'No products selected in Bulk Editor.', 'bajbulk-catalog-editor' ),
			);
		}

		$preview = array();

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			$current_qty = $product->get_stock_quantity();
			$current_st  = $product->get_stock_status();
			$base_qty    = ( $current_qty !== null ) ? (int) $current_qty : 0;

			$new_qty = $current_qty;
			$new_st  = $current_st;

			switch ( $action_type ) {
				case 'set_quantity':
					$new_qty = max( 0, $value );
					$new_st  = $new_qty > 0 ? 'instock' : 'outofstock';
					break;
				case 'increase_quantity':
					$new_qty = max( 0, $base_qty + $value );
					$new_st  = $new_qty > 0 ? 'instock' : 'outofstock';
					break;
				case 'decrease_quantity':
					$new_qty = max( 0, $base_qty - $value );
					$new_st  = $new_qty > 0 ? 'instock' : 'outofstock';
					break;
				case 'set_status':
					$new_st = sanitize_text_field( $args['stock_status'] ?? 'instock' );
					break;
			}

			$preview[] = array(
				'id'          => $pid,
				'name'        => $product->get_name(),
				'sku'         => $product->get_sku(),
				'current_qty' => $current_qty !== null ? $current_qty : '—',
				'new_qty'     => $new_qty !== null ? $new_qty : '—',
				'current_st'  => $current_st,
				'new_st'      => $new_st,
			);
		}

		return array(
			'preview' => $preview,
			'total'   => count( $preview ),
		);
	}

	/**
	 * Apply stock adjustments in bulk.
	 *
	 * @param array $args
	 * @return array
	 */
	public static function apply( $args = array() ) {
		$target_type = sanitize_text_field( $args['target_type'] ?? 'selected' );
		$target_ids  = array_map( 'absint', (array) ( $args['product_ids'] ?? array() ) );
		$filters     = (array) ( $args['filters'] ?? array() );
		$action_type = sanitize_text_field( $args['action_type'] ?? 'set_quantity' );
		$value       = intval( $args['value'] ?? 0 );

		$product_ids = Price_Manager::resolve_product_ids( $target_type, $target_ids, $filters );
		if ( 'selected' === $target_type && empty( $target_ids ) ) {
			return array(
				'success' => false,
				'updated' => 0,
				'message' => __( 'No products selected in Bulk Editor.', 'bajbulk-catalog-editor' ),
			);
		}

		$updated = 0;
		$changes = array();

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			$old_qty  = $product->get_stock_quantity();
			$old_st   = $product->get_stock_status();
			$base_qty = ( $old_qty !== null ) ? (int) $old_qty : 0;

			switch ( $action_type ) {
				case 'set_quantity':
					$product->set_manage_stock( true );
					$product->set_stock_quantity( max( 0, $value ) );
					$product->set_stock_status( $value > 0 ? 'instock' : 'outofstock' );
					break;
				case 'increase_quantity':
					$product->set_manage_stock( true );
					$new_qty = max( 0, $base_qty + $value );
					$product->set_stock_quantity( $new_qty );
					$product->set_stock_status( $new_qty > 0 ? 'instock' : 'outofstock' );
					break;
				case 'decrease_quantity':
					$product->set_manage_stock( true );
					$new_qty = max( 0, $base_qty - $value );
					$product->set_stock_quantity( $new_qty );
					$product->set_stock_status( $new_qty > 0 ? 'instock' : 'outofstock' );
					break;
				case 'set_status':
					$status = sanitize_text_field( $args['stock_status'] ?? 'instock' );
					$product->set_stock_status( $status );
					if ( 'instock' === $status && $product->get_manage_stock() && ( null === $product->get_stock_quantity() || (int) $product->get_stock_quantity() <= 0 ) ) {
						$product->set_stock_quantity( 1 );
					} elseif ( 'outofstock' === $status && $product->get_manage_stock() ) {
						$product->set_stock_quantity( 0 );
					}
					break;
			}

			$product->save();
			$updated++;

			$changes[] = array(
				'product_id' => $pid,
				'old_qty'    => $old_qty,
				'new_qty'    => $product->get_stock_quantity(),
				'old_st'     => $old_st,
				'new_st'     => $product->get_stock_status(),
			);
		}

		do_action( 'bajbulk_stock_applied', $changes, $action_type, $value );

		return array(
			'success' => true,
			'updated' => $updated,
			'message' => sprintf(
				/* translators: %d: number of updated products */
				__( 'Stock levels updated for %d products.', 'bajbulk-catalog-editor' ),
				$updated
			),
		);
	}
}
}
