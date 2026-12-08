<?php
/**
 * Bulk Price Manager.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Price_Manager', false ) ) {

/**
 * Class Price_Manager
 */
class Price_Manager {

	/**
	 * Preview price adjustments before applying.
	 *
	 * @param array $args Adjustment parameters.
	 * @return array
	 */
	public static function preview( $args = array() ) {
		$target_type = sanitize_text_field( $args['target_type'] ?? 'selected' );
		$target_ids  = array_map( 'absint', (array) ( $args['product_ids'] ?? array() ) );
		$filters     = (array) ( $args['filters'] ?? array() );
		$field       = sanitize_text_field( $args['field'] ?? 'regular_price' );
		$operation   = sanitize_text_field( $args['operation'] ?? 'increase_percent' );
		$value       = floatval( $args['value'] ?? 0 );
		$round       = sanitize_text_field( $args['round'] ?? 'none' );

		$product_ids = self::resolve_product_ids( $target_type, $target_ids, $filters );
		$preview     = array();

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			$current = ( 'sale_price' === $field ) ? $product->get_sale_price() : $product->get_regular_price();
			$current_num = floatval( $current );

			$new_price = self::calculate_price( $current_num, $operation, $value, $round );

			$preview[] = array(
				'id'            => $pid,
				'name'          => $product->get_name(),
				'sku'           => $product->get_sku(),
				'field'         => $field,
				'current_price' => $current,
				'new_price'     => $new_price,
				'formatted_cur' => wc_price( $current_num ),
				'formatted_new' => wc_price( $new_price ),
			);
		}

		return array(
			'preview' => $preview,
			'total'   => count( $preview ),
		);
	}

	/**
	 * Apply price adjustments in bulk.
	 *
	 * @param array $args Adjustment parameters.
	 * @return array
	 */
	public static function apply( $args = array() ) {
		$target_type = sanitize_text_field( $args['target_type'] ?? 'selected' );
		$target_ids  = array_map( 'absint', (array) ( $args['product_ids'] ?? array() ) );
		$filters     = (array) ( $args['filters'] ?? array() );
		$field       = sanitize_text_field( $args['field'] ?? 'regular_price' );
		$operation   = sanitize_text_field( $args['operation'] ?? 'increase_percent' );
		$value       = floatval( $args['value'] ?? 0 );
		$round       = sanitize_text_field( $args['round'] ?? 'none' );

		$product_ids = self::resolve_product_ids( $target_type, $target_ids, $filters );
		$updated     = 0;
		$changes     = array();

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			$old_val = ( 'sale_price' === $field ) ? $product->get_sale_price() : $product->get_regular_price();
			$new_val = self::calculate_price( floatval( $old_val ), $operation, $value, $round );

			if ( 'sale_price' === $field ) {
				$product->set_sale_price( $new_val > 0 ? (string) $new_val : '' );
			} else {
				$product->set_regular_price( (string) $new_val );
			}

			$product->save();
			$updated++;

			$changes[] = array(
				'product_id' => $pid,
				'field'      => $field,
				'old_value'  => $old_val,
				'new_value'  => (string) $new_val,
			);
		}

		do_action( 'bajbulk_price_applied', $changes, $operation, $value );

		return array(
			'success' => true,
			'updated' => $updated,
			'message' => sprintf(
				/* translators: %d: number of updated products */
				__( 'Prices successfully updated for %d products.', 'bajbulk-catalog-editor' ),
				$updated
			),
		);
	}

	/**
	 * Clear sale prices in bulk.
	 *
	 * @param array $product_ids
	 * @return array
	 */
	public static function clear_sale_prices( $args = array() ) {
		if ( is_array( $args ) && isset( $args['target_type'] ) ) {
			$target_type = sanitize_text_field( $args['target_type'] );
			$target_ids  = array_map( 'absint', (array) ( $args['product_ids'] ?? array() ) );
			$filters     = (array) ( $args['filters'] ?? array() );
			$product_ids = self::resolve_product_ids( $target_type, $target_ids, $filters );
		} else {
			$product_ids = array_map( 'absint', (array) $args );
		}

		if ( empty( $product_ids ) ) {
			return array(
				'success' => false,
				'updated' => 0,
				'message' => __( 'No products found matching target selection.', 'bajbulk-catalog-editor' ),
			);
		}

		$updated = 0;
		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( $product && '' !== (string) $product->get_sale_price() ) {
				$product->set_sale_price( '' );
				$product->save();
				$updated++;
			}
		}

		return array(
			'success' => true,
			'updated' => $updated,
			'message' => sprintf(
				/* translators: %d: number of updated products */
				__( 'Sale prices cleared for %d products.', 'bajbulk-catalog-editor' ),
				$updated
			),
		);
	}

	/**
	 * Calculate adjusted price according to operation.
	 *
	 * @param float  $current
	 * @param string $operation
	 * @param float  $value
	 * @param string $round
	 * @return float
	 */
	public static function calculate_price( $current, $operation, $value, $round = 'none' ) {
		$result = $current;

		switch ( $operation ) {
			case 'increase_percent':
				$result = $current * ( 1 + ( $value / 100 ) );
				break;
			case 'decrease_percent':
				$result = $current * ( 1 - ( $value / 100 ) );
				break;
			case 'increase_fixed':
				$result = $current + $value;
				break;
			case 'decrease_fixed':
				$result = $current - $value;
				break;
			case 'set_fixed':
				$result = $value;
				break;
		}

		$result = max( 0, $result );

		switch ( $round ) {
			case '99':
				$result = floor( $result ) + 0.99;
				break;
			case '95':
				$result = floor( $result ) + 0.95;
				break;
			case 'round':
				$result = round( $result );
				break;
			case 'ceil':
				$result = ceil( $result );
				break;
			case 'floor':
				$result = floor( $result );
				break;
			default:
				$result = round( $result, 2 );
		}

		return max( 0, $result );
	}

	/**
	 * Resolve array of product IDs based on target type.
	 *
	 * @param string $target_type
	 * @param array  $target_ids
	 * @param array  $filters
	 * @return array
	 */
	public static function resolve_product_ids( $target_type, $target_ids = array(), $filters = array() ) {
		if ( 'selected' === $target_type ) {
			return ! empty( $target_ids ) ? array_map( 'absint', $target_ids ) : array();
		}

		$query_args = array(
			'limit'  => -1,
			'return' => 'ids',
			'status' => array( 'publish', 'draft', 'pending', 'private' ),
		);

		if ( ! empty( $filters['category'] ) ) {
			$query_args['category'] = array( sanitize_text_field( $filters['category'] ) );
		}
		if ( ! empty( $filters['status'] ) ) {
			$query_args['status'] = sanitize_text_field( $filters['status'] );
		}
		if ( ! empty( $filters['stock_status'] ) ) {
			$query_args['stock_status'] = sanitize_text_field( $filters['stock_status'] );
		}

		$ids = wc_get_products( $query_args );
		return is_array( $ids ) ? $ids : array();
	}
}
}
