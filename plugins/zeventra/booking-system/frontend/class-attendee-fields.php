<?php
/**
 * Attendee Manager
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Attendee_Fields' ) ) {

	class Zeventra_EB_Attendee_Fields {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'zozo_booking_attendees_create',
				array(
					$this,
					'create_attendees',
				),
				10,
				4
			);
		}

		/**
		 * Create attendees.
		 *
		 * @param int    $booking_id Booking ID.
		 * @param int    $event_id Event ID.
		 * @param int    $quantity Ticket quantity.
		 * @param array  $attendees Attendee data.
		 *
		 * @return void
		 */
		public function create_attendees(
			$booking_id,
			$event_id,
			$quantity,
			$attendees
		) {

			if ( empty( $booking_id ) ) {
				return;
			}

			for ( $i = 0; $i < $quantity; $i++ ) {

				$name = ! empty(
					$attendees[ $i ]['name']
				)
					? sanitize_text_field(
						$attendees[ $i ]['name']
					)
					: '';

				$email = ! empty(
					$attendees[ $i ]['email']
				)
					? sanitize_email(
						$attendees[ $i ]['email']
					)
					: '';

				$phone = ! empty(
					$attendees[ $i ]['phone']
				)
					? Zeventra_EB_Booking_Functions::sanitize_phone(
						$attendees[ $i ]['phone']
					)
					: '';

				if (
					'' !== $phone &&
					! Zeventra_EB_Booking_Functions::is_valid_phone( $phone )
				) {
					$phone = '';
				}

				$gender = ! empty(
					$attendees[ $i ]['gender']
				)
					? sanitize_text_field(
						$attendees[ $i ]['gender']
					)
					: '';

				$age = ! empty(
					$attendees[ $i ]['age']
				)
					? absint(
						$attendees[ $i ]['age']
					)
					: 0;	

				if ( empty( $name ) ) {
					continue;
				}

				$ticket_number = sprintf(
					'TKT-%d-%03d',
					$booking_id,
					( $i + 1 )
				);

				$attendee_id =
                    Zeventra_EB_Attendee_CPT::create_attendee(
						array(
							'booking_id' => $booking_id,
							'event_id'   => $event_id,
							'name'       => $name,
							'email'      => $email,
							'phone'      => $phone,
							'gender'     => $gender,
							'age'        => $age,
							'ticket_no'  => $ticket_number,
						)
                    );

                if ( is_wp_error( $attendee_id ) ) {
                    continue;
                }

                $event_date = get_post_meta(
                    $booking_id,
                    '_zozo_booking_selected_date',
                    true
                );

                update_post_meta(
                    $attendee_id,
                    '_zozo_booking_selected_date',
                    $event_date
                );

				/*
				 * Attendee QR tokens/images are deferred until
				 * zozo_booking_created (paid or free confirmation).
				 * Attendee records still exist before payment.
				 */

				update_post_meta(
					$attendee_id,
					'_zozo_ticket_number',
					$ticket_number
				);

				update_post_meta(
					$attendee_id,
					'_zozo_checkin_status',
					'pending'
				);
			}
		}

		/**
		 * Get booking attendees.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return array
		 */
		public static function get_booking_attendees(
			$booking_id
		) {

			return get_posts(
				array(
					'post_type'      => 'zozo_attendee',
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_query'     => array(
						array(
							'key'   => '_zozo_booking_id',
							'value' => absint(
								$booking_id
							),
						),
					),
				)
			);
		}

		/**
		 * Get event attendees.
		 *
		 * @param int $event_id Event ID.
		 *
		 * @return array
		 */
		public static function get_event_attendees(
			$event_id
		) {

			return get_posts(
				array(
					'post_type'      => 'zozo_attendee',
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_query'     => array(
						array(
							'key'   => '_zozo_event_id',
							'value' => absint(
								$event_id
							),
						),
					),
				)
			);
		}
	}

	new Zeventra_EB_Attendee_Fields();
}
