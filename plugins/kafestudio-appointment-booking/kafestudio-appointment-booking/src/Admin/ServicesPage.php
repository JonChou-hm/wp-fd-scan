<?php
/**
 * Services: list, add, edit, delete.
 */

namespace KafeStudio\BookingDeposit\Admin;

use KafeStudio\BookingDeposit\Data\Services;
use KafeStudio\BookingDeposit\Data\Time;

defined( 'ABSPATH' ) || exit;

final class ServicesPage {

	public const PAGE = 'ksbd-services';

	public function register(): void {
		add_action( 'admin_post_ksbd_service_save', [ $this, 'save' ] );
		add_action( 'admin_post_ksbd_service_delete', [ $this, 'delete' ] );
	}

	public function save(): void {
		check_admin_referer( 'ksbd_service_save' );
		Admin::guard( 'ksbd_service_save' );
		$id   = absint( $_POST['id'] ?? 0 );
		$data = [
			'name'        => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'description' => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
			'duration'    => absint( $_POST['duration'] ?? 0 ),
			'buffer'      => absint( $_POST['buffer'] ?? 0 ),
			'price'       => sanitize_text_field( wp_unslash( $_POST['price'] ?? '' ) ),
			'staff_ids'   => array_map( 'absint', (array) wp_unslash( $_POST['staff_ids'] ?? [] ) ),
			'active'      => ! empty( $_POST['active'] ),
			'sort_order'  => intval( wp_unslash( $_POST['sort_order'] ?? 0 ) ),
		];
		// Extensions read their own fields of the form (ksbd_service_input), nonce checked above.
		$data = (array) apply_filters( 'ksbd_service_input', $data );
		$res  = Services::save( $data, $id );
		if ( is_string( $res ) ) {
			set_transient( 'ksbd_service_draft_' . get_current_user_id(), $data, 300 );
			Admin::back( self::PAGE, 'error', $res, [ 'edit' => $id ?: 'new' ] );
		}
		Admin::back( self::PAGE, 'success', __( 'Service saved.', 'kafestudio-appointment-booking' ) );
	}

	public function delete(): void {
		check_admin_referer( 'ksbd_service_delete' );
		Admin::guard( 'ksbd_service_delete' );
		Services::delete( absint( $_POST['id'] ?? 0 ) );
		Admin::back( self::PAGE, 'success', __( 'Service deleted. Appointments already booked are kept.', 'kafestudio-appointment-booking' ) );
	}

