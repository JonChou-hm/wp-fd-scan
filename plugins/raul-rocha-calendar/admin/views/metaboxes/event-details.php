<?php
/**
 * Event details metabox.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<table class="form-table" role="presentation">
	<tbody>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_start_date"><?php esc_html_e( 'Start date', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="date" id="_raul_rocha_calendar_start_date" name="_raul_rocha_calendar_start_date" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_start_date'] ); ?>" required>
				<p class="description"><?php esc_html_e( 'Required to publish the event.', 'raul-rocha-calendar' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_start_time"><?php esc_html_e( 'Start time', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="time" id="_raul_rocha_calendar_start_time" name="_raul_rocha_calendar_start_time" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_start_time'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_end_date"><?php esc_html_e( 'End date', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="date" id="_raul_rocha_calendar_end_date" name="_raul_rocha_calendar_end_date" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_end_date'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_end_time"><?php esc_html_e( 'End time', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="time" id="_raul_rocha_calendar_end_time" name="_raul_rocha_calendar_end_time" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_end_time'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'All day', 'raul-rocha-calendar' ); ?></th>
			<td>
				<label for="_raul_rocha_calendar_all_day">
					<input type="checkbox" id="_raul_rocha_calendar_all_day" name="_raul_rocha_calendar_all_day" value="1" <?php checked( '1', $raul_rocha_calendar_meta['_raul_rocha_calendar_all_day'] ); ?>>
					<?php esc_html_e( 'This event lasts all day', 'raul-rocha-calendar' ); ?>
				</label>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_event_type"><?php esc_html_e( 'Event type', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<select id="_raul_rocha_calendar_event_type" name="_raul_rocha_calendar_event_type">
					<?php foreach ( $raul_rocha_calendar_event_types as $raul_rocha_calendar_type_value => $raul_rocha_calendar_type_label ) : ?>
						<option value="<?php echo esc_attr( $raul_rocha_calendar_type_value ); ?>" <?php selected( $raul_rocha_calendar_meta['_raul_rocha_calendar_event_type'], $raul_rocha_calendar_type_value ); ?>>
							<?php echo esc_html( $raul_rocha_calendar_type_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_event_status"><?php esc_html_e( 'Event status', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<select id="_raul_rocha_calendar_event_status" name="_raul_rocha_calendar_event_status">
					<?php foreach ( $raul_rocha_calendar_event_statuses as $raul_rocha_calendar_status_value => $raul_rocha_calendar_status_label ) : ?>
						<option value="<?php echo esc_attr( $raul_rocha_calendar_status_value ); ?>" <?php selected( $raul_rocha_calendar_meta['_raul_rocha_calendar_event_status'], $raul_rocha_calendar_status_value ); ?>>
							<?php echo esc_html( $raul_rocha_calendar_status_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_venue_id"><?php esc_html_e( 'Venue', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<?php if ( post_type_exists( RaulRochaCalendar_Venues_CPT::POST_TYPE ) ) : ?>
					<?php
					$raul_rocha_calendar_venues = get_posts(
						array(
							'post_type'      => RaulRochaCalendar_Venues_CPT::POST_TYPE,
							'post_status'    => array( 'publish', 'draft' ),
							'posts_per_page' => -1,
							'orderby'        => 'title',
							'order'          => 'ASC',
						)
					);
					?>
					<select id="_raul_rocha_calendar_venue_id" name="_raul_rocha_calendar_venue_id">
						<option value="0"><?php esc_html_e( 'No venue', 'raul-rocha-calendar' ); ?></option>
						<?php foreach ( $raul_rocha_calendar_venues as $raul_rocha_calendar_venue ) : ?>
							<option value="<?php echo esc_attr( $raul_rocha_calendar_venue->ID ); ?>" <?php selected( absint( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_id'] ), $raul_rocha_calendar_venue->ID ); ?>>
								<?php echo esc_html( get_the_title( $raul_rocha_calendar_venue ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php else : ?>
					<select id="_raul_rocha_calendar_venue_id" disabled>
						<option><?php esc_html_e( 'Venues will be available after P2.', 'raul-rocha-calendar' ); ?></option>
					</select>
					<input type="hidden" name="_raul_rocha_calendar_venue_id" value="<?php echo esc_attr( absint( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_id'] ) ); ?>">
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_organizer_id"><?php esc_html_e( 'Organizer', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<?php if ( post_type_exists( RaulRochaCalendar_Organizers_CPT::POST_TYPE ) ) : ?>
					<?php
					$raul_rocha_calendar_organizers = get_posts(
						array(
							'post_type'      => RaulRochaCalendar_Organizers_CPT::POST_TYPE,
							'post_status'    => array( 'publish', 'draft' ),
							'posts_per_page' => -1,
							'orderby'        => 'title',
							'order'          => 'ASC',
						)
					);
					?>
					<select id="_raul_rocha_calendar_organizer_id" name="_raul_rocha_calendar_organizer_id">
						<option value="0"><?php esc_html_e( 'No organizer', 'raul-rocha-calendar' ); ?></option>
						<?php foreach ( $raul_rocha_calendar_organizers as $raul_rocha_calendar_organizer ) : ?>
							<option value="<?php echo esc_attr( $raul_rocha_calendar_organizer->ID ); ?>" <?php selected( absint( $raul_rocha_calendar_meta['_raul_rocha_calendar_organizer_id'] ), $raul_rocha_calendar_organizer->ID ); ?>>
								<?php echo esc_html( get_the_title( $raul_rocha_calendar_organizer ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php else : ?>
					<select id="_raul_rocha_calendar_organizer_id" disabled>
						<option><?php esc_html_e( 'Organizers will be available after P3.', 'raul-rocha-calendar' ); ?></option>
					</select>
					<input type="hidden" name="_raul_rocha_calendar_organizer_id" value="<?php echo esc_attr( absint( $raul_rocha_calendar_meta['_raul_rocha_calendar_organizer_id'] ) ); ?>">
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_online_url"><?php esc_html_e( 'Online URL', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="url" class="regular-text" id="_raul_rocha_calendar_online_url" name="_raul_rocha_calendar_online_url" value="<?php echo esc_url( $raul_rocha_calendar_meta['_raul_rocha_calendar_online_url'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_online_platform"><?php esc_html_e( 'Online platform', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_online_platform" name="_raul_rocha_calendar_online_platform" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_online_platform'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_cta_text"><?php esc_html_e( 'CTA text', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_cta_text" name="_raul_rocha_calendar_cta_text" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_cta_text'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_cta_url"><?php esc_html_e( 'CTA URL', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="url" class="regular-text" id="_raul_rocha_calendar_cta_url" name="_raul_rocha_calendar_cta_url" value="<?php echo esc_url( $raul_rocha_calendar_meta['_raul_rocha_calendar_cta_url'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_cta_target"><?php esc_html_e( 'CTA target', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<select id="_raul_rocha_calendar_cta_target" name="_raul_rocha_calendar_cta_target">
					<?php foreach ( $raul_rocha_calendar_cta_targets as $raul_rocha_calendar_target_value => $raul_rocha_calendar_target_label ) : ?>
						<option value="<?php echo esc_attr( $raul_rocha_calendar_target_value ); ?>" <?php selected( $raul_rocha_calendar_meta['_raul_rocha_calendar_cta_target'], $raul_rocha_calendar_target_value ); ?>>
							<?php echo esc_html( $raul_rocha_calendar_target_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
	</tbody>
</table>
