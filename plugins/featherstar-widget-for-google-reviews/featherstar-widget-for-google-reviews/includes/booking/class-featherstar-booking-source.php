<?php
/**
 * A booking plugin Featherstar sends Google review requests for (see Featherstar_Booking_Requests): how to tell that
 * it is active, and which of its appointments took place.
 *
 * @package Featherstar
 */

defined( 'ABSPATH' ) || exit;

abstract class Featherstar_Booking_Source {

	/** @var string Short id (amelia, bookly, latepoint); entries of the request log start with it. */
	public $id = '';

	/** @var string The plugin's name, as its users know it. */
	public $name = '';

	/** Whether the booking plugin is active. Asked once every plugin has loaded. */
	abstract public function active();

	/**
	 * Bookings whose appointment ended between $from and $to (Unix times) and took place: approved or completed, never
	 * cancelled, rejected, no-show, pending or on a waiting list. One entry per customer of an appointment, oldest
	 * first, each an array with:
	 * - id:         the booking's own number in the plugin (a customer's place in a group appointment has its own);
	 * - email, first_name;
	 * - locale:     the language the customer booked in, or '' for the site language;
	 * - end:        when the appointment ended (Unix time);
	 * - consent:    whether the customer ticked Featherstar's consent box (only asked in "checkbox" mode);
	 * - location:   the plugin's location id, or 0.
	 *
	 * @param int $from Earliest end, inclusive.
	 * @param int $to   Latest end, inclusive.
	 * @return array[]
	 */
	abstract public function due( $from, $to );

	/** The statuses that count as "took place", for the settings page. */
	abstract public function statuses();

	/** Checkbox mode only: adds the optional, unticked consent box to the booking form and stores the answer. */
	public function consent_hooks() {}

	/** How the consent box works with this plugin, for the settings page; '' when there is nothing to add. */
	public function consent_note() {
		return '';
	}

	/** The business's own address from the booking plugin's email settings, used as Reply-To; '' if there is none. */
	public function reply_to() {
		return '';
	}

	/**
	 * Whether a WooCommerce order pays for one of this plugin's bookings. Such orders get no request after the order:
	 * it is completed when it is paid, and the appointment may still be ahead.
	 *
	 * @param WC_Order $order The completed order.
	 */
	public function pays_for_booking( $order ) {
		return false;
	}

	/** A Unix time as the site's local date and time, the way most booking plugins store appointments. */
	protected static function local( $time ) {
		return wp_date( 'Y-m-d H:i:s', (int) $time );
	}

	/** The site's local date and time ('Y-m-d H:i:s') as a Unix time. */
	protected static function from_local( $datetime ) {
		$d = date_create_immutable( (string) $datetime, wp_timezone() );
		return $d ? $d->getTimestamp() : 0;
	}
}
