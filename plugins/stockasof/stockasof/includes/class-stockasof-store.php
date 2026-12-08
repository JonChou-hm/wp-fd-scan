<?php
/**
 * The history table and the product queries StockAsOf needs.
 *
 * Every query goes through $wpdb->prepare (table names with %i, WordPress 6.2 and later).
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * History rows: one per change of a product's quantity or unit cost.
 */
class StockAsOf_Store {

	/** Rows that come from the store itself, as opposed to Pro's estimates. */
	const RECORDED = array( 'start', 'change', 'check', 'removed' );

	/** Kinds a row can have. */
	const KINDS = array( 'start', 'change', 'check', 'removed', 'estimate' );

	/**
	 * The table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'stockasof_history';
	}

	/**
	 * Creates or updates the table (dbDelta).
	 */
	public static function create_table() {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product_id bigint(20) unsigned NOT NULL,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  recorded_at datetime NOT NULL,
  kind varchar(10) NOT NULL,
  qty decimal(19,4) NULL,
  unit_cost decimal(19,6) NULL,
  cost_source varchar(40) NOT NULL DEFAULT '',
  sku varchar(100) NOT NULL DEFAULT '',
  name varchar(255) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY product_time (product_id,recorded_at),
  KEY recorded_at (recorded_at)
) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Writes a row.
	 *
	 * @param array $row product_id, parent_id, recorded_at, kind, qty, unit_cost, cost_source, sku, name, note.
	 * @return bool
	 */
	public static function insert( array $row ) {
		global $wpdb;
		$kind = in_array( $row['kind'], self::KINDS, true ) ? $row['kind'] : 'check';
		$data = array(
			'product_id'  => (int) $row['product_id'],
			'parent_id'   => isset( $row['parent_id'] ) ? (int) $row['parent_id'] : 0,
			'recorded_at' => (string) $row['recorded_at'],
			'kind'        => $kind,
			'qty'         => isset( $row['qty'] ) ? (float) $row['qty'] : null,
			'unit_cost'   => isset( $row['unit_cost'] ) ? (float) $row['unit_cost'] : null,
			'cost_source' => isset( $row['cost_source'] ) ? substr( (string) $row['cost_source'], 0, 40 ) : '',
			'sku'         => isset( $row['sku'] ) ? self::cut( (string) $row['sku'], 100 ) : '',
			'name'        => isset( $row['name'] ) ? self::cut( (string) $row['name'], 255 ) : '',
			'note'        => isset( $row['note'] ) ? self::cut( (string) $row['note'], 255 ) : '',
		);
		$formats = array( '%d', '%d', '%s', '%s', '%f', '%f', '%s', '%s', '%s', '%s' );
		// A null number is written as SQL NULL: $wpdb->insert does that for a null value with any format.
		return false !== $wpdb->insert( self::table(), $data, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- StockAsOf's own table.
	}

	/**
	 * The latest recorded row of each product (estimates left out), keyed by product id.
	 *
	 * @param int[] $ids Product ids.
	 * @return array
	 */
	public static function latest_for( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}
		$table = self::table();
		$in    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$args  = array_merge( array( $table, $table ), $ids );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is only %d placeholders, one per id, and $args holds the two table names and then the ids.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT h.id, h.product_id, h.parent_id, h.recorded_at, h.kind, h.qty, h.unit_cost, h.cost_source, h.sku, h.name
				FROM %i h
				INNER JOIN (
					SELECT product_id, MAX(recorded_at) AS last_at FROM %i
					WHERE product_id IN ({$in}) AND kind <> 'estimate'
					GROUP BY product_id
				) x ON x.product_id = h.product_id AND x.last_at = h.recorded_at
				WHERE h.kind <> 'estimate'",
				$args
			),
			ARRAY_A
		);
		// phpcs:enable
		return StockAsOf_Diff::latest_by_product( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Each product's latest recorded row at or before a time, without products removed by then.
	 *
	 * @param string $cutoff UTC "Y-m-d H:i:s".
	 * @return array Rows keyed by product id.
	 */
	public static function rows_as_of( $cutoff ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- StockAsOf's own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT h.id, h.product_id, h.parent_id, h.recorded_at, h.kind, h.qty, h.unit_cost, h.cost_source, h.sku, h.name, h.note
				FROM %i h
				INNER JOIN (
					SELECT product_id, MAX(recorded_at) AS last_at FROM %i
					WHERE recorded_at <= %s AND kind <> 'estimate'
					GROUP BY product_id
				) x ON x.product_id = h.product_id AND x.last_at = h.recorded_at
				WHERE h.kind <> 'estimate'",
				$table,
				$table,
				$cutoff
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( StockAsOf_Diff::latest_by_product( is_array( $rows ) ? $rows : array() ) as $id => $row ) {
			if ( 'removed' !== $row['kind'] ) {
				$out[ $id ] = $row;
			}
		}
		return $out;
	}

	/**
	 * Pro's estimated rows for one month end.
	 *
	 * @param string $at UTC "Y-m-d H:i:s" of the month end's last second.
	 * @return array Rows keyed by product id.
	 */
	public static function estimate_rows( $at ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- StockAsOf's own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, product_id, parent_id, recorded_at, kind, qty, unit_cost, cost_source, sku, name, note FROM %i WHERE kind = 'estimate' AND recorded_at = %s",
				self::table(),
				$at
			),
			ARRAY_A
		);
		return StockAsOf_Diff::latest_by_product( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The times (UTC) that have estimated rows, newest first.
	 *
	 * @return string[]
	 */
	public static function estimate_times() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- StockAsOf's own table.
		$times = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT recorded_at FROM %i WHERE kind = 'estimate' ORDER BY recorded_at DESC", self::table() ) );
		return is_array( $times ) ? array_map( 'strval', $times ) : array();
	}

	/**
	 * Ids of products whose latest recorded row is not "removed".
	 *
	 * @return int[]
	 */
	public static function active_tracked_ids() {
		$ids = array();
		foreach ( self::rows_as_of( '9999-12-31 23:59:59' ) as $id => $row ) {
			$ids[] = (int) $id;
		}
		return $ids;
	}

	/**
	 * The earliest recorded row's time, or null when nothing is recorded.
	 *
	 * @return string|null UTC.
	 */
	public static function first_recorded_at() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- StockAsOf's own table.
		$at = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(recorded_at) FROM %i WHERE kind <> 'estimate'", self::table() ) );
		return $at ? (string) $at : null;
	}

	/**
	 * Each product's earliest recorded row, for Pro's estimate (the state when recording began).
	 *
	 * @param int $after_id Products after this id.
	 * @param int $limit    How many products.
	 * @return array Rows keyed by product id.
	 */
	public static function first_rows( $after_id, $limit ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- StockAsOf's own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT h.id, h.product_id, h.parent_id, h.recorded_at, h.kind, h.qty, h.unit_cost, h.cost_source, h.sku, h.name
				FROM %i h
				INNER JOIN (
					SELECT product_id, MIN(recorded_at) AS first_at FROM %i
					WHERE kind <> 'estimate' AND product_id > %d
					GROUP BY product_id
					ORDER BY product_id
					LIMIT %d
				) x ON x.product_id = h.product_id AND x.first_at = h.recorded_at
				WHERE h.kind <> 'estimate'
				ORDER BY h.product_id, h.id",
				$table,
				$table,
				(int) $after_id,
				(int) $limit
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$id = (int) $row['product_id'];
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $row;
			}
		}
		return $out;
	}

	/**
	 * Old rows of a batch of products, for retention.
	 *
	 * @param string $cutoff   UTC; rows before it.
	 * @param int    $after_id Products after this id.
	 * @param int    $limit    How many products.
	 * @return array rows (id, product_id, recorded_at, kind) and last_product_id (0 when done).
	 */
	public static function old_rows( $cutoff, $after_id, $limit ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is only %d placeholders, one per id, passed after the table name and the cutoff.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT product_id FROM %i WHERE recorded_at < %s AND product_id > %d ORDER BY product_id LIMIT %d',
				$table,
				$cutoff,
				(int) $after_id,
				(int) $limit
			)
		);
		$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();
		if ( empty( $ids ) ) {
			return array(
				'rows'            => array(),
				'last_product_id' => 0,
			);
		}
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, product_id, recorded_at, kind FROM %i WHERE recorded_at < %s AND product_id IN ({$in})",
				array_merge( array( $table, $cutoff ), $ids )
			),
			ARRAY_A
		);
		// phpcs:enable
		return array(
			'rows'            => is_array( $rows ) ? $rows : array(),
			'last_product_id' => count( $ids ) < (int) $limit ? 0 : (int) end( $ids ),
		);
	}

	/**
	 * Deletes rows by id.
	 *
	 * @param int[] $ids Row ids.
	 * @return int Rows deleted.
	 */
	public static function delete_ids( array $ids ) {
		global $wpdb;
		$ids     = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$deleted = 0;
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$in = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is only %d placeholders.
			$deleted += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$in})", array_merge( array( self::table() ), $chunk ) ) );
		}
		return $deleted;
	}

	/**
	 * Deletes every estimated row (Pro, before a new estimate or when Pro is deleted).
	 *
	 * @return int Rows deleted.
	 */
	public static function delete_estimates() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- StockAsOf's own table.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE kind = 'estimate'", self::table() ) );
	}

	/**
	 * How many rows the table holds.
	 *
	 * @return int
	 */
	public static function count_rows() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- StockAsOf's own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
	}

	/**
	 * Products and variations that hold their own stock (manage stock is on), in id order.
	 *
	 * @param int $after_id Ids after this one.
	 * @param int $limit    How many.
	 * @return int[]
	 */
	public static function managed_product_ids( $after_id, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- one indexed join over the products' manage-stock flag; no WooCommerce function lists ids by it.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM %i p
				INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_manage_stock' AND m.meta_value = 'yes'
				WHERE p.post_type IN ('product', 'product_variation')
				AND p.post_status NOT IN ('trash', 'auto-draft')
				AND p.ID > %d
				ORDER BY p.ID ASC
				LIMIT %d",
				$wpdb->posts,
				$wpdb->postmeta,
				(int) $after_id,
				(int) $limit
			)
		);
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Every product and variation that holds its own stock.
	 *
	 * @return int[]
	 */
	public static function all_managed_ids() {
		$all   = array();
		$after = 0;
		do {
			$ids = self::managed_product_ids( $after, 5000 );
			$all = array_merge( $all, $ids );
			if ( ! empty( $ids ) ) {
				$after = (int) end( $ids );
			}
		} while ( count( $ids ) === 5000 );
		return $all;
	}

	/**
	 * Drops the table (uninstall).
	 */
	public static function drop_table() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing StockAsOf's own table on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) );
	}

	/**
	 * Cuts text to a number of characters, multibyte-safe.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
