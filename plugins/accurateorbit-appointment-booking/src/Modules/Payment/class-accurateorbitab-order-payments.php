<?php
/**
 * Order payments: payment history, Stripe refunds and Stripe payment links.
 *
 * Every online money movement of an order is one row in the order_payments table:
 * - payment: a Stripe card payment (made while booking, or through a payment link);
 * - refund:  money sent back for one payment (parent ID = that payment row);
 * - link:    a payment link sent for the balance; it becomes a payment once paid.
 *
 * A payment link is a page of this site (valid for seven days, signed with the site's salt). Opening it
 * sends the customer to a Stripe Checkout page for the amount; a Checkout page Stripe has closed (they
 * last at most a day) is replaced by a new one, so the emailed link keeps working.
 *
 * Refunds go to Stripe with an idempotency key, so a double click or a retry never refunds twice.
 * A payment link is checked with Stripe when the customer comes back from Checkout and whenever the
 * order's payments are shown in the admin, so no webhook is needed.
 *
 * Cancelled appointments are not owed: the amount the order still asks for is its total less the
 * share of its cancelled appointments. Customers who cancel in My Bookings get back what they paid
 * for the cancelled appointments when the site owner allows it (Settings, Payments).
 *
 * The order keeps its own amount paid (accurateorbitab_paid_amount) and payment status; every change
 * here moves them by the amount paid or refunded and goes through the order repository, so the
 * order status, appointment approvals and emails follow as for any other payment change.
 *
 * @package accurateorbitab
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Payment rows need fresh reads and writes of this plugin's own tables.
defined( 'ABSPATH' ) || exit;

/** Payment history, refunds and payment links of orders. */
final class accurateorbitab_Order_Payments {
	/** Hours one Stripe Checkout page stays open (Stripe allows at most 24). */
	const ACCURATEORBITAB_LINK_HOURS = 23;

	/** Days an emailed payment link keeps working. */
	const ACCURATEORBITAB_LINK_DAYS = 7;

	/**
	 * Register the return handler for customers coming back from Stripe Checkout.
	 *
	 * @return void
	 */
	public static function accurateorbitab_boot(): void {
		add_action( 'template_redirect', array( __CLASS__, 'accurateorbitab_open_link' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'accurateorbitab_return' ) );
		add_filter( 'the_content', array( __CLASS__, 'accurateorbitab_return_notice' ) );
	}

