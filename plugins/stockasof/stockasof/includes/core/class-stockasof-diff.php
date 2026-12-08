<?php
/**
 * Snapshot diffing: whether a product's current stock and cost need a new history row.
 *
 * Pure logic, no WordPress: tested in tests/unit/diff-test.php.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides which rows to write. History keeps only changes, so a product that never
 * changes takes one row, and the state on any date is the latest row at or before it.
 */
class StockAsOf_Diff {

	/** Two quantities or costs closer than this are the same (stock can be a decimal). */
	const EPSILON = 0.000001;

	/**
	 * Whether the current state differs from the last row written for the product.
	 *
	 * @param array|null $last    The last row: qty, unit_cost and kind. Null when there is none.
	 * @param array      $current The state now: qty and unit_cost (each a number or null).
	 * @return bool
	 */
	public static function needs_row( $last, array $current ) {
		if ( null === $last ) {
			return true;
		}
		if ( isset( $last['kind'] ) && 'removed' === $last['kind'] ) {
			return true;
		}
		$last_qty = array_key_exists( 'qty', $last ) ? $last['qty'] : null;
		$now_qty  = array_key_exists( 'qty', $current ) ? $current['qty'] : null;
		if ( ! self::same_number( $last_qty, $now_qty ) ) {
			return true;
		}
		$last_cost = array_key_exists( 'unit_cost', $last ) ? $last['unit_cost'] : null;
		$now_cost  = array_key_exists( 'unit_cost', $current ) ? $current['unit_cost'] : null;
		return ! self::same_number( $last_cost, $now_cost );
	}

	/**
	 * Products that have a live row but are no longer tracked (deleted, or stock no longer managed).
	 *
	 * @param int[] $tracked Ids whose latest row is not a "removed" row.
	 * @param int[] $managed Ids that manage their own stock now.
	 * @return int[] Sorted ids that need a "removed" row.
	 */
	public static function removed_ids( array $tracked, array $managed ) {
		$now = array();
		foreach ( $managed as $id ) {
			$now[ (int) $id ] = true;
		}
		$gone = array();
		foreach ( $tracked as $id ) {
			$id = (int) $id;
			if ( ! isset( $now[ $id ] ) ) {
				$gone[ $id ] = $id;
			}
		}
		$gone = array_values( $gone );
		sort( $gone );
		return $gone;
	}

	/**
	 * Picks the latest row from rows of one product: the newest time, then the highest id.
	 *
	 * @param array $rows Rows with recorded_at ("Y-m-d H:i:s", UTC) and id.
	 * @return array|null
	 */
	public static function latest( array $rows ) {
		$best = null;
		foreach ( $rows as $row ) {
			if ( null === $best ) {
				$best = $row;
				continue;
			}
			$cmp = strcmp( (string) $row['recorded_at'], (string) $best['recorded_at'] );
			if ( $cmp > 0 || ( 0 === $cmp && (int) $row['id'] > (int) $best['id'] ) ) {
				$best = $row;
			}
		}
		return $best;
	}

	/**
	 * Groups rows by product and keeps the latest of each.
	 *
	 * @param array $rows Rows with product_id, recorded_at and id.
	 * @return array Rows keyed by product id.
	 */
	public static function latest_by_product( array $rows ) {
		$groups = array();
		foreach ( $rows as $row ) {
			$groups[ (int) $row['product_id'] ][] = $row;
		}
		$out = array();
		foreach ( $groups as $id => $group ) {
			$out[ $id ] = self::latest( $group );
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Whether two numbers (or nulls, or numeric strings) are the same.
	 *
	 * @param mixed $a First.
	 * @param mixed $b Second.
	 * @return bool
	 */
	public static function same_number( $a, $b ) {
		$a_null = ( null === $a || '' === $a );
		$b_null = ( null === $b || '' === $b );
		if ( $a_null || $b_null ) {
			return $a_null && $b_null;
		}
		return abs( (float) $a - (float) $b ) < self::EPSILON;
	}
}
