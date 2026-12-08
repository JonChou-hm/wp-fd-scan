<?php
/**
 * The hourly courier check, for the FluentCart half of a shop.
 *
 * The WooCommerce side has asked the couriers what has happened to its open waybills every hour since
 * the beginning. FluentCart's own tracking refresh is a button on the order and nothing else: no clock
 * runs it. So a FluentCart parcel stayed where it was the day it was sent until somebody opened the
 * order and pressed it - and two things read exactly that state and so were quietly wrong:
 *
 * The cash-on-delivery report, where a delivered parcel goes on being "on its way" and the money shows
 * as not yet collected. And the risk network's auto-reporting, which only reports an outcome once the
 * parcel is finally somewhere; on FluentCart orders it almost never was, so that half of the feature
 * said nothing at all.
 *
 * The courier is asked through the same path the merchant's own button takes - this plugin's courier
 * layer for the question, FluentCart's ShipmentService for the writing - so a status arrives here
 * exactly as it would arrive there, with FluentCart's own guards about replayed and out-of-order
 * events kept.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\CourierProfile;

final class StatusSync {

	/** How many shipments one hourly tick asks about. Each is one request to a courier. */
	private const BATCH = 50;

	/** Where the rotation has got to: the id of the last shipment asked about. */
	private const CURSOR = 'bulcom_fc_track_cursor';

	/**
	 * Ask the couriers about the open FluentCart shipments, a batch at a time.
	 *
	 * @param array<string,CourierProfile> $tracked the couriers the shop follows, by id
	 */
	public static function refresh( array $tracked ): void {
		if ( ! $tracked || ! \BulCommerce\Store::has_fluent() ) {
			return;
		}
		if ( ! class_exists( '\FluentCart\App\Models\Shipment' ) || ! class_exists( '\FluentCart\App\Services\ShipmentService' ) ) {
			return;
		}
		$by_slug = array();
		foreach ( $tracked as $profile ) {
			$by_slug[ Rate::slug_for( $profile ) ] = $profile;
		}
		// Everything here runs inside a cron callback, where a Throwable is not an error message but the
		// end of the whole wp-cron request, taking with it whatever else was due in the same run. The
		// questions to the couriers are each caught below; this catches the rest - reading the shipments
		// is a call into another plugin's model, which a version of it may one day answer differently.
		try {
			$rows = self::batch( array_keys( $by_slug ) );
			foreach ( $rows as $row ) {
				self::ask( $row, $by_slug[ (string) ( $row->carrier_slug ?? '' ) ] ?? null );
			}
		} catch ( \Throwable $e ) {
			\BulCommerce\Support\Alerts::raise_once(
				'fluent_status_sync_read',
				sprintf(
					/* translators: %s: the error FluentCart returned */
					__( 'The hourly delivery check could not read the FluentCart shipments: %s', 'bulcommerce' ),
					$e->getMessage()
				)
			);
		}
	}

	/**
	 * One waybill, now: what does the courier say about this number, and tell FluentCart if it is news.
	 *
	 * The hourly round asks about everything in turn. A courier that pushes a status instead of waiting
	 * to be asked (BOX NOW does) says only "parcel X has moved", and the push used to be looked up among
	 * the WooCommerce orders alone: on a shop selling through FluentCart it found nothing, answered the
	 * courier "not mine", and the news waited for the next hourly round.
	 *
	 * @return int how many shipments of this number were asked about
	 */
	public static function refresh_waybill( ?CourierProfile $profile, string $number ): int {
		$number = trim( $number );
		if ( ! $profile || '' === $number || ! \BulCommerce\Store::has_fluent() ) {
			return 0;
		}
		if ( ! class_exists( '\FluentCart\App\Models\Shipment' ) || ! class_exists( '\FluentCart\App\Services\ShipmentService' ) ) {
			return 0;
		}
		// Reading another plugin's model, from a public webhook: an answer a later version gives
		// differently must be an unaccepted event, never a 500 at an address a courier calls.
		try {
			$found = \FluentCart\App\Models\Shipment::query()
				->where( 'carrier_slug', Rate::slug_for( $profile ) )
				->where( 'tracking_number', $number )
				->limit( self::BATCH )
				->get();
			$asked = 0;
			foreach ( $found as $row ) {
				if ( ! is_object( $row ) ) {
					continue;
				}
				// A parcel whose story is over is counted as found - the event is this shop's, and
				// answering the courier "not mine" would have it sent again - but not asked about.
				++$asked;
				if ( ! in_array( (string) ( $row->status ?? '' ), (array) \FluentCart\App\Models\Shipment::terminalStatuses(), true ) ) {
					self::ask( $row, $profile );
				}
			}
			return $asked;
		} catch ( \Throwable $e ) {
			\BulCommerce\Support\Alerts::raise_once(
				'fluent_status_push',
				sprintf(
					/* translators: %s: the error FluentCart returned */
					__( 'A courier reported a parcel and its FluentCart shipment could not be read: %s', 'bulcommerce' ),
					$e->getMessage()
				)
			);
			return 0;
		}
	}

	/**
	 * The next shipments in the rotation: open, ours, and after the one the last tick stopped at.
	 *
	 * The cursor is the id rather than the time the row was last written, because a shipment whose
	 * status has not changed is not written at all - ordering by that would ask about the same oldest
	 * fifty every hour and never reach the rest. A short batch means the end of the table, so the next
	 * tick starts again from the beginning.
	 *
	 * @param list<string> $slugs
	 * @return list<object>
	 */
	private static function batch( array $slugs ): array {
		$cursor = (int) get_option( self::CURSOR, 0 );
		$rows   = self::query( $slugs, $cursor );
		if ( ! $rows && $cursor > 0 ) {
			$rows = self::query( $slugs, 0 ); // wrapped round
		}
		$last = 0;
		foreach ( $rows as $row ) {
			$last = max( $last, (int) ( $row->id ?? 0 ) );
		}
		// A full batch stops where it stopped; a short one has reached the end, so begin again next time.
		update_option( self::CURSOR, count( $rows ) < self::BATCH ? 0 : $last, false );
		return $rows;
	}

	/**
	 * @param list<string> $slugs
	 * @return list<object>
	 */
	private static function query( array $slugs, int $after ): array {
		// Delivered and returned, in FluentCart's own words rather than a list of our own, so a shop and
		// its cart agree on what "finished" means. A build that answers this differently is caught by
		// refresh(), which is what keeps a surprise here out of the rest of the cron run.
		$terminal = (array) \FluentCart\App\Models\Shipment::terminalStatuses();
		$query    = \FluentCart\App\Models\Shipment::query()
			->whereIn( 'carrier_slug', $slugs )
			->where( 'id', '>', $after )
			->where( 'tracking_number', '!=', '' )
			->whereNotNull( 'tracking_number' );
		if ( $terminal ) {
			// The end of the story: asking again spends a courier request on news that cannot change.
			$query = $query->whereNotIn( 'status', $terminal );
		}
		$found = $query->orderBy( 'id', 'asc' )->limit( self::BATCH )->get();
		$rows  = array();
		foreach ( $found as $row ) {
			if ( is_object( $row ) ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * One shipment: what does the courier say, and tell FluentCart if it is news.
	 *
	 * A courier that cannot be reached, or a row FluentCart refuses to move, is no reason to abandon the
	 * rest of the batch - the next tick asks again.
	 *
	 * @param object               $row
	 * @param CourierProfile|null  $profile
	 */
	private static function ask( $row, ?CourierProfile $profile ): void {
		$number = trim( (string) ( $row->tracking_number ?? '' ) );
		if ( ! $profile || '' === $number ) {
			return;
		}
		try {
			$status = Shipment::tracking_status( $profile, $number );
			if ( ! $status ) {
				return;
			}
			$fields = Shipment::fluent_fields( $status );
			// What this parcel's state was the last time it was asked about, in the courier's own words:
			// FluentCart keeps it on the shipment, among the details written with the status.
			$before = is_array( $row->meta ?? null ) ? (string) ( $row->meta['tracking_status'] ?? '' ) : '';
			\FluentCart\App\Services\ShipmentService::applyTrackingUpdate(
				$row,
				(string) $fields['status'],
				array(
					'tracking_status'         => (string) $fields['tracking_status'],
					'tracking_status_date'    => (string) $fields['tracking_status_date'],
					'tracking_status_details' => (string) $fields['tracking_status_details'],
				)
			);
			if ( $status->state !== $before ) {
				self::announce( $row, $profile, $status, $before );
			}
		} catch ( \Throwable $e ) {
			\BulCommerce\Support\Alerts::raise_once(
				'fluent_status_sync',
				sprintf(
					/* translators: %s: the error the courier or the shop returned */
					__( 'The hourly delivery check could not refresh a FluentCart shipment: %s', 'bulcommerce' ),
					$e->getMessage()
				)
			);
		}
	}

	/**
	 * Say in the plugin's own words that a FluentCart parcel has moved.
	 *
	 * Everything the plugin does about a parcel's news listens for this one announcement, which until
	 * now was made on the WooCommerce side only: the tracking e-mail to the buyer therefore sent its
	 * first letter for a FluentCart parcel - that one is made when the waybill is - and then never
	 * another, so "out for delivery", "delivered" and "on its way back" went out for one half of a shop
	 * and not the other. The news itself was there; nobody was told.
	 *
	 * The courier's own state decides, not FluentCart's: FluentCart knows five words for a parcel and
	 * the couriers between them know nine, and the letters are written for the nine.
	 *
	 * @param mixed $row the FluentCart shipment
	 */
	private static function announce( $row, CourierProfile $profile, \BulCommerce\Shipping\TrackingStatus $status, string $before ): void {
		$order = \BulCommerce\FluentCart\Documents\FluentOrder::find( (int) ( $row->order_id ?? 0 ) );
		if ( ! $order ) {
			return;
		}
		$number  = trim( (string) ( $row->tracking_number ?? '' ) );
		$waybill = Shipment::saved( $order->native() );
		// The waybill of this very parcel: an order can carry several shipments, and the one kept on the
		// order is only the last made. A number FluentCart has and the order does not is still a parcel.
		if ( ! $waybill || strtoupper( $waybill->number ) !== strtoupper( $number ) ) {
			$waybill = \BulCommerce\Shipping\Waybill::from_array( array( 'courier' => $profile->id(), 'number' => $number ) );
		}
		$waybill = $waybill->with_status( $status );
		try {
			/**
			 * The courier said something new about a parcel of this shop.
			 *
			 * @param \BulCommerce\Orders\SaleOrder            $order
			 * @param \BulCommerce\Shipping\Waybill            $waybill
			 * @param \BulCommerce\Shipping\TrackingStatus     $status
			 * @param string                                    $before the state it was in before
			 */
			do_action( 'bulcommerce_waybill_status_changed', $order, $waybill, $status, $before );
		} catch ( \Throwable $e ) {
			\BulCommerce\Support\Alerts::raise_once(
				'fluent_status_listener',
				sprintf( 'bulcommerce_waybill_status_changed listener failed: %s', $e->getMessage() )
			);
		}
	}
}