	public function render(): void {
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' !== $edit ) {
			$this->form( 'new' === $edit ? null : Services::find( (int) $edit ) );
			return;
		}
		Admin::header( __( 'Services', 'kafestudio-appointment-booking' ), ' <a href="' . esc_url( Admin::url( self::PAGE, [ 'edit' => 'new' ] ) ) . '" class="page-title-action">' . esc_html__( 'Add a service', 'kafestudio-appointment-booking' ) . '</a>' );
		$all = Services::all();
		if ( ! $all ) {
			echo '<p>' . esc_html__( 'No service yet. Add the first one: clients will choose it on your booking page.', 'kafestudio-appointment-booking' ) . '</p>';
			Admin::footer();
			return;
		}
		echo '<table class="widefat striped ksbd-table"><thead><tr><th>' . esc_html__( 'Service', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'Duration', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'Break after', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'Price', 'kafestudio-appointment-booking' ) . '</th><th>' . esc_html__( 'Online', 'kafestudio-appointment-booking' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $all as $s ) {
			echo '<tr><td><a href="' . esc_url( Admin::url( self::PAGE, [ 'edit' => (int) $s->id ] ) ) . '"><strong>' . esc_html( $s->name ) . '</strong></a>';
			do_action( 'ksbd_service_list_extra', $s );
			echo '</td><td>' . esc_html( Time::duration( (int) $s->duration ) ) . '</td>';
			echo '<td>' . ( (int) $s->buffer ? esc_html( Time::duration( (int) $s->buffer ) ) : '—' ) . '</td>';
			echo '<td>' . ( (int) $s->price ? esc_html( Time::money( (int) $s->price ) ) : esc_html__( 'Not shown', 'kafestudio-appointment-booking' ) ) . '</td>';
			echo '<td>' . ( $s->active ? '✓ ' . esc_html__( 'Bookable', 'kafestudio-appointment-booking' ) : esc_html__( 'Hidden', 'kafestudio-appointment-booking' ) ) . '</td>';
			echo '<td class="ksbd-right"><a class="button" href="' . esc_url( Admin::url( self::PAGE, [ 'edit' => (int) $s->id ] ) ) . '">' . esc_html__( 'Edit', 'kafestudio-appointment-booking' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Tip: to show a single service on a page, use the shortcode [ksbd_booking service="ID"], where ID is the number shown in the address when you edit it.', 'kafestudio-appointment-booking' ) . '</p>';
		Admin::footer();
	}

	private function form( ?object $s ): void {
		$draftKey = 'ksbd_service_draft_' . get_current_user_id();
		$draft    = get_transient( $draftKey );
		delete_transient( $draftKey );
		$v = static function ( string $k, $default = '' ) use ( $s, $draft ) {
			if ( is_array( $draft ) && isset( $draft[ $k ] ) ) {
				return $draft[ $k ];
			}
			return $s ? $s->$k : $default;
		};
		$price = is_array( $draft ) ? (string) ( $draft['price'] ?? '' ) : ( $s && (int) $s->price ? \KafeStudio\BookingDeposit\Data\Time::number( (int) $s->price / 100, (int) $s->price % 100 ? 2 : 0, false ) : '' );
		Admin::header( $s ? __( 'Edit the service', 'kafestudio-appointment-booking' ) : __( 'New service', 'kafestudio-appointment-booking' ) );
		echo '<p><a href="' . esc_url( Admin::url( self::PAGE ) ) . '">← ' . esc_html__( 'All services', 'kafestudio-appointment-booking' ) . '</a></p>';
		echo '<form method="post" action="' . esc_url( Admin::postUrl() ) . '" class="ksbd-card">';
		wp_nonce_field( 'ksbd_service_save' );
		echo '<input type="hidden" name="action" value="ksbd_service_save"><input type="hidden" name="id" value="' . ( $s ? (int) $s->id : 0 ) . '">';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="ksbd-name">' . esc_html__( 'Name', 'kafestudio-appointment-booking' ) . '</label></th><td><input id="ksbd-name" name="name" type="text" class="regular-text" required value="' . esc_attr( (string) $v( 'name' ) ) . '" placeholder="' . esc_attr__( 'e.g. Relaxing massage', 'kafestudio-appointment-booking' ) . '"></td></tr>';
		echo '<tr><th><label for="ksbd-desc">' . esc_html__( 'Description', 'kafestudio-appointment-booking' ) . '</label></th><td><textarea id="ksbd-desc" name="description" rows="3" class="large-text">' . esc_textarea( (string) $v( 'description' ) ) . '</textarea><p class="description">' . esc_html__( 'One or two sentences shown when choosing. Optional.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '<tr><th><label for="ksbd-duration">' . esc_html__( 'Duration', 'kafestudio-appointment-booking' ) . '</label></th><td><input id="ksbd-duration" name="duration" type="number" min="5" max="720" step="5" required value="' . esc_attr( (string) $v( 'duration', 60 ) ) . '"> ' . esc_html__( 'minutes', 'kafestudio-appointment-booking' ) . '</td></tr>';
		echo '<tr><th><label for="ksbd-buffer">' . esc_html__( 'Break after', 'kafestudio-appointment-booking' ) . '</label></th><td><input id="ksbd-buffer" name="buffer" type="number" min="0" max="240" step="5" value="' . esc_attr( (string) $v( 'buffer', 0 ) ) . '"> ' . esc_html__( 'minutes', 'kafestudio-appointment-booking' ) . '<p class="description">' . esc_html__( 'Time kept free after the appointment to tidy up, air the room or write notes. Not shown to clients.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '<tr><th><label for="ksbd-price">' . esc_html__( 'Price', 'kafestudio-appointment-booking' ) . '</label></th><td><input id="ksbd-price" name="price" type="text" inputmode="decimal" class="small-text" value="' . esc_attr( $price ) . '"> €<p class="description">' . esc_html__( 'Leave empty if the price is set on the day.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		$all = \KafeStudio\BookingDeposit\Data\Staff::all();
		if ( count( $all ) > 1 ) {
			$chosen = is_array( $draft ) ? array_map( 'intval', (array) ( $draft['staff_ids'] ?? [] ) ) : ( $s ? array_filter( array_map( 'intval', explode( ',', (string) $s->staff_ids ) ) ) : [] );
			echo '<tr><th>' . esc_html__( 'Performed by', 'kafestudio-appointment-booking' ) . '</th><td><fieldset>';
			foreach ( $all as $p ) {
				printf( '<label class="ksbd-check-inline"><input type="checkbox" name="staff_ids[]" value="%d"%s> %s</label>', (int) $p->id, checked( in_array( (int) $p->id, $chosen, true ), true, false ), esc_html( $p->name ) );
			}
			echo '<p class="description">' . esc_html__( 'Nobody ticked = everyone.', 'kafestudio-appointment-booking' ) . '</p></fieldset></td></tr>';
		}
		do_action( 'ksbd_service_form_fields', $s, $draft );
		echo '<tr><th>' . esc_html__( 'Online booking', 'kafestudio-appointment-booking' ) . '</th><td><label><input name="active" type="checkbox" value="1"' . checked( (bool) $v( 'active', 1 ), true, false ) . '> ' . esc_html__( 'Clients can book this service on the site', 'kafestudio-appointment-booking' ) . '</label><p class="description">' . esc_html__( 'Untick for a service you only book yourself, by phone.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '<tr><th><label for="ksbd-order">' . esc_html__( 'Order', 'kafestudio-appointment-booking' ) . '</label></th><td><input id="ksbd-order" name="sort_order" type="number" class="small-text" value="' . esc_attr( (string) $v( 'sort_order', 0 ) ) . '"><p class="description">' . esc_html__( 'Smaller numbers come first.', 'kafestudio-appointment-booking' ) . '</p></td></tr>';
		echo '</table><p><button class="button button-primary">' . esc_html__( 'Save', 'kafestudio-appointment-booking' ) . '</button></p></form>';
		if ( $s ) {
			echo '<form method="post" action="' . esc_url( Admin::postUrl() ) . '" data-ksbd-confirm="' . esc_attr__( 'Delete this service? Appointments already booked are kept.', 'kafestudio-appointment-booking' ) . '">';
			wp_nonce_field( 'ksbd_service_delete' );
			echo '<input type="hidden" name="action" value="ksbd_service_delete"><input type="hidden" name="id" value="' . (int) $s->id . '"><button class="button-link ksbd-danger-link">' . esc_html__( 'Delete this service', 'kafestudio-appointment-booking' ) . '</button></form>';
		}
		Admin::footer();
	}
}
