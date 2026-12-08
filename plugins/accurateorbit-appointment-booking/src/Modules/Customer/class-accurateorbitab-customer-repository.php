<?php
/**
 * Customer records shared by repeat appointments.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Customer identity is read inside the appointment transaction.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Customer_Repository {

	/**
	 * Create a least-privilege account after a successful guest booking.
	 *
	 * @param array $accurateorbitab_booking Saved booking with the customer's name and email.
	 * @return void
	 */
	public static function accurateorbitab_create_booking_account( array $accurateorbitab_booking ): void {
		global $wpdb;
		$accurateorbitab_email = sanitize_email( $accurateorbitab_booking['accurateorbitab_email'] ?? '' );
		if ( ! is_email( $accurateorbitab_email ) ) {
			return; }
		$accurateorbitab_user_id = email_exists( $accurateorbitab_email );
		$accurateorbitab_new     = ! $accurateorbitab_user_id;
		add_role( 'accurateorbitab_customer', __( 'AccurateOrbit Appointment Booking Customer', 'accurateorbit-appointment-booking' ), array( 'read' => true ) );
		if ( $accurateorbitab_new ) {
			$accurateorbitab_base   = sanitize_user( strstr( $accurateorbitab_email, '@', true ), true );
			$accurateorbitab_base   = '' !== $accurateorbitab_base ? $accurateorbitab_base : 'accurateorbitab_customer';
			$accurateorbitab_login  = $accurateorbitab_base;
			$accurateorbitab_suffix = 1;
			while ( username_exists( $accurateorbitab_login ) ) {
				$accurateorbitab_login = $accurateorbitab_base . $accurateorbitab_suffix;
				++$accurateorbitab_suffix;
			}
			$accurateorbitab_names   = preg_split( '/\s+/', trim( sanitize_text_field( $accurateorbitab_booking['accurateorbitab_customer_name'] ?? '' ) ), 2 );
			$accurateorbitab_user_id = wp_insert_user(
				array(
					'user_login'   => $accurateorbitab_login,
					'first_name'   => $accurateorbitab_names[0] ?? '',
					'last_name'    => $accurateorbitab_names[1] ?? '',
					'user_email'   => $accurateorbitab_email,
					'user_pass'    => wp_generate_password( 32 ),
					'display_name' => sanitize_text_field( $accurateorbitab_booking['accurateorbitab_customer_name'] ?? '' ),
					'role'         => 'accurateorbitab_customer',
				)
			);
			if ( is_wp_error( $accurateorbitab_user_id ) ) {
				return; }
		}
		$accurateorbitab_user = get_userdata( (int) $accurateorbitab_user_id );
		if ( $accurateorbitab_user && ! in_array( 'accurateorbitab_customer', $accurateorbitab_user->roles, true ) ) {
			$accurateorbitab_user->add_role( 'accurateorbitab_customer' );
		}
		$wpdb->update(
			accurateorbitab_Database::accurateorbitab_table( 'appointments' ),
			array( 'accurateorbitab_user_id' => (int) $accurateorbitab_user_id ),
			array(
				'accurateorbitab_id'      => (int) $accurateorbitab_booking['accurateorbitab_id'],
				'accurateorbitab_user_id' => 0,
			),
			array( '%d' ),
			array( '%d', '%d' )
		);
		if ( $accurateorbitab_new ) {
			// Account Credentials email; WordPress sends its own when that email is turned off.
			accurateorbitab_Notification_Repository::accurateorbitab_account_created( (int) $accurateorbitab_user_id ); }
	}

	/**
	 * Reuse one customer row for an email address.
	 *
	 * @param string $accurateorbitab_name   name value.
	 * @param string $accurateorbitab_email  email value.
	 * @param string $accurateorbitab_phone  phone value.
	 * @param bool   $accurateorbitab_update Whether to update an existing identity.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_upsert( string $accurateorbitab_name, string $accurateorbitab_email, string $accurateorbitab_phone, bool $accurateorbitab_update = true ) {
		global $wpdb;
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'customers' );
		$accurateorbitab_email = sanitize_email( $accurateorbitab_email );
		if ( ! is_email( $accurateorbitab_email ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a valid customer email.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_now  = current_time( 'mysql', true );
		$accurateorbitab_row  = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_email = %s FOR UPDATE', $accurateorbitab_table, $accurateorbitab_email ), ARRAY_A );
		$accurateorbitab_data = array(
			'accurateorbitab_name'       => $accurateorbitab_name,
			'accurateorbitab_phone'      => $accurateorbitab_phone,
			'accurateorbitab_updated_at' => $accurateorbitab_now,
		);
		if ( $accurateorbitab_row && ! $accurateorbitab_update ) {
			return (int) $accurateorbitab_row['accurateorbitab_id'];
		}
		if ( $accurateorbitab_row ) {
			if ( false === $wpdb->update( $accurateorbitab_table, $accurateorbitab_data, array( 'accurateorbitab_id' => (int) $accurateorbitab_row['accurateorbitab_id'] ) ) ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
			return (int) $accurateorbitab_row['accurateorbitab_id'];
		}
		$accurateorbitab_data['accurateorbitab_email']      = $accurateorbitab_email;
		$accurateorbitab_data['accurateorbitab_created_at'] = $accurateorbitab_now;
		if ( false === $wpdb->insert( $accurateorbitab_table, $accurateorbitab_data ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Create or update a customer before an appointment is attached.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_create( array $accurateorbitab_input ) {
		global $wpdb;
		$accurateorbitab_name  = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_name'] ?? '' ) );
		$accurateorbitab_phone = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_phone'] ?? '' ) );
		$accurateorbitab_email = sanitize_email( (string) ( $accurateorbitab_input['accurateorbitab_email'] ?? '' ) );
		if ( '' === $accurateorbitab_name || strlen( $accurateorbitab_name ) > 160 || strlen( $accurateorbitab_phone ) > 40 || ! is_email( $accurateorbitab_email ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter the customer name, a valid email, and a phone up to 40 characters.', 'accurateorbit-appointment-booking' ) );
		}
		$wpdb->query( 'START TRANSACTION' );
		$accurateorbitab_id = self::accurateorbitab_upsert( $accurateorbitab_name, $accurateorbitab_email, $accurateorbitab_phone );
		if ( is_wp_error( $accurateorbitab_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $accurateorbitab_id;
		}
		$accurateorbitab_profile = array();
		if ( array_key_exists( 'accurateorbitab_phone_code', $accurateorbitab_input ) ) {
			$accurateorbitab_code   = sanitize_text_field( (string) $accurateorbitab_input['accurateorbitab_phone_code'] );
			$accurateorbitab_limit  = self::accurateorbitab_digit_limit( $accurateorbitab_code );
			$accurateorbitab_digits = preg_replace( '/\D+/', '', $accurateorbitab_phone );
			if ( ( '' !== $accurateorbitab_code && ! $accurateorbitab_limit ) || ( '' !== $accurateorbitab_digits && strlen( $accurateorbitab_digits ) !== $accurateorbitab_limit ) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a phone number with a listed country code.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_profile['accurateorbitab_phone_code'] = '' === $accurateorbitab_digits ? '' : $accurateorbitab_code;
			$accurateorbitab_profile['accurateorbitab_phone']      = $accurateorbitab_digits;
		}
		if ( array_key_exists( 'accurateorbitab_notes', $accurateorbitab_input ) ) {
			$accurateorbitab_notes = sanitize_textarea_field( (string) $accurateorbitab_input['accurateorbitab_notes'] );
			if ( strlen( $accurateorbitab_notes ) > 500 ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Notes must be 500 characters or fewer.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_profile['accurateorbitab_notes'] = $accurateorbitab_notes;
		}
		if ( $accurateorbitab_profile && false === $wpdb->update( accurateorbitab_Database::accurateorbitab_table( 'customers' ), $accurateorbitab_profile, array( 'accurateorbitab_id' => $accurateorbitab_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$wpdb->query( 'COMMIT' );
		return self::accurateorbitab_row( $accurateorbitab_id );
	}

	/**
	 * Update one customer from the customers page.
	 *
	 * @param int   $accurateorbitab_id     id value.
	 * @param array $accurateorbitab_input  input value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_update( int $accurateorbitab_id, array $accurateorbitab_input ) {
		global $wpdb;
		$accurateorbitab_clean = self::accurateorbitab_profile( $accurateorbitab_input );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		$accurateorbitab_table    = accurateorbitab_Database::accurateorbitab_table( 'customers' );
		$accurateorbitab_existing = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_table, $accurateorbitab_id ) );
		$accurateorbitab_taken    = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_email = %s AND accurateorbitab_id != %d', $accurateorbitab_table, $accurateorbitab_clean['accurateorbitab_email'], $accurateorbitab_id ) );
		if ( ! $accurateorbitab_existing ) {
			return new WP_Error( 'accurateorbitab_missing_customer', __( 'That customer could not be found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		if ( $accurateorbitab_taken ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Another customer already uses that email address.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_clean['accurateorbitab_updated_at'] = current_time( 'mysql', true );
		if ( false === $wpdb->update( $accurateorbitab_table, $accurateorbitab_clean, array( 'accurateorbitab_id' => $accurateorbitab_id ) ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return self::accurateorbitab_row( $accurateorbitab_id );
	}

	/**
	 * Remove a customer who has no appointments.
	 *
	 * @param int $accurateorbitab_id  id value.
	 * @return true|WP_Error Operation result.
	 */
	public static function accurateorbitab_delete( int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_customers    = accurateorbitab_Database::accurateorbitab_table( 'customers' );
		$accurateorbitab_appointments = accurateorbitab_Database::accurateorbitab_table( 'appointments' );
		$accurateorbitab_existing     = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_customers, $accurateorbitab_id ) );
		$accurateorbitab_booked       = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_customer_id = %d', $accurateorbitab_appointments, $accurateorbitab_id ) );
		if ( ! $accurateorbitab_existing ) {
			return new WP_Error( 'accurateorbitab_missing_customer', __( 'That customer could not be found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		if ( $accurateorbitab_booked > 0 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'This customer has appointments and cannot be removed.', 'accurateorbit-appointment-booking' ) );
		}
		return false === $wpdb->delete( $accurateorbitab_customers, array( 'accurateorbitab_id' => $accurateorbitab_id ), array( '%d' ) ) ? accurateorbitab_Service_Repository::accurateorbitab_db_error() : true;
	}

	/**
	 * Return one page of customers with their appointment counts and money totals.
	 *
	 * Total spent is what the customer's orders actually received, after refunds: the order's amount
	 * paid (or its total when it was marked Paid before amounts were kept), and nothing for an order
	 * whose payment is Refunded. Due amount is what their orders still ask for: each order's total less
	 * the share of its cancelled appointments (as the order's Payment box works it out), less what was
	 * paid; refunded and cancelled orders owe nothing.
	 *
	 * @param int    $accurateorbitab_page      page value.
	 * @param int    $accurateorbitab_per_page  per page value.
	 * @param string $accurateorbitab_search    search value.
	 * @param string $accurateorbitab_orderby   Sort column: id, spent or due.
	 * @param string $accurateorbitab_order     Sort direction: asc or desc.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_list( int $accurateorbitab_page, int $accurateorbitab_per_page, string $accurateorbitab_search, string $accurateorbitab_orderby = 'id', string $accurateorbitab_order = 'desc' ): array {
		global $wpdb;
		$accurateorbitab_customers    = accurateorbitab_Database::accurateorbitab_table( 'customers' );
		$accurateorbitab_appointments = accurateorbitab_Database::accurateorbitab_table( 'appointments' );
		$accurateorbitab_orders       = accurateorbitab_Database::accurateorbitab_table( 'orders' );
		$accurateorbitab_items_table  = accurateorbitab_Database::accurateorbitab_table( 'order_items' );
		$accurateorbitab_per_page     = min( 100, max( 1, $accurateorbitab_per_page ) );
		$accurateorbitab_offset       = ( max( 1, $accurateorbitab_page ) - 1 ) * $accurateorbitab_per_page;
		$accurateorbitab_like         = '%' . $wpdb->esc_like( $accurateorbitab_search ) . '%';
		$accurateorbitab_searching    = '' === $accurateorbitab_search ? 0 : 1;
		// Allowlisted sort column, passed as an identifier (%i); the direction is chosen by a parameter.
		$accurateorbitab_columns   = array(
			'id'    => 'accurateorbitab_id',
			'spent' => 'accurateorbitab_spent',
			'due'   => 'accurateorbitab_due',
		);
		$accurateorbitab_sort      = $accurateorbitab_columns[ $accurateorbitab_orderby ] ?? $accurateorbitab_columns['id'];
		$accurateorbitab_direction = 'asc' === strtolower( $accurateorbitab_order ) ? 'asc' : 'desc';
		// A customer whose only booking is a draft (not checked out yet) is not listed.
		$accurateorbitab_total     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i c WHERE NOT ( EXISTS ( SELECT 1 FROM %i d WHERE d.accurateorbitab_customer_id = c.accurateorbitab_id AND d.accurateorbitab_status = %s ) AND NOT EXISTS ( SELECT 1 FROM %i e WHERE e.accurateorbitab_customer_id = c.accurateorbitab_id AND e.accurateorbitab_status <> %s ) ) AND (%d = 0 OR c.accurateorbitab_name LIKE %s OR c.accurateorbitab_email LIKE %s OR c.accurateorbitab_phone LIKE %s)', $accurateorbitab_customers, $accurateorbitab_orders, 'draft', $accurateorbitab_orders, 'draft', $accurateorbitab_searching, $accurateorbitab_like, $accurateorbitab_like, $accurateorbitab_like ) );
		// Standard SQL only (CASE, COALESCE, ROUND), so it runs the same on MySQL and SQLite.
		// The "* 1.0" keeps SQLite from dividing whole numbers as integers. The outer SELECT makes the
		// money totals plain columns, so ORDER BY can sort by them in either direction through CASE.
		$accurateorbitab_items = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.* FROM (
					SELECT c.accurateorbitab_id, c.accurateorbitab_name, c.accurateorbitab_email,
						c.accurateorbitab_phone_code, c.accurateorbitab_phone, c.accurateorbitab_notes, c.accurateorbitab_created_at,
						(SELECT COUNT(*) FROM %i a WHERE a.accurateorbitab_customer_id = c.accurateorbitab_id AND a.accurateorbitab_status <> %s) AS accurateorbitab_appointments,
						(SELECT MAX(a.accurateorbitab_start_utc) FROM %i a WHERE a.accurateorbitab_customer_id = c.accurateorbitab_id AND a.accurateorbitab_status <> %s) AS accurateorbitab_recent_utc,
						COALESCE(m.accurateorbitab_spent, 0) AS accurateorbitab_spent,
						COALESCE(m.accurateorbitab_due, 0) AS accurateorbitab_due
					FROM %i c LEFT JOIN (
						SELECT x.accurateorbitab_customer_id, SUM(x.accurateorbitab_paid) AS accurateorbitab_spent,
							SUM(CASE WHEN x.accurateorbitab_owed > x.accurateorbitab_paid THEN x.accurateorbitab_owed - x.accurateorbitab_paid ELSE 0 END) AS accurateorbitab_due
						FROM (
							SELECT o.accurateorbitab_customer_id,
								CASE WHEN o.accurateorbitab_payment_status = %s THEN 0
									WHEN o.accurateorbitab_paid_amount IS NOT NULL THEN o.accurateorbitab_paid_amount
									WHEN o.accurateorbitab_payment_status = %s THEN o.accurateorbitab_total ELSE 0 END AS accurateorbitab_paid,
								CASE WHEN o.accurateorbitab_payment_status = %s OR o.accurateorbitab_status = %s THEN 0
									WHEN l.accurateorbitab_all_price > 0 THEN ROUND(o.accurateorbitab_total * 1.0 * l.accurateorbitab_live_price / l.accurateorbitab_all_price, 2)
									WHEN l.accurateorbitab_all_count > 0 THEN ROUND(o.accurateorbitab_total * 1.0 * l.accurateorbitab_live_count / l.accurateorbitab_all_count, 2)
									ELSE o.accurateorbitab_total END AS accurateorbitab_owed
							FROM %i o LEFT JOIN (
								SELECT i.accurateorbitab_order_id, SUM(i.accurateorbitab_price) AS accurateorbitab_all_price,
									SUM(CASE WHEN ap.accurateorbitab_status = %s THEN 0 ELSE i.accurateorbitab_price END) AS accurateorbitab_live_price,
									COUNT(*) AS accurateorbitab_all_count,
									SUM(CASE WHEN ap.accurateorbitab_status = %s THEN 0 ELSE 1 END) AS accurateorbitab_live_count
								FROM %i i LEFT JOIN %i ap ON ap.accurateorbitab_id = i.accurateorbitab_appointment_id
								GROUP BY i.accurateorbitab_order_id
							) l ON l.accurateorbitab_order_id = o.accurateorbitab_id
							WHERE o.accurateorbitab_status <> %s
						) x GROUP BY x.accurateorbitab_customer_id
					) m ON m.accurateorbitab_customer_id = c.accurateorbitab_id
					WHERE NOT ( EXISTS ( SELECT 1 FROM %i d WHERE d.accurateorbitab_customer_id = c.accurateorbitab_id AND d.accurateorbitab_status = %s ) AND NOT EXISTS ( SELECT 1 FROM %i e WHERE e.accurateorbitab_customer_id = c.accurateorbitab_id AND e.accurateorbitab_status <> %s ) )
					AND (%d = 0 OR c.accurateorbitab_name LIKE %s OR c.accurateorbitab_email LIKE %s OR c.accurateorbitab_phone LIKE %s)
				) r
				ORDER BY CASE WHEN %s = %s THEN r.%i END ASC, CASE WHEN %s = %s THEN r.%i END DESC, r.accurateorbitab_id DESC
				LIMIT %d OFFSET %d',
				$accurateorbitab_appointments,
				'draft',
				$accurateorbitab_appointments,
				'draft',
				$accurateorbitab_customers,
				'refunded',
				'paid',
				'refunded',
				'cancelled',
				$accurateorbitab_orders,
				'cancelled',
				'cancelled',
				$accurateorbitab_items_table,
				$accurateorbitab_appointments,
				'draft',
				$accurateorbitab_orders,
				'draft',
				$accurateorbitab_orders,
				'draft',
				$accurateorbitab_searching,
				$accurateorbitab_like,
				$accurateorbitab_like,
				$accurateorbitab_like,
				$accurateorbitab_direction,
				'asc',
				$accurateorbitab_sort,
				$accurateorbitab_direction,
				'desc',
				$accurateorbitab_sort,
				$accurateorbitab_per_page,
				$accurateorbitab_offset
			),
			ARRAY_A
		);
		$accurateorbitab_rows  = array();
		foreach ( is_array( $accurateorbitab_items ) ? $accurateorbitab_items : array() as $accurateorbitab_item ) {
			$accurateorbitab_stamp                          = $accurateorbitab_item['accurateorbitab_recent_utc'] ? strtotime( $accurateorbitab_item['accurateorbitab_recent_utc'] . ' UTC' ) : false;
			$accurateorbitab_item['accurateorbitab_recent'] = $accurateorbitab_stamp ? wp_date( 'F j, Y', $accurateorbitab_stamp ) : '';
			// SQLite returns loose types: money goes out as a two-decimal string.
			$accurateorbitab_item['accurateorbitab_appointments'] = (int) $accurateorbitab_item['accurateorbitab_appointments'];
			$accurateorbitab_item['accurateorbitab_spent']        = number_format( max( 0.0, round( (float) $accurateorbitab_item['accurateorbitab_spent'], 2 ) ), 2, '.', '' );
			$accurateorbitab_item['accurateorbitab_due']          = number_format( max( 0.0, round( (float) $accurateorbitab_item['accurateorbitab_due'], 2 ) ), 2, '.', '' );
			$accurateorbitab_rows[]                               = $accurateorbitab_item;
		}
		return array(
			'accurateorbitab_items' => $accurateorbitab_rows,
			'accurateorbitab_total' => $accurateorbitab_total,
		);
	}

	/**
	 * Read one customer row.
	 *
	 * @param int $accurateorbitab_id  id value.
	 * @return array|WP_Error Operation result.
	 */
	private static function accurateorbitab_row( int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_row = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_name, accurateorbitab_email, accurateorbitab_phone_code, accurateorbitab_phone, accurateorbitab_notes FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'customers' ), $accurateorbitab_id ), ARRAY_A );
		return is_array( $accurateorbitab_row ) ? $accurateorbitab_row : accurateorbitab_Validation::accurateorbitab_error( __( 'The customer could not be saved.', 'accurateorbit-appointment-booking' ) );
	}

	/**
	 * Validate the customers page profile.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @return array|WP_Error Operation result.
	 */
	private static function accurateorbitab_profile( array $accurateorbitab_input ) {
		$accurateorbitab_name  = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_name'] ?? '' ) );
		$accurateorbitab_email = sanitize_email( (string) ( $accurateorbitab_input['accurateorbitab_email'] ?? '' ) );
		$accurateorbitab_phone = preg_replace( '/\D+/', '', (string) ( $accurateorbitab_input['accurateorbitab_phone'] ?? '' ) );
		$accurateorbitab_code  = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_phone_code'] ?? '' ) );
		$accurateorbitab_notes = sanitize_textarea_field( (string) ( $accurateorbitab_input['accurateorbitab_notes'] ?? '' ) );
		if ( '' === $accurateorbitab_name || strlen( $accurateorbitab_name ) > 100 || ! is_email( $accurateorbitab_email ) || strlen( $accurateorbitab_email ) > 100 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a customer name and a valid email address, each up to 100 characters.', 'accurateorbit-appointment-booking' ) );
		}
		if ( strlen( $accurateorbitab_phone ) > 15 || ( '' !== $accurateorbitab_code && ! in_array( $accurateorbitab_code, self::accurateorbitab_codes(), true ) ) || ( '' !== $accurateorbitab_phone && '' === $accurateorbitab_code ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a phone number with a listed country code.', 'accurateorbit-appointment-booking' ) );
		}
		if ( strlen( $accurateorbitab_notes ) > 500 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Notes must be 500 characters or fewer.', 'accurateorbit-appointment-booking' ) );
		}
		return array(
			'accurateorbitab_name'       => $accurateorbitab_name,
			'accurateorbitab_email'      => $accurateorbitab_email,
			'accurateorbitab_phone_code' => '' === $accurateorbitab_phone ? '' : $accurateorbitab_code,
			'accurateorbitab_phone'      => $accurateorbitab_phone,
			'accurateorbitab_notes'      => $accurateorbitab_notes,
		);
	}

	/**
	 * Return the listed dialing codes.
	 *
	 * @return array Operation result.
	 */
	private static function accurateorbitab_codes(): array {
		$accurateorbitab_codes = array();
		foreach ( accurateorbitab_Validation::accurateorbitab_phone_codes() as $accurateorbitab_choice ) {
			$accurateorbitab_codes[] = $accurateorbitab_choice['accurateorbitab_code'];
		}
		return $accurateorbitab_codes;
	}

	/**
	 * Return the expected digit count for a dialing code.
	 *
	 * @param string $accurateorbitab_code  code value.
	 * @return int Operation result.
	 */
	private static function accurateorbitab_digit_limit( string $accurateorbitab_code ): int {
		foreach ( accurateorbitab_Validation::accurateorbitab_phone_codes() as $accurateorbitab_choice ) {
			if ( $accurateorbitab_choice['accurateorbitab_code'] === $accurateorbitab_code ) {
				return (int) $accurateorbitab_choice['accurateorbitab_digits'];
			}
		}
		return 0;
	}
}
