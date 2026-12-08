<?php
/**
 * What the shop knows about one order's parcel, whichever shop took the order.
 *
 * The two pages a buyer opens - "where is my parcel" and "I am withdrawing from this purchase" - read
 * an order rather than change it: the waybill, what the courier has said, where the parcel is going,
 * what is in it. All of that is kept in the same places by both shops, because the courier side of
 * this plugin does not know which shop it is serving: the waybill is the same record under the same
 * key on the order. Only two things differ - what the courier's own history is read out of, and when a
 * parcel counts as delivered - so only those two ask the shop.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Tracking;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\Waybill;
use BulCommerce\Shipping\WaybillService;
use BulCommerce\Store;

final class Parcel {

	/** The waybill on this order, or null while there is none. */
	public static function waybill( SaleOrder $order ): ?Waybill {
		// The same meta key in both shops: whoever made the waybill wrote the same record.
		$data = $order->get_meta( WaybillService::META );
		return is_array( $data ) && ! empty( $data['number'] ) ? Waybill::from_array( $data ) : null;
	}

	/**
	 * What the courier has said about this parcel so far, oldest first.
	 *
	 * On the WooCommerce side the plugin watches the parcel itself and keeps every change it saw. On
	 * FluentCart the news goes to FluentCart, which keeps the last word on its own shipment row, so
	 * there is one line rather than a history - which is what it has, said plainly.
	 *
	 * @return array<int,array{state:string,text:string,place:string,at:string}>
	 */
	public static function log( SaleOrder $order ): array {
		if ( Store::FLUENT === $order->shop() ) {
			return class_exists( '\BulCommerce\FluentCart\Tracking' )
				? \BulCommerce\FluentCart\Tracking::log( $order )
				: array();
		}
		$out = array();
		$log = $order->get_meta( WaybillService::LOG_META );
		foreach ( is_array( $log ) ? $log : array() as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$out[] = array(
				'state' => (string) ( $entry['state'] ?? '' ),
				'text'  => (string) ( $entry['text'] ?? '' ),
				'place' => (string) ( $entry['place'] ?? '' ),
				'at'    => (string) ( $entry['at'] ?? '' ),
			);
		}
		return $out;
	}

	/** The courier's last word about the parcel, as TrackingStatus names it, or '' when there is none. */
	public static function state( SaleOrder $order ): string {
		$waybill = self::waybill( $order );
		$state   = null !== $waybill && null !== $waybill->status ? $waybill->status->state : '';
		if ( '' !== $state ) {
			return $state;
		}
		// FluentCart keeps the courier's last state itself; a waybill read back from the order carries
		// no status with it, so the last line of the history is what the parcel is doing.
		$log = self::log( $order );
		return $log ? (string) ( $log[ array_key_last( $log ) ]['state'] ?? '' ) : '';
	}

	/** Whether the parcel has arrived. */
	public static function delivered( SaleOrder $order ): bool {
		return TrackingStatus::DELIVERED === self::state( $order );
	}

	/**
	 * When the parcel reached the buyer, as a unix moment, or 0 while it has not.
	 *
	 * What the plugin wrote down when it saw the order reach a delivered state outranks everything;
	 * otherwise each shop is asked what it knows, because only it knows.
	 */
	public static function delivered_at( SaleOrder $order ): int {
		$marked = (int) $order->get_meta( \BulCommerce\Orders\Withdrawal\WithdrawalPage::META_DELIVERED );
		if ( $marked > 0 ) {
			return $marked;
		}
		if ( Store::FLUENT === $order->shop() ) {
			$arrived = class_exists( '\BulCommerce\FluentCart\Tracking' ) ? \BulCommerce\FluentCart\Tracking::delivered_at( $order ) : 0;
			if ( $arrived > 0 ) {
				return $arrived;
			}
			// Nothing said the parcel arrived, so the best the shop has is when the order was finished or
			// paid - the same ladder the WooCommerce side climbs for an order delivered before any of
			// this was recorded. FluentCart keeps those as days of its own, so a day begins at midnight
			// in the shop's own time.
			foreach ( array( $order->completed_date(), $order->paid_date() ) as $day ) {
				if ( '' === $day ) {
					continue;
				}
				$moment = strtotime( get_gmt_from_date( $day . ' 00:00:00' ) . ' UTC' );
				if ( false !== $moment ) {
					return (int) $moment;
				}
			}
			return $order->created_at();
		}
		$native = $order->native();
		if ( ! $native instanceof \WC_Order ) {
			return 0;
		}
		$date = $native->get_date_completed() ?? $native->get_date_paid() ?? $native->get_date_created();
		return $date ? (int) $date->getTimestamp() : 0;
	}

	/** The recipient's name, as the parcel carries it. */
	public static function recipient( SaleOrder $order ): string {
		$native = $order->native();
		if ( $native instanceof \WC_Order ) {
			return trim( $native->get_formatted_shipping_full_name() ) ?: trim( $native->get_formatted_billing_full_name() );
		}
		return trim( (string) ( $order->buyer_address()['name'] ?? '' ) );
	}

	/** Where the parcel is going, in one line: the office it was sent to, or the street and the town. */
	public static function destination( SaleOrder $order ): string {
		$delivery = self::delivery( $order );
		if ( $delivery instanceof Delivery && '' !== $delivery->office_name ) {
			return $delivery->office_name;
		}
		$native = $order->native();
		if ( $native instanceof \WC_Order ) {
			$city = $native->get_shipping_city() ?: $native->get_billing_city();
			$line = $native->get_shipping_address_1() ?: $native->get_billing_address_1();
			return trim( $line . ( '' !== $city ? ', ' . $city : '' ) );
		}
		if ( $delivery instanceof Delivery ) {
			return $delivery->summary();
		}
		$address = $order->buyer_address();
		return trim( (string) ( $address['address'] ?? '' ) );
	}

	/** How it is being delivered, in the words the buyer saw at the checkout. */
	public static function method( SaleOrder $order ): string {
		$native = $order->native();
		if ( $native instanceof \WC_Order ) {
			return (string) $native->get_shipping_method();
		}
		return class_exists( '\BulCommerce\FluentCart\Tracking' ) ? \BulCommerce\FluentCart\Tracking::method( $order ) : '';
	}

	/** The delivery the buyer chose, in the courier's terms. */
	public static function delivery( SaleOrder $order ): ?Delivery {
		$data = $order->get_meta( Delivery::ORDER_META );
		return Delivery::from_array( is_array( $data ) ? $data : null );
	}
}
