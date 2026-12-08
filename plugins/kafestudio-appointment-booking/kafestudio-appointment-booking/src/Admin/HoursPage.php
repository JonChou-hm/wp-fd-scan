<?php
/**
 * Opening hours (with the break of each day) and time off (holidays, blocked hours).
 */

namespace KafeStudio\BookingDeposit\Admin;

use KafeStudio\BookingDeposit\Data\Hours;
use KafeStudio\BookingDeposit\Data\Staff;
use KafeStudio\BookingDeposit\Data\Time;
use KafeStudio\BookingDeposit\Domain\SlotFinder;
use KafeStudio\BookingDeposit\Domain\WeeklyHours;

defined( 'ABSPATH' ) || exit;

final class HoursPage {

	public const PAGE = 'ksbd-hours';

	public function register(): void {
		add_action( 'admin_post_ksbd_hours_save', [ $this, 'save' ] );
		add_action( 'admin_post_ksbd_closure_add', [ $this, 'addClosure' ] );
		add_action( 'admin_post_ksbd_closure_delete', [ $this, 'deleteClosure' ] );
	}

	private static function weekdays(): array {
		return [
			1 => __( 'Monday', 'kafestudio-appointment-booking' ),
			2 => __( 'Tuesday', 'kafestudio-appointment-booking' ),
			3 => __( 'Wednesday', 'kafestudio-appointment-booking' ),
			4 => __( 'Thursday', 'kafestudio-appointment-booking' ),
			5 => __( 'Friday', 'kafestudio-appointment-booking' ),
			6 => __( 'Saturday', 'kafestudio-appointment-booking' ),
			7 => __( 'Sunday', 'kafestudio-appointment-booking' ),
		];
	}

	/** A practitioner that exists, or the default one. */
	private function staffId( int $id ): int {
		if ( $id && Staff::find( $id ) ) {
			return $id;
		}
		return Staff::defaultId();
	}

	public function save(): void {
		check_admin_referer( 'ksbd_hours_save' );
		Admin::guard( 'ksbd_hours_save' );
		$staff  = $this->staffId( absint( $_POST['staff'] ?? 0 ) );
		$days   = (array) map_deep( wp_unslash( (array) ( $_POST['days'] ?? [] ) ), 'sanitize_text_field' );
		$week   = [];
		$errors = [];
		foreach ( self::weekdays() as $n => $label ) {
			$d = (array) ( $days[ $n ] ?? [] );
			if ( empty( $d['open'] ) ) {
				continue;
			}
			[ $ranges, $err ] = WeeklyHours::rangesFromForm( (string) ( $d['from'] ?? '' ), (string) ( $d['to'] ?? '' ), (string) ( $d['break_from'] ?? '' ), (string) ( $d['break_to'] ?? '' ) );
			if ( 'break' === $err ) {
				/* translators: %s: weekday */
				$errors[] = sprintf( __( '%s: the break must be inside the opening hours. It was not saved.', 'kafestudio-appointment-booking' ), $label );
			} elseif ( $err ) {
				/* translators: %s: weekday */
				$errors[] = sprintf( __( '%s: the hours are not valid, this day stays closed.', 'kafestudio-appointment-booking' ), $label );
			}
			$week[ $n ] = $ranges;
		}
		Hours::replaceWeek( $staff, $week );
		if ( $errors ) {
			Admin::back( self::PAGE, 'warning', implode( ' ', $errors ), [ 'staff' => $staff ] );
		}
		Admin::back( self::PAGE, 'success', __( 'Opening hours saved.', 'kafestudio-appointment-booking' ), [ 'staff' => $staff ] );
	}

