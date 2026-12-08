<?php
/**
 * Booking Payment Manager
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Payment' ) ) {

	class Zeventra_EB_Booking_Payment {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'init',
				array(
					$this,
					'process_gateway_payment'
				)
			);

			add_action(
				'init',
				array(
					$this,
					'handle_gateway_return'
				)
			);
		}

		/**
		 * Create payment.
		 *
		 * @param int    $booking_id Booking ID.
		 * @param float  $amount Amount.
		 * @param string $currency Currency.
		 * @param string $method Method.
		 *
		 * @return bool
		 */
		public static function create_payment(
			$booking_id,
			$amount,
			$currency = 'USD',
			$method = 'manual'
		) {

			$booking_id = absint( $booking_id );
			$amount     = round( (float) $amount, 2 );

			/*
			 * Prefer re-derived booking total when booking meta already exists
			 * so create_payment cannot store a caller-manipulated amount.
			 */
			if ( $booking_id ) {
				$derived = self::get_authoritative_amount( $booking_id );
				if ( $derived > 0 ) {
					$amount = $derived;
				}
			}

			$currency = sanitize_text_field( (string) $currency );
			if ( '' === $currency ) {
				$currency = 'USD';
			}

			update_post_meta(
				$booking_id,
				'_zozo_payment_status',
				'pending'
			);

			update_post_meta(
				$booking_id,
				'_zozo_payment_amount',
				$amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_total_amount',
				$amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_booking_total',
				$amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_payment_currency',
				$currency
			);

			update_post_meta(
				$booking_id,
				'_zozo_payment_method',
				sanitize_text_field(
					$method
				)
			);

			return true;
		}

		/**
		 * Authoritative payable amount for a booking.
		 *
		 * Derived from booking ticket price × quantity − discount.
		 * Falls back to stored payment/total meta only when components missing.
		 *
		 * @param int $booking_id Booking ID.
		 * @return float
		 */
		public static function get_authoritative_amount( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id ) {
				return 0.0;
			}

			$ticket_price = (float) get_post_meta(
				$booking_id,
				'_zozo_ticket_price',
				true
			);

			$quantity = absint(
				get_post_meta(
					$booking_id,
					'_zozo_ticket_qty',
					true
				)
			);

			$discount = (float) get_post_meta(
				$booking_id,
				'_zozo_discount_amount',
				true
			);

			if ( $quantity > 0 && $ticket_price >= 0 ) {
				return round(
					max( 0, ( $ticket_price * $quantity ) - $discount ),
					2
				);
			}

			$total = (float) get_post_meta(
				$booking_id,
				'_zozo_total_amount',
				true
			);

			if ( $total > 0 ) {
				return round( $total, 2 );
			}

			$booking_total = (float) get_post_meta(
				$booking_id,
				'_zozo_booking_total',
				true
			);

			if ( $booking_total > 0 ) {
				return round( $booking_total, 2 );
			}

			return round(
				(float) get_post_meta(
					$booking_id,
					'_zozo_payment_amount',
					true
				),
				2
			);
		}

		/**
		 * Sync payment meta to the authoritative booking amount/currency.
		 *
		 * Call before gateway session/order creation and on payment retry.
		 *
		 * @param int $booking_id Booking ID.
		 * @return float Synced amount.
		 */
		public static function sync_authoritative_amount( $booking_id ) {

			$booking_id = absint( $booking_id );
			$amount     = self::get_authoritative_amount( $booking_id );

			update_post_meta(
				$booking_id,
				'_zozo_payment_amount',
				$amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_total_amount',
				$amount
			);

			update_post_meta(
				$booking_id,
				'_zozo_booking_total',
				$amount
			);

			$currency = get_post_meta(
				$booking_id,
				'_zozo_payment_currency',
				true
			);

			if ( empty( $currency ) ) {
				$currency = get_post_meta(
					$booking_id,
					'_zozo_currency',
					true
				);
			}

			if ( empty( $currency ) ) {
				$event_id = absint(
					get_post_meta(
						$booking_id,
						'_zozo_event_id',
						true
					)
				);
				$currency = get_post_meta(
					$event_id,
					'_zozo_currency',
					true
				);
			}

			if ( empty( $currency ) ) {
				$currency = 'USD';
			}

			$currency = sanitize_text_field( (string) $currency );

			update_post_meta(
				$booking_id,
				'_zozo_payment_currency',
				$currency
			);

			update_post_meta(
				$booking_id,
				'_zozo_currency',
				$currency
			);

			return $amount;
		}

		/**
		 * Whether this booking has a completed full refund (or equivalent lock).
		 *
		 * True when payment/post status is refunded, tickets were invalidated by
		 * a full refund, or stored refund amount covers the original payment
		 * (including hybrid states where status was wrongly reset to paid).
		 *
		 * @param int $booking_id Booking ID.
		 * @return bool
		 */
		public static function is_fully_refund_locked( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return false;
			}

			if ( 'refunded' === self::get_status( $booking_id ) ) {
				return true;
			}

			if ( 'refunded' === get_post_status( $booking_id ) ) {
				return true;
			}

			$refunded_amount = self::get_refunded_amount( $booking_id );
			$original        = self::get_original_payment_amount( $booking_id );

			if (
				$refunded_amount > 0 &&
				$original > 0 &&
				( $original - $refunded_amount ) <= 0.009
			) {
				return true;
			}

			if (
				'1' === (string) get_post_meta( $booking_id, '_zozo_ticket_invalid', true ) &&
				$refunded_amount > 0
			) {
				return true;
			}

			return false;
		}

		/**
		 * Whether paid transitions are blocked for this booking.
		 *
		 * Full and partial refunds must never be re-marked paid by an old Stripe
		 * success URL, webhook retry, admin save, or other caller.
		 *
		 * @param int $booking_id Booking ID.
		 * @return bool
		 */
		public static function is_refund_locked( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return false;
			}

			if ( self::is_fully_refund_locked( $booking_id ) ) {
				return true;
			}

			if ( 'partially_refunded' === self::get_status( $booking_id ) ) {
				return true;
			}

			return false;
		}

		/**
		 * Restore canonical full-refund state when metadata proves a full refund.
		 *
		 * Repairs hybrid rows (e.g. payment=paid after a late mark_paid) without
		 * changing Stripe refund records or clearing refund amounts.
		 *
		 * @param int $booking_id Booking ID.
		 * @return bool True when the booking is (or was restored to) fully refunded.
		 */
		public static function maybe_restore_full_refund_state( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! self::is_fully_refund_locked( $booking_id ) ) {
				return false;
			}

			$payment_ok = ( 'refunded' === self::get_status( $booking_id ) );
			$post_ok    = ( 'refunded' === get_post_status( $booking_id ) );

			if ( ! $payment_ok ) {
				update_post_meta( $booking_id, '_zozo_payment_status', 'refunded' );
			}

			if ( ! $post_ok ) {
				wp_update_post(
					array(
						'ID'          => $booking_id,
						'post_status' => 'refunded',
					)
				);
			}

			if ( '1' !== (string) get_post_meta( $booking_id, '_zozo_ticket_invalid', true ) ) {
				self::invalidate_booking_tickets( $booking_id );
			}

			return true;
		}

		/**
		 * Mark paid.
		 *
		 * Idempotent: if the booking is already paid, returns true without
		 * re-running confirmation side effects (emails, PDF/QR hooks, etc.).
		 *
		 * Requires a successful MySQL GET_LOCK before any paid transition.
		 * Lock failure returns false without changing payment state.
		 *
		 * Refunded bookings are never transitioned back to paid.
		 *
		 * @param int    $booking_id Booking ID.
		 * @param string $transaction_id Transaction.
		 *
		 * @return bool True when paid (or already paid); false on lock/validation failure.
		 */
		/**
		 * Confirm a zero-total booking as free and fire zozo_booking_created once.
		 *
		 * Idempotent: if payment status is already free or paid, returns false
		 * without re-firing lifecycle hooks.
		 *
		 * @param int $booking_id Booking post ID.
		 * @return bool True when newly confirmed (hook fired).
		 */
		public static function confirm_free_booking( $booking_id ) {

			$booking_id = absint( $booking_id );

			if (
				! $booking_id ||
				'zozo_booking' !== get_post_type( $booking_id )
			) {
				return false;
			}

			$payment_status = (string) get_post_meta(
				$booking_id,
				'_zozo_payment_status',
				true
			);

			if ( in_array( $payment_status, array( 'free', 'paid' ), true ) ) {
				if (
					'free' === $payment_status &&
					'confirmed' !== get_post_status( $booking_id )
				) {
					wp_update_post(
						array(
							'ID'          => $booking_id,
							'post_status' => 'confirmed',
						)
					);
				}
				return false;
			}

			update_post_meta(
				$booking_id,
				'_zozo_payment_status',
				'free'
			);

			wp_update_post(
				array(
					'ID'          => $booking_id,
					'post_status' => 'confirmed',
				)
			);

			do_action(
				'zozo_booking_created',
				$booking_id
			);

			$coupon_id = absint(
				get_post_meta(
					$booking_id,
					'_zozo_coupon_id',
					true
				)
			);

			if ( $coupon_id && class_exists( 'Zeventra_EB_Booking_Coupon' ) ) {
				Zeventra_EB_Booking_Coupon::mark_used( $coupon_id );
			}

			return true;
		}

		public static function mark_paid(
			$booking_id,
			$transaction_id
		) {

			global $wpdb;

			$booking_id = absint( $booking_id );

			if (
				! $booking_id ||
				'zozo_booking' !== get_post_type( $booking_id )
			) {
				return false;
			}

			// Never reactivate a refunded booking via a late payment callback.
			if ( self::is_fully_refund_locked( $booking_id ) ) {
				self::maybe_restore_full_refund_state( $booking_id );
				return false;
			}

			if ( self::is_refund_locked( $booking_id ) ) {
				return false;
			}

			// Fast idempotent path — no lock required when already paid.
			if ( self::is_paid( $booking_id ) ) {
				return true;
			}

			$lock_name = 'zozo_eb_paid_' . $booking_id;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL GET_LOCK serializes mark_paid(); no WP caching equivalent.
			$lock_got  = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT GET_LOCK(%s, %d)',
					$lock_name,
					10
				)
			);

			/*
			 * GET_LOCK returns 1 on success, 0 on timeout, NULL on error.
			 * Never continue without a confirmed lock.
			 */
			if ( null === $lock_got || '1' !== (string) $lock_got ) {
				return false;
			}

			$release_lock = static function () use ( $wpdb, $lock_name ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL RELEASE_LOCK has no WP caching equivalent.
				$wpdb->get_var(
					$wpdb->prepare(
						'SELECT RELEASE_LOCK(%s)',
						$lock_name
					)
				);
			};

			// Re-check under lock — another request may have completed payment or refund.
			if ( self::is_fully_refund_locked( $booking_id ) ) {
				self::maybe_restore_full_refund_state( $booking_id );
				$release_lock();
				return false;
			}

			if ( self::is_refund_locked( $booking_id ) ) {
				$release_lock();
				return false;
			}

			if ( self::is_paid( $booking_id ) ) {
				$release_lock();
				return true;
			}

			update_post_meta(
				$booking_id,
				'_zozo_payment_status',
				'paid'
			);

			wp_update_post(
				array(
					'ID'          => $booking_id,
					'post_status' => 'confirmed',
				)
			);

			update_post_meta(
				$booking_id,
				'_zozo_transaction_id',
				sanitize_text_field(
					$transaction_id
				)
			);

			update_post_meta(
				$booking_id,
				'_zozo_paid_date',
				current_time(
					'mysql'
				)
			);

			/*
			|--------------------------------------------------------------------------
			| Booking Confirmed
			|--------------------------------------------------------------------------
			*/
			wp_update_post(
				array(
					'ID'          => $booking_id,
					'post_status' => 'confirmed',
				)
			);

			/*
			|--------------------------------------------------------------------------
			| Send Email
			|--------------------------------------------------------------------------
			*/
			do_action(
				'zozo_booking_created',
				$booking_id
			);

			do_action(
				'zozo_payment_completed',
				$booking_id
			);

			$coupon_id = absint(
				get_post_meta(
					$booking_id,
					'_zozo_coupon_id',
					true
				)
			);

			if ( $coupon_id ) {

				Zeventra_EB_Booking_Coupon::mark_used(
					$coupon_id
				);
			}

			$release_lock();

			return true;
		}

		/**
		 * Original booking/payment amount (never zeroed by refunds).
		 *
		 * Prefers stored payment amount, then authoritative total.
		 *
		 * @param int $booking_id Booking ID.
		 * @return float
		 */
		public static function get_original_payment_amount( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id ) {
				return 0.0;
			}

			$stored = (float) get_post_meta(
				$booking_id,
				'_zozo_payment_amount',
				true
			);

			if ( $stored > 0 ) {
				return round( $stored, 2 );
			}

			$total = (float) get_post_meta(
				$booking_id,
				'_zozo_total_amount',
				true
			);

			if ( $total > 0 ) {
				return round( $total, 2 );
			}

			return round( self::get_authoritative_amount( $booking_id ), 2 );
		}

		/**
		 * Cumulative refunded amount stored on the booking.
		 *
		 * @param int $booking_id Booking ID.
		 * @return float
		 */
		public static function get_refunded_amount( $booking_id ) {

			return round(
				max(
					0,
					(float) get_post_meta(
						absint( $booking_id ),
						'_zozo_refund_amount',
						true
					)
				),
				2
			);
		}

		/**
		 * Net amount retained after refunds (original − refunded).
		 *
		 * @param int $booking_id Booking ID.
		 * @return float
		 */
		public static function get_net_paid_amount( $booking_id ) {

			$original = self::get_original_payment_amount( $booking_id );
			$refunded = self::get_refunded_amount( $booking_id );

			return round( max( 0, $original - $refunded ), 2 );
		}

		/**
		 * Amount that should count toward dashboard revenue.
		 *
		 * Paid → original; partially_refunded → net paid; refunded → 0.
		 *
		 * @param int $booking_id Booking ID.
		 * @return float
		 */
		public static function get_revenue_amount( $booking_id ) {

			$status = self::get_status( $booking_id );

			if ( 'paid' === $status ) {
				return self::get_original_payment_amount( $booking_id );
			}

			if ( 'partially_refunded' === $status ) {
				return self::get_net_paid_amount( $booking_id );
			}

			return 0.0;
		}

		/**
		 * Human-readable payment status label.
		 *
		 * @param string $status Payment status slug.
		 * @return string
		 */
		public static function get_payment_status_label( $status ) {

			$status = sanitize_key( (string) $status );

			$labels = array(
				'unpaid'             => __( 'Unpaid', 'zeventra' ),
				'paid'               => __( 'Paid', 'zeventra' ),
				'pending'            => __( 'Pending', 'zeventra' ),
				'failed'             => __( 'Failed', 'zeventra' ),
				'cancelled'          => __( 'Cancelled', 'zeventra' ),
				'free'               => __( 'Free', 'zeventra' ),
				'refunded'           => __( 'Refunded', 'zeventra' ),
				'partially_refunded' => __( 'Partially Refunded', 'zeventra' ),
			);

			return isset( $labels[ $status ] )
				? $labels[ $status ]
				: $status;
		}

		/**
		 * Processed Stripe refund IDs for idempotency.
		 *
		 * @param int $booking_id Booking ID.
		 * @return string[]
		 */
		public static function get_processed_stripe_refund_ids( $booking_id ) {

			$raw = get_post_meta(
				absint( $booking_id ),
				'_zozo_stripe_refund_ids',
				true
			);

			if ( ! is_array( $raw ) ) {
				return array();
			}

			$ids = array();

			foreach ( $raw as $id ) {
				$id = sanitize_text_field( (string) $id );
				if ( '' !== $id ) {
					$ids[] = $id;
				}
			}

			return array_values( array_unique( $ids ) );
		}

		/**
		 * Synchronize booking refund state from Stripe totals.
		 *
		 * Does not modify `_zozo_total_amount`, `_zozo_booking_total`, or
		 * `_zozo_payment_amount` (original totals are preserved).
		 *
		 * Partial refunds use payment meta `partially_refunded` and keep the
		 * booking post status as `confirmed` (no new WP post status).
		 * Full refunds set payment status and post status to `refunded`.
		 *
		 * @param int   $booking_id Booking ID.
		 * @param array $args {
		 *     @type float  $total_refunded Cumulative refunded amount (major units).
		 *     @type string $refund_id      Optional Stripe refund ID (re_…).
		 * }
		 * @return bool
		 */
		public static function sync_refund_state( $booking_id, $args = array() ) {

			$booking_id = absint( $booking_id );

			if (
				! $booking_id ||
				'zozo_booking' !== get_post_type( $booking_id )
			) {
				return false;
			}

			$total_refunded = isset( $args['total_refunded'] )
				? round( max( 0, (float) $args['total_refunded'] ), 2 )
				: 0.0;

			$refund_id = isset( $args['refund_id'] )
				? sanitize_text_field( (string) $args['refund_id'] )
				: '';

			$original = self::get_original_payment_amount( $booking_id );

			if ( $original <= 0 && $total_refunded <= 0 ) {
				return false;
			}

			$processed_ids = self::get_processed_stripe_refund_ids( $booking_id );
			$already_seen  = ( '' !== $refund_id && in_array( $refund_id, $processed_ids, true ) );

			$previous_status = self::get_status( $booking_id );
			$previous_refunded = self::get_refunded_amount( $booking_id );

			/*
			 * Idempotent: never decrease a higher stored refund total unless
			 * Stripe reports a higher cumulative total_refunded (SET, not ADD).
			 */
			if ( $total_refunded < $previous_refunded ) {
				$total_refunded = $previous_refunded;
			}

			if ( $total_refunded > $original && $original > 0 ) {
				$total_refunded = $original;
			}

			$epsilon = 0.009;
			$is_full = ( $original <= 0 )
				? ( $total_refunded > 0 )
				: ( ( $original - $total_refunded ) <= $epsilon );

			$new_status = $is_full
				? 'refunded'
				: ( $total_refunded > $epsilon ? 'partially_refunded' : $previous_status );

			if ( $total_refunded <= $epsilon && ! $is_full ) {
				return true;
			}

			update_post_meta(
				$booking_id,
				'_zozo_refund_amount',
				$total_refunded
			);

			update_post_meta(
				$booking_id,
				'_zozo_refund_date',
				current_time( 'mysql' )
			);

			if ( '' !== $refund_id ) {
				update_post_meta(
					$booking_id,
					'_zozo_stripe_refund_id',
					$refund_id
				);

				if ( ! $already_seen ) {
					$processed_ids[] = $refund_id;
					update_post_meta(
						$booking_id,
						'_zozo_stripe_refund_ids',
						array_values( array_unique( $processed_ids ) )
					);
				}
			}

			update_post_meta(
				$booking_id,
				'_zozo_payment_status',
				$new_status
			);

			if ( 'refunded' === $new_status ) {
				wp_update_post(
					array(
						'ID'          => $booking_id,
						'post_status' => 'refunded',
					)
				);

				update_post_meta(
					$booking_id,
					'_zozo_refunded_date',
					current_time( 'mysql' )
				);

				self::invalidate_booking_tickets( $booking_id );
			} elseif ( 'partially_refunded' === $new_status ) {
				/*
				 * Keep a usable booking post status. Do not invent a new
				 * WordPress post status for partial refunds.
				 */
				$post_status = get_post_status( $booking_id );
				if ( 'refunded' === $post_status ) {
					wp_update_post(
						array(
							'ID'          => $booking_id,
							'post_status' => 'confirmed',
						)
					);
				}
			}

			$state_changed = (
				$previous_status !== $new_status ||
				abs( $previous_refunded - $total_refunded ) > $epsilon
			);

			if ( $state_changed && ! $already_seen ) {
				if ( 'refunded' === $new_status ) {
					do_action( 'zozo_payment_refunded', $booking_id );
					do_action( 'zozo_booking_refunded', $booking_id );
				}

				do_action(
					'zozo_booking_refund_synced',
					$booking_id,
					array(
						'status'         => $new_status,
						'total_refunded' => $total_refunded,
						'original'       => $original,
						'net_paid'       => self::get_net_paid_amount( $booking_id ),
						'refund_id'      => $refund_id,
					)
				);
			}

			return true;
		}

		/**
		 * Whether booking tickets remain valid for download / check-in.
		 *
		 * Eligible payment statuses: paid, free, partially_refunded.
		 * Unpaid, pending, failed, cancelled, refunded, empty, and any other
		 * payment status fail this check. Full refunds, cancellations, trash,
		 * and explicit invalidation also fail. Partial refunds remain valid
		 * (amount refunded; seats still held).
		 *
		 * @param int $booking_id Booking ID.
		 * @return bool
		 */
		public static function is_booking_ticket_valid( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return false;
			}

			if ( '1' === (string) get_post_meta( $booking_id, '_zozo_ticket_invalid', true ) ) {
				return false;
			}

			$payment_status = self::get_status( $booking_id );
			$eligible_pay   = array( 'paid', 'free', 'partially_refunded' );

			if ( ! in_array( $payment_status, $eligible_pay, true ) ) {
				return false;
			}

			$post_status = get_post_status( $booking_id );
			if ( in_array( $post_status, array( 'refunded', 'cancelled', 'trash' ), true ) ) {
				return false;
			}

			return true;
		}

		/**
		 * Invalidate tickets after a full refund (idempotent).
		 *
		 * Clears public PDF links and QR tokens so refunded tickets cannot be
		 * downloaded or checked in. Does not change capacity accounting —
		 * capacity is restored by moving the booking post status to `refunded`
		 * (excluded from get_booking_count()).
		 *
		 * @param int $booking_id Booking ID.
		 * @return void
		 */
		public static function invalidate_booking_tickets( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return;
			}

			update_post_meta( $booking_id, '_zozo_ticket_invalid', '1' );

			$upload_dir = wp_upload_dir();
			$base_dir   = ! empty( $upload_dir['basedir'] )
				? wp_normalize_path( (string) $upload_dir['basedir'] )
				: '';

			if ( class_exists( 'Zeventra_EB_Booking_Ticket_PDF' ) ) {
				Zeventra_EB_Booking_Ticket_PDF::delete_stored_pdf( $booking_id );
			} else {
				$booking_pdf_url = (string) get_post_meta( $booking_id, '_zozo_ticket_pdf', true );
				self::delete_ticket_file_from_url( $booking_pdf_url, $base_dir, 'zozo-event-tickets' );

				if ( '' !== $base_dir ) {
					$booking_pdf_path = trailingslashit( $base_dir ) . 'zozo-event-tickets/booking-ticket-' . $booking_id . '.pdf';
					self::delete_ticket_file_if_allowed( $booking_pdf_path, $base_dir, 'zozo-event-tickets' );
				}

				delete_post_meta( $booking_id, '_zozo_ticket_pdf' );
			}
			delete_post_meta( $booking_id, '_zozo_qr_token' );

			$attendees = get_posts(
				array(
					'post_type'      => 'zozo_attendee',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'   => '_zozo_booking_id',
							'value' => $booking_id,
						),
					),
				)
			);

			foreach ( $attendees as $attendee_id ) {
				$attendee_id = absint( $attendee_id );
				if ( ! $attendee_id ) {
					continue;
				}

				if ( class_exists( 'Zeventra_EB_Attendee_Ticket_PDF' ) ) {
					Zeventra_EB_Attendee_Ticket_PDF::delete_stored_pdf( $attendee_id );
				} else {
					$attendee_pdf_url = (string) get_post_meta( $attendee_id, '_zozo_attendee_ticket_pdf', true );
					self::delete_ticket_file_from_url( $attendee_pdf_url, $base_dir, 'zozo-attendee-tickets' );

					if ( '' !== $base_dir ) {
						$attendee_pdf_path = trailingslashit( $base_dir ) . 'zozo-attendee-tickets/attendee-ticket-' . $attendee_id . '.pdf';
						self::delete_ticket_file_if_allowed( $attendee_pdf_path, $base_dir, 'zozo-attendee-tickets' );
					}

					delete_post_meta( $attendee_id, '_zozo_attendee_ticket_pdf' );
				}

				update_post_meta( $attendee_id, '_zozo_ticket_status', 'refunded' );
				delete_post_meta( $attendee_id, '_zozo_attendee_qr_token' );
			}
		}

		/**
		 * Delete a ticket PDF resolved from a stored public URL.
		 *
		 * @param string $file_url Public file URL.
		 * @param string $base_dir Uploads basedir.
		 * @param string $allowed_subdir Allowed subdirectory under uploads.
		 * @return void
		 */
		private static function delete_ticket_file_from_url( $file_url, $base_dir, $allowed_subdir ) {

			$file_url = esc_url_raw( (string) $file_url );
			$base_dir = wp_normalize_path( (string) $base_dir );

			if ( '' === $file_url || '' === $base_dir ) {
				return;
			}

			$upload_dir = wp_upload_dir();
			$base_url   = ! empty( $upload_dir['baseurl'] )
				? (string) $upload_dir['baseurl']
				: '';

			if ( '' === $base_url || 0 !== strpos( $file_url, $base_url ) ) {
				return;
			}

			$relative = ltrim( substr( $file_url, strlen( $base_url ) ), '/' );
			$path     = trailingslashit( $base_dir ) . $relative;

			self::delete_ticket_file_if_allowed( $path, $base_dir, $allowed_subdir );
		}

		/**
		 * Unlink a ticket PDF only when it lives under the expected uploads subdir.
		 *
		 * @param string $file_path Absolute path.
		 * @param string $base_dir Uploads basedir.
		 * @param string $allowed_subdir Allowed subdirectory under uploads.
		 * @return void
		 */
		private static function delete_ticket_file_if_allowed( $file_path, $base_dir, $allowed_subdir ) {

			$file_path = wp_normalize_path( (string) $file_path );
			$base_dir  = wp_normalize_path( (string) $base_dir );
			$allowed   = wp_normalize_path(
				trailingslashit( $base_dir ) . trim( (string) $allowed_subdir, '/\\' )
			);

			if ( '' === $file_path || '' === $base_dir || '' === $allowed ) {
				return;
			}

			if ( 0 !== strpos( $file_path, $allowed . '/' ) && $file_path !== $allowed ) {
				return;
			}

			if ( ! is_file( $file_path ) ) {
				return;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- intentional controlled cleanup of plugin ticket PDFs.
			@unlink( $file_path );
		}

		/**
		 * Refund payment (full local refund — backward compatible).
		 *
		 * Prefer sync_refund_state() when Stripe totals are known.
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return bool
		 */
		public static function refund(
			$booking_id
		) {

			return self::sync_refund_state(
				$booking_id,
				array(
					'total_refunded' => self::get_original_payment_amount( $booking_id ),
				)
			);
		}

		/**
		 * Get payment status.
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return string
		 */
		public static function get_status(
			$booking_id
		) {

			return (string) get_post_meta(
				$booking_id,
				'_zozo_payment_status',
				true
			);
		}

		/**
		 * Check paid.
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return bool
		 */
		public static function is_paid(
			$booking_id
		) {

			return (
				'paid' === self::get_status(
					$booking_id
				)
			);
		}

		/**
		 * Get amount.
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return float
		 */
		public static function get_amount(
			$booking_id
		) {

			return self::get_authoritative_amount( $booking_id );
		}

		/**
		 * Get transaction ID.
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return string
		 */
		public static function get_transaction_id(
			$booking_id
		) {

			return (string) get_post_meta(
				$booking_id,
				'_zozo_transaction_id',
				true
			);
		}

		/**
		 * Handle gateway return.
		 *
		 * @return void
		 */
		public function handle_gateway_return() {

			$zozo_payment_raw = filter_input( INPUT_GET, 'zozo_event_payment' );
			$zozo_payment     = ( null !== $zozo_payment_raw && false !== $zozo_payment_raw )
				? sanitize_text_field( (string) $zozo_payment_raw )
				: '';

			if ( 'success' !== $zozo_payment ) {
				return;
			}

			$gateway_raw = filter_input( INPUT_GET, 'gateway' );
			$gateway     = ( null !== $gateway_raw && false !== $gateway_raw )
				? sanitize_text_field( (string) $gateway_raw )
				: '';

			if ( 'paypal' === $gateway ) {

				$booking_raw = filter_input( INPUT_GET, 'booking_id' );
				$booking_id  = ( null !== $booking_raw && false !== $booking_raw )
					? absint( $booking_raw )
					: 0;

				/*
				 * PayPal appends token=ORDER_ID. Booking access token is
				 * passed as booking_token to avoid collision.
				 */
				$order_raw = filter_input( INPUT_GET, 'token' );
				$order_id  = ( null !== $order_raw && false !== $order_raw )
					? sanitize_text_field( (string) $order_raw )
					: '';

				$access_raw = filter_input( INPUT_GET, 'booking_token' );
				$access     = ( null !== $access_raw && false !== $access_raw )
					? sanitize_text_field( (string) $access_raw )
					: '';

				if (
					! $booking_id ||
					'' === $order_id ||
					'zozo_booking' !== get_post_type( $booking_id )
				) {
					return;
				}

				$stored_token = (string) get_post_meta(
					$booking_id,
					'_zozo_booking_access_token',
					true
				);

				if (
					'' === $stored_token ||
					'' === $access ||
					! hash_equals( $stored_token, $access )
				) {
					return;
				}

				if ( self::is_fully_refund_locked( $booking_id ) ) {
					self::maybe_restore_full_refund_state( $booking_id );
					return;
				}

				if ( self::is_refund_locked( $booking_id ) ) {
					return;
				}

				if ( self::is_paid( $booking_id ) ) {
					return;
				}

				$stored_order = (string) get_post_meta(
					$booking_id,
					'_zozo_paypal_order_id',
					true
				);

				if (
					'' !== $stored_order &&
					! hash_equals( $stored_order, $order_id )
				) {
					return;
				}

				if ( ! class_exists( 'Zeventra_EB_PayPal_Gateway' ) ) {
					return;
				}

				$processor = new Zeventra_EB_PayPal_Gateway();
				$capture   = $processor->capture_and_verify( $booking_id, $order_id );

				if ( empty( $capture['success'] ) || empty( $capture['capture_id'] ) ) {
					return;
				}

				update_post_meta(
					$booking_id,
					'_zozo_paypal_capture_id',
					sanitize_text_field( (string) $capture['capture_id'] )
				);

				self::mark_paid(
					$booking_id,
					$capture['capture_id']
				);

				update_post_meta(
					$booking_id,
					'_zozo_payment_gateway',
					'paypal'
				);

				return;
			}

			if ( 'stripe' === $gateway ) {

				$booking_raw = filter_input( INPUT_GET, 'booking_id' );
				$booking_id  = ( null !== $booking_raw && false !== $booking_raw )
					? absint( $booking_raw )
					: 0;

				$session_raw = filter_input( INPUT_GET, 'session_id' );
				$session_id  = ( null !== $session_raw && false !== $session_raw )
					? sanitize_text_field( (string) $session_raw )
					: '';

				if (
					! $booking_id ||
					empty( $session_id ) ||
					'zozo_booking' !== get_post_type( $booking_id )
				) {
					return;
				}

				/*
				 * Refund lock always wins over Checkout Session payment_status=paid.
				 * Stripe sessions remain "paid" after a full refund.
				 */
				if ( self::is_fully_refund_locked( $booking_id ) ) {
					self::maybe_restore_full_refund_state( $booking_id );
					return;
				}

				if ( self::is_refund_locked( $booking_id ) ) {
					return;
				}

				// Already confirmed (webhook or prior return) — avoid duplicate mark_paid side effects.
				if ( self::is_paid( $booking_id ) ) {
					return;
				}

				$stored_session_id = (string) get_post_meta(
					$booking_id,
					'_zozo_stripe_session_id',
					true
				);

				if (
					'' !== $stored_session_id &&
					! hash_equals( $stored_session_id, $session_id )
				) {
					return;
				}

				$processor = new Zeventra_EB_Stripe_Gateway();

				$processor->load_stripe_sdk();

				$opts = get_option( 'zozo_eventcalendar', array() );

				if ( empty( $opts['stripe_secret_key'] ) ) {
					return;
				}

				\Stripe\Stripe::setApiKey(
					$opts['stripe_secret_key']
				);

				try {

					$session = \Stripe\Checkout\Session::retrieve(
						$session_id
					);

					$session_booking_id = 0;

					if (
						isset( $session->metadata ) &&
						isset( $session->metadata->booking_id )
					) {
						$session_booking_id = absint(
							$session->metadata->booking_id
						);
					}

					if ( ! $session_booking_id ) {
						return;
					}

					if ( (int) $session_booking_id !== (int) $booking_id ) {
						return;
					}

					if ( 'paid' !== $session->payment_status ) {
						return;
					}

					$stripe_amount = isset( $session->amount_total )
						? (int) $session->amount_total
						: 0;

					$session_currency = isset( $session->currency )
						? strtoupper( (string) $session->currency )
						: '';

					$expected_currency = strtoupper(
						(string) get_post_meta(
							$booking_id,
							'_zozo_payment_currency',
							true
						)
					);

					if ( '' === $expected_currency ) {
						$expected_currency = 'USD';
					}

					if (
						'' === $session_currency ||
						$session_currency !== $expected_currency
					) {
						return;
					}

					$expected_major = self::get_amount( $booking_id );

					if (
						! class_exists( 'Zeventra_EB_Stripe_Gateway' ) ||
						Zeventra_EB_Stripe_Gateway::to_stripe_amount(
							$expected_major,
							$expected_currency
						) !== $stripe_amount
					) {
						return;
					}

					self::mark_paid(
						$booking_id,
						$session->payment_intent
					);

				} catch ( Exception $e ) {

					return;
				}

				return;
			}

		}

		public function process_gateway_payment() {
			

			if (
				! isset(
					$_POST['zozo_start_payment']
				)
			) {
				return;
			}

			if (
				! isset(
					$_POST['zozo_process_gateway_nonce']
				) ||
				! wp_verify_nonce(
					sanitize_text_field(
						wp_unslash(
							$_POST['zozo_process_gateway_nonce']
						)
					),
					'zozo_process_gateway'
				)
			) {
				return;
			}

			$booking_id = isset( $_POST['booking_id'] )
				? absint(
					wp_unslash(
						$_POST['booking_id']
					)
				)
				: 0;

			$gateway = isset( $_POST['payment_gateway'] )
				? sanitize_text_field(
					wp_unslash(
						$_POST['payment_gateway']
					)
				)
				: 'manual';

			if ( ! $booking_id ) {
				return;
			}

			$posted_token = isset( $_POST['booking_token'] )
				? sanitize_text_field( wp_unslash( $_POST['booking_token'] ) )
				: '';
			$stored_token = (string) get_post_meta( $booking_id, '_zozo_booking_access_token', true );

			if ( '' === $stored_token || '' === $posted_token || ! hash_equals( $stored_token, $posted_token ) ) {
				wp_die(
					esc_html__(
						'Invalid booking access token.',
						'zeventra'
					)
				);
			}

			if ( 'zozo_booking' !== get_post_type( $booking_id ) ) {
				return;
			}

			/*
			|--------------------------------------------------------------------------
			| Already paid — never create another Stripe/Manual payment attempt.
			|--------------------------------------------------------------------------
			*/
			if ( self::is_paid( $booking_id ) ) {

				wp_safe_redirect(
					self::get_payment_success_url(
						$booking_id,
						$stored_token
					)
				);
				exit;
			}

			/*
			|--------------------------------------------------------------------------
			| Fully refunded — never create another Stripe/Manual payment attempt.
			|--------------------------------------------------------------------------
			*/
			if ( self::is_fully_refund_locked( $booking_id ) ) {
				wp_safe_redirect(
					self::get_payment_success_url(
						$booking_id,
						$stored_token
					)
				);
				exit;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Functions' ) &&
				! Zeventra_EB_Booking_Functions::is_payment_gateway_available( $gateway )
			) {
				wp_die(
					esc_html__(
						'No payment method is currently available for this event. Please contact the administrator or try again later.',
						'zeventra'
					)
				);
			}

			/*
			 * Re-assert authoritative amount/currency before any gateway
			 * session/order is created (including payment retries).
			 */
			self::sync_authoritative_amount( $booking_id );

			$authoritative_amount = self::get_authoritative_amount( $booking_id );

			/*
			|--------------------------------------------------------------------------
			| Free / zero-total bookings never enter a payment gateway.
			|--------------------------------------------------------------------------
			*/
			if ( $authoritative_amount <= 0 ) {
				self::confirm_free_booking( $booking_id );

				wp_safe_redirect(
					self::get_payment_success_url(
						$booking_id,
						$stored_token
					)
				);
				exit;
			}

			update_post_meta(
				$booking_id,
				'_zozo_payment_method',
				$gateway
			);

			switch ( $gateway ) {

				case 'stripe':
					$processor =
						new Zeventra_EB_Stripe_Gateway();

					$url =
						$processor->process_payment(
							$booking_id
						);

					if ( ! empty( $url ) ) {

						self::redirect_to_gateway_url(
							esc_url_raw( $url )
						);
					}

					$stripe_error = Zeventra_EB_Stripe_Gateway::get_last_error();

					self::redirect_payment_failure(
						$booking_id,
						$stored_token,
						$stripe_error
					);
					break;

				case 'paypal':
					$processor = new Zeventra_EB_PayPal_Gateway();

					$url = $processor->process_payment( $booking_id );

					if ( ! empty( $url ) ) {
						self::redirect_to_gateway_url(
							esc_url_raw( $url )
						);
					}

					$paypal_error = Zeventra_EB_PayPal_Gateway::get_last_error();

					self::redirect_payment_failure(
						$booking_id,
						$stored_token,
						$paypal_error
					);
					break;

				case 'manual':

					update_post_meta(
						$booking_id,
						'_zozo_payment_status',
						'pending'
					);

					update_post_meta(
						$booking_id,
						'_zozo_booking_status',
						'pending'
					);

					wp_update_post(
						array(
							'ID'          => $booking_id,
							'post_status' => 'pending_payment',
						)
					);

					$success_url = self::get_payment_success_url(
						$booking_id,
						(string) get_post_meta(
							$booking_id,
							'_zozo_booking_access_token',
							true
						)
					);
					if ( '' === $success_url ) {
						$success_url = home_url( '/' );
					}

					wp_safe_redirect(
						$success_url
					);

					exit;

				default:

					wp_safe_redirect(
						wp_get_referer()
					);

					exit;
			}
		}

		/**
		 * Payment / booking success page URL for a booking (with access token).
		 *
		 * @param int    $booking_id Booking ID.
		 * @param string $token      Access token.
		 * @return string
		 */
		public static function get_payment_success_url( $booking_id, $token = '' ) {

			$booking_id = absint( $booking_id );
			$token      = sanitize_text_field( (string) $token );

			if ( '' === $token ) {
				$token = (string) get_post_meta(
					$booking_id,
					'_zozo_booking_access_token',
					true
				);
			}

			$success_page_id = class_exists( 'Zeventra_EB_Booking_Pages' )
				? Zeventra_EB_Booking_Pages::get_success_page_id()
				: 0;

			$args = array(
				'booking_id' => $booking_id,
				'token'      => $token,
			);

			if ( $success_page_id ) {
				$permalink = get_permalink( $success_page_id );
				if ( $permalink ) {
					return add_query_arg( $args, $permalink );
				}
			}

			$event_id = absint(
				get_post_meta(
					$booking_id,
					'_zozo_event_id',
					true
				)
			);

			return add_query_arg(
				array_merge(
					$args,
					array(
						'booking' => 'success',
					)
				),
				$event_id ? get_permalink( $event_id ) : home_url( '/' )
			);
		}

		/**
		 * Payment page URL for a booking (with access token).
		 *
		 * @param int    $booking_id Booking ID.
		 * @param string $token      Access token.
		 * @return string
		 */
		public static function get_payment_page_url( $booking_id, $token = '' ) {

			$booking_id = absint( $booking_id );
			$token      = sanitize_text_field( (string) $token );

			if ( '' === $token ) {
				$token = (string) get_post_meta(
					$booking_id,
					'_zozo_booking_access_token',
					true
				);
			}

			$payment_page_id = class_exists( 'Zeventra_EB_Booking_Pages' )
				? Zeventra_EB_Booking_Pages::get_payment_page_id()
				: 0;

			if ( ! $payment_page_id ) {
				return home_url( '/' );
			}

			$permalink = get_permalink( $payment_page_id );
			if ( ! $permalink ) {
				return home_url( '/' );
			}

			return add_query_arg(
				array(
					'booking_id' => $booking_id,
					'token'      => $token,
				),
				$permalink
			);
		}

		/**
		 * Redirect to an official Stripe or PayPal checkout URL.
		 *
		 * wp_safe_redirect() blocks off-site hosts, so the validated host is
		 * allowlisted for this redirect only. Unexpected hosts are rejected
		 * (caller should treat a no-op return as failure).
		 *
		 * @param string $url Checkout URL from Stripe Session::url or PayPal approve href.
		 * @return void
		 */
		public static function redirect_to_gateway_url( $url ) {

			$url  = esc_url_raw( (string) $url, array( 'https' ) );
			$host = self::get_allowed_gateway_redirect_host( $url );

			if ( '' === $url || '' === $host ) {
				return;
			}

			$allow_gateway_host = static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			};

			add_filter( 'allowed_redirect_hosts', $allow_gateway_host );
			wp_safe_redirect( $url );
			remove_filter( 'allowed_redirect_hosts', $allow_gateway_host );
			exit;
		}

		/**
		 * Whether a URL is an official Stripe or PayPal checkout destination.
		 *
		 * @param string $url Candidate URL.
		 * @return bool
		 */
		public static function is_allowed_gateway_checkout_url( $url ) {
			return '' !== self::get_allowed_gateway_redirect_host( $url );
		}

		/**
		 * Return the allowlisted gateway host for a checkout URL, or empty string.
		 *
		 * Stripe Checkout uses checkout.stripe.com (test and live).
		 * PayPal Orders API approve links use www.paypal.com / www.sandbox.paypal.com
		 * (exact hosts only — no wildcard / lookalike matching).
		 *
		 * @param string $url Candidate URL.
		 * @return string Lowercase hostname when allowed; otherwise ''.
		 */
		public static function get_allowed_gateway_redirect_host( $url ) {

			$url = (string) $url;

			if ( '' === $url ) {
				return '';
			}

			if ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $url ) ) {
				return '';
			}

			$parts = wp_parse_url( $url );

			if ( ! is_array( $parts ) ) {
				return '';
			}

			if ( empty( $parts['scheme'] ) || 'https' !== strtolower( (string) $parts['scheme'] ) ) {
				return '';
			}

			if ( empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
				return '';
			}

			if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
				return '';
			}

			$host = strtolower( (string) $parts['host'] );

			$allowed_hosts = array(
				'checkout.stripe.com',
				'www.paypal.com',
				'www.sandbox.paypal.com',
			);

			foreach ( $allowed_hosts as $allowed ) {
				if ( hash_equals( $allowed, $host ) ) {
					return $host;
				}
			}

			return '';
		}

		/**
		 * Whether a URL is an official Stripe Checkout destination.
		 *
		 * @param string $url Candidate URL.
		 * @return bool
		 */
		private static function is_allowed_stripe_checkout_url( $url ) {
			return 'checkout.stripe.com' === self::get_allowed_gateway_redirect_host( $url );
		}

		/**
		 * Store a short-lived payment error for display after redirect.
		 *
		 * @param int    $booking_id Booking ID.
		 * @param string $message    User-safe message.
		 * @return void
		 */
		public static function store_payment_error_notice( $booking_id, $message ) {

			$booking_id = absint( $booking_id );
			$message    = sanitize_text_field( (string) $message );

			if ( ! $booking_id || '' === $message ) {
				return;
			}

			set_transient(
				'zozo_pay_err_' . $booking_id,
				$message,
				10 * MINUTE_IN_SECONDS
			);
		}

		/**
		 * Read and clear a stored payment error notice.
		 *
		 * @param int $booking_id Booking ID.
		 * @return string
		 */
		public static function consume_payment_error_notice( $booking_id ) {

			$booking_id = absint( $booking_id );

			if ( ! $booking_id ) {
				return '';
			}

			$key     = 'zozo_pay_err_' . $booking_id;
			$message = get_transient( $key );

			if ( is_string( $message ) && '' !== $message ) {
				delete_transient( $key );
				return sanitize_text_field( $message );
			}

			return '';
		}
		/**
		 * Mark unpaid booking as failed initiation and redirect to payment/retry page.
		 *
		 * Never changes an already-paid booking.
		 *
		 * @param int    $booking_id    Booking ID.
		 * @param string $token         Access token.
		 * @param string $error_message Optional user-safe failure reason.
		 * @return void
		 */
		public static function redirect_payment_failure(
			$booking_id,
			$token = '',
			$error_message = ''
		) {

			$booking_id = absint( $booking_id );

			if (
				$booking_id &&
				! self::is_paid( $booking_id )
			) {
				update_post_meta(
					$booking_id,
					'_zozo_payment_status',
					'failed'
				);

				wp_update_post(
					array(
						'ID'          => $booking_id,
						'post_status' => 'pending_payment',
					)
				);
			}

			if ( '' !== $error_message ) {
				self::store_payment_error_notice(
					$booking_id,
					$error_message
				);
			}

			/*
			* Payment failed/could not be started.
			* Send the customer directly back to the payment page
			* so they can retry without a separate cancel page.
			*/
			$redirect_url = self::get_payment_page_url(
				$booking_id,
				$token
			);

			wp_safe_redirect( $redirect_url );
			exit;
		}
	}

	new Zeventra_EB_Booking_Payment();
}
