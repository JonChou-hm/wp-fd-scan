<?php
/**
 * Cash on delivery the couriers owe the shop, for the FluentCart side of it.
 *
 * The report is one screen for the whole shop, so this answers in exactly the shape the WooCommerce
 * ledger answers in and the page puts the two lists together. What a row means is not decided here:
 * when a waybill is due, collected or a problem is CodLedger's own rule, called with the courier's
 * last word about the parcel - so the two shops can never drift into saying different things about
 * the same parcel at the same courier.
 *
 * What is of FluentCart here is only where the facts are kept: the waybill on the order's meta, the
 * courier's last status on FluentCart's own shipment row, the payout the merchant confirmed on the
 * order beside it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Shipping\CodLedger;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Store;
use BulCommerce\Vat\Money;

final class Cod {

	/** Orders looked at (newest first), as on the WooCommerce side. */
	private const MAX_ORDERS = 3000;

	/** The last list stopped at MAX_ORDERS, so older orders were left out. */
	public bool $truncated = false;

	/**
	 * Rows of the report for the FluentCart orders, newest first.
	 *
	 * @param string $filter all|due|collected|problem|transit
	 * @return array<int,array<string,mixed>>
	 */
	public function rows( string $filter = 'all', string $search = '', ?int $since = null ): array {
		$orders = $this->orders( $since );
		$states = self::states_of( array_map( static fn( FluentOrder $o ): int => $o->get_id(), $orders ) );
		$rows   = array();
		foreach ( $orders as $order ) {
			$row = self::row( $order, $states[ $order->get_id() ] ?? null );
			if ( null !== $row ) {
				$rows[] = $row;
			}
		}
		return self::filter( $rows, $filter, $search );
	}

	/**
	 * The rows the merchant asked to see, out of rows already read.
	 *
	 * The figures at the head of the report are over the whole of it and the table is over what was
	 * asked for, so the screen reads the orders once and narrows the list here rather than asking the
	 * database a second time for the same orders.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 * @return array<int,array<string,mixed>>
	 */
	public static function filter( array $rows, string $filter = 'all', string $search = '' ): array {
		$search = trim( mb_strtolower( $search ) );
		$out    = array();
		foreach ( $rows as $row ) {
			if ( 'all' !== $filter && $row['status'] !== $filter ) {
				continue;
			}
			if ( '' !== $search && ! str_contains( mb_strtolower( $row['number'] . ' ' . $row['waybill'] . ' ' . $row['client'] ), $search ) ) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Figures for the report head, in the same keys the WooCommerce ledger uses.
	 *
	 * @return array<string,mixed>
	 */
	public function summary( ?int $now = null, ?array $rows = null ): array {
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
			'payout_days'            => array(),
		);
		$days        = array();
		foreach ( $rows ?? $this->rows() as $row ) {
			$amount = $row['sum'];
			if ( null === $amount ) {
				++$out['other_currency']; // a currency this shop cannot say in its own: listed, not summed
				continue;
			}
			if ( CodLedger::DUE === $row['status'] ) {
				$out['due'] += $amount;
				++$out['due_orders'];
			} elseif ( CodLedger::PROBLEM === $row['status'] ) {
				++$out['problems'];
			} elseif ( CodLedger::IN_TRANSIT === $row['status'] ) {
				$out['transit'] += $amount;
			} else {
				$settled           = (int) $row['settled'];
				$out['collected'] += $amount;
				if ( $settled >= $month_start ) {
					$out['collected_month'] += $amount;
					++$out['collected_month_orders'];
				}
				$sent = (int) $row['sent'];
				if ( $sent > 0 && $settled >= $now - 30 * DAY_IN_SECONDS && $settled >= $sent ) {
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
	 * Cash on delivery of the orders created in a period, for the dashboard.
	 *
	 * @return array{due:int,collected:int,transit:int,problems:int}
	 */
	public function totals( int $from, int $to ): array {
		$out = array( 'due' => 0, 'collected' => 0, 'transit' => 0, 'problems' => 0 );
		foreach ( $this->rows( 'all', '', $from ) as $row ) {
			if ( $row['ts'] > $to ) {
				continue;
			}
			if ( CodLedger::PROBLEM === $row['status'] ) {
				++$out['problems'];
				continue;
			}
			if ( null === $row['sum'] ) {
				continue; // left out of the money sums rather than added as a misleading 0
			}
			$key         = CodLedger::DUE === $row['status'] ? 'due' : ( CodLedger::COLLECTED === $row['status'] ? 'collected' : 'transit' );
			$out[ $key ] += (int) $row['sum'];
		}
		return $out;
	}

	/**
	 * Mark FluentCart orders as paid out by the courier, or undo it.
	 *
	 * @param int[] $ids
	 * @return int orders changed
	 */
	public function settle( array $ids, bool $settled, ?int $now = null ): int {
		$changed = 0;
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			$order = $id > 0 ? FluentOrder::find( $id ) : null;
			// Whatever was paid with, the courier collects what the waybill carries: the same rule the
			// report lists by, so no listed row can refuse to settle.
			if ( ! $order || self::amount_minor( $order ) <= 0 ) {
				continue;
			}
			$was = (int) $order->get_meta( CodLedger::SETTLED_META ) > 0;
			if ( $settled === $was ) {
				continue;
			}
			if ( $settled ) {
				$order->update_meta_data( CodLedger::SETTLED_META, $now ?? time() );
				$order->add_order_note( __( 'Cash on delivery marked as received from the courier.', 'bulcommerce' ) );
			} else {
				$order->delete_meta_data( CodLedger::SETTLED_META );
				$order->add_order_note( __( 'Cash on delivery marked as not yet received from the courier.', 'bulcommerce' ) );
			}
			$order->save();
			++$changed;
		}
		return $changed;
	}

	/* ------------------------------------------------------------------ one order */

	/**
	 * One row of the report, or null when this order does not belong in it.
	 *
	 * The courier's state is handed in by the caller on the live shop, and only looked up here when it
	 * is not: that keeps this testable with an order and a state and nothing else.
	 *
	 * @param string|null|false $state the courier's last state, false to look it up
	 * @return array<string,mixed>|null
	 */
	public static function row( FluentOrder $order, $state = false ): ?array {
		// Through the order, not through the model behind it: a screen that read every order's meta in
		// one query has handed it to the order, and this is what reads it from there.
		$saved   = $order->get_meta( Shipment::META );
		$waybill = Shipment::from_meta( $saved );
		$settled = (int) $order->get_meta( CodLedger::SETTLED_META );
		if ( ! $waybill && $settled <= 0 ) {
			return null;
		}
		if ( $order->has_status( array( 'cancelled', 'failed' ) ) || 'draft' === $order->status() ) {
			return null;
		}
		$amount = self::amount_minor( $order, $saved );
		if ( $amount <= 0 ) {
			return null;
		}
		$state   = false === $state ? self::courier_state( $order->get_id() ) : $state;
		$sent    = $waybill && '' !== $waybill->created_at ? (int) strtotime( $waybill->created_at . ' UTC' ) : 0;
		$courier = $waybill ? $waybill->courier : '';
		return array(
			'id'       => $order->get_id(),
			'shop'     => Store::FLUENT,
			'number'   => $order->get_order_number(),
			'client'   => $order->buyer_address()['name'],
			'courier'  => ( CourierProfiles::all()[ $courier ] ?? null )?->name() ?? $courier,
			'waybill'  => $waybill ? $waybill->number : '',
			'amount'   => $amount,
			'currency' => $order->get_currency(),
			'status'   => CodLedger::status_of( $state, $settled > 0 ),
			'created'  => $order->created_at() > 0 ? wp_date( 'd.m.Y', $order->created_at() ) : '',
			'ts'       => $order->created_at(),
			'sum'      => CodLedger::convert( $amount, $order->get_currency() ),
			'settled'  => $settled,
			'sent'     => $sent > 0 ? $sent : 0,
			'url'      => $order->edit_url(),
		);
	}

	/**
	 * What the courier collects on this order.
	 *
	 * The waybill's own figure, which is what the courier was actually told to collect. An order sent
	 * before that was written down falls back to what is left to pay on it, and only when it was an
	 * order paid on delivery: a card order carries no cash for the courier.
	 */
	public static function amount_minor( FluentOrder $order, $saved = false ): int {
		$saved = false === $saved ? $order->get_meta( Shipment::META ) : $saved;
		$cod   = is_array( $saved ) ? ( $saved['cod'] ?? null ) : null;
		if ( is_numeric( $cod ) ) {
			return max( 0, (int) $cod );
		}
		if ( ! Payments::is_cod( $order->get_payment_method() ) ) {
			return 0;
		}
		return max( 0, Money::to_minor( $order->get_total() - $order->get_total_refunded() ) );
	}

	/**
	 * The courier's last word about this order's parcel, as TrackingStatus names it.
	 *
	 * FluentCart keeps it on its own shipment row, where the carrier wrote it: the state in our own
	 * vocabulary beside the one in FluentCart's. The vocabulary of ours is read first, because it is
	 * the one the rule is written in; FluentCart's own word answers for a shipment a merchant moved by
	 * hand, and its five words say less than the couriers' nine, which is why it is the second choice.
	 */
	public static function courier_state( int $order_id ): ?string {
		if ( $order_id < 1 || ! class_exists( '\FluentCart\App\Models\Shipment' ) ) {
			return null;
		}
		$row = \FluentCart\App\Models\Shipment::query()
			->where( 'order_id', $order_id )
			->orderBy( 'id', 'desc' )
			->first();
		return $row ? self::state_of( $row ) : null;
	}

	/**
	 * What one shipment row says the parcel is doing.
	 *
	 * @param object $row
	 */
	private static function state_of( $row ): ?string {
		$meta = is_object( $row ) && is_array( $row->meta ) ? $row->meta : array();
		$ours = (string) ( $meta['tracking_status'] ?? '' );
		if ( '' !== $ours ) {
			return $ours;
		}
		return match ( (string) ( $row->status ?? '' ) ) {
			'delivered' => TrackingStatus::DELIVERED,
			'returned'  => TrackingStatus::RETURNED,
			'failed'    => TrackingStatus::PROBLEM,
			default     => null,
		};
	}

	/* ------------------------------------------------------------------ the orders */

	/**
	 * The FluentCart orders that can be in the report: a waybill of ours, or a payout recorded.
	 *
	 * @return FluentOrder[]
	 */
	private function orders( ?int $since = null ): array {
		$this->truncated = false;
		if ( ! class_exists( '\FluentCart\App\Models\OrderMeta' ) || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		// The rows themselves rather than a column of them: FluentCart answers a plucked column as a
		// collection, and a collection is not an array of what is in it.
		$found = \FluentCart\App\Models\OrderMeta::query()
			->whereIn( 'meta_key', array( Shipment::META, CodLedger::SETTLED_META ) )
			->orderBy( 'order_id', 'desc' )
			->limit( self::MAX_ORDERS )
			->get();
		$ids = array();
		foreach ( $found as $row ) {
			$id = absint( $row->order_id ?? 0 );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		if ( ! $ids ) {
			return array();
		}
		$ids = array_values( $ids );
		$this->truncated = count( $ids ) >= self::MAX_ORDERS;
		$rows            = \FluentCart\App\Models\Order::query()
			// The buyer's name and the customer come with the orders, rather than one query per row.
			->with( array( 'customer', 'billing_address', 'shipping_address' ) )
			->whereIn( 'id', $ids )
			->where( 'created_at', '>', gmdate( 'Y-m-d H:i:s', $since ?? time() - CodLedger::DAYS * DAY_IN_SECONDS ) )
			->orderBy( 'created_at', 'desc' )
			->limit( self::MAX_ORDERS )
			->get();
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = new FluentOrder( $row );
		}
		// The two meta values every row reads, in one query instead of two per order - FluentCart
		// answers getMeta() with a query of its own each time.
		FluentOrder::prime_many( $out, array( Shipment::META, CodLedger::SETTLED_META ) );
		return $out;
	}

	/**
	 * The courier's last word about each of these orders, in one query.
	 *
	 * @param int[] $ids
	 * @return array<int,?string> order id => state, or null when the courier has said nothing
	 */
	private static function states_of( array $ids ): array {
		$out = array();
		if ( ! $ids || ! class_exists( '\FluentCart\App\Models\Shipment' ) ) {
			return $out;
		}
		$rows = \FluentCart\App\Models\Shipment::query()
			->whereIn( 'order_id', array_map( 'intval', $ids ) )
			->orderBy( 'id', 'asc' )
			->get();
		foreach ( $rows as $row ) {
			// Ascending, so the newest shipment of an order is the one that stays.
			$out[ (int) ( $row->order_id ?? 0 ) ] = self::state_of( $row );
		}
		return $out;
	}
}
