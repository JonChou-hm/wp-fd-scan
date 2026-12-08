<?php
/**
 * Extra features: CSV export, bulk delete, email tags, date rules.
 *
 * @package Quick_Booking_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replace {tags} in email templates.
 *
 * @param string               $text Template.
 * @param array<string,string> $vars Values.
 * @return string
 */
function qbwdgt_replace_email_tags( $text, $vars ) {
	foreach ( $vars as $key => $value ) {
		$text = str_replace( '{' . $key . '}', (string) $value, $text );
	}
	return $text;
}

/**
 * Build email tag array for a booking.
 *
 * @param array<string,mixed> $row Booking row.
 * @return array<string,string>
 */
function qbwdgt_email_vars_from_booking( $row ) {
	$vars = array(
		'booking_id'                  => (string) ( isset( $row['booking_id'] ) ? $row['booking_id'] : ( isset( $row['id'] ) ? $row['id'] : '' ) ),
		'name'                        => (string) ( isset( $row['customer_name'] ) ? $row['customer_name'] : '' ),
		'email'                       => (string) ( isset( $row['customer_email'] ) ? $row['customer_email'] : '' ),
		'phone'                       => (string) ( isset( $row['customer_phone'] ) ? $row['customer_phone'] : '' ),
		'arrival_date'                => (string) ( isset( $row['arrival_date'] ) ? $row['arrival_date'] : '' ),
		'arrival_time'                => (string) ( isset( $row['arrival_time'] ) ? $row['arrival_time'] : '' ),
		'return_date'                 => (string) ( isset( $row['return_date'] ) ? $row['return_date'] : '' ),
		'return_time'                 => (string) ( isset( $row['return_time'] ) ? $row['return_time'] : '' ),
		'guests'                      => isset( $row['guests'] ) ? (string) $row['guests'] : '1',
		'notes'                       => isset( $row['booking_notes'] ) ? (string) $row['booking_notes'] : '',
		'site_name'                   => get_bloginfo( 'name' ),
		'online_meeting_url'          => '',
		'online_meeting_join_url'     => '',
		'online_meeting_start_url'    => '',
		'online_meeting_password'     => '',
		'staff_name'                  => '',
		'service_name'                => '',
		'payment_method'              => '',
		'payment_method_label'        => '',
		'payment_status'              => '',
		'payment_status_label'        => '',
	);

	/**
	 * Filter email placeholder vars (Pro adds meeting / staff / service).
	 *
	 * @param array $vars Vars.
	 * @param array $row  Booking row / payload.
	 */
	return apply_filters( 'qbwdgt_email_vars', $vars, $row );
}

/**
 * Validate min/max stay and advance booking rules.
 *
 * @param string $arrival_date Y-m-d.
 * @param string $return_date  Y-m-d.
 * @return true|\WP_Error
 */
