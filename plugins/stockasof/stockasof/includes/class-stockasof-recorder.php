<?php
/**
 * Recorder: writes a history row when a product's stock or cost changes.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Listens to WooCommerce's stock changes (orders, cancellations, refunds that restock, admin
 * edits, imports that use WooCommerce's functions) and product saves (cost changes). The daily
 * check (StockAsOf_Checker) catches anything else.
 */
class StockAsOf_Recorder {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'on_stock_change' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'on_stock_change' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_product_saved' ), 20 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'on_product_saved' ), 20 );
		// A new product's stock is announced before its other fields (its cost) are saved, so look
		// again once the whole product is in (imports, the REST API and other plugins create this way).
		add_action( 'woocommerce_new_product', array( __CLASS__, 'on_product_saved' ), 20 );
		add_action( 'woocommerce_new_product_variation', array( __CLASS__, 'on_product_saved' ), 20 );
	}

	/**
	 * WooCommerce changed a product's stock.
	 *
	 * @param WC_Product $product The product whose stock changed.
	 */
	public static function on_stock_change( $product ) {
		if ( is_object( $product ) && is_callable( array( $product, 'get_id' ) ) ) {
			// WooCommerce may hand over the object it read before the change; read it again.
			$fresh = wc_get_product( $product->get_id() );
			self::record( $fresh ? $fresh : $product, 'change' );
		}
	}

	/**
	 * A product or variation was saved (its cost may have changed).
	 *
	 * @param int $product_id Product id.
	 */
	public static function on_product_saved( $product_id ) {
		StockAsOf_Costs::reset();
		$product = wc_get_product( (int) $product_id );
		if ( $product ) {
			self::record( $product, 'change' );
		}
	}

	/**
	 * Writes a row for a product if its quantity or unit cost differs from its last row.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param string     $kind    start, change or check.
	 * @param array|null $last    Its last row if already loaded; false to load it.
	 * @param int|null   $now     Unix time (tests).
	 * @return bool Whether a row was written.
	 */
	public static function record( $product, $kind, $last = false, $now = null ) {
		if ( ! StockAsOf_Installer::is_ready() ) {
			return false;
		}
		$id = (int) $product->get_id();
		if ( false === $last ) {
			$latest = StockAsOf_Store::latest_for( array( $id ) );
			$last   = isset( $latest[ $id ] ) ? $latest[ $id ] : null;
		}
		$at = StockAsOf_Dates::utc( null === $now ? StockAsOf_Dates::now() : $now );

		// Only a product that holds its own stock has a quantity; a variation whose parent holds the
		// stock is recorded through the parent.
		if ( true !== $product->get_manage_stock() ) {
			if ( null !== $last && 'removed' !== $last['kind'] ) {
				return self::write_removed( $last, $at );
			}
			return false;
		}

		$qty  = $product->get_stock_quantity();
		$cost = StockAsOf_Costs::for_product( $product );
		if ( ! StockAsOf_Diff::needs_row(
			$last,
			array(
				'qty'       => $qty,
				'unit_cost' => $cost['unit_cost'],
			)
		) ) {
			return false;
		}
		if ( 'start' === $kind && null !== $last ) {
			$kind = 'check';
		}
		return StockAsOf_Store::insert(
			array(
				'product_id'  => $id,
				'parent_id'   => (int) $product->get_parent_id(),
				'recorded_at' => $at,
				'kind'        => $kind,
				'qty'         => null === $qty ? 0 : $qty,
				'unit_cost'   => $cost['unit_cost'],
				'cost_source' => $cost['source'],
				'sku'         => (string) $product->get_sku(),
				'name'        => wp_strip_all_tags( (string) $product->get_name() ),
			)
		);
	}

	/**
	 * Writes a "removed" row for a product that was deleted or stopped holding stock.
	 *
	 * @param array  $last Its last row.
	 * @param string $at   UTC time.
	 * @return bool
	 */
	public static function write_removed( array $last, $at ) {
		return StockAsOf_Store::insert(
			array(
				'product_id'  => (int) $last['product_id'],
				'parent_id'   => isset( $last['parent_id'] ) ? (int) $last['parent_id'] : 0,
				'recorded_at' => $at,
				'kind'        => 'removed',
				'qty'         => null,
				'unit_cost'   => null,
				'cost_source' => '',
				'sku'         => isset( $last['sku'] ) ? (string) $last['sku'] : '',
				'name'        => isset( $last['name'] ) ? (string) $last['name'] : '',
			)
		);
	}
}
