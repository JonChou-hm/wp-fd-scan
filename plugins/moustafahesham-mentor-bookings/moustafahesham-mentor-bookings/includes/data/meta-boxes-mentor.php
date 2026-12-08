<?php

if (!defined('ABSPATH')) exit;

/**
 * Mentor Meta Boxes
 * Provides admin UI for editing mentor fields
 */

// Add meta boxes
add_action( 'add_meta_boxes', 'mhmb_add_mentor_meta_boxes' );

function mhmb_add_mentor_meta_boxes() {
	add_meta_box(
		'mhmb_mentor_details',
		__( 'Mentor Details', 'moustafahesham-mentor-bookings' ),
		'mhmb_mentor_details_callback',
		'mhmb_mentor',
		'normal',
		'high'
	);

	add_meta_box(
		'mhmb_mentor_availability',
		__( 'Availability Settings', 'moustafahesham-mentor-bookings' ),
		'mhmb_mentor_availability_callback',
		'mhmb_mentor',
		'normal',
		'high'
	);

	add_meta_box(
		'mhmb_mentor_hours',
		__( 'Session Hours', 'moustafahesham-mentor-bookings' ),
		'mhmb_mentor_hours_callback',
		'mhmb_mentor',
		'normal',
		'high'
	);

	add_meta_box(
		'mhmb_mentor_stats',
		__( 'Session Statistics', 'moustafahesham-mentor-bookings' ),
		'mhmb_mentor_stats_callback',
		'mhmb_mentor',
		'side',
		'default'
	);
}

/**
 * Map a day number (0=Sunday..6=Saturday) to its lowercase English key, used as the
 * `data-day` value linking the availability checkboxes to their hours section — kept
 * separate from the translated label so the JS lookup survives i18n.
 */
function mhmb_day_number_to_key( $number ) {
	$map = array(
		0 => 'sunday',
		1 => 'monday',
		2 => 'tuesday',
		3 => 'wednesday',
		4 => 'thursday',
		5 => 'friday',
		6 => 'saturday',
	);
	return isset( $map[ $number ] ) ? $map[ $number ] : 'sunday';
}

