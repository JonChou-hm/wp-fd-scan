<?php
/**
 * Booking settings: rules (notice, horizon, cancellation), e-mails, conditions, look.
 */

namespace KafeStudio\BookingDeposit\Admin;

use KafeStudio\BookingDeposit\Language;
use KafeStudio\BookingDeposit\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public const PAGE = 'ksbd-settings';

	public function register(): void {
		add_action( 'admin_post_ksbd_settings_save', [ $this, 'save' ] );
	}

	public function save(): void {
		check_admin_referer( 'ksbd_settings_save' );
		Admin::guard( 'ksbd_settings_save' );
		// Only the keys of the settings, each one cleaned (Settings::sanitize() then checks the values).
		$in = [];
		foreach ( array_keys( Settings::defaults() ) as $key ) {
			if ( in_array( $key, [ 'allow_reschedule', 'require_phone', 'delete_data' ], true ) ) {
				$in[ $key ] = ! empty( $_POST[ $key ] );
			} elseif ( isset( $_POST[ $key ] ) ) {
				$in[ $key ] = in_array( $key, [ 'address', 'terms' ], true )
					? sanitize_textarea_field( wp_unslash( (string) $_POST[ $key ] ) )
					: sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) );
			}
		}
		Settings::update( $in );
		// The confirmation is already shown in the language just chosen.
		Language::load( Language::locale() );
		Admin::back( self::PAGE, 'success', __( 'Settings saved.', 'kafestudio-appointment-booking' ) );
	}

	public function render(): void {
		$s = Settings::all();
		Admin::header( __( 'Booking settings', 'kafestudio-appointment-booking' ) );
		echo '<form method="post" action="' . esc_url( Admin::postUrl() ) . '">';
		wp_nonce_field( 'ksbd_settings_save' );
		echo '<input type="hidden" name="action" value="ksbd_settings_save">';

		echo '<section class="ksbd-card"><h2>' . esc_html__( 'Your business', 'kafestudio-appointment-booking' ) . '</h2><table class="form-table" role="presentation">';
		$this->text( 'business_name', __( 'Name shown to clients', 'kafestudio-appointment-booking' ), $s, __( 'In the e-mails and in the calendar of your clients.', 'kafestudio-appointment-booking' ) );
		$this->text( 'notify_email', __( 'E-mail for new bookings', 'kafestudio-appointment-booking' ), $s, __( 'You receive a message at this address for each booking, cancellation or change.', 'kafestudio-appointment-booking' ), 'email' );
		echo '<tr><th><label for="ksbd-address">' . esc_html__( 'Address of the appointments', 'kafestudio-appointment-booking' ) . '</label></th><td><textarea id="ksbd-address" name="address" rows="2" class="regular-text">' . esc_textarea( (string) $s['address'] ) . '</textarea><p class="description">' . esc_html__( 'Shown in the confirmation and added to the calendar event. Optional.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '<tr><th><label for="ksbd-page">' . esc_html__( 'Booking page', 'kafestudio-appointment-booking' ) . '</label></th><td>';
		wp_dropdown_pages(
			[
				'name'              => 'booking_page_id',
				'id'                => 'ksbd-page',
				'selected'          => (int) $s['booking_page_id'],
				'show_option_none'  => esc_html__( '— Choose —', 'kafestudio-appointment-booking' ),
				'option_none_value' => '0',
			]
		);
		if ( (int) $s['booking_page_id'] && get_permalink( (int) $s['booking_page_id'] ) ) {
			echo ' <a href="' . esc_url( (string) get_permalink( (int) $s['booking_page_id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'kafestudio-appointment-booking' ) . '</a>';
		}
		echo '<p class="description">' . esc_html__( 'The page with the booking form. The links “cancel or move” of the e-mails lead there.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '</table></section>';

		echo '<section class="ksbd-card"><h2>' . esc_html__( 'Booking rules', 'kafestudio-appointment-booking' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th><label for="ksbd-step">' . esc_html__( 'Times offered every', 'kafestudio-appointment-booking' ) . '</label></th><td><select id="ksbd-step" name="step">';
		foreach ( Settings::STEPS as $step ) {
			/* translators: %d: minutes */
			printf( '<option value="%d"%s>%s</option>', (int) $step, selected( (int) $s['step'], $step, false ), esc_html( sprintf( __( '%d minutes', 'kafestudio-appointment-booking' ), $step ) ) );
		}
		echo '</select><p class="description">' . esc_html__( 'With 30 minutes, clients see 9:00, 9:30, 10:00…', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		$this->number( 'min_notice_hours', __( 'Book at least', 'kafestudio-appointment-booking' ), $s, __( 'hours in advance', 'kafestudio-appointment-booking' ), __( 'Avoids last-minute surprises. 0 = until the last moment.', 'kafestudio-appointment-booking' ) );
		$this->number( 'horizon_days', __( 'Book at most', 'kafestudio-appointment-booking' ), $s, __( 'days in advance', 'kafestudio-appointment-booking' ) );
		$this->number( 'cancel_hours', __( 'Free cancellation up to', 'kafestudio-appointment-booking' ), $s, __( 'hours before', 'kafestudio-appointment-booking' ), __( 'Until then, clients cancel or move their appointment themselves with the link of their e-mail. After that, they must contact you.', 'kafestudio-appointment-booking' ) );
		echo '<tr><th>' . esc_html__( 'Moving', 'kafestudio-appointment-booking' ) . '</th><td><label><input type="checkbox" name="allow_reschedule" value="1"' . checked( (bool) $s['allow_reschedule'], true, false ) . '> ' . esc_html__( 'Clients can move their appointment online (within the same time limit)', 'kafestudio-appointment-booking' ) . '</label></td></tr>';
		echo '<tr><th>' . esc_html__( 'Phone', 'kafestudio-appointment-booking' ) . '</th><td><label><input type="checkbox" name="require_phone" value="1"' . checked( (bool) $s['require_phone'], true, false ) . '> ' . esc_html__( 'Ask for a phone number (required)', 'kafestudio-appointment-booking' ) . '</label></td></tr>';
		echo '</table></section>';

		echo '<section class="ksbd-card"><h2>' . esc_html__( 'Reminder and conditions', 'kafestudio-appointment-booking' ) . '</h2><table class="form-table" role="presentation">';
		$this->number( 'reminder_hours', __( 'Reminder e-mail', 'kafestudio-appointment-booking' ), $s, __( 'hours before', 'kafestudio-appointment-booking' ), __( '24 = the day before at the same time. 0 = no reminder.', 'kafestudio-appointment-booking' ) );
		echo '<tr><th><label for="ksbd-terms">' . esc_html__( 'Your booking conditions', 'kafestudio-appointment-booking' ) . '</label></th><td><textarea id="ksbd-terms" name="terms" rows="5" class="large-text" placeholder="' . esc_attr__( 'e.g. Please arrive 5 minutes early. Any appointment missed without notice is due.', 'kafestudio-appointment-booking' ) . '">' . esc_textarea( (string) $s['terms'] ) . '</textarea><p class="description">' . esc_html__( 'Shown before booking; the client must tick “I accept”. The cancellation time limit is added automatically. Each booking keeps the conditions in force when it was made.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '</table></section>';

		echo '<section class="ksbd-card"><h2>' . esc_html__( 'Look and data', 'kafestudio-appointment-booking' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th><label for="ksbd-accent">' . esc_html__( 'Main colour', 'kafestudio-appointment-booking' ) . '</label></th><td><input id="ksbd-accent" name="accent" type="color" value="' . esc_attr( (string) $s['accent'] ) . '"><p class="description">' . esc_html__( 'Buttons and selected days on the booking page and in the e-mails.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '<tr><th><label for="ksbd-language">' . esc_html__( 'Plugin language', 'kafestudio-appointment-booking' ) . '</label></th><td><select id="ksbd-language" name="language">';
		// The site language, English, and the languages whose translation is installed.
		$languages = [ 'site' => __( 'Site language (default)', 'kafestudio-appointment-booking' ) ] + Language::available();
		if ( ! isset( $languages[ (string) $s['language'] ] ) ) {
			$s['language'] = 'site'; // Chosen earlier, translation removed since: the site language applies.
		}
		foreach ( $languages as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( (string) $s['language'], $value, false ), esc_html( $label ) );
		}
		echo '</select><p class="description">' . esc_html__( 'Language of the booking page, of these screens, and of the e-mails and calendar files sent. By default, the language of your site (Settings › General).', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Deleting the plugin', 'kafestudio-appointment-booking' ) . '</th><td><label><input type="checkbox" name="delete_data" value="1"' . checked( (bool) $s['delete_data'], true, false ) . '> ' . esc_html__( 'Also delete all appointments, services and settings', 'kafestudio-appointment-booking' ) . '</label><p class="description">' . esc_html__( 'Unticked, everything is kept if you delete the plugin, in case you reinstall it.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '</table></section>';

		do_action( 'ksbd_settings_sections', $s );
		echo '<p><button class="button button-primary button-large">' . esc_html__( 'Save the settings', 'kafestudio-appointment-booking' ) . '</button></p></form>';
		Admin::footer();
	}

	private function text( string $key, string $label, array $s, string $help = '', string $type = 'text', string $class = 'regular-text' ): void {
		echo '<tr><th><label for="ksbd-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="ksbd-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" type="' . esc_attr( $type ) . '" class="' . esc_attr( $class ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '">';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	private function number( string $key, string $label, array $s, string $unit, string $help = '' ): void {
		echo '<tr><th><label for="ksbd-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="ksbd-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" type="number" min="0" class="small-text" value="' . esc_attr( (string) $s[ $key ] ) . '"> ' . esc_html( $unit );
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}
}
