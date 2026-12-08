<?php
/**
 * What the dashboard says about delivery, counted on the FluentCart side.
 *
 * The dashboard reads turnover, products and customers from WooCommerce, and says so on a shop that
 * sells through FluentCart: those are FluentCart's own reports to give. What it does not get to say
 * is that the waybills and the cash on delivery are only half counted - they are this plugin's own
 * work, the merchant is told on that very screen that they count this shop's orders, and a parcel
 * sent through FluentCart was nowhere in the figures: the labels tile, the couriers breakdown and
 * the delivery summary all stood at the WooCommerce number while parcels went out every day.
 *
 * So the same counting, over FluentCart's own tables: the orders of the period, the delivery each
 * one chose at the checkout and the waybill that was made for it. The answer has the keys the
 * dashboard already adds up, so one shop's figure is one figure.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Vat\Money;

final class ShippingStats {

	/** Orders looked at in one period, as the WooCommerce side caps itself. */
	private const MAX_ORDERS = 3000;

	/** Orders that are not a sale at all and are counted nowhere. */
	private const IGNORED = array( 'canceled', 'cancelled', 'failed', 'draft', 'trash' );

	/** An order with no waybill yet is waiting for one only while it is still being worked on. */
	private const WAITING = array( 'processing', 'on-hold' );

	/**
	 * Delivery figures for the orders of a period.
	 *
	 * @return array{orders:int,courier_orders:int,labels:int,need_label:int,cod_total:int,cod_orders:int,couriers:array<string,int>}
	 */
	public function totals( int $from, int $to ): array {
		$out = array(
			'orders'         => 0,
			'courier_orders' => 0,
			'labels'         => 0,
			'need_label'     => 0,
			'cod_total'      => 0,
			'cod_orders'     => 0,
			'couriers'       => array(),
		);
		foreach ( $this->orders( $from, $to ) as $order ) {
			++$out['orders'];
			$native = $order->native();
			// Asked, not compared: FluentCart's own word for paying on delivery is "offline_payment", and
			// an order imported or made by hand can carry WooCommerce's "cod" just as well.
			if ( Payments::is_cod( (string) ( $native->payment_method ?? '' ) ) ) {
				++$out['cod_orders'];
				$out['cod_total'] += Money::to_minor( $order->get_total() );
			}
			$saved    = $order->get_meta( Shipment::META );
			$waybill  = Shipment::from_meta( is_array( $saved ) ? $saved : array() );
			$delivery = Delivery::from_array( is_array( $order->get_meta( Delivery::ORDER_META ) ) ? (array) $order->get_meta( Delivery::ORDER_META ) : null );
			// A waybill names its courier even on an order that chose nothing at the checkout (one made
			// by hand, or one whose delivery details were never saved), exactly as on the other shop.
			$courier = $delivery?->courier ?: ( $waybill ? $waybill->courier : '' );
			if ( '' === $courier ) {
				// Something is being delivered, by a carrier that is not one of ours.
				if ( 'physical' === (string) ( $native->fulfillment_type ?? '' ) ) {
					$out['couriers']['other'] = ( $out['couriers']['other'] ?? 0 ) + 1;
				}
				continue;
			}
			++$out['courier_orders'];
			$out['couriers'][ $courier ] = ( $out['couriers'][ $courier ] ?? 0 ) + 1;
			if ( $waybill ) {
				++$out['labels'];
			} elseif ( in_array( (string) ( $native->status ?? '' ), self::WAITING, true ) ) {
				++$out['need_label'];
			}
		}
		return $out;
	}

	/**
	 * The orders of the period, with the two meta values the counting reads already in hand.
	 *
	 * @return FluentOrder[]
	 */
	private function orders( int $from, int $to ): array {
		if ( ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		$rows = \FluentCart\App\Models\Order::query()
			->whereNotIn( 'status', self::IGNORED )
			->whereBetween( 'created_at', array( gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $to ) ) )
			->orderBy( 'created_at', 'desc' )
			->limit( self::MAX_ORDERS )
			->get();
		$out = array();
		foreach ( $rows as $row ) {
			if ( is_object( $row ) ) {
				$out[] = new FluentOrder( $row );
			}
		}
		// Two queries for the whole period instead of two per order: FluentCart answers getMeta() with
		// a query of its own every time it is asked.
		FluentOrder::prime_many( $out, array( Shipment::META, Delivery::ORDER_META ) );
		return $out;
	}
}