	public function addClosure(): void {
		check_admin_referer( 'ksbd_closure_add' );
		Admin::guard( 'ksbd_closure_add' );
		$staff   = isset( $_POST['closure_staff'] ) ? absint( $_POST['closure_staff'] ) : 0;
		$from    = sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) );
		$to      = sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) ) ?: $from;
		$fromT   = WeeklyHours::toMinutes( sanitize_text_field( wp_unslash( $_POST['from_time'] ?? '' ) ) );
		$toT     = WeeklyHours::toMinutes( sanitize_text_field( wp_unslash( $_POST['to_time'] ?? '' ) ) );
		$isDate  = static fn( $d ) => (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d );
		if ( ! $isDate( $from ) || ! $isDate( $to ) ) {
			Admin::back( self::PAGE, 'error', __( 'Enter the first and last day.', 'kafestudio-appointment-booking' ) );
		}
		$tz    = Time::tz();
		$start = SlotFinder::at( $from, $fromT ?? 0, $tz );
		$end   = null === $toT
			? ( new \DateTimeImmutable( $to . ' 00:00:00', $tz ) )->modify( '+1 day' )->getTimestamp()
			: SlotFinder::at( $to, $toT, $tz );
		if ( $end <= $start ) {
			Admin::back( self::PAGE, 'error', __( 'The end must come after the start.', 'kafestudio-appointment-booking' ) );
		}
		Hours::addClosure( $staff, $start, $end, sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) ) );
		Admin::back( self::PAGE, 'success', __( 'Time off added: these times can no longer be booked. Appointments already booked during it are kept: move or cancel them in the agenda.', 'kafestudio-appointment-booking' ), [ 'staff' => $this->staffId( absint( $_POST['staff'] ?? 0 ) ) ] );
	}

	public function deleteClosure(): void {
		check_admin_referer( 'ksbd_closure_delete' );
		Admin::guard( 'ksbd_closure_delete' );
		Hours::deleteClosure( absint( $_POST['id'] ?? 0 ) );
		Admin::back( self::PAGE, 'success', __( 'Time off removed.', 'kafestudio-appointment-booking' ) );
	}

	public function render(): void {
		$staff = $this->staffId( absint( $_GET['staff'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which practitioner to show, read only.
		$week  = Hours::week( $staff );
		Admin::header( __( 'Opening hours and time off', 'kafestudio-appointment-booking' ) );

		if ( Staff::multiple() ) {
			echo '<nav class="ksbd-tabs">';
			foreach ( Staff::active() as $s ) {
				printf( '<a href="%s" class="%s">%s</a>', esc_url( Admin::url( self::PAGE, [ 'staff' => (int) $s->id ] ) ), (int) $s->id === $staff ? 'is-active' : '', esc_html( $s->name ) );
			}
			echo '</nav>';
		}

		echo '<section class="ksbd-card"><h2>' . esc_html__( 'Opening hours', 'kafestudio-appointment-booking' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Clients can only book inside these hours. The break (lunch, for instance) is optional.', 'kafestudio-appointment-booking' ) . '</p>';
		echo '<form method="post" action="' . esc_url( Admin::postUrl() ) . '">';
		wp_nonce_field( 'ksbd_hours_save' );
		echo '<input type="hidden" name="action" value="ksbd_hours_save"><input type="hidden" name="staff" value="' . (int) $staff . '">';
		echo '<table class="widefat ksbd-hours"><thead><tr><th>' . esc_html__( 'Day', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'Opens', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'Closes', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'Break from', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'to', 'kafestudio-appointment-booking' ) . '</th></tr></thead><tbody>';
		foreach ( self::weekdays() as $n => $label ) {
			[ $o, $c, $bf, $bt ] = WeeklyHours::formFromRanges( $week[ $n ] ?? [] );
			$open = '' !== $o;
			$name = 'days[' . $n . ']';
			echo '<tr class="' . ( $open ? '' : 'is-closed' ) . '">';
			echo '<td><label><input type="checkbox" name="' . esc_attr( $name ) . '[open]" value="1"' . checked( $open, true, false ) . ' data-ksbd-closed-row> <strong>' . esc_html( $label ) . '</strong></label></td>';
			echo '<td><input type="time" step="300" name="' . esc_attr( $name ) . '[from]" value="' . esc_attr( $o ?: '09:00' ) . '" aria-label="' . esc_attr( $label . ' — ' . __( 'Opens', 'kafestudio-appointment-booking' ) ) . '"></td>';
			echo '<td><input type="time" step="300" name="' . esc_attr( $name ) . '[to]" value="' . esc_attr( $c ?: '18:00' ) . '" aria-label="' . esc_attr( $label . ' — ' . __( 'Closes', 'kafestudio-appointment-booking' ) ) . '"></td>';
			echo '<td><input type="time" step="300" name="' . esc_attr( $name ) . '[break_from]" value="' . esc_attr( $bf ) . '" aria-label="' . esc_attr( $label . ' — ' . __( 'Break from', 'kafestudio-appointment-booking' ) ) . '"></td>';
			echo '<td><input type="time" step="300" name="' . esc_attr( $name ) . '[break_to]" value="' . esc_attr( $bt ) . '" aria-label="' . esc_attr( $label . ' — ' . __( 'to', 'kafestudio-appointment-booking' ) ) . '"></td>';
			echo '</tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">' . esc_html__( 'Save the opening hours', 'kafestudio-appointment-booking' ) . '</button></p></form></section>';

		echo '<section class="ksbd-card"><h2>' . esc_html__( 'Time off', 'kafestudio-appointment-booking' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Holidays, training, a doctor\'s appointment: nobody can book during these times.', 'kafestudio-appointment-booking' ) . '</p>';
		$closures = Hours::closures( Staff::multiple() ? -1 : $staff );
		if ( $closures ) {
			echo '<table class="widefat striped"><tbody>';
			foreach ( $closures as $c ) {
				$s = Time::fromDb( $c->start_utc );
				$e = Time::fromDb( $c->end_utc );
				echo '<tr><td>' . esc_html( Time::label( $s ) ) . ' → ' . esc_html( Time::label( $e ) ) . '</td><td>' . esc_html( $c->reason );
				if ( Staff::multiple() ) {
					echo ' <span class="ksbd-muted">' . esc_html( (int) $c->staff_id ? Staff::name( (int) $c->staff_id ) : __( 'Everyone', 'kafestudio-appointment-booking' ) ) . '</span>';
				}
				echo '</td><td class="ksbd-right"><form method="post" action="' . esc_url( Admin::postUrl() ) . '">';
				wp_nonce_field( 'ksbd_closure_delete' );
				echo '<input type="hidden" name="action" value="ksbd_closure_delete"><input type="hidden" name="id" value="' . (int) $c->id . '"><button class="button-link ksbd-danger-link">' . esc_html__( 'Remove', 'kafestudio-appointment-booking' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<h3>' . esc_html__( 'Add time off', 'kafestudio-appointment-booking' ) . '</h3>';
		echo '<form method="post" action="' . esc_url( Admin::postUrl() ) . '" class="ksbd-closure">';
		wp_nonce_field( 'ksbd_closure_add' );
		echo '<input type="hidden" name="action" value="ksbd_closure_add"><input type="hidden" name="staff" value="' . (int) $staff . '">';
		echo '<p><label>' . esc_html__( 'From', 'kafestudio-appointment-booking' ) . ' <input type="date" name="from" required min="' . esc_attr( Time::today() ) . '"></label> <input type="time" name="from_time" step="300" aria-label="' . esc_attr__( 'Start time (optional)', 'kafestudio-appointment-booking' ) . '"></p>';
		echo '<p><label>' . esc_html__( 'To', 'kafestudio-appointment-booking' ) . ' <input type="date" name="to" min="' . esc_attr( Time::today() ) . '"></label> <input type="time" name="to_time" step="300" aria-label="' . esc_attr__( 'End time (optional)', 'kafestudio-appointment-booking' ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'Without times, whole days are blocked. Without a last day, only the first day is.', 'kafestudio-appointment-booking' ) . '</p>';
		echo '<p><label>' . esc_html__( 'Reason (only you see it)', 'kafestudio-appointment-booking' ) . ' <input type="text" name="reason" class="regular-text" placeholder="' . esc_attr__( 'e.g. Holidays', 'kafestudio-appointment-booking' ) . '"></label></p>';
		if ( Staff::multiple() ) {
			echo '<p><label>' . esc_html__( 'For', 'kafestudio-appointment-booking' ) . ' <select name="closure_staff"><option value="0">' . esc_html__( 'Everyone (the place is closed)', 'kafestudio-appointment-booking' ) . '</option>';
			foreach ( Staff::active() as $s ) {
				printf( '<option value="%d"%s>%s</option>', (int) $s->id, selected( $staff, (int) $s->id, false ), esc_html( $s->name ) );
			}
			echo '</select></label></p>';
		}
		echo '<p><button class="button button-primary">' . esc_html__( 'Add this time off', 'kafestudio-appointment-booking' ) . '</button></p></form></section>';
		Admin::footer();
	}
}
