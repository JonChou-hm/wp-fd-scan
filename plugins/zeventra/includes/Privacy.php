<?php
/**
 * Privacy policy, export, and erasure integration.
 *
 * @package Zeventra
 */

namespace Zeventra;

defined( 'ABSPATH' ) || exit;

/**
 * Registers WordPress privacy tools for booking and attendee data.
 */
class Privacy {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'register_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_personal_data_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_personal_data_erasers' ) );
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public function register_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$plugin_label = __( 'Zeventra', 'zeventra' );

		$content = sprintf(
			/* translators: %s: plugin name */
			__( '%s stores booking and attendee information when visitors book event tickets. This may include name, email address, phone number, and other details submitted through the booking form. Payment processing is handled by the payment gateway you configure; the plugin stores booking references and customer contact details needed to manage tickets and send notifications. When visitors submit an RSVP form, the plugin also stores name, email, selected response option, and related timestamps for that event. RSVP data is separate from paid bookings and ticket inventory.', 'zeventra' ),
			$plugin_label
		);

		wp_add_privacy_policy_content(
			$plugin_label,
			wp_kses_post( wpautop( $content ) )
		);
	}

	/**
	 * Register personal data exporters.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public function register_personal_data_exporters( $exporters ) {
		$exporters['event-builder-bookings'] = array(
			'exporter_friendly_name' => __( 'Zeventra Bookings', 'zeventra' ),
			'callback'               => array( $this, 'export_booking_personal_data' ),
		);
		$exporters['event-builder-rsvp'] = array(
			'exporter_friendly_name' => __( 'Zeventra RSVPs', 'zeventra' ),
			'callback'               => array( $this, 'export_rsvp_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Register personal data erasers.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public function register_personal_data_erasers( $erasers ) {
		$erasers['event-builder-bookings'] = array(
			'eraser_friendly_name' => __( 'Zeventra Bookings', 'zeventra' ),
			'callback'             => array( $this, 'erase_booking_personal_data' ),
		);
		$erasers['event-builder-rsvp'] = array(
			'eraser_friendly_name' => __( 'Zeventra RSVPs', 'zeventra' ),
			'callback'             => array( $this, 'erase_rsvp_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Export booking and attendee data for an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page number.
	 * @return array
	 */
	public function export_booking_personal_data( $email_address, $page = 1 ) {
		$email_address = sanitize_email( $email_address );
		$page          = absint( $page );
		$export_items  = array();
		
        if ( empty( $email_address ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$bookings = get_posts(
			array(
				'post_type'      => 'zozo_booking',
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'paged'          => $page,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_zozo_customer_email',
						'value'   => $email_address,
						'compare' => '=',
					),
				),
			)
		);

		foreach ( $bookings as $booking_id ) {
			$group_id = 'event-builder-booking-' . $booking_id;
			$data     = array();

            $fields = array(
                '_zozo_customer_name'  => __( 'Customer Name', 'zeventra' ),
                '_zozo_customer_email' => __( 'Customer Email', 'zeventra' ),
                '_zozo_customer_phone' => __( 'Customer Phone', 'zeventra' ),
                '_zozo_event_id'       => __( 'Event ID', 'zeventra' ),
                '_zozo_ticket_qty'     => __( 'Ticket Quantity', 'zeventra' ),
            );

            foreach ( $fields as $meta_key => $label ) {
                $value = get_post_meta( $booking_id, $meta_key, true );
                if ( '' !== $value && null !== $value ) {
                    $data[] = array(
                        'name'  => $label,
                        'value' => (string) $value,
                    );
                }
            }

            $attendees = get_posts(
                array(
                    'post_type'      => 'zozo_attendee',
                    'post_status'    => 'any',
                    'posts_per_page' => -1,
                    'fields'         => 'ids',
                    'meta_query'     => array(
                        array(
                            'key'   => '_zozo_booking_id',
                            'value' => $booking_id,
                        ),
                    ),
                )
            );

            foreach ( $attendees as $attendee_id ) {
                $attendee_fields = array(
                    '_zozo_attendee_name'   => __( 'Attendee Name', 'zeventra' ),
                    '_zozo_attendee_email'  => __( 'Attendee Email', 'zeventra' ),
                    '_zozo_attendee_phone'  => __( 'Attendee Phone', 'zeventra' ),
                    '_zozo_attendee_gender' => __( 'Attendee Gender', 'zeventra' ),
                    '_zozo_attendee_age'    => __( 'Attendee Age', 'zeventra' ),
                );

                foreach ( $attendee_fields as $meta_key => $label ) {
                    $value = get_post_meta( $attendee_id, $meta_key, true );
                    if ( '' !== $value && null !== $value ) {
                        $data[] = array(
                            'name'  => $label,
                            'value' => (string) $value,
                        );
                    }
                }
            }

            if ( ! empty( $data ) ) {
                $export_items[] = array(
                    'group_id'    => $group_id,
                    'group_label' => __( 'Event Booking', 'zeventra' ),
                    'item_id'     => 'booking-' . $booking_id,
                    'data'        => $data,
                );
            }
        }

        $attendee_bookings = get_posts(
            array(
                'post_type'      => 'zozo_attendee',
                'post_status'    => 'any',
                'posts_per_page' => 20,
                'paged'          => $page,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'     => '_zozo_attendee_email',
                        'value'   => $email_address,
                        'compare' => '=',
                    ),
                ),
            )
        );

        foreach ( $attendee_bookings as $attendee_id ) {
            $booking_id = absint( get_post_meta( $attendee_id, '_zozo_booking_id', true ) );
            $group_id   = 'event-builder-attendee-' . $attendee_id;
            $data       = array();

            $attendee_fields = array(
                '_zozo_attendee_name'   => __( 'Attendee Name', 'zeventra' ),
                '_zozo_attendee_email'  => __( 'Attendee Email', 'zeventra' ),
                '_zozo_attendee_phone'  => __( 'Attendee Phone', 'zeventra' ),
                '_zozo_attendee_gender' => __( 'Attendee Gender', 'zeventra' ),
                '_zozo_attendee_age'    => __( 'Attendee Age', 'zeventra' ),
            );

            foreach ( $attendee_fields as $meta_key => $label ) {
                $value = get_post_meta( $attendee_id, $meta_key, true );
                if ( '' !== $value && null !== $value ) {
                    $data[] = array(
                        'name'  => $label,
                        'value' => (string) $value,
                    );
                }
            }

            if ( $booking_id ) {
                $data[] = array(
                    'name'  => __( 'Booking ID', 'zeventra' ),
                    'value' => (string) $booking_id,
                );
            }

            if ( ! empty( $data ) ) {
                $export_items[] = array(
                    'group_id'    => $group_id,
                    'group_label' => __( 'Event Attendee', 'zeventra' ),
                    'item_id'     => 'attendee-' . $attendee_id,
                    'data'        => $data,
                );
            }
        }

        return array(
            'data' => $export_items,
            'done' => count( $bookings ) < 20 && count( $attendee_bookings ) < 20,
        );
    }

    /**
     * Anonymize booking and attendee personal data for an email address.
     *
     * @param string $email_address Email address.
     * @param int    $page          Page number.
     * @return array
     */
    public function erase_booking_personal_data( $email_address, $page = 1 ) {
        $email_address = sanitize_email( $email_address );
        $page          = absint( $page );
        $messages      = array();
        $items_removed = false;

        if ( empty( $email_address ) ) {
            return array(
                'items_removed'  => false,
                'items_retained' => false,
                'messages'       => array(),
                'done'           => true,
            );
        }

        $bookings = get_posts(
            array(
                'post_type'      => 'zozo_booking',
                'post_status'    => 'any',
                'posts_per_page' => 20,
                'paged'          => $page,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'     => '_zozo_customer_email',
                        'value'   => $email_address,
                        'compare' => '=',
                    ),
                ),
            )
        );

        foreach ( $bookings as $booking_id ) {
            update_post_meta( $booking_id, '_zozo_customer_name', __( 'Removed user', 'zeventra' ) );
            update_post_meta( $booking_id, '_zozo_customer_email', 'removed-' . $booking_id . '@example.invalid' );
            update_post_meta( $booking_id, '_zozo_customer_phone', '' );
            $items_removed = true;
        }

        $attendees = get_posts(
            array(
                'post_type'      => 'zozo_attendee',
                'post_status'    => 'any',
                'posts_per_page' => 20,
                'paged'          => $page,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'     => '_zozo_attendee_email',
                        'value'   => $email_address,
                        'compare' => '=',
                    ),
                ),
            )
        );

        foreach ( $attendees as $attendee_id ) {
            update_post_meta( $attendee_id, '_zozo_attendee_name', __( 'Removed user', 'zeventra' ) );
            update_post_meta( $attendee_id, '_zozo_attendee_email', 'removed-' . $attendee_id . '@example.invalid' );
            update_post_meta( $attendee_id, '_zozo_attendee_phone', '' );
            update_post_meta( $attendee_id, '_zozo_attendee_gender', '' );
            update_post_meta( $attendee_id, '_zozo_attendee_age', '' );
            $items_removed = true;
        }

        if ( $items_removed ) {
            $messages[] = __( 'Zeventra booking personal data anonymized.', 'zeventra' );
        }

        return array(
            'items_removed'  => $items_removed,
            'items_retained' => false,
            'messages'       => $messages,
            'done'           => count( $bookings ) < 20 && count( $attendees ) < 20,
        );
    }

	/**
	 * Export RSVP personal data for an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page number.
	 * @return array
	 */
	public function export_rsvp_personal_data( $email_address, $page = 1 ) {
		$email_address = sanitize_email( $email_address );
		$page          = absint( $page );
		$export_items  = array();

		if ( empty( $email_address ) || ! post_type_exists( 'zozo_rsvp' ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$email_key = strtolower( $email_address );
		$rsvps     = get_posts(
			array(
				'post_type'      => 'zozo_rsvp',
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'paged'          => $page,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => '_zozo_rsvp_email_key',
						'value' => $email_key,
					),
				),
			)
		);

		foreach ( $rsvps as $rsvp_id ) {
			$data   = array();
			$fields = array(
				'_zozo_rsvp_name'         => __( 'RSVP Name', 'zeventra' ),
				'_zozo_rsvp_email'        => __( 'RSVP Email', 'zeventra' ),
				'_zozo_rsvp_response'     => __( 'RSVP Response', 'zeventra' ),
				'_zozo_rsvp_event_id'     => __( 'Event ID', 'zeventra' ),
				'_zozo_rsvp_submitted_at' => __( 'Submitted', 'zeventra' ),
				'_zozo_rsvp_updated_at'   => __( 'Updated', 'zeventra' ),
			);
			foreach ( $fields as $meta_key => $label ) {
				$value = get_post_meta( $rsvp_id, $meta_key, true );
				if ( '' !== $value && null !== $value ) {
					$data[] = array(
						'name'  => $label,
						'value' => (string) $value,
					);
				}
			}
			if ( ! empty( $data ) ) {
				$export_items[] = array(
					'group_id'    => 'event-builder-rsvp-' . $rsvp_id,
					'group_label' => __( 'Event RSVP', 'zeventra' ),
					'item_id'     => 'rsvp-' . $rsvp_id,
					'data'        => $data,
				);
			}
		}

		return array(
			'data' => $export_items,
			'done' => count( $rsvps ) < 20,
		);
	}

	/**
	 * Anonymize RSVP personal data for an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page number.
	 * @return array
	 */
	public function erase_rsvp_personal_data( $email_address, $page = 1 ) {
		$email_address = sanitize_email( $email_address );
		$page          = absint( $page );
		$messages      = array();
		$items_removed = false;

		if ( empty( $email_address ) || ! post_type_exists( 'zozo_rsvp' ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$email_key = strtolower( $email_address );
		$rsvps     = get_posts(
			array(
				'post_type'      => 'zozo_rsvp',
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'paged'          => $page,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => '_zozo_rsvp_email_key',
						'value' => $email_key,
					),
				),
			)
		);

		foreach ( $rsvps as $rsvp_id ) {
			$anon = 'removed-' . $rsvp_id . '@example.invalid';
			update_post_meta( $rsvp_id, '_zozo_rsvp_name', __( 'Removed user', 'zeventra' ) );
			update_post_meta( $rsvp_id, '_zozo_rsvp_email', $anon );
			update_post_meta( $rsvp_id, '_zozo_rsvp_email_key', strtolower( $anon ) );
			update_post_meta( $rsvp_id, '_zozo_rsvp_ip', '' );
			wp_update_post(
				array(
					'ID'         => $rsvp_id,
					'post_title' => __( 'Removed user', 'zeventra' ),
				)
			);
			$items_removed = true;
		}

		if ( $items_removed ) {
			$messages[] = __( 'Zeventra RSVP personal data anonymized.', 'zeventra' );
		}

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => count( $rsvps ) < 20,
		);
	}
}

new Privacy();
