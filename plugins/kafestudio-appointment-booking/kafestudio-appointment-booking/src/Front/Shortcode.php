<?php
/**
 * Booking page: shortcode [ksbd_booking] and block « Appointment booking ».
 * The same place shows « manage my appointment » when the link of the e-mail is opened
 * (?ksbd=<token>).
 */

namespace KafeStudio\BookingDeposit\Front;

use KafeStudio\BookingDeposit\Booking\Availability;
use KafeStudio\BookingDeposit\Data\Services;
use KafeStudio\BookingDeposit\Data\Staff;
use KafeStudio\BookingDeposit\Data\Time;
use KafeStudio\BookingDeposit\Domain\Ids;
use KafeStudio\BookingDeposit\Settings;

defined( 'ABSPATH' ) || exit;

final class Shortcode {

	public function register(): void {
		add_shortcode( 'ksbd_booking', [ $this, 'render' ] );
		add_action( 'init', [ $this, 'block' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'registerAssets' ] );
	}

	public function registerAssets(): void {
		wp_register_style( 'ksbd-booking', KSBD_URL . 'assets/booking.css', [], self::ver( 'booking.css' ) );
		wp_register_script( 'ksbd-booking', KSBD_URL . 'assets/booking.js', [], self::ver( 'booking.js' ), true );
	}

