<?php
/**
 * Amelia (ameliabooking): appointments and event bookings that took place.
 *
 * Amelia keeps its times in UTC. An appointment counts when it and the customer's place in it are both approved; Amelia
 * has no "completed" status, and cancelled, rejected, no-show, pending and waiting-list bookings never count. An event
 * booking counts once the event's last day has ended, when the booking and the event are approved.
 *
 * @package Featherstar
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Booking_Amelia extends Featherstar_Booking_Source {

	/** @var string */
	public $id = 'amelia';

	/** @var string */
	public $name = 'Amelia';

	public function active() {
		return defined( 'AMELIA_VERSION' );
	}

	public function statuses() {
		return __( 'approved appointments and approved event bookings, once the appointment or the event has ended. Amelia has no "completed" status.', 'featherstar-widget-for-google-reviews' );
	}

	public function due( $from, $to ) {
		global $wpdb;
		$p    = $wpdb->prefix . 'amelia_';
		$from = gmdate( 'Y-m-d H:i:s', (int) $from );
		$to   = gmdate( 'Y-m-d H:i:s', (int) $to );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Amelia's own tables, read once an hour.
		$appointments = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT cb.id, u.email, u.firstName AS first_name, cb.info, cb.customFields AS booking_fields, u.customFields AS customer_fields, u.translations, a.bookingEnd AS end_utc, a.locationId AS location
				FROM %i cb
				INNER JOIN %i a ON a.id = cb.appointmentId
				INNER JOIN %i u ON u.id = cb.customerId
				WHERE a.status = %s AND cb.status = %s AND a.bookingEnd BETWEEN %s AND %s',
				$p . 'customer_bookings',
				$p . 'appointments',
				$p . 'users',
				'approved',
				'approved',
				$from,
				$to
			),
			ARRAY_A
		);
		// An event can run over several periods (days): the booking is due when the last one has ended.
		$events = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT cb.id, u.email, u.firstName AS first_name, cb.info, cb.customFields AS booking_fields, u.customFields AS customer_fields, u.translations, x.end_utc, e.locationId AS location
				FROM (
					SELECT cbep.customerBookingId AS booking_id, MAX(ep.periodEnd) AS end_utc, MAX(ep.eventId) AS event_id
					FROM %i cbep
					INNER JOIN %i ep ON ep.id = cbep.eventPeriodId
					GROUP BY cbep.customerBookingId
					HAVING end_utc BETWEEN %s AND %s
				) x
				INNER JOIN %i cb ON cb.id = x.booking_id
				INNER JOIN %i e ON e.id = x.event_id
				INNER JOIN %i u ON u.id = cb.customerId
				WHERE cb.appointmentId IS NULL AND cb.status = %s AND e.status = %s',
				$p . 'customer_bookings_to_events_periods',
				$p . 'events_periods',
				$from,
				$to,
				$p . 'customer_bookings',
				$p . 'events',
				$p . 'users',
				'approved',
				'approved'
			),
			ARRAY_A
		);
		// phpcs:enable
		$due = array();
		foreach ( array_merge( (array) $appointments, (array) $events ) as $row ) {
			$info  = json_decode( (string) $row['info'], true );
			$info  = is_array( $info ) ? $info : array();
			$lang  = json_decode( (string) $row['translations'], true );
			$first = '' !== trim( (string) $row['first_name'] ) ? (string) $row['first_name'] : (string) ( $info['firstName'] ?? '' );
			$due[] = array(
				'id'         => (int) $row['id'],
				'email'      => (string) $row['email'],
				'first_name' => $first,
				// The language the customer booked in, else the one saved with the customer.
				'locale'     => (string) ( ! empty( $info['locale'] ) ? $info['locale'] : ( is_array( $lang ) && ! empty( $lang['defaultLanguage'] ) ? $lang['defaultLanguage'] : '' ) ),
				'end'        => self::utc( $row['end_utc'] ),
				'consent'    => self::consented( $row['booking_fields'] ) || self::consented( $row['customer_fields'] ),
				'location'   => (int) $row['location'],
			);
		}
		usort(
			$due,
			static function ( $a, $b ) {
				return $a['end'] <=> $b['end'];
			}
		);
		return $due;
	}

	/** A UTC date and time ('Y-m-d H:i:s') as a Unix time. */
	private static function utc( $datetime ) {
		$d = date_create_immutable( (string) $datetime, new DateTimeZone( 'UTC' ) );
		return $d ? $d->getTimestamp() : 0;
	}

	/**
	 * Amelia's booking form cannot take Featherstar's box, but its custom fields can ask: consent counts when a ticked
	 * checkbox field's label mentions Google.
	 *
	 * @param string|null $json Amelia's custom fields of a booking or a customer: { id: { label, type, value } }.
	 */
	private static function consented( $json ) {
		$fields = json_decode( (string) $json, true );
		foreach ( is_array( $fields ) ? $fields : array() as $field ) {
			if ( is_array( $field ) && 'checkbox' === ( $field['type'] ?? '' ) && ! empty( $field['value'] ) && false !== stripos( (string) ( $field['label'] ?? '' ), 'google' ) ) {
				return true;
			}
		}
		return false;
	}

	public function consent_note() {
		return __( 'Amelia\'s booking form has no place for Featherstar\'s box. Add a checkbox custom field whose label mentions Google instead (custom fields come with Amelia\'s paid plans: Customize → Custom fields), for example "You may email me once to ask for a Google review of my appointment.", and leave it optional. Only customers who tick it get a request; without such a field, Amelia customers get none in this mode.', 'featherstar-widget-for-google-reviews' );
	}

	public function reply_to() {
		$settings = json_decode( (string) get_option( 'amelia_settings', '' ), true );
		$n        = is_array( $settings ) && isset( $settings['notifications'] ) && is_array( $settings['notifications'] ) ? $settings['notifications'] : array();
		foreach ( array( 'replyTo', 'senderEmail' ) as $key ) {
			if ( ! empty( $n[ $key ] ) && is_email( $n[ $key ] ) ) {
				return (string) $n[ $key ];
			}
		}
		return '';
	}

	/**
	 * Amelia's WooCommerce payments (a paid Amelia feature) mark each order item with its booking, and newer versions
	 * also keep the ids of Amelia's payments with the order.
	 */
	public function pays_for_booking( $order ) {
		if ( ! empty( $order->get_meta( '_amelia_payment_ids' ) ) ) {
			return true;
		}
		foreach ( $order->get_items() as $item ) {
			if ( $item->get_meta( 'ameliabooking' ) ) {
				return true;
			}
		}
		return false;
	}
}
