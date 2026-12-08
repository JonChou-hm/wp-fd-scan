<?php
/**
 * Attendee Custom Post Type
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Attendee_CPT' ) ) {

	class Zeventra_EB_Attendee_CPT {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'init',
				array(
					$this,
					'register_post_type',
				)
			);

			add_filter(
				'manage_zozo_attendee_posts_columns',
				array(
					$this,
					'columns',
				)
			);

			add_action(
				'manage_zozo_attendee_posts_custom_column',
				array(
					$this,
					'column_content',
				),
				10,
				2
			);
		}

		/**
		 * Register attendee CPT.
		 *
		 * @return void
		 */
		public function register_post_type() {

			$labels = array(
				'name'               => __( 'Attendees', 'zeventra' ),
				'singular_name'      => __( 'Attendee', 'zeventra' ),
				'menu_name'          => __( 'Attendees', 'zeventra' ),
				'add_new'            => __( 'Add Attendee', 'zeventra' ),
				'add_new_item'       => __( 'Add New Attendee', 'zeventra' ),
				'edit_item'          => __( 'Edit Attendee', 'zeventra' ),
				'new_item'           => __( 'New Attendee', 'zeventra' ),
				'view_item'          => __( 'View Attendee', 'zeventra' ),
				'search_items'       => __( 'Search Attendees', 'zeventra' ),
				'not_found'          => __( 'No attendees found', 'zeventra' ),
				'not_found_in_trash' => __( 'No attendees found in trash', 'zeventra' ),
			);

			register_post_type(
				'zozo_attendee',
				array(
					'labels'              => $labels,
					'public'              => false,
					'show_ui'             => true,
					'show_in_menu'        => 'edit.php?post_type=zozo_booking',
					'menu_position'       => 30,
					'supports'            => array(
						'title',
					),
					'capability_type' => array( 'zozo_booking', 'zozo_bookings' ),
					'map_meta_cap'    => true,
					'has_archive'         => false,
					'publicly_queryable'  => false,
					'exclude_from_search' => true,
					'show_in_nav_menus'   => false,
					'show_in_rest'        => false,
				)
			);
		}

		/**
		 * Admin columns.
		 *
		 * @param array $columns Columns.
		 *
		 * @return array
		 */
		public function columns( $columns ) {

			return array(
				'cb'         => $columns['cb'],
				'title'      => __( 'Attendee', 'zeventra' ),
				'event'      => __( 'Event', 'zeventra' ),
				'email'      => __( 'Email', 'zeventra' ),
				'phone'      => __( 'Phone', 'zeventra' ),
				'ticket'     => __( 'Ticket #', 'zeventra' ),
				'date'       => __( 'Created', 'zeventra' ),
			);
		}

		/**
		 * Column content.
		 *
		 * @param string $column Column.
		 * @param int    $post_id Post ID.
		 *
		 * @return void
		 */
		public function column_content(
			$column,
			$post_id
		) {

			switch ( $column ) {

				case 'event':

					$event_id = absint(
						get_post_meta(
							$post_id,
							'_zozo_event_id',
							true
						)
					);

					echo esc_html( zozo_eb_get_plain_post_title( $event_id ) );

					break;

				case 'booking':

					echo esc_html(
						get_post_meta(
							$post_id,
							'_zozo_booking_reference',
							true
						)
					);

					break;

				case 'email':

					echo esc_html(
						get_post_meta(
							$post_id,
							'_zozo_attendee_email',
							true
						)
					);

					break;

				case 'phone':

					echo esc_html(
						get_post_meta(
							$post_id,
							'_zozo_attendee_phone',
							true
						)
					);

					break;

				case 'ticket':

					echo esc_html(
						get_post_meta(
							$post_id,
							'_zozo_ticket_number',
							true
						)
					);

					break;

			}
		}

		/**
		 * Create attendee.
		 *
		 * @param array $args Attendee data.
		 *
		 * @return int|WP_Error
		 */
		public static function create_attendee(
			$args
		) {

			$defaults = array(
				'booking_id' => 0,
				'event_id'   => 0,
				'name'       => '',
				'email'      => '',
				'phone'      => '',
				'ticket_no'  => '',
			);

			$args = wp_parse_args(
				$args,
				$defaults
			);

			$post_id = wp_insert_post(
				array(
					'post_type'   => 'zozo_attendee',
					'post_status' => 'publish',
					'post_title'  => sanitize_text_field(
						$args['name']
					),
				)
			);

			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}

			update_post_meta(
				$post_id,
				'_zozo_booking_id',
				$args['booking_id']
			);

			update_post_meta(
				$post_id,
				'_zozo_event_id',
				$args['event_id']
			);

			update_post_meta(
				$post_id,
				'_zozo_attendee_name',
				$args['name']
			);

			update_post_meta(
				$post_id,
				'_zozo_attendee_email',
				$args['email']
			);

			update_post_meta(
				$post_id,
				'_zozo_attendee_phone',
				$args['phone']
			);

			update_post_meta(
				$post_id,
				'_zozo_attendee_gender',
				$args['gender']
			);

			update_post_meta(
				$post_id,
				'_zozo_attendee_age',
				$args['age']
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_number',
				$args['ticket_no']
			);

			update_post_meta(
				$post_id,
				'_zozo_checkin_status',
				'pending'
			);

            do_action(
                'zozo_attendee_created',
                $post_id
            );

			return $post_id;
		}

		/**
		 * Get attendees by booking.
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
		 * Get attendees by event.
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

	new Zeventra_EB_Attendee_CPT();
}
