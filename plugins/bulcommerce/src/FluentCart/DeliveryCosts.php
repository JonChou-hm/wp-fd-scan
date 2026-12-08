<?php
/**
 * What the shop paid the couriers for its FluentCart parcels in a month.
 *
 * The month's "deliveries at our expense" was read off WooCommerce orders alone. It sits on the same
 * screen as the report of what the couriers owe the shop, which counts both shops, and its own words
 * are "waybills of the month whose courier fee the shop pays" - so on a shop selling through both,
 * every FluentCart parcel was missing from the figure the merchant checks the courier's invoice
 * against, and on a shop selling through FluentCart alone the month was always empty.
 *
 * The same rule as the other shop's: a waybill made this month, whose courier fee the shop pays, with
 * the courier's own price as it gave it when the waybill was made, next to what the order charged the
 * buyer for the delivery. A waybill in another currency than the store's is counted apart, and one
 * with no price from the courier (added by its number) is named but left out of the sums.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\ShippingCosts;
use BulCommerce\Store;

final class DeliveryCosts {

	/** Waybills looked at for one month, as the WooCommerce side caps itself. */
	private const MAX_ORDERS = 3000;

	/**
	 * @return array{rows:array<int,array<string,mixed>>,totals:array<string,int|bool>}
	 */
	public function month( int $year, int $month ): array {
		$totals = array( 'count' => 0, 'cost' => 0, 'unpriced' => 0, 'free_count' => 0, 'free_cost' => 0, 'charged' => 0, 'other_currency' => 0, 'truncated' => false );
		$rows   = array();
		if ( ! Store::has_fluent() || ! class_exists( '\FluentCart\App\Models\OrderMeta' ) ) {
			return array(
				'rows'   => $rows,
				'totals' => $totals,
			);
		}
		$zone  = wp_timezone();
		$start = new \DateTimeImmutable( sprintf( '%04d-%02d-01 00:00:00', $year, $month ), $zone );
		$end   = $start->modify( '+1 month' );
		$utc   = new \DateTimeZone( 'UTC' );
		$from  = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$to    = $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$store = Store::currency();

		// The waybills, newest order first: the meta exists only on an order that was actually sent, so
		// this is bounded by what the shop ships rather than by what it sells. Which month a waybill
		// belongs to is the day the courier made it, which is inside the value and not a column.
		$found = \FluentCart\App\Models\OrderMeta::query()
			->where( 'meta_key', Shipment::META )
			->orderBy( 'order_id', 'desc' )
			->limit( self::MAX_ORDERS + 1 )
			->get();
		$ids = array();
		foreach ( $found as $row ) {
			$ids[] = (int) ( $row->order_id ?? 0 );
		}
		$ids               = array_values( array_unique( array_filter( $ids ) ) );
		$totals['truncated'] = count( $ids ) > self::MAX_ORDERS;
		$profiles            = CourierProfiles::all();
		foreach ( array_slice( $ids, 0, self::MAX_ORDERS ) as $id ) {
			$order = FluentOrder::find( $id );
			if ( ! $order ) {
				continue;
			}
			$waybill = Shipment::saved( $order->native() );
			if ( ! $waybill || '' === $waybill->number ) {
				continue;
			}
			$made = trim( (string) $waybill->created_at );
			if ( '' === $made || $made < $from || $made >= $to ) {
				continue;
			}
			if ( ShipmentRequest::PAYER_SENDER !== self::payer( $order, $waybill->courier ) ) {
				continue; // a waybill the receiver pays is not the shop's cost
			}
			$currency = $order->get_currency();
			if ( $currency !== $store || ( '' !== $waybill->currency && $waybill->currency !== $currency ) ) {
				++$totals['other_currency'];
				continue;
			}
			// What the order charged the buyer for the delivery. FluentCart keeps it in minor units, as
			// it keeps every amount, and has no notion of a partly refunded delivery line.
			$charged = max( 0, (int) round( (float) ( $order->native()->shipping_total ?? 0 ) ) );
			$free    = 0 === $charged;
			$cost    = $waybill->price_minor;
			$rows[]  = array(
				'id'      => $order->get_id(),
				'shop'    => Store::FLUENT,
				'number'  => $order->get_order_number(),
				'url'     => $order->edit_url(),
				'date'    => wp_date( 'd.m.Y', (int) strtotime( $made . ' UTC' ) ),
				'sort'    => (int) strtotime( $made . ' UTC' ),
				'courier' => ( $profiles[ $waybill->courier ] ?? null )?->name() ?? $waybill->courier,
				'waybill' => $waybill->number,
				'cost'    => $cost,
				'charged' => $charged,
				'free'    => $free,
			);
			++$totals['count'];
			$totals['charged'] += $charged;
			if ( null === $cost ) {
				++$totals['unpriced'];
			} else {
				$totals['cost'] += $cost;
			}
			if ( $free ) {
				++$totals['free_count'];
				$totals['free_cost'] += (int) $cost;
			}
		}
		return array(
			'rows'   => $rows,
			'totals' => $totals,
		);
	}

	/**
	 * Who paid the courier for this order's waybill.
	 *
	 * Recorded on the order since the waybill began recording it. A waybill made before that was built
	 * with the courier's own "paid by" setting, which is what the courier was told then, so that is the
	 * answer for it - and not today's setting applied to a parcel that is already delivered.
	 */
	private static function payer( FluentOrder $order, string $courier ): string {
		$recorded = (string) $order->get_meta( ShippingCosts::PAYER_META );
		if ( in_array( $recorded, array( ShipmentRequest::PAYER_SENDER, ShipmentRequest::PAYER_RECEIVER ), true ) ) {
			return $recorded;
		}
		$profile = CourierProfiles::all()[ $courier ] ?? null;
		return $profile && $profile->receiver_pays() ? ShipmentRequest::PAYER_RECEIVER : ShipmentRequest::PAYER_SENDER;
	}
}
