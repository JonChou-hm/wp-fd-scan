<?php
/**
 * Stock reports: what is gone, what is nearly gone, and what the shelves are
 * worth.
 *
 * The ordering is the whole point. A shop with thousands of articles gets no
 * use at all from four hundred zeroes in alphabetical order. Sorted by what
 * actually sold over the last three months, the top of the list is the
 * reorder list and the bottom is the stuff that was never going to sell
 * anyway.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Queries behind the reports screen.
 */
class CounterPOS_Reports {

	/**
	 * WooCommerce keeps a flat copy of the stock figures. Much faster than
	 * walking post meta, and it is maintained for us.
	 *
	 * @return string
	 */
	private static function product_lookup() {
		global $wpdb;
		return $wpdb->prefix . 'wc_product_meta_lookup';
	}

	/**
	 * The analytics table holding what was sold and when.
	 *
	 * @return string
	 */
	private static function order_lookup() {
		global $wpdb;
		return $wpdb->prefix . 'wc_order_product_lookup';
	}

	/**
	 * Does a table exist? Analytics can be switched off.
	 *
	 * @param string $tabel Table name.
	 * @return bool
	 */
	private static function has_table( $tabel ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabel ) );
	}

	/**
	 * How many of each article went out of the door recently.
	 *
	 * @param int $dagen How far back to look.
	 * @return array Product id to quantity sold.
	 */
	public static function sold_recently( $dagen = 90 ) {
		global $wpdb;

		$tabel = self::order_lookup();
		if ( ! self::has_table( $tabel ) ) {
			return array();
		}

		$vanaf = gmdate( 'Y-m-d H:i:s', time() - ( max( 1, (int) $dagen ) * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rijen = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT product_id, variation_id, SUM(product_qty) AS aantal
				 FROM {$tabel}
				 WHERE date_created >= %s
				 GROUP BY product_id, variation_id",
				$vanaf
			)
		);

		$uit = array();
		foreach ( (array) $rijen as $rij ) {
			$id = (int) $rij->variation_id ? (int) $rij->variation_id : (int) $rij->product_id;
			if ( ! isset( $uit[ $id ] ) ) {
				$uit[ $id ] = 0;
			}
			$uit[ $id ] += (int) $rij->aantal;
		}

		return $uit;
	}

	/**
	 * Keep one row per article in a multilingual shop.
	 *
	 * @param int $product_id Product id.
	 * @return bool Whether to keep it.
	 */
	public static function is_primary( $product_id ) {
		$standaard = CounterPOS_Lookup::default_language();
		if ( ! $standaard ) {
			return true; // Single language shop, nothing to filter.
		}

		$taal = CounterPOS_Lookup::language_of( $product_id );
		return ( ! $taal || $taal === $standaard );
	}

	/**
	 * How many articles keep a stock figure at all.
	 *
	 * A shop with stock management switched off everywhere has an empty sold
	 * out list too, and telling it "nothing to show, good news" would be a
	 * comforting lie.
	 *
	 * @return int|null Null when the lookup table is missing.
	 */
	public static function managed_count() {
		global $wpdb;

		$tabel = self::product_lookup();
		if ( ! self::has_table( $tabel ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tabel} WHERE stock_quantity IS NOT NULL" );
	}

	/**
	 * Articles that are at or below a given stock level.
	 *
	 * @param int $drempel Highest stock level to include.
	 * @param int $vanaf   Lowest stock level to include.
	 * @param int $limiet  Maximum rows.
	 * @return array[]
	 */
	public static function at_or_below( $drempel, $vanaf = null, $limiet = 500 ) {
		global $wpdb;

		$tabel = self::product_lookup();
		if ( ! self::has_table( $tabel ) ) {
			return array();
		}

		$waar = $wpdb->prepare( 'l.stock_quantity IS NOT NULL AND l.stock_quantity <= %d', (int) $drempel );
		if ( null !== $vanaf ) {
			$waar .= $wpdb->prepare( ' AND l.stock_quantity >= %d', (int) $vanaf );
		}

		// $tabel is WooCommerce's own lookup table and $waar was built with
		// prepare() above, so only the limit is left to bind here.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rijen = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.product_id, l.sku, l.stock_quantity
				 FROM {$tabel} l
				 INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
				 WHERE {$waar}
				   AND p.post_status = 'publish'
				   AND p.post_type IN ('product', 'product_variation')
				 ORDER BY l.product_id ASC
				 LIMIT %d",
				max( 1, (int) $limiet ) * 4
			)
		);
		// phpcs:enable

		$verkocht = self::sold_recently();
		$uit      = array();

		foreach ( (array) $rijen as $rij ) {
			$pid = (int) $rij->product_id;
			if ( ! self::is_primary( $pid ) ) {
				continue;
			}

			$product = wc_get_product( $pid );
			if ( ! $product || ! $product->get_manage_stock() ) {
				continue;
			}

			$kost = class_exists( 'CounterPOS_Cost' ) ? CounterPOS_Cost::get( $pid ) : null;

			$uit[] = array(
				'id'     => $pid,
				'name'   => $product->get_name(),
				'sku'    => (string) $rij->sku,
				'stock'  => (int) $rij->stock_quantity,
				'sold'   => isset( $verkocht[ $pid ] ) ? (int) $verkocht[ $pid ] : 0,
				'price'  => (float) $product->get_price(),
				'cost'   => $kost,
				'edit'   => get_edit_post_link( $pid, 'raw' ),
			);

			if ( count( $uit ) >= $limiet ) {
				break;
			}
		}

		// What sold most is what you most want back on the shelf.
		usort(
			$uit,
			static function ( $a, $b ) {
				if ( $a['sold'] === $b['sold'] ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
				return $b['sold'] <=> $a['sold'];
			}
		);

		return $uit;
	}

	/**
	 * Everything that is at zero or below.
	 *
	 * @param int $limiet Maximum rows.
	 * @return array[]
	 */
	public static function out_of_stock( $limiet = 500 ) {
		return self::at_or_below( 0, null, $limiet );
	}

	/**
	 * Everything running low but not yet gone.
	 *
	 * @param int $limiet Maximum rows.
	 * @return array[]
	 */
	public static function low_stock( $limiet = 500 ) {
		$drempel = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
		if ( $drempel < 1 ) {
			$drempel = 2;
		}
		return self::at_or_below( $drempel, 1, $limiet );
	}


	/**
	 * Turn a list of rows into a CSV file for the supplier or the accountant.
	 *
	 * @param array[] $rijen  Rows from one of the reports above.
	 * @param bool    $kosten Include the purchase price and value columns.
	 * @return string
	 */
	public static function csv( array $rijen, $kosten = false ) {
		$uit = $kosten
			? "sku;artikel;aantal;inkoopprijs;waarde\n"
			: "sku;artikel;voorraad;verkocht 90 dagen\n";

		foreach ( $rijen as $r ) {
			$naam = str_replace( array( ';', "\n", "\r" ), ' ', (string) $r['name'] );

			if ( $kosten ) {
				$kost   = isset( $r['cost'] ) && null !== $r['cost'] ? $r['cost'] : '';
				$waarde = '' === $kost ? '' : number_format( (float) $kost * (int) $r['stock'], 2, '.', '' );
				$uit   .= sprintf( "%s;%s;%d;%s;%s\n", $r['sku'], $naam, $r['stock'], $kost, $waarde );
			} else {
				$uit .= sprintf( "%s;%s;%d;%d\n", $r['sku'], $naam, $r['stock'], isset( $r['sold'] ) ? $r['sold'] : 0 );
			}
		}

		return $uit;
	}
}
