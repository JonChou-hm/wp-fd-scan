<?php
/**
 * Separate financial orders and appointment links.
 *
 * @package accurateorbitab
 */

// Custom transactional tables require fresh reads and explicit writes; caching financial state is unsafe here.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
defined( 'ABSPATH' ) || exit;

/** Stores financial snapshots independently from appointment schedules. */
final class accurateorbitab_Order_Repository {
	/** Install and backfill idempotently during the versioned upgrade. */
	public static function accurateorbitab_install() {
		global $wpdb;
		// dbDelta() lives in an admin file that is not loaded during activation or the upgrade check.
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$accurateorbitab_orders  = accurateorbitab_Database::accurateorbitab_table( 'orders' );
		$accurateorbitab_items   = accurateorbitab_Database::accurateorbitab_table( 'order_items' );
		$accurateorbitab_charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $accurateorbitab_orders (
 accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 accurateorbitab_legacy_appointment_id bigint(20) unsigned DEFAULT NULL,
 accurateorbitab_customer_id bigint(20) unsigned NOT NULL,
 accurateorbitab_customer_name varchar(160) NOT NULL,
 accurateorbitab_email varchar(190) NOT NULL,
 accurateorbitab_currency varchar(10) NOT NULL,
 accurateorbitab_subtotal decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
 accurateorbitab_total decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
 accurateorbitab_payment_gateway varchar(20) NOT NULL DEFAULT 'on_arrival',
 accurateorbitab_payment_status varchar(20) NOT NULL DEFAULT 'pending',
 accurateorbitab_payment_date datetime DEFAULT NULL,
 accurateorbitab_paid_amount decimal(12,2) unsigned DEFAULT NULL,
 accurateorbitab_transaction_id varchar(100) DEFAULT NULL,
 accurateorbitab_payment_live tinyint(1) NOT NULL DEFAULT 0,
 accurateorbitab_status varchar(20) NOT NULL DEFAULT 'pending',
 accurateorbitab_notes text NOT NULL,
 accurateorbitab_created_at datetime NOT NULL,
 accurateorbitab_updated_at datetime NOT NULL,
 PRIMARY KEY  (accurateorbitab_id),
 UNIQUE KEY accurateorbitab_legacy (accurateorbitab_legacy_appointment_id),
 KEY accurateorbitab_created (accurateorbitab_created_at,accurateorbitab_id),
 KEY accurateorbitab_customer (accurateorbitab_customer_id),
 UNIQUE KEY accurateorbitab_transaction (accurateorbitab_transaction_id)
) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_items (
 accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 accurateorbitab_order_id bigint(20) unsigned NOT NULL,
 accurateorbitab_appointment_id bigint(20) unsigned NOT NULL,
 accurateorbitab_service_name varchar(160) NOT NULL,
 accurateorbitab_price decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
 PRIMARY KEY  (accurateorbitab_id),
 UNIQUE KEY accurateorbitab_appointment (accurateorbitab_appointment_id),
 KEY accurateorbitab_order (accurateorbitab_order_id)
) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		if ( $wpdb->last_error ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		$accurateorbitab_appointments = accurateorbitab_Database::accurateorbitab_table( 'appointments' );
		$accurateorbitab_customers    = accurateorbitab_Database::accurateorbitab_table( 'customers' );
		$accurateorbitab_services     = accurateorbitab_Database::accurateorbitab_table( 'services' );
		$accurateorbitab_settings     = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		$accurateorbitab_insert = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (accurateorbitab_legacy_appointment_id,accurateorbitab_customer_id,accurateorbitab_customer_name,accurateorbitab_email,accurateorbitab_currency,accurateorbitab_subtotal,accurateorbitab_total,accurateorbitab_payment_gateway,accurateorbitab_payment_status,accurateorbitab_status,accurateorbitab_notes,accurateorbitab_created_at,accurateorbitab_updated_at)
SELECT a.accurateorbitab_id,a.accurateorbitab_customer_id,c.accurateorbitab_name,c.accurateorbitab_email,%s,a.accurateorbitab_price,a.accurateorbitab_price,a.accurateorbitab_payment_gateway,a.accurateorbitab_payment_status,'pending','',a.accurateorbitab_created_at,a.accurateorbitab_updated_at FROM %i a INNER JOIN %i c ON c.accurateorbitab_id=a.accurateorbitab_customer_id LEFT JOIN %i i ON i.accurateorbitab_appointment_id=a.accurateorbitab_id LEFT JOIN %i o ON o.accurateorbitab_legacy_appointment_id=a.accurateorbitab_id WHERE i.accurateorbitab_id IS NULL AND o.accurateorbitab_id IS NULL",
				$accurateorbitab_orders,
				$accurateorbitab_settings['accurateorbitab_currency'] ?? 'USD',
				$accurateorbitab_appointments,
				$accurateorbitab_customers,
				$accurateorbitab_items,
				$accurateorbitab_orders
			)
		);
		$accurateorbitab_linked = false === $accurateorbitab_insert ? false : $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (accurateorbitab_order_id,accurateorbitab_appointment_id,accurateorbitab_service_name,accurateorbitab_price) SELECT o.accurateorbitab_id,a.accurateorbitab_id,s.accurateorbitab_name,a.accurateorbitab_price FROM %i a INNER JOIN %i o ON o.accurateorbitab_legacy_appointment_id=a.accurateorbitab_id INNER JOIN %i s ON s.accurateorbitab_id=a.accurateorbitab_service_id LEFT JOIN %i i ON i.accurateorbitab_appointment_id=a.accurateorbitab_id WHERE i.accurateorbitab_id IS NULL', $accurateorbitab_items, $accurateorbitab_appointments, $accurateorbitab_orders, $accurateorbitab_services, $accurateorbitab_items ) );
		if ( false === $accurateorbitab_linked || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		return true;
	}

