<?php
/**
 * Bookly: appointments that took place.
 *
 * Bookly calls no hook when a booking is made or changes, so its tables are read directly. A customer's place in an
 * appointment counts when it is approved or done once the appointment has ended; cancelled, rejected, pending and
 * waiting-list places never count. Bookly keeps appointment times in the site's local time.
 *
 * @package Featherstar
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Booking_Bookly extends Featherstar_Booking_Source {

	/** @var string */
	public $id = 'bookly';

	/** @var string */
	public $name = 'Bookly';

	public function active() {
		return class_exists( '\Bookly\Lib\Plugin' );
	}

	public function statuses() {
		return __( 'approved and done appointments, once the appointment has ended.', 'featherstar-widget-for-google-reviews' );
	}

	public function due( $from, $to ) {
		global $wpdb;
		$p = $wpdb->prefix . 'bookly_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own tables, read once an hour.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ca.id, c.email, c.first_name, c.full_name, ca.locale, a.end_date, a.location_id
				FROM %i ca
				INNER JOIN %i a ON a.id = ca.appointment_id
				INNER JOIN %i c ON c.id = ca.customer_id
				WHERE ca.status IN ( %s, %s ) AND a.end_date BETWEEN %s AND %s
				ORDER BY a.end_date, ca.id',
				$p . 'customer_appointments',
				$p . 'appointments',
				$p . 'customers',
				'approved',
				'done',
				self::local( $from ),
				self::local( $to )
			),
			ARRAY_A
		);
		$due = array();
		foreach ( (array) $rows as $row ) {
			$due[] = array(
				'id'         => (int) $row['id'],
				'email'      => (string) $row['email'],
				// Bookly asks for the full name unless the site asks for first and last names.
				'first_name' => '' !== trim( (string) $row['first_name'] ) ? (string) $row['first_name'] : (string) $row['full_name'],
				'locale'     => (string) $row['locale'],
				'end'        => self::from_local( $row['end_date'] ),
				// Bookly's booking form has no place for the box.
				'consent'    => false,
				'location'   => (int) $row['location_id'],
			);
		}
		return $due;
	}

	public function consent_note() {
		return __( 'Bookly\'s booking form has no place for Featherstar\'s box, so in this mode Bookly customers get no request.', 'featherstar-widget-for-google-reviews' );
	}

	public function reply_to() {
		$sender = (string) get_option( 'bookly_email_sender', '' );
		return is_email( $sender ) ? $sender : '';
	}

	/** Bookly's WooCommerce add-on (Bookly Pro) marks each order item with its booking. */
	public function pays_for_booking( $order ) {
		foreach ( $order->get_items() as $item ) {
			if ( $item->get_meta( 'bookly' ) ) {
				return true;
			}
		}
		return false;
	}
}
