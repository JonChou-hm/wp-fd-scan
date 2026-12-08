<?php
/**
 * Appointment storage, overlap protection, and date-range reads.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Overlap checks require a transaction and a row lock.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Appointment_Repository {

	/**
	 * Bookings, locked times, services and staff pools read once while a month of days is listed.
	 *
	 * Null when no month is being listed: every slot list then reads its own day.
	 *
	 * @var array|null
	 */
	private static $accurateorbitab_month = null;

	/**
	 * Read every booking and locked time of a UTC range at once, for listing many days.
	 *
	 * Slot lists for days inside the range then filter these rows in PHP instead of querying the
	 * database for each day and staff member. Call accurateorbitab_month_end() when done. Saving a
	 * booking never uses these rows: it reads fresh ones inside its transaction.
	 *
	 * @param string $accurateorbitab_from UTC start, Y-m-d H:i:s.
	 * @param string $accurateorbitab_to   UTC end, Y-m-d H:i:s.
	 * @return void
	 */
	public static function accurateorbitab_month_begin( string $accurateorbitab_from, string $accurateorbitab_to ): void {
		self::$accurateorbitab_month = null;
		$accurateorbitab_rows        = self::accurateorbitab_fetch_busy( null, 0, $accurateorbitab_from, $accurateorbitab_to );
		$accurateorbitab_locks       = self::accurateorbitab_fetch_locks( $accurateorbitab_from, $accurateorbitab_to );
		if ( null === $accurateorbitab_rows || null === $accurateorbitab_locks ) {
			// A failed read lists each day on its own, as before.
			return;
		}
		self::$accurateorbitab_month = array(
			'accurateorbitab_from'     => $accurateorbitab_from,
			'accurateorbitab_to'       => $accurateorbitab_to,
			'accurateorbitab_rows'     => $accurateorbitab_rows,
			'accurateorbitab_locks'    => $accurateorbitab_locks,
			'accurateorbitab_services' => array(),
			'accurateorbitab_pools'    => array(),
		);
	}

	/**
	 * Forget the rows read by accurateorbitab_month_begin().
	 *
	 * @return void
	 */
	public static function accurateorbitab_month_end(): void {
		self::$accurateorbitab_month = null;
	}

	/**
	 * Read a service, once per month listing.
	 *
	 * @param int $accurateorbitab_service_id Service ID.
	 * @return array|WP_Error Service row.
	 */
	private static function accurateorbitab_month_service( int $accurateorbitab_service_id ) {
		if ( null === self::$accurateorbitab_month ) {
			return accurateorbitab_Service_Repository::accurateorbitab_service( $accurateorbitab_service_id );
		}
		if ( ! isset( self::$accurateorbitab_month['accurateorbitab_services'][ $accurateorbitab_service_id ] ) ) {
			self::$accurateorbitab_month['accurateorbitab_services'][ $accurateorbitab_service_id ] = accurateorbitab_Service_Repository::accurateorbitab_service( $accurateorbitab_service_id );
		}
		return self::$accurateorbitab_month['accurateorbitab_services'][ $accurateorbitab_service_id ];
	}

	/**
	 * Bookings (with their service's buffers) and locked times that touch a UTC range.
	 *
	 * Booking rows carry their ID, service, staff, the booked times (actual start and end) and
	 * the times widened by the booked service's buffers (start and end UTC). Locked-time rows
	 * carry only start and end, so they block outright.
	 *
	 * @param array  $accurateorbitab_scope   Filter switches from accurateorbitab_scope().
	 * @param int    $accurateorbitab_exclude Booking left out (being rescheduled), 0 for none.
	 * @param string $accurateorbitab_low     UTC range start, Y-m-d H:i:s.
	 * @param string $accurateorbitab_high    UTC range end, Y-m-d H:i:s.
	 * @param bool   $accurateorbitab_listing True while listing free times (the month rows may be used).
	 * @return array Busy rows: bookings first, then locked times.
	 */
	private static function accurateorbitab_busy_rows( array $accurateorbitab_scope, int $accurateorbitab_exclude, string $accurateorbitab_low, string $accurateorbitab_high, bool $accurateorbitab_listing ): array {
		$accurateorbitab_month = self::$accurateorbitab_month;
		if ( $accurateorbitab_listing && null !== $accurateorbitab_month && $accurateorbitab_low >= $accurateorbitab_month['accurateorbitab_from'] && $accurateorbitab_high <= $accurateorbitab_month['accurateorbitab_to'] ) {
			$accurateorbitab_rows  = $accurateorbitab_month['accurateorbitab_rows'];
			$accurateorbitab_locks = $accurateorbitab_month['accurateorbitab_locks'];
		} else {
			$accurateorbitab_rows  = self::accurateorbitab_fetch_busy( $accurateorbitab_scope, $accurateorbitab_exclude, $accurateorbitab_low, $accurateorbitab_high );
			$accurateorbitab_locks = self::accurateorbitab_fetch_locks( $accurateorbitab_low, $accurateorbitab_high );
		}
		$accurateorbitab_busy = array();
		foreach ( (array) $accurateorbitab_rows as $accurateorbitab_row ) {
			if ( ! self::accurateorbitab_in_scope( $accurateorbitab_row, $accurateorbitab_scope, $accurateorbitab_exclude ) ) {
				continue;
			}
			if ( $accurateorbitab_row['accurateorbitab_start_utc'] < $accurateorbitab_high && $accurateorbitab_row['accurateorbitab_end_utc'] > $accurateorbitab_low ) {
				$accurateorbitab_busy[] = $accurateorbitab_row;
			}
		}
		// Locked slots close the business for everyone.
		foreach ( (array) $accurateorbitab_locks as $accurateorbitab_lock ) {
			if ( $accurateorbitab_lock['accurateorbitab_start_utc'] < $accurateorbitab_high && $accurateorbitab_lock['accurateorbitab_end_utc'] > $accurateorbitab_low ) {
				$accurateorbitab_busy[] = $accurateorbitab_lock;
			}
		}
		return $accurateorbitab_busy;
	}

	/**
	 * Whether a booking row competes with the booking resource described by a scope.
	 *
	 * @param array $accurateorbitab_row     Booking row.
	 * @param array $accurateorbitab_scope   Filter switches from accurateorbitab_scope().
	 * @param int   $accurateorbitab_exclude Booking left out, 0 for none.
	 * @return bool True when the row counts.
	 */
	private static function accurateorbitab_in_scope( array $accurateorbitab_row, array $accurateorbitab_scope, int $accurateorbitab_exclude ): bool {
		$accurateorbitab_staff = (int) $accurateorbitab_row['accurateorbitab_staff_id'];
		if ( $accurateorbitab_scope['accurateorbitab_by_staff'] && 0 !== $accurateorbitab_staff && (int) $accurateorbitab_scope['accurateorbitab_staff_id'] !== $accurateorbitab_staff ) {
			return false;
		}
		if ( $accurateorbitab_scope['accurateorbitab_by_service'] && (int) $accurateorbitab_scope['accurateorbitab_service_id'] !== (int) $accurateorbitab_row['accurateorbitab_service_id'] ) {
			return false;
		}
		return (int) $accurateorbitab_row['accurateorbitab_id'] !== $accurateorbitab_exclude;
	}

	/**
	 * Read bookings that may touch a UTC range once their service's buffers are added.
	 *
	 * The buffers are added in PHP (no date math in SQL, so MySQL and SQLite read the same rows):
	 * the query widens the range by the largest buffers, then each row gets its own.
	 *
	 * @param array|null $accurateorbitab_scope   Filter switches from accurateorbitab_scope(), null for every booking.
	 * @param int        $accurateorbitab_exclude Booking left out, 0 for none.
	 * @param string     $accurateorbitab_low     UTC range start, Y-m-d H:i:s.
	 * @param string     $accurateorbitab_high    UTC range end, Y-m-d H:i:s.
	 * @return array|null Booking rows, null when the read failed.
	 */
	private static function accurateorbitab_fetch_busy( ?array $accurateorbitab_scope, int $accurateorbitab_exclude, string $accurateorbitab_low, string $accurateorbitab_high ): ?array {
		global $wpdb;
		$accurateorbitab_utc     = new DateTimeZone( 'UTC' );
		$accurateorbitab_margins = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT MAX(accurateorbitab_buffer_before) AS accurateorbitab_before, MAX(accurateorbitab_buffer_after) AS accurateorbitab_after FROM %i',
				accurateorbitab_Database::accurateorbitab_table( 'services' )
			),
			ARRAY_A
		);
		$accurateorbitab_before  = max( 0, (int) ( $accurateorbitab_margins['accurateorbitab_before'] ?? 0 ) );
		$accurateorbitab_after   = max( 0, (int) ( $accurateorbitab_margins['accurateorbitab_after'] ?? 0 ) );
		$accurateorbitab_until   = ( new DateTimeImmutable( $accurateorbitab_high, $accurateorbitab_utc ) )->modify( '+' . $accurateorbitab_before . ' minutes' )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_since   = ( new DateTimeImmutable( $accurateorbitab_low, $accurateorbitab_utc ) )->modify( '-' . $accurateorbitab_after . ' minutes' )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_scope   = $accurateorbitab_scope ?? array(
			'accurateorbitab_by_staff'   => 0,
			'accurateorbitab_staff_id'   => 0,
			'accurateorbitab_by_service' => 0,
			'accurateorbitab_service_id' => 0,
		);
		$accurateorbitab_rows    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.accurateorbitab_id, a.accurateorbitab_service_id, a.accurateorbitab_staff_id,'
				. ' a.accurateorbitab_start_utc, a.accurateorbitab_end_utc,'
				. ' s.accurateorbitab_buffer_before, s.accurateorbitab_buffer_after'
				. ' FROM %i a INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id'
				. ' WHERE (%d = 0 OR a.accurateorbitab_staff_id = %d OR a.accurateorbitab_staff_id = 0)'
				. ' AND (%d = 0 OR a.accurateorbitab_service_id = %d)'
				. ' AND a.accurateorbitab_id <> %d AND a.accurateorbitab_status <> %s'
				. ' AND a.accurateorbitab_start_utc < %s AND a.accurateorbitab_end_utc > %s'
				. ' ORDER BY a.accurateorbitab_id ASC',
				accurateorbitab_Database::accurateorbitab_table( 'appointments' ),
				accurateorbitab_Database::accurateorbitab_table( 'services' ),
				$accurateorbitab_scope['accurateorbitab_by_staff'],
				$accurateorbitab_scope['accurateorbitab_staff_id'],
				$accurateorbitab_scope['accurateorbitab_by_service'],
				$accurateorbitab_scope['accurateorbitab_service_id'],
				$accurateorbitab_exclude,
				'cancelled',
				$accurateorbitab_until,
				$accurateorbitab_since
			),
			ARRAY_A
		);
		if ( ! is_array( $accurateorbitab_rows ) ) {
			return null;
		}
		$accurateorbitab_busy = array();
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			$accurateorbitab_start  = new DateTimeImmutable( (string) $accurateorbitab_row['accurateorbitab_start_utc'], $accurateorbitab_utc );
			$accurateorbitab_end    = new DateTimeImmutable( (string) $accurateorbitab_row['accurateorbitab_end_utc'], $accurateorbitab_utc );
			$accurateorbitab_busy[] = array(
				'accurateorbitab_id'           => (string) $accurateorbitab_row['accurateorbitab_id'],
				'accurateorbitab_service_id'   => (string) $accurateorbitab_row['accurateorbitab_service_id'],
				'accurateorbitab_staff_id'     => (string) $accurateorbitab_row['accurateorbitab_staff_id'],
				'accurateorbitab_actual_start' => $accurateorbitab_start->format( 'Y-m-d H:i:s' ),
				'accurateorbitab_actual_end'   => $accurateorbitab_end->format( 'Y-m-d H:i:s' ),
				'accurateorbitab_start_utc'    => $accurateorbitab_start->modify( '-' . max( 0, (int) $accurateorbitab_row['accurateorbitab_buffer_before'] ) . ' minutes' )->format( 'Y-m-d H:i:s' ),
				'accurateorbitab_end_utc'      => $accurateorbitab_end->modify( '+' . max( 0, (int) $accurateorbitab_row['accurateorbitab_buffer_after'] ) . ' minutes' )->format( 'Y-m-d H:i:s' ),
			);
		}
		return $accurateorbitab_busy;
	}

	/**
	 * Read locked times that touch a UTC range.
	 *
	 * @param string $accurateorbitab_low  UTC range start, Y-m-d H:i:s.
	 * @param string $accurateorbitab_high UTC range end, Y-m-d H:i:s.
	 * @return array|null Locked-time rows (start and end only), null when the read failed.
	 */
	private static function accurateorbitab_fetch_locks( string $accurateorbitab_low, string $accurateorbitab_high ): ?array {
		global $wpdb;
		$accurateorbitab_locks = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT accurateorbitab_start_utc, accurateorbitab_end_utc FROM %i WHERE accurateorbitab_start_utc < %s AND accurateorbitab_end_utc > %s',
				accurateorbitab_Database::accurateorbitab_table( 'time_locks' ),
				$accurateorbitab_high,
				$accurateorbitab_low
			),
			ARRAY_A
		);
		return is_array( $accurateorbitab_locks ) ? $accurateorbitab_locks : null;
	}

	/**
	 * Delete an appointment and its dependent records atomically.
	 *
	 * @param int $accurateorbitab_id Appointment ID.
	 */
	public static function accurateorbitab_delete( int $accurateorbitab_id ) {
		global $wpdb;
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		$accurateorbitab_table  = accurateorbitab_Database::accurateorbitab_table( 'appointments' );
		$accurateorbitab_exists = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', $accurateorbitab_table, $accurateorbitab_id ) );
		if ( ! $accurateorbitab_exists ) {
			$wpdb->query( 'ROLLBACK' );
			return $wpdb->last_error ? accurateorbitab_Service_Repository::accurateorbitab_db_error() : new WP_Error( 'accurateorbitab_not_found', __( 'Appointment not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		foreach ( array( 'appointment_fields', 'notification_log' ) as $accurateorbitab_related ) {
			if ( false === $wpdb->delete( accurateorbitab_Database::accurateorbitab_table( $accurateorbitab_related ), array( 'accurateorbitab_appointment_id' => $accurateorbitab_id ), array( '%d' ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		// Remove the appointment's order line, and the order itself when no other appointment remains on it.
		$accurateorbitab_items = accurateorbitab_Database::accurateorbitab_table( 'order_items' );
		$accurateorbitab_order = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_order_id FROM %i WHERE accurateorbitab_appointment_id = %d FOR UPDATE', $accurateorbitab_items, $accurateorbitab_id ) );
		if ( $accurateorbitab_order ) {
			$accurateorbitab_removed = $wpdb->delete( $accurateorbitab_items, array( 'accurateorbitab_appointment_id' => $accurateorbitab_id ), array( '%d' ) );
			$accurateorbitab_left    = false === $accurateorbitab_removed ? false : $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_order_id = %d', $accurateorbitab_items, $accurateorbitab_order ) );
			if ( false === $accurateorbitab_removed || null === $accurateorbitab_left || false === $accurateorbitab_left || ( 0 === (int) $accurateorbitab_left && false === $wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'orders' ), array( 'accurateorbitab_id' => $accurateorbitab_order ), array( '%d' ) ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		if ( 1 !== $wpdb->delete( $accurateorbitab_table, array( 'accurateorbitab_id' => $accurateorbitab_id ), array( '%d' ) ) || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		/**
		 * Fires after an appointment is deleted.
		 *
		 * @param int $accurateorbitab_id Appointment ID.
		 */
		do_action( 'accurateorbitab_appointment_deleted', $accurateorbitab_id );
		return true;
	}

	/**
	 * Publish a draft order: its appointments get the usual status of a new booking, and the emails
	 * and accurateorbitab_appointment_saved of a new booking follow.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return bool Whether the order was a draft and is now published.
	 */
	public static function accurateorbitab_publish_draft( int $accurateorbitab_order_id ): bool {
		global $wpdb;
		$accurateorbitab_orders = accurateorbitab_Database::accurateorbitab_table( 'orders' );
		$accurateorbitab_order  = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_status, accurateorbitab_payment_status FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_orders, $accurateorbitab_order_id ), ARRAY_A );
		if ( ! is_array( $accurateorbitab_order ) || 'draft' !== $accurateorbitab_order['accurateorbitab_status'] ) {
			return false;
		}
		$accurateorbitab_ids         = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT i.accurateorbitab_appointment_id FROM %i i INNER JOIN %i a ON a.accurateorbitab_id = i.accurateorbitab_appointment_id WHERE i.accurateorbitab_order_id = %d AND a.accurateorbitab_status = %s ORDER BY i.accurateorbitab_id', accurateorbitab_Database::accurateorbitab_table( 'order_items' ), accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_order_id, 'draft' ) ) );
		$accurateorbitab_preferences = array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), get_option( 'ACCURATEORBITAB_settings', array() ) );
		$accurateorbitab_status      = in_array( $accurateorbitab_preferences['accurateorbitab_default_status'], self::accurateorbitab_statuses(), true ) ? $accurateorbitab_preferences['accurateorbitab_default_status'] : 'pending';
		$accurateorbitab_paid        = in_array( $accurateorbitab_order['accurateorbitab_payment_status'], array( 'paid', 'partial' ), true );
		if ( 'pending' === $accurateorbitab_status && $accurateorbitab_paid ) {
			$accurateorbitab_status = 'confirmed';
		}
		// Only one request publishes: the order leaves the draft status first.
		$accurateorbitab_claimed = $wpdb->update(
			$accurateorbitab_orders,
			array(
				'accurateorbitab_status'     => accurateorbitab_Order_Repository::accurateorbitab_status_for_payment( (string) $accurateorbitab_order['accurateorbitab_payment_status'], 'pending' ),
				'accurateorbitab_created_at' => current_time( 'mysql', true ),
				'accurateorbitab_updated_at' => current_time( 'mysql', true ),
			),
			array(
				'accurateorbitab_id'     => $accurateorbitab_order_id,
				'accurateorbitab_status' => 'draft',
			)
		);
		if ( 1 !== $accurateorbitab_claimed ) {
			return false;
		}
		$accurateorbitab_rows = array();
		foreach ( $accurateorbitab_ids as $accurateorbitab_id ) {
			$wpdb->update(
				accurateorbitab_Database::accurateorbitab_table( 'appointments' ),
				array(
					'accurateorbitab_status'     => $accurateorbitab_status,
					'accurateorbitab_created_at' => current_time( 'mysql', true ),
				),
				array(
					'accurateorbitab_id'     => $accurateorbitab_id,
					'accurateorbitab_status' => 'draft',
				)
			);
			$accurateorbitab_row = self::accurateorbitab_get( $accurateorbitab_id );
			if ( is_array( $accurateorbitab_row ) ) {
				$accurateorbitab_rows[] = $accurateorbitab_row;
			}
		}
		if ( ! $accurateorbitab_rows ) {
			return true;
		}
		/**
		 * Filters whether an extension already sent the emails and ran accurateorbitab_appointment_saved
		 * for the appointments of a published draft (for example for several booked together).
		 *
		 * @param bool    $accurateorbitab_done Whether the work is done.
		 * @param array[] $accurateorbitab_rows Published appointments.
		 */
		if ( apply_filters( 'accurateorbitab_published_draft_done', false, $accurateorbitab_rows ) ) {
			return true;
		}
		$accurateorbitab_first = $accurateorbitab_rows[0];
		$accurateorbitab_user  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_user_id FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), (int) $accurateorbitab_first['accurateorbitab_id'] ) );
		if ( ! empty( $accurateorbitab_preferences['accurateorbitab_create_customer_user'] ) && 0 === $accurateorbitab_user ) {
			accurateorbitab_Customer_Repository::accurateorbitab_create_booking_account( $accurateorbitab_first );
		}
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			accurateorbitab_Notification_Repository::accurateorbitab_after_save( $accurateorbitab_row, array() );
			/** This action is documented in accurateorbitab_save(). */
			do_action( 'accurateorbitab_appointment_saved', $accurateorbitab_row, array() );
		}
		return true;
	}

	/**
	 * Delete a draft order that was never published, with its appointments, and its customer when the
	 * draft was all they had. Its time is offered again.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return bool Whether the draft was deleted.
	 */
	public static function accurateorbitab_delete_draft( int $accurateorbitab_order_id ): bool {
		global $wpdb;
		$accurateorbitab_order = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_status, accurateorbitab_customer_id, accurateorbitab_created_at FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_order_id ), ARRAY_A );
		if ( ! is_array( $accurateorbitab_order ) || 'draft' !== $accurateorbitab_order['accurateorbitab_status'] ) {
			return false;
		}
		$accurateorbitab_lock = self::accurateorbitab_booking_lock();
		if ( is_wp_error( $accurateorbitab_lock ) ) {
			return false;
		}
		try {
			// Published meanwhile: keep it.
			if ( 'draft' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_status FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_order_id ) ) ) {
				return false;
			}
			$accurateorbitab_deleted = accurateorbitab_Order_Repository::accurateorbitab_delete( $accurateorbitab_order_id );
		} finally {
			self::accurateorbitab_booking_unlock();
		}
		if ( is_wp_error( $accurateorbitab_deleted ) ) {
			return false;
		}
		// The customer record the draft created goes too, unless it has other bookings by now.
		$accurateorbitab_customer = (int) $accurateorbitab_order['accurateorbitab_customer_id'];
		$accurateorbitab_since    = gmdate( 'Y-m-d H:i:s', (int) strtotime( $accurateorbitab_order['accurateorbitab_created_at'] . ' UTC' ) - MINUTE_IN_SECONDS );
		$accurateorbitab_new      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d AND accurateorbitab_created_at >= %s', accurateorbitab_Database::accurateorbitab_table( 'customers' ), $accurateorbitab_customer, $accurateorbitab_since ) );
		$accurateorbitab_orders   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_customer_id = %d', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_customer ) );
		if ( $accurateorbitab_new > 0 && 0 === $accurateorbitab_orders ) {
			accurateorbitab_Customer_Repository::accurateorbitab_delete( $accurateorbitab_customer );
		}
		return true;
	}

	/**
	 * Statuses an appointment can hold.
	 *
	 * @return string[] Operation result.
	 */
	public static function accurateorbitab_statuses(): array {
		return array( 'pending', 'confirmed', 'completed', 'cancelled', 'no_show' );
	}

	/**
	 * Read one appointment with its customer, service, and answers.
	 *
	 * @param int $accurateorbitab_id  id value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_get( int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT a.accurateorbitab_id, a.accurateorbitab_customer_id, a.accurateorbitab_service_id, a.accurateorbitab_staff_id, a.accurateorbitab_start_utc, a.accurateorbitab_end_utc, a.accurateorbitab_duration_minutes, a.accurateorbitab_all_day, a.accurateorbitab_status, a.accurateorbitab_payment_gateway, a.accurateorbitab_payment_status, a.accurateorbitab_price, a.accurateorbitab_note, c.accurateorbitab_name AS accurateorbitab_customer_name, c.accurateorbitab_email, c.accurateorbitab_phone, s.accurateorbitab_name AS accurateorbitab_service_name, st.accurateorbitab_name AS accurateorbitab_staff_name FROM %i a INNER JOIN %i c ON c.accurateorbitab_id = a.accurateorbitab_customer_id INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id LEFT JOIN %i st ON st.accurateorbitab_id = a.accurateorbitab_staff_id WHERE a.accurateorbitab_id = %d',
				accurateorbitab_Database::accurateorbitab_table( 'appointments' ),
				accurateorbitab_Database::accurateorbitab_table( 'customers' ),
				accurateorbitab_Database::accurateorbitab_table( 'services' ),
				accurateorbitab_Database::accurateorbitab_table( 'staff' ),
				$accurateorbitab_id
			),
			ARRAY_A
		);
		if ( ! $accurateorbitab_row ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That appointment was not found.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_row['accurateorbitab_start_local'] = self::accurateorbitab_local( $accurateorbitab_row['accurateorbitab_start_utc'] );
		$accurateorbitab_row['accurateorbitab_end_local']   = self::accurateorbitab_local( $accurateorbitab_row['accurateorbitab_end_utc'] );
		$accurateorbitab_row                                = self::accurateorbitab_day_fields( $accurateorbitab_row );
		$accurateorbitab_answers                            = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_field_id, accurateorbitab_value FROM %i WHERE accurateorbitab_appointment_id = %d', accurateorbitab_Database::accurateorbitab_table( 'appointment_fields' ), $accurateorbitab_id ), ARRAY_A );
		$accurateorbitab_row['accurateorbitab_fields']      = is_array( $accurateorbitab_answers ) ? $accurateorbitab_answers : array();
		$accurateorbitab_row['accurateorbitab_order_id']    = accurateorbitab_Order_Repository::accurateorbitab_for_appointment( $accurateorbitab_id );
		return (array) apply_filters( 'accurateorbitab_appointment_record', $accurateorbitab_row );
	}

	/**
	 * Return one filtered page. Calendar reads pass a date range and a page cap.
	 *
	 * @param array $accurateorbitab_query  query value.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_list( array $accurateorbitab_query ): array {
		global $wpdb;
		$accurateorbitab_per_page = min( 100, max( 1, (int) ( $accurateorbitab_query['accurateorbitab_per_page'] ?? 20 ) ) );
		$accurateorbitab_offset   = ( max( 1, (int) ( $accurateorbitab_query['accurateorbitab_page'] ?? 1 ) ) - 1 ) * $accurateorbitab_per_page;
		$accurateorbitab_status   = (string) ( $accurateorbitab_query['accurateorbitab_status'] ?? 'all' );
		if ( '' === $accurateorbitab_status ) {
			$accurateorbitab_status = 'all';
		}
		if ( 'all' !== $accurateorbitab_status && ! in_array( $accurateorbitab_status, self::accurateorbitab_statuses(), true ) ) {
			return array(
				'accurateorbitab_items' => array(),
				'accurateorbitab_total' => 0,
			);
		}
		$accurateorbitab_search = sanitize_text_field( (string) ( $accurateorbitab_query['accurateorbitab_search'] ?? '' ) );
		$accurateorbitab_like   = '%' . $wpdb->esc_like( $accurateorbitab_search ) . '%';
		$accurateorbitab_from   = '1970-01-01 00:00:00';
		$accurateorbitab_to     = '9999-12-31 00:00:00';
		if ( ! empty( $accurateorbitab_query['accurateorbitab_from'] ) ) {
			$accurateorbitab_bound = self::accurateorbitab_bound( (string) $accurateorbitab_query['accurateorbitab_from'], false );
			if ( is_wp_error( $accurateorbitab_bound ) ) {
				return array(
					'accurateorbitab_items' => array(),
					'accurateorbitab_total' => 0,
				);
			}
			$accurateorbitab_from = $accurateorbitab_bound;
		}
		if ( ! empty( $accurateorbitab_query['accurateorbitab_to'] ) ) {
			$accurateorbitab_bound = self::accurateorbitab_bound( (string) $accurateorbitab_query['accurateorbitab_to'], true );
			if ( is_wp_error( $accurateorbitab_bound ) ) {
				return array(
					'accurateorbitab_items' => array(),
					'accurateorbitab_total' => 0,
				);
			}
			$accurateorbitab_to = $accurateorbitab_bound;
		}
		$accurateorbitab_appointments = accurateorbitab_Database::accurateorbitab_table( 'appointments' );
		$accurateorbitab_customers    = accurateorbitab_Database::accurateorbitab_table( 'customers' );
		$accurateorbitab_services     = accurateorbitab_Database::accurateorbitab_table( 'services' );
		$accurateorbitab_staff_table  = accurateorbitab_Database::accurateorbitab_table( 'staff' );
		$accurateorbitab_service_id   = max( 0, (int) ( $accurateorbitab_query['accurateorbitab_service_id'] ?? 0 ) );
		$accurateorbitab_staff_id     = max( 0, (int) ( $accurateorbitab_query['accurateorbitab_staff_id'] ?? 0 ) );
		$accurateorbitab_searching    = '' === $accurateorbitab_search ? 0 : 1;
		$accurateorbitab_count        = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i a INNER JOIN %i c ON c.accurateorbitab_id = a.accurateorbitab_customer_id INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id LEFT JOIN %i st ON st.accurateorbitab_id = a.accurateorbitab_staff_id WHERE a.accurateorbitab_status <> \'draft\' AND (%s = %s OR a.accurateorbitab_status = %s) AND (%d = 0 OR c.accurateorbitab_name LIKE %s OR c.accurateorbitab_email LIKE %s OR c.accurateorbitab_phone LIKE %s) AND (%d = 0 OR a.accurateorbitab_service_id = %d) AND (%d = 0 OR a.accurateorbitab_staff_id = %d) AND a.accurateorbitab_start_utc >= %s AND a.accurateorbitab_start_utc < %s', $accurateorbitab_appointments, $accurateorbitab_customers, $accurateorbitab_services, $accurateorbitab_staff_table, $accurateorbitab_status, 'all', $accurateorbitab_status, $accurateorbitab_searching, $accurateorbitab_like, $accurateorbitab_like, $accurateorbitab_like, $accurateorbitab_service_id, $accurateorbitab_service_id, $accurateorbitab_staff_id, $accurateorbitab_staff_id, $accurateorbitab_from, $accurateorbitab_to ) );
		$accurateorbitab_rows         = $wpdb->get_results( $wpdb->prepare( 'SELECT a.accurateorbitab_id, a.accurateorbitab_service_id, a.accurateorbitab_staff_id, a.accurateorbitab_start_utc, a.accurateorbitab_end_utc, a.accurateorbitab_duration_minutes, a.accurateorbitab_all_day, a.accurateorbitab_status, a.accurateorbitab_payment_gateway, a.accurateorbitab_payment_status, a.accurateorbitab_price, a.accurateorbitab_note, c.accurateorbitab_name AS accurateorbitab_customer_name, c.accurateorbitab_email, c.accurateorbitab_phone, s.accurateorbitab_name AS accurateorbitab_service_name, st.accurateorbitab_name AS accurateorbitab_staff_name FROM %i a INNER JOIN %i c ON c.accurateorbitab_id = a.accurateorbitab_customer_id INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id LEFT JOIN %i st ON st.accurateorbitab_id = a.accurateorbitab_staff_id WHERE a.accurateorbitab_status <> \'draft\' AND (%s = %s OR a.accurateorbitab_status = %s) AND (%d = 0 OR c.accurateorbitab_name LIKE %s OR c.accurateorbitab_email LIKE %s OR c.accurateorbitab_phone LIKE %s) AND (%d = 0 OR a.accurateorbitab_service_id = %d) AND (%d = 0 OR a.accurateorbitab_staff_id = %d) AND a.accurateorbitab_start_utc >= %s AND a.accurateorbitab_start_utc < %s ORDER BY a.accurateorbitab_created_at DESC, a.accurateorbitab_id DESC LIMIT %d OFFSET %d', $accurateorbitab_appointments, $accurateorbitab_customers, $accurateorbitab_services, $accurateorbitab_staff_table, $accurateorbitab_status, 'all', $accurateorbitab_status, $accurateorbitab_searching, $accurateorbitab_like, $accurateorbitab_like, $accurateorbitab_like, $accurateorbitab_service_id, $accurateorbitab_service_id, $accurateorbitab_staff_id, $accurateorbitab_staff_id, $accurateorbitab_from, $accurateorbitab_to, $accurateorbitab_per_page, $accurateorbitab_offset ), ARRAY_A );
		$accurateorbitab_items        = array();
		foreach ( is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array() as $accurateorbitab_row ) {
			$accurateorbitab_row['accurateorbitab_start_local'] = self::accurateorbitab_local( $accurateorbitab_row['accurateorbitab_start_utc'] );
			$accurateorbitab_row['accurateorbitab_end_local']   = self::accurateorbitab_local( $accurateorbitab_row['accurateorbitab_end_utc'] );
			$accurateorbitab_row                                = self::accurateorbitab_day_fields( $accurateorbitab_row );
			$accurateorbitab_items[]                            = $accurateorbitab_row;
		}
		return array(
			'accurateorbitab_items' => $accurateorbitab_items,
			'accurateorbitab_total' => $accurateorbitab_count,
		);
	}

	/**
	 * Count services and appointment groups without loading appointment rows.
	 *
	 * @param string $accurateorbitab_range         range value.
	 * @param string $accurateorbitab_custom_start  custom start value.
	 * @param string $accurateorbitab_custom_end    custom end value.
	 * @return array|WP_Error Operation result.
	 */
	public static function accurateorbitab_summary( string $accurateorbitab_range = 'all_time', string $accurateorbitab_custom_start = '', string $accurateorbitab_custom_end = '' ) {
		global $wpdb;
		$accurateorbitab_zone  = wp_timezone();
		$accurateorbitab_today = new DateTimeImmutable( 'today', $accurateorbitab_zone );
		$accurateorbitab_start = $accurateorbitab_today->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_next  = $accurateorbitab_today->modify( '+1 day' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_now   = current_time( 'mysql', true );
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'appointments' );
		$accurateorbitab_span  = self::accurateorbitab_range_bounds( $accurateorbitab_range, $accurateorbitab_custom_start, $accurateorbitab_custom_end );
		if ( is_wp_error( $accurateorbitab_span ) ) {
			return $accurateorbitab_span;
		}
		list( $accurateorbitab_from, $accurateorbitab_to, $accurateorbitab_range_label ) = $accurateorbitab_span;
		$accurateorbitab_counts = array();
		foreach ( self::accurateorbitab_statuses() as $accurateorbitab_status ) {
			$accurateorbitab_counts[ $accurateorbitab_status ] = self::accurateorbitab_count( $accurateorbitab_status, $accurateorbitab_from, $accurateorbitab_to );
		}
		$accurateorbitab_paid              = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_payment_status IN (%s, %s) AND accurateorbitab_start_utc >= %s AND accurateorbitab_start_utc < %s', $accurateorbitab_table, 'paid', 'partial', $accurateorbitab_from, $accurateorbitab_to ) );
		$accurateorbitab_unpaid            = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_payment_status = %s AND accurateorbitab_status NOT IN (%s, %s, \'draft\') AND accurateorbitab_start_utc >= %s AND accurateorbitab_start_utc < %s', $accurateorbitab_table, 'pending', 'cancelled', 'no_show', $accurateorbitab_from, $accurateorbitab_to ) );
		$accurateorbitab_attention_pending = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_status = %s', $accurateorbitab_table, 'pending' ) );
		$accurateorbitab_attention_unpaid  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_payment_status = %s AND accurateorbitab_status NOT IN (%s, %s, \'draft\')', $accurateorbitab_table, 'pending', 'cancelled', 'no_show' ) );
		$accurateorbitab_attention_total   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_status = %s OR ( accurateorbitab_payment_status = %s AND accurateorbitab_status NOT IN (%s, %s, \'draft\') )', $accurateorbitab_table, 'pending', 'pending', 'cancelled', 'no_show' ) );
		return array(
			'accurateorbitab_services'          => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_status <> %s', accurateorbitab_Database::accurateorbitab_table( 'services' ), 'archived' ) ),
			'accurateorbitab_today'             => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_status <> \'draft\' AND accurateorbitab_start_utc >= %s AND accurateorbitab_start_utc < %s', $accurateorbitab_table, $accurateorbitab_start, $accurateorbitab_next ) ),
			'accurateorbitab_upcoming'          => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_start_utc >= %s AND accurateorbitab_status IN (%s, %s)', $accurateorbitab_table, $accurateorbitab_now, 'pending', 'confirmed' ) ),
			'accurateorbitab_cancelled'         => $accurateorbitab_counts['cancelled'],
			'accurateorbitab_range'             => $accurateorbitab_range,
			'accurateorbitab_range_label'       => $accurateorbitab_range_label,
			'accurateorbitab_total'             => self::accurateorbitab_count( 'all', $accurateorbitab_from, $accurateorbitab_to ),
			'accurateorbitab_pending'           => $accurateorbitab_counts['pending'],
			'accurateorbitab_confirmed'         => $accurateorbitab_counts['confirmed'],
			'accurateorbitab_completed'         => $accurateorbitab_counts['completed'],
			'accurateorbitab_no_show'           => $accurateorbitab_counts['no_show'],
			'accurateorbitab_paid'              => $accurateorbitab_paid,
			'accurateorbitab_unpaid'            => $accurateorbitab_unpaid,
			'accurateorbitab_attention_pending' => $accurateorbitab_attention_pending,
			'accurateorbitab_attention_unpaid'  => $accurateorbitab_attention_unpaid,
			'accurateorbitab_attention_total'   => $accurateorbitab_attention_total,
			'accurateorbitab_schedule'          => self::accurateorbitab_preview( 'any', $accurateorbitab_start, $accurateorbitab_next ),
			'accurateorbitab_upcoming_items'    => self::accurateorbitab_preview( 'open', $accurateorbitab_now, '9999-12-31 00:00:00' ),
			'accurateorbitab_attention'         => self::accurateorbitab_preview( 'attention', '1970-01-01 00:00:00', '9999-12-31 00:00:00' ),
			'accurateorbitab_top_services'      => self::accurateorbitab_top_services( $accurateorbitab_from, $accurateorbitab_to ),
			'accurateorbitab_agents'            => self::accurateorbitab_agents( $accurateorbitab_start, $accurateorbitab_next ),
		);
	}

	/**
	 * Build open slots for one service on one WordPress-local date.
	 *
	 * With the Staff addon, staff 0 means "Any available": the result is every time at least one
	 * eligible member can take, and each slot lists the members free then. A named member who is
	 * not eligible for the service gets no times. Without the addon the staff ID is ignored.
	 *
	 * @param int    $accurateorbitab_service_id  service id value.
	 * @param string $accurateorbitab_date        date value.
	 * @param int    $accurateorbitab_staff_id    staff id value, 0 for any.
	 * @param int    $accurateorbitab_exclude_id Owned appointment omitted for rescheduling.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_slots( int $accurateorbitab_service_id, string $accurateorbitab_date, int $accurateorbitab_staff_id = 0, int $accurateorbitab_exclude_id = 0 ) {
		$accurateorbitab_result = self::accurateorbitab_slots_merged( $accurateorbitab_service_id, $accurateorbitab_date, $accurateorbitab_staff_id, $accurateorbitab_exclude_id );
		if ( is_wp_error( $accurateorbitab_result ) ) {
			return $accurateorbitab_result;
		}
		/**
		 * Filters the open slots of one service on one date, for the booking form and the admin.
		 *
		 * Extensions may add their own keys to each slot (for example a price); keep
		 * accurateorbitab_start and accurateorbitab_staff_ids unchanged.
		 *
		 * @param array  $accurateorbitab_result     Slots: array( 'accurateorbitab_slots' => array of slots ).
		 * @param int    $accurateorbitab_service_id Service ID.
		 * @param string $accurateorbitab_date       WordPress-local date, Y-m-d.
		 * @param int    $accurateorbitab_staff_id   Requested staff ID, 0 for any.
		 */
		return (array) apply_filters( 'accurateorbitab_available_slots', $accurateorbitab_result, $accurateorbitab_service_id, $accurateorbitab_date, $accurateorbitab_staff_id );
	}

	/**
	 * Build open slots for one service on one date, merged across the eligible staff.
	 *
	 * @param int    $accurateorbitab_service_id  service id value.
	 * @param string $accurateorbitab_date        date value.
	 * @param int    $accurateorbitab_staff_id    staff id value, 0 for any.
	 * @param int    $accurateorbitab_exclude_id Owned appointment omitted for rescheduling.
	 * @return mixed Operation result.
	 */
	private static function accurateorbitab_slots_merged( int $accurateorbitab_service_id, string $accurateorbitab_date, int $accurateorbitab_staff_id, int $accurateorbitab_exclude_id ) {
		if ( ! accurateorbitab_Addons::accurateorbitab_staff_enabled() ) {
			return self::accurateorbitab_slots_for( $accurateorbitab_service_id, $accurateorbitab_date, 0, $accurateorbitab_exclude_id );
		}
		if ( null !== self::$accurateorbitab_month && isset( self::$accurateorbitab_month['accurateorbitab_pools'][ $accurateorbitab_service_id ] ) ) {
			$accurateorbitab_pool = self::$accurateorbitab_month['accurateorbitab_pools'][ $accurateorbitab_service_id ];
		} else {
			$accurateorbitab_pool = accurateorbitab_Staff_Repository::accurateorbitab_pool( $accurateorbitab_service_id );
			if ( null !== self::$accurateorbitab_month ) {
				self::$accurateorbitab_month['accurateorbitab_pools'][ $accurateorbitab_service_id ] = $accurateorbitab_pool;
			}
		}
		if ( $accurateorbitab_staff_id > 0 ) {
			$accurateorbitab_pool = in_array( $accurateorbitab_staff_id, $accurateorbitab_pool, true ) ? array( $accurateorbitab_staff_id ) : array();
		} else {
			// List each time's free staff in round-robin order, so the first ID is the member "Any available" would assign now.
			$accurateorbitab_pool = accurateorbitab_Staff_Repository::accurateorbitab_rotation( $accurateorbitab_service_id, $accurateorbitab_pool );
		}
		$accurateorbitab_merged = array();
		$accurateorbitab_total  = 0;
		foreach ( $accurateorbitab_pool as $accurateorbitab_member ) {
			$accurateorbitab_result = self::accurateorbitab_slots_for( $accurateorbitab_service_id, $accurateorbitab_date, $accurateorbitab_member, $accurateorbitab_exclude_id );
			if ( is_wp_error( $accurateorbitab_result ) ) {
				return $accurateorbitab_result;
			}
			// The member with the most start times sets how many the day can offer.
			$accurateorbitab_total = max( $accurateorbitab_total, (int) ( $accurateorbitab_result['accurateorbitab_total'] ?? 0 ) );
			foreach ( $accurateorbitab_result['accurateorbitab_slots'] as $accurateorbitab_slot ) {
				$accurateorbitab_key = $accurateorbitab_slot['accurateorbitab_start'];
				if ( ! isset( $accurateorbitab_merged[ $accurateorbitab_key ] ) ) {
					$accurateorbitab_merged[ $accurateorbitab_key ]                              = $accurateorbitab_slot;
					$accurateorbitab_merged[ $accurateorbitab_key ]['accurateorbitab_staff_ids'] = array();
				}
				$accurateorbitab_merged[ $accurateorbitab_key ]['accurateorbitab_staff_ids'][] = $accurateorbitab_member;
			}
		}
		if ( array() === $accurateorbitab_pool ) {
			// Still report an invalid service or date instead of an empty day.
			$accurateorbitab_check = self::accurateorbitab_slots_for( $accurateorbitab_service_id, $accurateorbitab_date, 0, $accurateorbitab_exclude_id );
			if ( is_wp_error( $accurateorbitab_check ) ) {
				return $accurateorbitab_check;
			}
		}
		ksort( $accurateorbitab_merged );
		return array(
			'accurateorbitab_slots' => array_values( $accurateorbitab_merged ),
			'accurateorbitab_total' => max( $accurateorbitab_total, count( $accurateorbitab_merged ) ),
		);
	}

	/**
	 * List free start times for one booking resource: a staff member, or none (0).
	 *
	 * @param int        $accurateorbitab_service_id  service id value.
	 * @param string     $accurateorbitab_date        date value.
	 * @param int        $accurateorbitab_staff_id    staff id value, 0 for a booking without staff.
	 * @param int        $accurateorbitab_exclude_id Owned appointment omitted for rescheduling.
	 * @param array|null $accurateorbitab_input Booking being saved, null while listing times.
	 * @return mixed Operation result.
	 */
	private static function accurateorbitab_slots_for( int $accurateorbitab_service_id, string $accurateorbitab_date, int $accurateorbitab_staff_id, int $accurateorbitab_exclude_id, ?array $accurateorbitab_input = null ) {
		// Only listing free times may use the month read in memory; a booking save reads fresh rows.
		$accurateorbitab_listing = null === $accurateorbitab_input;
		if ( null === $accurateorbitab_input ) {
			/**
			 * Filters the booking data free times are listed for, when no booking is being saved.
			 *
			 * Return an input array (with accurateorbitab_extensions) to list times as for that booking,
			 * for example while an extension prices one appointment of several; null reads the request.
			 *
			 * @param array|null $accurateorbitab_input      Null.
			 * @param int        $accurateorbitab_service_id Service ID.
			 * @param string     $accurateorbitab_date       WordPress-local date, Y-m-d.
			 * @param int        $accurateorbitab_staff_id   Staff ID, 0 for none.
			 */
			$accurateorbitab_listed = apply_filters( 'accurateorbitab_listing_input', null, $accurateorbitab_service_id, $accurateorbitab_date, $accurateorbitab_staff_id );
			$accurateorbitab_input  = is_array( $accurateorbitab_listed ) ? $accurateorbitab_listed : null;
		}
		$accurateorbitab_service = $accurateorbitab_listing ? self::accurateorbitab_month_service( $accurateorbitab_service_id ) : accurateorbitab_Service_Repository::accurateorbitab_service( $accurateorbitab_service_id );
		if ( is_wp_error( $accurateorbitab_service ) || 'active' !== $accurateorbitab_service['accurateorbitab_status'] ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose an active service.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_day = DateTimeImmutable::createFromFormat( '!Y-m-d', $accurateorbitab_date, wp_timezone() );
		if ( ! $accurateorbitab_day || $accurateorbitab_day->format( 'Y-m-d' ) !== $accurateorbitab_date ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a valid date.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( accurateorbitab_Service_Repository::accurateorbitab_is_day_service( $accurateorbitab_service ) ) {
			// Day services are booked by whole days: one "All day" choice per date instead of start times.
			return self::accurateorbitab_day_slots( $accurateorbitab_service, $accurateorbitab_date, $accurateorbitab_staff_id, $accurateorbitab_exclude_id, $accurateorbitab_input, $accurateorbitab_listing, is_array( $accurateorbitab_settings ) ? $accurateorbitab_settings : array() );
		}
		$accurateorbitab_length   = accurateorbitab_Service_Repository::accurateorbitab_service_minutes( $accurateorbitab_service );
		$accurateorbitab_own_step = (int) $accurateorbitab_service['accurateorbitab_slot_step'];
		$accurateorbitab_shared   = (int) ( is_array( $accurateorbitab_settings ) ? ( $accurateorbitab_settings['accurateorbitab_slot_step'] ?? 0 ) : 0 );
		$accurateorbitab_step     = $accurateorbitab_own_step > 0 ? $accurateorbitab_own_step : $accurateorbitab_shared;
		/**
		 * Filters how many minutes a booking of the service takes, before buffers.
		 *
		 * Runs when free times are listed (input null: read the request yourself), when a customer's
		 * time is checked against those times on save, and when a new booking is saved (input set).
		 * Extensions add time, for example for chosen extras.
		 * Without a set slot interval, times are listed every booking length, so the longer
		 * length also sets the step.
		 *
		 * @param int        $accurateorbitab_length  Service duration in minutes.
		 * @param array      $accurateorbitab_service Service row.
		 * @param array|null $accurateorbitab_input   Booking input, or null while listing times.
		 * @param array      $accurateorbitab_context accurateorbitab_staff_id and accurateorbitab_exclude_id
		 *                                            (booking being rescheduled, 0 for none).
		 */
		$accurateorbitab_length = max(
			1,
			(int) apply_filters(
				'accurateorbitab_booking_minutes',
				$accurateorbitab_length,
				$accurateorbitab_service,
				$accurateorbitab_input,
				array(
					'accurateorbitab_staff_id'   => $accurateorbitab_staff_id,
					'accurateorbitab_exclude_id' => $accurateorbitab_exclude_id,
				)
			)
		);
		// No slot interval set for the service or the site: one booking length apart.
		if ( $accurateorbitab_step < 5 ) {
			$accurateorbitab_step = max( 1, $accurateorbitab_length );
		}
		$accurateorbitab_before = (int) $accurateorbitab_service['accurateorbitab_buffer_before'];
		$accurateorbitab_after  = (int) $accurateorbitab_service['accurateorbitab_buffer_after'];
		$accurateorbitab_shift  = accurateorbitab_Shifts::accurateorbitab_for_local_day( $accurateorbitab_day, $accurateorbitab_service_id, $accurateorbitab_staff_id );
		if ( ! $accurateorbitab_shift['accurateorbitab_working'] ) {
			return array( 'accurateorbitab_slots' => array() );
		}
		$accurateorbitab_window = accurateorbitab_Shifts::accurateorbitab_window( $accurateorbitab_day, $accurateorbitab_shift );
		$accurateorbitab_open   = $accurateorbitab_window['accurateorbitab_open'];
		$accurateorbitab_close  = $accurateorbitab_window['accurateorbitab_close'];
		$accurateorbitab_scope  = self::accurateorbitab_scope( $accurateorbitab_staff_id, $accurateorbitab_service_id );
		$accurateorbitab_low    = $accurateorbitab_open->modify( '-' . $accurateorbitab_before . ' minutes' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_high   = $accurateorbitab_close->modify( '+' . $accurateorbitab_after . ' minutes' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		// Bookings and locked times around the day: from the month read in memory while a month
		// of days is listed, otherwise read now. A booking being saved always reads fresh rows.
		$accurateorbitab_busy = self::accurateorbitab_busy_rows( $accurateorbitab_scope, $accurateorbitab_exclude_id, $accurateorbitab_low, $accurateorbitab_high, $accurateorbitab_listing );
		/**
		 * Filters the busy times free times are checked against, for one service and staff member.
		 *
		 * Each row has accurateorbitab_start_utc and accurateorbitab_end_utc (UTC, buffers included).
		 * A row without accurateorbitab_id blocks the time outright; a row with one also has
		 * accurateorbitab_service_id, accurateorbitab_staff_id, accurateorbitab_actual_start and
		 * accurateorbitab_actual_end and goes through accurateorbitab_interval_conflict.
		 *
		 * @param array      $accurateorbitab_busy     Busy rows: bookings and locked times.
		 * @param array      $accurateorbitab_service  Service row.
		 * @param int        $accurateorbitab_staff_id Staff ID, 0 for none.
		 * @param array|null $accurateorbitab_input    Booking being saved, or null while listing times.
		 */
		$accurateorbitab_busy = (array) apply_filters( 'accurateorbitab_busy_times', is_array( $accurateorbitab_busy ) ? $accurateorbitab_busy : array(), $accurateorbitab_service, $accurateorbitab_staff_id, $accurateorbitab_input );
		foreach ( $accurateorbitab_window['accurateorbitab_breaks'] as $accurateorbitab_break ) {
			$accurateorbitab_busy[] = array(
				'accurateorbitab_start_utc' => $accurateorbitab_break['accurateorbitab_start']->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'accurateorbitab_end_utc'   => $accurateorbitab_break['accurateorbitab_end']->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			);
		}
		$accurateorbitab_booking_window = accurateorbitab_Shifts::accurateorbitab_booking_window( $accurateorbitab_service, is_array( $accurateorbitab_settings ) ? $accurateorbitab_settings : array() );
		$accurateorbitab_slots          = array();
		// Start times the day offers at all (working hours, booking window, not past), booked or not:
		// the booking form shows how full a day is from this and the free times.
		$accurateorbitab_total       = 0;
		$accurateorbitab_time_format = (string) ( is_array( $accurateorbitab_settings ) ? ( $accurateorbitab_settings['accurateorbitab_time_format'] ?? '' ) : '' );
		if ( ! in_array( $accurateorbitab_time_format, array( 'h:i a', 'h:i A', 'H:i' ), true ) ) {
			$accurateorbitab_time_format = 'h:i a';
		}
		for ( $accurateorbitab_cursor = $accurateorbitab_open; $accurateorbitab_cursor < $accurateorbitab_close; $accurateorbitab_cursor = $accurateorbitab_cursor->modify( '+' . $accurateorbitab_step . ' minutes' ) ) {
			$accurateorbitab_end = $accurateorbitab_cursor->modify( '+' . $accurateorbitab_length . ' minutes' );
			if ( $accurateorbitab_end > $accurateorbitab_close ) {
				break;
			}
			$accurateorbitab_overlaps = array();
			foreach ( is_array( $accurateorbitab_busy ) ? $accurateorbitab_busy : array() as $accurateorbitab_appointment ) {
				$accurateorbitab_start_utc = $accurateorbitab_cursor->modify( '-' . $accurateorbitab_before . ' minutes' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
				$accurateorbitab_end_utc   = $accurateorbitab_end->modify( '+' . $accurateorbitab_after . ' minutes' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
				if ( $accurateorbitab_start_utc < $accurateorbitab_appointment['accurateorbitab_end_utc'] && $accurateorbitab_end_utc > $accurateorbitab_appointment['accurateorbitab_start_utc'] ) {
					$accurateorbitab_overlaps[] = $accurateorbitab_appointment;
				}
			}
			$accurateorbitab_bookable = $accurateorbitab_cursor > new DateTimeImmutable( 'now', wp_timezone() ) && $accurateorbitab_cursor >= $accurateorbitab_booking_window['min'] && $accurateorbitab_cursor <= $accurateorbitab_booking_window['max'];
			if ( $accurateorbitab_bookable ) {
				++$accurateorbitab_total;
			}
			$accurateorbitab_conflict = self::accurateorbitab_conflicts(
				$accurateorbitab_overlaps,
				$accurateorbitab_service,
				$accurateorbitab_staff_id,
				$accurateorbitab_cursor,
				$accurateorbitab_end,
				$accurateorbitab_exclude_id
			);
			if ( ! $accurateorbitab_conflict && $accurateorbitab_cursor > new DateTimeImmutable( 'now', wp_timezone() ) && $accurateorbitab_cursor >= $accurateorbitab_booking_window['min'] && $accurateorbitab_cursor <= $accurateorbitab_booking_window['max'] ) {
				// Follow the site's time format setting, as the calendar and appointment list do.
				$accurateorbitab_label = wp_date( $accurateorbitab_time_format, $accurateorbitab_cursor->getTimestamp(), $accurateorbitab_cursor->getTimezone() );
				if ( $accurateorbitab_cursor->format( 'Y-m-d' ) !== $accurateorbitab_date ) {
					$accurateorbitab_label .= ' ' . __( '(Next Day)', 'accurateorbit-appointment-booking' );
				}
				$accurateorbitab_slots[] = array(
					'accurateorbitab_start' => $accurateorbitab_cursor->format( 'Y-m-d H:i' ),
					'accurateorbitab_label' => $accurateorbitab_label,
				);
			}
			if ( count( $accurateorbitab_slots ) >= 80 ) {
				break;
			}
		}
		return array(
			'accurateorbitab_slots' => $accurateorbitab_slots,
			'accurateorbitab_total' => max( $accurateorbitab_total, count( $accurateorbitab_slots ) ),
		);
	}

	/**
	 * The local dates one booking of a day service covers when it starts on a date.
	 *
	 * Every covered date must be a working day for the staff member (holidays and days off close it).
	 * With "Skip days off" the booking counts only working days, so 3 days from a Friday with the
	 * weekend off covers Friday, Monday and Tuesday; otherwise it covers consecutive dates.
	 *
	 * @param array  $accurateorbitab_service  Day service row.
	 * @param string $accurateorbitab_date     First date, Y-m-d (site time zone).
	 * @param int    $accurateorbitab_staff_id Staff member, 0 for none.
	 * @return string[]|null Covered dates, or null when the booking cannot start on that date.
	 */
	public static function accurateorbitab_day_dates( array $accurateorbitab_service, string $accurateorbitab_date, int $accurateorbitab_staff_id = 0 ): ?array {
		$accurateorbitab_day = DateTimeImmutable::createFromFormat( '!Y-m-d', $accurateorbitab_date, wp_timezone() );
		if ( ! $accurateorbitab_day || $accurateorbitab_day->format( 'Y-m-d' ) !== $accurateorbitab_date ) {
			return null;
		}
		$accurateorbitab_needed     = max( 1, accurateorbitab_Service_Repository::accurateorbitab_service_days( $accurateorbitab_service ) );
		$accurateorbitab_skip       = ! empty( $accurateorbitab_service['accurateorbitab_skip_days_off'] ) && $accurateorbitab_needed > 1;
		$accurateorbitab_service_id = (int) ( $accurateorbitab_service['accurateorbitab_id'] ?? 0 );
		$accurateorbitab_dates      = array();
		$accurateorbitab_found      = 0;
		// Look at most a year past the last needed day for working days.
		$accurateorbitab_limit = $accurateorbitab_needed + 366;
		for ( $accurateorbitab_offset = 0; $accurateorbitab_found < $accurateorbitab_needed && $accurateorbitab_offset < $accurateorbitab_limit; $accurateorbitab_offset++ ) {
			$accurateorbitab_current = $accurateorbitab_day->modify( '+' . $accurateorbitab_offset . ' days' );
			$accurateorbitab_shift   = accurateorbitab_Shifts::accurateorbitab_for_local_day( $accurateorbitab_current, $accurateorbitab_service_id, $accurateorbitab_staff_id );
			if ( ! empty( $accurateorbitab_shift['accurateorbitab_working'] ) ) {
				$accurateorbitab_dates[] = $accurateorbitab_current->format( 'Y-m-d' );
				++$accurateorbitab_found;
			} elseif ( ! $accurateorbitab_skip || 0 === $accurateorbitab_offset ) {
				// Consecutive days need every day open, and a booking always starts on a working day.
				return null;
			}
		}
		return $accurateorbitab_found === $accurateorbitab_needed ? $accurateorbitab_dates : null;
	}

	/**
	 * The time a day service booking holds: from midnight of its first date to midnight after its last.
	 *
	 * @param array  $accurateorbitab_service  Day service row.
	 * @param string $accurateorbitab_date     First date, Y-m-d (site time zone).
	 * @param int    $accurateorbitab_staff_id Staff member, 0 for none.
	 * @return array|null accurateorbitab_dates, accurateorbitab_start and accurateorbitab_end (site time zone), or null.
	 */
	public static function accurateorbitab_day_span( array $accurateorbitab_service, string $accurateorbitab_date, int $accurateorbitab_staff_id = 0 ): ?array {
		$accurateorbitab_dates = self::accurateorbitab_day_dates( $accurateorbitab_service, $accurateorbitab_date, $accurateorbitab_staff_id );
		if ( null === $accurateorbitab_dates ) {
			return null;
		}
		$accurateorbitab_start = DateTimeImmutable::createFromFormat( '!Y-m-d', $accurateorbitab_dates[0], wp_timezone() );
		$accurateorbitab_last  = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) end( $accurateorbitab_dates ), wp_timezone() );
		return array(
			'accurateorbitab_dates' => $accurateorbitab_dates,
			'accurateorbitab_start' => $accurateorbitab_start,
			// Midnight after the last day, in the site's time zone (a daylight saving day keeps its length).
			'accurateorbitab_end'   => $accurateorbitab_last->modify( '+1 day' ),
		);
	}

	/**
	 * List the "All day" choice of a day service on one date for one staff member (or none).
	 *
	 * The date is offered when every day the booking covers is a working day, nothing else is booked
	 * or locked on those days, and the first day is today or later inside the booking window.
	 *
	 * @param array      $accurateorbitab_service    Day service row.
	 * @param string     $accurateorbitab_date       First date, Y-m-d.
	 * @param int        $accurateorbitab_staff_id   Staff ID, 0 for none.
	 * @param int        $accurateorbitab_exclude_id Booking being rescheduled, 0 for none.
	 * @param array|null $accurateorbitab_input      Booking being saved, or null while listing.
	 * @param bool       $accurateorbitab_listing    True while listing (the month rows may be used).
	 * @param array      $accurateorbitab_settings   General settings.
	 * @return array Slots and how many the date offers at all.
	 */
	private static function accurateorbitab_day_slots( array $accurateorbitab_service, string $accurateorbitab_date, int $accurateorbitab_staff_id, int $accurateorbitab_exclude_id, ?array $accurateorbitab_input, bool $accurateorbitab_listing, array $accurateorbitab_settings ): array {
		$accurateorbitab_none = array(
			'accurateorbitab_slots' => array(),
			'accurateorbitab_total' => 0,
		);
		if ( $accurateorbitab_date < wp_date( 'Y-m-d' ) ) {
			return $accurateorbitab_none;
		}
		$accurateorbitab_window = accurateorbitab_Shifts::accurateorbitab_booking_window( $accurateorbitab_service, $accurateorbitab_settings );
		// A whole day is bookable when its date falls inside the booking window.
		if ( $accurateorbitab_date < $accurateorbitab_window['min']->format( 'Y-m-d' ) || $accurateorbitab_date > $accurateorbitab_window['max']->format( 'Y-m-d' ) ) {
			return $accurateorbitab_none;
		}
		$accurateorbitab_span = self::accurateorbitab_day_span( $accurateorbitab_service, $accurateorbitab_date, $accurateorbitab_staff_id );
		if ( null === $accurateorbitab_span ) {
			return $accurateorbitab_none;
		}
		$accurateorbitab_utc   = new DateTimeZone( 'UTC' );
		$accurateorbitab_low   = $accurateorbitab_span['accurateorbitab_start']->setTimezone( $accurateorbitab_utc )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_high  = $accurateorbitab_span['accurateorbitab_end']->setTimezone( $accurateorbitab_utc )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_scope = self::accurateorbitab_scope( $accurateorbitab_staff_id, (int) $accurateorbitab_service['accurateorbitab_id'] );
		$accurateorbitab_busy  = self::accurateorbitab_busy_rows( $accurateorbitab_scope, $accurateorbitab_exclude_id, $accurateorbitab_low, $accurateorbitab_high, $accurateorbitab_listing );
		/** This filter is documented in accurateorbitab_slots_for(). */
		$accurateorbitab_busy     = (array) apply_filters( 'accurateorbitab_busy_times', $accurateorbitab_busy, $accurateorbitab_service, $accurateorbitab_staff_id, $accurateorbitab_input );
		$accurateorbitab_overlaps = array();
		foreach ( $accurateorbitab_busy as $accurateorbitab_row ) {
			if ( is_array( $accurateorbitab_row ) && isset( $accurateorbitab_row['accurateorbitab_start_utc'], $accurateorbitab_row['accurateorbitab_end_utc'] ) && $accurateorbitab_low < $accurateorbitab_row['accurateorbitab_end_utc'] && $accurateorbitab_high > $accurateorbitab_row['accurateorbitab_start_utc'] ) {
				$accurateorbitab_overlaps[] = $accurateorbitab_row;
			}
		}
		if ( self::accurateorbitab_conflicts( $accurateorbitab_overlaps, $accurateorbitab_service, $accurateorbitab_staff_id, $accurateorbitab_span['accurateorbitab_start'], $accurateorbitab_span['accurateorbitab_end'], $accurateorbitab_exclude_id ) ) {
			return array(
				'accurateorbitab_slots' => array(),
				'accurateorbitab_total' => 1,
			);
		}
		return array(
			'accurateorbitab_slots' => array(
				array(
					'accurateorbitab_start'   => $accurateorbitab_date . ' 00:00',
					'accurateorbitab_label'   => __( 'All day', 'accurateorbit-appointment-booking' ),
					'accurateorbitab_all_day' => true,
					// Every date the booking covers, so the calendar can show the whole stay.
					'accurateorbitab_dates'   => $accurateorbitab_span['accurateorbitab_dates'],
				),
			),
			'accurateorbitab_total' => 1,
		);
	}

	/**
	 * Create or move an appointment.
	 *
	 * Every booking write holds one site-wide named lock while it checks availability and saves,
	 * so two requests can never take the same time, whichever mode or staff member is involved.
	 * Emails go out after the lock is released.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @param int   $accurateorbitab_id     id value.
	 * @param bool  $accurateorbitab_public Enforce public booking and authenticated ownership policies.
	 * @param array $accurateorbitab_paid   Verified card payment for a new booking (see accurateorbitab_Stripe::accurateorbitab_verify()), or empty.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_save( array $accurateorbitab_input, int $accurateorbitab_id = 0, bool $accurateorbitab_public = false, array $accurateorbitab_paid = array() ) {
		$accurateorbitab_lock = self::accurateorbitab_booking_lock();
		if ( is_wp_error( $accurateorbitab_lock ) ) {
			return $accurateorbitab_lock;
		}
		try {
			$accurateorbitab_result = self::accurateorbitab_save_locked( $accurateorbitab_input, $accurateorbitab_id, $accurateorbitab_public, $accurateorbitab_paid );
		} finally {
			self::accurateorbitab_booking_unlock();
		}
		if ( is_wp_error( $accurateorbitab_result ) ) {
			return $accurateorbitab_result;
		}
		$accurateorbitab_row      = $accurateorbitab_result['accurateorbitab_row'];
		$accurateorbitab_existing = $accurateorbitab_result['accurateorbitab_existing'];
		/**
		 * Filters whether the work after a save runs now: the customer account, the emails and
		 * accurateorbitab_appointment_saved.
		 *
		 * An extension that saves several appointments in its own transaction returns false and runs
		 * that work itself once everything is committed.
		 *
		 * @param bool       $accurateorbitab_now      True to run it now.
		 * @param array|null $accurateorbitab_row      Saved appointment.
		 * @param array|null $accurateorbitab_existing The appointment before this save, null for a new one.
		 */
		// A draft sends nothing and stays hidden; publishing it does this work (accurateorbitab_publish_draft()).
		if ( is_array( $accurateorbitab_row ) && 'draft' !== (string) ( $accurateorbitab_row['accurateorbitab_status'] ?? '' ) && apply_filters( 'accurateorbitab_booking_after_save_now', true, $accurateorbitab_row, $accurateorbitab_existing ) ) {
			if ( ! $accurateorbitab_existing && ( ! $accurateorbitab_public || ! is_user_logged_in() ) && ! empty( array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), (array) get_option( 'ACCURATEORBITAB_settings', array() ) )['accurateorbitab_create_customer_user'] ) ) {
				accurateorbitab_Customer_Repository::accurateorbitab_create_booking_account( $accurateorbitab_row );
			}
			accurateorbitab_Notification_Repository::accurateorbitab_after_save( $accurateorbitab_row, is_array( $accurateorbitab_existing ) ? $accurateorbitab_existing : array() );
			/**
			 * Fires after an appointment is saved and its emails are sent.
			 *
			 * @param array $accurateorbitab_row      Saved appointment.
			 * @param array $accurateorbitab_existing The appointment before this save, empty for a new one.
			 */
			do_action( 'accurateorbitab_appointment_saved', $accurateorbitab_row, is_array( $accurateorbitab_existing ) ? $accurateorbitab_existing : array() );
		}
		return $accurateorbitab_row;
	}

	/**
	 * Validate and persist one appointment while the booking lock is held.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @param int   $accurateorbitab_id     id value.
	 * @param bool  $accurateorbitab_public Enforce public booking and authenticated ownership policies.
	 * @param array $accurateorbitab_paid   Verified card payment for a new booking, or empty.
	 * @return array|WP_Error Saved row and the previous state.
	 */
	private static function accurateorbitab_save_locked( array $accurateorbitab_input, int $accurateorbitab_id, bool $accurateorbitab_public, array $accurateorbitab_paid ) {
		global $wpdb;
		$accurateorbitab_preferences = array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), get_option( 'ACCURATEORBITAB_settings', array() ) );
		$accurateorbitab_status      = (string) ( $accurateorbitab_input['accurateorbitab_status'] ?? $accurateorbitab_preferences['accurateorbitab_default_status'] );
		$accurateorbitab_gateway     = (string) ( $accurateorbitab_input['accurateorbitab_payment_gateway'] ?? 'on_arrival' );
		$accurateorbitab_payment     = (string) ( $accurateorbitab_input['accurateorbitab_payment_status'] ?? $accurateorbitab_preferences['accurateorbitab_default_payment_status'] );
		$accurateorbitab_name        = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_customer_name'] ?? '' ) );
		$accurateorbitab_phone       = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_customer_phone'] ?? '' ) );
		$accurateorbitab_note        = sanitize_textarea_field( (string) ( $accurateorbitab_input['accurateorbitab_note'] ?? '' ) );
		// A new booking may be saved as a draft: it holds its time but stays hidden until it is published.
		$accurateorbitab_draft = 'draft' === $accurateorbitab_status && ! $accurateorbitab_id;
		if ( ( ! $accurateorbitab_draft && ! in_array( $accurateorbitab_status, self::accurateorbitab_statuses(), true ) ) || ! in_array( $accurateorbitab_gateway, accurateorbitab_Stripe::accurateorbitab_gateways(), true ) || ! in_array( $accurateorbitab_payment, array( 'pending', 'partial', 'paid', 'refunded', 'failed' ), true ) || '' === $accurateorbitab_name || strlen( $accurateorbitab_name ) > 160 || strlen( $accurateorbitab_phone ) > 40 || strlen( $accurateorbitab_note ) > 2000 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Check the customer name, phone, status, and note.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_start = self::accurateorbitab_parse( (string) ( $accurateorbitab_input['accurateorbitab_start'] ?? '' ) );
		if ( is_wp_error( $accurateorbitab_start ) ) {
			return $accurateorbitab_start;
		}
		$accurateorbitab_answers = accurateorbitab_Form_Repository::accurateorbitab_answers(
			is_array( $accurateorbitab_input['accurateorbitab_fields'] ?? null ) ? $accurateorbitab_input['accurateorbitab_fields'] : array(),
			$accurateorbitab_public,
			array(
				'service_id' => (int) ( $accurateorbitab_input['accurateorbitab_service_id'] ?? 0 ),
				'name'       => $accurateorbitab_name,
				'email'      => sanitize_email( (string) ( $accurateorbitab_input['accurateorbitab_customer_email'] ?? '' ) ),
				'phone'      => $accurateorbitab_phone,
				'note'       => $accurateorbitab_note,
				'existing'   => $accurateorbitab_id > 0,
			)
		);
		if ( is_wp_error( $accurateorbitab_answers ) ) {
			return $accurateorbitab_answers;
		}
		$accurateorbitab_service = accurateorbitab_Service_Repository::accurateorbitab_service( (int) ( $accurateorbitab_input['accurateorbitab_service_id'] ?? 0 ) );
		if ( is_wp_error( $accurateorbitab_service ) ) {
			return $accurateorbitab_service;
		}
		// Day services hold whole days: the booking starts at midnight of its first date.
		$accurateorbitab_day_service = accurateorbitab_Service_Repository::accurateorbitab_is_day_service( $accurateorbitab_service );
		if ( $accurateorbitab_day_service ) {
			$accurateorbitab_start = $accurateorbitab_start->setTime( 0, 0 );
		}
		$accurateorbitab_requested = (int) ( $accurateorbitab_input['accurateorbitab_staff_id'] ?? 0 );
		if ( $accurateorbitab_requested < 0 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Select a staff member.', 'accurateorbit-appointment-booking' ) );
		}
		/**
		 * Filters whether the save opens and commits its own database transaction.
		 *
		 * Return false while an extension has opened a transaction to save several appointments
		 * together (holding accurateorbitab_booking_lock()). A failed save still rolls back, which
		 * ends that transaction too.
		 *
		 * @param bool  $accurateorbitab_own   True for its own transaction.
		 * @param array $accurateorbitab_input Booking input.
		 * @param int   $accurateorbitab_id    Appointment ID, 0 for a new one.
		 */
		$accurateorbitab_own = (bool) apply_filters( 'accurateorbitab_booking_own_transaction', true, $accurateorbitab_input, $accurateorbitab_id );
		if ( $accurateorbitab_own ) {
			$wpdb->query( 'START TRANSACTION' );
		}
		$accurateorbitab_existing = $accurateorbitab_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_user_id, accurateorbitab_service_id, accurateorbitab_duration_minutes, accurateorbitab_price, accurateorbitab_note, accurateorbitab_payment_status, accurateorbitab_payment_gateway, accurateorbitab_status, accurateorbitab_start_utc, accurateorbitab_end_utc, accurateorbitab_staff_id FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_id ), ARRAY_A ) : null;
		if ( $accurateorbitab_id && ! $accurateorbitab_existing ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That appointment was not found.', 'accurateorbit-appointment-booking' ) );
		}
		// Preserve status/note edits to historical records, but never move/create on a past date or day off.
		$accurateorbitab_date_changed = ! $accurateorbitab_existing || $accurateorbitab_start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) !== $accurateorbitab_existing['accurateorbitab_start_utc'];
		$accurateorbitab_candidates   = self::accurateorbitab_candidates( (int) $accurateorbitab_service['accurateorbitab_id'], $accurateorbitab_existing, $accurateorbitab_requested, $accurateorbitab_date_changed, $accurateorbitab_public );
		if ( is_wp_error( $accurateorbitab_candidates ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $accurateorbitab_candidates;
		}
		if ( $accurateorbitab_date_changed ) {
			// The day must be a working day for at least one staff member who could take the booking.
			$accurateorbitab_working = false;
			foreach ( $accurateorbitab_candidates['accurateorbitab_ids'] as $accurateorbitab_candidate ) {
				$accurateorbitab_shift = accurateorbitab_Shifts::accurateorbitab_for_local_day( $accurateorbitab_start, (int) $accurateorbitab_service['accurateorbitab_id'], (int) $accurateorbitab_candidate );
				if ( $accurateorbitab_shift['accurateorbitab_working'] ) {
					$accurateorbitab_working = true;
					break;
				}
			}
			if ( $accurateorbitab_start->format( 'Y-m-d' ) < wp_date( 'Y-m-d' ) || ! $accurateorbitab_working ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose today or a future working day.', 'accurateorbit-appointment-booking' ) );
			}
		}
		if ( $accurateorbitab_public ) {
			if ( $accurateorbitab_existing && ( ! get_current_user_id() || get_current_user_id() !== (int) $accurateorbitab_existing['accurateorbitab_user_id'] ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'accurateorbitab_owner', __( 'You cannot manage this appointment.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) );
			}
			if ( $accurateorbitab_existing ) {
				$accurateorbitab_note    = $accurateorbitab_existing['accurateorbitab_note'];
				$accurateorbitab_payment = $accurateorbitab_existing['accurateorbitab_payment_status'];
				$accurateorbitab_gateway = $accurateorbitab_existing['accurateorbitab_payment_gateway'];
				if ( 'cancelled' !== $accurateorbitab_status ) {
					$accurateorbitab_status = $accurateorbitab_existing['accurateorbitab_status']; }
				$accurateorbitab_answers = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_field_id, accurateorbitab_value FROM %i WHERE accurateorbitab_appointment_id = %d', accurateorbitab_Database::accurateorbitab_table( 'appointment_fields' ), $accurateorbitab_id ), ARRAY_A );

				$accurateorbitab_cutoff  = accurateorbitab_Shifts::accurateorbitab_policy_cutoff( $accurateorbitab_preferences, 'cancelled' === $accurateorbitab_status ? 'cancel' : 'reschedule' );
				$accurateorbitab_allowed = 'cancelled' === $accurateorbitab_status ? ! empty( $accurateorbitab_preferences['accurateorbitab_allow_cancel'] ) : ! empty( $accurateorbitab_preferences['accurateorbitab_allow_reschedule'] );
				if ( ! $accurateorbitab_allowed || ! in_array( $accurateorbitab_existing['accurateorbitab_status'], array( 'pending', 'confirmed' ), true ) || strtotime( $accurateorbitab_existing['accurateorbitab_start_utc'] . ' UTC' ) <= time() + $accurateorbitab_cutoff ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'accurateorbitab_policy', __( 'This appointment can no longer be changed.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) );
				}
			}
		}
		if ( ! $accurateorbitab_id && 'active' !== $accurateorbitab_service['accurateorbitab_status'] ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose an active service.', 'accurateorbit-appointment-booking' ) );
		}
		// Staff moving a booking to another service: it takes that service's length and is priced again.
		$accurateorbitab_service_changed = $accurateorbitab_existing && ! $accurateorbitab_public && (int) $accurateorbitab_existing['accurateorbitab_service_id'] !== (int) $accurateorbitab_service['accurateorbitab_id'];
		$accurateorbitab_extra_changed   = $accurateorbitab_existing && ! $accurateorbitab_public && self::accurateorbitab_edit_changes( $accurateorbitab_id, $accurateorbitab_input );
		$accurateorbitab_minutes         = $accurateorbitab_existing && ! $accurateorbitab_service_changed ? (int) $accurateorbitab_existing['accurateorbitab_duration_minutes'] : accurateorbitab_Service_Repository::accurateorbitab_service_minutes( $accurateorbitab_service );
		if ( $accurateorbitab_day_service ) {
			// Whole days: extensions do not lengthen a day service (for example with the time of extras).
			$accurateorbitab_minutes = accurateorbitab_Service_Repository::accurateorbitab_service_minutes( $accurateorbitab_service );
		} elseif ( ! $accurateorbitab_existing || $accurateorbitab_service_changed ) {
			/** This filter is documented in accurateorbitab_slots_for() above. */
			$accurateorbitab_minutes = max(
				1,
				(int) apply_filters(
					'accurateorbitab_booking_minutes',
					$accurateorbitab_minutes,
					$accurateorbitab_service,
					$accurateorbitab_existing ? null : $accurateorbitab_input,
					array(
						'accurateorbitab_staff_id'   => $accurateorbitab_requested,
						// An edited booking keeps what it took (for example the time of its extras).
						'accurateorbitab_exclude_id' => $accurateorbitab_existing ? $accurateorbitab_id : 0,
					)
				)
			);
		}
		$accurateorbitab_price     = $accurateorbitab_existing ? $accurateorbitab_existing['accurateorbitab_price'] : $accurateorbitab_service['accurateorbitab_price'];
		$accurateorbitab_end       = $accurateorbitab_start->modify( '+' . $accurateorbitab_minutes . ' minutes' );
		$accurateorbitab_start_utc = $accurateorbitab_start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_end_utc   = $accurateorbitab_end->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_staff_id  = $accurateorbitab_candidates['accurateorbitab_ids'][0];
		if ( $accurateorbitab_day_service ) {
			// Until a staff member is checked below, a day booking keeps the days it already holds.
			$accurateorbitab_held = $accurateorbitab_existing && ! $accurateorbitab_date_changed && ! $accurateorbitab_service_changed ? (string) $accurateorbitab_existing['accurateorbitab_end_utc'] : '';
			$accurateorbitab_span = '' === $accurateorbitab_held ? self::accurateorbitab_day_span( $accurateorbitab_service, $accurateorbitab_start->format( 'Y-m-d' ), (int) $accurateorbitab_staff_id ) : null;
			if ( '' !== $accurateorbitab_held ) {
				$accurateorbitab_end_utc = $accurateorbitab_held;
			} elseif ( null !== $accurateorbitab_span ) {
				$accurateorbitab_end_utc = $accurateorbitab_span['accurateorbitab_end']->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			}
		}

		// Status or note edits to an existing booking keep it where it is, even after a mode switch.
		$accurateorbitab_check = 'cancelled' !== $accurateorbitab_status && ( ! $accurateorbitab_existing || $accurateorbitab_date_changed || $accurateorbitab_service_changed || $accurateorbitab_extra_changed || $accurateorbitab_staff_id !== (int) $accurateorbitab_existing['accurateorbitab_staff_id'] || count( $accurateorbitab_candidates['accurateorbitab_ids'] ) > 1 || 'cancelled' === $accurateorbitab_existing['accurateorbitab_status'] );
		if ( $accurateorbitab_check ) {
			$accurateorbitab_problem = null;
			$accurateorbitab_chosen  = null;
			foreach ( $accurateorbitab_candidates['accurateorbitab_ids'] as $accurateorbitab_candidate ) {
				if ( $accurateorbitab_day_service ) {
					// Every day the booking covers must be a working day of this candidate.
					$accurateorbitab_span = self::accurateorbitab_day_span( $accurateorbitab_service, $accurateorbitab_start->format( 'Y-m-d' ), (int) $accurateorbitab_candidate );
					if ( null === $accurateorbitab_span ) {
						$accurateorbitab_problem = accurateorbitab_Validation::accurateorbitab_error( __( 'Every day of this booking must be a working day.', 'accurateorbit-appointment-booking' ) );
						continue;
					}
					$accurateorbitab_end_utc = $accurateorbitab_span['accurateorbitab_end']->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
				} else {
					// Working hours can differ per staff member, so each candidate's own hours are checked.
					$accurateorbitab_problem = accurateorbitab_Shifts::accurateorbitab_allows( $accurateorbitab_start, $accurateorbitab_end, (int) $accurateorbitab_service['accurateorbitab_id'], (int) $accurateorbitab_candidate );
					if ( is_wp_error( $accurateorbitab_problem ) ) {
						continue;
					}
				}
				$accurateorbitab_problem = self::accurateorbitab_candidate_free( $accurateorbitab_candidate, $accurateorbitab_service, $accurateorbitab_start, $accurateorbitab_start_utc, $accurateorbitab_end_utc, $accurateorbitab_id, $accurateorbitab_public, $accurateorbitab_input );
				if ( true === $accurateorbitab_problem ) {
					$accurateorbitab_chosen = $accurateorbitab_candidate;
					break;
				}
			}
			if ( null === $accurateorbitab_chosen ) {
				$wpdb->query( 'ROLLBACK' );
				return $accurateorbitab_problem;
			}
			$accurateorbitab_staff_id = $accurateorbitab_chosen;
		}
		if ( ! $accurateorbitab_existing ) {
			// Priced after the staff pick, so extensions know who takes the booking.
			$accurateorbitab_priced_input                                      = $accurateorbitab_input;
			$accurateorbitab_priced_input['accurateorbitab_assigned_staff_id'] = (int) $accurateorbitab_staff_id;
			/**
			 * Filters the price of a new booking before it is saved, inside the booking transaction.
			 *
			 * Runs after the staff member is chosen. Return the price to charge, or a WP_Error to
			 * refuse the booking with that message.
			 *
			 * @param string|float $accurateorbitab_price   Service price.
			 * @param array        $accurateorbitab_input   Submitted booking, including accurateorbitab_extensions
			 *                                               and accurateorbitab_assigned_staff_id (0 without staff).
			 * @param array        $accurateorbitab_service Booked service.
			 * @param bool         $accurateorbitab_public  Whether a customer is booking.
			 */
			$accurateorbitab_price = apply_filters( 'accurateorbitab_booking_price', $accurateorbitab_price, $accurateorbitab_priced_input, $accurateorbitab_service, $accurateorbitab_public );
			if ( is_wp_error( $accurateorbitab_price ) ) {
				$wpdb->query( 'ROLLBACK' );
				return $accurateorbitab_price;
			}
			$accurateorbitab_price = number_format( max( 0, round( (float) $accurateorbitab_price, 2 ) ), 2, '.', '' );
			/**
			 * Filters the payment check of a new booking: true, or a WP_Error that refuses it.
			 *
			 * For example, appointments paid together are checked by their total instead.
			 *
			 * @param true|WP_Error $accurateorbitab_check   Result of the built-in check.
			 * @param array         $accurateorbitab_input   Booking input.
			 * @param string        $accurateorbitab_price   Final price, two decimals.
			 * @param array         $accurateorbitab_paid    Verified card payment, or empty.
			 * @param bool          $accurateorbitab_public  Whether a customer is booking.
			 */
			$accurateorbitab_card = apply_filters( 'accurateorbitab_booking_payment_check', self::accurateorbitab_card_payment( $accurateorbitab_paid, $accurateorbitab_price, $accurateorbitab_gateway, $accurateorbitab_public ), $accurateorbitab_input, $accurateorbitab_price, $accurateorbitab_paid, $accurateorbitab_public );
			if ( is_wp_error( $accurateorbitab_card ) ) {
				$wpdb->query( 'ROLLBACK' );
				return $accurateorbitab_card;
			}
			if ( $accurateorbitab_paid ) {
				$accurateorbitab_gateway = 'stripe';
				$accurateorbitab_payment = 'paid';
			}
			// A paid or part-paid booking needs no manual approval.
			if ( 'pending' === $accurateorbitab_status && in_array( $accurateorbitab_payment, array( 'paid', 'partial' ), true ) ) {
				$accurateorbitab_status = 'confirmed';
			}
		}
		// Staff changing what the price depends on (service, staff member, date or time): priced again
		// as a new booking would be, from what this booking already took (see AGENTS.md).
		$accurateorbitab_repriced = $accurateorbitab_existing && ! $accurateorbitab_public && ( $accurateorbitab_service_changed || $accurateorbitab_extra_changed || $accurateorbitab_date_changed || (int) $accurateorbitab_staff_id !== (int) $accurateorbitab_existing['accurateorbitab_staff_id'] );
		if ( $accurateorbitab_repriced ) {
			$accurateorbitab_price = self::accurateorbitab_edit_price( $accurateorbitab_input, $accurateorbitab_id, $accurateorbitab_service, (int) $accurateorbitab_staff_id );
			if ( is_wp_error( $accurateorbitab_price ) ) {
				$wpdb->query( 'ROLLBACK' );
				return $accurateorbitab_price;
			}
			// Extensions update what the booking took in accurateorbitab_booking_before_commit.
			$accurateorbitab_input['accurateorbitab_reprice_id'] = $accurateorbitab_id;
		}
		// Guests never change a saved customer's details. A signed-in customer booking under their own
		// account email does, so their latest name and phone fill in the form next time.
		$accurateorbitab_self     = $accurateorbitab_public && is_user_logged_in() && strtolower( (string) ( $accurateorbitab_input['accurateorbitab_customer_email'] ?? '' ) ) === strtolower( wp_get_current_user()->user_email );
		$accurateorbitab_customer = accurateorbitab_Customer_Repository::accurateorbitab_upsert( $accurateorbitab_name, (string) ( $accurateorbitab_input['accurateorbitab_customer_email'] ?? '' ), $accurateorbitab_phone, ! $accurateorbitab_public || $accurateorbitab_self );
		if ( is_wp_error( $accurateorbitab_customer ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $accurateorbitab_customer;
		}
		$accurateorbitab_now = current_time( 'mysql', true );
		if ( $accurateorbitab_existing ) {
			$accurateorbitab_order_payment = $wpdb->get_row( $wpdb->prepare( 'SELECT o.accurateorbitab_payment_status,o.accurateorbitab_payment_gateway FROM %i o INNER JOIN %i i ON i.accurateorbitab_order_id=o.accurateorbitab_id WHERE i.accurateorbitab_appointment_id=%d FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'orders' ), accurateorbitab_Database::accurateorbitab_table( 'order_items' ), $accurateorbitab_id ), ARRAY_A );
			if ( ! $accurateorbitab_order_payment ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
			$accurateorbitab_payment = $accurateorbitab_order_payment['accurateorbitab_payment_status'];
			$accurateorbitab_gateway = $accurateorbitab_order_payment['accurateorbitab_payment_gateway'];
		}
		$accurateorbitab_data = array(
			'accurateorbitab_customer_id'      => $accurateorbitab_customer,
			'accurateorbitab_service_id'       => (int) $accurateorbitab_service['accurateorbitab_id'],
			'accurateorbitab_staff_id'         => $accurateorbitab_staff_id,
			'accurateorbitab_start_utc'        => $accurateorbitab_start_utc,
			'accurateorbitab_end_utc'          => $accurateorbitab_end_utc,
			'accurateorbitab_duration_minutes' => $accurateorbitab_minutes,
			'accurateorbitab_all_day'          => $accurateorbitab_day_service ? 1 : 0,
			'accurateorbitab_status'           => $accurateorbitab_status,
			'accurateorbitab_payment_gateway'  => $accurateorbitab_gateway,
			'accurateorbitab_payment_status'   => $accurateorbitab_payment,
			'accurateorbitab_price'            => $accurateorbitab_price,
			'accurateorbitab_note'             => $accurateorbitab_note,
			'accurateorbitab_updated_at'       => $accurateorbitab_now,
		);
		if ( $accurateorbitab_id ) {
			$accurateorbitab_saved = $wpdb->update( accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_data, array( 'accurateorbitab_id' => $accurateorbitab_id ) );
		} else {
			$accurateorbitab_data['accurateorbitab_request_key'] = $accurateorbitab_public ? ( $accurateorbitab_input['accurateorbitab_request_key'] ?? null ) : null;
			$accurateorbitab_data['accurateorbitab_user_id']     = $accurateorbitab_public ? get_current_user_id() : 0;
			$accurateorbitab_data['accurateorbitab_created_at']  = $accurateorbitab_now;
			$accurateorbitab_saved                               = $wpdb->insert( accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_data );
			$accurateorbitab_id                                  = (int) $wpdb->insert_id;
		}
		if ( false === $accurateorbitab_saved || ! $accurateorbitab_id ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		// Staff edits never resubmit the customer's terms consent, so keep that stored answer.
		$accurateorbitab_keep_field = 0;
		if ( ! $accurateorbitab_public ) {
			foreach ( accurateorbitab_Form_Repository::accurateorbitab_fields() as $accurateorbitab_field ) {
				if ( 'terms' === $accurateorbitab_field['accurateorbitab_key'] ) {
					$accurateorbitab_keep_field = (int) $accurateorbitab_field['accurateorbitab_id'];
				}
			}
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE accurateorbitab_appointment_id = %d AND accurateorbitab_field_id <> %d', accurateorbitab_Database::accurateorbitab_table( 'appointment_fields' ), $accurateorbitab_id, $accurateorbitab_keep_field ) );
		foreach ( $accurateorbitab_answers as $accurateorbitab_answer ) {
			if ( false === $wpdb->insert(
				accurateorbitab_Database::accurateorbitab_table( 'appointment_fields' ),
				array(
					'accurateorbitab_appointment_id' => $accurateorbitab_id,
					'accurateorbitab_field_id'       => $accurateorbitab_answer['accurateorbitab_field_id'],
					'accurateorbitab_value'          => $accurateorbitab_answer['accurateorbitab_value'],
				)
			) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		if ( $accurateorbitab_repriced ) {
			// The order follows the new price; money already paid stays recorded as it was.
			$accurateorbitab_order_result = accurateorbitab_Order_Repository::accurateorbitab_reprice_line( $accurateorbitab_id, $accurateorbitab_price, (string) $accurateorbitab_service['accurateorbitab_name'] );
			if ( is_wp_error( $accurateorbitab_order_result ) ) {
				$wpdb->query( 'ROLLBACK' );
				return $accurateorbitab_order_result;
			}
		}
		if ( ! $accurateorbitab_existing ) {
			$accurateorbitab_order_result = accurateorbitab_Order_Repository::accurateorbitab_create( $accurateorbitab_id );
			if ( is_wp_error( $accurateorbitab_order_result ) ) {
				$wpdb->query( 'ROLLBACK' );
				return $accurateorbitab_order_result; }
			// The unique index on the payment ID stops one card payment from paying for two bookings.
			if ( $accurateorbitab_paid && ! $wpdb->update(
				accurateorbitab_Database::accurateorbitab_table( 'orders' ),
				array(
					'accurateorbitab_transaction_id' => $accurateorbitab_paid['accurateorbitab_intent'],
					'accurateorbitab_payment_live'   => empty( $accurateorbitab_paid['accurateorbitab_live'] ) ? 0 : 1,
					'accurateorbitab_payment_date'   => $accurateorbitab_now,
				),
				array( 'accurateorbitab_id' => (int) $accurateorbitab_order_result )
			) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'accurateorbitab_payment_used', __( 'This card payment is already used by another booking.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
			}
		}
		/**
		 * Last check before a booking is committed, inside the booking transaction.
		 *
		 * Extensions save their own booking data here; return a WP_Error to undo the whole booking.
		 *
		 * @param true|WP_Error $accurateorbitab_result   True to continue.
		 * @param int           $accurateorbitab_id       Appointment ID.
		 * @param array         $accurateorbitab_input    Submitted booking, including accurateorbitab_extensions.
		 * @param array|null    $accurateorbitab_existing The appointment before this save, null for a new one.
		 * @param bool          $accurateorbitab_public   Whether a customer is booking.
		 */
		$accurateorbitab_commit = apply_filters( 'accurateorbitab_booking_before_commit', true, $accurateorbitab_id, $accurateorbitab_input, $accurateorbitab_existing, $accurateorbitab_public );
		if ( is_wp_error( $accurateorbitab_commit ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $accurateorbitab_commit;
		}
		if ( $accurateorbitab_own && false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		if ( $accurateorbitab_candidates['accurateorbitab_auto'] && $accurateorbitab_staff_id > 0 ) {
			accurateorbitab_Staff_Repository::accurateorbitab_remember( (int) $accurateorbitab_service['accurateorbitab_id'], $accurateorbitab_staff_id );
		}
		return array(
			'accurateorbitab_row'      => self::accurateorbitab_get( $accurateorbitab_id ),
			'accurateorbitab_existing' => $accurateorbitab_existing,
		);
	}

	/**
	 * Check the payment of a new booking against its final price.
	 *
	 * A verified card payment must match the price exactly. Without one, Stripe cannot be chosen as the
	 * gateway, and a customer must pay by card when Pay on arrival is off and the booking costs money.
	 *
	 * @param array  $accurateorbitab_paid    Verified card payment, or empty.
	 * @param string $accurateorbitab_price   Final price, two decimals.
	 * @param string $accurateorbitab_gateway Requested gateway.
	 * @param bool   $accurateorbitab_public  Whether a customer is booking.
	 * @return true|WP_Error
	 */
	private static function accurateorbitab_card_payment( array $accurateorbitab_paid, string $accurateorbitab_price, string $accurateorbitab_gateway, bool $accurateorbitab_public ) {
		$accurateorbitab_minor = accurateorbitab_Stripe::accurateorbitab_minor( $accurateorbitab_price, accurateorbitab_Stripe::accurateorbitab_currency() );
		if ( $accurateorbitab_paid ) {
			if ( $accurateorbitab_minor !== (int) $accurateorbitab_paid['accurateorbitab_amount'] || accurateorbitab_Stripe::accurateorbitab_currency() !== $accurateorbitab_paid['accurateorbitab_currency'] ) {
				return new WP_Error( 'accurateorbitab_payment_amount', __( 'The price of this booking changed while you paid.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
			}
			if ( accurateorbitab_Stripe::accurateorbitab_used( $accurateorbitab_paid['accurateorbitab_intent'] ) ) {
				return new WP_Error( 'accurateorbitab_payment_used', __( 'This card payment is already used by another booking.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
			}
			return true;
		}
		if ( 'stripe' === $accurateorbitab_gateway ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Stripe is set only by a card payment made on the booking form.', 'accurateorbit-appointment-booking' ) );
		}
		// A payment method added by an extension can be chosen only while that extension offers it.
		$accurateorbitab_extra = array_keys( accurateorbitab_Stripe::accurateorbitab_extra_methods() );
		$accurateorbitab_other = in_array( $accurateorbitab_gateway, $accurateorbitab_extra, true );
		if ( $accurateorbitab_public && ! $accurateorbitab_other && ! in_array( $accurateorbitab_gateway, array( 'on_arrival', 'manual' ), true ) ) {
			return new WP_Error( 'accurateorbitab_payment_unavailable', __( 'Online checkout is not available right now. Choose another payment option.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		// Pay Later is off: a customer booking must pay online, by card or with another online payment method.
		if ( $accurateorbitab_public && $accurateorbitab_minor > 0 && ! $accurateorbitab_other && ! accurateorbitab_Stripe::accurateorbitab_pay_later_allowed() ) {
			return new WP_Error(
				'accurateorbitab_payment_required',
				accurateorbitab_Stripe::accurateorbitab_card_required() && array() === $accurateorbitab_extra
					? __( 'Pay by card to complete this booking.', 'accurateorbit-appointment-booking' )
					: __( 'Choose an online payment option to complete this booking.', 'accurateorbit-appointment-booking' ),
				array( 'status' => 402 )
			);
		}
		return true;
	}

	/**
	 * Decide which staff members may take a booking, in the order they are tried.
	 *
	 * Without the Staff addon a booking has no staff (0); an existing booking keeps its stored
	 * staff so history is never rewritten. With the addon, the booking needs an active member
	 * assigned to the service: a named member is never swapped for someone else, a single
	 * eligible member is assigned automatically, and "Any available" (0) tries the pool in
	 * round-robin order.
	 *
	 * @param int        $accurateorbitab_service_id Service ID.
	 * @param array|null $accurateorbitab_existing   Stored booking when editing.
	 * @param int        $accurateorbitab_requested  Requested staff ID, 0 for any.
	 * @param bool       $accurateorbitab_moved      True when the booking is new or its time changes.
	 * @param bool       $accurateorbitab_public     Customer-facing request.
	 * @return array|WP_Error Candidate IDs and whether the pick is automatic.
	 */
	private static function accurateorbitab_candidates( int $accurateorbitab_service_id, ?array $accurateorbitab_existing, int $accurateorbitab_requested, bool $accurateorbitab_moved, bool $accurateorbitab_public ) {
		$accurateorbitab_stored = $accurateorbitab_existing ? (int) $accurateorbitab_existing['accurateorbitab_staff_id'] : 0;
		if ( ! accurateorbitab_Addons::accurateorbitab_staff_enabled() ) {
			return array(
				'accurateorbitab_ids'  => array( $accurateorbitab_stored ),
				'accurateorbitab_auto' => false,
			);
		}
		if ( $accurateorbitab_existing && ! $accurateorbitab_moved && ( 0 === $accurateorbitab_requested || $accurateorbitab_requested === $accurateorbitab_stored ) ) {
			return array(
				'accurateorbitab_ids'  => array( $accurateorbitab_stored ),
				'accurateorbitab_auto' => false,
			);
		}
		$accurateorbitab_pool = accurateorbitab_Staff_Repository::accurateorbitab_pool( $accurateorbitab_service_id );
		if ( array() === $accurateorbitab_pool ) {
			return new WP_Error( 'accurateorbitab_no_staff', $accurateorbitab_public ? __( 'Online booking is not available for this service right now.', 'accurateorbit-appointment-booking' ) : __( 'Assign an active staff member to this service before booking it.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		if ( 0 === $accurateorbitab_requested && $accurateorbitab_stored > 0 ) {
			// Rescheduling keeps the original staff member when they can still take the service.
			$accurateorbitab_requested = $accurateorbitab_stored;
			if ( ! in_array( $accurateorbitab_stored, $accurateorbitab_pool, true ) ) {
				return new WP_Error( 'accurateorbitab_staff_changed', $accurateorbitab_public ? __( 'This appointment cannot be moved online. Please contact us to reschedule.', 'accurateorbit-appointment-booking' ) : __( 'The original staff member can no longer take this service. Choose another staff member.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
			}
		}
		if ( $accurateorbitab_requested > 0 ) {
			if ( ! in_array( $accurateorbitab_requested, $accurateorbitab_pool, true ) ) {
				return new WP_Error( 'accurateorbitab_staff_unavailable', __( 'That staff member cannot take this booking. Choose another staff member.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
			}
			return array(
				'accurateorbitab_ids'  => array( $accurateorbitab_requested ),
				'accurateorbitab_auto' => false,
			);
		}
		return array(
			'accurateorbitab_ids'  => accurateorbitab_Staff_Repository::accurateorbitab_rotation( $accurateorbitab_service_id, $accurateorbitab_pool ),
			'accurateorbitab_auto' => true,
		);
	}

	/**
	 * Check that one candidate can take the requested time. Runs inside the booking transaction.
	 *
	 * @param int               $accurateorbitab_staff_id  Candidate staff ID, 0 for a booking without staff.
	 * @param array             $accurateorbitab_service   Service row.
	 * @param DateTimeImmutable $accurateorbitab_start     Local start.
	 * @param string            $accurateorbitab_start_utc UTC start.
	 * @param string            $accurateorbitab_end_utc   UTC end.
	 * @param int               $accurateorbitab_id        Booking being edited, 0 for new.
	 * @param bool              $accurateorbitab_public    Customer-facing request.
	 * @param array             $accurateorbitab_input Booking input.
	 * @return true|WP_Error True when free.
	 */
	private static function accurateorbitab_candidate_free( int $accurateorbitab_staff_id, array $accurateorbitab_service, DateTimeImmutable $accurateorbitab_start, string $accurateorbitab_start_utc, string $accurateorbitab_end_utc, int $accurateorbitab_id, bool $accurateorbitab_public, array $accurateorbitab_input ) {
		global $wpdb;
		if ( $accurateorbitab_staff_id > 0 && ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'staff' ), $accurateorbitab_staff_id ) ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Select a staff member.', 'accurateorbit-appointment-booking' ) );
		}
		if ( $accurateorbitab_public ) {
			$accurateorbitab_available = self::accurateorbitab_slots_for( (int) $accurateorbitab_service['accurateorbitab_id'], $accurateorbitab_start->format( 'Y-m-d' ), $accurateorbitab_staff_id, $accurateorbitab_id, $accurateorbitab_input );
			// A day service starts at midnight, so it may still be booked during its first day.
			$accurateorbitab_past = accurateorbitab_Service_Repository::accurateorbitab_is_day_service( $accurateorbitab_service ) ? $accurateorbitab_start->format( 'Y-m-d' ) < wp_date( 'Y-m-d' ) : $accurateorbitab_start->getTimestamp() <= time();
			if ( $accurateorbitab_past || $accurateorbitab_start > new DateTimeImmutable( '+1 year', wp_timezone() ) || is_wp_error( $accurateorbitab_available ) || ! in_array( $accurateorbitab_start->format( 'Y-m-d H:i' ), array_column( $accurateorbitab_available['accurateorbitab_slots'], 'accurateorbitab_start' ), true ) ) {
				return new WP_Error( 'accurateorbitab_unavailable', __( 'That time is no longer available. Choose another slot.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
			}
		}
		$accurateorbitab_scope    = self::accurateorbitab_scope( $accurateorbitab_staff_id, (int) $accurateorbitab_service['accurateorbitab_id'] );
		$accurateorbitab_conflict = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_staff_id, accurateorbitab_service_id, accurateorbitab_start_utc AS accurateorbitab_actual_start, accurateorbitab_end_utc AS accurateorbitab_actual_end FROM %i WHERE (%d = 0 OR accurateorbitab_staff_id = %d OR accurateorbitab_staff_id = 0) AND (%d = 0 OR accurateorbitab_service_id = %d) AND accurateorbitab_status <> %s AND accurateorbitab_id <> %d AND accurateorbitab_start_utc < %s AND accurateorbitab_end_utc > %s FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_scope['accurateorbitab_by_staff'], $accurateorbitab_scope['accurateorbitab_staff_id'], $accurateorbitab_scope['accurateorbitab_by_service'], $accurateorbitab_scope['accurateorbitab_service_id'], 'cancelled', $accurateorbitab_id, $accurateorbitab_end_utc, $accurateorbitab_start_utc ), ARRAY_A );
		if ( self::accurateorbitab_conflicts( $accurateorbitab_conflict, $accurateorbitab_service, $accurateorbitab_staff_id, $accurateorbitab_start, new DateTimeImmutable( $accurateorbitab_end_utc, new DateTimeZone( 'UTC' ) ), $accurateorbitab_id, $accurateorbitab_input ) ) {
			return new WP_Error( 'accurateorbitab_overlap', __( 'That time overlaps another appointment.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		// Locked slots close the business for everyone.
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_start_utc < %s AND accurateorbitab_end_utc > %s LIMIT 1', accurateorbitab_Database::accurateorbitab_table( 'time_locks' ), $accurateorbitab_end_utc, $accurateorbitab_start_utc ) ) ) {
			return new WP_Error( 'accurateorbitab_locked', __( 'That time is locked.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Filter appointment conflicts for a candidate interval. Breaks and locks remain exclusive.
	 *
	 * @param array|null        $accurateorbitab_rows Overlapping records.
	 * @param array             $accurateorbitab_service Service.
	 * @param int               $accurateorbitab_staff_id Candidate staff.
	 * @param DateTimeImmutable $accurateorbitab_start Candidate start.
	 * @param DateTimeImmutable $accurateorbitab_end Candidate end.
	 * @param int               $accurateorbitab_exclude_id Appointment being edited.
	 * @param array|null        $accurateorbitab_input Booking input for writes, or null for availability.
	 * @return bool Whether the candidate is occupied.
	 */
	private static function accurateorbitab_conflicts( ?array $accurateorbitab_rows, array $accurateorbitab_service, int $accurateorbitab_staff_id, DateTimeImmutable $accurateorbitab_start, DateTimeImmutable $accurateorbitab_end, int $accurateorbitab_exclude_id, ?array $accurateorbitab_input = null ): bool {
		if ( null === $accurateorbitab_rows ) {
			return true;
		}
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			if ( ! isset( $accurateorbitab_row['accurateorbitab_id'] ) ) {
				return true;
			}
		}
		return (bool) apply_filters( 'accurateorbitab_interval_conflict', ! empty( $accurateorbitab_rows ), $accurateorbitab_rows, $accurateorbitab_service, $accurateorbitab_staff_id, $accurateorbitab_start, $accurateorbitab_end, $accurateorbitab_exclude_id, $accurateorbitab_input );
	}

	/**
	 * Which stored bookings compete with a booking for the same time.
	 *
	 * With the Staff addon: the staff member's own bookings for any service, plus bookings
	 * that have no staff (they could belong to anyone, so they block everyone).
	 * Without it: every booking when one calendar is shared across services, otherwise only
	 * bookings of the same service.
	 *
	 * The queries keep one fixed SQL string; these values switch each filter on (1) or off (0).
	 *
	 * @param int $accurateorbitab_staff_id   Staff ID.
	 * @param int $accurateorbitab_service_id Service ID.
	 * @return array Filter switches and the IDs they compare.
	 */
	private static function accurateorbitab_scope( int $accurateorbitab_staff_id, int $accurateorbitab_service_id ): array {
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		$accurateorbitab_staff    = accurateorbitab_Addons::accurateorbitab_staff_enabled();
		$accurateorbitab_shared   = ! $accurateorbitab_staff && is_array( $accurateorbitab_settings ) && ! empty( $accurateorbitab_settings['accurateorbitab_shared_calendar'] );
		return array(
			'accurateorbitab_by_staff'   => $accurateorbitab_staff ? 1 : 0,
			'accurateorbitab_staff_id'   => $accurateorbitab_staff_id,
			'accurateorbitab_by_service' => $accurateorbitab_staff || $accurateorbitab_shared ? 0 : 1,
			'accurateorbitab_service_id' => $accurateorbitab_service_id,
		);
	}

	/**
	 * Price an existing appointment again after staff change its service, staff member or time.
	 *
	 * Runs accurateorbitab_booking_price as for a new booking, with accurateorbitab_reprice_id in the
	 * input so extensions use what the booking already took (people, extras, coupon) instead of the
	 * booking form. Nothing is saved here.
	 *
	 * @param array $accurateorbitab_input    Booking input (accurateorbitab_start, local time).
	 * @param int   $accurateorbitab_id       Appointment ID.
	 * @param array $accurateorbitab_service  Service it is moved to (or keeps).
	 * @param int   $accurateorbitab_staff_id Staff member who takes it, 0 without staff.
	 * @return string|WP_Error Price, two decimals.
	 */
	private static function accurateorbitab_edit_price( array $accurateorbitab_input, int $accurateorbitab_id, array $accurateorbitab_service, int $accurateorbitab_staff_id ) {
		// Extension data sent with the edit (for example a new number of people) is passed on;
		// whatever it leaves out, extensions read from what the booking already took.
		$accurateorbitab_priced                                      = $accurateorbitab_input;
		$accurateorbitab_priced['accurateorbitab_assigned_staff_id'] = $accurateorbitab_staff_id;
		$accurateorbitab_priced['accurateorbitab_reprice_id']        = $accurateorbitab_id;
		/** This filter is documented in accurateorbitab_save_locked() below. */
		$accurateorbitab_price = apply_filters( 'accurateorbitab_booking_price', $accurateorbitab_service['accurateorbitab_price'], $accurateorbitab_priced, $accurateorbitab_service, false );
		if ( is_wp_error( $accurateorbitab_price ) ) {
			return $accurateorbitab_price;
		}
		return number_format( max( 0, round( (float) $accurateorbitab_price, 2 ) ), 2, '.', '' );
	}

	/**
	 * Whether extension data sent with a staff edit changes the price (for example another number of
	 * people), so the edit is priced again even when service, staff and time stay.
	 *
	 * @param int   $accurateorbitab_id    Appointment ID.
	 * @param array $accurateorbitab_input Edit input with accurateorbitab_extensions.
	 * @return bool
	 */
	private static function accurateorbitab_edit_changes( int $accurateorbitab_id, array $accurateorbitab_input ): bool {
		/**
		 * Filters whether a staff edit changes what an extension prices, so it is priced again.
		 *
		 * @param bool  $accurateorbitab_changed False when only the main plugin's fields count.
		 * @param int   $accurateorbitab_id      Appointment ID.
		 * @param array $accurateorbitab_input   Edit input, including accurateorbitab_extensions.
		 */
		return (bool) apply_filters( 'accurateorbitab_edit_reprices', false, $accurateorbitab_id, $accurateorbitab_input );
	}

	/**
	 * What an edit would do to the price, without saving it (for the admin edit drawer).
	 *
	 * @param int   $accurateorbitab_id    Appointment ID.
	 * @param array $accurateorbitab_input accurateorbitab_service_id, accurateorbitab_staff_id and accurateorbitab_start.
	 * @return array|WP_Error Whether the price is worked out again, the price before and after, and the
	 *                        order's total before and after with what was already paid.
	 */
	public static function accurateorbitab_price_preview( int $accurateorbitab_id, array $accurateorbitab_input ) {
		global $wpdb;
		$accurateorbitab_row = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_service_id, accurateorbitab_staff_id, accurateorbitab_start_utc, accurateorbitab_price FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_id ), ARRAY_A );
		if ( ! $accurateorbitab_row ) {
			return new WP_Error( 'accurateorbitab_not_found', __( 'That appointment was not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		$accurateorbitab_service = accurateorbitab_Service_Repository::accurateorbitab_service( (int) ( $accurateorbitab_input['accurateorbitab_service_id'] ?? 0 ) );
		if ( is_wp_error( $accurateorbitab_service ) ) {
			return $accurateorbitab_service;
		}
		$accurateorbitab_start = self::accurateorbitab_parse( (string) ( $accurateorbitab_input['accurateorbitab_start'] ?? '' ) );
		if ( is_wp_error( $accurateorbitab_start ) ) {
			return $accurateorbitab_start;
		}
		// "Any available" keeps the staff member the booking has; the save may still pick another one.
		$accurateorbitab_staff  = max( 0, (int) ( $accurateorbitab_input['accurateorbitab_staff_id'] ?? 0 ) );
		$accurateorbitab_staff  = $accurateorbitab_staff > 0 ? $accurateorbitab_staff : (int) $accurateorbitab_row['accurateorbitab_staff_id'];
		$accurateorbitab_before = number_format( (float) $accurateorbitab_row['accurateorbitab_price'], 2, '.', '' );
		$accurateorbitab_change = (int) $accurateorbitab_row['accurateorbitab_service_id'] !== (int) $accurateorbitab_service['accurateorbitab_id']
			|| self::accurateorbitab_edit_changes( $accurateorbitab_id, $accurateorbitab_input )
			|| $accurateorbitab_staff !== (int) $accurateorbitab_row['accurateorbitab_staff_id']
			|| $accurateorbitab_start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) !== $accurateorbitab_row['accurateorbitab_start_utc'];
		$accurateorbitab_after  = $accurateorbitab_before;
		if ( $accurateorbitab_change ) {
			$accurateorbitab_after = self::accurateorbitab_edit_price(
				array( 'accurateorbitab_start' => $accurateorbitab_start->format( 'Y-m-d H:i' ) ) + $accurateorbitab_input,
				$accurateorbitab_id,
				$accurateorbitab_service,
				$accurateorbitab_staff
			);
			if ( is_wp_error( $accurateorbitab_after ) ) {
				return $accurateorbitab_after;
			}
		}
		$accurateorbitab_order = $wpdb->get_row( $wpdb->prepare( 'SELECT o.accurateorbitab_total, o.accurateorbitab_paid_amount, o.accurateorbitab_payment_status FROM %i o INNER JOIN %i i ON i.accurateorbitab_order_id = o.accurateorbitab_id WHERE i.accurateorbitab_appointment_id = %d', accurateorbitab_Database::accurateorbitab_table( 'orders' ), accurateorbitab_Database::accurateorbitab_table( 'order_items' ), $accurateorbitab_id ), ARRAY_A );
		$accurateorbitab_total = $accurateorbitab_order ? (int) round( (float) $accurateorbitab_order['accurateorbitab_total'] * 100 ) : (int) round( (float) $accurateorbitab_before * 100 );
		$accurateorbitab_next  = $accurateorbitab_total - (int) round( (float) $accurateorbitab_before * 100 ) + (int) round( (float) $accurateorbitab_after * 100 );
		$accurateorbitab_paid  = $accurateorbitab_order && null !== $accurateorbitab_order['accurateorbitab_paid_amount'] && in_array( $accurateorbitab_order['accurateorbitab_payment_status'], array( 'paid', 'partial' ), true ) ? number_format( (float) $accurateorbitab_order['accurateorbitab_paid_amount'], 2, '.', '' ) : null;
		return array(
			'accurateorbitab_repriced'     => $accurateorbitab_change,
			'accurateorbitab_price_before' => $accurateorbitab_before,
			'accurateorbitab_price_after'  => $accurateorbitab_after,
			'accurateorbitab_total_before' => number_format( $accurateorbitab_total / 100, 2, '.', '' ),
			'accurateorbitab_total_after'  => number_format( max( 0, $accurateorbitab_next ) / 100, 2, '.', '' ),
			'accurateorbitab_paid_amount'  => $accurateorbitab_paid,
			'accurateorbitab_currency'     => (string) ( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_currency'] ?? 'USD' ),
		);
	}

	/**
	 * Take the site-wide booking lock.
	 *
	 * A MySQL named lock serializes availability checks and inserts across connections,
	 * including bookings for different staff members and services. SQLite has no named
	 * locks (its emulated GET_LOCK() never returns 1) and already lets one writer in at a
	 * time, so the lock is skipped there.
	 *
	 * @return true|WP_Error True when held.
	 */
	public static function accurateorbitab_booking_lock() {
		global $wpdb;
		if ( ! self::accurateorbitab_uses_named_locks() ) {
			return true;
		}
		/**
		 * Filters how many seconds a booking waits for another booking to finish saving.
		 *
		 * @param int $accurateorbitab_seconds Wait in seconds.
		 */
		$accurateorbitab_wait = max( 0, (int) apply_filters( 'accurateorbitab_booking_lock_timeout', 10 ) );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::accurateorbitab_lock_name(), $accurateorbitab_wait ) ) ) {
			return new WP_Error( 'accurateorbitab_busy', __( 'Another booking is being saved. Try again in a moment.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Release the site-wide booking lock.
	 *
	 * @return void
	 */
	public static function accurateorbitab_booking_unlock(): void {
		global $wpdb;
		if ( ! self::accurateorbitab_uses_named_locks() ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::accurateorbitab_lock_name() ) );
	}

	/**
	 * Whether the database supports MySQL named locks (GET_LOCK / RELEASE_LOCK).
	 *
	 * False on SQLite (the SQLite Database Integration plugin and WordPress Playground define DB_ENGINE).
	 *
	 * @return bool
	 */
	public static function accurateorbitab_uses_named_locks(): bool {
		return ! ( defined( 'DB_ENGINE' ) && 'sqlite' === strtolower( (string) DB_ENGINE ) );
	}

	/**
	 * The booking lock name, unique per database and table prefix.
	 *
	 * @return string Lock name.
	 */
	public static function accurateorbitab_lock_name(): string {
		global $wpdb;
		return 'accurateorbitab_booking_' . md5( DB_NAME . '|' . $wpdb->prefix );
	}

	/**
	 * Parse a WordPress-local start time.
	 *
	 * @param string $accurateorbitab_value  value.
	 * @return mixed Operation result.
	 */
	private static function accurateorbitab_parse( string $accurateorbitab_value ) {
		$accurateorbitab_time = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $accurateorbitab_value, wp_timezone() );
		if ( ! $accurateorbitab_time || $accurateorbitab_time->format( 'Y-m-d H:i' ) !== $accurateorbitab_value ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a valid appointment time.', 'accurateorbit-appointment-booking' ) );
		}
		return $accurateorbitab_time;
	}

	/**
	 * Convert a local date bound into a UTC instant.
	 *
	 * @param string $accurateorbitab_value  value.
	 * @param bool   $accurateorbitab_next   next value.
	 * @return mixed Operation result.
	 */
	private static function accurateorbitab_bound( string $accurateorbitab_value, bool $accurateorbitab_next ) {
		$accurateorbitab_day = DateTimeImmutable::createFromFormat( '!Y-m-d', $accurateorbitab_value, wp_timezone() );
		if ( ! $accurateorbitab_day || $accurateorbitab_day->format( 'Y-m-d' ) !== $accurateorbitab_value ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a valid date.', 'accurateorbit-appointment-booking' ) );
		}
		if ( $accurateorbitab_next ) {
			$accurateorbitab_day = $accurateorbitab_day->modify( '+1 day' );
		}
		return $accurateorbitab_day->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Format a stored UTC instant in the WordPress timezone.
	 *
	 * @param string $accurateorbitab_utc  utc value.
	 * @return string Operation result.
	 */
	/**
	 * Convert a dashboard range into UTC bounds and a local date label.
	 *
	 * Month ranges use whole calendar months. Unknown ranges count every stored appointment.
	 *
	 * @param string $accurateorbitab_range         range value.
	 * @param string $accurateorbitab_custom_start  custom start value.
	 * @param string $accurateorbitab_custom_end    custom end value.
	 * @return array|WP_Error Operation result.
	 */
	private static function accurateorbitab_range_bounds( string $accurateorbitab_range, string $accurateorbitab_custom_start = '', string $accurateorbitab_custom_end = '' ) {
		$accurateorbitab_now  = new DateTimeImmutable( 'now', wp_timezone() );
		$accurateorbitab_from = new DateTimeImmutable( '1970-01-01 00:00:00', new DateTimeZone( 'UTC' ) );
		$accurateorbitab_to   = new DateTimeImmutable( '9999-12-31 00:00:00', new DateTimeZone( 'UTC' ) );
		if ( 'today' === $accurateorbitab_range ) {
			$accurateorbitab_from = $accurateorbitab_now->setTime( 0, 0 );
			$accurateorbitab_to   = $accurateorbitab_from->modify( '+1 day' );
		} elseif ( 'this_month' === $accurateorbitab_range ) {
			$accurateorbitab_from = $accurateorbitab_now->modify( 'first day of this month' )->setTime( 0, 0 );
			$accurateorbitab_to   = $accurateorbitab_from->modify( 'first day of next month' );
		} elseif ( 'last_3_months' === $accurateorbitab_range ) {
			$accurateorbitab_from = $accurateorbitab_now->modify( 'first day of this month' )->modify( '-2 months' )->setTime( 0, 0 );
			$accurateorbitab_to   = $accurateorbitab_now->modify( 'first day of next month' )->setTime( 0, 0 );
		} elseif ( 'last_6_months' === $accurateorbitab_range ) {
			$accurateorbitab_from = $accurateorbitab_now->modify( 'first day of this month' )->modify( '-5 months' )->setTime( 0, 0 );
			$accurateorbitab_to   = $accurateorbitab_now->modify( 'first day of next month' )->setTime( 0, 0 );
		} elseif ( 'this_year' === $accurateorbitab_range ) {
			$accurateorbitab_from = $accurateorbitab_now->setDate( (int) $accurateorbitab_now->format( 'Y' ), 1, 1 )->setTime( 0, 0 );
			$accurateorbitab_to   = $accurateorbitab_from->modify( '+1 year' );
		} elseif ( 'last_year' === $accurateorbitab_range ) {
			$accurateorbitab_from = $accurateorbitab_now->setDate( (int) $accurateorbitab_now->format( 'Y' ) - 1, 1, 1 )->setTime( 0, 0 );
			$accurateorbitab_to   = $accurateorbitab_from->modify( '+1 year' );
		} elseif ( 'custom' === $accurateorbitab_range ) {
			$accurateorbitab_from = DateTimeImmutable::createFromFormat( '!Y-m-d', $accurateorbitab_custom_start, wp_timezone() );
			$accurateorbitab_end  = DateTimeImmutable::createFromFormat( '!Y-m-d', $accurateorbitab_custom_end, wp_timezone() );
			if ( ! $accurateorbitab_from || $accurateorbitab_from->format( 'Y-m-d' ) !== $accurateorbitab_custom_start || ! $accurateorbitab_end || $accurateorbitab_end->format( 'Y-m-d' ) !== $accurateorbitab_custom_end || $accurateorbitab_custom_start > $accurateorbitab_custom_end ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a valid date range.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_to = $accurateorbitab_end->setTime( 0, 0 )->modify( '+1 day' );
		}
		$accurateorbitab_label = __( 'All time', 'accurateorbit-appointment-booking' );
		if ( 'all_time' !== $accurateorbitab_range ) {
			$accurateorbitab_label_start = wp_date( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_date_format'] ?? 'F j, Y', $accurateorbitab_from->getTimestamp() );
			$accurateorbitab_label_end   = wp_date( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_date_format'] ?? 'F j, Y', $accurateorbitab_to->getTimestamp() - 1 );
			$accurateorbitab_label       = $accurateorbitab_label_start === $accurateorbitab_label_end ? $accurateorbitab_label_start : $accurateorbitab_label_start . " \u{2013} " . $accurateorbitab_label_end;
		}
		return array(
			$accurateorbitab_from->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			$accurateorbitab_to->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			$accurateorbitab_label,
		);
	}

	/**
	 * Count appointments in a status and UTC window. Status "all" counts every status.
	 *
	 * @param string $accurateorbitab_status  status value.
	 * @param string $accurateorbitab_from    from value.
	 * @param string $accurateorbitab_to      to value.
	 * @return int Operation result.
	 */
	private static function accurateorbitab_count( string $accurateorbitab_status, string $accurateorbitab_from, string $accurateorbitab_to ): int {
		global $wpdb;
		if ( 'open' === $accurateorbitab_status ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_status IN (%s, %s) AND accurateorbitab_start_utc >= %s AND accurateorbitab_start_utc < %s', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), 'pending', 'confirmed', $accurateorbitab_from, $accurateorbitab_to ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_status <> \'draft\' AND (%s = %s OR accurateorbitab_status = %s) AND accurateorbitab_start_utc >= %s AND accurateorbitab_start_utc < %s', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_status, 'all', $accurateorbitab_status, $accurateorbitab_from, $accurateorbitab_to ) );
	}

	/**
	 * Return at most ten appointment rows for a dashboard list.
	 *
	 * @param string $accurateorbitab_status  status value.
	 * @param string $accurateorbitab_from    from value.
	 * @param string $accurateorbitab_to      to value.
	 * @return array Operation result.
	 */
	private static function accurateorbitab_preview( string $accurateorbitab_status, string $accurateorbitab_from, string $accurateorbitab_to ): array {
		global $wpdb;
		$accurateorbitab_appointments = accurateorbitab_Database::accurateorbitab_table( 'appointments' );
		$accurateorbitab_customers    = accurateorbitab_Database::accurateorbitab_table( 'customers' );
		$accurateorbitab_services     = accurateorbitab_Database::accurateorbitab_table( 'services' );
		$accurateorbitab_staff        = accurateorbitab_Database::accurateorbitab_table( 'staff' );
		if ( 'open' === $accurateorbitab_status ) {
			$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT a.accurateorbitab_id, a.accurateorbitab_start_utc, a.accurateorbitab_end_utc, a.accurateorbitab_duration_minutes, a.accurateorbitab_all_day, a.accurateorbitab_status, a.accurateorbitab_payment_status, a.accurateorbitab_payment_gateway, a.accurateorbitab_note, a.accurateorbitab_price, c.accurateorbitab_name AS accurateorbitab_customer_name, c.accurateorbitab_email AS accurateorbitab_email, c.accurateorbitab_phone AS accurateorbitab_phone, s.accurateorbitab_name AS accurateorbitab_service_name, st.accurateorbitab_name AS accurateorbitab_staff_name FROM %i a INNER JOIN %i c ON c.accurateorbitab_id = a.accurateorbitab_customer_id INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id LEFT JOIN %i st ON st.accurateorbitab_id = a.accurateorbitab_staff_id WHERE a.accurateorbitab_status IN (%s, %s) AND a.accurateorbitab_start_utc >= %s AND a.accurateorbitab_start_utc < %s ORDER BY a.accurateorbitab_start_utc ASC LIMIT 10', $accurateorbitab_appointments, $accurateorbitab_customers, $accurateorbitab_services, $accurateorbitab_staff, 'pending', 'confirmed', $accurateorbitab_from, $accurateorbitab_to ), ARRAY_A );
		} elseif ( 'attention' === $accurateorbitab_status ) {
			$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT a.accurateorbitab_id, a.accurateorbitab_start_utc, a.accurateorbitab_end_utc, a.accurateorbitab_duration_minutes, a.accurateorbitab_all_day, a.accurateorbitab_status, a.accurateorbitab_payment_status, a.accurateorbitab_payment_gateway, a.accurateorbitab_note, a.accurateorbitab_price, c.accurateorbitab_name AS accurateorbitab_customer_name, c.accurateorbitab_email AS accurateorbitab_email, c.accurateorbitab_phone AS accurateorbitab_phone, s.accurateorbitab_name AS accurateorbitab_service_name, st.accurateorbitab_name AS accurateorbitab_staff_name FROM %i a INNER JOIN %i c ON c.accurateorbitab_id = a.accurateorbitab_customer_id INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id LEFT JOIN %i st ON st.accurateorbitab_id = a.accurateorbitab_staff_id WHERE ( a.accurateorbitab_status = %s OR ( a.accurateorbitab_payment_status = %s AND a.accurateorbitab_status NOT IN (%s, %s, \'draft\') ) ) AND a.accurateorbitab_start_utc >= %s AND a.accurateorbitab_start_utc < %s ORDER BY a.accurateorbitab_start_utc ASC LIMIT 10', $accurateorbitab_appointments, $accurateorbitab_customers, $accurateorbitab_services, $accurateorbitab_staff, 'pending', 'pending', 'cancelled', 'no_show', $accurateorbitab_from, $accurateorbitab_to ), ARRAY_A );
		} else {
			$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT a.accurateorbitab_id, a.accurateorbitab_start_utc, a.accurateorbitab_end_utc, a.accurateorbitab_duration_minutes, a.accurateorbitab_all_day, a.accurateorbitab_status, a.accurateorbitab_payment_status, a.accurateorbitab_payment_gateway, a.accurateorbitab_note, a.accurateorbitab_price, c.accurateorbitab_name AS accurateorbitab_customer_name, c.accurateorbitab_email AS accurateorbitab_email, c.accurateorbitab_phone AS accurateorbitab_phone, s.accurateorbitab_name AS accurateorbitab_service_name, st.accurateorbitab_name AS accurateorbitab_staff_name FROM %i a INNER JOIN %i c ON c.accurateorbitab_id = a.accurateorbitab_customer_id INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id LEFT JOIN %i st ON st.accurateorbitab_id = a.accurateorbitab_staff_id WHERE a.accurateorbitab_status <> \'draft\' AND (%s = %s OR a.accurateorbitab_status = %s) AND a.accurateorbitab_start_utc >= %s AND a.accurateorbitab_start_utc < %s ORDER BY a.accurateorbitab_start_utc ASC LIMIT 10', $accurateorbitab_appointments, $accurateorbitab_customers, $accurateorbitab_services, $accurateorbitab_staff, $accurateorbitab_status, 'any', $accurateorbitab_status, $accurateorbitab_from, $accurateorbitab_to ), ARRAY_A );
		}
		$accurateorbitab_items = array();
		foreach ( is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array() as $accurateorbitab_row ) {
			$accurateorbitab_stamp                              = strtotime( $accurateorbitab_row['accurateorbitab_start_utc'] . ' UTC' );
			$accurateorbitab_row['accurateorbitab_start_local'] = self::accurateorbitab_local( $accurateorbitab_row['accurateorbitab_start_utc'] );
			$accurateorbitab_row['accurateorbitab_end_local']   = self::accurateorbitab_local( $accurateorbitab_row['accurateorbitab_end_utc'] );
			$accurateorbitab_row                                = self::accurateorbitab_day_fields( $accurateorbitab_row );
			$accurateorbitab_row['accurateorbitab_time_label']  = $accurateorbitab_row['accurateorbitab_all_day'] ? __( 'All day', 'accurateorbit-appointment-booking' ) : wp_date( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_time_format'] ?? 'h:i a', $accurateorbitab_stamp );
			$accurateorbitab_row['accurateorbitab_date_label']  = wp_date( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_date_format'] ?? 'F j, Y', $accurateorbitab_stamp );
			$accurateorbitab_row['accurateorbitab_staff_name']  = (string) $accurateorbitab_row['accurateorbitab_staff_name'];
			$accurateorbitab_items[]                            = $accurateorbitab_row;
		}
		return $accurateorbitab_items;
	}

	/**
	 * Return the services with the most appointments in the window.
	 *
	 * @param string $accurateorbitab_from  from value.
	 * @param string $accurateorbitab_to    to value.
	 * @return array Operation result.
	 */
	private static function accurateorbitab_top_services( string $accurateorbitab_from, string $accurateorbitab_to ): array {
		global $wpdb;
		$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT s.accurateorbitab_name AS accurateorbitab_name, COUNT(*) AS accurateorbitab_count FROM %i a INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id WHERE a.accurateorbitab_status <> \'draft\' AND a.accurateorbitab_start_utc >= %s AND a.accurateorbitab_start_utc < %s GROUP BY s.accurateorbitab_id, s.accurateorbitab_name ORDER BY accurateorbitab_count DESC, s.accurateorbitab_name ASC LIMIT 8', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), accurateorbitab_Database::accurateorbitab_table( 'services' ), $accurateorbitab_from, $accurateorbitab_to ), ARRAY_A );
		return is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array();
	}

	/**
	 * List staff who are working today, with today's pending and approved bookings.
	 *
	 * @param string $accurateorbitab_from  from value.
	 * @param string $accurateorbitab_to    to value.
	 * @return array Operation result.
	 */
	private static function accurateorbitab_agents( string $accurateorbitab_from, string $accurateorbitab_to ): array {
		global $wpdb;
		$accurateorbitab_day   = new DateTimeImmutable( 'today', wp_timezone() );
		$accurateorbitab_shift = accurateorbitab_Shifts::accurateorbitab_for_local_day( $accurateorbitab_day );
		if ( empty( $accurateorbitab_shift['accurateorbitab_working'] ) ) {
			return array(
				'accurateorbitab_items' => array(),
				'accurateorbitab_total' => 0,
			);
		}
		$accurateorbitab_window   = accurateorbitab_Shifts::accurateorbitab_window( $accurateorbitab_day, $accurateorbitab_shift );
		$accurateorbitab_open     = wp_date( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_time_format'] ?? 'h:i a', $accurateorbitab_window['accurateorbitab_open']->getTimestamp() );
		$accurateorbitab_close    = wp_date( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_time_format'] ?? 'h:i a', $accurateorbitab_window['accurateorbitab_close']->getTimestamp() );
		$accurateorbitab_staff    = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_name FROM %i ORDER BY accurateorbitab_name ASC, accurateorbitab_id ASC', accurateorbitab_Database::accurateorbitab_table( 'staff' ) ), ARRAY_A );
		$accurateorbitab_counts   = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_staff_id, COUNT(*) AS accurateorbitab_count FROM %i WHERE accurateorbitab_status IN (%s, %s) AND accurateorbitab_start_utc >= %s AND accurateorbitab_start_utc < %s GROUP BY accurateorbitab_staff_id', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), 'pending', 'confirmed', $accurateorbitab_from, $accurateorbitab_to ), ARRAY_A );
		$accurateorbitab_by_staff = array();
		foreach ( is_array( $accurateorbitab_counts ) ? $accurateorbitab_counts : array() as $accurateorbitab_count ) {
			$accurateorbitab_by_staff[ (int) $accurateorbitab_count['accurateorbitab_staff_id'] ] = (int) $accurateorbitab_count['accurateorbitab_count'];
		}
		$accurateorbitab_items = array();
		foreach ( is_array( $accurateorbitab_staff ) ? $accurateorbitab_staff : array() as $accurateorbitab_member ) {
			if ( count( $accurateorbitab_items ) >= 8 ) {
				break;
			}
			$accurateorbitab_items[] = array(
				'accurateorbitab_id'       => (int) $accurateorbitab_member['accurateorbitab_id'],
				'accurateorbitab_name'     => (string) $accurateorbitab_member['accurateorbitab_name'],
				'accurateorbitab_start'    => $accurateorbitab_open,
				'accurateorbitab_end'      => $accurateorbitab_close,
				'accurateorbitab_bookings' => $accurateorbitab_by_staff[ (int) $accurateorbitab_member['accurateorbitab_id'] ] ?? 0,
			);
		}
		return array(
			'accurateorbitab_items' => $accurateorbitab_items,
			'accurateorbitab_total' => is_array( $accurateorbitab_staff ) ? count( $accurateorbitab_staff ) : 0,
		);
	}

	/**
	 * List locked ranges that overlap a local date window.
	 *
	 * @param string $accurateorbitab_from  from value.
	 * @param string $accurateorbitab_to    to value.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_locks( string $accurateorbitab_from, string $accurateorbitab_to ): array {
		global $wpdb;
		$accurateorbitab_start = self::accurateorbitab_bound( $accurateorbitab_from, false );
		$accurateorbitab_end   = self::accurateorbitab_bound( $accurateorbitab_to, true );
		if ( is_wp_error( $accurateorbitab_start ) || is_wp_error( $accurateorbitab_end ) ) {
			return array();
		}
		$accurateorbitab_rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_start_utc, accurateorbitab_end_utc FROM %i WHERE accurateorbitab_start_utc < %s AND accurateorbitab_end_utc > %s ORDER BY accurateorbitab_start_utc ASC LIMIT 200', accurateorbitab_Database::accurateorbitab_table( 'time_locks' ), $accurateorbitab_end, $accurateorbitab_start ), ARRAY_A );
		$accurateorbitab_items = array();
		foreach ( is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array() as $accurateorbitab_row ) {
			$accurateorbitab_row['accurateorbitab_start_local'] = self::accurateorbitab_local( $accurateorbitab_row['accurateorbitab_start_utc'] );
			$accurateorbitab_row['accurateorbitab_end_local']   = self::accurateorbitab_local( $accurateorbitab_row['accurateorbitab_end_utc'] );
			$accurateorbitab_row                                = self::accurateorbitab_day_fields( $accurateorbitab_row );
			$accurateorbitab_items[]                            = $accurateorbitab_row;
		}
		return $accurateorbitab_items;
	}

	/**
	 * Block a staff range so it cannot be booked.
	 *
	 * @param string $accurateorbitab_start  start value.
	 * @param string $accurateorbitab_end    end value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_lock( string $accurateorbitab_start, string $accurateorbitab_end ) {
		global $wpdb;
		$accurateorbitab_from = self::accurateorbitab_parse( $accurateorbitab_start );
		$accurateorbitab_to   = self::accurateorbitab_parse( $accurateorbitab_end );
		if ( is_wp_error( $accurateorbitab_from ) || is_wp_error( $accurateorbitab_to ) || $accurateorbitab_to <= $accurateorbitab_from ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a valid lock range.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_start_utc = $accurateorbitab_from->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$accurateorbitab_end_utc   = $accurateorbitab_to->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		// Locked slots close the business for everyone, so they wait for in-flight bookings.
		$accurateorbitab_held_lock = self::accurateorbitab_booking_lock();
		if ( is_wp_error( $accurateorbitab_held_lock ) ) {
			return $accurateorbitab_held_lock;
		}
		try {
			return self::accurateorbitab_lock_locked( $accurateorbitab_start, $accurateorbitab_end, $accurateorbitab_start_utc, $accurateorbitab_end_utc );
		} finally {
			self::accurateorbitab_booking_unlock();
		}
	}

	/**
	 * Store a locked range while the booking lock is held.
	 *
	 * @param string $accurateorbitab_start     Local start.
	 * @param string $accurateorbitab_end       Local end.
	 * @param string $accurateorbitab_start_utc UTC start.
	 * @param string $accurateorbitab_end_utc   UTC end.
	 * @return array|WP_Error Saved range.
	 */
	private static function accurateorbitab_lock_locked( string $accurateorbitab_start, string $accurateorbitab_end, string $accurateorbitab_start_utc, string $accurateorbitab_end_utc ) {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$accurateorbitab_busy = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_status <> %s AND accurateorbitab_start_utc < %s AND accurateorbitab_end_utc > %s LIMIT 1', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), 'cancelled', $accurateorbitab_end_utc, $accurateorbitab_start_utc ) );
		$accurateorbitab_held = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_start_utc < %s AND accurateorbitab_end_utc > %s LIMIT 1', accurateorbitab_Database::accurateorbitab_table( 'time_locks' ), $accurateorbitab_end_utc, $accurateorbitab_start_utc ) );
		if ( $accurateorbitab_busy || $accurateorbitab_held ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'accurateorbitab_overlap', __( 'That time overlaps another appointment or locked slot.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		$accurateorbitab_saved = $wpdb->insert(
			accurateorbitab_Database::accurateorbitab_table( 'time_locks' ),
			array(
				'accurateorbitab_staff_id'   => 0,
				'accurateorbitab_start_utc'  => $accurateorbitab_start_utc,
				'accurateorbitab_end_utc'    => $accurateorbitab_end_utc,
				'accurateorbitab_created_at' => current_time( 'mysql', true ),
			)
		);
		if ( false === $accurateorbitab_saved ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$wpdb->query( 'COMMIT' );
		return array(
			'accurateorbitab_id'          => (int) $wpdb->insert_id,
			'accurateorbitab_start_local' => $accurateorbitab_start,
			'accurateorbitab_end_local'   => $accurateorbitab_end,
		);
	}

	/**
	 * Remove one locked range.
	 *
	 * @param int $accurateorbitab_id  id value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_unlock( int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_deleted = $wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'time_locks' ), array( 'accurateorbitab_id' => $accurateorbitab_id ), array( '%d' ) );
		if ( ! $accurateorbitab_deleted ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That locked time was not found.', 'accurateorbit-appointment-booking' ) );
		}
		return array( 'accurateorbitab_deleted' => true );
	}

	/**
	 * When an appointment takes place, as text in the site's date and time formats.
	 *
	 * A day service booking shows its date, or first and last dates, followed by "(All day)".
	 *
	 * @param array $accurateorbitab_row Appointment from accurateorbitab_get() or accurateorbitab_list().
	 * @return string
	 */
	public static function accurateorbitab_when_text( array $accurateorbitab_row ): string {
		$accurateorbitab_start = strtotime( (string) ( $accurateorbitab_row['accurateorbitab_start_utc'] ?? '' ) . ' UTC' );
		if ( ! $accurateorbitab_start ) {
			return (string) ( $accurateorbitab_row['accurateorbitab_start_local'] ?? '' );
		}
		$accurateorbitab_date_format = (string) get_option( 'date_format' );
		if ( empty( $accurateorbitab_row['accurateorbitab_all_day'] ) ) {
			return wp_date( $accurateorbitab_date_format . ' ' . get_option( 'time_format' ), $accurateorbitab_start );
		}
		$accurateorbitab_dates = wp_date( $accurateorbitab_date_format, $accurateorbitab_start );
		$accurateorbitab_end   = strtotime( (string) ( $accurateorbitab_row['accurateorbitab_end_utc'] ?? '' ) . ' UTC' );
		$accurateorbitab_last  = $accurateorbitab_end ? wp_date( $accurateorbitab_date_format, $accurateorbitab_end - DAY_IN_SECONDS / 2 ) : $accurateorbitab_dates;
		if ( $accurateorbitab_last !== $accurateorbitab_dates ) {
			/* translators: 1: first date of a day service booking, 2: its last date. */
			$accurateorbitab_dates = sprintf( __( '%1$s – %2$s', 'accurateorbit-appointment-booking' ), $accurateorbitab_dates, $accurateorbitab_last );
		}
		/* translators: 1: date or dates of a day service booking, 2: "All day". */
		return sprintf( __( '%1$s (%2$s)', 'accurateorbit-appointment-booking' ), $accurateorbitab_dates, __( 'All day', 'accurateorbit-appointment-booking' ) );
	}

	/**
	 * Add the all-day fields to an appointment row that has its local start and end.
	 *
	 * The all-day flag is true for a day service booking, and the last date is the last local date it
	 * covers (the day before its end at midnight); timed bookings end on their end date.
	 *
	 * @param array $accurateorbitab_row Appointment row.
	 * @return array
	 */
	public static function accurateorbitab_day_fields( array $accurateorbitab_row ): array {
		$accurateorbitab_row['accurateorbitab_all_day'] = ! empty( $accurateorbitab_row['accurateorbitab_all_day'] );
		$accurateorbitab_last                           = substr( (string) ( $accurateorbitab_row['accurateorbitab_end_local'] ?? '' ), 0, 10 );
		if ( $accurateorbitab_row['accurateorbitab_all_day'] ) {
			$accurateorbitab_date = DateTimeImmutable::createFromFormat( '!Y-m-d', $accurateorbitab_last, wp_timezone() );
			$accurateorbitab_last = $accurateorbitab_date ? $accurateorbitab_date->modify( '-1 day' )->format( 'Y-m-d' ) : $accurateorbitab_last;
		}
		$accurateorbitab_row['accurateorbitab_last_date'] = $accurateorbitab_last;
		return $accurateorbitab_row;
	}

	/**
	 * Format a stored UTC instant in the WordPress timezone.
	 *
	 * @param string $accurateorbitab_utc  utc value.
	 * @return string Operation result.
	 */
	private static function accurateorbitab_local( string $accurateorbitab_utc ): string {
		$accurateorbitab_time = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $accurateorbitab_utc, new DateTimeZone( 'UTC' ) );
		if ( ! $accurateorbitab_time ) {
			return $accurateorbitab_utc;
		}
		return $accurateorbitab_time->setTimezone( wp_timezone() )->format( 'Y-m-d H:i' );
	}
}
