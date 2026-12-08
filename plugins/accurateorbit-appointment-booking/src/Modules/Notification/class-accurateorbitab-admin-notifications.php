<?php
/**
 * In-app notifications for the admin header bell.
 *
 * Bookings and payments add a short notice that staff see in the plugin header: new bookings,
 * cancellations, reschedules, status changes, payments and order status changes. Notices are
 * shared by everyone who manages the plugin; each user keeps their own read state.
 *
 * A notice stores its kind and the facts it needs (names, times, amounts). The title and message
 * are written when the notice is read, so they follow the reader's language and the site's
 * date, time and currency settings.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own notifications table needs fresh reads for the unread count.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Admin_Notifications {
	/**
	 * Per-site user option holding the read state: the highest ID read by "Mark all as read"
	 * and the IDs above it that were opened one by one.
	 */
	const ACCURATEORBITAB_READ_OPTION = 'accurateorbitab_notifications_read';

	/**
	 * Notices are kept this many days.
	 */
	const ACCURATEORBITAB_KEEP_DAYS = 90;

	/**
	 * Most single read IDs remembered per user; older ones fall under "Mark all as read".
	 */
	const ACCURATEORBITAB_READ_LIMIT = 300;

	/**
	 * Notice kinds and their look (success, info, warning, error).
	 *
	 * @return array<string,string> Kind => level.
	 */
	public static function accurateorbitab_kinds(): array {
		$accurateorbitab_kinds = array(
			'booking_new'         => 'success',
			'booking_cancelled'   => 'warning',
			'booking_rescheduled' => 'info',
			'booking_status'      => 'info',
			'payment_received'    => 'success',
			'payment_failed'      => 'error',
			'payment_refunded'    => 'warning',
			'order_status'        => 'info',
		);
		/**
		 * Filters the notice kinds. Extensions add their own kinds here (kind => success, info,
		 * warning or error) and write their text with accurateorbitab_admin_notification_text.
		 *
		 * @param array<string,string> $accurateorbitab_kinds Kind => level.
		 */
		$accurateorbitab_extra = apply_filters( 'accurateorbitab_admin_notification_kinds', array() );
		foreach ( is_array( $accurateorbitab_extra ) ? $accurateorbitab_extra : array() as $accurateorbitab_kind => $accurateorbitab_level ) {
			$accurateorbitab_kind = sanitize_key( (string) $accurateorbitab_kind );
			if ( '' !== $accurateorbitab_kind && ! isset( $accurateorbitab_kinds[ $accurateorbitab_kind ] ) ) {
				$accurateorbitab_kinds[ $accurateorbitab_kind ] = in_array( $accurateorbitab_level, array( 'success', 'info', 'warning', 'error' ), true ) ? $accurateorbitab_level : 'info';
			}
		}
		return $accurateorbitab_kinds;
	}

	/**
	 * Listen to the booking and order events.
	 *
	 * @return void
	 */
	public static function accurateorbitab_boot(): void {
		add_action( 'accurateorbitab_notifications_after_save', array( __CLASS__, 'accurateorbitab_appointment_saved' ), 10, 2 );
		add_action( 'accurateorbitab_order_event', array( __CLASS__, 'accurateorbitab_order_event' ), 10, 3 );
	}

	/**
	 * Create the notifications table (dbDelta adds what is missing, keeps existing rows).
	 *
	 * @return true|WP_Error
	 */
	public static function accurateorbitab_install() {
		global $wpdb;
		// dbDelta() lives in an admin file that is not loaded during activation or the upgrade check.
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$accurateorbitab_table   = accurateorbitab_Database::accurateorbitab_table( 'admin_notifications' );
		$accurateorbitab_charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $accurateorbitab_table (
 accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 accurateorbitab_kind varchar(40) NOT NULL DEFAULT '',
 accurateorbitab_object_type varchar(20) NOT NULL DEFAULT '',
 accurateorbitab_object_id bigint(20) unsigned NOT NULL DEFAULT 0,
 accurateorbitab_data longtext NOT NULL,
 accurateorbitab_actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
 accurateorbitab_created_utc datetime NOT NULL,
 PRIMARY KEY  (accurateorbitab_id),
 KEY accurateorbitab_created (accurateorbitab_created_utc)
) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		if ( $wpdb->last_error ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return true;
	}

	/**
	 * Add notices for a saved appointment.
	 *
	 * New: "New booking". Existing: cancelled or status changed when the status changed, and
	 * rescheduled when the start time moved (not for a cancelled booking).
	 *
	 * @param array $accurateorbitab_appointment Saved appointment.
	 * @param array $accurateorbitab_previous    The appointment before the save, empty for a new one.
	 * @return void
	 */
	public static function accurateorbitab_appointment_saved( $accurateorbitab_appointment, $accurateorbitab_previous ): void {
		$accurateorbitab_appointment = is_array( $accurateorbitab_appointment ) ? $accurateorbitab_appointment : array();
		$accurateorbitab_previous    = is_array( $accurateorbitab_previous ) ? $accurateorbitab_previous : array();
		$accurateorbitab_id          = (int) ( $accurateorbitab_appointment['accurateorbitab_id'] ?? 0 );
		if ( ! $accurateorbitab_id ) {
			return;
		}
		// Names come from the full record when the saved row only carries IDs.
		if ( ! isset( $accurateorbitab_appointment['accurateorbitab_customer_name'], $accurateorbitab_appointment['accurateorbitab_service_name'] ) ) {
			$accurateorbitab_full = accurateorbitab_Appointment_Repository::accurateorbitab_get( $accurateorbitab_id );
			if ( is_array( $accurateorbitab_full ) ) {
				$accurateorbitab_appointment = array_merge( $accurateorbitab_full, $accurateorbitab_appointment );
			}
		}
		$accurateorbitab_status = (string) ( $accurateorbitab_appointment['accurateorbitab_status'] ?? '' );
		$accurateorbitab_facts  = array(
			'customer' => (string) ( $accurateorbitab_appointment['accurateorbitab_customer_name'] ?? '' ),
			'service'  => (string) ( $accurateorbitab_appointment['accurateorbitab_service_name'] ?? '' ),
			'start'    => (string) ( $accurateorbitab_appointment['accurateorbitab_start_utc'] ?? '' ),
			'status'   => $accurateorbitab_status,
		);
		if ( ! isset( $accurateorbitab_previous['accurateorbitab_status'] ) ) {
			if ( 'cancelled' !== $accurateorbitab_status ) {
				self::accurateorbitab_add( 'booking_new', 'appointment', $accurateorbitab_id, $accurateorbitab_facts );
			}
			return;
		}
		if ( (string) $accurateorbitab_previous['accurateorbitab_status'] !== $accurateorbitab_status ) {
			self::accurateorbitab_add( 'cancelled' === $accurateorbitab_status ? 'booking_cancelled' : 'booking_status', 'appointment', $accurateorbitab_id, $accurateorbitab_facts );
		}
		$accurateorbitab_before = (string) ( $accurateorbitab_previous['accurateorbitab_start_utc'] ?? '' );
		if ( 'cancelled' !== $accurateorbitab_status && '' !== $accurateorbitab_before && $accurateorbitab_before !== $accurateorbitab_facts['start'] ) {
			$accurateorbitab_facts['previous'] = $accurateorbitab_before;
			self::accurateorbitab_add( 'booking_rescheduled', 'appointment', $accurateorbitab_id, $accurateorbitab_facts );
		}
	}

	/**
	 * Add a notice for an order event (payment received, failed or refunded, order status changed).
	 *
	 * @param int    $accurateorbitab_order_id Order ID.
	 * @param string $accurateorbitab_event    Event ID from the email list.
	 * @param array  $accurateorbitab_order    Order record.
	 * @return void
	 */
	public static function accurateorbitab_order_event( $accurateorbitab_order_id, $accurateorbitab_event, $accurateorbitab_order ): void {
		$accurateorbitab_kinds = array(
			'payment_received'     => 'payment_received',
			'payment_failed'       => 'payment_failed',
			'payment_refunded'     => 'payment_refunded',
			'order_status_changed' => 'order_status',
		);
		$accurateorbitab_event = (string) $accurateorbitab_event;
		if ( ! isset( $accurateorbitab_kinds[ $accurateorbitab_event ] ) || ! is_array( $accurateorbitab_order ) ) {
			return;
		}
		$accurateorbitab_amount = (string) ( $accurateorbitab_order['accurateorbitab_total'] ?? '' );
		$accurateorbitab_paid   = (string) ( $accurateorbitab_order['accurateorbitab_paid_amount'] ?? '' );
		// A part payment shows what was paid; a refund shows what had been paid.
		if ( '' !== $accurateorbitab_paid && in_array( $accurateorbitab_event, array( 'payment_received', 'payment_refunded' ), true ) ) {
			$accurateorbitab_amount = $accurateorbitab_paid;
		}
		self::accurateorbitab_add(
			$accurateorbitab_kinds[ $accurateorbitab_event ],
			'order',
			(int) $accurateorbitab_order_id,
			array(
				'customer' => (string) ( $accurateorbitab_order['accurateorbitab_customer_name'] ?? '' ),
				'number'   => (string) ( $accurateorbitab_order['accurateorbitab_number'] ?? '' ),
				'amount'   => $accurateorbitab_amount,
				'currency' => (string) ( $accurateorbitab_order['accurateorbitab_currency'] ?? '' ),
				'status'   => (string) ( $accurateorbitab_order['accurateorbitab_status'] ?? '' ),
			)
		);
	}

	/**
	 * Store one notice.
	 *
	 * @param string $accurateorbitab_kind        Kind from accurateorbitab_kinds().
	 * @param string $accurateorbitab_object_type appointment or order; an extension kind may use its own
	 *                                            type (letters, digits, _ and -, up to 20 characters).
	 * @param int    $accurateorbitab_object_id   Appointment, order or extension record ID.
	 * @param array  $accurateorbitab_facts       Facts the message needs.
	 * @return int New notice ID, 0 when it was not stored.
	 */
	public static function accurateorbitab_add( string $accurateorbitab_kind, string $accurateorbitab_object_type, int $accurateorbitab_object_id, array $accurateorbitab_facts ): int {
		global $wpdb;
		$accurateorbitab_object_type = sanitize_key( $accurateorbitab_object_type );
		if ( ! isset( self::accurateorbitab_kinds()[ $accurateorbitab_kind ] ) || '' === $accurateorbitab_object_type || strlen( $accurateorbitab_object_type ) > 20 ) {
			return 0;
		}
		/**
		 * Filters whether a header notification is stored. Return false to skip it.
		 *
		 * @param bool   $accurateorbitab_store       Whether to store it.
		 * @param string $accurateorbitab_kind        Notice kind.
		 * @param int    $accurateorbitab_object_id   Appointment or order ID.
		 * @param array  $accurateorbitab_facts       Facts the message needs.
		 */
		if ( ! apply_filters( 'accurateorbitab_store_admin_notification', true, $accurateorbitab_kind, $accurateorbitab_object_id, $accurateorbitab_facts ) ) {
			return 0;
		}
		$accurateorbitab_clean = array();
		foreach ( $accurateorbitab_facts as $accurateorbitab_key => $accurateorbitab_value ) {
			$accurateorbitab_clean[ sanitize_key( (string) $accurateorbitab_key ) ] = sanitize_text_field( (string) $accurateorbitab_value );
		}
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'admin_notifications' );
		self::accurateorbitab_prune( $accurateorbitab_table );
		$accurateorbitab_saved = $wpdb->insert(
			$accurateorbitab_table,
			array(
				'accurateorbitab_kind'        => $accurateorbitab_kind,
				'accurateorbitab_object_type' => $accurateorbitab_object_type,
				'accurateorbitab_object_id'   => $accurateorbitab_object_id,
				'accurateorbitab_data'        => (string) wp_json_encode( $accurateorbitab_clean ),
				'accurateorbitab_actor_id'    => get_current_user_id(),
				'accurateorbitab_created_utc' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%d', '%s', '%d', '%s' )
		);
		// A missing table (upgrade not run yet) must never break a booking save.
		return $accurateorbitab_saved ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Delete notices older than the keep period, at most once a day.
	 *
	 * @param string $accurateorbitab_table Table name.
	 * @return void
	 */
	private static function accurateorbitab_prune( string $accurateorbitab_table ): void {
		global $wpdb;
		if ( get_transient( 'accurateorbitab_notifications_pruned' ) ) {
			return;
		}
		set_transient( 'accurateorbitab_notifications_pruned', 1, DAY_IN_SECONDS );
		$accurateorbitab_cutoff = gmdate( 'Y-m-d H:i:s', time() - self::ACCURATEORBITAB_KEEP_DAYS * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE accurateorbitab_created_utc < %s', $accurateorbitab_table, $accurateorbitab_cutoff ) );
	}

	/**
	 * The current user's read state.
	 *
	 * @param int $accurateorbitab_user_id User ID.
	 * @return array{until:int,ids:int[]}
	 */
	private static function accurateorbitab_read_state( int $accurateorbitab_user_id ): array {
		$accurateorbitab_state = get_user_option( self::ACCURATEORBITAB_READ_OPTION, $accurateorbitab_user_id );
		$accurateorbitab_state = is_array( $accurateorbitab_state ) ? $accurateorbitab_state : array();
		return array(
			'until' => max( 0, (int) ( $accurateorbitab_state['until'] ?? 0 ) ),
			'ids'   => array_values( array_filter( array_map( 'absint', (array) ( $accurateorbitab_state['ids'] ?? array() ) ) ) ),
		);
	}

	/**
	 * One page of notices for the current user, newest first, with the unread count.
	 *
	 * @param int $accurateorbitab_page     Page, from 1.
	 * @param int $accurateorbitab_per_page Notices per page, 1 to 50.
	 * @return array
	 */
	public static function accurateorbitab_list( int $accurateorbitab_page, int $accurateorbitab_per_page ): array {
		global $wpdb;
		$accurateorbitab_page     = max( 1, $accurateorbitab_page );
		$accurateorbitab_per_page = min( 50, max( 1, $accurateorbitab_per_page ) );
		$accurateorbitab_table    = accurateorbitab_Database::accurateorbitab_table( 'admin_notifications' );
		$accurateorbitab_state    = self::accurateorbitab_read_state( get_current_user_id() );
		$accurateorbitab_rows     = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT accurateorbitab_id, accurateorbitab_kind, accurateorbitab_object_type, accurateorbitab_object_id,
					accurateorbitab_data, accurateorbitab_created_utc
				FROM %i ORDER BY accurateorbitab_id DESC LIMIT %d OFFSET %d',
				$accurateorbitab_table,
				$accurateorbitab_per_page + 1,
				( $accurateorbitab_page - 1 ) * $accurateorbitab_per_page
			),
			ARRAY_A
		);
		$accurateorbitab_rows     = is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array();
		$accurateorbitab_more     = count( $accurateorbitab_rows ) > $accurateorbitab_per_page;
		$accurateorbitab_items    = array();
		foreach ( array_slice( $accurateorbitab_rows, 0, $accurateorbitab_per_page ) as $accurateorbitab_row ) {
			$accurateorbitab_items[] = self::accurateorbitab_present( $accurateorbitab_row, $accurateorbitab_state );
		}
		return array(
			'accurateorbitab_items'    => $accurateorbitab_items,
			'accurateorbitab_unread'   => self::accurateorbitab_unread_count( $accurateorbitab_state ),
			'accurateorbitab_has_more' => $accurateorbitab_more,
		);
	}

	/**
	 * Unread notices for a read state.
	 *
	 * @param array $accurateorbitab_state Read state.
	 * @return int
	 */
	private static function accurateorbitab_unread_count( array $accurateorbitab_state ): int {
		global $wpdb;
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'admin_notifications' );
		$accurateorbitab_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_id > %d', $accurateorbitab_table, $accurateorbitab_state['until'] ) );
		$accurateorbitab_ids   = array_values( array_filter( $accurateorbitab_state['ids'], static fn( $accurateorbitab_id ) => $accurateorbitab_id > $accurateorbitab_state['until'] ) );
		if ( $accurateorbitab_ids ) {
			// Single reads still in the table (a pruned notice no longer counts).
			$accurateorbitab_marks  = implode( ',', array_fill( 0, count( $accurateorbitab_ids ), '%d' ) );
			$accurateorbitab_count -= (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i WHERE accurateorbitab_id IN ($accurateorbitab_marks)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
					array_merge( array( $accurateorbitab_table ), $accurateorbitab_ids )
				)
			);
		}
		return max( 0, $accurateorbitab_count );
	}

	/**
	 * Mark notices read for the current user.
	 *
	 * @param int[] $accurateorbitab_ids Notice IDs; ignored when $accurateorbitab_all is true.
	 * @param bool  $accurateorbitab_all Mark every notice read.
	 * @return int Unread count after the change.
	 */
	public static function accurateorbitab_mark_read( array $accurateorbitab_ids, bool $accurateorbitab_all ): int {
		global $wpdb;
		$accurateorbitab_user  = get_current_user_id();
		$accurateorbitab_state = self::accurateorbitab_read_state( $accurateorbitab_user );
		if ( $accurateorbitab_all ) {
			$accurateorbitab_state = array(
				'until' => max( $accurateorbitab_state['until'], (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(accurateorbitab_id) FROM %i', accurateorbitab_Database::accurateorbitab_table( 'admin_notifications' ) ) ) ),
				'ids'   => array(),
			);
		} else {
			$accurateorbitab_ids     = array_filter( array_map( 'absint', $accurateorbitab_ids ), static fn( $accurateorbitab_id ) => $accurateorbitab_id > $accurateorbitab_state['until'] );
			$accurateorbitab_all_ids = array_values( array_unique( array_merge( $accurateorbitab_state['ids'], $accurateorbitab_ids ) ) );
			rsort( $accurateorbitab_all_ids );
			$accurateorbitab_state['ids'] = array_slice( $accurateorbitab_all_ids, 0, self::ACCURATEORBITAB_READ_LIMIT );
		}
		update_user_option( $accurateorbitab_user, self::ACCURATEORBITAB_READ_OPTION, $accurateorbitab_state );
		return self::accurateorbitab_unread_count( $accurateorbitab_state );
	}

	/**
	 * Turn a stored row into what the header shows.
	 *
	 * @param array $accurateorbitab_row   Stored row.
	 * @param array $accurateorbitab_state Read state.
	 * @return array
	 */
	private static function accurateorbitab_present( array $accurateorbitab_row, array $accurateorbitab_state ): array {
		$accurateorbitab_id    = (int) $accurateorbitab_row['accurateorbitab_id'];
		$accurateorbitab_kind  = (string) $accurateorbitab_row['accurateorbitab_kind'];
		$accurateorbitab_facts = json_decode( (string) $accurateorbitab_row['accurateorbitab_data'], true );
		$accurateorbitab_facts = is_array( $accurateorbitab_facts ) ? $accurateorbitab_facts : array();
		$accurateorbitab_text  = self::accurateorbitab_text( $accurateorbitab_kind, $accurateorbitab_facts );
		$accurateorbitab_time  = strtotime( (string) $accurateorbitab_row['accurateorbitab_created_utc'] . ' UTC' );
		/**
		 * Filters the admin screen a notice opens, as a route of the plugin's admin app such as
		 * "#/support?ticket=12". Empty (the default) opens the appointment or order it belongs to.
		 *
		 * @param string $accurateorbitab_link        Route, or empty.
		 * @param string $accurateorbitab_kind        Notice kind.
		 * @param string $accurateorbitab_object_type Object type.
		 * @param int    $accurateorbitab_object_id   Object ID.
		 * @param array  $accurateorbitab_facts       Stored facts.
		 */
		$accurateorbitab_link = (string) apply_filters( 'accurateorbitab_admin_notification_link', '', $accurateorbitab_kind, (string) $accurateorbitab_row['accurateorbitab_object_type'], (int) $accurateorbitab_row['accurateorbitab_object_id'], $accurateorbitab_facts );
		// Only a route inside the admin app: no other site, no scheme.
		$accurateorbitab_link = preg_match( '~^#/[A-Za-z0-9/_\-?=&]{0,200}$~', $accurateorbitab_link ) ? $accurateorbitab_link : '';
		return array(
			'accurateorbitab_link'        => $accurateorbitab_link,
			'accurateorbitab_id'          => $accurateorbitab_id,
			'accurateorbitab_kind'        => $accurateorbitab_kind,
			'accurateorbitab_level'       => self::accurateorbitab_kinds()[ $accurateorbitab_kind ] ?? 'info',
			'accurateorbitab_title'       => $accurateorbitab_text[0],
			'accurateorbitab_message'     => $accurateorbitab_text[1],
			'accurateorbitab_object_type' => (string) $accurateorbitab_row['accurateorbitab_object_type'],
			'accurateorbitab_object_id'   => (int) $accurateorbitab_row['accurateorbitab_object_id'],
			'accurateorbitab_time'        => $accurateorbitab_time ? gmdate( 'c', $accurateorbitab_time ) : '',
			'accurateorbitab_ago'         => $accurateorbitab_time ? self::accurateorbitab_ago( $accurateorbitab_time ) : '',
			'accurateorbitab_read'        => $accurateorbitab_id <= $accurateorbitab_state['until'] || in_array( $accurateorbitab_id, $accurateorbitab_state['ids'], true ),
		);
	}

	/**
	 * "5 minutes ago" up to a week, then the date.
	 *
	 * @param int $accurateorbitab_time Unix time.
	 * @return string
	 */
	private static function accurateorbitab_ago( int $accurateorbitab_time ): string {
		$accurateorbitab_diff = time() - $accurateorbitab_time;
		if ( $accurateorbitab_diff < MINUTE_IN_SECONDS ) {
			return __( 'Just now', 'accurateorbit-appointment-booking' );
		}
		if ( $accurateorbitab_diff < WEEK_IN_SECONDS ) {
			/* translators: %s: time difference, for example "5 mins". */
			return sprintf( __( '%s ago', 'accurateorbit-appointment-booking' ), human_time_diff( $accurateorbitab_time ) );
		}
		return wp_date( (string) get_option( 'date_format' ), $accurateorbitab_time );
	}

	/**
	 * Title and message of a notice, in the reader's language.
	 *
	 * @param string $accurateorbitab_kind  Notice kind.
	 * @param array  $accurateorbitab_facts Stored facts.
	 * @return string[] Title and message.
	 */
	private static function accurateorbitab_text( string $accurateorbitab_kind, array $accurateorbitab_facts ): array {
		$accurateorbitab_customer = (string) ( $accurateorbitab_facts['customer'] ?? '' );
		if ( '' === $accurateorbitab_customer ) {
			$accurateorbitab_customer = __( 'A customer', 'accurateorbit-appointment-booking' );
		}
		$accurateorbitab_service = (string) ( $accurateorbitab_facts['service'] ?? '' );
		$accurateorbitab_when    = self::accurateorbitab_when( (string) ( $accurateorbitab_facts['start'] ?? '' ) );
		$accurateorbitab_status  = self::accurateorbitab_status_label( (string) ( $accurateorbitab_facts['status'] ?? '' ) );
		$accurateorbitab_number  = (string) ( $accurateorbitab_facts['number'] ?? '' );
		$accurateorbitab_amount  = self::accurateorbitab_money( (string) ( $accurateorbitab_facts['amount'] ?? '' ), (string) ( $accurateorbitab_facts['currency'] ?? '' ) );
		switch ( $accurateorbitab_kind ) {
			case 'booking_new':
				return array(
					__( 'New booking', 'accurateorbit-appointment-booking' ),
					/* translators: 1: customer name, 2: service name, 3: appointment date and time. */
					sprintf( __( '%1$s booked %2$s for %3$s.', 'accurateorbit-appointment-booking' ), $accurateorbitab_customer, $accurateorbitab_service, $accurateorbitab_when ),
				);
			case 'booking_cancelled':
				return array(
					__( 'Booking cancelled', 'accurateorbit-appointment-booking' ),
					/* translators: 1: customer name, 2: service name, 3: appointment date and time. */
					sprintf( __( '%1$s, %2$s on %3$s was cancelled.', 'accurateorbit-appointment-booking' ), $accurateorbitab_customer, $accurateorbitab_service, $accurateorbitab_when ),
				);
			case 'booking_rescheduled':
				return array(
					__( 'Booking rescheduled', 'accurateorbit-appointment-booking' ),
					/* translators: 1: customer name, 2: service name, 3: previous date and time, 4: new date and time. */
					sprintf( __( '%1$s, %2$s moved from %3$s to %4$s.', 'accurateorbit-appointment-booking' ), $accurateorbitab_customer, $accurateorbitab_service, self::accurateorbitab_when( (string) ( $accurateorbitab_facts['previous'] ?? '' ) ), $accurateorbitab_when ),
				);
			case 'booking_status':
				return array(
					__( 'Booking status changed', 'accurateorbit-appointment-booking' ),
					/* translators: 1: customer name, 2: service name, 3: appointment date and time, 4: new status. */
					sprintf( __( '%1$s, %2$s on %3$s is now %4$s.', 'accurateorbit-appointment-booking' ), $accurateorbitab_customer, $accurateorbitab_service, $accurateorbitab_when, $accurateorbitab_status ),
				);
			case 'payment_received':
				return array(
					__( 'Payment received', 'accurateorbit-appointment-booking' ),
					/* translators: 1: amount, 2: customer name, 3: order number. */
					sprintf( __( '%1$s from %2$s for order %3$s.', 'accurateorbit-appointment-booking' ), $accurateorbitab_amount, $accurateorbitab_customer, $accurateorbitab_number ),
				);
			case 'payment_failed':
				return array(
					__( 'Payment failed', 'accurateorbit-appointment-booking' ),
					/* translators: 1: amount, 2: customer name, 3: order number. */
					sprintf( __( 'The payment of %1$s from %2$s for order %3$s failed.', 'accurateorbit-appointment-booking' ), $accurateorbitab_amount, $accurateorbitab_customer, $accurateorbitab_number ),
				);
			case 'payment_refunded':
				return array(
					__( 'Payment refunded', 'accurateorbit-appointment-booking' ),
					/* translators: 1: amount, 2: customer name, 3: order number. */
					sprintf( __( '%1$s refunded to %2$s for order %3$s.', 'accurateorbit-appointment-booking' ), $accurateorbitab_amount, $accurateorbitab_customer, $accurateorbitab_number ),
				);
			case 'order_status':
				return array(
					__( 'Order status changed', 'accurateorbit-appointment-booking' ),
					/* translators: 1: order number, 2: customer name, 3: new order status. */
					sprintf( __( 'Order %1$s from %2$s is now %3$s.', 'accurateorbit-appointment-booking' ), $accurateorbitab_number, $accurateorbitab_customer, $accurateorbitab_status ),
				);
		}
		/**
		 * Filters the title and message of an extension's notice kind, written when it is read.
		 *
		 * @param string[] $accurateorbitab_text  Title and message.
		 * @param string   $accurateorbitab_kind  Notice kind.
		 * @param array    $accurateorbitab_facts Stored facts.
		 */
		$accurateorbitab_text = apply_filters( 'accurateorbitab_admin_notification_text', array( __( 'Notification', 'accurateorbit-appointment-booking' ), '' ), $accurateorbitab_kind, $accurateorbitab_facts );
		return is_array( $accurateorbitab_text ) && 2 === count( $accurateorbitab_text )
			? array( sanitize_text_field( (string) reset( $accurateorbitab_text ) ), sanitize_text_field( (string) end( $accurateorbitab_text ) ) )
			: array( __( 'Notification', 'accurateorbit-appointment-booking' ), '' );
	}

	/**
	 * A UTC time in the site's date and time format.
	 *
	 * @param string $accurateorbitab_utc UTC time, Y-m-d H:i:s.
	 * @return string
	 */
	private static function accurateorbitab_when( string $accurateorbitab_utc ): string {
		$accurateorbitab_time = '' === $accurateorbitab_utc ? false : DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $accurateorbitab_utc, new DateTimeZone( 'UTC' ) );
		if ( ! $accurateorbitab_time instanceof DateTimeImmutable ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $accurateorbitab_time->getTimestamp() );
	}

	/**
	 * An amount in the plugin's money format (currency symbol and position from Settings).
	 *
	 * @param string $accurateorbitab_amount   Amount.
	 * @param string $accurateorbitab_currency Currency code; the site currency when empty.
	 * @return string
	 */
	private static function accurateorbitab_money( string $accurateorbitab_amount, string $accurateorbitab_currency ): string {
		return accurateorbitab_Validation::accurateorbitab_format_money( $accurateorbitab_amount, $accurateorbitab_currency );
	}

	/**
	 * Translated label of an appointment or order status.
	 *
	 * @param string $accurateorbitab_status Status.
	 * @return string
	 */
	private static function accurateorbitab_status_label( string $accurateorbitab_status ): string {
		$accurateorbitab_labels = array(
			'pending'    => __( 'Pending', 'accurateorbit-appointment-booking' ),
			'confirmed'  => __( 'Approved', 'accurateorbit-appointment-booking' ),
			'completed'  => __( 'Completed', 'accurateorbit-appointment-booking' ),
			'cancelled'  => __( 'Cancelled', 'accurateorbit-appointment-booking' ),
			'no_show'    => __( 'No Show', 'accurateorbit-appointment-booking' ),
			'processing' => __( 'Processing', 'accurateorbit-appointment-booking' ),
		);
		return $accurateorbitab_labels[ $accurateorbitab_status ] ?? $accurateorbitab_status;
	}
}
