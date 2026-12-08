<?php
/**
 * Price history storage: one row per price change of a product or variation.
 *
 * @package LowestPrice30Days
 */

defined( 'ABSPATH' ) || exit;

/**
 * Records and queries price changes.
 */
class LDLP_History {

	const DB_VERSION = '1';
	const SEED_HOOK  = 'ldlp_seed';
	const PRUNE_HOOK = 'ldlp_prune';
	const BATCH      = 200;

	/**
	 * Per-request cache of rows by product ID.
	 *
	 * @var array
	 */
	private static $rows = array();

	/**
	 * Hook into product saves and cron.
	 */
	public static function init() {
		if ( get_option( 'ldlp_db_version' ) !== self::DB_VERSION ) {
			self::install();
			self::schedule_seed();
		}
		add_action( 'woocommerce_new_product', array( __CLASS__, 'record_id' ), 20 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'record_id' ), 20 );
		add_action( 'woocommerce_new_product_variation', array( __CLASS__, 'record_id' ), 20 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'record_id' ), 20 );
		add_action( 'deleted_post', array( __CLASS__, 'delete_product' ) );
		add_action( self::SEED_HOOK, array( __CLASS__, 'seed' ) );
		add_action( self::PRUNE_HOOK, array( __CLASS__, 'prune' ) );
		if ( ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK );
		}
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ldlp_price_history';
	}

	/**
	 * Create or update the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				price decimal(19,4) NULL,
				regular_price decimal(19,4) NULL,
				sale_price decimal(19,4) NULL,
				changed_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY product_date (product_id,changed_at),
				KEY parent_id (parent_id)
			) {$charset};"
		);
		update_option( 'ldlp_db_version', self::DB_VERSION, false );
	}

	/**
	 * Queue the first recording of all current prices.
	 */
	public static function schedule_seed() {
		update_option( 'ldlp_seed_offset', 0, false );
		if ( ! wp_next_scheduled( self::SEED_HOOK ) ) {
			wp_schedule_single_event( time() + 10, self::SEED_HOOK );
		}
	}

	/**
	 * Record current prices of one batch of products, then queue the next batch.
	 */
	public static function seed() {
		$offset = (int) get_option( 'ldlp_seed_offset', 0 );
		$ids    = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => 'any',
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'posts_per_page' => self::BATCH,
				'offset'         => $offset,
			)
		);
		foreach ( $ids as $id ) {
			self::record_id( $id );
		}
		if ( count( $ids ) === self::BATCH ) {
			update_option( 'ldlp_seed_offset', $offset + self::BATCH, false );
			wp_schedule_single_event( time() + 5, self::SEED_HOOK );
		} else {
			delete_option( 'ldlp_seed_offset' );
		}
	}

	/**
	 * Record the price of a product ID if it changed.
	 *
	 * @param int $product_id Product or variation ID.
	 */
	public static function record_id( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( $product ) {
			self::record( $product );
		}
	}

	/**
	 * Record the price of a product if it differs from the last stored row.
	 *
	 * @param WC_Product $product Product.
	 * @return bool Whether a row was added.
	 */
	public static function record( $product ) {
		if ( $product->is_type( array( 'variable', 'grouped' ) ) ) {
			return false;
		}
		$price   = self::num( $product->get_price( 'edit' ) );
		$regular = self::num( $product->get_regular_price( 'edit' ) );
		$sale    = self::num( $product->get_sale_price( 'edit' ) );
		$last    = self::last_row( $product->get_id() );
		if ( $last && self::same( $last->price, $price ) && self::same( $last->regular_price, $regular ) && self::same( $last->sale_price, $sale ) ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
		$wpdb->insert(
			self::table(),
			array(
				'product_id'    => $product->get_id(),
				'parent_id'     => $product->get_parent_id(),
				'price'         => $price,
				'regular_price' => $regular,
				'sale_price'    => $sale,
				'changed_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		unset( self::$rows[ $product->get_id() ] );
		/**
		 * Fires after a price change was recorded.
		 *
		 * @param WC_Product $product Product.
		 */
		do_action( 'ldlp_price_recorded', $product );
		return true;
	}

	/**
	 * Normalize a price to a string with 4 decimals, or null when empty.
	 *
	 * @param mixed $value Price.
	 * @return string|null
	 */
	private static function num( $value ) {
		if ( '' === $value || null === $value || ! is_numeric( $value ) ) {
			return null;
		}
		return number_format( (float) $value, 4, '.', '' );
	}

	/**
	 * Compare two stored prices.
	 *
	 * @param mixed $a Price A.
	 * @param mixed $b Price B.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		if ( null === $a || null === $b ) {
			return null === $a && null === $b;
		}
		return abs( (float) $a - (float) $b ) < 0.00005;
	}

	/**
	 * All rows of a product, oldest first.
	 *
	 * @param int $product_id Product ID.
	 * @return array
	 */
	public static function rows( $product_id ) {
		$product_id = (int) $product_id;
		if ( ! isset( self::$rows[ $product_id ] ) ) {
			global $wpdb;
			$table = self::table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, cached per request.
			self::$rows[ $product_id ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE product_id = %d ORDER BY changed_at ASC, id ASC', $table, $product_id ) );
		}
		return self::$rows[ $product_id ];
	}

	/**
	 * Latest row of a product.
	 *
	 * @param int $product_id Product ID.
	 * @return object|null
	 */
	public static function last_row( $product_id ) {
		$rows = self::rows( $product_id );
		return $rows ? end( $rows ) : null;
	}

	/**
	 * Lowest price in the given number of days before the current price took effect.
	 *
	 * Follows Art. 6a of the EU Price Indication Directive: the reference is the lowest
	 * price applied during the period before the price reduction.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param int        $days    Period in days.
	 * @return float|null Lowest price, or null if no earlier price is known.
	 */
	public static function lowest_before_reduction( $product, $days ) {
		$rows = self::rows( $product->get_id() );
		if ( ! $rows ) {
			return null;
		}
		$current = (float) $product->get_price( 'edit' );
		// Find when the current price took effect.
		$start = count( $rows ) - 1;
		while ( $start > 0 && self::same( $rows[ $start - 1 ]->price, $rows[ $start ]->price ) ) {
			--$start;
		}
		if ( ! self::same( $rows[ $start ]->price, $current ) ) {
			// History is behind the live price (e.g. edited directly in the database).
			$start = count( $rows );
		}
		/**
		 * Filters the index of the history row at which the reference period ends.
		 *
		 * @param int        $start   Row index (count of rows = now).
		 * @param array      $rows    History rows, oldest first.
		 * @param WC_Product $product Product.
		 */
		$start  = (int) apply_filters( 'ldlp_reference_index', $start, $rows, $product );
		$lowest = self::lowest_in_window( $rows, $start, $days );
		/**
		 * Filters the lowest price before the reduction.
		 *
		 * @param float|null $lowest  Lowest price or null.
		 * @param WC_Product $product Product.
		 * @param int        $days    Period in days.
		 */
		return apply_filters( 'ldlp_lowest_price', $lowest, $product, $days );
	}

	/**
	 * Lowest price valid during the given days before row $start took effect.
	 *
	 * @param array $rows  History rows, oldest first.
	 * @param int   $start Index of the row that ends the period (count = now).
	 * @param int   $days  Period in days.
	 * @return float|null
	 */
	public static function lowest_in_window( $rows, $start, $days ) {
		$start  = max( 0, min( count( $rows ), (int) $start ) );
		$until  = isset( $rows[ $start ] ) ? strtotime( $rows[ $start ]->changed_at . ' UTC' ) : time();
		$from   = $until - (int) $days * DAY_IN_SECONDS;
		$lowest = null;
		for ( $i = 0; $i < $start; $i++ ) {
			$row_time  = strtotime( $rows[ $i ]->changed_at . ' UTC' );
			$next_time = isset( $rows[ $i + 1 ] ) ? strtotime( $rows[ $i + 1 ]->changed_at . ' UTC' ) : $until;
			if ( $next_time <= $from || null === $rows[ $i ]->price ) {
				continue; // Ended before the period or no price.
			}
			if ( $row_time >= $until ) {
				break;
			}
			$price  = (float) $rows[ $i ]->price;
			$lowest = null === $lowest ? $price : min( $lowest, $price );
		}
		return $lowest;
	}

	/**
	 * Insert a history row with a given date (used by imports).
	 *
	 * @param int         $product_id Product or variation ID.
	 * @param string      $changed_at Date in UTC (Y-m-d H:i:s).
	 * @param string|null $price      Active price.
	 * @param string|null $regular    Regular price.
	 * @param string|null $sale       Sale price.
	 * @return bool
	 */
	public static function insert_row( $product_id, $changed_at, $price, $regular = null, $sale = null ) {
		global $wpdb;
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}
		unset( self::$rows[ (int) $product_id ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
		return (bool) $wpdb->insert(
			self::table(),
			array(
				'product_id'    => (int) $product_id,
				'parent_id'     => $product->get_parent_id(),
				'price'         => self::num( $price ),
				'regular_price' => self::num( $regular ),
				'sale_price'    => self::num( $sale ),
				'changed_at'    => $changed_at,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Delete history of a deleted product.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete_product( $post_id ) {
		if ( ! in_array( get_post_type( $post_id ), array( 'product', 'product_variation' ), true ) && ! self::rows( $post_id ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$wpdb->delete( self::table(), array( 'product_id' => (int) $post_id ), array( '%d' ) );
		unset( self::$rows[ (int) $post_id ] );
	}

	/**
	 * Remove rows older than the retention period, keeping the latest row per product.
	 */
	public static function prune() {
		$keep = max( 60, (int) get_option( 'ldlp_keep_days', 400 ) );
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $keep * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE h FROM %i h JOIN %i n ON n.product_id = h.product_id AND n.changed_at > h.changed_at WHERE n.changed_at < %s', $table, $table, $cutoff ) );
	}
}