// Meta box callbacks
function mhmb_mentor_details_callback( $post ) {
	wp_nonce_field( 'mhmb_save_mentor_meta', 'mhmb_mentor_nonce' );

	$mentor = MHMB_Mentor::get_mentor( $post->ID );
	if ( ! $mentor ) {
		return;
	}

	$email = $mentor->get_email();

	?>
	<p class="description">
		<?php echo esc_html__( "Whoever is set as this post's Author (see the Author panel) can manage this mentor's schedule and bookings — they need the Author role or higher for that to work.", 'moustafahesham-mentor-bookings' ); ?>
	</p>
	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="mentor_email"><?php echo esc_html__( 'Email', 'moustafahesham-mentor-bookings' ); ?> <span class="required">*</span></label>
			</th>
			<td>
				<input type="email"
					   name="mentor_email"
					   id="mentor_email"
					   value="<?php echo esc_attr( $email ); ?>"
					   class="regular-text"
					   required />
				<p class="description"><?php echo esc_html__( 'Email that you want to get booking information on', 'moustafahesham-mentor-bookings' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}

function mhmb_mentor_availability_callback( $post ) {
	$mentor = MHMB_Mentor::get_mentor( $post->ID );
	if ( ! $mentor ) {
		return;
	}

	$available_days = $mentor->get_available_days();
	$start = $mentor->get_availability_start();
	$end = $mentor->get_availability_end();
	$individual_days = $mentor->is_individual_days();

	$days = array(
		6 => __( 'Saturday', 'moustafahesham-mentor-bookings' ),
		0 => __( 'Sunday', 'moustafahesham-mentor-bookings' ),
		1 => __( 'Monday', 'moustafahesham-mentor-bookings' ),
		2 => __( 'Tuesday', 'moustafahesham-mentor-bookings' ),
		3 => __( 'Wednesday', 'moustafahesham-mentor-bookings' ),
		4 => __( 'Thursday', 'moustafahesham-mentor-bookings' ),
		5 => __( 'Friday', 'moustafahesham-mentor-bookings' ),
	);

	?>
	<table class="form-table">
		<tr>
			<th scope="row"><?php echo esc_html__( 'Available Days', 'moustafahesham-mentor-bookings' ); ?></th>
			<td>
				<fieldset>
					<?php foreach ( $days as $value => $label ) : ?>
						<label style="display: block; margin-bottom: 5px;">
							<input type="checkbox"
								   name="available_days[]"
								   value="<?php echo esc_attr( $value ); ?>"
								   data-day-key="<?php echo esc_attr( mhmb_day_number_to_key( $value ) ); ?>"
								   <?php checked( in_array( $value, $available_days ) ); ?> />
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="start"><?php echo esc_html__( 'Availability Window Start', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<input type="number"
					   name="start"
					   id="start"
					   value="<?php echo esc_attr( $start ); ?>"
					   class="small-text"
					   min="1"
					   step="1" />
				<p class="description"><?php echo esc_html__( 'Minimum number of days in the future that customers can book', 'moustafahesham-mentor-bookings' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="end"><?php echo esc_html__( 'Availability Window End', 'moustafahesham-mentor-bookings' ); ?></label>
			</th>
			<td>
				<input type="number"
					   name="end"
					   id="end"
					   value="<?php echo esc_attr( $end ); ?>"
					   class="small-text"
					   min="1"
					   step="1" />
				<p class="description"><?php echo esc_html__( 'Maximum number of days in the future that customers can book', 'moustafahesham-mentor-bookings' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo esc_html__( 'Individual Days Schedule', 'moustafahesham-mentor-bookings' ); ?></th>
			<td>
				<label>
					<input type="checkbox"
						   name="individual_days"
						   id="individual_days"
						   value="1"
						   <?php checked( $individual_days ); ?> />
					<?php echo esc_html__( 'Set different session times for each day', 'moustafahesham-mentor-bookings' ); ?>
				</label>
				<p class="description"><?php echo esc_html__( 'If unchecked, the same session times will apply to all selected days', 'moustafahesham-mentor-bookings' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}

function mhmb_mentor_hours_callback( $post ) {
	$mentor = MHMB_Mentor::get_mentor( $post->ID );
	if ( ! $mentor ) {
		return;
	}

	$hours = $mentor->get_hours();
	$available_days = $mentor->get_available_days();

	$days = array(
		'saturday' => __( 'Saturday', 'moustafahesham-mentor-bookings' ),
		'sunday' => __( 'Sunday', 'moustafahesham-mentor-bookings' ),
		'monday' => __( 'Monday', 'moustafahesham-mentor-bookings' ),
		'tuesday' => __( 'Tuesday', 'moustafahesham-mentor-bookings' ),
		'wednesday' => __( 'Wednesday', 'moustafahesham-mentor-bookings' ),
		'thursday' => __( 'Thursday', 'moustafahesham-mentor-bookings' ),
		'friday' => __( 'Friday', 'moustafahesham-mentor-bookings' ),
	);

	$day_numbers = array(
		'saturday' => 6,
		'sunday' => 0,
		'monday' => 1,
		'tuesday' => 2,
		'wednesday' => 3,
		'thursday' => 4,
		'friday' => 5,
	);

	$currency_symbol = get_option( 'mhmb_settings' )['mhmb_currency_symbol'] ?? '';

	?>
	<div class="mhmb-common-hours">
		<h4><?php echo esc_html__( 'Common Hours (applies to all selected days)', 'moustafahesham-mentor-bookings' ); ?></h4>
		<div class="mhmb-hours-repeater">
			<?php if ( ! empty( $hours ) ) : ?>
				<?php foreach ( $hours as $index => $hour ) : ?>
					<div class="mhmb-hours-row">
						<label>
							<?php echo esc_html__( 'Start Time', 'moustafahesham-mentor-bookings' ); ?>
							<input type="time"
								   name="hours[<?php echo esc_attr($index); ?>][start_time]"
								   value="<?php echo esc_attr( isset( $hour['start_time'] ) ? mhmb_convert_time_to_24h( $hour['start_time'] ) : '' ); ?>"
								   required />
						</label>
						<label>
							<?php echo esc_html__( 'Duration (minutes)', 'moustafahesham-mentor-bookings' ); ?>
							<input type="number"
								   name="hours[<?php echo esc_attr($index); ?>][session_duration]"
								   value="<?php echo esc_attr( isset( $hour['session_duration'] ) ? $hour['session_duration'] : 30 ); ?>"
								   min="30"
								   max="360"
								   step="15"
								   required
								   style="width: 80px;" />
						</label>
						<label>
							<?php /* translators: %s: currency symbol */ printf( esc_html__( 'Rate (%s)', 'moustafahesham-mentor-bookings' ), esc_html( $currency_symbol ) ); ?>
							<input type="number"
								   name="hours[<?php echo esc_attr($index); ?>][session_rate]"
								   value="<?php echo esc_attr( isset( $hour['session_rate'] ) ? $hour['session_rate'] : 0 ); ?>"
								   min="0"
								   step="1"
								   required
								   style="width: 100px;" />
						</label>
						<a href="#" class="mhmb-remove-hour" title="<?php echo esc_attr__( 'Remove', 'moustafahesham-mentor-bookings' ); ?>">&times;</a>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<button type="button" class="button mhmb-button-add-hour" data-name="hours"><?php echo esc_html__( 'Add Time Slot', 'moustafahesham-mentor-bookings' ); ?></button>
	</div>

	<div class="mhmb-individual-days-container">
		<h4><?php echo esc_html__( 'Individual Day Hours', 'moustafahesham-mentor-bookings' ); ?></h4>
		<p class="description"><?php echo esc_html__( 'Set specific hours for each day of the week', 'moustafahesham-mentor-bookings' ); ?></p>

		<?php foreach ( $days as $day_key => $day_label ) : ?>
			<?php
			$day_hours = $mentor->get_day_hours( $day_key );
			$day_number = $day_numbers[ $day_key ];
			$is_available = in_array( $day_number, $available_days );
			?>
			<div class="mhmb-day-section <?php echo $is_available ? 'active' : ''; ?>" data-day="<?php echo esc_attr( $day_key ); ?>">
				<h4><?php echo esc_html( $day_label ); ?></h4>
				<div class="mhmb-hours-repeater">
					<?php if ( ! empty( $day_hours ) ) : ?>
						<?php foreach ( $day_hours as $index => $hour ) : ?>
							<div class="mhmb-hours-row">
								<label>
									<?php echo esc_html__( 'Start Time', 'moustafahesham-mentor-bookings' ); ?>
									<input type="time"
										   name="<?php echo esc_attr($day_key); ?>_hours[<?php echo esc_attr($index); ?>][start_time]"
										   value="<?php echo esc_attr( isset( $hour['start_time'] ) ? mhmb_convert_time_to_24h( $hour['start_time'] ) : '' ); ?>"
										   required />
								</label>
								<label>
									<?php echo esc_html__( 'Duration (minutes)', 'moustafahesham-mentor-bookings' ); ?>
									<input type="number"
										   name="<?php echo esc_attr($day_key); ?>_hours[<?php echo esc_attr($index); ?>][session_duration]"
										   value="<?php echo esc_attr( isset( $hour['session_duration'] ) ? $hour['session_duration'] : 30 ); ?>"
										   min="30"
										   max="360"
										   step="15"
										   required
										   style="width: 80px;" />
								</label>
								<label>
									<?php /* translators: %s: currency symbol */ printf( esc_html__( 'Rate (%s)', 'moustafahesham-mentor-bookings' ), esc_html( $currency_symbol ) ); ?>
									<input type="number"
										   name="<?php echo esc_attr($day_key); ?>_hours[<?php echo esc_attr($index); ?>][session_rate]"
										   value="<?php echo esc_attr( isset( $hour['session_rate'] ) ? $hour['session_rate'] : 0 ); ?>"
										   min="0"
										   step="1"
										   required
										   style="width: 100px;" />
								</label>
								<a href="#" class="mhmb-remove-hour" title="<?php echo esc_attr__( 'Remove', 'moustafahesham-mentor-bookings' ); ?>">&times;</a>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<button type="button" class="button mhmb-button-add-hour" data-name="<?php echo esc_attr($day_key); ?>_hours"><?php echo esc_html__( 'Add Time Slot', 'moustafahesham-mentor-bookings' ); ?></button>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
}

function mhmb_mentor_stats_callback( $post ) {
	$mentor = MHMB_Mentor::get_mentor( $post->ID );
	if ( ! $mentor ) {
		return;
	}

	$stats = $mentor->get_all_stats();

	$labels = array(
		'pending'   => __( 'Pending:', 'moustafahesham-mentor-bookings' ),
		'payment'   => __( 'Payment:', 'moustafahesham-mentor-bookings' ),
		'confirmed' => __( 'Confirmed:', 'moustafahesham-mentor-bookings' ),
		'cancelled' => __( 'Cancelled:', 'moustafahesham-mentor-bookings' ),
		'completed' => __( 'Completed:', 'moustafahesham-mentor-bookings' ),
	);
	?>
	<ul class="mhmb-stats">
		<?php foreach ( $labels as $key => $label ) : ?>
			<li>
				<span class="mhmb-stats-label"><?php echo esc_html( $label ); ?></span>
				<span class="mhmb-stats-value"><?php echo esc_html( $stats[ $key ] ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

// Save meta box data
add_action( 'save_post_mhmb_mentor', 'mhmb_save_mentor_meta', 10, 2 );

function mhmb_save_mentor_meta( $post_id, $post ) {
	// Security checks
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce should not be sanitized
	if ( ! isset( $_POST['mhmb_mentor_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mhmb_mentor_nonce'] ) ), 'mhmb_save_mentor_meta' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$mentor = MHMB_Mentor::get_mentor( $post_id );
	if ( ! $mentor ) {
		return;
	}

	// Save email
	if ( isset( $_POST['mentor_email'] ) ) {
		$mentor->set_email( sanitize_email(wp_unslash($_POST['mentor_email'])) );
	}

	// Save available days
	$available_days = isset( $_POST['available_days'] ) ? array_map( 'intval', wp_unslash( $_POST['available_days'] ) ) : array();
	$mentor->set_available_days( $available_days );

	// Save availability window
	if ( isset( $_POST['start'] ) ) {
		$mentor->set_availability_start( intval(wp_unslash($_POST['start'])) );
	}

	if ( isset( $_POST['end'] ) ) {
		$mentor->set_availability_end( intval(wp_unslash($_POST['end'])) );
	}

	// Save individual days setting
	$individual_days = isset( $_POST['individual_days'] ) ? true : false;
	$mentor->set_individual_days( $individual_days );

	if ( $individual_days ) {
		// Clear common hours when using individual days
		$mentor->set_hours( array() );

		// Save individual day hours
		$days = array( 'saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday' );
		foreach ( $days as $day ) {
			$field_name = $day . '_hours';
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized within the loop
			if ( isset( $_POST[ $field_name ] ) && is_array( $_POST[ $field_name ] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized within the loop
				$day_hours_raw = wp_unslash($_POST[ $field_name ]);
				$day_hours = array();
				foreach ( $day_hours_raw as $hour ) {
					if ( ! empty( $hour['start_time'] ) ) {
						$day_hours[] = array(
							'start_time' => mhmb_convert_time_to_12h( sanitize_text_field($hour['start_time']) ),
							'session_duration' => isset( $hour['session_duration'] ) ? intval( $hour['session_duration'] ) : 30,
							'session_rate' => isset( $hour['session_rate'] ) ? floatval( $hour['session_rate'] ) : 0,
						);
					}
				}
				$mentor->set_day_hours( $day, $day_hours );
			} else {
				// Clear hours for days without data
				$mentor->set_day_hours( $day, array() );
			}
		}
	} else {
		// Clear all individual day hours when using common hours
		$days = array( 'saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday' );
		foreach ( $days as $day ) {
			$mentor->set_day_hours( $day, array() );
		}

		// Save common hours
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized within the loop
		if ( isset( $_POST['hours'] ) && is_array( $_POST['hours'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized within the loop
			$hours_raw = wp_unslash($_POST['hours']);
			$hours = array();
			foreach ( $hours_raw as $hour ) {
				if ( ! empty( $hour['start_time'] ) ) {
					$hours[] = array(
						'start_time' => mhmb_convert_time_to_12h( sanitize_text_field($hour['start_time']) ),
						'session_duration' => isset( $hour['session_duration'] ) ? intval( $hour['session_duration'] ) : 30,
						'session_rate' => isset( $hour['session_rate'] ) ? floatval( $hour['session_rate'] ) : 0,
					);
				}
			}
			$mentor->set_hours( $hours );
		} else {
			$mentor->set_hours( array() );
		}
	}
}
