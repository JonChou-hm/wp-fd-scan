<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Event_Attendees_Metabox' ) ) {

	class Zeventra_EB_Event_Attendees_Metabox {

		public function __construct() {

			add_action(
				'add_meta_boxes',
				array(
					$this,
					'register_metabox',
				)
			);
		}

		public function register_metabox() {

			add_meta_box(
				'zozo_event_attendees',
				__( 'Event Attendees', 'zeventra' ),
				array(
					$this,
					'render_metabox',
				),
				'zozo_event',
				'normal',
				'high'
			);
		}

		public function render_metabox(
			$post
		) {

			$event_id = absint( $post->ID );

			if ( ! $event_id ) {

				echo '<p>' . esc_html__( 'No attendees found.', 'zeventra' ) . '</p>';
				return;
			}

			/*
			 * Bookings use custom statuses (confirmed, pending_payment, etc.),
			 * not "publish". Default get_posts() post_status would hide them.
			 * Match Booking Dashboard: post_status => any, meta _zozo_event_id.
			 */
			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_zozo_event_id',
							'value' => $event_id,
						),
					),
				)
			);

			if ( empty( $bookings ) ) {

				echo '<p>' . esc_html__( 'No attendees found.', 'zeventra' ) . '</p>';
				return;
			}

			?>

			<table class="widefat striped">

				<thead>

					<tr>

						<th>Reference</th>
						<th>Name</th>
						<th>Email</th>
						<th>Phone</th>
						<th>Tickets</th>
						<th>Event Date</th>
						<th>Payment</th>
					</tr>

				</thead>

				<tbody>

				<?php
				foreach ( $bookings as $booking ) :
				?>

					<tr>

						<td>
							<?php
							echo esc_html(
								get_post_meta(
									$booking->ID,
									'_zozo_booking_reference',
									true
								)
							);
							?>
						</td>

						<td>
							<?php
							echo esc_html(
								get_post_meta(
									$booking->ID,
									'_zozo_customer_name',
									true
								)
							);
							?>
						</td>

						<td>
							<?php
							echo esc_html(
								get_post_meta(
									$booking->ID,
									'_zozo_customer_email',
									true
								)
							);
							?>
						</td>

						<td>
							<?php
							echo esc_html(
								get_post_meta(
									$booking->ID,
									'_zozo_customer_phone',
									true
								)
							);
							?>
						</td>

						<td>
							<?php
							echo esc_html(
								get_post_meta(
									$booking->ID,
									'_zozo_ticket_qty',
									true
								)
                            );
							?>
						</td>

						<td>
							<?php
							echo esc_html(
								get_post_meta(
									$booking->ID,
									'_zozo_booking_date',
									true
								)
							);
							?>
						</td>

						<td>

							<?php
							echo esc_html(
								ucfirst(
									get_post_meta(
										$booking->ID,
										'_zozo_payment_status',
										true
									)
								)
							);
							?>

						</td>

					</tr>

				<?php endforeach; ?>

				</tbody>

			</table>

			<?php
		}
	}

	new Zeventra_EB_Event_Attendees_Metabox();
}
