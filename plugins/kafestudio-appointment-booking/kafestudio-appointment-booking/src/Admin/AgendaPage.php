<?php
/**
 * Agenda: the appointments of a week, day by day, with what to do on each one
 * (done, missed, move, cancel), and a form to add one by hand.
 */

namespace KafeStudio\BookingDeposit\Admin;

use KafeStudio\BookingDeposit\Booking\BookingService;
use KafeStudio\BookingDeposit\Data\Bookings;
use KafeStudio\BookingDeposit\Data\Services;
use KafeStudio\BookingDeposit\Data\Staff;
use KafeStudio\BookingDeposit\Data\Time;
use KafeStudio\BookingDeposit\Domain\WeeklyHours;
use KafeStudio\BookingDeposit\Settings;

defined( 'ABSPATH' ) || exit;

final class AgendaPage {

	public function register(): void {
		add_action( 'admin_post_ksbd_booking_action', [ $this, 'action' ] );
		add_action( 'admin_post_ksbd_booking_add', [ $this, 'add' ] );
	}

	// ------------------------------------------------------------------ actions

	public function action(): void {
		check_admin_referer( 'ksbd_booking_action' );
		Admin::guard( 'ksbd_booking_action' );
		$b    = Bookings::find( absint( $_POST['booking'] ?? 0 ) );
		$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$day  = $b ? Time::day( Time::fromDb( $b->start_utc ) ) : '';
		$args = [ 'day' => $day ];
		if ( ! $b ) {
			Admin::back( Admin::SLUG, 'error', __( 'Appointment not found.', 'kafestudio-appointment-booking' ) );
		}
		switch ( $do ) {
			case 'completed':
			case 'no_show':
			case 'confirmed':
				BookingService::mark( $b, $do );
				Admin::back( Admin::SLUG, 'success', __( 'Appointment updated.', 'kafestudio-appointment-booking' ), $args );
				break;
			case 'cancel':
				// Extensions read their own fields of the cancellation form (nonce checked above).
				$context = (array) apply_filters( 'ksbd_admin_cancel_context', [], $b );
				BookingService::cancel( $b, 'business', ! empty( $_POST['notify'] ), $context );
				Admin::back( Admin::SLUG, 'success', __( 'Appointment cancelled. The time is free again.', 'kafestudio-appointment-booking' ), $args );
				break;
			case 'move':
				$start = $this->parseStart( sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['time'] ?? '' ) ) );
				if ( ! $start ) {
					Admin::back( Admin::SLUG, 'error', __( 'Enter a valid date and time.', 'kafestudio-appointment-booking' ), $args );
				}
				$res = BookingService::reschedule( $b, $start, 'business', ! empty( $_POST['force'] ), absint( $_POST['staff'] ?? 0 ) );
				if ( is_wp_error( $res ) ) {
					Admin::back( Admin::SLUG, 'error', __( 'This time is not free. Tick “even if the time is taken” to force it.', 'kafestudio-appointment-booking' ), $args );
				}
				Admin::back( Admin::SLUG, 'success', __( 'Appointment moved. The client has been told by e-mail.', 'kafestudio-appointment-booking' ), [ 'day' => Time::day( $start ) ] );
				break;
			case 'note':
				Bookings::update( (int) $b->id, [ 'internal_note' => sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ) ] );
				Admin::back( Admin::SLUG, 'success', __( 'Note saved.', 'kafestudio-appointment-booking' ), $args );
				break;
		}
		Admin::back( Admin::SLUG, 'error', __( 'Unknown action.', 'kafestudio-appointment-booking' ), $args );
	}

	public function add(): void {
		check_admin_referer( 'ksbd_booking_add' );
		Admin::guard( 'ksbd_booking_add' );
		$start = $this->parseStart( sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['time'] ?? '' ) ) );
		if ( ! $start ) {
			Admin::back( Admin::SLUG, 'error', __( 'Enter a valid date and time.', 'kafestudio-appointment-booking' ) );
		}
		$res = BookingService::create(
			[
				'service' => absint( $_POST['service'] ?? 0 ),
				'staff'   => absint( $_POST['staff'] ?? 0 ),
				'start'   => $start,
				'name'    => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
				'email'   => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
				'phone'   => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
				'note'    => sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ),
				'notify'  => ! empty( $_POST['notify'] ),
			],
			'admin',
			! empty( $_POST['force'] )
		);
		if ( is_wp_error( $res ) ) {
			$msg = 'ksbd_slot' === $res->get_error_code()
				? __( 'This time is not free. Tick “even if the time is taken” to force it.', 'kafestudio-appointment-booking' )
				: $res->get_error_message();
			Admin::back( Admin::SLUG, 'error', $msg, [ 'day' => Time::day( $start ) ] );
		}
		Admin::back( Admin::SLUG, 'success', __( 'Appointment added.', 'kafestudio-appointment-booking' ), [ 'day' => Time::day( $start ) ] );
	}

	private function parseStart( string $date, string $time ): int {
		$min = WeeklyHours::toMinutes( $time );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || null === $min ) {
			return 0;
		}
		return \KafeStudio\BookingDeposit\Domain\SlotFinder::at( $date, $min, Time::tz() );
	}

	// ------------------------------------------------------------------ page

	public function render(): void {
		$tz      = Time::tz();
		$day     = sanitize_text_field( wp_unslash( $_GET['day'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter only.
		$day     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ? $day : Time::today();
		$staffId = absint( $_GET['staff'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$monday  = ( new \DateTimeImmutable( $day . ' 00:00:00', $tz ) )->modify( 'monday this week' );
		$from    = $monday->getTimestamp();
		$to      = $monday->modify( '+7 days' )->getTimestamp();
		$list    = Bookings::between( $from, $to, $staffId );
		$byDay   = [];
		foreach ( $list as $b ) {
			$byDay[ Time::day( Time::fromDb( $b->start_utc ) ) ][] = $b;
		}

		Admin::header( __( 'Agenda', 'kafestudio-appointment-booking' ), ' <a href="#ksbd-add" class="page-title-action">' . esc_html__( 'Add an appointment', 'kafestudio-appointment-booking' ) . '</a>' );
		$this->checklist();

		$prev  = $monday->modify( '-7 days' )->format( 'Y-m-d' );
		$next  = $monday->modify( '+7 days' )->format( 'Y-m-d' );
		$range = sprintf(
			/* translators: 1: first day, 2: last day */
			__( 'Week of %1$s to %2$s', 'kafestudio-appointment-booking' ),
			Time::dayLabel( $monday->format( 'Y-m-d' ) ),
			Time::dayLabel( $monday->modify( '+6 days' )->format( 'Y-m-d' ) )
		);
		echo '<div class="ksbd-weeknav">';
		echo '<a class="button" href="' . esc_url( Admin::url( Admin::SLUG, [ 'day' => $prev, 'staff' => $staffId ] ) ) . '">‹ ' . esc_html__( 'Previous week', 'kafestudio-appointment-booking' ) . '</a>';
		echo '<strong>' . esc_html( $range ) . '</strong>';
		echo '<a class="button" href="' . esc_url( Admin::url( Admin::SLUG, [ 'day' => $next, 'staff' => $staffId ] ) ) . '">' . esc_html__( 'Next week', 'kafestudio-appointment-booking' ) . ' ›</a>';
		echo '<a class="button-link" href="' . esc_url( Admin::url( Admin::SLUG, [ 'staff' => $staffId ] ) ) . '">' . esc_html__( 'Today', 'kafestudio-appointment-booking' ) . '</a>';
		if ( Staff::multiple() && count( Staff::active() ) > 1 ) {
			echo '<form method="get" class="ksbd-staff-filter"><input type="hidden" name="page" value="ksbd"><input type="hidden" name="day" value="' . esc_attr( $day ) . '">';
			echo '<label class="screen-reader-text" for="ksbd-staff-filter">' . esc_html__( 'Practitioner', 'kafestudio-appointment-booking' ) . '</label>';
			echo '<select id="ksbd-staff-filter" name="staff" data-ksbd-autosubmit><option value="0">' . esc_html__( 'Everyone', 'kafestudio-appointment-booking' ) . '</option>';
			foreach ( Staff::active() as $s ) {
				printf( '<option value="%d"%s>%s</option>', (int) $s->id, selected( $staffId, (int) $s->id, false ), esc_html( $s->name ) );
			}
			echo '</select></form>';
		}
		echo '</div>';

		for ( $i = 0; $i < 7; $i++ ) {
			$d     = $monday->modify( "+$i days" )->format( 'Y-m-d' );
			$items = $byDay[ $d ] ?? [];
			$class = 'ksbd-day' . ( Time::today() === $d ? ' is-today' : '' ) . ( $items ? '' : ' is-empty' );
			echo '<section class="' . esc_attr( $class ) . '"><h2 class="ksbd-day__title">' . esc_html( Time::dayLabel( $d ) ) . '</h2>';
			if ( ! $items ) {
				echo '<p class="ksbd-day__none">' . esc_html__( 'No appointment.', 'kafestudio-appointment-booking' ) . '</p>';
			}
			foreach ( $items as $b ) {
				$this->row( $b );
			}
			echo '</section>';
		}

		$this->addForm( $day );
		Admin::footer();
	}

	/** First steps, until the first appointment is booked. */
	private function checklist(): void {
		if ( Bookings::upcomingCount() || get_option( 'ksbd_first_booking' ) ) {
			return;
		}
		$page = (int) Settings::get( 'booking_page_id' );
		echo '<div class="ksbd-start"><h2>' . esc_html__( 'Get started in three steps', 'kafestudio-appointment-booking' ) . '</h2><ol>';
		echo '<li><a href="' . esc_url( Admin::url( 'ksbd-services' ) ) . '">' . esc_html__( 'Enter your services', 'kafestudio-appointment-booking' ) . '</a> — ' . esc_html__( 'name, duration, price, and the time you need between two clients.', 'kafestudio-appointment-booking' ) . '</li>';
		echo '<li><a href="' . esc_url( Admin::url( 'ksbd-hours' ) ) . '">' . esc_html__( 'Set your opening hours', 'kafestudio-appointment-booking' ) . '</a> — ' . esc_html__( 'with your lunch break and your holidays.', 'kafestudio-appointment-booking' ) . '</li>';
		if ( $page && get_permalink( $page ) ) {
			echo '<li><a href="' . esc_url( (string) get_permalink( $page ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Try your booking page', 'kafestudio-appointment-booking' ) . '</a> — ' . esc_html__( 'and add its link to your menu, your social networks and your e-mail signature.', 'kafestudio-appointment-booking' ) . '</li>';
		} else {
			echo '<li>' . esc_html__( 'Add the “Appointment booking” block (or the [ksbd_booking] shortcode) to a page of your site.', 'kafestudio-appointment-booking' ) . '</li>';
		}
		echo '</ol></div>';
	}

	private function row( object $b ): void {
		$start  = Time::fromDb( $b->start_utc );
		$end    = Time::fromDb( $b->end_utc );
		$labels = \KafeStudio\BookingDeposit\Front\Rest::statusLabels( $b );
		echo '<article class="ksbd-booking ksbd-booking--' . esc_attr( $b->status ) . '">';
		echo '<div class="ksbd-booking__time">' . esc_html( Time::hour( $start ) ) . '<span>' . esc_html( Time::hour( $end ) ) . '</span></div>';
		echo '<div class="ksbd-booking__main">';
		echo '<p class="ksbd-booking__who"><strong>' . esc_html( $b->customer_name ) . '</strong> · ' . esc_html( $b->service_name );
		if ( Staff::multiple() ) {
			echo ' · <span class="ksbd-muted">' . esc_html( Staff::name( (int) $b->staff_id ) ) . '</span>';
		}
		echo '</p><p class="ksbd-booking__contact">';
		if ( $b->phone ) {
			echo '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $b->phone ) ) . '">' . esc_html( $b->phone ) . '</a> ';
		}
		if ( $b->email ) {
			echo '<a href="mailto:' . esc_attr( $b->email ) . '">' . esc_html( $b->email ) . '</a>';
		}
		echo '</p>';
		echo '<p class="ksbd-booking__tags"><span class="ksbd-tag ksbd-tag--' . esc_attr( $b->status ) . '">' . esc_html( $labels[ $b->status ] ?? $b->status ) . '</span>';
		do_action( 'ksbd_agenda_booking_tags', $b ); // Extensions add their tags (escaped by them).
		if ( (int) $b->price > 0 ) {
			echo ' <span class="ksbd-muted">' . esc_html( Time::money( (int) $b->price ) ) . '</span>';
		}
		echo ' <span class="ksbd-muted">' . esc_html( $b->reference ) . '</span></p>';
		if ( $b->customer_note ) {
			echo '<p class="ksbd-booking__note">« ' . esc_html( $b->customer_note ) . ' »</p>';
		}
		$this->actions( $b );
		echo '</div></article>';
	}

	/** Form fields allowed in the small forms of the agenda (also those added by extensions). */
	public static function formTags(): array {
		$common = [ 'name' => [], 'value' => [], 'class' => [], 'id' => [], 'required' => [], 'disabled' => [] ];
		return [
			'label'    => [ 'class' => [] ],
			'input'    => $common + [ 'type' => [], 'checked' => [], 'step' => [], 'min' => [], 'max' => [] ],
			'select'   => $common,
			'option'   => [ 'value' => [], 'selected' => [] ],
			'textarea' => $common + [ 'rows' => [] ],
			'span'     => [ 'class' => [] ],
			'br'       => [],
		];
	}

	private function actions( object $b ): void {
		$form = static function ( object $b, string $do, string $label, string $class = 'button', string $extra = '' ): void {
			echo '<form method="post" action="' . esc_url( Admin::postUrl() ) . '" class="ksbd-inline">';
			wp_nonce_field( 'ksbd_booking_action' );
			echo '<input type="hidden" name="action" value="ksbd_booking_action"><input type="hidden" name="booking" value="' . (int) $b->id . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
			echo wp_kses( $extra, self::formTags() );
			echo '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
		};
		$past = Time::fromDb( $b->start_utc ) <= time();
		echo '<div class="ksbd-booking__actions">';
		if ( 'confirmed' === $b->status && $past ) {
			$form( $b, 'completed', __( 'Done', 'kafestudio-appointment-booking' ) );
			$form( $b, 'no_show', __( 'Missed', 'kafestudio-appointment-booking' ) );
		} elseif ( in_array( $b->status, [ 'completed', 'no_show' ], true ) ) {
			$form( $b, 'confirmed', __( 'Undo', 'kafestudio-appointment-booking' ), 'button-link' );
		}
		if ( in_array( $b->status, BookingService::activeStatuses(), true ) ) {
			echo '<details class="ksbd-more"><summary class="button">' . esc_html__( 'Move', 'kafestudio-appointment-booking' ) . '</summary><div class="ksbd-more__box">';
			$staffSelect = '';
			if ( Staff::multiple() ) {
				$staffSelect = '<label>' . esc_html__( 'Practitioner', 'kafestudio-appointment-booking' ) . ' <select name="staff">';
				foreach ( Staff::active() as $s ) {
					$staffSelect .= '<option value="' . (int) $s->id . '"' . selected( (int) $b->staff_id, (int) $s->id, false ) . '>' . esc_html( $s->name ) . '</option>';
				}
				$staffSelect .= '</select></label> ';
			}
			$form(
				$b,
				'move',
				__( 'Move and tell the client', 'kafestudio-appointment-booking' ),
				'button button-primary',
				'<label>' . esc_html__( 'Date', 'kafestudio-appointment-booking' ) . ' <input type="date" name="date" required value="' . esc_attr( Time::day( Time::fromDb( $b->start_utc ) ) ) . '"></label> '
				. '<label>' . esc_html__( 'Time', 'kafestudio-appointment-booking' ) . ' <input type="time" name="time" required step="300" value="' . esc_attr( wp_date( 'H:i', Time::fromDb( $b->start_utc ), Time::tz() ) ) . '"></label> '
				. $staffSelect
				. '<label><input type="checkbox" name="force" value="1"> ' . esc_html__( 'even if the time is taken', 'kafestudio-appointment-booking' ) . '</label> '
			);
			echo '</div></details>';

			// Extensions add their own fields to the cancellation form (escaped by them).
			ob_start();
			do_action( 'ksbd_agenda_cancel_fields', $b );
			$extraFields = (string) ob_get_clean();
			echo '<details class="ksbd-more"><summary class="button ksbd-danger">' . esc_html__( 'Cancel', 'kafestudio-appointment-booking' ) . '</summary><div class="ksbd-more__box">';
			$form(
				$b,
				'cancel',
				__( 'Cancel this appointment', 'kafestudio-appointment-booking' ),
				'button ksbd-danger',
				$extraFields . '<label><input type="checkbox" name="notify" value="1"' . ( $b->email ? ' checked' : ' disabled' ) . '> ' . esc_html__( 'tell the client by e-mail', 'kafestudio-appointment-booking' ) . '</label> '
			);
			echo '</div></details>';
		}
		echo '<details class="ksbd-more"><summary class="button-link">' . esc_html( $b->internal_note ? __( 'Private note ✎', 'kafestudio-appointment-booking' ) : __( 'Add a private note', 'kafestudio-appointment-booking' ) ) . '</summary><div class="ksbd-more__box">';
		$form( $b, 'note', __( 'Save the note', 'kafestudio-appointment-booking' ), 'button', '<textarea name="note" rows="2" class="large-text">' . esc_textarea( (string) $b->internal_note ) . '</textarea>' );
		echo '</div></details>';
		do_action( 'ksbd_admin_booking_actions', $b );
		echo '</div>';
	}

	private function addForm( string $day ): void {
		$services = Services::all();
		echo '<section class="ksbd-card" id="ksbd-add"><h2>' . esc_html__( 'Add an appointment', 'kafestudio-appointment-booking' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'For a booking made by phone or in person. Nothing is paid online.', 'kafestudio-appointment-booking' ) . '</p>';
		if ( ! $services ) {
			echo '<p><a href="' . esc_url( Admin::url( 'ksbd-services' ) ) . '">' . esc_html__( 'First create a service.', 'kafestudio-appointment-booking' ) . '</a></p></section>';
			return;
		}
		echo '<form method="post" action="' . esc_url( Admin::postUrl() ) . '" class="ksbd-grid">';
		wp_nonce_field( 'ksbd_booking_add' );
		echo '<input type="hidden" name="action" value="ksbd_booking_add">';
		echo '<p><label>' . esc_html__( 'Service', 'kafestudio-appointment-booking' ) . '<select name="service" required>';
		foreach ( $services as $s ) {
			printf( '<option value="%d">%s (%s)</option>', (int) $s->id, esc_html( $s->name ), esc_html( Time::duration( (int) $s->duration ) ) );
		}
		echo '</select></label></p>';
		if ( Staff::multiple() ) {
			echo '<p><label>' . esc_html__( 'Practitioner', 'kafestudio-appointment-booking' ) . '<select name="staff">';
			foreach ( Staff::active() as $s ) {
				printf( '<option value="%d">%s</option>', (int) $s->id, esc_html( $s->name ) );
			}
			echo '</select></label></p>';
		}
		echo '<p><label>' . esc_html__( 'Date', 'kafestudio-appointment-booking' ) . '<input type="date" name="date" required value="' . esc_attr( max( $day, Time::today() ) ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Time', 'kafestudio-appointment-booking' ) . '<input type="time" name="time" required step="300"></label></p>';
		echo '<p><label>' . esc_html__( 'Client name', 'kafestudio-appointment-booking' ) . '<input type="text" name="name" required></label></p>';
		echo '<p><label>' . esc_html__( 'E-mail', 'kafestudio-appointment-booking' ) . '<input type="email" name="email"></label></p>';
		echo '<p><label>' . esc_html__( 'Phone', 'kafestudio-appointment-booking' ) . '<input type="tel" name="phone"></label></p>';
		echo '<p class="ksbd-grid__wide"><label>' . esc_html__( 'Note', 'kafestudio-appointment-booking' ) . '<textarea name="note" rows="2"></textarea></label></p>';
		echo '<p class="ksbd-grid__wide"><label><input type="checkbox" name="notify" value="1" checked> ' . esc_html__( 'Send the confirmation e-mail to the client', 'kafestudio-appointment-booking' ) . '</label><br>';
		echo '<label><input type="checkbox" name="force" value="1"> ' . esc_html__( 'Add it even if the time is taken or outside opening hours', 'kafestudio-appointment-booking' ) . '</label></p>';
		echo '<p class="ksbd-grid__wide"><button class="button button-primary">' . esc_html__( 'Add the appointment', 'kafestudio-appointment-booking' ) . '</button></p>';
		echo '</form></section>';
	}
}
