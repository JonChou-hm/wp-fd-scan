<?php
/**
 * Payment Gateway Abstract
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Gateway' ) ) {

	abstract class Zeventra_EB_Booking_Gateway {

		/**
		 * Gateway ID.
		 *
		 * @var string
		 */
		protected $id = '';

		/**
		 * Gateway title.
		 *
		 * @var string
		 */
		protected $title = '';

		/**
		 * Gateway enabled.
		 *
		 * @var bool
		 */
		protected $enabled = false;

		/**
		 * Get gateway ID.
		 *
		 * @return string
		 */
		public function get_id() {

			return $this->id;
		}

		/**
		 * Get gateway title.
		 *
		 * @return string
		 */
		public function get_title() {

			return $this->title;
		}

		/**
		 * Is gateway enabled.
		 *
		 * @return bool
		 */
		public function is_enabled() {

			return (bool) $this->enabled;
		}

		/**
		 * Process payment.
		 *
		 * Should return checkout URL.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return string|false
		 */
		abstract public function process_payment(
			$booking_id
		);

		/**
		 * Verify payment.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return bool
		 */
		abstract public function verify_payment(
			$booking_id
		);

		/**
		 * Refund payment.
		 *
		 * @param int        $booking_id Booking ID.
		 * @param float|null $amount Amount.
		 *
		 * @return bool
		 */
		abstract public function refund_payment(
			$booking_id,
			$amount = null
		);

		/**
		 * Get gateway settings.
		 *
		 * @return array
		 */
		public function get_settings() {

			return get_option(
				'zozo_eventcalendar',
				array()
			);
		}
	}
}
