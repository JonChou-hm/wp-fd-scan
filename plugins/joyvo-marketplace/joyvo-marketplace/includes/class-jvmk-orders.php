<?php
/**
 * WooCommerce: who sold each line, commissions, "Sold by", seller product ownership.
 *
 * A product belongs to the seller who authored it. When an order is paid each seller line goes into the ledger at the
 * seller's rate; completed starts the clearing clock; refunded / cancelled / failed voids it.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order hooks.
 */
class JVMK_Orders {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_paid' ) );
		add_action( 'woocommerce_order_status_on-hold', array( __CLASS__, 'on_paid' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_completed' ) );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'on_void' ) );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'on_void' ) );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'on_void' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'sold_by_single' ), 6 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'sold_by_cart' ), 10, 2 );
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 10, 2 );
		add_action( 'jvmk_daily', array( 'JVMK_Ledger', 'release' ) );
		if ( ! wp_next_scheduled( 'jvmk_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'jvmk_daily' );
		}
	}

	/**
	 * The seller of a product (0 = the marketplace itself).
	 *
	 * @param int $product_id Product or variation.
	 * @return int
	 */
	public static function vendor_of( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( $product && $product->get_parent_id() ) {
			$product_id = $product->get_parent_id();
		}
		$author = (int) get_post_field( 'post_author', $product_id );
		return JVMK_Vendor::is_vendor( $author ) ? $author : 0;
	}

	/**
	 * Paid: one ledger row per seller line, a note on the order, and the CRM hand-off.
	 *
	 * @param int $order_id Order.
	 */
	public static function on_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_jvmk_recorded' ) ) {
			return;
		}
		$by_vendor = array();
		$created   = $order->get_date_created();
		$when      = $created ? gmdate( 'Y-m-d H:i:s', $created->getTimestamp() ) : '';
		foreach ( $order->get_items() as $item_id => $item ) {
			$vendor = self::vendor_of( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
			if ( ! $vendor ) {
				continue;
			}
			$gross = (float) apply_filters( 'jvmk_seller_gross', (float) $item->get_total(), $item ); // Pro, Sell a design: the markup only
			JVMK_Ledger::record( $vendor, $order_id, $item_id, $gross, JVMK_More::rate_for( $vendor, $item->get_product_id() ), $when );
			$by_vendor[ $vendor ][] = $item->get_name();
			$item->update_meta_data( '_jvmk_vendor', $vendor );
			$item->save();
		}
		if ( $by_vendor ) {
			foreach ( $by_vendor as $vendor => $names ) {
				/* translators: 1: store name, 2: items */
				$order->add_order_note( sprintf( __( 'Marketplace: %1$s sold %2$s.', 'joyvo-marketplace' ), JVMK_Vendor::store_name( $vendor ), implode( ', ', $names ) ) );
			}
			$order->update_meta_data( '_jvmk_recorded', 1 );
			$order->save();
			do_action( 'jvmk_order_paid', $order_id, array_keys( $by_vendor ) );
		}
	}

	/**
	 * Completed: money starts clearing.
	 *
	 * @param int $order_id Order.
	 */
	public static function on_completed( $order_id ) {
		self::on_paid( $order_id );
		JVMK_Ledger::set_order_status( $order_id, 'clearing' );
	}

	/**
	 * Refunded / cancelled / failed: void the seller lines.
	 *
	 * @param int $order_id Order.
	 */
	public static function on_void( $order_id ) {
		JVMK_Ledger::set_order_status( $order_id, 'void' );
	}

	/**
	 * "Sold by" under the product title.
	 */
	public static function sold_by_single() {
		global $product;
		if ( ! $product ) {
			return;
		}
		$vendor = self::vendor_of( $product->get_id() );
		if ( $vendor ) {
			printf(
				'<p class="jvmk-sold-by">%s <a href="%s">%s</a></p>',
				esc_html__( 'Sold by', 'joyvo-marketplace' ),
				esc_url( JVMK_Vendor::store_url( $vendor ) ),
				esc_html( JVMK_Vendor::store_name( $vendor ) )
			);
		}
	}

	/**
	 * "Sold by" in the cart.
	 *
	 * @param array $data Item data.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function sold_by_cart( $data, $item ) {
		$vendor = self::vendor_of( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $item['product_id'] );
		if ( $vendor ) {
			$data[] = array(
				'key'   => __( 'Sold by', 'joyvo-marketplace' ),
				'value' => esc_html( JVMK_Vendor::store_name( $vendor ) ),
			);
		}
		return $data;
	}

	/**
	 * A disabled seller, or one on vacation, cannot be bought from.
	 *
	 * @param bool       $purchasable Purchasable.
	 * @param WC_Product $product     Product.
	 * @return bool
	 */
	public static function purchasable( $purchasable, $product ) {
		$vendor = self::vendor_of( $product->get_id() );
		if ( $vendor ) {
			$store = JVMK_Vendor::store( $vendor );
			if ( ! JVMK_Vendor::is_active( $vendor ) || ! empty( $store['vacation'] ) ) {
				return false;
			}
		}
		return $purchasable;
	}

	/**
	 * A seller's orders (orders with at least one of their lines), newest first.
	 *
	 * @param int $vendor_id Seller.
	 * @param int $limit     Max.
	 * @return array{order: WC_Order, items: array, total: float}[]
	 */
	public static function for_vendor( $vendor_id, $limit = 50 ) {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT DISTINCT order_id FROM {$wpdb->prefix}jvmk_ledger WHERE vendor_id = %d ORDER BY order_id DESC LIMIT %d", $vendor_id, $limit )
		);
		$out = array();
		foreach ( (array) $ids as $oid ) {
			$order = wc_get_order( (int) $oid );
			if ( ! $order ) {
				continue;
			}
			$items = array();
			$total = 0.0;
			foreach ( $order->get_items() as $item ) {
				if ( (int) $item->get_meta( '_jvmk_vendor' ) === (int) $vendor_id ) {
					$items[] = $item;
					$total  += (float) $item->get_total();
				}
			}
			$out[] = array(
				'order' => $order,
				'items' => $items,
				'total' => $total,
			);
		}
		return $out;
	}
}
