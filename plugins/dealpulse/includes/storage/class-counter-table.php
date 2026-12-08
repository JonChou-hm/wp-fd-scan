<?php
/**
 * Deal inventory counters (replaces product post meta).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sold units / stock goal counters.
 */
class WPEXT_Dealpulse_Counter_Table {

	/**
	 * Summary.
	 * @param int    $deal_id Deal id.
	 * @param int    $product_id Product id.
	 * @param string $occurrence_key Occurrence scope key.
	 * @return array<string, mixed>|null
	 */
	public static function get( $deal_id, $product_id, $occurrence_key = '' ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::counters_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE deal_id = %d AND product_id = %d AND occurrence_key = %s",
				$table,
				absint( $deal_id ),
				absint( $product_id ),
				$occurrence_key
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Summary.
	 * @param int    $deal_id Deal id.
	 * @param int    $product_id Product id.
	 * @param string $occurrence_key Occurrence key.
	 * @param int    $sold_units Sold count delta or absolute.
	 * @param int    $stock_goal Stock goal.
	 * @param bool   $increment Whether to increment sold_units.
	 * @return void
	 */
	public static function upsert( $deal_id, $product_id, $occurrence_key, $sold_units, $stock_goal = 0, $increment = false ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::counters_table();
		$now   = current_time( 'mysql' );

		$existing = self::get( $deal_id, $product_id, $occurrence_key );

		if ( $existing ) {
			$new_sold = $increment ? ( (int) $existing['sold_units'] + $sold_units ) : $sold_units;
			$new_goal = (int) ( $existing['stock_goal'] ?? 0 );
			if ( $new_goal <= 0 && $stock_goal > 0 ) {
				$new_goal = (int) $stock_goal;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
			$wpdb->update(
				$table,
				array(
					'sold_units' => max( 0, $new_sold ),
					'stock_goal' => $new_goal,
					'updated_at' => $now,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%d', '%d', '%s' ),
				array( '%d' )
			);
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$wpdb->insert(
			$table,
			array(
				'deal_id'    => absint( $deal_id ),
				'product_id'     => absint( $product_id ),
				'occurrence_key' => $occurrence_key,
				'sold_units'     => max( 0, $sold_units ),
				'stock_goal'     => absint( $stock_goal ),
				'updated_at'     => $now,
			),
			array( '%d', '%d', '%s', '%d', '%d', '%s' )
		);
	}

	/**
	 * Summary.
	 * @param int|string $deal_id Deal id.
	 * @return void
	 */
	public static function delete_by_deal( $deal_id ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::counters_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$wpdb->delete( $table, array( 'deal_id' => absint( $deal_id ) ), array( '%d' ) );
	}

	/**
	 * Summary.
	 * @param int    $deal_id Deal id.
	 * @param string $occurrence_key Occurrence key.
	 * @return int
	 */
	public static function get_deal_sold_total( $deal_id, $occurrence_key = '' ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::counters_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(sold_units), 0) FROM %i WHERE deal_id = %d AND occurrence_key = %s",
				$table,
				absint( $deal_id ),
				$occurrence_key
			)
		);
	}

	/**
	 * Distinct product ids that have inventory counters for a deal.
	 *
	 * @param int $deal_id Deal id.
	 * @return array<int>
	 */
	public static function get_deal_product_ids( $deal_id ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::counters_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT product_id FROM %i WHERE deal_id = %d AND product_id > 0",
				$table,
				absint( $deal_id )
			)
		);

		if ( ! is_array( $ids ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'absint', $ids ) ) );
	}
}