	/**
	 * Create or update the payments table.
	 *
	 * @return true|WP_Error
	 */
	public static function accurateorbitab_install() {
		global $wpdb;
		// dbDelta() lives in an admin file that is not loaded during activation or the upgrade check.
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$accurateorbitab_table   = accurateorbitab_Database::accurateorbitab_table( 'order_payments' );
		$accurateorbitab_charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $accurateorbitab_table (
 accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 accurateorbitab_order_id bigint(20) unsigned NOT NULL,
 accurateorbitab_parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
 accurateorbitab_type varchar(20) NOT NULL DEFAULT 'payment',
 accurateorbitab_method varchar(20) NOT NULL DEFAULT 'stripe',
 accurateorbitab_status varchar(20) NOT NULL DEFAULT 'succeeded',
 accurateorbitab_amount decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
 accurateorbitab_currency varchar(10) NOT NULL DEFAULT '',
 accurateorbitab_reference varchar(100) DEFAULT NULL,
 accurateorbitab_intent varchar(100) DEFAULT NULL,
 accurateorbitab_link_url text NOT NULL,
 accurateorbitab_expires_at datetime DEFAULT NULL,
 accurateorbitab_note varchar(255) NOT NULL DEFAULT '',
 accurateorbitab_live tinyint(1) NOT NULL DEFAULT 0,
 accurateorbitab_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
 accurateorbitab_created_at datetime NOT NULL,
 accurateorbitab_updated_at datetime NOT NULL,
 PRIMARY KEY  (accurateorbitab_id),
 UNIQUE KEY accurateorbitab_reference (accurateorbitab_reference),
 KEY accurateorbitab_order (accurateorbitab_order_id,accurateorbitab_id)
) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		if ( $wpdb->last_error ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return true;
	}

	/**
	 * Money as a string with two decimals, the way amounts are stored.
	 *
	 * @param float|string $accurateorbitab_value Amount.
	 * @return string
	 */
	private static function accurateorbitab_money( $accurateorbitab_value ): string {
		return number_format( round( (float) $accurateorbitab_value, 2 ), 2, '.', '' );
	}

	/**
	 * Read an amount typed by staff: a number above 0 with at most two decimals.
	 *
	 * @param mixed $accurateorbitab_value Submitted amount.
	 * @return float|null Amount, or null when it is not a valid amount.
	 */
	private static function accurateorbitab_amount( $accurateorbitab_value ): ?float {
		if ( ! is_scalar( $accurateorbitab_value ) ) {
			return null;
		}
		$accurateorbitab_text = trim( (string) $accurateorbitab_value );
		if ( 1 !== preg_match( '/^\d{1,10}(\.\d{1,2})?$/', $accurateorbitab_text ) ) {
			return null;
		}
		$accurateorbitab_amount = round( (float) $accurateorbitab_text, 2 );
		return $accurateorbitab_amount > 0 ? $accurateorbitab_amount : null;
	}

	/**
	 * One order row.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return array|null
	 */
	private static function accurateorbitab_order( int $accurateorbitab_order_id ): ?array {
		global $wpdb;
		$accurateorbitab_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_order_id ), ARRAY_A );
		return is_array( $accurateorbitab_row ) ? $accurateorbitab_row : null;
	}

	/**
	 * Amount the order has received so far, after refunds.
	 *
	 * @param array $accurateorbitab_order Order row.
	 * @return float
	 */
	private static function accurateorbitab_paid( array $accurateorbitab_order ): float {
		if ( null !== ( $accurateorbitab_order['accurateorbitab_paid_amount'] ?? null ) && '' !== (string) $accurateorbitab_order['accurateorbitab_paid_amount'] ) {
			return round( (float) $accurateorbitab_order['accurateorbitab_paid_amount'], 2 );
		}
		return 'paid' === ( $accurateorbitab_order['accurateorbitab_payment_status'] ?? '' ) ? round( (float) $accurateorbitab_order['accurateorbitab_total'], 2 ) : 0.0;
	}

	/**
	 * Each appointment's share of the order total, and whether it is cancelled.
	 *
	 * The order total includes discounts and taxes, so each appointment's share follows its line price.
	 *
	 * @param int   $accurateorbitab_order_id Order ID.
	 * @param float $accurateorbitab_total    Order total.
	 * @return array Appointment ID => array( share, cancelled ).
	 */
	private static function accurateorbitab_shares( int $accurateorbitab_order_id, float $accurateorbitab_total ): array {
		global $wpdb;
		$accurateorbitab_lines = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT i.accurateorbitab_appointment_id, i.accurateorbitab_price, a.accurateorbitab_status
				FROM %i i LEFT JOIN %i a ON a.accurateorbitab_id = i.accurateorbitab_appointment_id
				WHERE i.accurateorbitab_order_id = %d ORDER BY i.accurateorbitab_id LIMIT 100',
				accurateorbitab_Database::accurateorbitab_table( 'order_items' ),
				accurateorbitab_Database::accurateorbitab_table( 'appointments' ),
				$accurateorbitab_order_id
			),
			ARRAY_A
		);
		$accurateorbitab_lines = is_array( $accurateorbitab_lines ) ? $accurateorbitab_lines : array();
		$accurateorbitab_sum   = 0.0;
		foreach ( $accurateorbitab_lines as $accurateorbitab_line ) {
			$accurateorbitab_sum += max( 0.0, (float) $accurateorbitab_line['accurateorbitab_price'] );
		}
		$accurateorbitab_shares = array();
		$accurateorbitab_count  = count( $accurateorbitab_lines );
		foreach ( $accurateorbitab_lines as $accurateorbitab_line ) {
			$accurateorbitab_part = $accurateorbitab_sum > 0
				? max( 0.0, (float) $accurateorbitab_line['accurateorbitab_price'] ) / $accurateorbitab_sum
				: 1 / max( 1, $accurateorbitab_count );
			$accurateorbitab_shares[ (int) $accurateorbitab_line['accurateorbitab_appointment_id'] ] = array(
				'accurateorbitab_share'     => round( $accurateorbitab_total * $accurateorbitab_part, 2 ),
				'accurateorbitab_cancelled' => 'cancelled' === (string) $accurateorbitab_line['accurateorbitab_status'],
			);
		}
		return $accurateorbitab_shares;
	}

	/**
	 * Amount the order still asks for: its total less the share of its cancelled appointments.
	 *
	 * @param array $accurateorbitab_order Order row.
	 * @return float
	 */
	private static function accurateorbitab_owed( array $accurateorbitab_order ): float {
		$accurateorbitab_total = round( (float) $accurateorbitab_order['accurateorbitab_total'], 2 );
		$accurateorbitab_owed  = $accurateorbitab_total;
		foreach ( self::accurateorbitab_shares( (int) $accurateorbitab_order['accurateorbitab_id'], $accurateorbitab_total ) as $accurateorbitab_line ) {
			if ( $accurateorbitab_line['accurateorbitab_cancelled'] ) {
				$accurateorbitab_owed -= $accurateorbitab_line['accurateorbitab_share'];
			}
		}
		return max( 0.0, round( $accurateorbitab_owed, 2 ) );
	}

	/**
	 * Amount the order still asks for, for other screens (order details).
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return float|null Null when the order does not exist.
	 */
	public static function accurateorbitab_owed_for( int $accurateorbitab_order_id ): ?float {
		$accurateorbitab_order = self::accurateorbitab_order( $accurateorbitab_order_id );
		return $accurateorbitab_order ? self::accurateorbitab_owed( $accurateorbitab_order ) : null;
	}

	/**
	 * Payment rows of an order, oldest first.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return array
	 */
	private static function accurateorbitab_rows( int $accurateorbitab_order_id ): array {
		global $wpdb;
		$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_order_id = %d ORDER BY accurateorbitab_id ASC LIMIT 200', accurateorbitab_Database::accurateorbitab_table( 'order_payments' ), $accurateorbitab_order_id ), ARRAY_A );
		return is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array();
	}

	/**
	 * Amount still refundable for one payment row.
	 *
	 * @param array $accurateorbitab_payment Payment row.
	 * @param array $accurateorbitab_rows    All rows of the order.
	 * @return float
	 */
	private static function accurateorbitab_refundable( array $accurateorbitab_payment, array $accurateorbitab_rows ): float {
		if ( 'payment' !== $accurateorbitab_payment['accurateorbitab_type'] || 'succeeded' !== $accurateorbitab_payment['accurateorbitab_status'] ) {
			return 0.0;
		}
		$accurateorbitab_refunded = 0.0;
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			// A refund Stripe is still processing counts as refunded: it cannot be sent twice.
			if ( 'refund' === $accurateorbitab_row['accurateorbitab_type'] && (int) $accurateorbitab_row['accurateorbitab_parent_id'] === (int) $accurateorbitab_payment['accurateorbitab_id'] && in_array( $accurateorbitab_row['accurateorbitab_status'], array( 'succeeded', 'pending' ), true ) ) {
				$accurateorbitab_refunded += (float) $accurateorbitab_row['accurateorbitab_amount'];
			}
		}
		return max( 0.0, round( (float) $accurateorbitab_payment['accurateorbitab_amount'] - $accurateorbitab_refunded, 2 ) );
	}

	/**
	 * Orders paid by card before payment rows existed get one payment row from the order itself.
	 *
	 * @param array $accurateorbitab_order Order row.
	 * @return void
	 */
	private static function accurateorbitab_backfill( array $accurateorbitab_order ): void {
		global $wpdb;
		$accurateorbitab_intent = (string) ( $accurateorbitab_order['accurateorbitab_transaction_id'] ?? '' );
		$accurateorbitab_paid   = self::accurateorbitab_paid( $accurateorbitab_order );
		if ( 'stripe' !== $accurateorbitab_order['accurateorbitab_payment_gateway'] || 1 !== preg_match( '/^pi_[A-Za-z0-9]+$/', $accurateorbitab_intent ) || $accurateorbitab_paid <= 0 ) {
			return;
		}
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'order_payments' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_intent = %s LIMIT 1', $accurateorbitab_table, $accurateorbitab_intent ) ) ) {
			return;
		}
		$accurateorbitab_when = ! empty( $accurateorbitab_order['accurateorbitab_payment_date'] ) ? (string) $accurateorbitab_order['accurateorbitab_payment_date'] : (string) $accurateorbitab_order['accurateorbitab_created_at'];
		// The unique reference stops a second copy when two screens open the order at once.
		$wpdb->insert(
			$accurateorbitab_table,
			array(
				'accurateorbitab_order_id'   => (int) $accurateorbitab_order['accurateorbitab_id'],
				'accurateorbitab_type'       => 'payment',
				'accurateorbitab_method'     => 'stripe',
				'accurateorbitab_status'     => 'succeeded',
				// A refunded order was paid in full before; otherwise the payment is what the order received.
				'accurateorbitab_amount'     => self::accurateorbitab_money( 'refunded' === $accurateorbitab_order['accurateorbitab_payment_status'] ? $accurateorbitab_order['accurateorbitab_total'] : $accurateorbitab_paid ),
				'accurateorbitab_currency'   => (string) $accurateorbitab_order['accurateorbitab_currency'],
				'accurateorbitab_reference'  => $accurateorbitab_intent,
				'accurateorbitab_intent'     => $accurateorbitab_intent,
				'accurateorbitab_link_url'   => '',
				'accurateorbitab_note'       => __( 'Paid by card while booking', 'accurateorbit-appointment-booking' ),
				'accurateorbitab_live'       => empty( $accurateorbitab_order['accurateorbitab_payment_live'] ) ? 0 : 1,
				'accurateorbitab_created_at' => $accurateorbitab_when,
				'accurateorbitab_updated_at' => $accurateorbitab_when,
			)
		);
	}

	/**
	 * The order's money and payment history, as the admin Payment box shows them.
	 *
	 * Pending payment links are checked with Stripe first, so a link the customer paid shows as paid.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return array|WP_Error
	 */
	public static function accurateorbitab_view( int $accurateorbitab_order_id ) {
		$accurateorbitab_order = self::accurateorbitab_order( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_order ) {
			return new WP_Error( 'accurateorbitab_not_found', __( 'Order not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		self::accurateorbitab_backfill( $accurateorbitab_order );
		if ( self::accurateorbitab_sync_links( $accurateorbitab_order_id ) ) {
			$accurateorbitab_order = self::accurateorbitab_order( $accurateorbitab_order_id );
		}
		$accurateorbitab_rows    = self::accurateorbitab_rows( $accurateorbitab_order_id );
		$accurateorbitab_total   = round( (float) $accurateorbitab_order['accurateorbitab_total'], 2 );
		$accurateorbitab_owed    = self::accurateorbitab_owed( $accurateorbitab_order );
		$accurateorbitab_paid    = self::accurateorbitab_paid( $accurateorbitab_order );
		$accurateorbitab_balance = max( 0.0, round( $accurateorbitab_owed - $accurateorbitab_paid, 2 ) );
		$accurateorbitab_history = array();
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			$accurateorbitab_history[] = array(
				'accurateorbitab_id'         => (int) $accurateorbitab_row['accurateorbitab_id'],
				'accurateorbitab_parent_id'  => (int) $accurateorbitab_row['accurateorbitab_parent_id'],
				'accurateorbitab_type'       => (string) $accurateorbitab_row['accurateorbitab_type'],
				'accurateorbitab_method'     => (string) $accurateorbitab_row['accurateorbitab_method'],
				'accurateorbitab_status'     => (string) $accurateorbitab_row['accurateorbitab_status'],
				'accurateorbitab_amount'     => self::accurateorbitab_money( $accurateorbitab_row['accurateorbitab_amount'] ),
				'accurateorbitab_refundable' => self::accurateorbitab_money( self::accurateorbitab_refundable( $accurateorbitab_row, $accurateorbitab_rows ) ),
				'accurateorbitab_reference'  => (string) $accurateorbitab_row['accurateorbitab_reference'],
				'accurateorbitab_link_url'   => 'link' === $accurateorbitab_row['accurateorbitab_type'] && 'pending' === $accurateorbitab_row['accurateorbitab_status'] ? self::accurateorbitab_link_url( (int) $accurateorbitab_row['accurateorbitab_id'], $accurateorbitab_order_id ) : '',
				'accurateorbitab_expires_at' => (string) $accurateorbitab_row['accurateorbitab_expires_at'],
				'accurateorbitab_note'       => (string) $accurateorbitab_row['accurateorbitab_note'],
				'accurateorbitab_live'       => (int) $accurateorbitab_row['accurateorbitab_live'],
				'accurateorbitab_created_at' => (string) $accurateorbitab_row['accurateorbitab_created_at'],
			);
		}
		$accurateorbitab_full         = accurateorbitab_Order_Repository::accurateorbitab_get( $accurateorbitab_order_id );
		$accurateorbitab_appointments = array();
		foreach ( is_array( $accurateorbitab_full ) ? (array) ( $accurateorbitab_full['accurateorbitab_items'] ?? array() ) : array() as $accurateorbitab_item ) {
			$accurateorbitab_appointments[] = array(
				'accurateorbitab_id'           => (int) $accurateorbitab_item['accurateorbitab_appointment_id'],
				'accurateorbitab_service_name' => (string) $accurateorbitab_item['accurateorbitab_service_name'],
				'accurateorbitab_start_utc'    => (string) ( $accurateorbitab_item['accurateorbitab_start_utc'] ?? '' ),
				'accurateorbitab_status'       => (string) ( $accurateorbitab_item['accurateorbitab_appointment_status'] ?? '' ),
				'accurateorbitab_price'        => self::accurateorbitab_money( $accurateorbitab_item['accurateorbitab_price'] ?? 0 ),
			);
		}
		return array(
			'accurateorbitab_order_id'       => $accurateorbitab_order_id,
			'accurateorbitab_currency'       => (string) $accurateorbitab_order['accurateorbitab_currency'],
			'accurateorbitab_total'          => self::accurateorbitab_money( $accurateorbitab_total ),
			// Share of the cancelled appointments: no longer owed.
			'accurateorbitab_cancelled'      => self::accurateorbitab_money( max( 0.0, $accurateorbitab_total - $accurateorbitab_owed ) ),
			'accurateorbitab_paid'           => self::accurateorbitab_money( $accurateorbitab_paid ),
			'accurateorbitab_balance'        => self::accurateorbitab_money( $accurateorbitab_balance ),
			'accurateorbitab_payment_status' => (string) $accurateorbitab_order['accurateorbitab_payment_status'],
			'accurateorbitab_gateway'        => (string) $accurateorbitab_order['accurateorbitab_payment_gateway'],
			'accurateorbitab_stripe_ready'   => accurateorbitab_Stripe::accurateorbitab_ready(),
			'accurateorbitab_can_link'       => accurateorbitab_Stripe::accurateorbitab_ready() && $accurateorbitab_balance > 0 && '' !== (string) $accurateorbitab_order['accurateorbitab_email'],
			'accurateorbitab_history'        => $accurateorbitab_history,
			'accurateorbitab_appointments'   => $accurateorbitab_appointments,
		);
	}

	/**
	 * Move the order's amount paid by a payment (+) or a refund (-) and set the payment status that
	 * follows. A status change goes through the order repository, so the order status, appointment
	 * approvals and the payment emails follow as for any other payment change.
	 *
	 * @param int    $accurateorbitab_order_id Order ID.
	 * @param float  $accurateorbitab_delta    Amount received (positive) or refunded (negative).
	 * @param string $accurateorbitab_intent   PaymentIntent of a payment, empty for a refund.
	 * @param bool   $accurateorbitab_live     Whether the payment was made in live mode.
	 * @return true|WP_Error
	 */
	private static function accurateorbitab_apply( int $accurateorbitab_order_id, float $accurateorbitab_delta, string $accurateorbitab_intent = '', bool $accurateorbitab_live = false ) {
		global $wpdb;
		$accurateorbitab_order = self::accurateorbitab_order( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_order ) {
			return new WP_Error( 'accurateorbitab_not_found', __( 'Order not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		// Cancelled appointments are not owed, so their share does not keep the order part-paid.
		$accurateorbitab_total  = self::accurateorbitab_owed( $accurateorbitab_order );
		$accurateorbitab_before = self::accurateorbitab_paid( $accurateorbitab_order );
		$accurateorbitab_paid   = max( 0.0, round( $accurateorbitab_before + $accurateorbitab_delta, 2 ) );
		if ( $accurateorbitab_paid <= 0 ) {
			$accurateorbitab_status = $accurateorbitab_delta < 0 ? 'refunded' : 'pending';
		} elseif ( $accurateorbitab_paid + 0.004 >= $accurateorbitab_total ) {
			$accurateorbitab_status = 'paid';
		} else {
			$accurateorbitab_status = 'partial';
		}
		$accurateorbitab_orders = accurateorbitab_Database::accurateorbitab_table( 'orders' );
		// A link paid by card makes Stripe the order's payment method; the first card payment is its payment ID.
		if ( '' !== $accurateorbitab_intent ) {
			$accurateorbitab_card = array( 'accurateorbitab_payment_gateway' => 'stripe' );
			if ( empty( $accurateorbitab_order['accurateorbitab_transaction_id'] ) ) {
				$accurateorbitab_card['accurateorbitab_transaction_id'] = $accurateorbitab_intent;
				$accurateorbitab_card['accurateorbitab_payment_live']   = $accurateorbitab_live ? 1 : 0;
			}
			if ( false === $wpdb->update( $accurateorbitab_orders, $accurateorbitab_card, array( 'accurateorbitab_id' => $accurateorbitab_order_id ) ) ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		if ( $accurateorbitab_status !== (string) $accurateorbitab_order['accurateorbitab_payment_status'] ) {
			$accurateorbitab_result = accurateorbitab_Order_Repository::accurateorbitab_update( $accurateorbitab_order_id, array( 'accurateorbitab_payment_status' => $accurateorbitab_status ) );
			if ( is_wp_error( $accurateorbitab_result ) ) {
				return $accurateorbitab_result;
			}
		} elseif ( $accurateorbitab_delta > 0 ) {
			// Still part-paid: the status does not change, so the Payment Received email is sent here.
			accurateorbitab_Notification_Repository::accurateorbitab_order_event( $accurateorbitab_order_id, 'payment_received' );
		} elseif ( $accurateorbitab_delta < 0 ) {
			accurateorbitab_Notification_Repository::accurateorbitab_order_event( $accurateorbitab_order_id, 'payment_refunded' );
		}
		// The repository sets Paid to the full total; keep the exact amount received after refunds.
		if ( false === $wpdb->update(
			$accurateorbitab_orders,
			array(
				'accurateorbitab_paid_amount' => self::accurateorbitab_money( $accurateorbitab_paid ),
				'accurateorbitab_updated_at'  => current_time( 'mysql', true ),
			),
			array( 'accurateorbitab_id' => $accurateorbitab_order_id )
		) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return true;
	}

	/**
	 * Refund part or all of one card payment, and cancel the chosen appointments of the order.
	 *
	 * @param int    $accurateorbitab_order_id   Order ID.
	 * @param int    $accurateorbitab_payment_id Payment row ID.
	 * @param mixed  $accurateorbitab_amount     Amount to refund.
	 * @param string $accurateorbitab_note       Reason, shown in the history.
	 * @param int[]  $accurateorbitab_cancel     Appointments of the order to cancel.
	 * @return array|WP_Error The order's payments, and any appointment that could not be cancelled.
	 */
	public static function accurateorbitab_refund( int $accurateorbitab_order_id, int $accurateorbitab_payment_id, $accurateorbitab_amount, string $accurateorbitab_note, array $accurateorbitab_cancel ) {
		global $wpdb;
		$accurateorbitab_value = self::accurateorbitab_amount( $accurateorbitab_amount );
		if ( null === $accurateorbitab_value ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter an amount greater than 0, with up to two decimals.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_order = self::accurateorbitab_order( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_order ) {
			return new WP_Error( 'accurateorbitab_not_found', __( 'Order not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		self::accurateorbitab_backfill( $accurateorbitab_order );
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'order_payments' );
		// One refund at a time per order: the order row stays locked until the refund is recorded.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_order_id ) );
		$accurateorbitab_rows    = self::accurateorbitab_rows( $accurateorbitab_order_id );
		$accurateorbitab_payment = null;
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			if ( (int) $accurateorbitab_row['accurateorbitab_id'] === $accurateorbitab_payment_id && 'payment' === $accurateorbitab_row['accurateorbitab_type'] && 'succeeded' === $accurateorbitab_row['accurateorbitab_status'] ) {
				$accurateorbitab_payment = $accurateorbitab_row;
			}
		}
		if ( ! $accurateorbitab_payment || 'stripe' !== $accurateorbitab_payment['accurateorbitab_method'] || 1 !== preg_match( '/^pi_[A-Za-z0-9]+$/', (string) $accurateorbitab_payment['accurateorbitab_intent'] ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Validation::accurateorbitab_error( __( 'This payment cannot be refunded here. Refund it in your Stripe Dashboard.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_max = self::accurateorbitab_refundable( $accurateorbitab_payment, $accurateorbitab_rows );
		if ( $accurateorbitab_value > $accurateorbitab_max + 0.004 ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Validation::accurateorbitab_error(
				sprintf(
					/* translators: %s: amount that can still be refunded, for example "$25.00". */
					__( 'You can refund at most %s for this payment.', 'accurateorbit-appointment-booking' ),
					accurateorbitab_Validation::accurateorbitab_format_money( $accurateorbitab_max, (string) $accurateorbitab_payment['accurateorbitab_currency'] )
				)
			);
		}
		$accurateorbitab_currency = '' !== (string) $accurateorbitab_payment['accurateorbitab_currency'] ? (string) $accurateorbitab_payment['accurateorbitab_currency'] : (string) $accurateorbitab_order['accurateorbitab_currency'];
		$accurateorbitab_minor    = accurateorbitab_Stripe::accurateorbitab_minor( $accurateorbitab_value, $accurateorbitab_currency );
		$accurateorbitab_count    = 0;
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			if ( 'refund' === $accurateorbitab_row['accurateorbitab_type'] && (int) $accurateorbitab_row['accurateorbitab_parent_id'] === $accurateorbitab_payment_id ) {
				++$accurateorbitab_count;
			}
		}
		$accurateorbitab_note = substr( sanitize_text_field( $accurateorbitab_note ), 0, 200 );
		// The same refund (payment, number and amount) always uses the same key: Stripe never refunds it twice.
		$accurateorbitab_refund = accurateorbitab_Stripe::accurateorbitab_request(
			'POST',
			'refunds',
			array(
				'payment_intent'                   => (string) $accurateorbitab_payment['accurateorbitab_intent'],
				'amount'                           => $accurateorbitab_minor,
				'reason'                           => 'requested_by_customer',
				'metadata[accurateorbitab_site]'   => accurateorbitab_Stripe::accurateorbitab_site(),
				'metadata[accurateorbitab_order]'  => (string) $accurateorbitab_order_id,
				'metadata[accurateorbitab_reason]' => '' !== $accurateorbitab_note ? $accurateorbitab_note : 'admin_refund',
			),
			'accurateorbitab_refund_' . accurateorbitab_Stripe::accurateorbitab_site() . '_' . $accurateorbitab_payment_id . '_' . ( $accurateorbitab_count + 1 ) . '_' . $accurateorbitab_minor
		);
		if ( is_wp_error( $accurateorbitab_refund ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $accurateorbitab_refund;
		}
		$accurateorbitab_state = (string) ( $accurateorbitab_refund['status'] ?? '' );
		if ( in_array( $accurateorbitab_state, array( 'failed', 'canceled' ), true ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'accurateorbitab_refund_failed', __( 'Stripe could not refund this payment. Check the payment in your Stripe Dashboard.', 'accurateorbit-appointment-booking' ), array( 'status' => 402 ) );
		}
		$accurateorbitab_now       = current_time( 'mysql', true );
		$accurateorbitab_reference = sanitize_text_field( (string) ( $accurateorbitab_refund['id'] ?? '' ) );
		$accurateorbitab_inserted  = $wpdb->insert(
			$accurateorbitab_table,
			array(
				'accurateorbitab_order_id'   => $accurateorbitab_order_id,
				'accurateorbitab_parent_id'  => $accurateorbitab_payment_id,
				'accurateorbitab_type'       => 'refund',
				'accurateorbitab_method'     => 'stripe',
				'accurateorbitab_status'     => 'succeeded' === $accurateorbitab_state ? 'succeeded' : 'pending',
				'accurateorbitab_amount'     => self::accurateorbitab_money( $accurateorbitab_value ),
				'accurateorbitab_currency'   => $accurateorbitab_currency,
				'accurateorbitab_reference'  => '' !== $accurateorbitab_reference ? $accurateorbitab_reference : null,
				'accurateorbitab_intent'     => (string) $accurateorbitab_payment['accurateorbitab_intent'],
				'accurateorbitab_link_url'   => '',
				'accurateorbitab_note'       => $accurateorbitab_note,
				'accurateorbitab_live'       => ! empty( $accurateorbitab_refund['livemode'] ) ? 1 : 0,
				'accurateorbitab_user_id'    => get_current_user_id(),
				'accurateorbitab_created_at' => $accurateorbitab_now,
				'accurateorbitab_updated_at' => $accurateorbitab_now,
			)
		);
		// A second request for the same refund gets Stripe's first answer back: it is already recorded.
		$accurateorbitab_duplicate = false === $accurateorbitab_inserted && '' !== $accurateorbitab_reference && $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_reference = %s', $accurateorbitab_table, $accurateorbitab_reference ) );
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		if ( false === $accurateorbitab_inserted && ! $accurateorbitab_duplicate ) {
			return new WP_Error( 'accurateorbitab_refund_record', __( 'Stripe refunded the payment, but it could not be recorded here. Reload the order before trying again.', 'accurateorbit-appointment-booking' ), array( 'status' => 500 ) );
		}
		// Cancel first, so the payment status after the refund already leaves out the cancelled appointments.
		$accurateorbitab_not_cancelled = self::accurateorbitab_cancel( $accurateorbitab_order_id, $accurateorbitab_cancel );
		if ( ! $accurateorbitab_duplicate ) {
			$accurateorbitab_applied = self::accurateorbitab_apply( $accurateorbitab_order_id, -1 * $accurateorbitab_value );
			if ( is_wp_error( $accurateorbitab_applied ) ) {
				return $accurateorbitab_applied;
			}
		}
		$accurateorbitab_view = self::accurateorbitab_view( $accurateorbitab_order_id );
		if ( is_wp_error( $accurateorbitab_view ) ) {
			return $accurateorbitab_view;
		}
		$accurateorbitab_view['accurateorbitab_refund_pending'] = 'succeeded' !== $accurateorbitab_state;
		$accurateorbitab_view['accurateorbitab_not_cancelled']  = $accurateorbitab_not_cancelled;
		return $accurateorbitab_view;
	}

	/**
	 * Cancel appointments of an order (only those that belong to it), each with its own emails.
	 *
	 * @param int   $accurateorbitab_order_id Order ID.
	 * @param int[] $accurateorbitab_ids      Appointment IDs.
	 * @return array Appointments that could not be cancelled, with the reason.
	 */
	private static function accurateorbitab_cancel( int $accurateorbitab_order_id, array $accurateorbitab_ids ): array {
		global $wpdb;
		$accurateorbitab_ids = array_values( array_unique( array_filter( array_map( 'absint', $accurateorbitab_ids ) ) ) );
		if ( ! $accurateorbitab_ids ) {
			return array();
		}
		$accurateorbitab_own    = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT accurateorbitab_appointment_id FROM %i WHERE accurateorbitab_order_id = %d', accurateorbitab_Database::accurateorbitab_table( 'order_items' ), $accurateorbitab_order_id ) ) );
		$accurateorbitab_failed = array();
		foreach ( array_intersect( $accurateorbitab_ids, $accurateorbitab_own ) as $accurateorbitab_id ) {
			$accurateorbitab_row = accurateorbitab_Appointment_Repository::accurateorbitab_get( (int) $accurateorbitab_id );
			if ( ! is_array( $accurateorbitab_row ) || 'cancelled' === (string) $accurateorbitab_row['accurateorbitab_status'] ) {
				continue;
			}
			// Saved as a status change from the admin, so the Booking Cancelled email goes out as usual.
			$accurateorbitab_result = accurateorbitab_Appointment_Repository::accurateorbitab_save(
				array(
					'accurateorbitab_service_id'      => (int) $accurateorbitab_row['accurateorbitab_service_id'],
					'accurateorbitab_start'           => (string) $accurateorbitab_row['accurateorbitab_start_local'],
					'accurateorbitab_customer_name'   => (string) $accurateorbitab_row['accurateorbitab_customer_name'],
					'accurateorbitab_customer_email'  => (string) $accurateorbitab_row['accurateorbitab_email'],
					'accurateorbitab_customer_phone'  => (string) ( $accurateorbitab_row['accurateorbitab_phone'] ?? '' ),
					'accurateorbitab_status'          => 'cancelled',
					'accurateorbitab_payment_gateway' => (string) $accurateorbitab_row['accurateorbitab_payment_gateway'],
					'accurateorbitab_payment_status'  => (string) $accurateorbitab_row['accurateorbitab_payment_status'],
					'accurateorbitab_note'            => (string) ( $accurateorbitab_row['accurateorbitab_note'] ?? '' ),
					'accurateorbitab_fields'          => array_map(
						static function ( $accurateorbitab_answer ) {
							return array(
								'accurateorbitab_field_id' => (int) $accurateorbitab_answer['accurateorbitab_field_id'],
								'accurateorbitab_value'    => (string) $accurateorbitab_answer['accurateorbitab_value'],
							);
						},
						(array) ( $accurateorbitab_row['accurateorbitab_fields'] ?? array() )
					),
				),
				(int) $accurateorbitab_id
			);
			if ( is_wp_error( $accurateorbitab_result ) ) {
				$accurateorbitab_failed[] = array(
					'accurateorbitab_id'      => (int) $accurateorbitab_id,
					'accurateorbitab_message' => $accurateorbitab_result->get_error_message(),
				);
			}
		}
		return $accurateorbitab_failed;
	}

	/**
	 * Page the customer returns to from Stripe Checkout: My Bookings when it is set up, else the home page.
	 *
	 * @return string
	 */
	private static function accurateorbitab_return_page(): string {
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		$accurateorbitab_page     = (int) ( is_array( $accurateorbitab_settings ) ? ( $accurateorbitab_settings['accurateorbitab_account_page_id'] ?? 0 ) : 0 );
		if ( $accurateorbitab_page && 'publish' === get_post_status( $accurateorbitab_page ) ) {
			return (string) get_permalink( $accurateorbitab_page );
		}
		return home_url( '/' );
	}

	/**
	 * Create a payment link for part or all of the order's balance; optionally email it.
	 *
	 * @param int   $accurateorbitab_order_id Order ID.
	 * @param mixed $accurateorbitab_amount   Amount to collect.
	 * @param bool  $accurateorbitab_send     Email the link to the customer.
	 * @return array|WP_Error The order's payments, the new link and whether the email was sent.
	 */
	public static function accurateorbitab_create_link( int $accurateorbitab_order_id, $accurateorbitab_amount, bool $accurateorbitab_send ) {
		$accurateorbitab_row = self::accurateorbitab_new_link( $accurateorbitab_order_id, $accurateorbitab_amount );
		if ( is_wp_error( $accurateorbitab_row ) ) {
			return $accurateorbitab_row;
		}
		$accurateorbitab_url  = self::accurateorbitab_link_url( (int) $accurateorbitab_row['accurateorbitab_id'], $accurateorbitab_order_id );
		$accurateorbitab_sent = $accurateorbitab_send && accurateorbitab_Notification_Repository::accurateorbitab_send_payment_link( $accurateorbitab_order_id, $accurateorbitab_url, (string) $accurateorbitab_row['accurateorbitab_amount'] );
		$accurateorbitab_view = self::accurateorbitab_view( $accurateorbitab_order_id );
		if ( is_wp_error( $accurateorbitab_view ) ) {
			return $accurateorbitab_view;
		}
		$accurateorbitab_view['accurateorbitab_link'] = $accurateorbitab_url;
		$accurateorbitab_view['accurateorbitab_sent'] = $accurateorbitab_sent;
		return $accurateorbitab_view;
	}

	/**
	 * Record a new payment link of an order and open its first Stripe Checkout page.
	 *
	 * @param int   $accurateorbitab_order_id Order ID.
	 * @param mixed $accurateorbitab_amount   Amount to collect.
	 * @return array|WP_Error The link row.
	 */
	private static function accurateorbitab_new_link( int $accurateorbitab_order_id, $accurateorbitab_amount ) {
		global $wpdb;
		if ( ! accurateorbitab_Stripe::accurateorbitab_ready() ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Turn on Stripe and add its keys in Settings, Payments to send payment links.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_value = self::accurateorbitab_amount( $accurateorbitab_amount );
		if ( null === $accurateorbitab_value ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter an amount greater than 0, with up to two decimals.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_order = self::accurateorbitab_order( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_order ) {
			return new WP_Error( 'accurateorbitab_not_found', __( 'Order not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		if ( ! is_email( (string) $accurateorbitab_order['accurateorbitab_email'] ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'This order has no customer email address.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_balance = max( 0.0, round( self::accurateorbitab_owed( $accurateorbitab_order ) - self::accurateorbitab_paid( $accurateorbitab_order ), 2 ) );
		if ( $accurateorbitab_value > $accurateorbitab_balance + 0.004 ) {
			return accurateorbitab_Validation::accurateorbitab_error(
				sprintf(
					/* translators: %s: balance due, for example "$25.00". */
					__( 'The amount cannot be more than the balance due (%s).', 'accurateorbit-appointment-booking' ),
					accurateorbitab_Validation::accurateorbitab_format_money( $accurateorbitab_balance, (string) $accurateorbitab_order['accurateorbitab_currency'] )
				)
			);
		}
		$accurateorbitab_currency = accurateorbitab_Stripe::accurateorbitab_currency();
		$accurateorbitab_minor    = accurateorbitab_Stripe::accurateorbitab_minor( $accurateorbitab_value, $accurateorbitab_currency );
		$accurateorbitab_minimum  = accurateorbitab_Stripe::accurateorbitab_minimum( $accurateorbitab_currency );
		if ( $accurateorbitab_minimum && $accurateorbitab_minor < $accurateorbitab_minimum ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'This amount is too small to pay by card.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'order_payments' );
		$accurateorbitab_now   = current_time( 'mysql', true );
		if ( false === $wpdb->insert(
			$accurateorbitab_table,
			array(
				'accurateorbitab_order_id'   => $accurateorbitab_order_id,
				'accurateorbitab_type'       => 'link',
				'accurateorbitab_method'     => 'stripe',
				'accurateorbitab_status'     => 'pending',
				'accurateorbitab_amount'     => self::accurateorbitab_money( $accurateorbitab_value ),
				'accurateorbitab_currency'   => $accurateorbitab_currency,
				'accurateorbitab_link_url'   => '',
				'accurateorbitab_expires_at' => gmdate( 'Y-m-d H:i:s', time() + self::ACCURATEORBITAB_LINK_DAYS * DAY_IN_SECONDS ),
				'accurateorbitab_note'       => __( 'Payment link', 'accurateorbit-appointment-booking' ),
				'accurateorbitab_user_id'    => get_current_user_id(),
				'accurateorbitab_created_at' => $accurateorbitab_now,
				'accurateorbitab_updated_at' => $accurateorbitab_now,
			)
		) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$accurateorbitab_row_id = (int) $wpdb->insert_id;
		$accurateorbitab_row    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_table, $accurateorbitab_row_id ), ARRAY_A );
		$accurateorbitab_url    = is_array( $accurateorbitab_row ) ? self::accurateorbitab_checkout( $accurateorbitab_order, $accurateorbitab_row ) : accurateorbitab_Service_Repository::accurateorbitab_db_error();
		if ( is_wp_error( $accurateorbitab_url ) ) {
			// A link without a Checkout page could never be paid: remove it.
			$wpdb->delete( $accurateorbitab_table, array( 'accurateorbitab_id' => $accurateorbitab_row_id ), array( '%d' ) );
			return $accurateorbitab_url;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_table, $accurateorbitab_row_id ), ARRAY_A );
	}

	/**
	 * Open a Stripe Checkout page for a payment link and save it on the link row.
	 *
	 * @param array $accurateorbitab_order Order row.
	 * @param array $accurateorbitab_link  Link row.
	 * @return string|WP_Error The Checkout page URL.
	 */
	private static function accurateorbitab_checkout( array $accurateorbitab_order, array $accurateorbitab_link ) {
		global $wpdb;
		$accurateorbitab_order_id = (int) $accurateorbitab_order['accurateorbitab_id'];
		$accurateorbitab_row_id   = (int) $accurateorbitab_link['accurateorbitab_id'];
		$accurateorbitab_currency = (string) $accurateorbitab_link['accurateorbitab_currency'];
		$accurateorbitab_number   = '#ORD-' . str_pad( (string) $accurateorbitab_order_id, 6, '0', STR_PAD_LEFT );
		$accurateorbitab_back     = add_query_arg( array( 'accurateorbitab_payment_return' => $accurateorbitab_row_id ), self::accurateorbitab_return_page() );
		// Each new Checkout page of the same link gets its own key: the first one is keyed by the link alone.
		$accurateorbitab_key = 'accurateorbitab_link_' . accurateorbitab_Stripe::accurateorbitab_site() . '_' . $accurateorbitab_row_id;
		if ( ! empty( $accurateorbitab_link['accurateorbitab_reference'] ) ) {
			$accurateorbitab_key .= '_' . substr( md5( (string) $accurateorbitab_link['accurateorbitab_reference'] ), 0, 12 );
		}
		$accurateorbitab_session = accurateorbitab_Stripe::accurateorbitab_request(
			'POST',
			'checkout/sessions',
			array(
				'mode'                                   => 'payment',
				'success_url'                            => $accurateorbitab_back . '&accurateorbitab_session={CHECKOUT_SESSION_ID}',
				'cancel_url'                             => add_query_arg( 'accurateorbitab_payment_cancelled', '1', self::accurateorbitab_return_page() ),
				'customer_email'                         => (string) $accurateorbitab_order['accurateorbitab_email'],
				'client_reference_id'                    => (string) $accurateorbitab_order_id,
				'expires_at'                             => time() + self::ACCURATEORBITAB_LINK_HOURS * HOUR_IN_SECONDS,
				'line_items[0][quantity]'                => 1,
				'line_items[0][price_data][currency]'    => strtolower( $accurateorbitab_currency ),
				'line_items[0][price_data][unit_amount]' => accurateorbitab_Stripe::accurateorbitab_minor( $accurateorbitab_link['accurateorbitab_amount'], $accurateorbitab_currency ),
				/* translators: %s: order number, for example "#ORD-000123". */
				'line_items[0][price_data][product_data][name]' => sprintf( __( 'Order %s', 'accurateorbit-appointment-booking' ), $accurateorbitab_number ),
				'metadata[accurateorbitab_site]'         => accurateorbitab_Stripe::accurateorbitab_site(),
				'metadata[accurateorbitab_order]'        => (string) $accurateorbitab_order_id,
				'metadata[accurateorbitab_payment]'      => (string) $accurateorbitab_row_id,
				'payment_intent_data[description]'       => substr( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) . ' ' . $accurateorbitab_number, 0, 200 ),
				'payment_intent_data[metadata][accurateorbitab_site]' => accurateorbitab_Stripe::accurateorbitab_site(),
				'payment_intent_data[metadata][accurateorbitab_order]' => (string) $accurateorbitab_order_id,
			),
			$accurateorbitab_key
		);
		if ( is_wp_error( $accurateorbitab_session ) ) {
			return $accurateorbitab_session;
		}
		if ( empty( $accurateorbitab_session['id'] ) || empty( $accurateorbitab_session['url'] ) ) {
			return new WP_Error( 'accurateorbitab_stripe_response', __( 'Stripe sent an unexpected answer. Please try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 502 ) );
		}
		$accurateorbitab_url = esc_url_raw( (string) $accurateorbitab_session['url'] );
		$wpdb->update(
			accurateorbitab_Database::accurateorbitab_table( 'order_payments' ),
			array(
				'accurateorbitab_reference'  => sanitize_text_field( (string) $accurateorbitab_session['id'] ),
				'accurateorbitab_link_url'   => $accurateorbitab_url,
				'accurateorbitab_live'       => ! empty( $accurateorbitab_session['livemode'] ) ? 1 : 0,
				'accurateorbitab_updated_at' => current_time( 'mysql', true ),
			),
			array( 'accurateorbitab_id' => $accurateorbitab_row_id )
		);
		return $accurateorbitab_url;
	}

	/**
	 * Secret part of a payment link, so nobody can guess another order's link.
	 *
	 * @param int $accurateorbitab_row_id   Link row ID.
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return string
	 */
	private static function accurateorbitab_link_key( int $accurateorbitab_row_id, int $accurateorbitab_order_id ): string {
		return substr( hash_hmac( 'sha256', 'accurateorbitab_pay|' . $accurateorbitab_row_id . '|' . $accurateorbitab_order_id, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * The payment link the customer gets: a page of this site that opens Stripe Checkout.
	 *
	 * @param int $accurateorbitab_row_id   Link row ID.
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return string
	 */
	public static function accurateorbitab_link_url( int $accurateorbitab_row_id, int $accurateorbitab_order_id ): string {
		return add_query_arg(
			array(
				'accurateorbitab_pay' => $accurateorbitab_row_id,
				'accurateorbitab_key' => self::accurateorbitab_link_key( $accurateorbitab_row_id, $accurateorbitab_order_id ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Customer opens a payment link: send them to Stripe Checkout, opening a new Checkout page when
	 * Stripe closed the last one, or show why there is nothing to pay.
	 *
	 * @return void
	 */
	public static function accurateorbitab_open_link(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The signed key in the link authorizes it; nothing is paid on this request.
		if ( ! isset( $_GET['accurateorbitab_pay'], $_GET['accurateorbitab_key'] ) ) {
			return;
		}
		$accurateorbitab_row_id = absint( wp_unslash( $_GET['accurateorbitab_pay'] ) );
		$accurateorbitab_key    = sanitize_key( wp_unslash( $_GET['accurateorbitab_key'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		global $wpdb;
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'order_payments' );
		$accurateorbitab_link  = $accurateorbitab_row_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_table, $accurateorbitab_row_id ), ARRAY_A ) : null;
		$accurateorbitab_state = 'invalid';
		if ( is_array( $accurateorbitab_link ) && hash_equals( self::accurateorbitab_link_key( $accurateorbitab_row_id, (int) $accurateorbitab_link['accurateorbitab_order_id'] ), $accurateorbitab_key ) ) {
			$accurateorbitab_order_id = (int) $accurateorbitab_link['accurateorbitab_order_id'];
			self::accurateorbitab_sync_links( $accurateorbitab_order_id );
			$accurateorbitab_link  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_table, $accurateorbitab_row_id ), ARRAY_A );
			$accurateorbitab_state = self::accurateorbitab_link_state( is_array( $accurateorbitab_link ) ? $accurateorbitab_link : array() );
			if ( 'open' === $accurateorbitab_state ) {
				$accurateorbitab_url = self::accurateorbitab_checkout_url( $accurateorbitab_link );
				if ( is_string( $accurateorbitab_url ) ) {
					add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'accurateorbitab_stripe_host' ) );
					wp_safe_redirect( $accurateorbitab_url, 303 );
					exit;
				}
				$accurateorbitab_state = $accurateorbitab_url;
			}
		}
		$accurateorbitab_args = array( 'paid' === $accurateorbitab_state ? 'accurateorbitab_paid' : 'accurateorbitab_payment_link' => 'paid' === $accurateorbitab_state ? '1' : $accurateorbitab_state );
		wp_safe_redirect( add_query_arg( $accurateorbitab_args, self::accurateorbitab_return_page() ) );
		exit;
	}

	/**
	 * Where a link stands: open, paid, expired (or closed by staff) or nothing left to pay.
	 *
	 * @param array $accurateorbitab_link Link row.
	 * @return string open, paid, expired or settled.
	 */
	private static function accurateorbitab_link_state( array $accurateorbitab_link ): string {
		if ( 'payment' === ( $accurateorbitab_link['accurateorbitab_type'] ?? '' ) ) {
			return 'paid';
		}
		if ( 'link' !== ( $accurateorbitab_link['accurateorbitab_type'] ?? '' ) || 'pending' !== ( $accurateorbitab_link['accurateorbitab_status'] ?? '' ) ) {
			return 'expired';
		}
		if ( ! empty( $accurateorbitab_link['accurateorbitab_expires_at'] ) && strtotime( $accurateorbitab_link['accurateorbitab_expires_at'] . ' UTC' ) < time() ) {
			return 'expired';
		}
		return 'open';
	}

	/**
	 * The Stripe Checkout page of an open link: its current page, or a new one when Stripe closed it.
	 *
	 * The amount never grows above what the order still owes, and a link with nothing left to pay closes.
	 *
	 * @param array $accurateorbitab_link Open link row.
	 * @return string Checkout URL, or a state (settled, expired, error) when there is none.
	 */
	private static function accurateorbitab_checkout_url( array $accurateorbitab_link ): string {
		global $wpdb;
		$accurateorbitab_reference = (string) $accurateorbitab_link['accurateorbitab_reference'];
		if ( 1 === preg_match( '/^cs_[A-Za-z0-9_]+$/', $accurateorbitab_reference ) ) {
			$accurateorbitab_session = accurateorbitab_Stripe::accurateorbitab_request( 'GET', 'checkout/sessions/' . rawurlencode( $accurateorbitab_reference ) );
			if ( is_wp_error( $accurateorbitab_session ) ) {
				// Unknown state: never open a second page that could be paid twice.
				return 'error';
			}
			if ( 'open' === ( $accurateorbitab_session['status'] ?? '' ) && ! empty( $accurateorbitab_session['url'] ) ) {
				return esc_url_raw( (string) $accurateorbitab_session['url'] );
			}
			if ( 'expired' !== ( $accurateorbitab_session['status'] ?? '' ) ) {
				// Complete but not recorded yet (for example a payment Stripe is still confirming).
				return 'processing';
			}
		}
		$accurateorbitab_order = self::accurateorbitab_order( (int) $accurateorbitab_link['accurateorbitab_order_id'] );
		if ( ! $accurateorbitab_order || ! accurateorbitab_Stripe::accurateorbitab_ready() ) {
			return 'error';
		}
		$accurateorbitab_balance = max( 0.0, round( self::accurateorbitab_owed( $accurateorbitab_order ) - self::accurateorbitab_paid( $accurateorbitab_order ), 2 ) );
		$accurateorbitab_table   = accurateorbitab_Database::accurateorbitab_table( 'order_payments' );
		if ( $accurateorbitab_balance <= 0 ) {
			$wpdb->update(
				$accurateorbitab_table,
				array(
					'accurateorbitab_status'     => 'canceled',
					'accurateorbitab_updated_at' => current_time( 'mysql', true ),
				),
				array(
					'accurateorbitab_id'     => (int) $accurateorbitab_link['accurateorbitab_id'],
					'accurateorbitab_status' => 'pending',
				)
			);
			return 'settled';
		}
		if ( (float) $accurateorbitab_link['accurateorbitab_amount'] > $accurateorbitab_balance + 0.004 ) {
			$accurateorbitab_link['accurateorbitab_amount'] = self::accurateorbitab_money( $accurateorbitab_balance );
			$wpdb->update( $accurateorbitab_table, array( 'accurateorbitab_amount' => $accurateorbitab_link['accurateorbitab_amount'] ), array( 'accurateorbitab_id' => (int) $accurateorbitab_link['accurateorbitab_id'] ) );
		}
		$accurateorbitab_url = self::accurateorbitab_checkout( $accurateorbitab_order, $accurateorbitab_link );
		return is_wp_error( $accurateorbitab_url ) ? 'error' : $accurateorbitab_url;
	}

	/**
	 * Allow the redirect to Stripe Checkout (added only right before that redirect).
	 *
	 * @param array $accurateorbitab_hosts Allowed hosts.
	 * @return array
	 */
	public static function accurateorbitab_stripe_host( $accurateorbitab_hosts ) {
		$accurateorbitab_hosts   = is_array( $accurateorbitab_hosts ) ? $accurateorbitab_hosts : array();
		$accurateorbitab_hosts[] = 'checkout.stripe.com';
		return $accurateorbitab_hosts;
	}

	/**
	 * One pending payment link of an order.
	 *
	 * @param int $accurateorbitab_order_id   Order ID.
	 * @param int $accurateorbitab_payment_id Link row ID.
	 * @return array|WP_Error
	 */
	private static function accurateorbitab_pending_link( int $accurateorbitab_order_id, int $accurateorbitab_payment_id ) {
		global $wpdb;
		$accurateorbitab_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_id = %d AND accurateorbitab_order_id = %d AND accurateorbitab_type = %s', accurateorbitab_Database::accurateorbitab_table( 'order_payments' ), $accurateorbitab_payment_id, $accurateorbitab_order_id, 'link' ), ARRAY_A );
		if ( ! is_array( $accurateorbitab_row ) || 'open' !== self::accurateorbitab_link_state( $accurateorbitab_row ) || empty( $accurateorbitab_row['accurateorbitab_reference'] ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'This payment link is no longer open.', 'accurateorbit-appointment-booking' ) );
		}
		return $accurateorbitab_row;
	}

	/**
	 * Email an open payment link to the customer again.
	 *
	 * @param int $accurateorbitab_order_id   Order ID.
	 * @param int $accurateorbitab_payment_id Link row ID.
	 * @return array|WP_Error
	 */
	public static function accurateorbitab_send_link( int $accurateorbitab_order_id, int $accurateorbitab_payment_id ) {
		self::accurateorbitab_sync_links( $accurateorbitab_order_id );
		$accurateorbitab_row = self::accurateorbitab_pending_link( $accurateorbitab_order_id, $accurateorbitab_payment_id );
		if ( is_wp_error( $accurateorbitab_row ) ) {
			return $accurateorbitab_row;
		}
		if ( ! accurateorbitab_Notification_Repository::accurateorbitab_send_payment_link( $accurateorbitab_order_id, self::accurateorbitab_link_url( $accurateorbitab_payment_id, $accurateorbitab_order_id ), (string) $accurateorbitab_row['accurateorbitab_amount'] ) ) {
			return new WP_Error( 'accurateorbitab_mail', __( 'The email could not be sent. Check the email settings in Notifications, or copy the link instead.', 'accurateorbit-appointment-booking' ), array( 'status' => 502 ) );
		}
		$accurateorbitab_view = self::accurateorbitab_view( $accurateorbitab_order_id );
		if ( ! is_wp_error( $accurateorbitab_view ) ) {
			$accurateorbitab_view['accurateorbitab_sent'] = true;
		}
		return $accurateorbitab_view;
	}

	/**
	 * Close an open payment link so it can no longer be paid.
	 *
	 * @param int $accurateorbitab_order_id   Order ID.
	 * @param int $accurateorbitab_payment_id Link row ID.
	 * @return array|WP_Error
	 */
	public static function accurateorbitab_cancel_link( int $accurateorbitab_order_id, int $accurateorbitab_payment_id ) {
		global $wpdb;
		self::accurateorbitab_sync_links( $accurateorbitab_order_id );
		$accurateorbitab_row = self::accurateorbitab_pending_link( $accurateorbitab_order_id, $accurateorbitab_payment_id );
		if ( is_wp_error( $accurateorbitab_row ) ) {
			return $accurateorbitab_row;
		}
		$accurateorbitab_session = accurateorbitab_Stripe::accurateorbitab_request( 'GET', 'checkout/sessions/' . rawurlencode( (string) $accurateorbitab_row['accurateorbitab_reference'] ) );
		// A Checkout page Stripe already closed needs no expiring; only an open one does.
		$accurateorbitab_result = ! is_wp_error( $accurateorbitab_session ) && 'expired' === ( $accurateorbitab_session['status'] ?? '' )
			? true
			: accurateorbitab_Stripe::accurateorbitab_request( 'POST', 'checkout/sessions/' . rawurlencode( (string) $accurateorbitab_row['accurateorbitab_reference'] ) . '/expire' );
		if ( is_wp_error( $accurateorbitab_result ) ) {
			// Paid in the meantime: the check below records the payment instead.
			self::accurateorbitab_sync_links( $accurateorbitab_order_id );
			return $accurateorbitab_result;
		}
		$wpdb->update(
			accurateorbitab_Database::accurateorbitab_table( 'order_payments' ),
			array(
				'accurateorbitab_status'     => 'canceled',
				'accurateorbitab_updated_at' => current_time( 'mysql', true ),
			),
			array(
				'accurateorbitab_id'     => $accurateorbitab_payment_id,
				'accurateorbitab_status' => 'pending',
			)
		);
		return self::accurateorbitab_view( $accurateorbitab_order_id );
	}

	/**
	 * Check the order's open payment links with Stripe and record the ones that were paid.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return bool Whether a payment was recorded.
	 */
	public static function accurateorbitab_sync_links( int $accurateorbitab_order_id ): bool {
		global $wpdb;
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'order_payments' );
		$accurateorbitab_links = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_order_id = %d AND accurateorbitab_type = %s AND accurateorbitab_status = %s LIMIT 20', $accurateorbitab_table, $accurateorbitab_order_id, 'link', 'pending' ), ARRAY_A );
		if ( ! is_array( $accurateorbitab_links ) || ! $accurateorbitab_links ) {
			return false;
		}
		$accurateorbitab_paid = false;
		foreach ( $accurateorbitab_links as $accurateorbitab_link ) {
			$accurateorbitab_reference = (string) $accurateorbitab_link['accurateorbitab_reference'];
			if ( 1 !== preg_match( '/^cs_[A-Za-z0-9_]+$/', $accurateorbitab_reference ) ) {
				continue;
			}
			$accurateorbitab_session = accurateorbitab_Stripe::accurateorbitab_request( 'GET', 'checkout/sessions/' . rawurlencode( $accurateorbitab_reference ) );
			if ( is_wp_error( $accurateorbitab_session ) ) {
				continue;
			}
			$accurateorbitab_meta = is_array( $accurateorbitab_session['metadata'] ?? null ) ? $accurateorbitab_session['metadata'] : array();
			$accurateorbitab_mine = hash_equals( accurateorbitab_Stripe::accurateorbitab_site(), (string) ( $accurateorbitab_meta['accurateorbitab_site'] ?? '' ) )
				&& hash_equals( (string) $accurateorbitab_order_id, (string) ( $accurateorbitab_meta['accurateorbitab_order'] ?? '' ) )
				&& hash_equals( (string) $accurateorbitab_link['accurateorbitab_id'], (string) ( $accurateorbitab_meta['accurateorbitab_payment'] ?? '' ) );
			if ( ! $accurateorbitab_mine ) {
				continue;
			}
			if ( 'paid' === ( $accurateorbitab_session['payment_status'] ?? '' ) ) {
				$accurateorbitab_currency = strtoupper( (string) ( $accurateorbitab_session['currency'] ?? '' ) );
				$accurateorbitab_received = (int) ( $accurateorbitab_session['amount_total'] ?? 0 );
				$accurateorbitab_expected = accurateorbitab_Stripe::accurateorbitab_minor( $accurateorbitab_link['accurateorbitab_amount'], (string) $accurateorbitab_link['accurateorbitab_currency'] );
				if ( strtoupper( (string) $accurateorbitab_link['accurateorbitab_currency'] ) !== $accurateorbitab_currency || $accurateorbitab_expected !== $accurateorbitab_received ) {
					continue;
				}
				$accurateorbitab_intent = sanitize_text_field( (string) ( $accurateorbitab_session['payment_intent'] ?? '' ) );
				// Only the request that moves the link from pending to paid records the payment.
				$accurateorbitab_moved = $wpdb->query(
					$wpdb->prepare(
						'UPDATE %i SET accurateorbitab_type = %s, accurateorbitab_status = %s, accurateorbitab_intent = %s, accurateorbitab_live = %d, accurateorbitab_note = %s, accurateorbitab_updated_at = %s WHERE accurateorbitab_id = %d AND accurateorbitab_status = %s',
						$accurateorbitab_table,
						'payment',
						'succeeded',
						$accurateorbitab_intent,
						! empty( $accurateorbitab_session['livemode'] ) ? 1 : 0,
						__( 'Paid by card through a payment link', 'accurateorbit-appointment-booking' ),
						current_time( 'mysql', true ),
						(int) $accurateorbitab_link['accurateorbitab_id'],
						'pending'
					)
				);
				if ( 1 === (int) $accurateorbitab_moved ) {
					self::accurateorbitab_apply( $accurateorbitab_order_id, (float) $accurateorbitab_link['accurateorbitab_amount'], $accurateorbitab_intent, ! empty( $accurateorbitab_session['livemode'] ) );
					$accurateorbitab_paid = true;
				}
			} elseif ( 'expired' === ( $accurateorbitab_session['status'] ?? '' ) && 'expired' === self::accurateorbitab_link_state( $accurateorbitab_link ) ) {
				// Stripe closes a Checkout page after a day; the link itself stays open for its seven days
				// and opens a new Checkout page when the customer uses it.
				$wpdb->update(
					$accurateorbitab_table,
					array(
						'accurateorbitab_status'     => 'expired',
						'accurateorbitab_updated_at' => current_time( 'mysql', true ),
					),
					array(
						'accurateorbitab_id'     => (int) $accurateorbitab_link['accurateorbitab_id'],
						'accurateorbitab_status' => 'pending',
					)
				);
			}
		}
		return $accurateorbitab_paid;
	}

	/**
	 * Customer back from Stripe Checkout: record the payment, then show the page without the Stripe IDs.
	 *
	 * @return void
	 */
	public static function accurateorbitab_return(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only return from Stripe; the payment is checked with Stripe before anything is recorded.
		if ( ! isset( $_GET['accurateorbitab_payment_return'], $_GET['accurateorbitab_session'] ) ) {
			return;
		}
		$accurateorbitab_payment = absint( wp_unslash( $_GET['accurateorbitab_payment_return'] ) );
		$accurateorbitab_session = sanitize_text_field( wp_unslash( $_GET['accurateorbitab_session'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $accurateorbitab_payment || 1 !== preg_match( '/^cs_[A-Za-z0-9_]+$/', $accurateorbitab_session ) ) {
			return;
		}
		global $wpdb;
		$accurateorbitab_row = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_order_id, accurateorbitab_reference FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'order_payments' ), $accurateorbitab_payment ), ARRAY_A );
		$accurateorbitab_ok  = false;
		if ( is_array( $accurateorbitab_row ) && hash_equals( (string) $accurateorbitab_row['accurateorbitab_reference'], $accurateorbitab_session ) ) {
			self::accurateorbitab_sync_links( (int) $accurateorbitab_row['accurateorbitab_order_id'] );
			$accurateorbitab_ok = 'payment' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_type FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'order_payments' ), $accurateorbitab_payment ) );
		}
		wp_safe_redirect( add_query_arg( 'accurateorbitab_paid', $accurateorbitab_ok ? '1' : '0', remove_query_arg( array( 'accurateorbitab_payment_return', 'accurateorbitab_session' ) ) ) );
		exit;
	}

	/**
	 * A short message above the page content after a payment link was paid (or not).
	 *
	 * @param string $accurateorbitab_content Page content.
	 * @return string
	 */
	public static function accurateorbitab_return_notice( $accurateorbitab_content ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses which message to show.
		if ( ! is_main_query() || ! in_the_loop() ) {
			return $accurateorbitab_content;
		}
		$accurateorbitab_state = '';
		if ( isset( $_GET['accurateorbitab_paid'] ) ) {
			$accurateorbitab_state = '1' === sanitize_key( wp_unslash( $_GET['accurateorbitab_paid'] ) ) ? 'paid' : 'unpaid';
		} elseif ( isset( $_GET['accurateorbitab_payment_cancelled'] ) ) {
			$accurateorbitab_state = 'unpaid';
		} elseif ( isset( $_GET['accurateorbitab_payment_link'] ) ) {
			$accurateorbitab_state = sanitize_key( wp_unslash( $_GET['accurateorbitab_payment_link'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$accurateorbitab_texts = array(
			'paid'       => __( 'Thank you! Your payment was received. A confirmation email is on its way.', 'accurateorbit-appointment-booking' ),
			'unpaid'     => __( 'The payment was not completed. You can use the link in your email to try again.', 'accurateorbit-appointment-booking' ),
			'expired'    => __( 'This payment link has expired or was closed. Please ask us for a new link, or pay at your appointment.', 'accurateorbit-appointment-booking' ),
			'settled'    => __( 'There is nothing left to pay for this booking.', 'accurateorbit-appointment-booking' ),
			'processing' => __( 'Your payment is being confirmed. Please check again in a few minutes.', 'accurateorbit-appointment-booking' ),
			'error'      => __( 'The payment page could not be opened. Please try again in a moment.', 'accurateorbit-appointment-booking' ),
			'invalid'    => __( 'This payment link is not valid.', 'accurateorbit-appointment-booking' ),
		);
		if ( ! isset( $accurateorbitab_texts[ $accurateorbitab_state ] ) ) {
			return $accurateorbitab_content;
		}
		// The booking form shows its own confirmation for a booking the customer paid for on another page.
		if ( 'paid' === $accurateorbitab_state && accurateorbitab_Frontend::accurateorbitab_returned_id() > 0 ) {
			return $accurateorbitab_content;
		}
		$accurateorbitab_style = in_array( $accurateorbitab_state, array( 'paid', 'settled' ), true )
			? 'background:#ecfdf3;border-color:#abefc6;color:#067647;'
			: 'background:#fffaeb;border-color:#fedf89;color:#b54708;';
		return '<div class="accurateorbitab-payment-notice" role="status" style="margin:0 0 20px;padding:14px 16px;border:1px solid;border-radius:8px;' . esc_attr( $accurateorbitab_style ) . '">' . esc_html( $accurateorbitab_texts[ $accurateorbitab_state ] ) . '</div>' . $accurateorbitab_content;
	}

	/**
	 * Money of an order as the customer sees it in My Bookings.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return array|null Null when the order does not exist.
	 */
	public static function accurateorbitab_customer_summary( int $accurateorbitab_order_id ): ?array {
		$accurateorbitab_order = self::accurateorbitab_order( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_order ) {
			return null;
		}
		$accurateorbitab_total  = round( (float) $accurateorbitab_order['accurateorbitab_total'], 2 );
		$accurateorbitab_owed   = self::accurateorbitab_owed( $accurateorbitab_order );
		$accurateorbitab_paid   = self::accurateorbitab_paid( $accurateorbitab_order );
		$accurateorbitab_shares = array();
		foreach ( self::accurateorbitab_shares( $accurateorbitab_order_id, $accurateorbitab_total ) as $accurateorbitab_id => $accurateorbitab_line ) {
			$accurateorbitab_shares[ $accurateorbitab_id ] = self::accurateorbitab_money( $accurateorbitab_line['accurateorbitab_share'] );
		}
		return array(
			'accurateorbitab_total'      => self::accurateorbitab_money( $accurateorbitab_total ),
			'accurateorbitab_owed'       => self::accurateorbitab_money( $accurateorbitab_owed ),
			'accurateorbitab_paid'       => self::accurateorbitab_money( $accurateorbitab_paid ),
			'accurateorbitab_balance'    => self::accurateorbitab_money( max( 0.0, $accurateorbitab_owed - $accurateorbitab_paid ) ),
			'accurateorbitab_refundable' => self::accurateorbitab_money( self::accurateorbitab_customer_refundable( $accurateorbitab_order ) ),
			'accurateorbitab_shares'     => $accurateorbitab_shares,
		);
	}

	/**
	 * Card money a customer cancellation can give back: nothing when the site owner turned it off.
	 *
	 * @param array $accurateorbitab_order Order row.
	 * @return float
	 */
	private static function accurateorbitab_customer_refundable( array $accurateorbitab_order ): float {
		if ( ! self::accurateorbitab_customer_refund_on() ) {
			return 0.0;
		}
		self::accurateorbitab_backfill( $accurateorbitab_order );
		$accurateorbitab_rows  = self::accurateorbitab_rows( (int) $accurateorbitab_order['accurateorbitab_id'] );
		$accurateorbitab_total = 0.0;
		foreach ( $accurateorbitab_rows as $accurateorbitab_row ) {
			if ( 'stripe' === $accurateorbitab_row['accurateorbitab_method'] ) {
				$accurateorbitab_total += self::accurateorbitab_refundable( $accurateorbitab_row, $accurateorbitab_rows );
			}
		}
		// Never more than the order holds now (staff may have recorded refunds outside Stripe).
		return max( 0.0, round( min( $accurateorbitab_total, self::accurateorbitab_paid( $accurateorbitab_order ) ), 2 ) );
	}

	/**
	 * Whether customers who cancel get their card payment back (Settings, Payments).
	 *
	 * @return bool
	 */
	public static function accurateorbitab_customer_refund_on(): bool {
		return accurateorbitab_Stripe::accurateorbitab_ready() && ! empty( accurateorbitab_Stripe::accurateorbitab_settings()['accurateorbitab_customer_refund'] );
	}

	/**
	 * Give a customer back the card money for appointments they just cancelled.
	 *
	 * The refund is the share of the cancelled appointments, but never more than what was paid above
	 * what the order still owes for its other appointments, nor more than the card payments hold.
	 *
	 * @param int   $accurateorbitab_order_id  Order ID.
	 * @param float $accurateorbitab_cancelled Share of the appointments just cancelled.
	 * @return array Amount refunded, whether Stripe is still processing it, and any error message.
	 */
	public static function accurateorbitab_customer_refund( int $accurateorbitab_order_id, float $accurateorbitab_cancelled ): array {
		$accurateorbitab_result = array(
			'accurateorbitab_refunded' => '0.00',
			'accurateorbitab_pending'  => false,
			'accurateorbitab_error'    => '',
		);
		$accurateorbitab_order  = self::accurateorbitab_order( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_order || $accurateorbitab_cancelled <= 0 || ! self::accurateorbitab_customer_refund_on() ) {
			return $accurateorbitab_result;
		}
		$accurateorbitab_excess = self::accurateorbitab_paid( $accurateorbitab_order ) - self::accurateorbitab_owed( $accurateorbitab_order );
		$accurateorbitab_left   = round( min( $accurateorbitab_cancelled, $accurateorbitab_excess, self::accurateorbitab_customer_refundable( $accurateorbitab_order ) ), 2 );
		if ( $accurateorbitab_left <= 0 ) {
			return $accurateorbitab_result;
		}
		$accurateorbitab_rows = self::accurateorbitab_rows( $accurateorbitab_order_id );
		$accurateorbitab_done = 0.0;
		// Newest card payment first, so a payment made through a link is given back before the first one.
		foreach ( array_reverse( $accurateorbitab_rows ) as $accurateorbitab_row ) {
			if ( $accurateorbitab_left <= 0 ) {
				break;
			}
			if ( 'stripe' !== $accurateorbitab_row['accurateorbitab_method'] ) {
				continue;
			}
			$accurateorbitab_part = round( min( $accurateorbitab_left, self::accurateorbitab_refundable( $accurateorbitab_row, $accurateorbitab_rows ) ), 2 );
			if ( $accurateorbitab_part <= 0 ) {
				continue;
			}
			$accurateorbitab_view = self::accurateorbitab_refund( $accurateorbitab_order_id, (int) $accurateorbitab_row['accurateorbitab_id'], self::accurateorbitab_money( $accurateorbitab_part ), __( 'Cancelled by the customer', 'accurateorbit-appointment-booking' ), array() );
			if ( is_wp_error( $accurateorbitab_view ) ) {
				$accurateorbitab_result['accurateorbitab_error'] = $accurateorbitab_view->get_error_message();
				break;
			}
			$accurateorbitab_done += $accurateorbitab_part;
			$accurateorbitab_left  = round( $accurateorbitab_left - $accurateorbitab_part, 2 );
			if ( ! empty( $accurateorbitab_view['accurateorbitab_refund_pending'] ) ) {
				$accurateorbitab_result['accurateorbitab_pending'] = true;
			}
			$accurateorbitab_rows = self::accurateorbitab_rows( $accurateorbitab_order_id );
		}
		$accurateorbitab_result['accurateorbitab_refunded'] = self::accurateorbitab_money( $accurateorbitab_done );
		return $accurateorbitab_result;
	}

	/**
	 * A payment link for the customer's balance (My Bookings, Pay now): the open link for that amount,
	 * or a new one. Other open links of the order are closed, so the balance cannot be paid twice.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return string|WP_Error The link.
	 */
	public static function accurateorbitab_customer_link( int $accurateorbitab_order_id ) {
		global $wpdb;
		$accurateorbitab_order = self::accurateorbitab_order( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_order || ! accurateorbitab_Stripe::accurateorbitab_ready() ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Online payment is not available. Please pay at your appointment.', 'accurateorbit-appointment-booking' ) );
		}
		self::accurateorbitab_sync_links( $accurateorbitab_order_id );
		$accurateorbitab_order   = self::accurateorbitab_order( $accurateorbitab_order_id );
		$accurateorbitab_balance = max( 0.0, round( self::accurateorbitab_owed( $accurateorbitab_order ) - self::accurateorbitab_paid( $accurateorbitab_order ), 2 ) );
		if ( $accurateorbitab_balance <= 0 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'There is nothing left to pay for this booking.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_links = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_order_id = %d AND accurateorbitab_type = %s AND accurateorbitab_status = %s LIMIT 20', accurateorbitab_Database::accurateorbitab_table( 'order_payments' ), $accurateorbitab_order_id, 'link', 'pending' ), ARRAY_A );
		foreach ( is_array( $accurateorbitab_links ) ? $accurateorbitab_links : array() as $accurateorbitab_link ) {
			if ( 'open' === self::accurateorbitab_link_state( $accurateorbitab_link ) && abs( (float) $accurateorbitab_link['accurateorbitab_amount'] - $accurateorbitab_balance ) < 0.005 ) {
				return self::accurateorbitab_link_url( (int) $accurateorbitab_link['accurateorbitab_id'], $accurateorbitab_order_id );
			}
		}
		foreach ( is_array( $accurateorbitab_links ) ? $accurateorbitab_links : array() as $accurateorbitab_link ) {
			$accurateorbitab_closed = self::accurateorbitab_cancel_link( $accurateorbitab_order_id, (int) $accurateorbitab_link['accurateorbitab_id'] );
			if ( is_wp_error( $accurateorbitab_closed ) && 'open' === self::accurateorbitab_link_state( $accurateorbitab_link ) ) {
				// Paid or still open at Stripe: do not open a second way to pay the same balance.
				return new WP_Error( 'accurateorbitab_link_busy', __( 'A payment for this booking is in progress. Please check again in a few minutes.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
			}
		}
		$accurateorbitab_row = self::accurateorbitab_new_link( $accurateorbitab_order_id, self::accurateorbitab_money( $accurateorbitab_balance ) );
		return is_wp_error( $accurateorbitab_row ) ? $accurateorbitab_row : self::accurateorbitab_link_url( (int) $accurateorbitab_row['accurateorbitab_id'], $accurateorbitab_order_id );
	}

	/**
	 * Email a payment link for a new Pay Later booking when the site owner turned it on.
	 *
	 * @param int $accurateorbitab_order_id Order ID.
	 * @return void
	 */
	public static function accurateorbitab_pay_later_link( int $accurateorbitab_order_id ): void {
		$accurateorbitab_settings = accurateorbitab_Stripe::accurateorbitab_settings();
		$accurateorbitab_order    = self::accurateorbitab_order( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_order || empty( $accurateorbitab_settings['accurateorbitab_pay_later_link'] ) || ! accurateorbitab_Stripe::accurateorbitab_ready() || 'on_arrival' !== (string) $accurateorbitab_order['accurateorbitab_payment_gateway'] ) {
			return;
		}
		$accurateorbitab_balance = max( 0.0, round( self::accurateorbitab_owed( $accurateorbitab_order ) - self::accurateorbitab_paid( $accurateorbitab_order ), 2 ) );
		if ( $accurateorbitab_balance <= 0 ) {
			return;
		}
		// The booking is saved whatever happens here; a failed link is visible to staff in the order.
		self::accurateorbitab_create_link( $accurateorbitab_order_id, self::accurateorbitab_money( $accurateorbitab_balance ), true );
	}
}