function qbwdgt_validate_booking_dates( $arrival_date, $return_date ) {
	$s = qbwdgt_get_settings();

	$min_ahead = max( 0, (int) $s['min_days_ahead'] );
	$max_ahead = max( 0, (int) ( isset( $s['max_days_ahead'] ) ? $s['max_days_ahead'] : 0 ) );
	$min_stay  = max( 0, (int) $s['min_stay_days'] );
	$max_stay  = max( 0, (int) $s['max_stay_days'] );

	$arr = strtotime( $arrival_date . ' 00:00:00' );
	$ret = strtotime( $return_date . ' 00:00:00' );

	if ( false === $arr || false === $ret ) {
		return new WP_Error( 'invalid_date', __( 'Invalid date.', 'quick-booking-widget' ) );
	}

	if ( $ret < $arr ) {
		return new WP_Error( 'order', __( 'Return date must be on or after arrival date.', 'quick-booking-widget' ) );
	}

	$today = wp_date( 'Y-m-d' );
	$now   = strtotime( $today . ' 00:00:00' );

	if ( $min_ahead > 0 ) {
		$earliest = strtotime( '+' . $min_ahead . ' days', $now );
		if ( $arr < $earliest ) {
			return new WP_Error(
				'too_soon',
				sprintf(
					/* translators: %d: minimum days ahead */
					__( 'Book at least %d day(s) in advance.', 'quick-booking-widget' ),
					$min_ahead
				)
			);
		}
	}

	if ( $max_ahead > 0 ) {
		$latest = strtotime( '+' . $max_ahead . ' days', $now );
		if ( $arr > $latest ) {
			return new WP_Error(
				'too_far',
				sprintf(
					/* translators: %d: maximum days ahead */
					__( 'You can only book up to %d day(s) in advance.', 'quick-booking-widget' ),
					$max_ahead
				)
			);
		}
	}

	$nights = (int) round( ( $ret - $arr ) / DAY_IN_SECONDS );

	if ( $min_stay > 0 && $nights < $min_stay ) {
		return new WP_Error(
			'min_stay',
			sprintf(
				/* translators: %d: minimum nights */
				__( 'Minimum stay is %d night(s).', 'quick-booking-widget' ),
				$min_stay
			)
		);
	}
	if ( $max_stay > 0 && $nights > $max_stay ) {
		return new WP_Error(
			'max_stay',
			sprintf(
				/* translators: %d: maximum nights */
				__( 'Maximum stay is %d night(s).', 'quick-booking-widget' ),
				$max_stay
			)
		);
	}

	return true;
}

add_action( 'wp_ajax_qbwdgt_export_csv', 'qbwdgt_export_csv' );

/**
 * Export all bookings as CSV.
 */
function qbwdgt_export_csv() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Forbidden.', 'quick-booking-widget' ) );
	}
	check_admin_referer( 'qbwdgt_export_csv' );

	global $wpdb;
	$table = esc_sql( $wpdb->prefix . 'quick_bookings' );
	$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is a known, esc_sql()-escaped identifier (wpdb prefix + fixed literal), not user input; one-off admin-triggered CSV export, caching the full bookings table is unnecessary.

	$csv_rows = array();
	$csv_rows[] = array( 'ID', 'Name', 'Email', 'Phone', 'Guests', 'Arrival', 'Return', 'Status', 'Notes', 'Booked On' );

	foreach ( $rows as $row ) {
		$csv_rows[] = array(
			$row['id'],
			$row['customer_name'],
			$row['customer_email'],
			$row['customer_phone'],
			isset( $row['guests'] ) ? $row['guests'] : '',
			$row['arrival_date'] . ' ' . $row['arrival_time'],
			$row['return_date'] . ' ' . $row['return_time'],
			$row['status'],
			isset( $row['booking_notes'] ) ? $row['booking_notes'] : '',
			$row['created_at'],
		);
	}

	$escape_csv_field = static function ( $value ) {
		$value = (string) $value;
		return '"' . str_replace( '"', '""', $value ) . '"';
	};

	$csv = array();
	foreach ( $csv_rows as $csv_row ) {
		$csv[] = implode( ',', array_map( $escape_csv_field, $csv_row ) );
	}

	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=bookings-' . gmdate( 'Y-m-d' ) . '.csv' );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV body is built from safely quoted/escaped fields above ($escape_csv_field) and must not be HTML-escaped, which would corrupt the file.
	echo implode( "\r\n", $csv ) . "\r\n";
	exit;
}

add_action( 'wp_ajax_qbwdgt_bulk_delete', 'qbwdgt_bulk_delete_bookings' );

/**
 * Bulk delete bookings.
 */
function qbwdgt_bulk_delete_bookings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ) );
	}
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qbwdgt_admin_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Security check failed.' ) );
	}

	$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
	$ids = array_filter( $ids );
	if ( empty( $ids ) ) {
		wp_send_json_error( array( 'message' => 'No bookings selected.' ) );
	}

	global $wpdb;
	$table   = $wpdb->prefix . 'quick_bookings';
	$deleted = 0;
	foreach ( $ids as $id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress wpdb helper is required for this targeted delete.
		$deleted += (int) $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
	}

	wp_send_json_success( array( 'deleted' => $deleted ) );
}
