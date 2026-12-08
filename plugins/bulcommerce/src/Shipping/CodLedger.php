<?php
/**
 * Cash on delivery the couriers owe the shop.
 *
 * An order paid on delivery and sent with a waybill is:
 *  - in transit while the parcel is on the way;
 *  - due once the courier delivered it (the courier collected the cash) until
 *    the merchant marks the amount as received from the courier;
 *  - collected after that;
 *  - a problem when the parcel is returning, returned or lost.
 * The couriers' payout reports are not read: the merchant confirms the payout.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Vat\Money;

final class CodLedger {

	/** Unix time the merchant confirmed the courier paid the amount out. */
	public const SETTLED_META = '_bulcom_cod_settled';

	public const IN_TRANSIT = 'transit';
	public const DUE        = 'due';
	public const COLLECTED  = 'collected';
	public const PROBLEM    = 'problem';

	/** Orders looked at (newest first). */
	private const MAX_ORDERS = 3000;

	/** How far back the report looks. */
	public const DAYS = 365;

	/** The last list of orders stopped at MAX_ORDERS (older ones left out). */
	public bool $truncated = false;

	public static function status( \WC_Order $order ): string {
		return self::status_of( WaybillService::active( $order )?->status?->state, (int) $order->get_meta( self::SETTLED_META ) > 0 );
	}

	/**
	 * The rule itself, out of any one shop's order.
	 *
	 * A payout the merchant has confirmed is the end of the story whatever the parcel says afterwards;
	 * otherwise the courier's own last word decides, and a parcel nobody has news of is still travelling.
	 *
	 * @param string|null $state the courier's state, as TrackingStatus names it
	 */
	public static function status_of( ?string $state, bool $settled ): string {
		if ( $settled ) {
			return self::COLLECTED;
		}
		if ( in_array( $state, array( TrackingStatus::RETURNING, TrackingStatus::RETURNED, TrackingStatus::PROBLEM ), true ) ) {
			return self::PROBLEM;
		}
		return TrackingStatus::DELIVERED === $state ? self::DUE : self::IN_TRANSIT;
	}

	public static function status_label( string $status ): string {
		return match ( $status ) {
			self::DUE       => __( 'Due', 'bulcommerce' ),
			self::COLLECTED => __( 'Collected', 'bulcommerce' ),
			self::PROBLEM   => __( 'Problem', 'bulcommerce' ),
			default         => __( 'In transit', 'bulcommerce' ),
		};
	}

	/**
	 * Cash-on-delivery orders sent with a waybill since $since.
	 *
	 * @return \WC_Order[]
	 */
	public function orders( ?int $since = null ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array(); // a shop without WooCommerce has no WooCommerce orders to report on
		}
		$orders = wc_get_orders(
			array(
				'date_created'   => '>' . ( $since ?? time() - self::DAYS * DAY_IN_SECONDS ),
				'type'           => 'shop_order',
				'limit'          => self::MAX_ORDERS,
				'orderby'        => 'date',
				'order'          => 'DESC',
				// Only orders with a waybill or a recorded payout count towards the limit.
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the report needs exactly these orders.
					'relation' => 'OR',
					array(
						'key'     => WaybillService::META,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => self::SETTLED_META,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$this->truncated = count( $orders ) >= self::MAX_ORDERS;
		return array_values( array_filter( $orders, static fn( $o ) => $o instanceof \WC_Order && ! in_array( $o->get_status(), array( 'cancelled', 'failed', 'checkout-draft' ), true ) && self::amount_minor( $o ) > 0 && ( WaybillService::active( $o ) || (int) $o->get_meta( self::SETTLED_META ) > 0 ) ) );
	}

	/**
	 * Amount the courier collects: what the waybill carries as cash on delivery. Older waybills
	 * without that record: the order total less refunds, for cash-on-delivery orders only.
	 */
	public static function amount_minor( \WC_Order $order ): int {
		$recorded = $order->get_meta( WaybillService::COD_META );
		if ( '' !== $recorded && null !== $recorded ) {
			return max( 0, (int) $recorded );
		}
		if ( 'cod' !== $order->get_payment_method() ) {
			return 0;
		}
		return Money::to_minor( (float) $order->get_total() - (float) $order->get_total_refunded() );
	}

	/**
	 * The amount in the store's currency, for sums: leva and euro convert at the fixed rate
	 * (orders from before the euro), any other currency is left out (null).
	 */
	public static function amount_in_store_currency( \WC_Order $order ): ?int {
		return self::convert( self::amount_minor( $order ), $order->get_currency() );
	}

	/**
	 * An amount in the store's currency, or null when it cannot be said in it.
	 *
	 * Leva and euro are the same money at the fixed rate, which is what an order from before the
	 * changeover is. Any other currency is left out of a sum rather than added at a rate nobody fixed.
	 */
	public static function convert( int $amount, string $from, string $to = '' ): ?int {
		// The shop's own currency when the caller does not name one. Asking the order's own currency
		// instead - which is what a shop without WooCommerce used to get - made every amount look as if
		// it were already in the shop's money, so leva were added to a euro total as euro.
		$to = '' !== $to ? $to : \BulCommerce\Store::currency();
		if ( $from === $to ) {
			return $amount;
		}
		$fixed = 1.95583;
		if ( 'BGN' === $from && 'EUR' === $to ) {
			return (int) round( $amount / $fixed );
		}
		if ( 'EUR' === $from && 'BGN' === $to ) {
			return (int) round( $amount * $fixed );
		}
		return null;
	}

	/**
	 * Rows of the report.
	 *
	 * @param string $filter all|due|collected|problem|transit
	 * @return array<int,array{id:int,shop:string,number:string,client:string,courier:string,waybill:string,amount:int,status:string,created:string,ts:int,sum:?int,url:string}>
	 */
	/** @param \WC_Order[]|null $orders already loaded orders (the report page loads them once) */
	public function rows( string $filter = 'all', string $search = '', ?array $orders = null ): array {
		$search = trim( mb_strtolower( $search ) );
		$rows   = array();
		foreach ( $orders ?? $this->orders() as $order ) {
			$status = self::status( $order );
			if ( 'all' !== $filter && $status !== $filter ) {
				continue;
			}
			$waybill = WaybillService::active( $order );
			$row     = array(
				'id'      => $order->get_id(),
				// Which shop the order is in: an order id is a shop's own counting, and the same number
				// exists in the other one. Everything that acts on a row reads this first.
				'shop'    => \BulCommerce\Store::WOO,
				'number'  => (string) $order->get_order_number(),
				'client'  => trim( $order->get_formatted_billing_full_name() ) ?: $order->get_billing_company(),
				'courier' => ( CourierProfiles::all()[ (string) $waybill?->courier ] ?? null )?->name() ?? (string) $waybill?->courier,
				'waybill' => (string) $waybill?->number,
				'amount'  => self::amount_minor( $order ),
				'currency' => $order->get_currency(),
				'status'  => $status,
				'created' => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd.m.Y' ) : '',
				'ts'      => $order->get_date_created()?->getTimestamp() ?? 0,
				// The amount in the store's currency, worked out here while the order is loaded: a page
				// that sums the rows should not have to load every order again to add them up.
				'sum'     => self::amount_in_store_currency( $order ),
				'url'     => (string) $order->get_edit_order_url(),
			);
			if ( '' !== $search && ! str_contains( mb_strtolower( $row['number'] . ' ' . $row['waybill'] . ' ' . $row['client'] ), $search ) ) {
				continue;
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Figures for the report head and the dashboard.
	 *
	 * @return array{due:int,due_orders:int,collected_month:int,collected_month_orders:int,problems:int,avg_days:?float,transit:int,collected:int,other_currency:int,payout_days:array<int,float>}
	 */
	/** @param \WC_Order[]|null $orders already loaded orders */
	public function summary( ?int $now = null, ?array $orders = null ): array {
		$now         = $now ?? time();
		$month_start = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->modify( 'first day of this month' )->setTime( 0, 0 )->getTimestamp();
		$out         = array(
			'due'                    => 0,
			'due_orders'             => 0,
			'collected_month'        => 0,
			'collected_month_orders' => 0,
			'problems'               => 0,
			'avg_days'               => null,
			'transit'                => 0,
			'collected'              => 0,
			'other_currency'         => 0,
			// The days each payout took, so two shops' figures can be averaged together rather than
			// averaging two averages, which is not the same number.
			'payout_days'            => array(),
		);
		$days        = array();
		foreach ( $orders ?? $this->orders() as $order ) {
			$status = self::status( $order );
			$amount = self::amount_in_store_currency( $order );
			if ( null === $amount ) {
				++$out['other_currency']; // not added to sums in the store's currency
				continue;
			}
			if ( self::DUE === $status ) {
				$out['due'] += $amount;
				++$out['due_orders'];
			} elseif ( self::PROBLEM === $status ) {
				++$out['problems'];
			} elseif ( self::IN_TRANSIT === $status ) {
				$out['transit'] += $amount;
			} else {
				$settled           = (int) $order->get_meta( self::SETTLED_META );
				$out['collected'] += $amount;
				if ( $settled >= $month_start ) {
					$out['collected_month'] += $amount;
					++$out['collected_month_orders'];
				}
				$sent = WaybillService::active( $order )?->created_at;
				$sent = $sent ? strtotime( $sent . ' UTC' ) : false; // stored in UTC, like every other reader
				if ( $sent && $settled >= $now - 30 * DAY_IN_SECONDS && $settled >= $sent ) {
					$days[] = ( $settled - $sent ) / DAY_IN_SECONDS;
				}
			}
		}
		$out['payout_days'] = $days;
		if ( $days ) {
			$out['avg_days'] = round( array_sum( $days ) / count( $days ), 1 );
		}
		return $out;
	}

	/**
	 * Cash on delivery of the orders created in a period (dashboard).
	 *
	 * @return array{due:int,collected:int,transit:int,problems:int}
	 */
	public function totals( int $from, int $to ): array {
		$out = array( 'due' => 0, 'collected' => 0, 'transit' => 0, 'problems' => 0 );
		foreach ( $this->orders( $from ) as $order ) {
			$created = $order->get_date_created()?->getTimestamp() ?? 0;
			if ( $created > $to ) {
				continue;
			}
			$status = self::status( $order );
			if ( self::PROBLEM === $status ) {
				++$out['problems'];
				continue;
			}
			$amount = self::amount_in_store_currency( $order );
			if ( null === $amount ) {
				continue; // a currency we cannot convert to the store's: leave it out of the money sums rather than adding a misleading 0
			}
			$key         = self::DUE === $status ? 'due' : ( self::COLLECTED === $status ? 'collected' : 'transit' );
			$out[ $key ] += $amount;
		}
		return $out;
	}

	/**
	 * Mark orders as paid out by the courier (or undo it).
	 *
	 * @param int[] $ids
	 * @return int orders changed
	 */
	public function settle( array $ids, bool $settled, ?int $now = null ): int {
		$changed = 0;
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			$order = $id ? wc_get_order( $id ) : null;
			// Whatever the payment method, the courier collects what the waybill carries:
			// the same rule the report lists by, so no listed row can refuse to settle.
			if ( ! $order instanceof \WC_Order || self::amount_minor( $order ) <= 0 ) {
				continue;
			}
			$was = (int) $order->get_meta( self::SETTLED_META ) > 0;
			if ( $settled === $was ) {
				continue;
			}
			if ( $settled ) {
				$order->update_meta_data( self::SETTLED_META, $now ?? time() );
				$order->add_order_note( __( 'Cash on delivery marked as received from the courier.', 'bulcommerce' ), false, true );
			} else {
				$order->delete_meta_data( self::SETTLED_META );
				$order->add_order_note( __( 'Cash on delivery marked as not yet received from the courier.', 'bulcommerce' ), false, true );
			}
			$order->save();
			++$changed;
		}
		return $changed;
	}
}
