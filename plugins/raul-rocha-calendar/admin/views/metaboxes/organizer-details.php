<?php
/**
 * Organizer details metabox.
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
				<label for="_raul_rocha_calendar_organizer_email"><?php esc_html_e( 'Email', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="email" class="regular-text" id="_raul_rocha_calendar_organizer_email" name="_raul_rocha_calendar_organizer_email" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_organizer_email'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_organizer_phone"><?php esc_html_e( 'Phone', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_organizer_phone" name="_raul_rocha_calendar_organizer_phone" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_organizer_phone'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_organizer_website"><?php esc_html_e( 'Website', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="url" class="regular-text" id="_raul_rocha_calendar_organizer_website" name="_raul_rocha_calendar_organizer_website" value="<?php echo esc_url( $raul_rocha_calendar_meta['_raul_rocha_calendar_organizer_website'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_organizer_whatsapp"><?php esc_html_e( 'WhatsApp', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="text" class="regular-text" id="_raul_rocha_calendar_organizer_whatsapp" name="_raul_rocha_calendar_organizer_whatsapp" value="<?php echo esc_attr( $raul_rocha_calendar_meta['_raul_rocha_calendar_organizer_whatsapp'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_organizer_instagram"><?php esc_html_e( 'Instagram URL', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="url" class="regular-text" id="_raul_rocha_calendar_organizer_instagram" name="_raul_rocha_calendar_organizer_instagram" value="<?php echo esc_url( $raul_rocha_calendar_meta['_raul_rocha_calendar_organizer_instagram'] ); ?>">
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="_raul_rocha_calendar_organizer_facebook"><?php esc_html_e( 'Facebook URL', 'raul-rocha-calendar' ); ?></label>
			</th>
			<td>
				<input type="url" class="regular-text" id="_raul_rocha_calendar_organizer_facebook" name="_raul_rocha_calendar_organizer_facebook" value="<?php echo esc_url( $raul_rocha_calendar_meta['_raul_rocha_calendar_organizer_facebook'] ); ?>">
			</td>
		</tr>
	</tbody>
</table>
