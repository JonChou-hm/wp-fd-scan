<?php
/**
 * What the shop paid the couriers in a month: every waybill made that month whose
 * courier fee the shop pays (free delivery, or delivery charged in the order), with the
 * courier's price as the courier gave it when the waybill was made, next to what the
 * order charged the buyer for the delivery.
 *
 * A waybill the receiver pays is not the shop's cost. A waybill added by its number
 * (made elsewhere) has no price from the courier and is counted apart; so is a price in another
 * currency than the store's. A waybill removed without cancelling it at the courier is still
 * billed and still counted.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Vat\Money;

final class ShippingCosts {

	/** Who paid the courier for the order's waybill: "sender" or "receiver", recorded when it was made. */
	public const PAYER_META = '_bulcom_waybill_payer';

	/** Orders looked at for one month. */
	private const MAX_ORDERS = 3000;

	/**
	 * Who pays the courier for the order's waybill. Waybills made before it was recorded: worked
	 * out the way the waybill was built — the merchant's choice for the order, the checkout's
	 * record, then the courier settings.
	 */
	public static function payer( \WC_Order $order, ?string $courier = null ): string {
		$recorded = (string) $order->get_meta( self::PAYER_META );
		if ( in_array( $recorded, array( ShipmentRequest::PAYER_SENDER, ShipmentRequest::PAYER_RECEIVER ), true ) ) {
			return $recorded;
		}
		$chosen = (string) ( Admin\ShipmentEditor::options( $order )['payer'] ?? '' );
		if ( in_array( $chosen, array( ShipmentRequest::PAYER_SENDER, ShipmentRequest::PAYER_RECEIVER ), true ) ) {
			return $chosen;
		}
		$profile = null !== $courier ? ( CourierProfiles::all()[ $courier ] ?? null ) : null;
		if ( $profile ) {
			$checkout = WaybillService::checkout_payer( $order, $profile );
			if ( null !== $checkout ) {
				return $checkout;
			}
			if ( $profile->supports( 'receiver_pays' ) ) {
				return $profile->receiver_pays() ? ShipmentRequest::PAYER_RECEIVER : ShipmentRequest::PAYER_SENDER;
			}
			return ShipmentRequest::PAYER_SENDER;
		}
		foreach ( $order->get_items( 'shipping' ) as $line ) {
			if ( 'yes' === (string) $line->get_meta( '_bulcom_receiver_pays' ) ) {
				return ShipmentRequest::PAYER_RECEIVER;
			}
		}
		return ShipmentRequest::PAYER_SENDER;
	}

	/**
	 * The month's waybills the shop paid for.
	 *
	 * @return array{
	 *   rows: array<int,array{id:int,number:string,url:string,date:string,courier:string,waybill:string,cost:?int,charged:int,free:bool,shop?:string}>,
	 *   totals: array{count:int,cost:int,unpriced:int,free_count:int,free_cost:int,charged:int,difference:int,other_currency:int,truncated:bool}
	 * }
	 */
	public function month( int $year, int $month ): array {
		$key    = 'bulcom_ship_costs_' . md5( $year . '-' . $month . '|' . \BulCommerce\Store::currency() . '|' . (int) get_option( \BulCommerce\Admin\DashboardData::GENERATION, 0 ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['rows'], $cached['totals'] ) ) {
			return $cached;
		}
		// Both shops: this plugin makes the waybill on a FluentCart order with the same courier, the same
		// account and the same price, and the shop pays for it out of the same till. Counted here one
		// after the other and summed once, so the month is the month.
		$report = self::empty_month();
		$report = self::add( $report, $this->woo_month( $year, $month ) );
		if ( \BulCommerce\Store::has_fluent() ) {
			$report = self::add( $report, ( new \BulCommerce\FluentCart\DeliveryCosts() )->month( $year, $month ) );
		}
		$report['totals']['difference'] = $report['totals']['charged'] - $report['totals']['cost'];
		// Newest waybill first, whichever shop it belongs to.
		usort( $report['rows'], static fn( array $a, array $b ) => array( $b['sort'] ?? 0, $b['id'] ) <=> array( $a['sort'] ?? 0, $a['id'] ) );
		set_transient( $key, $report, 10 * MINUTE_IN_SECONDS );
		return $report;
	}

	/** @return array{rows:array<int,array<string,mixed>>,totals:array<string,int|bool>} */
	private static function empty_month(): array {
		return array(
			'rows'   => array(),
			'totals' => array( 'count' => 0, 'cost' => 0, 'unpriced' => 0, 'free_count' => 0, 'free_cost' => 0, 'charged' => 0, 'difference' => 0, 'other_currency' => 0, 'truncated' => false ),
		);
	}

	/**
	 * One shop's month added to the report.
	 *
	 * @param array{rows:array<int,array<string,mixed>>,totals:array<string,int|bool>} $report
	 * @param array{rows:array<int,array<string,mixed>>,totals:array<string,int|bool>} $part
	 * @return array{rows:array<int,array<string,mixed>>,totals:array<string,int|bool>}
	 */
	private static function add( array $report, array $part ): array {
		$report['rows'] = array_merge( $report['rows'], array_values( (array) $part['rows'] ) );
		foreach ( array( 'count', 'cost', 'unpriced', 'free_count', 'free_cost', 'charged', 'other_currency' ) as $sum ) {
			$report['totals'][ $sum ] = (int) $report['totals'][ $sum ] + (int) ( $part['totals'][ $sum ] ?? 0 );
		}
		$report['totals']['truncated'] = (bool) $report['totals']['truncated'] || ! empty( $part['totals']['truncated'] );
		return $report;
	}

	/**
	 * The WooCommerce half of the month.
	 *
	 * @return array{rows:array<int,array<string,mixed>>,totals:array<string,int|bool>}
	 */
	private function woo_month( int $year, int $month ): array {
		// Read off WooCommerce orders, so a shop without it has none to show.
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return self::empty_month();
		}
		$zone  = wp_timezone();
		$start = new \DateTimeImmutable( sprintf( '%04d-%02d-01 00:00:00', $year, $month ), $zone );
		$end   = $start->modify( '+1 month' );
		$utc   = new \DateTimeZone( 'UTC' );
		$from  = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$to    = $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$store = get_woocommerce_currency();

		// A waybill is made after its order: orders from two months before can still have one this month.
		$ids = wc_get_orders(
			array(
				'date_created' => $start->modify( '-60 days' )->getTimestamp() . '...' . $end->getTimestamp(),
				'type'         => 'shop_order',
				'status'       => array_keys( wc_get_order_statuses() ),
				'limit'        => self::MAX_ORDERS + 1,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'return'       => 'ids',
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only orders that had a waybill.
					'relation' => 'OR',
					array(
						'key'     => WaybillService::META,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => WaybillService::HISTORY_META,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$truncated = count( $ids ) > self::MAX_ORDERS;

		$profiles = CourierProfiles::all();
		$rows     = array();
		$totals   = array( 'count' => 0, 'cost' => 0, 'unpriced' => 0, 'free_count' => 0, 'free_cost' => 0, 'charged' => 0, 'difference' => 0, 'other_currency' => 0, 'truncated' => $truncated );
		foreach ( array_slice( $ids, 0, self::MAX_ORDERS ) as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			// The waybill in use, and those removed without cancelling at the courier (the courier bills them).
			$made = array();
			$live = WaybillService::active( $order );
			if ( $live ) {
				$made[] = array( $live, self::payer( $order, $live->courier ) );
			}
			foreach ( WaybillService::history( $order ) as $entry ) {
				if ( 'forgotten' === ( $entry['ended'] ?? '' ) ) {
					$old    = Waybill::from_array( $entry );
					$made[] = array( $old, in_array( $entry['payer'] ?? '', array( ShipmentRequest::PAYER_SENDER, ShipmentRequest::PAYER_RECEIVER ), true ) ? $entry['payer'] : self::payer( $order, $old->courier ) );
				}
			}
			$charged_once = false;
			foreach ( $made as [ $waybill, $payer ] ) {
				if ( $waybill->created_at < $from || $waybill->created_at >= $to || ShipmentRequest::PAYER_SENDER !== $payer ) {
					continue;
				}
				// Sums in the store's currency only: an order or price in another (lev before the euro) is listed apart.
				$currency = $order->get_currency();
				if ( $currency !== $store || ( '' !== $waybill->currency && $waybill->currency !== $currency ) ) {
					++$totals['other_currency'];
					continue;
				}
				// What the buyer paid for delivery, less refunds, counted once per order.
				$charged      = $charged_once ? 0 : max( 0, Money::to_minor( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() - (float) $order->get_total_shipping_refunded() ) );
				$charged_once = true;
				$free         = 0 === Money::to_minor( (float) $order->get_shipping_total() );
				$cost         = $waybill->price_minor;
				$rows[]       = array(
					'id'      => $order->get_id(),
					'shop'    => \BulCommerce\Store::WOO,
					'sort'    => (int) strtotime( $waybill->created_at . ' UTC' ),
					'number'  => (string) $order->get_order_number(),
					'url'     => $order->get_edit_order_url(),
					'date'    => wp_date( 'd.m.Y', (int) strtotime( $waybill->created_at . ' UTC' ) ),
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
		}
		return array(
			'rows'   => $rows,
			'totals' => $totals,
		);
	}
}