	/** Version of an asset: changes with the file, so that browsers never keep an old copy. */
	public static function ver( string $file ): string {
		return KSBD_VERSION . '.' . (int) @filemtime( KSBD_DIR . 'assets/' . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	public function block(): void {
		wp_register_script( 'ksbd-block', KSBD_URL . 'assets/block.js', [ 'wp-blocks', 'wp-element' ], self::ver( 'block.js' ), true );
		wp_add_inline_script(
			'ksbd-block',
			'window.ksbdBlock = ' . wp_json_encode(
				[
					'title'       => __( 'Appointment booking', 'kafestudio-appointment-booking' ),
					'description' => __( 'Lets your clients book an appointment online.', 'kafestudio-appointment-booking' ),
					'placeholder' => __( 'The booking form will appear here on your site.', 'kafestudio-appointment-booking' ),
				]
			) . ';',
			'before'
		);
		register_block_type(
			'kafestudio/booking',
			[
				'api_version'     => 2,
				'editor_script'   => 'ksbd-block',
				'render_callback' => fn() => $this->render(),
				'supports'        => [ 'html' => false, 'align' => [ 'wide' ] ],
			]
		);
	}

	public function render( $atts = [] ): string {
		if ( ! wp_style_is( 'ksbd-booking', 'registered' ) ) {
			$this->registerAssets();
		}
		wp_enqueue_style( 'ksbd-booking' );
		wp_enqueue_script( 'ksbd-booking' );
		$accent = sanitize_hex_color( (string) Settings::get( 'accent' ) ) ?: '#2f6f62';
		wp_add_inline_style( 'ksbd-booking', '.ksbd{--ksbd-accent:' . $accent . '}' );
		$atts   = shortcode_atts( [ 'service' => 0 ], (array) $atts, 'ksbd_booking' );
		$config = self::config( (int) $atts['service'] );
		return '<div class="ksbd" data-config="' . esc_attr( (string) wp_json_encode( $config ) ) . '">'
			. '<noscript>' . esc_html__( 'Please enable JavaScript to book an appointment online, or contact us directly.', 'kafestudio-appointment-booking' ) . '</noscript>'
			. '<p class="ksbd-loading">' . esc_html__( 'Loading…', 'kafestudio-appointment-booking' ) . '</p></div>';
	}

	/**
	 * Configuration of the booking page. Extensions complete each service (ksbd_front_service:
	 * row, service — « note » under the service, « button » label, « needTerms ») and the whole
	 * (ksbd_front_config: config — strings, « manageQuery » added when reading a booking).
	 */
	public static function config( int $onlyService = 0 ): array {
		// Read-only display parameters of the page (no data is changed here).
		$token  = isset( $_GET['ksbd'] ) ? sanitize_text_field( wp_unslash( $_GET['ksbd'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$preDay = isset( $_GET['ksbd_day'] ) ? sanitize_text_field( wp_unslash( $_GET['ksbd_day'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$staff  = [];
		foreach ( Staff::active() as $s ) {
			$staff[] = [ 'id' => (int) $s->id, 'name' => (string) $s->name ];
		}
		$terms    = trim( (string) Settings::get( 'terms' ) );
		$services = [];
		foreach ( Services::all( true ) as $s ) {
			if ( $onlyService && (int) $s->id !== $onlyService ) {
				continue;
			}
			$row        = [
				'id'          => (int) $s->id,
				'name'        => (string) $s->name,
				'description' => (string) $s->description,
				'duration'    => Time::duration( (int) $s->duration ),
				'price'       => (int) $s->price > 0 ? Time::money( (int) $s->price ) : '',
				'note'        => '',
				'button'      => __( 'Confirm my appointment', 'kafestudio-appointment-booking' ),
				'needTerms'   => '' !== $terms,
				'staff'       => Services::staffIds( $s ),
			];
			$services[] = (array) apply_filters( 'ksbd_front_service', $row, $s );
		}
		$config = [
			'api'          => esc_url_raw( rest_url( Rest::NS . '/' ) ),
			'nonce'        => wp_create_nonce( 'ksbd_book' ),
			'token'        => Ids::isToken( $token ) ? $token : '',
			'manageQuery'  => '',
			'services'     => $services,
			'staff'        => $staff,
			'multiStaff'   => count( $staff ) > 1,
			'requirePhone' => (bool) Settings::get( 'require_phone' ),
			'terms'        => $terms,
			'policy'       => self::policyText(),
			'today'        => Time::today(),
			'lastDay'      => Availability::lastDay(),
			'locale'       => \KafeStudio\BookingDeposit\Language::tag(),
			'bookUrl'      => Settings::bookingUrl(),
			'preService'   => absint( $_GET['ksbd_service'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'preDay'       => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $preDay ) ? $preDay : '',
			'i18n'         => self::strings(),
		];
		return (array) apply_filters( 'ksbd_front_config', $config );
	}

	/** Cancellation conditions shown before booking. */
	public static function policyText(): string {
		$p = Settings::policy();
		if ( $p->cancelHours <= 0 ) {
			return __( 'You can cancel or move your appointment online until it starts, with the link in your confirmation e-mail.', 'kafestudio-appointment-booking' );
		}
		return sprintf(
			/* translators: %d: number of hours */
			_n( 'You can cancel or move your appointment online up to %d hour before it, with the link in your confirmation e-mail.', 'You can cancel or move your appointment online up to %d hours before it, with the link in your confirmation e-mail.', $p->cancelHours, 'kafestudio-appointment-booking' ),
			$p->cancelHours
		);
	}

	private static function strings(): array {
		return [
			'stepService'    => __( 'Service', 'kafestudio-appointment-booking' ),
			'stepDate'       => __( 'Date and time', 'kafestudio-appointment-booking' ),
			'stepDetails'    => __( 'Your details', 'kafestudio-appointment-booking' ),
			'chooseService'  => __( 'Which service would you like?', 'kafestudio-appointment-booking' ),
			'chooseStaff'    => __( 'With whom?', 'kafestudio-appointment-booking' ),
			'anyStaff'       => __( 'No preference', 'kafestudio-appointment-booking' ),
			'chooseDay'      => __( 'Choose a day', 'kafestudio-appointment-booking' ),
			'chooseTime'     => __( 'Choose a time', 'kafestudio-appointment-booking' ),
			'prevMonth'      => __( 'Previous month', 'kafestudio-appointment-booking' ),
			'nextMonth'      => __( 'Next month', 'kafestudio-appointment-booking' ),
			'noSlotMonth'    => __( 'No free time this month.', 'kafestudio-appointment-booking' ),
			'tryNextMonth'   => __( 'See next month', 'kafestudio-appointment-booking' ),
			'noSlotDay'      => __( 'No free time left on this day.', 'kafestudio-appointment-booking' ),
			'noService'      => __( 'Online booking is not open yet. Please contact us.', 'kafestudio-appointment-booking' ),
			'back'           => __( 'Back', 'kafestudio-appointment-booking' ),
			'change'         => __( 'Change', 'kafestudio-appointment-booking' ),
			'name'           => __( 'First and last name', 'kafestudio-appointment-booking' ),
			'email'          => __( 'E-mail', 'kafestudio-appointment-booking' ),
			'emailHelp'      => __( 'Your confirmation and the link to cancel or move will be sent there.', 'kafestudio-appointment-booking' ),
			'phone'          => __( 'Phone', 'kafestudio-appointment-booking' ),
			'optional'       => __( '(optional)', 'kafestudio-appointment-booking' ),
			'note'           => __( 'Anything we should know?', 'kafestudio-appointment-booking' ),
			'conditions'     => __( 'Booking conditions', 'kafestudio-appointment-booking' ),
			'accept'         => __( 'I have read and accept the booking conditions.', 'kafestudio-appointment-booking' ),
			'sending'        => __( 'Please wait…', 'kafestudio-appointment-booking' ),
			'networkError'   => __( 'The connection failed. Check your internet connection and try again.', 'kafestudio-appointment-booking' ),
			'doneTitle'      => __( 'Your appointment is booked', 'kafestudio-appointment-booking' ),
			/* translators: %s: e-mail address of the client */
			'doneText'       => __( 'A confirmation has been sent to %s. It contains the link to cancel or move your appointment.', 'kafestudio-appointment-booking' ),
			'addCalendar'    => __( 'Add to my calendar', 'kafestudio-appointment-booking' ),
			'bookAnother'    => __( 'Book another appointment', 'kafestudio-appointment-booking' ),
			'manageTitle'    => __( 'Your appointment', 'kafestudio-appointment-booking' ),
			'reference'      => __( 'Reference', 'kafestudio-appointment-booking' ),
			'status'         => __( 'Status', 'kafestudio-appointment-booking' ),
			'when'           => __( 'Date', 'kafestudio-appointment-booking' ),
			'duration'       => __( 'Duration', 'kafestudio-appointment-booking' ),
			'with'           => __( 'With', 'kafestudio-appointment-booking' ),
			'price'          => __( 'Price', 'kafestudio-appointment-booking' ),
			'address'        => __( 'Address', 'kafestudio-appointment-booking' ),
			'cancel'         => __( 'Cancel my appointment', 'kafestudio-appointment-booking' ),
			'cancelConfirm'  => __( 'Yes, cancel it', 'kafestudio-appointment-booking' ),
			'cancelQuestion' => __( 'Do you really want to cancel this appointment?', 'kafestudio-appointment-booking' ),
			'keep'           => __( 'No, keep it', 'kafestudio-appointment-booking' ),
			'move'           => __( 'Move my appointment', 'kafestudio-appointment-booking' ),
			'moveTitle'      => __( 'Choose a new time', 'kafestudio-appointment-booking' ),
			/* translators: %s: new date and time of the appointment */
			'moveConfirm'    => __( 'Move to %s', 'kafestudio-appointment-booking' ),
			'moved'          => __( 'Your appointment has been moved. A new confirmation has been sent to you.', 'kafestudio-appointment-booking' ),
			'cancelled'      => __( 'Your appointment is cancelled.', 'kafestudio-appointment-booking' ),
			'noChange'       => __( 'To change this appointment now, please contact us directly.', 'kafestudio-appointment-booking' ),
			'summary'        => __( 'Your appointment', 'kafestudio-appointment-booking' ),
		];
	}
}
