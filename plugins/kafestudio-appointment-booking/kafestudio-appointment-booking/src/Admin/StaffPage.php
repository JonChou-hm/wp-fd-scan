<?php
/**
 * Practitioners: one or several, each with her agenda, opening hours and time off.
 * In each service, the practitioners who perform it are chosen (Services screen).
 */

namespace KafeStudio\BookingDeposit\Admin;

use KafeStudio\BookingDeposit\Data\Hours;
use KafeStudio\BookingDeposit\Data\Staff;

defined( 'ABSPATH' ) || exit;

final class StaffPage {

	public const PAGE = 'ksbd-staff';

	public function register(): void {
		add_action( 'admin_post_ksbd_staff_save', [ $this, 'save' ] );
	}

	public function save(): void {
		check_admin_referer( 'ksbd_staff_save' );
		Admin::guard( 'ksbd_staff_save' );
		$in = [
			'name'       => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'email'      => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'phone'      => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
			'active'     => ! empty( $_POST['active'] ),
			'sort_order' => intval( wp_unslash( $_POST['sort_order'] ?? 0 ) ),
		];
		if ( '' === trim( $in['name'] ) ) {
			Admin::back( self::PAGE, 'error', __( 'Enter a name.', 'kafestudio-appointment-booking' ) );
		}
		$id    = absint( $_POST['id'] ?? 0 );
		$isNew = ! $id || ! Staff::find( $id );
		$id    = Staff::save( $in, $isNew ? 0 : $id );
		if ( $isNew ) {
			// Same opening hours as the first practitioner, to start with.
			Hours::replaceWeek( $id, Hours::week( Staff::defaultId() ) );
		}
		Admin::back( self::PAGE, 'success', $isNew ? __( 'Practitioner added, with the same opening hours as the first one: adjust them in Opening hours.', 'kafestudio-appointment-booking' ) : __( 'Practitioner saved.', 'kafestudio-appointment-booking' ) );
	}

	public function render(): void {
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which practitioner to show, read only.
		Admin::header( __( 'Practitioners', 'kafestudio-appointment-booking' ), ' <a href="' . esc_url( Admin::url( self::PAGE, [ 'edit' => 'new' ] ) ) . '" class="page-title-action">' . esc_html__( 'Add a practitioner', 'kafestudio-appointment-booking' ) . '</a>' );
		if ( '' !== $edit ) {
			$this->form( 'new' === $edit ? null : Staff::find( (int) $edit ) );
			Admin::footer();
			return;
		}
		echo '<p class="description">' . esc_html__( 'Each practitioner has her own agenda, opening hours and time off. In each service, choose who performs it. Clients choose a practitioner, or “No preference”.', 'kafestudio-appointment-booking' ) . '</p>';
		echo '<table class="widefat striped ksbd-table"><thead><tr><th>' . esc_html__( 'Name', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'E-mail', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'Bookable', 'kafestudio-appointment-booking' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( Staff::all() as $s ) {
			echo '<tr><td><strong>' . esc_html( $s->name ) . '</strong></td><td>' . esc_html( $s->email ) . '</td><td>' . ( $s->active ? '✓' : '—' ) . '</td>';
			echo '<td class="ksbd-right"><a class="button" href="' . esc_url( Admin::url( self::PAGE, [ 'edit' => (int) $s->id ] ) ) . '">' . esc_html__( 'Edit', 'kafestudio-appointment-booking' ) . '</a> <a class="button" href="' . esc_url( Admin::url( 'ksbd-hours', [ 'staff' => (int) $s->id ] ) ) . '">' . esc_html__( 'Opening hours', 'kafestudio-appointment-booking' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		Admin::footer();
	}

	private function form( ?object $s ): void {
		echo '<form method="post" action="' . esc_url( Admin::postUrl() ) . '">';
		wp_nonce_field( 'ksbd_staff_save' );
		echo '<input type="hidden" name="action" value="ksbd_staff_save"><input type="hidden" name="id" value="' . ( $s ? (int) $s->id : 0 ) . '">';
		echo '<section class="ksbd-card"><h2>' . esc_html( $s ? $s->name : __( 'New practitioner', 'kafestudio-appointment-booking' ) ) . '</h2><table class="form-table" role="presentation">';
		$field = static function ( string $k, string $label, string $type = 'text', string $help = '' ) use ( $s ): void {
			echo '<tr><th><label for="ksbd-s-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><input id="ksbd-s-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" type="' . esc_attr( $type ) . '" class="regular-text" value="' . esc_attr( $s ? (string) $s->$k : '' ) . '"' . ( 'name' === $k ? ' required' : '' ) . '>';
			if ( $help ) {
				echo '<p class="description">' . esc_html( $help ) . '</p>';
			}
			echo '</td></tr>';
		};
		$field( 'name', __( 'Name shown to clients', 'kafestudio-appointment-booking' ) );
		$field( 'email', __( 'E-mail', 'kafestudio-appointment-booking' ), 'email', __( 'She receives a copy of her bookings, cancellations and changes.', 'kafestudio-appointment-booking' ) );
		$field( 'phone', __( 'Phone', 'kafestudio-appointment-booking' ), 'tel' );
		echo '<tr><th>' . esc_html__( 'Bookable', 'kafestudio-appointment-booking' ) . '</th><td><label><input type="checkbox" name="active" value="1"' . checked( ! $s || $s->active, true, false ) . '> ' . esc_html__( 'Clients can book with her', 'kafestudio-appointment-booking' ) . '</label></td></tr>';
		echo '<tr><th><label for="ksbd-s-order">' . esc_html__( 'Order', 'kafestudio-appointment-booking' ) . '</label></th><td><input id="ksbd-s-order" name="sort_order" type="number" class="small-text" value="' . esc_attr( $s ? (string) $s->sort_order : '0' ) . '"></td></tr>';
		echo '</table><p><button class="button button-primary">' . esc_html__( 'Save', 'kafestudio-appointment-booking' ) . '</button> <a class="button-link" href="' . esc_url( Admin::url( self::PAGE ) ) . '">' . esc_html__( 'Back', 'kafestudio-appointment-booking' ) . '</a></p></section></form>';
	}
}