	/**
	 * Create an order in the caller booking transaction.
	 *
	 * @param int $accurateorbitab_appointment_id Appointment ID.
	 */
	public static function accurateorbitab_create( int $accurateorbitab_appointment_id ) {
		global $wpdb;
		$accurateorbitab_existing = self::accurateorbitab_for_appointment( $accurateorbitab_appointment_id );
		if ( $accurateorbitab_existing ) {
			return $accurateorbitab_existing; }
		$accurateorbitab_booking = accurateorbitab_Appointment_Repository::accurateorbitab_get( $accurateorbitab_appointment_id );
		if ( is_wp_error( $accurateorbitab_booking ) ) {
			return $accurateorbitab_booking; }
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		$accurateorbitab_now      = current_time( 'mysql', true );
		/**
		 * Filters the subtotal (before discounts), total and line price of a new order.
		 *
		 * @param array $accurateorbitab_amounts        Keys subtotal, total and item (the order line's price),
		 *                                              all the booking price.
		 * @param int   $accurateorbitab_appointment_id Appointment ID.
		 */
		$accurateorbitab_amounts = (array) apply_filters(
			'accurateorbitab_order_amounts',
			array(
				'subtotal' => $accurateorbitab_booking['accurateorbitab_price'],
				'total'    => $accurateorbitab_booking['accurateorbitab_price'],
				'item'     => $accurateorbitab_booking['accurateorbitab_price'],
			),
			$accurateorbitab_appointment_id
		);
		$accurateorbitab_saved   = $wpdb->insert(
			accurateorbitab_Database::accurateorbitab_table( 'orders' ),
			array(
				'accurateorbitab_customer_id'     => $accurateorbitab_booking['accurateorbitab_customer_id'],
				'accurateorbitab_customer_name'   => $accurateorbitab_booking['accurateorbitab_customer_name'],
				'accurateorbitab_email'           => $accurateorbitab_booking['accurateorbitab_email'],
				'accurateorbitab_currency'        => $accurateorbitab_settings['accurateorbitab_currency'] ?? 'USD',
				'accurateorbitab_subtotal'        => number_format( max( 0, (float) ( $accurateorbitab_amounts['subtotal'] ?? $accurateorbitab_booking['accurateorbitab_price'] ) ), 2, '.', '' ),
				'accurateorbitab_total'           => number_format( max( 0, (float) ( $accurateorbitab_amounts['total'] ?? $accurateorbitab_booking['accurateorbitab_price'] ) ), 2, '.', '' ),
				'accurateorbitab_payment_gateway' => $accurateorbitab_booking['accurateorbitab_payment_gateway'],
				'accurateorbitab_payment_status'  => $accurateorbitab_booking['accurateorbitab_payment_status'],
				// The order of a draft booking is a draft too, hidden until the booking is published.
				'accurateorbitab_status'          => 'draft' === (string) $accurateorbitab_booking['accurateorbitab_status'] ? 'draft' : self::accurateorbitab_status_for_payment( (string) $accurateorbitab_booking['accurateorbitab_payment_status'], 'pending' ),
				'accurateorbitab_notes'           => '',
				'accurateorbitab_created_at'      => $accurateorbitab_now,
				'accurateorbitab_updated_at'      => $accurateorbitab_now,
			)
		);
		if ( false === $accurateorbitab_saved ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		$accurateorbitab_id = (int) $wpdb->insert_id;
		// A booking paid in full (card, or marked paid by staff) records the amount received.
		if ( 'paid' === $accurateorbitab_booking['accurateorbitab_payment_status'] && false === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET accurateorbitab_paid_amount = accurateorbitab_total WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_id ) ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		if ( false === $wpdb->insert(
			accurateorbitab_Database::accurateorbitab_table( 'order_items' ),
			array(
				'accurateorbitab_order_id'       => $accurateorbitab_id,
				'accurateorbitab_appointment_id' => $accurateorbitab_appointment_id,
				'accurateorbitab_service_name'   => $accurateorbitab_booking['accurateorbitab_service_name'],
				'accurateorbitab_price'          => number_format( max( 0, (float) ( $accurateorbitab_amounts['item'] ?? $accurateorbitab_booking['accurateorbitab_price'] ) ), 2, '.', '' ),
			)
		) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		return $accurateorbitab_id;
	}

	/**
	 * After staff re-price an appointment: update its order line and add the order up again, inside
	 * the caller's booking transaction.
	 *
	 * The line keeps the price before discount and tax (accurateorbitab_order_amounts, as for a new
	 * order), the subtotal adds up the lines and the total adds up the appointments' prices. Money
	 * already paid never changes: an order with an Amount paid becomes Partial while something is
	 * still owed and Paid when it is covered, and its appointments follow.
	 *
	 * @param int    $accurateorbitab_appointment_id Appointment ID (already saved with its new price).
	 * @param string $accurateorbitab_price          New appointment price, two decimals.
	 * @param string $accurateorbitab_service_name   Name of the service it now has.
	 * @return true|WP_Error
	 */
	public static function accurateorbitab_reprice_line( int $accurateorbitab_appointment_id, string $accurateorbitab_price, string $accurateorbitab_service_name ) {
		global $wpdb;
		$accurateorbitab_orders = accurateorbitab_Database::accurateorbitab_table( 'orders' );
		$accurateorbitab_items  = accurateorbitab_Database::accurateorbitab_table( 'order_items' );
		$accurateorbitab_id     = self::accurateorbitab_for_appointment( $accurateorbitab_appointment_id );
		if ( ! $accurateorbitab_id ) {
			return true;
		}
		$accurateorbitab_order = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_paid_amount, accurateorbitab_payment_status, accurateorbitab_status FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', $accurateorbitab_orders, $accurateorbitab_id ), ARRAY_A );
		if ( ! $accurateorbitab_order ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		/** This filter is documented in accurateorbitab_create() above; it also runs when an edit re-prices a booking. */
		$accurateorbitab_amounts = (array) apply_filters(
			'accurateorbitab_order_amounts',
			array(
				'subtotal' => $accurateorbitab_price,
				'total'    => $accurateorbitab_price,
				'item'     => $accurateorbitab_price,
			),
			$accurateorbitab_appointment_id
		);
		$accurateorbitab_line    = $wpdb->update(
			$accurateorbitab_items,
			array(
				'accurateorbitab_service_name' => $accurateorbitab_service_name,
				'accurateorbitab_price'        => number_format( max( 0, (float) ( $accurateorbitab_amounts['item'] ?? $accurateorbitab_price ) ), 2, '.', '' ),
			),
			array( 'accurateorbitab_appointment_id' => $accurateorbitab_appointment_id )
		);
		if ( false === $accurateorbitab_line ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$accurateorbitab_subtotal = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(accurateorbitab_price) FROM %i WHERE accurateorbitab_order_id = %d', $accurateorbitab_items, $accurateorbitab_id ) );
		$accurateorbitab_total    = (float) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM(a.accurateorbitab_price) FROM %i a INNER JOIN %i i ON i.accurateorbitab_appointment_id = a.accurateorbitab_id'
				. ' WHERE i.accurateorbitab_order_id = %d',
				accurateorbitab_Database::accurateorbitab_table( 'appointments' ),
				$accurateorbitab_items,
				$accurateorbitab_id
			)
		);
		$accurateorbitab_data     = array(
			'accurateorbitab_subtotal'   => number_format( max( 0, $accurateorbitab_subtotal ), 2, '.', '' ),
			'accurateorbitab_total'      => number_format( max( 0, $accurateorbitab_total ), 2, '.', '' ),
			'accurateorbitab_updated_at' => current_time( 'mysql', true ),
		);
		$accurateorbitab_status   = (string) $accurateorbitab_order['accurateorbitab_payment_status'];
		if ( null !== $accurateorbitab_order['accurateorbitab_paid_amount'] && in_array( $accurateorbitab_status, array( 'paid', 'partial' ), true ) ) {
			$accurateorbitab_owed                                   = (int) round( max( 0, $accurateorbitab_total ) * 100 ) > (int) round( (float) $accurateorbitab_order['accurateorbitab_paid_amount'] * 100 );
			$accurateorbitab_status                                 = $accurateorbitab_owed ? 'partial' : 'paid';
			$accurateorbitab_data['accurateorbitab_payment_status'] = $accurateorbitab_status;
		}
		$accurateorbitab_data['accurateorbitab_status'] = self::accurateorbitab_status_for_payment( $accurateorbitab_status, (string) $accurateorbitab_order['accurateorbitab_status'] );
		if ( false === $wpdb->update( $accurateorbitab_orders, $accurateorbitab_data, array( 'accurateorbitab_id' => $accurateorbitab_id ) ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		// Appointments show their order's payment status.
		if ( $accurateorbitab_status !== $accurateorbitab_order['accurateorbitab_payment_status'] ) {
			$accurateorbitab_moved = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET accurateorbitab_payment_status = %s WHERE accurateorbitab_id IN'
					. ' (SELECT accurateorbitab_appointment_id FROM %i WHERE accurateorbitab_order_id = %d)',
					accurateorbitab_Database::accurateorbitab_table( 'appointments' ),
					$accurateorbitab_status,
					$accurateorbitab_items,
					$accurateorbitab_id
				)
			);
			if ( false === $accurateorbitab_moved ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		return true;
	}

	/**
	 * Permanently delete an order together with its appointments, their answers and notification log.
	 *
	 * The order is the parent record of a booking, so deleting it is the only way bookings are removed
	 * from the admin. Everything happens in one transaction.
	 *
	 * @param int $accurateorbitab_id Order ID.
	 * @return true|WP_Error
	 */
	public static function accurateorbitab_delete( int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_orders = accurateorbitab_Database::accurateorbitab_table( 'orders' );
		$accurateorbitab_items  = accurateorbitab_Database::accurateorbitab_table( 'order_items' );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$accurateorbitab_exists = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', $accurateorbitab_orders, $accurateorbitab_id ) );
		if ( ! $accurateorbitab_exists ) {
			$wpdb->query( 'ROLLBACK' );
			return $wpdb->last_error ? accurateorbitab_Service_Repository::accurateorbitab_db_error() : new WP_Error( 'accurateorbitab_not_found', __( 'Order not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		$accurateorbitab_appointments = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT accurateorbitab_appointment_id FROM %i WHERE accurateorbitab_order_id = %d FOR UPDATE', $accurateorbitab_items, $accurateorbitab_id ) ) );
		/**
		 * Fires inside the delete transaction, before an order and its appointments are removed.
		 *
		 * @param int   $accurateorbitab_id           Order ID.
		 * @param int[] $accurateorbitab_appointments Appointment IDs of the order.
		 */
		do_action( 'accurateorbitab_before_order_delete', $accurateorbitab_id, $accurateorbitab_appointments );
		foreach ( $accurateorbitab_appointments as $accurateorbitab_appointment ) {
			foreach ( array( 'appointment_fields', 'notification_log' ) as $accurateorbitab_related ) {
				if ( false === $wpdb->delete( accurateorbitab_Database::accurateorbitab_table( $accurateorbitab_related ), array( 'accurateorbitab_appointment_id' => $accurateorbitab_appointment ), array( '%d' ) ) ) {
					$wpdb->query( 'ROLLBACK' );
					return accurateorbitab_Service_Repository::accurateorbitab_db_error();
				}
			}
			// The appointment may already be gone (deleted by an earlier version); that is fine.
			if ( false === $wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'appointments' ), array( 'accurateorbitab_id' => $accurateorbitab_appointment ), array( '%d' ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		if ( false === $wpdb->delete( $accurateorbitab_items, array( 'accurateorbitab_order_id' => $accurateorbitab_id ), array( '%d' ) ) || 1 !== $wpdb->delete( $accurateorbitab_orders, array( 'accurateorbitab_id' => $accurateorbitab_id ), array( '%d' ) ) || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return true;
	}

	/**
	 * Find the linked order.
	 *
	 * @param int $accurateorbitab_id Appointment ID.
	 */
	public static function accurateorbitab_for_appointment( int $accurateorbitab_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_order_id FROM %i WHERE accurateorbitab_appointment_id=%d', accurateorbitab_Database::accurateorbitab_table( 'order_items' ), $accurateorbitab_id ) );
	}

	/**
	 * Read an order with linked appointments.
	 *
	 * @param int $accurateorbitab_id Order ID.
	 */
	public static function accurateorbitab_get( int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_id=%d', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_id ), ARRAY_A );
		if ( ! $accurateorbitab_row ) {
			return new WP_Error( 'accurateorbitab_not_found', __( 'Order not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) ); }
		$accurateorbitab_row['accurateorbitab_number'] = 'ORD-' . str_pad( (string) $accurateorbitab_id, 6, '0', STR_PAD_LEFT );
		// Card payments link to the payment in the Stripe Dashboard (test or live, as the payment was made).
		$accurateorbitab_row['accurateorbitab_transaction_url'] = 'stripe' === $accurateorbitab_row['accurateorbitab_payment_gateway'] && ! empty( $accurateorbitab_row['accurateorbitab_transaction_id'] )
			? 'https://dashboard.stripe.com/' . ( empty( $accurateorbitab_row['accurateorbitab_payment_live'] ) ? 'test/' : '' ) . 'payments/' . rawurlencode( $accurateorbitab_row['accurateorbitab_transaction_id'] )
			: '';
		// What the order still asks for: its total less the share of its cancelled appointments.
		$accurateorbitab_row['accurateorbitab_owed']  = number_format( (float) accurateorbitab_Order_Payments::accurateorbitab_owed_for( $accurateorbitab_id ), 2, '.', '' );
		$accurateorbitab_row['accurateorbitab_phone'] = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_phone FROM %i WHERE accurateorbitab_id=%d', accurateorbitab_Database::accurateorbitab_table( 'customers' ), $accurateorbitab_row['accurateorbitab_customer_id'] ) );
		$accurateorbitab_row['accurateorbitab_items'] = $wpdb->get_results( $wpdb->prepare( 'SELECT i.*,a.accurateorbitab_start_utc,a.accurateorbitab_end_utc,a.accurateorbitab_duration_minutes,a.accurateorbitab_all_day,a.accurateorbitab_status AS accurateorbitab_appointment_status,st.accurateorbitab_name AS accurateorbitab_staff_name FROM %i i LEFT JOIN %i a ON a.accurateorbitab_id=i.accurateorbitab_appointment_id LEFT JOIN %i st ON st.accurateorbitab_id=a.accurateorbitab_staff_id WHERE i.accurateorbitab_order_id=%d ORDER BY i.accurateorbitab_id LIMIT 100', accurateorbitab_Database::accurateorbitab_table( 'order_items' ), accurateorbitab_Database::accurateorbitab_table( 'appointments' ), accurateorbitab_Database::accurateorbitab_table( 'staff' ), $accurateorbitab_id ), ARRAY_A );
		/**
		 * Filters one order as the admin screens show it.
		 *
		 * @param array $accurateorbitab_row Order with its items.
		 */
		return (array) apply_filters( 'accurateorbitab_order', $accurateorbitab_row );
	}

	/**
	 * List paginated orders.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Validated filters.
	 */
	public static function accurateorbitab_list( WP_REST_Request $accurateorbitab_request ): array {
		global $wpdb;
		$accurateorbitab_page    = max( 1, min( 10000, (int) $accurateorbitab_request->get_param( 'accurateorbitab_page' ) ) );
		$accurateorbitab_search  = substr( sanitize_text_field( (string) $accurateorbitab_request->get_param( 'accurateorbitab_search' ) ), 0, 160 );
		$accurateorbitab_status  = sanitize_key( (string) $accurateorbitab_request->get_param( 'accurateorbitab_status' ) );
		$accurateorbitab_payment = sanitize_key( (string) $accurateorbitab_request->get_param( 'accurateorbitab_payment_status' ) );
		$accurateorbitab_args    = array(
			accurateorbitab_Database::accurateorbitab_table( 'orders' ),
			$accurateorbitab_search,
			'%' . $wpdb->esc_like( $accurateorbitab_search ) . '%',
			'%' . $wpdb->esc_like( $accurateorbitab_search ) . '%',
			ltrim( preg_replace( '/^#?ORD-/i', '', $accurateorbitab_search ), '0' ),
			$accurateorbitab_status,
			$accurateorbitab_status,
			$accurateorbitab_payment,
			$accurateorbitab_payment,
		);
		// Prepared arguments are passed as an array, which the sniff cannot count.
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$accurateorbitab_total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE accurateorbitab_status<>'draft' AND (%s='' OR accurateorbitab_customer_name LIKE %s OR accurateorbitab_email LIKE %s OR CAST(accurateorbitab_id AS CHAR)=%s) AND (%s='' OR accurateorbitab_status=%s) AND (%s='' OR accurateorbitab_payment_status=%s)", $accurateorbitab_args ) );
		$accurateorbitab_args[] = ( $accurateorbitab_page - 1 ) * 20;
		// Prepared arguments are passed as an array, which the sniff cannot count.
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE accurateorbitab_status<>'draft' AND (%s='' OR accurateorbitab_customer_name LIKE %s OR accurateorbitab_email LIKE %s OR CAST(accurateorbitab_id AS CHAR)=%s) AND (%s='' OR accurateorbitab_status=%s) AND (%s='' OR accurateorbitab_payment_status=%s) ORDER BY accurateorbitab_created_at DESC,accurateorbitab_id DESC LIMIT 20 OFFSET %d", $accurateorbitab_args ), ARRAY_A );
		return array(
			'accurateorbitab_items' => $accurateorbitab_rows,
			'accurateorbitab_total' => $accurateorbitab_total,
		);
	}

	/**
	 * The order status that goes with a payment status.
	 *
	 * Paid or part-paid moves a Pending order to Processing; Pending or Failed moves a Processing
	 * order back to Pending. Completed and Cancelled are set by staff and never changed here, and
	 * Refunded leaves the status as it is.
	 *
	 * @param string $accurateorbitab_payment Payment status.
	 * @param string $accurateorbitab_current Current order status.
	 * @return string Order status.
	 */
	public static function accurateorbitab_status_for_payment( string $accurateorbitab_payment, string $accurateorbitab_current ): string {
		if ( 'pending' === $accurateorbitab_current && in_array( $accurateorbitab_payment, array( 'paid', 'partial' ), true ) ) {
			return 'processing';
		}
		if ( 'processing' === $accurateorbitab_current && in_array( $accurateorbitab_payment, array( 'pending', 'failed' ), true ) ) {
			return 'pending';
		}
		return $accurateorbitab_current;
	}

	/**
	 * Update order metadata without changing monetary snapshots.
	 *
	 * @param int   $accurateorbitab_id Order ID.
	 * @param array $accurateorbitab_input Order metadata.
	 */
	public static function accurateorbitab_update( int $accurateorbitab_id, array $accurateorbitab_input ) {
		global $wpdb;
		$accurateorbitab_data = array();
		foreach ( array(
			'accurateorbitab_status'          => array( 'pending', 'processing', 'completed', 'cancelled' ),
			'accurateorbitab_payment_status'  => array( 'pending', 'partial', 'paid', 'refunded', 'failed' ),
			'accurateorbitab_payment_gateway' => accurateorbitab_Stripe::accurateorbitab_gateways(),
		) as $accurateorbitab_key => $accurateorbitab_allowed ) {
			if ( isset( $accurateorbitab_input[ $accurateorbitab_key ] ) ) {
				if ( ! is_string( $accurateorbitab_input[ $accurateorbitab_key ] ) || ! in_array( $accurateorbitab_input[ $accurateorbitab_key ], $accurateorbitab_allowed, true ) ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose valid order and payment settings.', 'accurateorbit-appointment-booking' ) ); }
				$accurateorbitab_data[ $accurateorbitab_key ] = $accurateorbitab_input[ $accurateorbitab_key ];
			}
		}
		if ( isset( $accurateorbitab_input['accurateorbitab_notes'] ) ) {
			if ( ! is_string( $accurateorbitab_input['accurateorbitab_notes'] ) || strlen( $accurateorbitab_input['accurateorbitab_notes'] ) > 2000 ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Notes must be 2000 characters or fewer.', 'accurateorbit-appointment-booking' ) ); }
			$accurateorbitab_data['accurateorbitab_notes'] = sanitize_textarea_field( $accurateorbitab_input['accurateorbitab_notes'] );
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		$accurateorbitab_existing = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_id,accurateorbitab_status,accurateorbitab_payment_status,accurateorbitab_payment_date,accurateorbitab_payment_gateway,accurateorbitab_total FROM %i WHERE accurateorbitab_id=%d FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_id ), ARRAY_A );
		if ( ! $accurateorbitab_existing ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'accurateorbitab_not_found', __( 'Order not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) ); }
		// Stripe is set only by a verified card payment; staff cannot mark another order as paid by Stripe.
		// Payment methods of extensions that take payment online are set only by that payment, in the same way.
		$accurateorbitab_online = in_array( $accurateorbitab_data['accurateorbitab_payment_gateway'] ?? '', accurateorbitab_Stripe::accurateorbitab_online_gateways(), true );
		if ( $accurateorbitab_online && $accurateorbitab_data['accurateorbitab_payment_gateway'] !== $accurateorbitab_existing['accurateorbitab_payment_gateway'] ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose valid order and payment settings.', 'accurateorbit-appointment-booking' ) ); }
		// Order status follows the payment unless staff chose one in the same save (see accurateorbitab_status_for_payment()).
		if ( ! isset( $accurateorbitab_data['accurateorbitab_status'] ) && isset( $accurateorbitab_data['accurateorbitab_payment_status'] ) ) {
			$accurateorbitab_follow = self::accurateorbitab_status_for_payment( $accurateorbitab_data['accurateorbitab_payment_status'], (string) $accurateorbitab_existing['accurateorbitab_status'] );
			if ( $accurateorbitab_follow !== $accurateorbitab_existing['accurateorbitab_status'] ) {
				$accurateorbitab_data['accurateorbitab_status'] = $accurateorbitab_follow;
			}
		}
		// Record the first known payment event; never infer historical payment dates from order creation.
		if ( isset( $accurateorbitab_data['accurateorbitab_payment_status'] ) && in_array( $accurateorbitab_data['accurateorbitab_payment_status'], array( 'partial', 'paid' ), true ) && $accurateorbitab_data['accurateorbitab_payment_status'] !== $accurateorbitab_existing['accurateorbitab_payment_status'] && empty( $accurateorbitab_existing['accurateorbitab_payment_date'] ) ) {
			$accurateorbitab_data['accurateorbitab_payment_date'] = current_time( 'mysql', true );
		}
		// Amount paid: marking the order Paid records its total; Pending or Failed means nothing was received.
		// Part-paid and Refunded keep the amount on record.
		if ( isset( $accurateorbitab_data['accurateorbitab_payment_status'] ) && $accurateorbitab_data['accurateorbitab_payment_status'] !== $accurateorbitab_existing['accurateorbitab_payment_status'] ) {
			if ( 'paid' === $accurateorbitab_data['accurateorbitab_payment_status'] ) {
				$accurateorbitab_data['accurateorbitab_paid_amount'] = $accurateorbitab_existing['accurateorbitab_total'];
			} elseif ( in_array( $accurateorbitab_data['accurateorbitab_payment_status'], array( 'pending', 'failed' ), true ) ) {
				$accurateorbitab_data['accurateorbitab_paid_amount'] = null;
			}
		}
		// A payment that turns paid or part-paid approves the order's pending appointments.
		$accurateorbitab_approve                            = isset( $accurateorbitab_data['accurateorbitab_payment_status'] ) && in_array( $accurateorbitab_data['accurateorbitab_payment_status'], array( 'partial', 'paid' ), true ) && $accurateorbitab_data['accurateorbitab_payment_status'] !== $accurateorbitab_existing['accurateorbitab_payment_status'];
		$accurateorbitab_approved                           = array();
		$accurateorbitab_data['accurateorbitab_updated_at'] = current_time( 'mysql', true );
		$accurateorbitab_saved                              = $wpdb->update( accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_data, array( 'accurateorbitab_id' => $accurateorbitab_id ) );
		// Compatibility projection: old calendar/customer-panel consumers still read these columns.
		$accurateorbitab_projection = array_intersect_key( $accurateorbitab_data, array_flip( array( 'accurateorbitab_payment_status', 'accurateorbitab_payment_gateway' ) ) );
		if ( false !== $accurateorbitab_saved && $accurateorbitab_projection ) {
			$accurateorbitab_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT accurateorbitab_appointment_id FROM %i WHERE accurateorbitab_order_id=%d', accurateorbitab_Database::accurateorbitab_table( 'order_items' ), $accurateorbitab_id ) );
			if ( $wpdb->last_error ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
			foreach ( $accurateorbitab_ids as $accurateorbitab_appointment_id ) {
				$accurateorbitab_changes = $accurateorbitab_projection;
				if ( $accurateorbitab_approve ) {
					$accurateorbitab_before = accurateorbitab_Appointment_Repository::accurateorbitab_get( (int) $accurateorbitab_appointment_id );
					if ( is_array( $accurateorbitab_before ) && 'pending' === $accurateorbitab_before['accurateorbitab_status'] ) {
						$accurateorbitab_changes['accurateorbitab_status']     = 'confirmed';
						$accurateorbitab_changes['accurateorbitab_updated_at'] = $accurateorbitab_data['accurateorbitab_updated_at'];
						$accurateorbitab_approved[]                            = $accurateorbitab_before;
					}
				}
				if ( false === $wpdb->update( accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_changes, array( 'accurateorbitab_id' => $accurateorbitab_appointment_id ) ) ) {
					$accurateorbitab_saved = false;
					break; }
			}
		}
		if ( false === $accurateorbitab_saved || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
		// Emails go out after the commit, as for any other approval.
		foreach ( $accurateorbitab_approved as $accurateorbitab_before ) {
			$accurateorbitab_after = accurateorbitab_Appointment_Repository::accurateorbitab_get( (int) $accurateorbitab_before['accurateorbitab_id'] );
			if ( is_array( $accurateorbitab_after ) ) {
				accurateorbitab_Notification_Repository::accurateorbitab_after_save( $accurateorbitab_after, $accurateorbitab_before );
				/** This action is documented in src/Modules/Appointment/class-accurateorbitab-appointment-repository.php */
				do_action( 'accurateorbitab_appointment_saved', $accurateorbitab_after, $accurateorbitab_before );
			}
		}
		// Payment Received / Failed / Refunded and Order Status Changed emails.
		accurateorbitab_Notification_Repository::accurateorbitab_order_changed(
			$accurateorbitab_id,
			(string) $accurateorbitab_existing['accurateorbitab_payment_status'],
			(string) ( $accurateorbitab_data['accurateorbitab_payment_status'] ?? $accurateorbitab_existing['accurateorbitab_payment_status'] ),
			(string) $accurateorbitab_existing['accurateorbitab_status'],
			(string) ( $accurateorbitab_data['accurateorbitab_status'] ?? $accurateorbitab_existing['accurateorbitab_status'] )
		);
		return self::accurateorbitab_get( $accurateorbitab_id );
	}
}
