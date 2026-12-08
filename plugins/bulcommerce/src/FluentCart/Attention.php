<?php
/**
 * What needs the merchant's attention among the FluentCart orders.
 *
 * The dashboard's "Needs attention" list was read off WooCommerce orders alone, and the three lines
 * of it that come from orders were therefore silent about half a shop that sells through both: a
 * waybill attempt nobody knows the outcome of, a refund waiting for a VAT rate before its credit
 * note can be issued, and a paid order of the last thirty days with no invoice or sales document.
 * All three are recorded on a FluentCart order exactly as on a WooCommerce one - the plugin writes
 * them through the same service - so all three were there to be found, and nobody was told.
 *
 * The answers are order numbers, which is what the list shows, so one shop's line is one line.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Documents\DocumentRepository;
use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Store;

final class Attention {

	/** Orders listed for one line of the list, as the WooCommerce side caps itself. */
	private const LIMIT = 50;

	/** Orders of the last thirty days looked through for a missing document. */
	private const RECENT = 500;

	/** Paid, in FluentCart's words: a part refund or a full one does not unpay an order. */
	private const PAID = array( 'paid', 'partially_refunded', 'refunded' );

	/**
	 * The order numbers of the FluentCart orders carrying this meta key.
	 *
	 * @return string[]
	 */
	public static function orders_with_meta( string $key ): array {
		if ( ! Store::has_fluent() || ! class_exists( '\FluentCart\App\Models\OrderMeta' ) ) {
			return array();
		}
		$rows = \FluentCart\App\Models\OrderMeta::query()
			->where( 'meta_key', $key )
			->orderBy( 'order_id', 'desc' )
			->limit( self::LIMIT )
			->get();
		$out = array();
		foreach ( $rows as $row ) {
			$order = FluentOrder::find( (int) ( $row->order_id ?? 0 ) );
			if ( ! $order ) {
				continue;
			}
			// A key can be there with nothing in it (one that was emptied rather than deleted), and an
			// empty one is not a thing to look at.
			$value = $order->get_meta( $key );
			if ( '' !== $value && array() !== $value && null !== $value ) {
				$out[] = $order->get_order_number();
			}
		}
		return $out;
	}

	/**
	 * The order numbers of paid or completed FluentCart orders of the last thirty days that have
	 * neither an invoice nor a sales document.
	 *
	 * @return string[]
	 */
	public static function recent_without_document( DocumentRepository $repository ): array {
		if ( ! Store::has_fluent() || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		$from = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$to   = gmdate( 'Y-m-d H:i:s' );
		// Two questions instead of one nested one: paid, and completed without having been paid through
		// the shop (cash on delivery handed over, an order completed by hand).
		$ids = array();
		foreach ( array( array( 'payment_status', self::PAID ), array( 'status', array( 'completed' ) ) ) as $where ) {
			$rows = \FluentCart\App\Models\Order::query()
				->whereIn( $where[0], $where[1] )
				->whereBetween( 'created_at', array( $from, $to ) )
				->orderBy( 'id', 'desc' )
				->limit( self::RECENT )
				->pluck( 'id' );
			foreach ( (array) ( is_array( $rows ) ? $rows : $rows->toArray() ) as $id ) {
				$ids[ (int) $id ] = true;
			}
		}
		$ids = array_keys( $ids );
		if ( ! $ids ) {
			return array();
		}
		// One query for which of them already have a document, instead of one per order.
		$documented = $repository->orders_with_sale_records( $ids, Store::FLUENT );
		$missing    = array();
		foreach ( $ids as $id ) {
			if ( isset( $documented[ (int) $id ] ) ) {
				continue;
			}
			$order = FluentOrder::find( (int) $id );
			if ( $order && ( $order->is_paid() || $order->has_status( 'completed' ) ) && $order->get_total() > 0 ) {
				$missing[] = $order->get_order_number();
			}
		}
		return $missing;
	}
}
