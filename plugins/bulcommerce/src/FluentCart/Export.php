<?php
/**
 * The FluentCart orders of a period, as the orders CSV writes them.
 *
 * The export was built when there was only one shop to export, and it asked WooCommerce for the
 * orders. On a shop running both, every FluentCart order was missing from the file and nothing said
 * so - which matters most in the one job the file is for: checking a courier's invoice against what
 * was really sent and really collected.
 *
 * The columns are the same ones, in the same order, filled from FluentCart's own fields and from
 * the waybill this plugin keeps on its orders. The last column names the shop a row came from, so a
 * merchant can tell them apart and a spreadsheet can sort by it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Documents\DocumentService;
use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Shipping\CourierProfiles;

final class Export {

	/** Read in batches, as the WooCommerce side is: a year of orders must not arrive in memory at once. */
	private const BATCH = 200;

	/**
	 * One row per FluentCart order of the period, a batch at a time.
	 *
	 * @return \Generator<int,list<string>>
	 */
	public static function rows( string $from, string $to, ?DocumentService $service = null ): \Generator {
		if ( ! \BulCommerce\Store::has_fluent() || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return;
		}
		// The same narrowing the WooCommerce query is given, read from the same filter: a status and a
		// payment method the merchant asked for apply to both shops or the file is answering two
		// different questions at once.
		$args    = (array) apply_filters( 'bulcommerce_transfer_order_args', array() );
		$status  = self::statuses( $args );
		$paid_by = (string) ( $args['payment_method'] ?? '' );
		$offset  = 0;
		do {
			$query = \FluentCart\App\Models\Order::query()
				// Loaded with the order, not one query per row: every row asks for the buyer's name,
				// telephone and e-mail, and a year of orders would otherwise cost two queries each.
				->with( array( 'billing_address', 'shipping_address', 'customer' ) )
				// The days the merchant asked for are the shop's own and FluentCart keeps its timestamps in
				// UTC, so the bounds are converted rather than written out as text: compared as text, a
				// Bulgarian shop's file loses the orders of the first three hours of each day it covers
				// and takes in the small hours of the day after - which is exactly the kind of error that
				// cannot be seen in the file, only in the courier's invoice not adding up.
				->whereBetween( 'created_at', array( FluentOrder::utc_start( $from ), FluentOrder::utc_end( $to ) ) );
			if ( $status ) {
				$query = $query->whereIn( 'status', $status );
			}
			if ( '' !== $paid_by ) {
				$query = $query->where( 'payment_method', self::payment_slug( $paid_by ) );
			}
			$found = $query
				->orderBy( 'id', 'asc' )
				->offset( $offset )
				->limit( self::BATCH )
				->get();
			$read   = is_countable( $found ) ? count( $found ) : 0;
			$offset += self::BATCH;
			foreach ( $found as $native ) {
				if ( ! is_object( $native ) ) {
					continue;
				}
				$order = new FluentOrder( $native );
				/**
				 * Whether this order belongs in the file, asked exactly as it is asked of a WooCommerce
				 * one. The paid edition narrows the file by courier and by "only the ones collected on
				 * delivery"; without this the merchant's filters would shape one shop's half of the file
				 * and let the other shop's through whole.
				 *
				 * @param bool                            $keep
				 * @param \BulCommerce\Orders\SaleOrder $order
				 */
				if ( ! apply_filters( 'bulcommerce_transfer_keep_order', true, $order ) ) {
					continue;
				}
				yield self::row( $order, $native, $service );
			}
			unset( $found );
		} while ( $read >= self::BATCH );
	}

	/**
	 * The statuses the filter asked for, in FluentCart's own words.
	 *
	 * WooCommerce's are given with or without its "wc-" prefix and the two shops name most states
	 * alike; one that FluentCart does not know simply matches nothing, which is the honest outcome
	 * of asking for it.
	 *
	 * @param array<string,mixed> $args
	 * @return list<string>
	 */
	private static function statuses( array $args ): array {
		$asked = $args['status'] ?? '';
		$asked = is_array( $asked ) ? $asked : ( '' === $asked ? array() : array( $asked ) );
		$out   = array();
		foreach ( $asked as $one ) {
			$one = (string) preg_replace( '/^wc-/', '', (string) $one );
			// The one state the two shops spell differently. Asked for "cancelled", a shop would get every
			// cancelled WooCommerce order and not one of FluentCart's, and the file would say so nowhere.
			$one = 'cancelled' === $one ? 'canceled' : $one;
			if ( '' !== $one ) {
				$out[] = $one;
			}
		}
		return $out;
	}

	/** A payment method as WooCommerce names it, in FluentCart's own word for the same thing. */
	private static function payment_slug( string $method ): string {
		return 'cod' === $method ? Payments::COD : $method;
	}

	/**
	 * @param mixed $native FluentCart's own order model, for the figures the interface does not carry
	 * @return list<string>
	 */
	private static function row( FluentOrder $order, $native, ?DocumentService $service ): array {
		$saved    = $order->get_meta( Shipment::META );
		$saved    = is_array( $saved ) ? $saved : array();
		$waybill  = Shipment::from_meta( $saved );
		$courier  = (string) ( $saved['courier'] ?? ( $waybill ? $waybill->courier : '' ) );
		$profile  = '' !== $courier ? ( CourierProfiles::all()[ $courier ] ?? null ) : null;
		$address  = $order->buyer_address();
		$document = $service ? $service->sale_record( $order->get_id(), \BulCommerce\Store::FLUENT ) : null;
		$cod      = $saved['cod'] ?? null;
		$money    = static fn( $minor ): string => is_numeric( $minor ) ? \BulCommerce\Vat\Money::to_decimal( (int) $minor ) : '';

		return array(
			$order->get_order_number(),
			$order->created_at() > 0 ? (string) wp_date( 'Y-m-d H:i', $order->created_at() ) : '',
			$order->status(),
			(string) ( $address['name'] ?? '' ),
			(string) ( $address['phone'] ?? '' ),
			(string) ( $address['email'] ?? '' ),
			$profile ? $profile->name() : $courier,
			(string) ( $saved['type'] ?? '' ),
			(string) ( $saved['city_name'] ?? ( $address['city'] ?? '' ) ),
			(string) ( '' !== (string) ( $saved['office_name'] ?? '' ) ? $saved['office_name'] : ( $address['address_1'] ?? '' ) ),
			$waybill ? $waybill->number : '',
			$money( $cod ),
			$order->get_payment_method_title(),
			$money( $native->shipping_total ?? null ),
			number_format( $order->get_total(), 2, '.', '' ),
			$money( $native->tax_total ?? null ),
			$order->get_currency(),
			$document ? $document->formatted_number() : '',
			\BulCommerce\Store::FLUENT,
		);
	}
}
