<?php

if (!defined('ABSPATH')) exit;

/**
 * Booking Meta Boxes
 * Provides admin UI for editing booking fields
 */

// Add meta boxes
add_action( 'add_meta_boxes', 'mhmb_add_booking_meta_boxes' );

function mhmb_add_booking_meta_boxes() {
	add_meta_box(
		'mhmb_booking_details',
		__( 'Booking Details', 'moustafahesham-mentor-bookings' ),
		'mhmb_booking_details_callback',
		'mhmb_booking',
		'normal',
		'high'
	);

	add_meta_box(
		'mhmb_booking_customer',
		__( 'Customer Information', 'moustafahesham-mentor-bookings' ),
		'mhmb_booking_customer_callback',
		'mhmb_booking',
		'normal',
		'high'
	);

	add_meta_box(
		'mhmb_booking_session',
		__( 'Session Details', 'moustafahesham-mentor-bookings' ),
		'mhmb_booking_session_callback',
		'mhmb_booking',
		'normal',
		'high'
	);
}

// Meta box callbacks
function mhmb_booking_details_callback( $post ) {
	wp_nonce_field( 'mhmb_save_booking_meta', 'mhmb_booking_nonce' );

	$booking = MHMB_Booking::get_booking( $post->ID );
	if ( ! $booking ) {
		return;
	}

	$mentor_id = $booking->get_mentor_id();
	$status = $booking->get_status();

	// Get all mentors for dropdown
	$mentors = get_posts( array(
		'post_type' => 'mhmb_mentor',
		'posts_per_page' => -1,
		'orderby' => 'title',
		'order' => 'ASC',
	) );

	$statuses = array(
		'pending'   => __( 'Pending', 'moustafahesham-mentor-bookings' ),
		'payment'   => __( 'Payment', 'moustafahesham-mentor-bookings' ),
		'confirmed' => __( 'Confirmed', 'moustafahesham-mentor-bookings' ),
		'cancelled' => __( 'Cancelled', 'moustafahesham-mentor-bookings' ),
		'completed' => __( 'Completed', 'moustafahesham-mentor-bookings' ),
	);

	?>
	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="mentor"><?php echo esc_html__( 'Mentor', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<select name="mentor" id="mentor" class="regular-text">
					<option value=""><?php echo esc_html__( 'Select a mentor', 'moustafahesham-mentor-bookings' ); ?></option>
					<?php foreach ( $mentors as $mentor_post ) : ?>
						<option value="<?php echo esc_attr( $mentor_post->ID ); ?>"
								<?php selected( $mentor_id, $mentor_post->ID ); ?>>
							<?php echo esc_html( $mentor_post->post_title ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="status"><?php echo esc_html__( 'Booking Status', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<select name="status" id="status" class="regular-text">
					<?php foreach ( $statuses as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
	</table>
	<?php
}

function mhmb_booking_customer_callback( $post ) {
	$booking = MHMB_Booking::get_booking( $post->ID );
	if ( ! $booking ) {
		return;
	}

	$name = $booking->get_name();
	$email = $booking->get_email();
	$phone_number = $booking->get_phone_number();

	?>
	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="name"><?php echo esc_html__( 'Name', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<input type="text"
					   name="name"
					   id="name"
					   value="<?php echo esc_attr( $name ); ?>"
					   class="regular-text" />
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="email"><?php echo esc_html__( 'Email', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<input type="email"
					   name="email"
					   id="email"
					   value="<?php echo esc_attr( $email ); ?>"
					   class="regular-text" />
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="phone_number"><?php echo esc_html__( 'Phone Number', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<input type="text"
					   name="phone_number"
					   id="phone_number"
					   value="<?php echo esc_attr( $phone_number ); ?>"
					   class="regular-text" />
			</td>
		</tr>
	</table>
	<?php
}

function mhmb_booking_session_callback( $post ) {
	$booking = MHMB_Booking::get_booking( $post->ID );
	if ( ! $booking ) {
		return;
	}

	$start_time = $booking->get_start_time();
	$end_time = $booking->get_end_time();

	// Convert to datetime-local format
	$start_datetime = '';
	$end_datetime = '';

	if ( $start_time ) {
		try {
			// Handle ISO 8601 format (e.g., "2026-01-16T20:53:00+02:00")
			$dt = new DateTime( $start_time );
			$start_datetime = $dt->format( 'Y-m-d\TH:i' );
		} catch ( Exception $e ) {
			// Fallback for other formats
			$dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $start_time );
			if ( $dt ) {
				$start_datetime = $dt->format( 'Y-m-d\TH:i' );
			}
		}
	}

	if ( $end_time ) {
		try {
			// Handle ISO 8601 format (e.g., "2026-01-16T20:53:00+02:00")
			$dt = new DateTime( $end_time );
			$end_datetime = $dt->format( 'Y-m-d\TH:i' );
		} catch ( Exception $e ) {
			// Fallback for other formats
			$dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $end_time );
			if ( $dt ) {
				$end_datetime = $dt->format( 'Y-m-d\TH:i' );
			}
		}
	}

	?>
	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="start_time"><?php echo esc_html__( 'Start Time', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<input type="datetime-local"
					   name="start_time"
					   id="start_time"
					   value="<?php echo esc_attr( $start_datetime ); ?>"
					   class="regular-text" />
				<p class="description"><?php echo esc_html__( 'Session start date and time', 'moustafahesham-mentor-bookings' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="end_time"><?php echo esc_html__( 'End Time', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<input type="datetime-local"
					   name="end_time"
					   id="end_time"
					   value="<?php echo esc_attr( $end_datetime ); ?>"
					   class="regular-text" />
				<p class="description"><?php echo esc_html__( 'Session end date and time', 'moustafahesham-mentor-bookings' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}

// Save meta box data
add_action( 'save_post_mhmb_booking', 'mhmb_save_booking_meta', 10, 2 );

function mhmb_save_booking_meta( $post_id, $post ) {
	// Security checks
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce should not be sanitized
	if ( ! isset( $_POST['mhmb_booking_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mhmb_booking_nonce'] ) ), 'mhmb_save_booking_meta' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$booking = MHMB_Booking::get_booking( $post_id );
	if ( ! $booking ) {
		return;
	}

	// Save mentor
	if ( isset( $_POST['mentor'] ) ) {
		$booking->set_mentor( intval(wp_unslash($_POST['mentor'])) );
	}

	// Save customer info
	if ( isset( $_POST['name'] ) ) {
		$booking->set_name( sanitize_text_field(wp_unslash($_POST['name'])) );
	}

	if ( isset( $_POST['email'] ) ) {
		$booking->set_email( sanitize_email(wp_unslash($_POST['email'])) );
	}

	if ( isset( $_POST['phone_number'] ) ) {
		$booking->set_phone_number( sanitize_text_field(wp_unslash($_POST['phone_number'])) );
	}

	// Save session times
	if ( isset( $_POST['start_time'] ) ) {
		// Convert from datetime-local format to MySQL format
		$start_time = str_replace( 'T', ' ', sanitize_text_field(wp_unslash($_POST['start_time'])) ) . ':00';
		$booking->set_start_time( $start_time );
	}

	if ( isset( $_POST['end_time'] ) ) {
		// Convert from datetime-local format to MySQL format
		$end_time = str_replace( 'T', ' ', sanitize_text_field(wp_unslash($_POST['end_time'])) ) . ':00';
		$booking->set_end_time( $end_time );
	}

	// Save status (this will automatically update mentor stats)
	if ( isset( $_POST['status'] ) ) {
		$status = sanitize_text_field( wp_unslash( $_POST['status'] ) );
		if ( in_array( $status, array( 'pending', 'payment', 'confirmed', 'cancelled', 'completed' ), true ) ) {
			$booking->set_status( $status );
		}
	}
}
