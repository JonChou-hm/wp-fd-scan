<?php
/**
 * Auto-reporting of cash-on-delivery outcomes to the Guard network.
 *
 * A daily WP-Cron job walks the recent cash-on-delivery orders that carry a
 * waybill and, once the waybill has a final status (the hourly tracking cron
 * keeps it fresh), sends one /signal to the network. Each order is marked
 * reported so it is not sent twice; the server also de-duplicates by
 * order_ref + courier, so a re-send is harmless.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Guard;

use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\WaybillService;
use BulCommerce\Vat\Money;

final class GuardReporter {

	public const SCAN_HOOK     = 'bulcom_guard_report_scan';
	public const REPORTED_META = '_bulcom_guard_reported';

	/** One scan at a time: a run that outlasts the daily tick must not overlap the next. */
	private const SCAN_LOCK = 'bulcom_guard_scan_lock';

	/** Most risk signals to send in one daily run, so a backlog never makes hundreds of blocking calls at once. */
	private const MAX_SIGNALS_PER_RUN = 40;

	public function register(): void {
		add_action( self::SCAN_HOOK, array( $this, 'scan' ) );
		if ( ! wp_next_scheduled( self::SCAN_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::SCAN_HOOK );
		}
	}

	/** Whether this parcel has reached a state it will not leave, which is the only kind worth judging. */
	private static function is_final( string $state ): bool {
		return in_array( $state, array( TrackingStatus::DELIVERED, TrackingStatus::RETURNED, TrackingStatus::CANCELLED ), true );
	}

	/** Normalised final state → the outcome the network expects (null = do not report). */
	private static function outcome( string $state ): ?string {
		return match ( $state ) {
			TrackingStatus::DELIVERED => 'delivered',
			TrackingStatus::RETURNED  => 'returned',
			default                   => null, // cancelled and non-final states are not reported
		};
	}

	public function scan(): void {
		if ( ! Guard::enabled() || 'yes' !== Guard::settings()['report'] ) {
			return;
		}
		// One scan at a time: a run that outlasts the daily tick must not overlap the next, or two runs
		// could read and report the same order before its REPORTED_META is saved. The lock clears itself
		// after 10 minutes in case the process is killed before the finally releases it.
		if ( get_transient( self::SCAN_LOCK ) ) {
			return;
		}
		set_transient( self::SCAN_LOCK, 1, 10 * MINUTE_IN_SECONDS );
		try {
			$this->run_scan();
		} finally {
			delete_transient( self::SCAN_LOCK );
		}
	}

	/** Report the cash-on-delivery parcels of both shops whose outcome is now known. */
	private function run_scan(): void {
		$api       = new GuardApi( Guard::license_key(), Guard::domain() );
		$signalled = 0;
		foreach ( $this->woo_orders() as $order ) {
			$waybill = WaybillService::active( $order );
			$status  = $waybill?->status;
			if ( ! $status instanceof TrackingStatus || ! $status->is_final() ) {
				continue; // still on the way, or no waybill - try again on the next run
			}
			$signalled = $this->consider( $api, \BulCommerce\Orders\SaleOrders::of( $order ), $waybill->courier, (string) $waybill->number, $status->state, $signalled );
		}
		// The other shop's parcels count the same. A shop selling through both was reporting half of
		// what it ships into a network it reads whole, which is the half that makes it worth less.
		foreach ( $this->fluent_orders() as $order ) {
			$saved   = $order->get_meta( \BulCommerce\FluentCart\Shipment::META );
			$saved   = is_array( $saved ) ? $saved : array();
			$number  = (string) ( $saved['number'] ?? '' );
			$courier = (string) ( $saved['courier'] ?? '' );
			$state   = \BulCommerce\FluentCart\Tracking::state_of( $order->get_id() );
			// Only a parcel that has arrived somewhere final is judged. Without this a parcel merely
			// on its way reached consider(), got no outcome, and was marked as nothing to report for
			// good - so its real end, a week later, was never sent.
			if ( '' === $number || ! self::is_final( $state ) ) {
				continue; // no waybill of ours, or still on the way
			}
			$signalled = $this->consider( $api, $order, $courier, $number, $state, $signalled );
		}
	}

	/**
	 * One parcel whose state is known: reported, marked as nothing to report, or left for the next
	 * run when the per-run cap has been reached.
	 *
	 * @param \BulCommerce\Orders\SaleOrder|null $order
	 */
	private function consider( GuardApi $api, $order, string $courier, string $number, string $state, int $signalled ): int {
		if ( null === $order ) {
			return $signalled;
		}
		$outcome = self::outcome( $state );
		if ( null === $outcome ) {
			// Cancelled: nothing to report, but marked so the scan does not keep re-reading it.
			$order->update_meta_data( self::REPORTED_META, 'skip:' . $courier . ':' . $state );
			$order->save();
			return $signalled;
		}
		if ( $signalled >= self::MAX_SIGNALS_PER_RUN ) {
			return $signalled; // over the per-run cap: stays unmarked and is sent on the next daily run
		}
		$this->report( $api, $order, $courier, $number, $outcome );
		return $signalled + 1;
	}

	/**
	 * The WooCommerce cash-on-delivery orders of the last 45 days that have not been reported.
	 *
	 * @return list<\WC_Order>
	 */
	private function woo_orders(): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		// Page through the unreported orders, newest first: parcels still on the way stay unmarked and
		// would otherwise fill a single page, hiding older delivered or returned ones behind them for good.
		$orders = array();
		for ( $page = 1; $page <= 10; $page++ ) {
			$batch = (array) wc_get_orders(
				array(
					'limit'          => 40,
					'page'           => $page,
					'payment_method' => 'cod',
					'date_created'   => '>' . ( time() - 45 * DAY_IN_SECONDS ),
					'orderby'        => 'date',
					'order'          => 'DESC',
					'return'         => 'objects',
					'meta_query'     => array( array( 'key' => self::REPORTED_META, 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a small, bounded background scan.
				)
			);
			$orders = array_merge( $orders, $batch );
			if ( count( $batch ) < 40 ) {
				break;
			}
		}
		return array_values( array_filter( $orders, static fn( $o ): bool => $o instanceof \WC_Order ) );
	}

	/**
	 * The same from FluentCart: paid on delivery, carrying one of our waybills, not yet reported.
	 *
	 * @return list<\BulCommerce\Orders\SaleOrder>
	 */
	private function fluent_orders(): array {
		if ( ! \BulCommerce\Store::has_fluent() || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		global $wpdb;
		// The already-reported ones are left out by the database, as they are on the WooCommerce side.
		// Reading the newest few hundred and dropping them afterwards looked the same until a shop had
		// a few hundred reported ones inside the window: the unreported orders then fell off the end
		// of the query and were never seen again, and reporting stopped without a word.
		$orders_table = $wpdb->prefix . 'fct_orders';
		$meta_table   = $wpdb->prefix . 'fct_order_meta';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- FluentCart's own tables, named from $wpdb->prefix; every value is bound.
		$ids          = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.id FROM {$orders_table} o
				 LEFT JOIN {$meta_table} m ON m.order_id = o.id AND m.meta_key = %s
				 WHERE o.payment_method = %s AND o.created_at > %s AND m.id IS NULL
				 ORDER BY o.id DESC LIMIT 400",
				self::REPORTED_META,
				\BulCommerce\FluentCart\Payments::COD,
				gmdate( 'Y-m-d H:i:s', time() - 45 * DAY_IN_SECONDS )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$orders = array();
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			$native = $id > 0 ? \FluentCart\App\Models\Order::find( $id ) : null;
			if ( is_object( $native ) ) {
				$orders[] = new \BulCommerce\FluentCart\Documents\FluentOrder( $native );
			}
		}
		return $orders;
	}

	/** @param \BulCommerce\Orders\SaleOrder $order */
	private function report( GuardApi $api, $order, string $courier, string $tracking, string $outcome ): void {
		$ok = $api->signal(
			array(
				'order_ref'   => $order->get_order_number(),
				'courier'     => $courier,
				'tracking'    => $tracking,
				'phone'       => (string) ( $order->buyer_address()['phone'] ?? '' ),
				'outcome'     => $outcome,
				'source'      => 'auto',
				'order_total' => (float) Money::to_decimal( Money::to_minor( (float) $order->get_total() ) ),
				'currency'    => $order->get_currency(),
			)
		);
		if ( $ok ) {
			// Kept so the scan never sends the same order twice; the server also de-duplicates.
			$order->update_meta_data( self::REPORTED_META, $courier . ':' . $tracking . ':' . $outcome );
			$order->save();
		}
		// Not ok: leave it unmarked so the next daily run tries again.
	}
}
