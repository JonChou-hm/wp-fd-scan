<?php
/**
 * Venue details metabox.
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
				<label for="_raul_rocha_calendar_venue_address"><?php esc_html_e( 'Address', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_venue_address" name="_raul_rocha_calendar_venue_address" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_address'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_venue_city"><?php esc_html_e( 'City', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_venue_city" name="_raul_rocha_calendar_venue_city" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_city'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_venue_state"><?php esc_html_e( 'State', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_venue_state" name="_raul_rocha_calendar_venue_state" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_state'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_venue_country"><?php esc_html_e( 'Country', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_venue_country" name="_raul_rocha_calendar_venue_country" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_country'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_venue_zip"><?php esc_html_e( 'ZIP code', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_venue_zip" name="_raul_rocha_calendar_venue_zip" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_zip'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_venue_phone"><?php esc_html_e( 'Phone', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_venue_phone" name="_raul_rocha_calendar_venue_phone" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_phone'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_venue_website"><?php esc_html_e( 'Website', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="url" class="regular-text" id="_raul_rocha_calendar_venue_website" name="_raul_rocha_calendar_venue_website" value="<?php echo esc_url( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_website'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_venue_map_url"><?php esc_html_e( 'Map URL', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="url" class="regular-text" id="_raul_rocha_calendar_venue_map_url" name="_raul_rocha_calendar_venue_map_url" value="<?php echo esc_url( $raul_rocha_calendar_meta['_raul_rocha_calendar_venue_map_url'] ); ?>">
			</td>
		</tr>
	</tbody>
</table>
