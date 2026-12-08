<?php
/**
 * A one-off repair: the waybills that are still travelling but that nothing is following.
 *
 * The hourly round asks the couriers only about orders marked as having an open waybill, and that
 * mark is written when the waybill is made and never again afterwards. Every waybill made before
 * the mark existed is therefore invisible to the round for ever: the parcel is handed over, it
 * travels, it is delivered, and the order screen goes on saying the waybill was created. Refreshing
 * the order by hand shows the true status - which is how a merchant found it, on both of his shops,
 * and the sentence that gave it away was that the manual refresh worked.
 *
 * It runs in the admin, a few hundred orders at a time, until there is nothing left to look at,
 * and then never again. Each order it examines is answered in writing, "yes" or "no", so the
 * question is asked once per order and the work shrinks with every pass instead of circling.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class OpenWaybillRepair {

	/** Where the repair's own progress is kept. Its value is 'done' once there is nothing left. */
	public const OPTION = 'bulcom_waybill_open_repair';

	/** Orders looked at on one admin page load. */
	private const PER_PASS = 200;

	/**
	 * Days back the repair reaches.
	 *
	 * A margin on top of the age at which a parcel stops being followed anyway: an order is made
	 * a little before its waybill, and nothing older than that could be repaired into anything
	 * the round would still ask about.
	 */
	private const MARGIN_DAYS = 10;

	public static function register(): void {
		if ( 'done' === get_option( self::OPTION, '' ) ) {
			return;
		}
		// Wrapped, because pass() answers how much it mended and an action callback must not
		// answer anything.
		add_action(
			'admin_init',
			static function (): void {
				self::pass();
			}
		);
	}

	/** One pass. Returns how many waybills were put back under watch. */
	public static function pass(): int {
		if ( ! \BulCommerce\Store::has_woo() || ! function_exists( 'wc_get_orders' ) ) {
			self::finish();
			return 0;
		}
		$since  = time() - ( WaybillService::track_age_days() + self::MARGIN_DAYS ) * DAY_IN_SECONDS;
		$orders = wc_get_orders(
			array(
				'limit'        => self::PER_PASS,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'date_created' => '>' . $since,
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a one-off repair, a few hundred orders at a time.
					'relation' => 'AND',
					array( 'key' => WaybillService::NUMBER_META, 'compare' => 'EXISTS' ),
					array( 'key' => WaybillService::OPEN_META, 'compare' => 'NOT EXISTS' ),
				),
			)
		);
		if ( ! is_array( $orders ) || ! $orders ) {
			self::finish();
			return 0;
		}
		$reopened = 0;
		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			// Written either way, so this order leaves the question for good: "yes" puts it back
			// under watch, "no" records that it was looked at and deliberately left alone. Without
			// the second one the orders that are rightly not followed would come back pass after
			// pass and the repair would never end.
			$open = WaybillService::should_be_open( $order );
			$order->update_meta_data( WaybillService::OPEN_META, $open ? 'yes' : 'no' );
			$order->save();
			$reopened += $open ? 1 : 0;
		}
		if ( count( $orders ) < self::PER_PASS ) {
			self::finish();
		}
		return $reopened;
	}

	private static function finish(): void {
		update_option( self::OPTION, 'done', true );
	}
}
