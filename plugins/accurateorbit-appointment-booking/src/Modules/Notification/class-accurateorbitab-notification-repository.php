<?php
/**
 * Email templates and the paginated send history.
 *
 * Notification copy lives in the ACCURATEORBITAB_notifications option: one item per event
 * (see accurateorbitab_catalog()) with a customer, a staff and an admin message. Messages are
 * HTML and sent as HTML. The original template table stays in sync for its legacy events.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Template rows are edited in place and the log is paginated.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Notification_Repository {
	/**
	 * Settings used only while this plugin is inside wp_mail.
	 *
	 * @var array|null
	 */
	private static $accurateorbitab_mail_context = null;

	/**
	 * Failure captured from the current wp_mail call.
	 *
	 * @var string
	 */
	private static $accurateorbitab_mail_error = '';

	/**
	 * Events the original template endpoint can update.
	 *
	 * @return string[] Operation result.
	 */
	public static function accurateorbitab_events(): array {
		return array( 'booking_created', 'booking_cancelled', 'reminder' );
	}

	/**
	 * Read the legacy email templates.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_templates(): array {
		global $wpdb;
		$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_event, accurateorbitab_channel, accurateorbitab_subject, accurateorbitab_body, accurateorbitab_enabled FROM %i WHERE accurateorbitab_channel = %s ORDER BY accurateorbitab_id ASC', accurateorbitab_Database::accurateorbitab_table( 'notification_templates' ), 'email' ), ARRAY_A );
		return is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array();
	}

	/**
	 * Update one legacy template and the matching customer message.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_save( array $accurateorbitab_input ) {
		global $wpdb;
		$accurateorbitab_event   = (string) ( $accurateorbitab_input['accurateorbitab_event'] ?? '' );
		$accurateorbitab_subject = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_subject'] ?? '' ) );
		$accurateorbitab_body    = wp_kses_post( (string) ( $accurateorbitab_input['accurateorbitab_body'] ?? '' ) );
		if ( ! in_array( $accurateorbitab_event, self::accurateorbitab_events(), true ) || '' === $accurateorbitab_subject || strlen( $accurateorbitab_subject ) > 190 || strlen( $accurateorbitab_body ) > 20000 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a subject and message for a known notification.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_enabled = empty( $accurateorbitab_input['accurateorbitab_enabled'] ) ? 0 : 1;
		$accurateorbitab_updated = $wpdb->update(
			accurateorbitab_Database::accurateorbitab_table( 'notification_templates' ),
			array(
				'accurateorbitab_subject' => $accurateorbitab_subject,
				'accurateorbitab_body'    => $accurateorbitab_body,
				'accurateorbitab_enabled' => $accurateorbitab_enabled,
			),
			array(
				'accurateorbitab_event'   => $accurateorbitab_event,
				'accurateorbitab_channel' => 'email',
			)
		);
		if ( false === $accurateorbitab_updated ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$accurateorbitab_map    = array(
			'booking_created'   => 'booking_confirmed',
			'booking_cancelled' => 'booking_cancelled',
			'reminder'          => 'appointment_reminder',
		);
		$accurateorbitab_stored = get_option( 'ACCURATEORBITAB_notifications', null );
		if ( is_array( $accurateorbitab_stored ) ) {
			foreach ( $accurateorbitab_stored as $accurateorbitab_index => $accurateorbitab_item ) {
				if ( ( $accurateorbitab_item['accurateorbitab_id'] ?? '' ) === $accurateorbitab_map[ $accurateorbitab_event ] ) {
					$accurateorbitab_stored[ $accurateorbitab_index ]['accurateorbitab_customer']['accurateorbitab_subject'] = $accurateorbitab_subject;
					$accurateorbitab_stored[ $accurateorbitab_index ]['accurateorbitab_customer']['accurateorbitab_body']    = $accurateorbitab_body;
					$accurateorbitab_stored[ $accurateorbitab_index ]['accurateorbitab_customer']['accurateorbitab_enabled'] = $accurateorbitab_enabled;
				}
			}
			update_option( 'ACCURATEORBITAB_notifications', $accurateorbitab_stored, false );
		}
		return self::accurateorbitab_templates();
	}

	/**
	 * Return the notification list, creating it from defaults on first use.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_items(): array {
		$accurateorbitab_stored = get_option( 'ACCURATEORBITAB_notifications', null );
		if ( ! is_array( $accurateorbitab_stored ) ) {
			$accurateorbitab_stored = self::accurateorbitab_seed();
			update_option( 'ACCURATEORBITAB_notifications', $accurateorbitab_stored, false );
		}
		$accurateorbitab_kept    = array();
		$accurateorbitab_changed = false;
		foreach ( $accurateorbitab_stored as $accurateorbitab_item ) {
			if ( self::accurateorbitab_retired( (string) ( is_array( $accurateorbitab_item ) ? ( $accurateorbitab_item['accurateorbitab_id'] ?? '' ) : '' ) ) ) {
				$accurateorbitab_changed = true;
				continue;
			}
			$accurateorbitab_kept[] = $accurateorbitab_item;
		}
		if ( $accurateorbitab_changed ) {
			update_option( 'ACCURATEORBITAB_notifications', $accurateorbitab_kept, false );
			$accurateorbitab_stored = $accurateorbitab_kept;
		}
		if ( self::accurateorbitab_refresh_confirmed_default( $accurateorbitab_stored ) ) {
			update_option( 'ACCURATEORBITAB_notifications', $accurateorbitab_stored, false );
		}
		$accurateorbitab_builtin = array_values(
			array_filter(
				$accurateorbitab_stored,
				static function ( $accurateorbitab_item ) {
					return is_array( $accurateorbitab_item ) && 'builtin' === ( $accurateorbitab_item['accurateorbitab_kind'] ?? '' );
				}
			)
		);
		// Keep the built-in list in step with the catalog: adds new events and converts lists saved before 1.4.
		if ( array_column( $accurateorbitab_builtin, 'accurateorbitab_id' ) !== array_keys( self::accurateorbitab_catalog() ) ) {
			$accurateorbitab_builtin = self::accurateorbitab_seed( $accurateorbitab_builtin );
			update_option( 'ACCURATEORBITAB_notifications', $accurateorbitab_builtin, false );
		}
		/**
		 * Filters the notification list shown on the Notifications screen and used for sending.
		 *
		 * Extensions append their own items after the built-in emails. Each item has the same shape:
		 * accurateorbitab_id, accurateorbitab_label, accurateorbitab_kind, accurateorbitab_locked and the
		 * accurateorbitab_customer, accurateorbitab_staff and accurateorbitab_admin messages.
		 *
		 * @param array $accurateorbitab_items Built-in notifications.
		 */
		$accurateorbitab_items = apply_filters( 'accurateorbitab_notification_items', self::accurateorbitab_present( $accurateorbitab_builtin ) );
		return is_array( $accurateorbitab_items ) ? array_values( $accurateorbitab_items ) : self::accurateorbitab_present( $accurateorbitab_builtin );
	}

	/**
	 * Replace the notification list after validation.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_replace( array $accurateorbitab_input ) {
		$accurateorbitab_catalog = self::accurateorbitab_catalog();
		$accurateorbitab_by_id   = array();
		foreach ( $accurateorbitab_input as $accurateorbitab_row ) {
			if ( ! is_array( $accurateorbitab_row ) || ! isset( $accurateorbitab_row['accurateorbitab_id'] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Send the notification list.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_id = (string) $accurateorbitab_row['accurateorbitab_id'];
			if ( self::accurateorbitab_retired( $accurateorbitab_id ) ) {
				continue;
			}
			if ( isset( $accurateorbitab_by_id[ $accurateorbitab_id ] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Each notification needs its own id.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_by_id[ $accurateorbitab_id ] = $accurateorbitab_row;
		}
		$accurateorbitab_items = array();
		foreach ( $accurateorbitab_catalog as $accurateorbitab_id => $accurateorbitab_spec ) {
			if ( ! isset( $accurateorbitab_by_id[ $accurateorbitab_id ] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Built-in notifications cannot be removed.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_clean = self::accurateorbitab_clean_item( $accurateorbitab_by_id[ $accurateorbitab_id ], $accurateorbitab_spec );
			if ( is_wp_error( $accurateorbitab_clean ) ) {
				return $accurateorbitab_clean;
			}
			$accurateorbitab_items[] = $accurateorbitab_clean;
			unset( $accurateorbitab_by_id[ $accurateorbitab_id ] );
		}
		$accurateorbitab_extras = array_values( $accurateorbitab_by_id );
		/**
		 * Validates notifications that are not built in, before anything is saved.
		 *
		 * Return the cleaned items, a WP_Error to refuse the whole save, or null when no extension
		 * owns them (the save is then refused if any were sent).
		 *
		 * @param array|WP_Error|null $accurateorbitab_result Cleaned items.
		 * @param array               $accurateorbitab_extras Submitted items that are not built in.
		 */
		$accurateorbitab_cleaned = apply_filters( 'accurateorbitab_validate_notifications', null, $accurateorbitab_extras );
		if ( is_wp_error( $accurateorbitab_cleaned ) ) {
			return $accurateorbitab_cleaned;
		}
		if ( ! is_array( $accurateorbitab_cleaned ) ) {
			if ( $accurateorbitab_extras ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Unknown notification.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_cleaned = array();
		}
		update_option( 'ACCURATEORBITAB_notifications', $accurateorbitab_items, false );
		self::accurateorbitab_sync_legacy( $accurateorbitab_items );
		/**
		 * Fires after the notification list is saved, with the cleaned items an extension validated.
		 *
		 * @param array $accurateorbitab_cleaned Items returned by accurateorbitab_validate_notifications.
		 */
		do_action( 'accurateorbitab_notifications_saved', $accurateorbitab_cleaned );
		return self::accurateorbitab_items();
	}

	/**
	 * Return one page of send history, newest first.
	 *
	 * @param int $accurateorbitab_page      page value.
	 * @param int $accurateorbitab_per_page  per page value.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_log( int $accurateorbitab_page, int $accurateorbitab_per_page ): array {
		global $wpdb;
		$accurateorbitab_table    = accurateorbitab_Database::accurateorbitab_table( 'notification_log' );
		$accurateorbitab_per_page = min( 50, max( 1, $accurateorbitab_per_page ) );
		$accurateorbitab_offset   = ( max( 1, $accurateorbitab_page ) - 1 ) * $accurateorbitab_per_page;
		$accurateorbitab_total    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $accurateorbitab_table ) );
		$accurateorbitab_items    = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_appointment_id, accurateorbitab_event, accurateorbitab_recipient, accurateorbitab_status, accurateorbitab_created_at FROM %i ORDER BY accurateorbitab_created_at DESC, accurateorbitab_id DESC LIMIT %d OFFSET %d', $accurateorbitab_table, $accurateorbitab_per_page, $accurateorbitab_offset ), ARRAY_A );
		return array(
			'accurateorbitab_items' => is_array( $accurateorbitab_items ) ? $accurateorbitab_items : array(),
			'accurateorbitab_total' => $accurateorbitab_total,
		);
	}

	/**
	 * Send the built-in emails for a saved appointment.
	 *
	 * New appointment: Booking Confirmed (and Payment Received when it is already paid, once per order).
	 * Existing appointment: Booking Cancelled or Booking Status Changed when the status changed, and
	 * Booking Rescheduled when the start time moved. Extensions listen to
	 * accurateorbitab_notifications_after_save for their own emails.
	 *
	 * @param array $accurateorbitab_appointment  appointment value.
	 * @param array $accurateorbitab_previous     previous value.
	 * @return void Operation result.
	 */
	public static function accurateorbitab_after_save( array $accurateorbitab_appointment, array $accurateorbitab_previous ): void {
		$accurateorbitab_status = (string) ( $accurateorbitab_appointment['accurateorbitab_status'] ?? '' );
		// A draft booking sends nothing; publishing it sends the emails of a new booking.
		if ( 'draft' === $accurateorbitab_status ) {
			return;
		}
		$accurateorbitab_previous_status = (string) ( $accurateorbitab_previous['accurateorbitab_status'] ?? '' );
		$accurateorbitab_new             = ! isset( $accurateorbitab_previous['accurateorbitab_status'] );
		$accurateorbitab_moved           = ! $accurateorbitab_new && (string) ( $accurateorbitab_appointment['accurateorbitab_start_utc'] ?? '' ) !== (string) ( $accurateorbitab_previous['accurateorbitab_start_utc'] ?? '' );
		$accurateorbitab_extra           = array( 'accurateorbitab_previous' => $accurateorbitab_previous );
		if ( $accurateorbitab_new ) {
			if ( 'cancelled' !== $accurateorbitab_status ) {
				// The order (number, total, payment) is part of the booking email when there is one.
				$accurateorbitab_link = self::accurateorbitab_order_of( (int) ( $accurateorbitab_appointment['accurateorbitab_id'] ?? 0 ) );
				$accurateorbitab_full = $accurateorbitab_link ? accurateorbitab_Order_Repository::accurateorbitab_get( (int) $accurateorbitab_link['accurateorbitab_id'] ) : null;
				if ( is_array( $accurateorbitab_full ) ) {
					$accurateorbitab_extra['accurateorbitab_order'] = $accurateorbitab_full;
				}
				self::accurateorbitab_emit( $accurateorbitab_appointment, 'booking_confirmed', $accurateorbitab_extra );
			}
			// A booking paid when it is made (card payment, or staff marking it paid): one email per order.
			if ( in_array( (string) ( $accurateorbitab_appointment['accurateorbitab_payment_status'] ?? '' ), array( 'paid', 'partial' ), true ) ) {
				$accurateorbitab_order = self::accurateorbitab_order_of( (int) ( $accurateorbitab_appointment['accurateorbitab_id'] ?? 0 ) );
				if ( $accurateorbitab_order && (int) $accurateorbitab_order['accurateorbitab_first'] === (int) $accurateorbitab_appointment['accurateorbitab_id'] ) {
					self::accurateorbitab_order_event( (int) $accurateorbitab_order['accurateorbitab_id'], 'payment_received' );
				}
			}
		} else {
			if ( $accurateorbitab_status !== $accurateorbitab_previous_status ) {
				self::accurateorbitab_emit( $accurateorbitab_appointment, 'cancelled' === $accurateorbitab_status ? 'booking_cancelled' : 'booking_status_changed', $accurateorbitab_extra );
			}
			if ( $accurateorbitab_moved && 'cancelled' !== $accurateorbitab_status ) {
				self::accurateorbitab_emit( $accurateorbitab_appointment, 'booking_rescheduled', $accurateorbitab_extra );
			}
		}
		/**
		 * Fires after the built-in emails for a saved appointment are sent.
		 *
		 * @param array $accurateorbitab_appointment Saved appointment.
		 * @param array $accurateorbitab_previous    The appointment before this save, empty for a new one.
		 */
		do_action( 'accurateorbitab_notifications_after_save', $accurateorbitab_appointment, $accurateorbitab_previous );
	}

	/**
	 * Send the payment and order emails after an order changed.
	 *
	 * Payment: paid or part-paid (from another status) sends Payment Received, failed sends Payment
	 * Failed, refunded sends Payment Refunded. Order status: Order Status Changed, unless the new status
	 * only followed the payment change (Pending to Processing on payment), which the payment email covers.
	 *
	 * @param int    $accurateorbitab_order_id        Order ID.
	 * @param string $accurateorbitab_payment_before  Payment status before.
	 * @param string $accurateorbitab_payment_after   Payment status after.
	 * @param string $accurateorbitab_status_before   Order status before.
	 * @param string $accurateorbitab_status_after    Order status after.
	 * @return void
	 */
	public static function accurateorbitab_order_changed( int $accurateorbitab_order_id, string $accurateorbitab_payment_before, string $accurateorbitab_payment_after, string $accurateorbitab_status_before, string $accurateorbitab_status_after ): void {
		$accurateorbitab_paid = array( 'paid', 'partial' );
		if ( $accurateorbitab_payment_after !== $accurateorbitab_payment_before ) {
			if ( in_array( $accurateorbitab_payment_after, $accurateorbitab_paid, true ) && ! in_array( $accurateorbitab_payment_before, $accurateorbitab_paid, true ) ) {
				self::accurateorbitab_order_event( $accurateorbitab_order_id, 'payment_received' );
			} elseif ( 'failed' === $accurateorbitab_payment_after ) {
				self::accurateorbitab_order_event( $accurateorbitab_order_id, 'payment_failed' );
			} elseif ( 'refunded' === $accurateorbitab_payment_after ) {
				self::accurateorbitab_order_event( $accurateorbitab_order_id, 'payment_refunded' );
			}
		}
		if ( $accurateorbitab_status_after === $accurateorbitab_status_before ) {
			return;
		}
		$accurateorbitab_followed = $accurateorbitab_payment_after !== $accurateorbitab_payment_before
			&& accurateorbitab_Order_Repository::accurateorbitab_status_for_payment( $accurateorbitab_payment_after, $accurateorbitab_status_before ) === $accurateorbitab_status_after;
		if ( ! $accurateorbitab_followed && 'refunded' !== $accurateorbitab_payment_after ) {
			self::accurateorbitab_order_event( $accurateorbitab_order_id, 'order_status_changed' );
		}
	}

	/**
	 * Email a new customer account a link to set the password (Account Credentials).
	 *
	 * When the email is turned off, WordPress sends its own new account email instead, so the
	 * customer can still sign in.
	 *
	 * @param int $accurateorbitab_user_id New user ID.
	 * @return void
	 */
	public static function accurateorbitab_account_created( int $accurateorbitab_user_id ): void {
		$accurateorbitab_user = get_userdata( $accurateorbitab_user_id );
		$accurateorbitab_item = self::accurateorbitab_find( 'account_credentials' );
		if ( ! $accurateorbitab_user || ! $accurateorbitab_item || empty( $accurateorbitab_item['accurateorbitab_customer']['accurateorbitab_enabled'] ) || ! self::accurateorbitab_account_mail( $accurateorbitab_user, $accurateorbitab_item ) ) {
			wp_new_user_notification( $accurateorbitab_user_id, null, 'user' );
		}
	}

	/**
	 * Email a customer a link to choose a new password (Password Reset, always on).
	 *
	 * Falls back to the WordPress reset email when the plugin email cannot be sent.
	 *
	 * @param WP_User $accurateorbitab_user Account.
	 * @return void
	 */
	public static function accurateorbitab_password_reset( WP_User $accurateorbitab_user ): void {
		$accurateorbitab_item = self::accurateorbitab_find( 'password_reset' );
		if ( ! $accurateorbitab_item || ! self::accurateorbitab_account_mail( $accurateorbitab_user, $accurateorbitab_item ) ) {
			retrieve_password( $accurateorbitab_user->user_login );
		}
	}

	/**
	 * Send an account email with a fresh set-password link.
	 *
	 * @param WP_User $accurateorbitab_user  Account.
	 * @param array   $accurateorbitab_item  Notification item.
	 * @return bool True when it was sent.
	 */
	private static function accurateorbitab_account_mail( WP_User $accurateorbitab_user, array $accurateorbitab_item ): bool {
		$accurateorbitab_key = get_password_reset_key( $accurateorbitab_user );
		if ( is_wp_error( $accurateorbitab_key ) ) {
			return false;
		}
		$accurateorbitab_context = array(
			'accurateorbitab_id'            => 0,
			'accurateorbitab_customer_name' => trim( (string) $accurateorbitab_user->display_name ),
			'accurateorbitab_email'         => (string) $accurateorbitab_user->user_email,
			'accurateorbitab_account'       => array(
				'username'         => (string) $accurateorbitab_user->user_login,
				'set_password_url' => network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $accurateorbitab_key ) . '&login=' . rawurlencode( $accurateorbitab_user->user_login ), 'login' ),
			),
		);
		$accurateorbitab_item['accurateorbitab_staff']['accurateorbitab_enabled']    = 0;
		$accurateorbitab_item['accurateorbitab_admin']['accurateorbitab_enabled']    = 0;
		$accurateorbitab_item['accurateorbitab_customer']['accurateorbitab_enabled'] = 1;
		return self::accurateorbitab_deliver( $accurateorbitab_context, $accurateorbitab_item, 'accurateorbitab_customer', (string) $accurateorbitab_user->user_email, '' );
	}

	/**
	 * One built-in item by ID.
	 *
	 * @param string $accurateorbitab_event Event ID.
	 * @return array|null Item.
	 */
	private static function accurateorbitab_find( string $accurateorbitab_event ): ?array {
		foreach ( self::accurateorbitab_items() as $accurateorbitab_item ) {
			if ( ( $accurateorbitab_item['accurateorbitab_id'] ?? '' ) === $accurateorbitab_event ) {
				return $accurateorbitab_item;
			}
		}
		return null;
	}

	/**
	 * The order of an appointment, with the ID of its first appointment.
	 *
	 * @param int $accurateorbitab_appointment_id Appointment ID.
	 * @return array|null Order ID and first appointment ID.
	 */
	private static function accurateorbitab_order_of( int $accurateorbitab_appointment_id ): ?array {
		global $wpdb;
		$accurateorbitab_items = accurateorbitab_Database::accurateorbitab_table( 'order_items' );
		$accurateorbitab_order = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_order_id FROM %i WHERE accurateorbitab_appointment_id = %d', $accurateorbitab_items, $accurateorbitab_appointment_id ) );
		if ( ! $accurateorbitab_order ) {
			return null;
		}
		return array(
			'accurateorbitab_id'    => $accurateorbitab_order,
			'accurateorbitab_first' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(accurateorbitab_appointment_id) FROM %i WHERE accurateorbitab_order_id = %d', $accurateorbitab_items, $accurateorbitab_order ) ),
		);
	}

	/**
	 * Send an order email: the order's first appointment gives the customer and booking details.
	 *
	 * Public so extensions that take payments (for example a cart) send Payment Received.
	 *
	 * @param int    $accurateorbitab_order_id Order ID.
	 * @param string $accurateorbitab_event    Event ID.
	 * @return void
	 */
	public static function accurateorbitab_order_event( int $accurateorbitab_order_id, string $accurateorbitab_event ): void {
		// One email per order and event in a request, however many appointments the order has.
		static $accurateorbitab_sent = array();
		if ( isset( $accurateorbitab_sent[ $accurateorbitab_order_id . ':' . $accurateorbitab_event ] ) ) {
			return;
		}
		$accurateorbitab_sent[ $accurateorbitab_order_id . ':' . $accurateorbitab_event ] = true;
		$accurateorbitab_order = accurateorbitab_Order_Repository::accurateorbitab_get( $accurateorbitab_order_id );
		// A draft order (not checked out yet) sends nothing.
		if ( ! is_array( $accurateorbitab_order ) || 'draft' === (string) ( $accurateorbitab_order['accurateorbitab_status'] ?? '' ) ) {
			return;
		}
		$accurateorbitab_context = array();
		foreach ( (array) ( $accurateorbitab_order['accurateorbitab_items'] ?? array() ) as $accurateorbitab_line ) {
			$accurateorbitab_found = accurateorbitab_Appointment_Repository::accurateorbitab_get( (int) ( $accurateorbitab_line['accurateorbitab_appointment_id'] ?? 0 ) );
			if ( is_array( $accurateorbitab_found ) ) {
				$accurateorbitab_context = $accurateorbitab_found;
				break;
			}
		}
		foreach ( array( 'accurateorbitab_customer_name', 'accurateorbitab_email', 'accurateorbitab_phone' ) as $accurateorbitab_field ) {
			if ( ! empty( $accurateorbitab_order[ $accurateorbitab_field ] ) ) {
				$accurateorbitab_context[ $accurateorbitab_field ] = (string) $accurateorbitab_order[ $accurateorbitab_field ];
			}
		}
		$accurateorbitab_context['accurateorbitab_id'] = (int) ( $accurateorbitab_context['accurateorbitab_id'] ?? 0 );
		self::accurateorbitab_emit( $accurateorbitab_context, $accurateorbitab_event, array( 'accurateorbitab_order' => $accurateorbitab_order ) );
		/**
		 * Fires once per order and event in a request, after its emails are sent.
		 *
		 * @param int    $accurateorbitab_order_id Order ID.
		 * @param string $accurateorbitab_event    payment_received, payment_failed, payment_refunded or order_status_changed.
		 * @param array  $accurateorbitab_order    Order record.
		 */
		do_action( 'accurateorbitab_order_event', $accurateorbitab_order_id, $accurateorbitab_event, $accurateorbitab_order );
	}

	/**
	 * Email a payment link to the customer of an order (Payment Link email).
	 *
	 * Sent only when staff ask for it, so the customer message goes out even when the email is
	 * turned off for automatic sending.
	 *
	 * @param int    $accurateorbitab_order_id Order ID.
	 * @param string $accurateorbitab_url      Stripe payment page.
	 * @param string $accurateorbitab_amount   Amount to pay.
	 * @return bool True when the email was sent.
	 */
	public static function accurateorbitab_send_payment_link( int $accurateorbitab_order_id, string $accurateorbitab_url, string $accurateorbitab_amount ): bool {
		$accurateorbitab_item  = self::accurateorbitab_find( 'payment_link' );
		$accurateorbitab_order = accurateorbitab_Order_Repository::accurateorbitab_get( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_item || ! is_array( $accurateorbitab_order ) || ! is_email( (string) ( $accurateorbitab_order['accurateorbitab_email'] ?? '' ) ) ) {
			return false;
		}
		$accurateorbitab_context = array();
		foreach ( (array) ( $accurateorbitab_order['accurateorbitab_items'] ?? array() ) as $accurateorbitab_line ) {
			$accurateorbitab_found = accurateorbitab_Appointment_Repository::accurateorbitab_get( (int) ( $accurateorbitab_line['accurateorbitab_appointment_id'] ?? 0 ) );
			if ( is_array( $accurateorbitab_found ) ) {
				$accurateorbitab_context = $accurateorbitab_found;
				break;
			}
		}
		foreach ( array( 'accurateorbitab_customer_name', 'accurateorbitab_email', 'accurateorbitab_phone' ) as $accurateorbitab_field ) {
			if ( ! empty( $accurateorbitab_order[ $accurateorbitab_field ] ) ) {
				$accurateorbitab_context[ $accurateorbitab_field ] = (string) $accurateorbitab_order[ $accurateorbitab_field ];
			}
		}
		$accurateorbitab_context['accurateorbitab_id']                               = (int) ( $accurateorbitab_context['accurateorbitab_id'] ?? 0 );
		$accurateorbitab_context['accurateorbitab_order']                            = $accurateorbitab_order;
		$accurateorbitab_context['accurateorbitab_payment_link']                     = $accurateorbitab_url;
		$accurateorbitab_context['accurateorbitab_payment_amount']                   = $accurateorbitab_amount;
		$accurateorbitab_item['accurateorbitab_customer']['accurateorbitab_enabled'] = 1;
		return self::accurateorbitab_deliver( $accurateorbitab_context, $accurateorbitab_item, 'accurateorbitab_customer', (string) $accurateorbitab_order['accurateorbitab_email'], (string) ( $accurateorbitab_context['accurateorbitab_staff_name'] ?? '' ) );
	}

	/**
	 * Send one named notification when it is still in the list.
	 *
	 * @param array  $accurateorbitab_appointment  appointment value.
	 * @param string $accurateorbitab_event        event value.
	 * @param array  $accurateorbitab_extra        Extra context: accurateorbitab_previous, accurateorbitab_order.
	 * @return void Operation result.
	 */
	private static function accurateorbitab_emit( array $accurateorbitab_appointment, string $accurateorbitab_event, array $accurateorbitab_extra = array() ): void {
		$accurateorbitab_item = self::accurateorbitab_find( $accurateorbitab_event );
		if ( $accurateorbitab_item ) {
			self::accurateorbitab_emit_item( array_merge( $accurateorbitab_appointment, $accurateorbitab_extra ), $accurateorbitab_item );
		}
	}

	/**
	 * Send the enabled customer, staff and admin messages of one notification item and log each send.
	 *
	 * Public so extensions send their notifications with the same mailer, placeholders and log.
	 *
	 * @param array $accurateorbitab_appointment  appointment value.
	 * @param array $accurateorbitab_item         item value.
	 * @return void Operation result.
	 */
	public static function accurateorbitab_emit_item( array $accurateorbitab_appointment, array $accurateorbitab_item ): void {
		global $wpdb;
		$accurateorbitab_staff      = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_name, accurateorbitab_email FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'staff' ), (int) ( $accurateorbitab_appointment['accurateorbitab_staff_id'] ?? 0 ) ), ARRAY_A );
		$accurateorbitab_staff_name = is_array( $accurateorbitab_staff ) ? (string) $accurateorbitab_staff['accurateorbitab_name'] : '';
		self::accurateorbitab_deliver( $accurateorbitab_appointment, $accurateorbitab_item, 'accurateorbitab_customer', (string) ( $accurateorbitab_appointment['accurateorbitab_email'] ?? '' ), $accurateorbitab_staff_name );
		// Staff emails belong to the Staff addon; bookings without staff have no recipient anyway.
		if ( accurateorbitab_Addons::accurateorbitab_staff_enabled() ) {
			self::accurateorbitab_deliver( $accurateorbitab_appointment, $accurateorbitab_item, 'accurateorbitab_staff', is_array( $accurateorbitab_staff ) ? (string) $accurateorbitab_staff['accurateorbitab_email'] : '', $accurateorbitab_staff_name );
		}
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		self::accurateorbitab_deliver( $accurateorbitab_appointment, $accurateorbitab_item, 'accurateorbitab_admin', (string) ( $accurateorbitab_settings['accurateorbitab_admin_email'] ?? get_option( 'admin_email' ) ), $accurateorbitab_staff_name );
	}

	/**
	 * Mail one channel as HTML and record the attempt.
	 *
	 * Bodies are HTML. A plain-text body (saved before 1.4, or from an extension) is turned into
	 * paragraphs first. Placeholder values are escaped in the body; the detail tables are built here.
	 *
	 * @param array  $accurateorbitab_appointment  appointment value.
	 * @param array  $accurateorbitab_item         item value.
	 * @param string $accurateorbitab_key          key value.
	 * @param string $accurateorbitab_recipient    recipient value.
	 * @param string $accurateorbitab_staff_name   staff name value.
	 * @return bool True when the email was sent.
	 */
	private static function accurateorbitab_deliver( array $accurateorbitab_appointment, array $accurateorbitab_item, string $accurateorbitab_key, string $accurateorbitab_recipient, string $accurateorbitab_staff_name ): bool {
		global $wpdb;
		$accurateorbitab_channel = $accurateorbitab_item[ $accurateorbitab_key ] ?? array();
		if ( empty( $accurateorbitab_channel['accurateorbitab_enabled'] ) || ! is_email( $accurateorbitab_recipient ) ) {
			return false;
		}
		/**
		 * Filters whether one channel of an email is sent for an appointment.
		 *
		 * For example, an extension that sends one email for several appointments booked together
		 * skips the customer email of all but the first.
		 *
		 * @param bool   $accurateorbitab_send        True to send.
		 * @param array  $accurateorbitab_appointment Appointment.
		 * @param array  $accurateorbitab_item        Notification item.
		 * @param string $accurateorbitab_key         Channel: accurateorbitab_customer, accurateorbitab_staff or accurateorbitab_admin.
		 */
		if ( ! apply_filters( 'accurateorbitab_send_notification', true, $accurateorbitab_appointment, $accurateorbitab_item, $accurateorbitab_key ) ) {
			return false;
		}
		/**
		 * Filters the email body template before its placeholders are replaced.
		 *
		 * @param string $accurateorbitab_body        Body with placeholders.
		 * @param array  $accurateorbitab_appointment Appointment.
		 * @param array  $accurateorbitab_item        Notification item.
		 * @param string $accurateorbitab_key         Channel: accurateorbitab_customer, accurateorbitab_staff or accurateorbitab_admin.
		 */
		$accurateorbitab_body     = (string) apply_filters( 'accurateorbitab_notification_body', (string) ( $accurateorbitab_channel['accurateorbitab_body'] ?? '' ), $accurateorbitab_appointment, $accurateorbitab_item, $accurateorbitab_key );
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		$accurateorbitab_settings = is_array( $accurateorbitab_settings ) ? $accurateorbitab_settings : array();
		$accurateorbitab_from     = sanitize_email( (string) ( $accurateorbitab_settings['accurateorbitab_from_email'] ?? get_option( 'admin_email' ) ) );
		$accurateorbitab_name     = str_replace( array( "\r", "\n" ), '', sanitize_text_field( (string) ( $accurateorbitab_settings['accurateorbitab_from_name'] ?? get_bloginfo( 'name' ) ) ) );
		$accurateorbitab_replace  = self::accurateorbitab_replace_map( $accurateorbitab_appointment, $accurateorbitab_staff_name, $accurateorbitab_settings );
		$accurateorbitab_html     = array();
		foreach ( $accurateorbitab_replace as $accurateorbitab_token => $accurateorbitab_value ) {
			$accurateorbitab_html[ $accurateorbitab_token ] = in_array( $accurateorbitab_token, self::accurateorbitab_blocks(), true ) ? $accurateorbitab_value : esc_html( $accurateorbitab_value );
		}
		$accurateorbitab_blocks = self::accurateorbitab_block_values( $accurateorbitab_appointment, $accurateorbitab_replace );
		$accurateorbitab_html   = array_merge( $accurateorbitab_html, $accurateorbitab_blocks );
		if ( ! preg_match( '/<[a-z!\/][^>]*>/i', $accurateorbitab_body ) ) {
			$accurateorbitab_body = wpautop( esc_html( $accurateorbitab_body ) );
		}
		$accurateorbitab_message = self::accurateorbitab_layout( strtr( $accurateorbitab_body, $accurateorbitab_html ) );
		$accurateorbitab_headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( 'smtp' === ( $accurateorbitab_settings['accurateorbitab_mail_method'] ?? 'wp_mail' ) && is_email( $accurateorbitab_from ) ) {
			$accurateorbitab_headers[] = 'From: ' . $accurateorbitab_name . ' <' . $accurateorbitab_from . '>';
		}
		if ( ! empty( $accurateorbitab_channel['accurateorbitab_cc'] ) ) {
			$accurateorbitab_headers[] = 'Cc: ' . $accurateorbitab_channel['accurateorbitab_cc'];
		}
		$accurateorbitab_sent = false;
		if ( 'smtp' !== ( $accurateorbitab_settings['accurateorbitab_mail_method'] ?? 'wp_mail' ) || is_email( $accurateorbitab_from ) ) {
			$accurateorbitab_result = self::accurateorbitab_send(
				$accurateorbitab_recipient,
				str_replace( array( "\r", "\n" ), '', wp_strip_all_tags( strtr( (string) $accurateorbitab_channel['accurateorbitab_subject'], $accurateorbitab_replace ) ) ),
				$accurateorbitab_message,
				$accurateorbitab_headers,
				$accurateorbitab_settings
			);
			$accurateorbitab_sent   = ! empty( $accurateorbitab_result['accurateorbitab_sent'] );
		}
		$wpdb->insert(
			accurateorbitab_Database::accurateorbitab_table( 'notification_log' ),
			array(
				'accurateorbitab_appointment_id' => (int) ( $accurateorbitab_appointment['accurateorbitab_id'] ?? 0 ),
				'accurateorbitab_event'          => substr( (string) ( $accurateorbitab_item['accurateorbitab_id'] ?? '' ), 0, 40 ),
				'accurateorbitab_recipient'      => sanitize_email( $accurateorbitab_recipient ),
				'accurateorbitab_status'         => $accurateorbitab_sent ? 'sent' : 'failed',
				'accurateorbitab_created_at'     => current_time( 'mysql', true ),
			)
		);
		return $accurateorbitab_sent;
	}

	/**
	 * Placeholders that stand for HTML tables built by the plugin.
	 *
	 * @return string[] Tokens.
	 */
	private static function accurateorbitab_blocks(): array {
		return array( '{appointment_details}', '{customer_details}', '{order_details}' );
	}

	/**
	 * Wrap an email body in a simple, mail-client friendly layout.
	 *
	 * @param string $accurateorbitab_body Body HTML.
	 * @return string Full HTML.
	 */
	private static function accurateorbitab_layout( string $accurateorbitab_body ): string {
		$accurateorbitab_html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head>'
			. '<body style="margin:0;padding:24px;background:#f4f6f8;">'
			. '<div style="max-width:600px;margin:0 auto;padding:28px;background:#ffffff;border:1px solid #e5e7eb;border-radius:10px;'
			. 'font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#1f2937;">'
			. $accurateorbitab_body
			. '</div></body></html>';
		// Headings and paragraphs keep the same spacing in every mail client.
		$accurateorbitab_html = str_replace(
			array( '<h2>', '<p>' ),
			array( '<h2 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#101828;">', '<p style="margin:0 0 14px;">' ),
			$accurateorbitab_html
		);
		/**
		 * Filters the full HTML of a plugin email.
		 *
		 * @param string $accurateorbitab_html Full HTML.
		 * @param string $accurateorbitab_body Body HTML inside the layout.
		 */
		return (string) apply_filters( 'accurateorbitab_email_html', $accurateorbitab_html, $accurateorbitab_body );
	}

	/**
	 * HTML tables for {appointment_details}, {customer_details} and {order_details}.
	 *
	 * @param array $accurateorbitab_context  Appointment context.
	 * @param array $accurateorbitab_values   Plain placeholder values.
	 * @return array Token => HTML.
	 */
	private static function accurateorbitab_block_values( array $accurateorbitab_context, array $accurateorbitab_values ): array {
		$accurateorbitab_table = static function ( array $accurateorbitab_rows, string $accurateorbitab_heading = '' ): string {
			$accurateorbitab_html = '';
			foreach ( $accurateorbitab_rows as $accurateorbitab_label => $accurateorbitab_value ) {
				if ( '' === trim( (string) $accurateorbitab_value ) ) {
					continue;
				}
				$accurateorbitab_html .= '<tr><td style="padding:8px 12px;border:1px solid #e5e7eb;background:#f9fafb;width:38%;"><strong>' . esc_html( $accurateorbitab_label ) . '</strong></td>'
					. '<td style="padding:8px 12px;border:1px solid #e5e7eb;">' . esc_html( (string) $accurateorbitab_value ) . '</td></tr>';
			}
			if ( '' === $accurateorbitab_html ) {
				return '';
			}
			$accurateorbitab_title = '' === $accurateorbitab_heading ? '' : '<h3 style="margin:24px 0 8px;font-size:16px;color:#101828;">' . esc_html( $accurateorbitab_heading ) . '</h3>';
			return $accurateorbitab_title . '<table role="presentation" style="border-collapse:collapse;width:100%;margin:0 0 12px;">' . $accurateorbitab_html . '</table>';
		};
		$accurateorbitab_has   = ! empty( $accurateorbitab_context['accurateorbitab_start_utc'] );
		return array(
			'{appointment_details}' => $accurateorbitab_has ? $accurateorbitab_table(
				array(
					__( 'Service', 'accurateorbit-appointment-booking' ) => $accurateorbitab_values['{service_name}'],
					__( 'Staff', 'accurateorbit-appointment-booking' )   => $accurateorbitab_values['{staff_name}'],
					__( 'Date', 'accurateorbit-appointment-booking' )    => $accurateorbitab_values['{appointment_date}'],
					__( 'Time', 'accurateorbit-appointment-booking' )    => trim( $accurateorbitab_values['{appointment_start_time}'] . ' – ' . $accurateorbitab_values['{appointment_end_time}'], ' –' ),
					__( 'Status', 'accurateorbit-appointment-booking' )  => $accurateorbitab_values['{appointment_status}'],
					__( 'Price', 'accurateorbit-appointment-booking' )   => $accurateorbitab_values['{appointment_price}'],
				),
				__( 'Appointment details', 'accurateorbit-appointment-booking' )
			) : '',
			'{customer_details}'    => $accurateorbitab_table(
				array(
					__( 'Name', 'accurateorbit-appointment-booking' )  => $accurateorbitab_values['{customer_name}'],
					__( 'Email', 'accurateorbit-appointment-booking' ) => $accurateorbitab_values['{customer_email}'],
					__( 'Phone', 'accurateorbit-appointment-booking' ) => $accurateorbitab_values['{customer_phone}'],
				),
				__( 'Customer details', 'accurateorbit-appointment-booking' )
			),
			'{order_details}'       => '' !== $accurateorbitab_values['{order_number}'] ? $accurateorbitab_table(
				array(
					__( 'Order', 'accurateorbit-appointment-booking' )          => $accurateorbitab_values['{order_number}'],
					__( 'Order status', 'accurateorbit-appointment-booking' )   => $accurateorbitab_values['{order_status}'],
					__( 'Total', 'accurateorbit-appointment-booking' )          => $accurateorbitab_values['{order_total}'],
					__( 'Amount paid', 'accurateorbit-appointment-booking' )    => $accurateorbitab_values['{amount_paid}'],
					__( 'Balance due', 'accurateorbit-appointment-booking' )    => $accurateorbitab_values['{amount_due}'],
					__( 'Payment method', 'accurateorbit-appointment-booking' ) => $accurateorbitab_values['{payment_method}'],
					__( 'Payment status', 'accurateorbit-appointment-booking' ) => $accurateorbitab_values['{payment_status}'],
				),
				__( 'Order and payment', 'accurateorbit-appointment-booking' )
			) : '',
		);
	}

	/**
	 * Placeholder values for one appointment (and its order or account, when the email is about them).
	 *
	 * {tokens} are the current placeholders; the %tokens% of emails saved before 1.4 still work.
	 *
	 * @param array  $accurateorbitab_appointment  appointment value.
	 * @param string $accurateorbitab_staff_name   staff name value.
	 * @param array  $accurateorbitab_settings     settings value.
	 * @return array Operation result.
	 */
	private static function accurateorbitab_replace_map( array $accurateorbitab_appointment, string $accurateorbitab_staff_name, array $accurateorbitab_settings ): array {
		$accurateorbitab_customer = trim( (string) ( $accurateorbitab_appointment['accurateorbitab_customer_name'] ?? '' ) );
		$accurateorbitab_parts    = preg_split( '/\s+/', $accurateorbitab_customer, 2 );
		$accurateorbitab_first    = is_array( $accurateorbitab_parts ) ? (string) ( $accurateorbitab_parts[0] ?? '' ) : '';
		$accurateorbitab_last     = is_array( $accurateorbitab_parts ) ? (string) ( $accurateorbitab_parts[1] ?? '' ) : '';
		$accurateorbitab_date_fmt = (string) get_option( 'date_format' );
		$accurateorbitab_time_fmt = (string) get_option( 'time_format' );
		$accurateorbitab_moment   = static function ( string $accurateorbitab_utc ) {
			$accurateorbitab_parsed = '' === $accurateorbitab_utc ? false : DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $accurateorbitab_utc, new DateTimeZone( 'UTC' ) );
			return $accurateorbitab_parsed instanceof DateTimeImmutable ? $accurateorbitab_parsed->getTimestamp() : null;
		};
		$accurateorbitab_start    = $accurateorbitab_moment( (string) ( $accurateorbitab_appointment['accurateorbitab_start_utc'] ?? '' ) );
		$accurateorbitab_end      = $accurateorbitab_moment( (string) ( $accurateorbitab_appointment['accurateorbitab_end_utc'] ?? '' ) );
		$accurateorbitab_previous = is_array( $accurateorbitab_appointment['accurateorbitab_previous'] ?? null ) ? $accurateorbitab_appointment['accurateorbitab_previous'] : array();
		$accurateorbitab_before   = $accurateorbitab_moment( (string) ( $accurateorbitab_previous['accurateorbitab_start_utc'] ?? '' ) );
		$accurateorbitab_date     = null === $accurateorbitab_start ? '' : wp_date( $accurateorbitab_date_fmt, $accurateorbitab_start );
		$accurateorbitab_time     = null === $accurateorbitab_start ? '' : wp_date( $accurateorbitab_time_fmt, $accurateorbitab_start );
		$accurateorbitab_company  = sanitize_text_field( (string) ( $accurateorbitab_settings['accurateorbitab_business_name'] ?? get_bloginfo( 'name' ) ) );
		$accurateorbitab_currency = sanitize_text_field( (string) ( $accurateorbitab_settings['accurateorbitab_currency'] ?? 'USD' ) );
		$accurateorbitab_money    = static function ( $accurateorbitab_amount ) use ( $accurateorbitab_currency ): string {
			// Currency symbol and position from Settings, as on every other plugin screen.
			return null === $accurateorbitab_amount || '' === $accurateorbitab_amount ? '' : accurateorbitab_Validation::accurateorbitab_format_money( $accurateorbitab_amount, $accurateorbitab_currency );
		};
		$accurateorbitab_price    = $accurateorbitab_money( $accurateorbitab_appointment['accurateorbitab_price'] ?? 0 );
		$accurateorbitab_when     = trim( $accurateorbitab_date . ' ' . $accurateorbitab_time );
		$accurateorbitab_all_day  = ! empty( $accurateorbitab_appointment['accurateorbitab_all_day'] );
		$accurateorbitab_end_time = null === $accurateorbitab_end ? '' : wp_date( $accurateorbitab_time_fmt, $accurateorbitab_end );
		$accurateorbitab_minutes  = (int) ( $accurateorbitab_appointment['accurateorbitab_duration_minutes'] ?? 0 );
		/* translators: %d: minutes. */
		$accurateorbitab_length = $accurateorbitab_minutes ? sprintf( _n( '%d minute', '%d minutes', $accurateorbitab_minutes, 'accurateorbit-appointment-booking' ), $accurateorbitab_minutes ) : '';
		if ( $accurateorbitab_all_day && null !== $accurateorbitab_start && null !== $accurateorbitab_end ) {
			// Day service: the dates it covers instead of clock times (it ends at midnight after its last day).
			$accurateorbitab_days  = max( 1, (int) round( $accurateorbitab_minutes / ( DAY_IN_SECONDS / MINUTE_IN_SECONDS ) ) );
			$accurateorbitab_final = wp_date( $accurateorbitab_date_fmt, $accurateorbitab_end - DAY_IN_SECONDS / 2 );
			if ( $accurateorbitab_final !== $accurateorbitab_date ) {
				/* translators: 1: first date of a day service booking, 2: its last date. */
				$accurateorbitab_date = sprintf( __( '%1$s – %2$s', 'accurateorbit-appointment-booking' ), $accurateorbitab_date, $accurateorbitab_final );
			}
			$accurateorbitab_time     = __( 'All day', 'accurateorbit-appointment-booking' );
			$accurateorbitab_end_time = '';
			/* translators: %d: number of days. */
			$accurateorbitab_length = sprintf( _n( '%d day', '%d days', $accurateorbitab_days, 'accurateorbit-appointment-booking' ), $accurateorbitab_days );
			/* translators: 1: date or dates of a day service booking, 2: "All day". */
			$accurateorbitab_when = sprintf( __( '%1$s (%2$s)', 'accurateorbit-appointment-booking' ), $accurateorbitab_date, $accurateorbitab_time );
		}
		$accurateorbitab_statuses = array(
			'pending'    => __( 'Pending', 'accurateorbit-appointment-booking' ),
			'confirmed'  => __( 'Approved', 'accurateorbit-appointment-booking' ),
			'completed'  => __( 'Completed', 'accurateorbit-appointment-booking' ),
			'cancelled'  => __( 'Cancelled', 'accurateorbit-appointment-booking' ),
			'no_show'    => __( 'No Show', 'accurateorbit-appointment-booking' ),
			'processing' => __( 'Processing', 'accurateorbit-appointment-booking' ),
			'partial'    => __( 'Partially paid', 'accurateorbit-appointment-booking' ),
			'paid'       => __( 'Paid', 'accurateorbit-appointment-booking' ),
			'refunded'   => __( 'Refunded', 'accurateorbit-appointment-booking' ),
			'failed'     => __( 'Failed', 'accurateorbit-appointment-booking' ),
		) + accurateorbitab_Stripe::accurateorbitab_gateway_labels();
		$accurateorbitab_label    = static function ( $accurateorbitab_value ) use ( $accurateorbitab_statuses ): string {
			return (string) ( $accurateorbitab_statuses[ (string) $accurateorbitab_value ] ?? $accurateorbitab_value );
		};
		$accurateorbitab_order    = is_array( $accurateorbitab_appointment['accurateorbitab_order'] ?? null ) ? $accurateorbitab_appointment['accurateorbitab_order'] : array();
		$accurateorbitab_account  = is_array( $accurateorbitab_appointment['accurateorbitab_account'] ?? null ) ? $accurateorbitab_appointment['accurateorbitab_account'] : array();
		$accurateorbitab_total    = $accurateorbitab_order ? (float) ( $accurateorbitab_order['accurateorbitab_total'] ?? 0 ) : null;
		$accurateorbitab_paid     = $accurateorbitab_order && isset( $accurateorbitab_order['accurateorbitab_paid_amount'] ) ? (float) $accurateorbitab_order['accurateorbitab_paid_amount'] : ( $accurateorbitab_order && 'paid' === ( $accurateorbitab_order['accurateorbitab_payment_status'] ?? '' ) ? $accurateorbitab_total : null );
		$accurateorbitab_page     = (int) ( $accurateorbitab_settings['accurateorbitab_account_page_id'] ?? 0 );
		$accurateorbitab_mine     = $accurateorbitab_page && in_array( get_post_status( $accurateorbitab_page ), array( 'publish', 'private' ), true ) ? (string) get_permalink( $accurateorbitab_page ) : home_url( '/' );
		$accurateorbitab_id       = (int) ( $accurateorbitab_appointment['accurateorbitab_id'] ?? 0 );
		$accurateorbitab_map      = array(
			'{company_name}'           => $accurateorbitab_company,
			'{company_phone}'          => sanitize_text_field( (string) ( $accurateorbitab_settings['accurateorbitab_company_phone'] ?? '' ) ),
			'{company_address}'        => sanitize_textarea_field( (string) ( $accurateorbitab_settings['accurateorbitab_company_address'] ?? '' ) ),
			'{site_name}'              => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'{site_url}'               => home_url( '/' ),
			'{customer_name}'          => $accurateorbitab_customer,
			'{customer_first_name}'    => $accurateorbitab_first,
			'{customer_last_name}'     => $accurateorbitab_last,
			'{customer_email}'         => (string) ( $accurateorbitab_appointment['accurateorbitab_email'] ?? '' ),
			'{customer_phone}'         => (string) ( $accurateorbitab_appointment['accurateorbitab_phone'] ?? '' ),
			'{service_name}'           => (string) ( $accurateorbitab_appointment['accurateorbitab_service_name'] ?? '' ),
			'{staff_name}'             => $accurateorbitab_staff_name,
			'{appointment_id}'         => $accurateorbitab_id ? '#' . $accurateorbitab_id : '',
			'{appointment_date}'       => $accurateorbitab_date,
			'{appointment_start_time}' => $accurateorbitab_time,
			'{appointment_end_time}'   => $accurateorbitab_end_time,
			'{appointment_duration}'   => $accurateorbitab_length,
			'{appointment_status}'     => $accurateorbitab_label( $accurateorbitab_appointment['accurateorbitab_status'] ?? '' ),
			'{appointment_price}'      => $accurateorbitab_id ? $accurateorbitab_price : '',
			'{appointment_note}'       => (string) ( $accurateorbitab_appointment['accurateorbitab_note'] ?? '' ),
			'{previous_date}'          => null === $accurateorbitab_before ? '' : wp_date( $accurateorbitab_date_fmt, $accurateorbitab_before ),
			'{previous_time}'          => null === $accurateorbitab_before ? '' : ( ! empty( $accurateorbitab_previous['accurateorbitab_all_day'] ) ? __( 'All day', 'accurateorbit-appointment-booking' ) : wp_date( $accurateorbitab_time_fmt, $accurateorbitab_before ) ),
			'{my_bookings_url}'        => $accurateorbitab_mine,
			'{admin_appointment_url}'  => admin_url( 'admin.php?page=accurateorbitab-services#/appointments' ),
			'{order_number}'           => $accurateorbitab_order ? '#ORD-' . str_pad( (string) (int) ( $accurateorbitab_order['accurateorbitab_id'] ?? 0 ), 6, '0', STR_PAD_LEFT ) : '',
			'{order_status}'           => $accurateorbitab_order ? $accurateorbitab_label( $accurateorbitab_order['accurateorbitab_status'] ?? '' ) : '',
			'{order_total}'            => $accurateorbitab_money( $accurateorbitab_total ),
			'{amount_paid}'            => $accurateorbitab_money( $accurateorbitab_paid ),
			'{amount_due}'             => null !== $accurateorbitab_total && null !== $accurateorbitab_paid ? $accurateorbitab_money( max( 0, $accurateorbitab_total - $accurateorbitab_paid ) ) : '',
			'{payment_method}'         => $accurateorbitab_order ? $accurateorbitab_label( $accurateorbitab_order['accurateorbitab_payment_gateway'] ?? '' ) : '',
			'{payment_status}'         => $accurateorbitab_order ? $accurateorbitab_label( $accurateorbitab_order['accurateorbitab_payment_status'] ?? '' ) : '',
			'{transaction_id}'         => $accurateorbitab_order ? (string) ( $accurateorbitab_order['accurateorbitab_transaction_id'] ?? '' ) : '',
			'{admin_order_url}'        => admin_url( 'admin.php?page=accurateorbitab-services#/orders' ),
			'{payment_link}'           => esc_url_raw( (string) ( $accurateorbitab_appointment['accurateorbitab_payment_link'] ?? '' ) ),
			'{payment_amount}'         => isset( $accurateorbitab_appointment['accurateorbitab_payment_amount'] ) ? $accurateorbitab_money( $accurateorbitab_appointment['accurateorbitab_payment_amount'] ) : '',
			'{username}'               => (string) ( $accurateorbitab_account['username'] ?? '' ),
			'{set_password_url}'       => (string) ( $accurateorbitab_account['set_password_url'] ?? '' ),
			'{login_url}'              => wp_login_url( $accurateorbitab_mine ),
			// Placeholders of emails saved before version 1.4.
			'%customer_first_name%'    => $accurateorbitab_first,
			'%customer_last_name%'     => $accurateorbitab_last,
			'%customer_email%'         => (string) ( $accurateorbitab_appointment['accurateorbitab_email'] ?? '' ),
			'%customer_phone%'         => (string) ( $accurateorbitab_appointment['accurateorbitab_phone'] ?? '' ),
			'%service_name%'           => (string) ( $accurateorbitab_appointment['accurateorbitab_service_name'] ?? '' ),
			'%staff_name%'             => $accurateorbitab_staff_name,
			'%appointment_date%'       => $accurateorbitab_date,
			'%appointment_time%'       => $accurateorbitab_time,
			'%appointment_price%'      => $accurateorbitab_price,
			'%company_name%'           => $accurateorbitab_company,
			'{appointment_time}'       => $accurateorbitab_when,
		);
		foreach ( self::accurateorbitab_blocks() as $accurateorbitab_block ) {
			$accurateorbitab_map[ $accurateorbitab_block ] = '';
		}
		/**
		 * Filters the email placeholders for one appointment. Extensions add their own values.
		 *
		 * @param array $accurateorbitab_map         Placeholder => value (plain text; escaped in HTML bodies).
		 * @param array $accurateorbitab_appointment Appointment.
		 */
		$accurateorbitab_filtered = apply_filters( 'accurateorbitab_notification_placeholders', $accurateorbitab_map, $accurateorbitab_appointment );
		return is_array( $accurateorbitab_filtered ) ? array_map( 'strval', $accurateorbitab_filtered ) : $accurateorbitab_map;
	}

	/**
	 * Built-in emails: each event, who can receive it, and its default subject and message.
	 *
	 * Events: booking_confirmed, booking_rescheduled, booking_cancelled, booking_status_changed,
	 * payment_received, payment_failed, payment_refunded, order_status_changed, account_credentials
	 * and password_reset. Messages are HTML; {placeholders} are replaced when the email is sent.
	 *
	 * @return array Event specs keyed by event ID.
	 */
	private static function accurateorbitab_catalog(): array {
		// Shared parts, so every email has the same layout: heading, greeting, short message,
		// detail tables (each with its own heading, left out when empty), a button, help line and sign-off.
		$accurateorbitab_title  = static function ( string $accurateorbitab_text ): string {
			return '<h2>' . esc_html( $accurateorbitab_text ) . '</h2>';
		};
		$accurateorbitab_line   = static function ( string $accurateorbitab_text ): string {
			return '<p>' . esc_html( $accurateorbitab_text ) . '</p>';
		};
		$accurateorbitab_button = static function ( string $accurateorbitab_url, string $accurateorbitab_label ): string {
			return '<p style="margin:24px 0;"><a href="' . $accurateorbitab_url . '" style="display:inline-block;padding:12px 22px;background-color:#1e7bff;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;">' . esc_html( $accurateorbitab_label ) . '</a></p>';
		};
		$accurateorbitab_hi     = '<p>' . esc_html__( 'Hi {customer_first_name},', 'accurateorbit-appointment-booking' ) . '</p>';
		$accurateorbitab_team   = '<p>' . esc_html__( 'Hello,', 'accurateorbit-appointment-booking' ) . '</p>';
		$accurateorbitab_help   = '<p>' . esc_html__( 'Have a question or need to change something? Just reply to this email and we will be happy to help.', 'accurateorbit-appointment-booking' ) . '</p>';
		$accurateorbitab_sign   = '<p>' . esc_html__( 'Warm regards,', 'accurateorbit-appointment-booking' ) . '<br><strong>{company_name}</strong></p>';
		$accurateorbitab_close  = $accurateorbitab_help . $accurateorbitab_sign;
		$accurateorbitab_mine   = $accurateorbitab_button( '{my_bookings_url}', __( 'View my bookings', 'accurateorbit-appointment-booking' ) );
		$accurateorbitab_open   = $accurateorbitab_button( '{admin_appointment_url}', __( 'Open in dashboard', 'accurateorbit-appointment-booking' ) );
		$accurateorbitab_dash   = $accurateorbitab_button( '{admin_order_url}', __( 'Open order in dashboard', 'accurateorbit-appointment-booking' ) );
		return array(
			'booking_confirmed'      => self::accurateorbitab_event_spec(
				__( 'Booking Confirmed', 'accurateorbit-appointment-booking' ),
				__( 'Sent when a new booking is made, by a customer on the booking form or by staff in the admin. A booking that waits for your approval shows the status Pending.', 'accurateorbit-appointment-booking' ),
				array( 'booking', 'order' ),
				array(
					'customer' => array(
						__( 'Booking received: {service_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Thank you for your booking', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'We have received your booking with {company_name}. Your appointment details are below.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}{order_details}' . $accurateorbitab_mine . $accurateorbitab_close,
					),
					'staff'    => array(
						__( 'New booking: {service_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'New booking', 'accurateorbit-appointment-booking' ) ) . '<p>' . esc_html__( 'Hello {staff_name},', 'accurateorbit-appointment-booking' ) . '</p>'
						. $accurateorbitab_line( __( '{customer_name} has booked an appointment with you.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}{customer_details}',
					),
					'admin'    => array(
						__( 'New booking from {customer_name}: {service_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'New booking received', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_team
						. $accurateorbitab_line( __( '{customer_name} has made a new booking.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}{customer_details}{order_details}' . $accurateorbitab_open,
					),
				)
			),
			'booking_rescheduled'    => self::accurateorbitab_event_spec(
				__( 'Booking Rescheduled', 'accurateorbit-appointment-booking' ),
				__( 'Sent when the date or time of an appointment changes: in the admin, on the calendar, or by the customer in My Bookings.', 'accurateorbit-appointment-booking' ),
				array( 'booking', 'reschedule' ),
				array(
					'customer' => array(
						__( 'Your appointment has a new time: {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Your appointment was rescheduled', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'Your appointment, previously on {previous_date} at {previous_time}, has been moved. Here are the updated details:', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}' . $accurateorbitab_mine . $accurateorbitab_close,
					),
					'staff'    => array(
						__( 'Appointment rescheduled: {customer_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Appointment rescheduled', 'accurateorbit-appointment-booking' ) ) . '<p>' . esc_html__( 'Hello {staff_name},', 'accurateorbit-appointment-booking' ) . '</p>'
						. $accurateorbitab_line( __( 'Your appointment with {customer_name} has moved from {previous_date} at {previous_time} to the new time below.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}',
					),
					'admin'    => array(
						__( 'Appointment rescheduled: {customer_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Appointment rescheduled', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_team
						. $accurateorbitab_line( __( 'The appointment of {customer_name} has moved from {previous_date} at {previous_time} to the new time below.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}{customer_details}' . $accurateorbitab_open,
					),
				)
			),
			'booking_cancelled'      => self::accurateorbitab_event_spec(
				__( 'Booking Cancelled', 'accurateorbit-appointment-booking' ),
				__( 'Sent when an appointment is cancelled, by staff in the admin or by the customer in My Bookings.', 'accurateorbit-appointment-booking' ),
				array( 'booking' ),
				array(
					'customer' => array(
						__( 'Your appointment on {appointment_date} has been cancelled', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Appointment cancelled', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'The appointment below has been cancelled. We would be glad to see you another time, so feel free to book again whenever it suits you.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}' . $accurateorbitab_button( '{site_url}', __( 'Book again', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_close,
					),
					'staff'    => array(
						__( 'Appointment cancelled: {customer_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Appointment cancelled', 'accurateorbit-appointment-booking' ) ) . '<p>' . esc_html__( 'Hello {staff_name},', 'accurateorbit-appointment-booking' ) . '</p>'
						. $accurateorbitab_line( __( 'The appointment below with {customer_name} has been cancelled, so this time is free again.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}',
					),
					'admin'    => array(
						__( 'Appointment cancelled: {customer_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Appointment cancelled', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_team
						. $accurateorbitab_line( __( 'The appointment below has been cancelled.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}{customer_details}' . $accurateorbitab_open,
					),
				)
			),
			'booking_status_changed' => self::accurateorbitab_event_spec(
				__( 'Booking Status Changed', 'accurateorbit-appointment-booking' ),
				__( 'Sent when the status of an appointment changes to anything other than Cancelled, for example from Pending to Approved, or to Completed or No Show.', 'accurateorbit-appointment-booking' ),
				array( 'booking' ),
				array(
					'customer' => array(
						__( 'Your appointment is now {appointment_status}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Appointment update', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'The status of your appointment has been updated to {appointment_status}.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}' . $accurateorbitab_mine . $accurateorbitab_close,
					),
					'staff'    => array(
						__( 'Appointment {appointment_status}: {customer_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Appointment update', 'accurateorbit-appointment-booking' ) ) . '<p>' . esc_html__( 'Hello {staff_name},', 'accurateorbit-appointment-booking' ) . '</p>'
						. $accurateorbitab_line( __( 'Your appointment with {customer_name} is now {appointment_status}.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}',
					),
					'admin'    => array(
						__( 'Appointment {appointment_status}: {customer_name} on {appointment_date}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Appointment update', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_team
						. $accurateorbitab_line( __( 'The appointment of {customer_name} is now {appointment_status}.', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}' . $accurateorbitab_open,
					),
				)
			),
			'payment_received'       => self::accurateorbitab_event_spec(
				__( 'Payment Received', 'accurateorbit-appointment-booking' ),
				__( 'Sent when an order is paid or part-paid: a card payment on the booking form, or staff marking the order Paid.', 'accurateorbit-appointment-booking' ),
				array( 'booking', 'order' ),
				array(
					'customer' => array(
						__( 'Payment received for order {order_number}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Thank you for your payment', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'We have received your payment of {amount_paid}. Please keep this email as your receipt.', 'accurateorbit-appointment-booking' ) )
						. '{order_details}{appointment_details}' . $accurateorbitab_mine . $accurateorbitab_close,
					),
					'admin'    => array(
						__( 'Payment received: order {order_number} from {customer_name}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Payment received', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_team
						. $accurateorbitab_line( __( '{customer_name} has paid {amount_paid} for order {order_number}.', 'accurateorbit-appointment-booking' ) )
						. '{order_details}{appointment_details}' . $accurateorbitab_dash,
					),
				)
			),
			'payment_failed'         => self::accurateorbitab_event_spec(
				__( 'Payment Failed', 'accurateorbit-appointment-booking' ),
				__( 'Sent when the payment of an order is marked Failed.', 'accurateorbit-appointment-booking' ),
				array( 'booking', 'order' ),
				array(
					'customer' => array(
						__( 'Action needed: payment for order {order_number} was not completed', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Your payment was not completed', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'We were not able to take the payment for your order, so it is still unpaid. Please reply to this email or contact us to arrange payment and keep your appointment.', 'accurateorbit-appointment-booking' ) )
						. '{order_details}{appointment_details}' . $accurateorbitab_sign,
					),
					'admin'    => array(
						__( 'Payment failed: order {order_number} from {customer_name}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Payment failed', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_team
						. $accurateorbitab_line( __( 'The payment for order {order_number} from {customer_name} has failed. You may want to contact the customer.', 'accurateorbit-appointment-booking' ) )
						. '{order_details}{customer_details}' . $accurateorbitab_dash,
					),
				)
			),
			'payment_refunded'       => self::accurateorbitab_event_spec(
				__( 'Payment Refunded', 'accurateorbit-appointment-booking' ),
				__( 'Sent when the payment of an order is marked Refunded.', 'accurateorbit-appointment-booking' ),
				array( 'booking', 'order' ),
				array(
					'customer' => array(
						__( 'Your refund for order {order_number}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Your refund has been processed', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'We have refunded your payment for the order below. Depending on your bank, it may take a few business days to appear on your statement.', 'accurateorbit-appointment-booking' ) )
						. '{order_details}' . $accurateorbitab_close,
					),
					'admin'    => array(
						__( 'Refund recorded: order {order_number} from {customer_name}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Refund recorded', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_team
						. $accurateorbitab_line( __( 'Order {order_number} from {customer_name} has been marked as refunded.', 'accurateorbit-appointment-booking' ) )
						. '{order_details}' . $accurateorbitab_dash,
					),
				)
			),
			'order_status_changed'   => self::accurateorbitab_event_spec(
				__( 'Order Status Changed', 'accurateorbit-appointment-booking' ),
				__( 'Sent when staff change the status of an order, for example to Completed or Cancelled. A status that only follows a payment change sends the payment email instead.', 'accurateorbit-appointment-booking' ),
				array( 'booking', 'order' ),
				array(
					'customer' => array(
						__( 'Order {order_number} is now {order_status}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Order update', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'The status of your order {order_number} has been updated to {order_status}.', 'accurateorbit-appointment-booking' ) )
						. '{order_details}' . $accurateorbitab_mine . $accurateorbitab_close,
					),
					'admin'    => array(
						__( 'Order {order_number} is now {order_status}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Order update', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_team
						. $accurateorbitab_line( __( 'Order {order_number} from {customer_name} is now {order_status}.', 'accurateorbit-appointment-booking' ) )
						. '{order_details}' . $accurateorbitab_dash,
						0,
					),
				)
			),
			'payment_link'           => self::accurateorbitab_event_spec(
				__( 'Payment Link', 'accurateorbit-appointment-booking' ),
				__( 'Sent when staff email a payment link from an order (Payment box, Payment link), and with Pay Later bookings when that is turned on in Settings, Payments. The customer pays the balance by card on a secure Stripe page; the link works for 7 days.', 'accurateorbit-appointment-booking' ),
				array( 'booking', 'order', 'link' ),
				array(
					'customer' => array(
						__( 'Pay for your booking with {company_name}', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Complete your payment', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'Please use the secure link below to pay {payment_amount} for your booking. The link works for 7 days.', 'accurateorbit-appointment-booking' ) )
						. $accurateorbitab_button( '{payment_link}', __( 'Pay now', 'accurateorbit-appointment-booking' ) )
						. '{appointment_details}{order_details}' . $accurateorbitab_close,
					),
				)
			),
			'account_credentials'    => self::accurateorbitab_event_spec(
				__( 'Account Credentials', 'accurateorbit-appointment-booking' ),
				__( 'Sent when a customer account is created with a booking (Settings, Customer Panel, "Create WordPress user upon appointment booking"), with a link to set a password. When this email is off, WordPress sends its own new account email instead.', 'accurateorbit-appointment-booking' ),
				array( 'account' ),
				array(
					'customer' => array(
						__( 'Your {company_name} account is ready', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Welcome! Your account is ready', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'We have created an account for you, so you can view, reschedule or cancel your bookings online at any time.', 'accurateorbit-appointment-booking' ) )
						. '<p>' . esc_html__( 'Username:', 'accurateorbit-appointment-booking' ) . ' <strong>{username}</strong></p>'
						. $accurateorbitab_button( '{set_password_url}', __( 'Set your password', 'accurateorbit-appointment-booking' ) )
						. $accurateorbitab_line( __( 'For your security, this link can be used once. After setting your password, sign in from your bookings page.', 'accurateorbit-appointment-booking' ) )
						. $accurateorbitab_close,
					),
				)
			),
			'password_reset'         => self::accurateorbitab_event_spec(
				__( 'Password Reset', 'accurateorbit-appointment-booking' ),
				__( 'Sent when a customer asks for a new password on the My Bookings sign-in form. It cannot be turned off, because customers need it to get back into their account.', 'accurateorbit-appointment-booking' ),
				array( 'account' ),
				array(
					'customer' => array(
						__( 'Reset your {company_name} password', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_title( __( 'Reset your password', 'accurateorbit-appointment-booking' ) ) . $accurateorbitab_hi
						. $accurateorbitab_line( __( 'We received a request to reset the password for your account ({username}). Click the button below to choose a new one.', 'accurateorbit-appointment-booking' ) )
						. $accurateorbitab_button( '{set_password_url}', __( 'Choose a new password', 'accurateorbit-appointment-booking' ) )
						. $accurateorbitab_line( __( 'If you did not request this, you can safely ignore this email. Your password will not change.', 'accurateorbit-appointment-booking' ) )
						. $accurateorbitab_sign,
					),
				),
				array( 'customer' )
			),
		);
	}

	/**
	 * Bring an unedited "Booking Confirmed" customer email up to the current default text.
	 *
	 * Earlier versions ended the first paragraph with a sentence about a later approval email.
	 * A stored body that is exactly that old default (as built or as saved) gets the new default;
	 * an edited body is left alone.
	 *
	 * @param array $accurateorbitab_stored Stored notification list, changed in place.
	 * @return bool True when the list changed.
	 */
	private static function accurateorbitab_refresh_confirmed_default( array &$accurateorbitab_stored ): bool {
		$accurateorbitab_catalog = self::accurateorbitab_catalog();
		$accurateorbitab_new     = (string) ( $accurateorbitab_catalog['booking_confirmed']['accurateorbitab_customer']['accurateorbitab_body'] ?? '' );
		$accurateorbitab_short   = '<p>' . esc_html__( 'We have received your booking with {company_name}. Your appointment details are below.', 'accurateorbit-appointment-booking' ) . '</p>';
		// The removed English sentence, kept only to recognise the old default.
		$accurateorbitab_removed = ' If the status is Pending, we will email you again as soon as it is approved.';
		$accurateorbitab_long    = substr( $accurateorbitab_short, 0, -4 ) . esc_html( $accurateorbitab_removed ) . '</p>';
		$accurateorbitab_old     = str_replace( $accurateorbitab_short, $accurateorbitab_long, $accurateorbitab_new );
		if ( '' === $accurateorbitab_new || $accurateorbitab_old === $accurateorbitab_new ) {
			return false;
		}
		$accurateorbitab_changed = false;
		foreach ( $accurateorbitab_stored as $accurateorbitab_index => $accurateorbitab_item ) {
			if ( ! is_array( $accurateorbitab_item ) || 'booking_confirmed' !== ( $accurateorbitab_item['accurateorbitab_id'] ?? '' ) ) {
				continue;
			}
			$accurateorbitab_body = (string) ( $accurateorbitab_item['accurateorbitab_customer']['accurateorbitab_body'] ?? '' );
			// Saved bodies pass through wp_kses_post(), which tidies inline styles, so match either form.
			if ( $accurateorbitab_old === $accurateorbitab_body || wp_kses_post( $accurateorbitab_old ) === $accurateorbitab_body ) {
				$accurateorbitab_stored[ $accurateorbitab_index ]['accurateorbitab_customer']['accurateorbitab_body'] = $accurateorbitab_new;
				$accurateorbitab_changed = true;
			}
		}
		return $accurateorbitab_changed;
	}

	/**
	 * Build one event spec.
	 *
	 * @param string $accurateorbitab_label        Event name.
	 * @param string $accurateorbitab_description  When it is sent.
	 * @param array  $accurateorbitab_groups       Placeholder groups: booking, reschedule, order, account.
	 * @param array  $accurateorbitab_defaults     Recipient (customer, staff, admin) => array( subject, body, enabled? ).
	 * @param array  $accurateorbitab_locked       Recipients whose email cannot be turned off.
	 * @return array Spec.
	 */
	private static function accurateorbitab_event_spec( string $accurateorbitab_label, string $accurateorbitab_description, array $accurateorbitab_groups, array $accurateorbitab_defaults, array $accurateorbitab_locked = array() ): array {
		$accurateorbitab_spec = array(
			'accurateorbitab_kind'        => 'builtin',
			'accurateorbitab_locked'      => 1,
			'accurateorbitab_label'       => $accurateorbitab_label,
			'accurateorbitab_description' => $accurateorbitab_description,
			'accurateorbitab_channels'    => array_keys( $accurateorbitab_defaults ),
			'accurateorbitab_required'    => $accurateorbitab_locked,
			'accurateorbitab_groups'      => $accurateorbitab_groups,
		);
		foreach ( array( 'customer', 'staff', 'admin' ) as $accurateorbitab_who ) {
			$accurateorbitab_default = $accurateorbitab_defaults[ $accurateorbitab_who ] ?? null;
			$accurateorbitab_spec[ 'accurateorbitab_' . $accurateorbitab_who ] = is_array( $accurateorbitab_default )
				? self::accurateorbitab_message( (int) ( $accurateorbitab_default[2] ?? 1 ), '', $accurateorbitab_default[0], $accurateorbitab_default[1] )
				: self::accurateorbitab_message( 0, '', $accurateorbitab_label, '' );
		}
		return $accurateorbitab_spec;
	}

	/**
	 * Placeholders offered for an event, by group.
	 *
	 * @param array $accurateorbitab_groups Groups from the event spec.
	 * @return string[] Placeholders.
	 */
	private static function accurateorbitab_placeholders( array $accurateorbitab_groups ): array {
		$accurateorbitab_sets = array(
			'site'       => array( '{company_name}', '{company_phone}', '{company_address}', '{site_name}', '{site_url}' ),
			'customer'   => array( '{customer_name}', '{customer_first_name}', '{customer_last_name}', '{customer_email}', '{customer_phone}', '{customer_details}' ),
			'booking'    => array( '{service_name}', '{staff_name}', '{appointment_id}', '{appointment_date}', '{appointment_start_time}', '{appointment_end_time}', '{appointment_duration}', '{appointment_status}', '{appointment_price}', '{appointment_note}', '{appointment_details}', '{my_bookings_url}', '{admin_appointment_url}' ),
			'reschedule' => array( '{previous_date}', '{previous_time}' ),
			'order'      => array( '{order_number}', '{order_status}', '{order_total}', '{amount_paid}', '{amount_due}', '{payment_method}', '{payment_status}', '{transaction_id}', '{order_details}', '{admin_order_url}' ),
			'account'    => array( '{username}', '{set_password_url}', '{login_url}', '{my_bookings_url}' ),
			'link'       => array( '{payment_link}', '{payment_amount}' ),
		);
		$accurateorbitab_list = array_merge( $accurateorbitab_sets['site'], $accurateorbitab_sets['customer'] );
		foreach ( $accurateorbitab_groups as $accurateorbitab_group ) {
			$accurateorbitab_list = array_merge( $accurateorbitab_list, $accurateorbitab_sets[ $accurateorbitab_group ] ?? array() );
		}
		return array_values( array_unique( $accurateorbitab_list ) );
	}

	/**
	 * Reminder and follow-up emails are no longer offered.
	 *
	 * @param string $accurateorbitab_id  id value.
	 * @return bool Operation result.
	 */
	private static function accurateorbitab_retired( string $accurateorbitab_id ): bool {
		return in_array( $accurateorbitab_id, array( 'appointment_reminder', 'appointment_follow_up' ), true );
	}

	/**
	 * A built-in item with the default messages of its event.
	 *
	 * @param string $accurateorbitab_id    Event ID.
	 * @param array  $accurateorbitab_spec  Event spec.
	 * @return array Item.
	 */
	private static function accurateorbitab_default_item( string $accurateorbitab_id, array $accurateorbitab_spec ): array {
		return array(
			'accurateorbitab_id'       => $accurateorbitab_id,
			'accurateorbitab_label'    => $accurateorbitab_spec['accurateorbitab_label'],
			'accurateorbitab_kind'     => 'builtin',
			'accurateorbitab_locked'   => 1,
			'accurateorbitab_customer' => $accurateorbitab_spec['accurateorbitab_customer'],
			'accurateorbitab_staff'    => $accurateorbitab_spec['accurateorbitab_staff'],
			'accurateorbitab_admin'    => $accurateorbitab_spec['accurateorbitab_admin'],
		);
	}

	/**
	 * The built-in list in catalog order: stored messages where they exist, defaults for the rest.
	 *
	 * Lists saved before version 1.4 used four emails (on_approval, on_pending, on_cancellation,
	 * on_reschedule). They are carried over once: Cancellation and Reschedule keep their edited text,
	 * CC and switches in Booking Cancelled and Booking Rescheduled; Approval and Pending were about a
	 * status, so they keep only their switches and CC (Booking Confirmed is on when either was on,
	 * Booking Status Changed follows Approval) and get the new default text.
	 *
	 * @param array $accurateorbitab_stored Stored built-in items.
	 * @return array Items.
	 */
	private static function accurateorbitab_seed( array $accurateorbitab_stored = array() ): array {
		$accurateorbitab_by_id = array();
		foreach ( $accurateorbitab_stored as $accurateorbitab_item ) {
			if ( is_array( $accurateorbitab_item ) && isset( $accurateorbitab_item['accurateorbitab_id'] ) ) {
				$accurateorbitab_by_id[ (string) $accurateorbitab_item['accurateorbitab_id'] ] = $accurateorbitab_item;
			}
		}
		$accurateorbitab_items = array();
		foreach ( self::accurateorbitab_catalog() as $accurateorbitab_id => $accurateorbitab_spec ) {
			$accurateorbitab_item = self::accurateorbitab_default_item( $accurateorbitab_id, $accurateorbitab_spec );
			if ( isset( $accurateorbitab_by_id[ $accurateorbitab_id ] ) ) {
				foreach ( array( 'accurateorbitab_customer', 'accurateorbitab_staff', 'accurateorbitab_admin' ) as $accurateorbitab_key ) {
					if ( is_array( $accurateorbitab_by_id[ $accurateorbitab_id ][ $accurateorbitab_key ] ?? null ) ) {
						$accurateorbitab_item[ $accurateorbitab_key ] = array_merge( $accurateorbitab_item[ $accurateorbitab_key ], $accurateorbitab_by_id[ $accurateorbitab_id ][ $accurateorbitab_key ] );
					}
				}
			} else {
				$accurateorbitab_item = self::accurateorbitab_carry_over( $accurateorbitab_item, $accurateorbitab_by_id );
			}
			$accurateorbitab_items[] = $accurateorbitab_item;
		}
		return $accurateorbitab_items;
	}

	/**
	 * Carry a pre-1.4 email over to the event that replaced it (see accurateorbitab_seed()).
	 *
	 * @param array $accurateorbitab_item  New item with default messages.
	 * @param array $accurateorbitab_old   Stored items by ID.
	 * @return array Item.
	 */
	private static function accurateorbitab_carry_over( array $accurateorbitab_item, array $accurateorbitab_old ): array {
		$accurateorbitab_text   = array(
			'booking_cancelled'   => 'on_cancellation',
			'booking_rescheduled' => 'on_reschedule',
		);
		$accurateorbitab_switch = array(
			'booking_confirmed'      => array( 'on_pending', 'on_approval' ),
			'booking_status_changed' => array( 'on_approval' ),
		);
		$accurateorbitab_id     = (string) $accurateorbitab_item['accurateorbitab_id'];
		foreach ( array( 'accurateorbitab_customer', 'accurateorbitab_staff', 'accurateorbitab_admin' ) as $accurateorbitab_key ) {
			if ( isset( $accurateorbitab_text[ $accurateorbitab_id ] ) && is_array( $accurateorbitab_old[ $accurateorbitab_text[ $accurateorbitab_id ] ][ $accurateorbitab_key ] ?? null ) ) {
				$accurateorbitab_item[ $accurateorbitab_key ] = array_merge( $accurateorbitab_item[ $accurateorbitab_key ], $accurateorbitab_old[ $accurateorbitab_text[ $accurateorbitab_id ] ][ $accurateorbitab_key ] );
			}
			$accurateorbitab_sources = array_filter(
				$accurateorbitab_switch[ $accurateorbitab_id ] ?? array(),
				static function ( $accurateorbitab_source ) use ( $accurateorbitab_old, $accurateorbitab_key ) {
					return is_array( $accurateorbitab_old[ $accurateorbitab_source ][ $accurateorbitab_key ] ?? null );
				}
			);
			if ( $accurateorbitab_sources ) {
				$accurateorbitab_on = 0;
				$accurateorbitab_cc = '';
				foreach ( $accurateorbitab_sources as $accurateorbitab_source ) {
					$accurateorbitab_on = max( $accurateorbitab_on, empty( $accurateorbitab_old[ $accurateorbitab_source ][ $accurateorbitab_key ]['accurateorbitab_enabled'] ) ? 0 : 1 );
					$accurateorbitab_cc = '' !== $accurateorbitab_cc ? $accurateorbitab_cc : (string) ( $accurateorbitab_old[ $accurateorbitab_source ][ $accurateorbitab_key ]['accurateorbitab_cc'] ?? '' );
				}
				$accurateorbitab_item[ $accurateorbitab_key ]['accurateorbitab_enabled'] = $accurateorbitab_on;
				$accurateorbitab_item[ $accurateorbitab_key ]['accurateorbitab_cc']      = $accurateorbitab_cc;
			}
		}
		return $accurateorbitab_item;
	}

	/**
	 * Add the translated name, description, recipients, placeholders and defaults of each built-in email.
	 *
	 * @param array $accurateorbitab_items  items value.
	 * @return array Operation result.
	 */
	private static function accurateorbitab_present( array $accurateorbitab_items ): array {
		$accurateorbitab_catalog = self::accurateorbitab_catalog();
		foreach ( $accurateorbitab_items as $accurateorbitab_index => $accurateorbitab_item ) {
			$accurateorbitab_spec = $accurateorbitab_catalog[ (string) ( $accurateorbitab_item['accurateorbitab_id'] ?? '' ) ] ?? null;
			if ( ! $accurateorbitab_spec ) {
				continue;
			}
			$accurateorbitab_items[ $accurateorbitab_index ] = array_merge(
				$accurateorbitab_item,
				array(
					'accurateorbitab_label'        => $accurateorbitab_spec['accurateorbitab_label'],
					'accurateorbitab_description'  => $accurateorbitab_spec['accurateorbitab_description'],
					'accurateorbitab_channels'     => $accurateorbitab_spec['accurateorbitab_channels'],
					'accurateorbitab_required'     => $accurateorbitab_spec['accurateorbitab_required'],
					'accurateorbitab_placeholders' => self::accurateorbitab_placeholders( $accurateorbitab_spec['accurateorbitab_groups'] ),
					// The default subject and message of each recipient, for "Reset to default".
					'accurateorbitab_defaults'     => array(
						'accurateorbitab_customer' => $accurateorbitab_spec['accurateorbitab_customer'],
						'accurateorbitab_staff'    => $accurateorbitab_spec['accurateorbitab_staff'],
						'accurateorbitab_admin'    => $accurateorbitab_spec['accurateorbitab_admin'],
					),
				)
			);
		}
		return $accurateorbitab_items;
	}

	/**
	 * Validate one notification item.
	 *
	 * @param array $accurateorbitab_row   row value.
	 * @param array $accurateorbitab_spec  spec value.
	 * @return mixed Operation result.
	 */
	private static function accurateorbitab_clean_item( array $accurateorbitab_row, array $accurateorbitab_spec ) {
		$accurateorbitab_customer = self::accurateorbitab_clean_channel( is_array( $accurateorbitab_row['accurateorbitab_customer'] ?? null ) ? $accurateorbitab_row['accurateorbitab_customer'] : array() );
		$accurateorbitab_staff    = self::accurateorbitab_clean_channel( is_array( $accurateorbitab_row['accurateorbitab_staff'] ?? null ) ? $accurateorbitab_row['accurateorbitab_staff'] : array() );
		if ( is_wp_error( $accurateorbitab_customer ) ) {
			return $accurateorbitab_customer;
		}
		if ( is_wp_error( $accurateorbitab_staff ) ) {
			return $accurateorbitab_staff;
		}
		$accurateorbitab_admin = self::accurateorbitab_clean_channel( $accurateorbitab_row['accurateorbitab_admin'] ?? self::accurateorbitab_message( 0, '', $accurateorbitab_staff['accurateorbitab_subject'], $accurateorbitab_staff['accurateorbitab_body'] ) );
		if ( is_wp_error( $accurateorbitab_admin ) ) {
			return $accurateorbitab_admin; }
		$accurateorbitab_label = sanitize_text_field( (string) ( $accurateorbitab_row['accurateorbitab_label'] ?? '' ) );
		if ( ! empty( $accurateorbitab_spec['accurateorbitab_locked'] ) ) {
			$accurateorbitab_label = (string) ( $accurateorbitab_spec['accurateorbitab_label'] ?? $accurateorbitab_label );
		}
		if ( '' === $accurateorbitab_label || strlen( $accurateorbitab_label ) > 120 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a notification name.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_item = array(
			'accurateorbitab_id'       => (string) $accurateorbitab_row['accurateorbitab_id'],
			'accurateorbitab_label'    => $accurateorbitab_label,
			'accurateorbitab_kind'     => 'builtin' === ( $accurateorbitab_spec['accurateorbitab_kind'] ?? '' ) ? 'builtin' : 'custom',
			'accurateorbitab_locked'   => empty( $accurateorbitab_spec['accurateorbitab_locked'] ) ? 0 : 1,
			'accurateorbitab_customer' => $accurateorbitab_customer,
			'accurateorbitab_staff'    => $accurateorbitab_staff,
			'accurateorbitab_admin'    => $accurateorbitab_admin,
		);
		// A recipient the event has no message for stays off; a required one (Password Reset) stays on.
		foreach ( array( 'customer', 'staff', 'admin' ) as $accurateorbitab_who ) {
			if ( isset( $accurateorbitab_spec['accurateorbitab_channels'] ) && ! in_array( $accurateorbitab_who, $accurateorbitab_spec['accurateorbitab_channels'], true ) ) {
				$accurateorbitab_item[ 'accurateorbitab_' . $accurateorbitab_who ] = $accurateorbitab_spec[ 'accurateorbitab_' . $accurateorbitab_who ];
			}
			if ( in_array( $accurateorbitab_who, $accurateorbitab_spec['accurateorbitab_required'] ?? array(), true ) ) {
				$accurateorbitab_item[ 'accurateorbitab_' . $accurateorbitab_who ]['accurateorbitab_enabled'] = 1;
			}
		}
		return $accurateorbitab_item;
	}

	/**
	 * Validate one audience message: subject, body, CC and the on/off switch.
	 *
	 * Public so extensions validate their notification messages the same way.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @return array|WP_Error Clean message.
	 */
	public static function accurateorbitab_clean_channel( array $accurateorbitab_input ) {
		$accurateorbitab_subject = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_subject'] ?? '' ) );
		// Messages are HTML from the editor; only markup allowed in posts is kept.
		$accurateorbitab_body = wp_kses_post( (string) ( $accurateorbitab_input['accurateorbitab_body'] ?? '' ) );
		$accurateorbitab_cc   = self::accurateorbitab_cc( (string) ( $accurateorbitab_input['accurateorbitab_cc'] ?? '' ) );
		if ( is_wp_error( $accurateorbitab_cc ) ) {
			return $accurateorbitab_cc;
		}
		if ( '' === $accurateorbitab_subject || strlen( $accurateorbitab_subject ) > 190 || strlen( $accurateorbitab_body ) > 20000 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a subject and message for a known notification.', 'accurateorbit-appointment-booking' ) );
		}
		return self::accurateorbitab_message( empty( $accurateorbitab_input['accurateorbitab_enabled'] ) ? 0 : 1, $accurateorbitab_cc, $accurateorbitab_subject, $accurateorbitab_body );
	}

	/**
	 * Keep at most five CC addresses.
	 *
	 * @param string $accurateorbitab_value  value.
	 * @return mixed Operation result.
	 */
	private static function accurateorbitab_cc( string $accurateorbitab_value ) {
		$accurateorbitab_value = str_replace( array( "\r", "\n" ), '', $accurateorbitab_value );
		if ( strlen( $accurateorbitab_value ) > 500 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter valid CC email addresses.', 'accurateorbit-appointment-booking' ) );
		}
		if ( '' === trim( $accurateorbitab_value ) ) {
			return '';
		}
		$accurateorbitab_clean = array();
		foreach ( preg_split( '/\s*,\s*/', trim( $accurateorbitab_value ) ) as $accurateorbitab_part ) {
			$accurateorbitab_email = sanitize_email( (string) $accurateorbitab_part );
			if ( ! is_email( $accurateorbitab_email ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter valid CC email addresses.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_clean[] = $accurateorbitab_email;
			if ( count( $accurateorbitab_clean ) > 5 ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'CC is limited to 5 addresses.', 'accurateorbit-appointment-booking' ) );
			}
		}
		return implode( ', ', $accurateorbitab_clean );
	}

	/**
	 * Copy edited customer messages back to the legacy rows.
	 *
	 * @param array $accurateorbitab_items  items value.
	 * @return void Operation result.
	 */
	private static function accurateorbitab_sync_legacy( array $accurateorbitab_items ): void {
		global $wpdb;
		$accurateorbitab_map = array(
			'booking_confirmed'    => 'booking_created',
			'booking_cancelled'    => 'booking_cancelled',
			'appointment_reminder' => 'reminder',
		);
		foreach ( $accurateorbitab_items as $accurateorbitab_item ) {
			$accurateorbitab_event = $accurateorbitab_map[ $accurateorbitab_item['accurateorbitab_id'] ] ?? '';
			if ( '' === $accurateorbitab_event ) {
				continue;
			}
			$wpdb->update(
				accurateorbitab_Database::accurateorbitab_table( 'notification_templates' ),
				array(
					'accurateorbitab_subject' => $accurateorbitab_item['accurateorbitab_customer']['accurateorbitab_subject'],
					'accurateorbitab_body'    => $accurateorbitab_item['accurateorbitab_customer']['accurateorbitab_body'],
					'accurateorbitab_enabled' => (int) $accurateorbitab_item['accurateorbitab_customer']['accurateorbitab_enabled'],
				),
				array(
					'accurateorbitab_event'   => $accurateorbitab_event,
					'accurateorbitab_channel' => 'email',
				)
			);
		}
	}

	/**
	 * Shape one stored message.
	 *
	 * @param int    $accurateorbitab_enabled  enabled value.
	 * @param string $accurateorbitab_cc       cc value.
	 * @param string $accurateorbitab_subject  subject value.
	 * @param string $accurateorbitab_body     body value.
	 * @return array Operation result.
	 */
	private static function accurateorbitab_message( int $accurateorbitab_enabled, string $accurateorbitab_cc, string $accurateorbitab_subject, string $accurateorbitab_body ): array {
		return array(
			'accurateorbitab_enabled' => $accurateorbitab_enabled,
			'accurateorbitab_cc'      => $accurateorbitab_cc,
			'accurateorbitab_subject' => $accurateorbitab_subject,
			'accurateorbitab_body'    => $accurateorbitab_body,
		);
	}

	/**
	 * Apply SMTP only while this plugin is sending, leaving other WordPress mail unchanged.
	 *
	 * @param object $accurateorbitab_phpmailer  phpmailer value.
	 * @return void Operation result.
	 */
	public static function accurateorbitab_phpmailer( $accurateorbitab_phpmailer ): void {
		$accurateorbitab_context = self::$accurateorbitab_mail_context;
		if ( ! is_array( $accurateorbitab_context ) || 'smtp' !== ( $accurateorbitab_context['accurateorbitab_mail_method'] ?? '' ) || ! is_object( $accurateorbitab_phpmailer ) || ! method_exists( $accurateorbitab_phpmailer, 'isSMTP' ) ) {
			return;
		}
		$accurateorbitab_secure   = (string) ( $accurateorbitab_context['accurateorbitab_smtp_secure'] ?? 'tls' );
		$accurateorbitab_secure   = in_array( $accurateorbitab_secure, array( 'tls', 'ssl', 'none' ), true ) ? $accurateorbitab_secure : 'tls';
		$accurateorbitab_username = (string) ( $accurateorbitab_context['accurateorbitab_smtp_username'] ?? '' );
		// PHPMailer requires these public property names.
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$accurateorbitab_phpmailer->isSMTP();
		$accurateorbitab_phpmailer->Host        = (string) ( $accurateorbitab_context['accurateorbitab_smtp_host'] ?? '' );
		$accurateorbitab_phpmailer->Port        = (int) ( $accurateorbitab_context['accurateorbitab_smtp_port'] ?? 587 );
		$accurateorbitab_phpmailer->SMTPAuth    = '' !== $accurateorbitab_username;
		$accurateorbitab_phpmailer->Username    = $accurateorbitab_username;
		$accurateorbitab_phpmailer->Password    = (string) ( $accurateorbitab_context['accurateorbitab_smtp_password'] ?? '' );
		$accurateorbitab_phpmailer->SMTPSecure  = 'none' === $accurateorbitab_secure ? '' : $accurateorbitab_secure;
		$accurateorbitab_phpmailer->SMTPAutoTLS = 'tls' === $accurateorbitab_secure;
		$accurateorbitab_phpmailer->Timeout     = 15;
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * Remember the current mail failure without logging the message.
	 *
	 * @param WP_Error $accurateorbitab_error  error value.
	 * @return void Operation result.
	 */
	public static function accurateorbitab_capture_mail_failure( WP_Error $accurateorbitab_error ): void {
		self::$accurateorbitab_mail_error = $accurateorbitab_error->get_error_message();
	}

	/**
	 * Send one message and report a redacted failure.
	 *
	 * @param string $accurateorbitab_to        to value.
	 * @param string $accurateorbitab_subject   subject value.
	 * @param string $accurateorbitab_message   message value.
	 * @param array  $accurateorbitab_headers   headers value.
	 * @param array  $accurateorbitab_settings  settings value.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_send( string $accurateorbitab_to, string $accurateorbitab_subject, string $accurateorbitab_message, array $accurateorbitab_headers, array $accurateorbitab_settings ): array {
		self::$accurateorbitab_mail_context = $accurateorbitab_settings;
		self::$accurateorbitab_mail_error   = '';
		add_action( 'wp_mail_failed', array( 'accurateorbitab_Notification_Repository', 'accurateorbitab_capture_mail_failure' ) );
		try {
			$accurateorbitab_sent = (bool) wp_mail( $accurateorbitab_to, $accurateorbitab_subject, $accurateorbitab_message, $accurateorbitab_headers );
		} catch ( Throwable $accurateorbitab_caught ) {
			self::$accurateorbitab_mail_error = $accurateorbitab_caught->getMessage();
			$accurateorbitab_sent             = false;
		}
		remove_action( 'wp_mail_failed', array( 'accurateorbitab_Notification_Repository', 'accurateorbitab_capture_mail_failure' ) );
		$accurateorbitab_error              = self::accurateorbitab_redact_mail_error( self::$accurateorbitab_mail_error, (string) ( $accurateorbitab_settings['accurateorbitab_smtp_password'] ?? '' ) );
		self::$accurateorbitab_mail_context = null;
		self::$accurateorbitab_mail_error   = '';
		return array(
			'accurateorbitab_sent'  => $accurateorbitab_sent && '' === $accurateorbitab_error,
			'accurateorbitab_error' => $accurateorbitab_sent ? '' : $accurateorbitab_error,
		);
	}

	/**
	 * Send the sender-settings test message.
	 *
	 * @param string $accurateorbitab_to        to value.
	 * @param array  $accurateorbitab_settings  settings value.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_send_test( string $accurateorbitab_to, array $accurateorbitab_settings ): array {
		$accurateorbitab_from    = sanitize_email( (string) ( $accurateorbitab_settings['accurateorbitab_from_email'] ?? '' ) );
		$accurateorbitab_name    = str_replace( array( "\r", "\n" ), '', sanitize_text_field( (string) ( $accurateorbitab_settings['accurateorbitab_from_name'] ?? get_bloginfo( 'name' ) ) ) );
		$accurateorbitab_headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( 'smtp' === ( $accurateorbitab_settings['accurateorbitab_mail_method'] ?? 'wp_mail' ) && is_email( $accurateorbitab_from ) ) {
			$accurateorbitab_headers[] = 'From: ' . $accurateorbitab_name . ' <' . $accurateorbitab_from . '>';
		}
		return self::accurateorbitab_send(
			$accurateorbitab_to,
			__( 'Test email from AccurateOrbit Appointment Booking', 'accurateorbit-appointment-booking' ),
			__( 'This is a test email to verify your email settings. If you received this, your configuration is working.', 'accurateorbit-appointment-booking' ),
			$accurateorbitab_headers,
			$accurateorbitab_settings
		);
	}

	/**
	 * Remove a saved password and control characters from a mail error.
	 *
	 * @param string $accurateorbitab_error     error value.
	 * @param string $accurateorbitab_password  password value.
	 * @return string Operation result.
	 */
	private static function accurateorbitab_redact_mail_error( string $accurateorbitab_error, string $accurateorbitab_password ): string {
		if ( strlen( $accurateorbitab_password ) >= 4 ) {
			$accurateorbitab_error = str_replace( $accurateorbitab_password, '***', $accurateorbitab_error );
		}
		$accurateorbitab_error = sanitize_text_field( wp_strip_all_tags( $accurateorbitab_error ) );
		if ( strlen( $accurateorbitab_error ) > 240 ) {
			$accurateorbitab_error = substr( $accurateorbitab_error, 0, 240 );
		}
		return $accurateorbitab_error;
	}
}
