<?php
/**
 * Booking Custom Post Type
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_CPT' ) ) {

	class Zeventra_EB_Booking_CPT {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action( 'init', array( $this, 'register_booking_cpt' ) );

			add_filter(
				'manage_zozo_booking_posts_columns',
				array(
					$this,
					'booking_columns',
				)
			);

			add_action(
				'manage_zozo_booking_posts_custom_column',
				array(
					$this,
					'render_booking_columns',
				),
				10,
				2
			);

			add_filter(
				'manage_edit-zozo_booking_sortable_columns',
				array(
					$this,
					'sortable_columns',
				)
			);

			add_action(
				'init',
				array(
					$this,
					'register_booking_statuses',
				)
			);

			add_action(
				'pre_get_posts',
				array(
					$this,
					'booking_admin_query',
				)
			);
		}

		public function booking_admin_query( $query ) {

			if ( ! is_admin() || ! $query->is_main_query() ) {
				return;
			}

			global $pagenow;

			if ( 'edit.php' !== $pagenow ) {
				return;
			}

			if ( 'zozo_booking' !== $query->get( 'post_type' ) ) {
				return;
			}

			// Only affect the "All" view.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin list table view filter; read-only GET parameter.
			if ( empty( $_GET['post_status'] ) ) {

				$query->set(
					'post_status',
					array(
						'confirmed',
						'pending_payment',
						'pending',
						'cancelled',
						'refunded',
					)
				);
			}
		}

		/**
		 * Register booking CPT.
		 *
		 * @return void
		 */
		public function register_booking_cpt() {

			$labels = array(
				'name'                  => esc_html__( 'Bookings', 'zeventra' ),
				'singular_name'         => esc_html__( 'Booking', 'zeventra' ),
				'menu_name'             => esc_html__( 'Bookings', 'zeventra' ),
				'name_admin_bar'        => esc_html__( 'Booking', 'zeventra' ),
				'add_new'               => esc_html__( 'Add Booking', 'zeventra' ),
				'add_new_item'          => esc_html__( 'Add New Booking', 'zeventra' ),
				'edit_item'             => esc_html__( 'Edit Booking', 'zeventra' ),
				'new_item'              => esc_html__( 'New Booking', 'zeventra' ),
				'view_item'             => esc_html__( 'View Booking', 'zeventra' ),
				'search_items'          => esc_html__( 'Search Bookings', 'zeventra' ),
				'not_found'             => esc_html__( 'No bookings found', 'zeventra' ),
				'not_found_in_trash'    => esc_html__( 'No bookings found in trash', 'zeventra' ),
				'all_items'             => esc_html__( 'All Bookings', 'zeventra' ),
			);

			$args = array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => true,
				'menu_position'       => 26,
				'menu_icon'           => 'dashicons-tickets-alt',
				'capability_type' => array( 'zozo_booking', 'zozo_bookings' ),
				'map_meta_cap'    => true,
				'hierarchical'        => false,
				'supports'            => array(
					'title',
				),
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'show_in_rest'        => false,
			);

			register_post_type( 'zozo_booking', $args );
		}

		/**
		 * Register booking statuses.
		 *
		 * @return void
		 */
		public function register_booking_statuses() {

			register_post_status(
				'confirmed',
				array(
					'label'                     => esc_html__( 'Confirmed', 'zeventra' ),
					'public'                    => false,
					'internal'                  => false,
					'label_count' => _n_noop(
						'Confirmed',
						'Confirmed',
						'zeventra'
					),
					'show_in_admin_status_list' => true,
				)
			);

			register_post_status(
				'pending_payment',
				array(
					'label'                     => esc_html__(
						'Pending Payment',
						'zeventra'
					),
					'public'                    => false,
					'internal'                  => false,
					'label_count' => _n_noop(
						'Pending Payment',
						'Pending Payment',
						'zeventra'
					),
					'show_in_admin_status_list' => true,
				)
			);

			register_post_status(
				'cancelled',
				array(
					'label'                     => esc_html__( 'Cancelled', 'zeventra' ),
					'public'                    => false,
					'internal'                  => false,
					'label_count' => _n_noop(
						'Cancelled',
						'Cancelled',
						'zeventra'
					),
					'show_in_admin_status_list' => true,
				)
			);

			register_post_status(
					'refunded',
					array(
						'label'                     => esc_html__( 'Refunded', 'zeventra' ),
						'public'                    => false,
						'internal'                  => false,
						'label_count' => _n_noop(
							'Refunded',
							'Refunded',
							'zeventra'
						),
						'show_in_admin_status_list' => true,
					)
				);

			register_post_status(
				'checked_in',
				array(
					'label'                     => esc_html__( 'Checked In', 'zeventra' ),
					'public'                    => false,
					'internal'                  => false,
					'label_count'               => _n_noop(
						'Checked In',
						'Checked In',
						'zeventra'
					),
					'show_in_admin_status_list' => true,
				)
			);
		}

		/**
		 * Booking columns.
		 *
		 * @param array $columns Columns.
		 *
		 * @return array
		 */
		public function booking_columns( $columns ) {

			$new_columns = array();

			$new_columns['cb']             = $columns['cb'];
			$new_columns['title']          = esc_html__( 'Booking ID', 'zeventra' );
			$new_columns['event']          = esc_html__( 'Event', 'zeventra' );
			$new_columns['customer_name']  = esc_html__( 'Customer', 'zeventra' );
			$new_columns['customer_email'] = esc_html__( 'Email', 'zeventra' );
			$new_columns['quantity']       = esc_html__( 'Tickets', 'zeventra' );
			$new_columns['status']         = esc_html__( 'Status', 'zeventra' );
			$new_columns['date']           = esc_html__( 'Date', 'zeventra' );
			$new_columns['total']          = esc_html__( 'Total', 'zeventra' );
			$new_columns['payment']        = esc_html__( 'Payment', 'zeventra' );

			return $new_columns;
		}

		/**
		 * Render custom columns.
		 *
		 * @param string $column Column.
		 * @param int    $post_id Post ID.
		 *
		 * @return void
		 */
		public function render_booking_columns( $column, $post_id ) {

			switch ( $column ) {

				case 'event':

					$event_id = absint(
						get_post_meta(
							$post_id,
							'_zozo_event_id',
							true
						)
					);

					if ( $event_id ) {
						echo esc_html( zozo_eb_get_plain_post_title( $event_id ) );
					}

					break;

				case 'customer_name':

					echo esc_html(
						get_post_meta(
							$post_id,
							'_zozo_customer_name',
							true
						)
					);

					break;

				case 'customer_email':

					echo esc_html(
						get_post_meta(
							$post_id,
							'_zozo_customer_email',
							true
						)
					);

					break;

				case 'quantity':

					echo esc_html(
						absint(
							get_post_meta(
								$post_id,
								'_zozo_ticket_qty',
								true
							)
						)
					);

					break;

				case 'total':

					$amount = get_post_meta(
						$post_id,
						'_zozo_payment_amount',
						true
					);

					if ( '' === $amount ) {

						$amount = get_post_meta(
							$post_id,
							'_zozo_booking_total',
							true
						);

					}

					$currency = get_post_meta(
						$post_id,
						'_zozo_payment_currency',
						true
					);

					if ( empty( $currency ) ) {
						$currency = 'USD';
					}

					echo esc_html(
						number_format_i18n(
							(float) $amount,
							2
						)
					);

					echo ' ' . esc_html( $currency );

					break;
					
				case 'payment':

					$gateway = get_post_meta(
						$post_id,
						'_zozo_payment_method',
						true
					);

					$status = get_post_meta(
						$post_id,
						'_zozo_payment_status',
						true
					);

					if ( empty( $gateway ) ) {
						$gateway = 'Free';
					}

					if ( empty( $status ) ) {
						$status = 'Unpaid';
					}

					$gateway_names = array(
						'paypal'   => 'PayPal',
						'stripe'   => 'Stripe',
						'razorpay' => 'Razorpay',
						'manual'   => 'Manual',
						'free'     => 'Free',
					);

					$gateway = isset( $gateway_names[ strtolower( $gateway ) ] )
						? $gateway_names[ strtolower( $gateway ) ]
						: ucfirst( $gateway );

					echo '<strong>' . esc_html( $gateway ) . '</strong><br>';
					echo '<small>' . esc_html( ucfirst( $status ) ) . '</small>';

					break;

				case 'status':

					$status = get_post_status( $post_id );

					echo esc_html( ucfirst( str_replace( '_', ' ', $status ) ) );

					break;

			}
		}

		/**
		 * Sortable columns.
		 *
		 * @param array $columns Columns.
		 *
		 * @return array
		 */
		public function sortable_columns( $columns ) {

			$columns['event']    = 'event';
			$columns['quantity'] = 'quantity';

			return $columns;
		}

		/**
		 * Create booking.
		 *
		 * Capacity-limited events acquire a MySQL advisory lock, re-check
		 * availability with the canonical seat counter, then insert. A final
		 * recount after insert rejects and rolls back the booking if capacity
		 * would be exceeded.
		 *
		 * @param array $data Booking data.
		 *
		 * @return int|WP_Error
		 */
		public static function create_booking( $data ) {

			if ( ! is_user_logged_in() ) {
				return new WP_Error(
					'login_required',
					__(
						'You must be logged in to book this event.',
						'zeventra'
					)
				);
			}

			$event_id = isset( $data['event_id'] )
				? absint( $data['event_id'] )
				: 0;
			$quantity = isset( $data['quantity'] )
				? absint( $data['quantity'] )
				: 0;

			if ( ! $event_id || $quantity <= 0 ) {
				return new WP_Error(
					'invalid_booking_data',
					__(
						'Unable to create booking. Please try again.',
						'zeventra'
					)
				);
			}

			$capacity_guard = class_exists( 'Zeventra_EB_Booking_Functions' );
			$lock_ready     = true;

			if ( $capacity_guard ) {
				$lock_ready = Zeventra_EB_Booking_Functions::acquire_capacity_lock(
					$event_id
				);

				if ( ! $lock_ready ) {
					return new WP_Error(
						'capacity_busy',
						__(
							'Unable to reserve tickets right now. Please try again.',
							'zeventra'
						)
					);
				}

				Zeventra_EB_Booking_Functions::clear_booking_count_cache(
					$event_id
				);

				if (
					! Zeventra_EB_Booking_Functions::has_available_capacity(
						$event_id,
						$quantity
					)
				) {
					Zeventra_EB_Booking_Functions::release_capacity_lock(
						$event_id
					);

					return new WP_Error(
						'capacity_exceeded',
						__(
							'Requested tickets exceed the available capacity.',
							'zeventra'
						)
					);
				}
			}

			$post_id = wp_insert_post(
				array(
					'post_type'   => 'zozo_booking',
					'post_status' => ! empty( $data['post_status'] )
					? sanitize_key( $data['post_status'] )
					: 'confirmed',
					'post_title'  => sprintf(
						/* translators: %d booking id */
						esc_html__( 'Booking #%d', 'zeventra' ),
						time()
					),
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				if ( $capacity_guard ) {
					Zeventra_EB_Booking_Functions::release_capacity_lock(
						$event_id
					);
				}
				return $post_id;
			}

			update_post_meta(
				$post_id,
				'_zozo_event_id',
				$event_id
			);

			update_post_meta(
				$post_id,
				'_zozo_customer_name',
				sanitize_text_field( $data['name'] )
			);

			update_post_meta(
				$post_id,
				'_zozo_customer_email',
				sanitize_email( $data['email'] )
			);

			update_post_meta(
				$post_id,
				'_zozo_customer_phone',
				sanitize_text_field( $data['phone'] )
			);

			update_post_meta(
				$post_id,
				'_zozo_ticket_qty',
				$quantity
			);

			/*
			 * Authoritative price/total: always from event meta × quantity.
			 * Optional coupon_code is re-validated server-side.
			 * Never trust caller-supplied ticket_price / total.
			 */
			$ticket_price  = (float) get_post_meta(
				$event_id,
				'_zozo_ticket_price',
				true
			);
			$booking_total = round( $ticket_price * $quantity, 2 );
			$discount      = 0.0;
			$coupon_id     = 0;
			$coupon_code   = '';

			if (
				! empty( $data['coupon_code'] ) &&
				class_exists( 'Zeventra_EB_Booking_Functions' )
			) {
				$totals = Zeventra_EB_Booking_Functions::calculate_booking_totals(
					$event_id,
					$quantity,
					(string) $data['coupon_code']
				);

				$ticket_price  = (float) $totals['ticket_price'];
				$booking_total = (float) $totals['total_amount'];
				$discount      = (float) $totals['discount_amount'];
				$coupon_id     = absint( $totals['coupon_id'] );
				$coupon_code   = (string) $totals['coupon_code'];

				if ( '' !== $totals['coupon_error'] ) {
					if ( $capacity_guard ) {
						Zeventra_EB_Booking_Functions::release_capacity_lock(
							$event_id
						);
					}
					wp_delete_post( $post_id, true );

					return new WP_Error(
						'invalid_coupon',
						$totals['coupon_error']
					);
				}
			}

			update_post_meta(
				$post_id,
				'_zozo_ticket_price',
				$ticket_price
			);

			update_post_meta(
				$post_id,
				'_zozo_booking_total',
				$booking_total
			);

			update_post_meta(
				$post_id,
				'_zozo_total_amount',
				$booking_total
			);

			update_post_meta(
				$post_id,
				'_zozo_original_amount',
				round( $ticket_price * $quantity, 2 )
			);

			update_post_meta(
				$post_id,
				'_zozo_discount_amount',
				$discount
			);

			update_post_meta(
				$post_id,
				'_zozo_coupon_id',
				$coupon_id
			);

			update_post_meta(
				$post_id,
				'_zozo_coupon_code',
				$coupon_code
			);

			update_post_meta(
				$post_id,
				'_zozo_booking_date',
				current_time( 'mysql' )
			);

			if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
				update_post_meta(
					$post_id,
					'_zozo_booking_reference',
					Zeventra_EB_Booking_Functions::generate_reference( $post_id )
				);
			}

			if ( $capacity_guard ) {
				Zeventra_EB_Booking_Functions::clear_booking_count_cache(
					$event_id
				);

				$capacity = Zeventra_EB_Booking_Functions::get_capacity(
					$event_id
				);

				if ( $capacity > 0 ) {
					$booked = Zeventra_EB_Booking_Functions::get_booking_count(
						$event_id
					);

					if ( $booked > $capacity ) {
						wp_delete_post( $post_id, true );

						Zeventra_EB_Booking_Functions::clear_booking_count_cache(
							$event_id
						);
						Zeventra_EB_Booking_Functions::release_capacity_lock(
							$event_id
						);

						return new WP_Error(
							'capacity_exceeded',
							__(
								'Requested tickets exceed the available capacity.',
								'zeventra'
							)
						);
					}
				}

				Zeventra_EB_Booking_Functions::release_capacity_lock(
					$event_id
				);
			}

			return $post_id;
		}

		/**
		 * Get booked tickets count.
		 *
		 * @param int $event_id Event ID.
		 *
		 * @return int
		 */
		public static function get_booked_count( $event_id ) {

			if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
				return Zeventra_EB_Booking_Functions::get_booking_count( $event_id );
			}

			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => array(
						'confirmed',
					),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'   => '_zozo_event_id',
							'value' => absint( $event_id ),
						),
					),
				)
			);

			$total = 0;

			foreach ( $bookings as $booking_id ) {

				$total += absint(
					get_post_meta(
						$booking_id,
						'_zozo_ticket_qty',
						true
					)
				);
			}

			return absint( $total );
		}
	}

	new Zeventra_EB_Booking_CPT();
}