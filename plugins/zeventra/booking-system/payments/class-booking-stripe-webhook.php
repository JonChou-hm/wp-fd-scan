<?php
/**
 * Stripe Webhook Handler
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Stripe_Webhook' ) ) {

	class Zeventra_EB_Stripe_Webhook {

		/**
		 * Webhook secret.
		 *
		 * @var string
		 */
		private $webhook_secret = '';

		/**
		 * Rewrite rule version for one-time flush after endpoint changes.
		 *
		 * Bump when webhook rewrite rules change so existing installs flush once.
		 *
		 * @var string
		 */
		const REWRITE_VERSION = 'api-stripe-webhook-1';

		/**
		 * Constructor.
		 */
		public function __construct() {

			$sdk = ZEVENTRA_PLUGIN_DIR .
				'booking-system/vendor/stripe/stripe-php-master/init.php';

			if ( file_exists( $sdk ) ) {
				require_once $sdk;
			}

			$opts = get_option(
				'zozo_eventcalendar',
				array()
			);

			$this->webhook_secret = ! empty(
				$opts['stripe_webhook_secret']
			)
				? $opts['stripe_webhook_secret']
				: '';

			add_action(
				'init',
				array(
					$this,
					'register_endpoint',
				)
			);

			add_action(
				'init',
				array(
					$this,
					'maybe_flush_rewrite_rules',
				),
				20
			);

			add_action(
				'template_redirect',
				array(
					$this,
					'maybe_process_webhook',
				)
			);
		}

		/**
		 * Register webhook endpoints.
		 *
		 * Canonical:
		 * https://example.com/api/stripe/webhook/
		 *
		 * @return void
		 */
		public function register_endpoint() {

			add_rewrite_rule(
				'^api/stripe/webhook/?$',
				'index.php?zozo_stripe_webhook=1',
				'top'
			);

			add_rewrite_tag(
				'%zozo_stripe_webhook%',
				'([^&]+)'
			);
		}

		/**
		 * Flush rewrite rules once after webhook endpoint changes.
		 *
		 * Does not flush on every request.
		 *
		 * @return void
		 */
		public function maybe_flush_rewrite_rules() {

			$stored = (string) get_option(
				'zozo_eb_stripe_webhook_rewrite_version',
				''
			);

			if ( self::REWRITE_VERSION === $stored ) {
				return;
			}

			$this->register_endpoint();
			flush_rewrite_rules( false );

			update_option(
				'zozo_eb_stripe_webhook_rewrite_version',
				self::REWRITE_VERSION,
				false
			);
		}

		/**
		 * Process webhook.
		 *
		 * @return void
		 */
		public function maybe_process_webhook() {

			if ( ! get_query_var( 'zozo_stripe_webhook' ) ) {
				return;
			}

			$this->handle_webhook();

			exit;
		}

		/**
		 * Handle webhook.
		 *
		 * @return void
		 */
		private function handle_webhook() {

			if ( ! class_exists( '\Stripe\Webhook' ) ) {

				status_header( 500 );

				wp_die(
					esc_html__(
						'Stripe SDK missing.',
						'zeventra'
					)
				);
			}

			if ( empty( $this->webhook_secret ) ) {

				status_header( 500 );

				wp_die(
					esc_html__(
						'Stripe webhook secret is not configured.',
						'zeventra'
					)
				);
			}

			$signature = isset( $_SERVER['HTTP_STRIPE_SIGNATURE'] )
				? sanitize_text_field( wp_unslash( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) )
				: '';

			if ( empty( $signature ) ) {

				status_header( 400 );

				wp_die(
					esc_html__(
						'Missing webhook signature.',
						'zeventra'
					)
				);
			}

			$payload = file_get_contents( 'php://input' );

			if ( false === $payload || '' === trim( (string) $payload ) ) {

				status_header( 400 );

				wp_die(
					esc_html__(
						'Empty webhook payload.',
						'zeventra'
					)
				);
			}

			try {

				$event =
					\Stripe\Webhook::constructEvent(
						$payload,
						$signature,
						$this->webhook_secret
					);

			} catch ( Exception $e ) {

				status_header( 400 );

				wp_die(
					esc_html__(
						'Invalid webhook.',
						'zeventra'
					)
				);
			}

			switch ( $event->type ) {

				case 'checkout.session.completed':

					$this->handle_checkout_completed(
						$event->data->object
					);

					break;

				case 'charge.refunded':

					$this->handle_refund(
						$event->data->object
					);

					break;

				case 'payment_intent.payment_failed':
					$this->handle_payment_failed(
						$event->data->object
					);
					break;

				case 'payment_intent.succeeded':
					$this->handle_payment_intent(
						$event->data->object
					);
					break;
			}

			status_header( 200 );

			echo 'OK';

			exit;
		}

		/**
		 * Resolve booking ID from Stripe object metadata only.
		 *
		 * @param object $stripe_object Session or PaymentIntent.
		 * @return int
		 */
		private function get_booking_id_from_metadata( $stripe_object ) {

			if (
				empty( $stripe_object->metadata ) ||
				empty( $stripe_object->metadata->booking_id )
			) {
				return 0;
			}

			$booking_id = absint( $stripe_object->metadata->booking_id );

			if (
				! $booking_id ||
				'zozo_booking' !== get_post_type( $booking_id )
			) {
				return 0;
			}

			return $booking_id;
		}

		/**
		 * Verify Stripe amount/currency against authoritative booking payment meta.
		 *
		 * @param int    $booking_id    Booking ID.
		 * @param int    $stripe_amount Stripe smallest-unit amount.
		 * @param string $stripe_currency Stripe currency code.
		 * @return bool
		 */
		private function amount_and_currency_match( $booking_id, $stripe_amount, $stripe_currency ) {

			$booking_id      = absint( $booking_id );
			$stripe_amount   = (int) $stripe_amount;
			$stripe_currency = strtoupper( sanitize_text_field( (string) $stripe_currency ) );

			if ( ! $booking_id || $stripe_amount <= 0 || '' === $stripe_currency ) {
				return false;
			}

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

			if ( $stripe_currency !== $expected_currency ) {
				return false;
			}

			$expected_major = class_exists( 'Zeventra_EB_Booking_Payment' )
				? Zeventra_EB_Booking_Payment::get_amount( $booking_id )
				: (float) get_post_meta( $booking_id, '_zozo_payment_amount', true );

			if ( ! class_exists( 'Zeventra_EB_Stripe_Gateway' ) ) {
				return false;
			}

			$expected_stripe = Zeventra_EB_Stripe_Gateway::to_stripe_amount(
				$expected_major,
				$expected_currency
			);

			return ( $expected_stripe > 0 && $expected_stripe === $stripe_amount );
		}

		/**
		 * Checkout completed.
		 *
		 * Booking is resolved only from verified Stripe session metadata.
		 *
		 * @param object $session Session.
		 *
		 * @return void
		 */
		private function handle_checkout_completed(
			$session
		) {

			$booking_id = $this->get_booking_id_from_metadata( $session );

			if ( ! $booking_id ) {
				return;
			}

			// Refund lock always wins over a replayed checkout.session.completed.
			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_fully_refund_locked( $booking_id )
			) {
				Zeventra_EB_Booking_Payment::maybe_restore_full_refund_state( $booking_id );
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_refund_locked( $booking_id )
			) {
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_paid( $booking_id )
			) {
				return;
			}

			$session_id = isset( $session->id )
				? sanitize_text_field( (string) $session->id )
				: '';

			if ( '' === $session_id ) {
				return;
			}

			$stored_session_id = (string) get_post_meta(
				$booking_id,
				'_zozo_stripe_session_id',
				true
			);

			/*
			 * Session must already be bound to this booking at Checkout creation.
			 * Never accept a session that does not match stored association.
			 */
			if (
				'' === $stored_session_id ||
				! hash_equals( $stored_session_id, $session_id )
			) {
				return;
			}

			$payment_status = isset( $session->payment_status )
				? sanitize_text_field( (string) $session->payment_status )
				: '';

			if ( 'paid' !== $payment_status ) {
				return;
			}

			$stripe_amount = isset( $session->amount_total )
				? (int) $session->amount_total
				: 0;

			$stripe_currency = isset( $session->currency )
				? (string) $session->currency
				: '';

			if ( ! $this->amount_and_currency_match( $booking_id, $stripe_amount, $stripe_currency ) ) {
				return;
			}

			$transaction_id = isset( $session->payment_intent )
				? sanitize_text_field( (string) $session->payment_intent )
				: '';

			if ( '' === $transaction_id ) {
				return;
			}

			Zeventra_EB_Booking_Payment::mark_paid(
				$booking_id,
				$transaction_id
			);

			update_post_meta(
				$booking_id,
				'_zozo_stripe_payment_intent',
				$transaction_id
			);

			update_post_meta(
				$booking_id,
				'_zozo_stripe_payment_status',
				$payment_status
			);

			update_post_meta(
				$booking_id,
				'_zozo_payment_gateway',
				'stripe'
			);

			do_action(
				'zozo_stripe_checkout_completed',
				$booking_id,
				$session
			);
		}

		/**
		 * Payment Intent failed.
		 *
		 * @param object $intent Intent.
		 * @return void
		 */
		private function handle_payment_failed( $intent ) {

			$booking_id = $this->get_booking_id_from_metadata( $intent );

			if ( ! $booking_id ) {
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_paid( $booking_id )
			) {
				return;
			}

			$intent_id = isset( $intent->id )
				? sanitize_text_field( (string) $intent->id )
				: '';

			if ( '' !== $intent_id ) {
				$stored_intent = (string) get_post_meta(
					$booking_id,
					'_zozo_stripe_payment_intent',
					true
				);

				/*
				 * If an intent is already stored for this booking, it must match.
				 * Empty stored intent is allowed (failure can arrive before checkout.completed).
				 */
				if (
					'' !== $stored_intent &&
					! hash_equals( $stored_intent, $intent_id )
				) {
					return;
				}
			}

			update_post_meta(
				$booking_id,
				'_zozo_payment_status',
				'failed'
			);

			do_action(
				'zozo_stripe_payment_failed',
				$booking_id,
				$intent
			);
		}

		/**
		 * Payment intent succeeded.
		 *
		 * Resolves booking from PaymentIntent metadata (set via payment_intent_data
		 * at Checkout Session creation). Validates amount/currency and optional
		 * stored intent association before mark_paid().
		 *
		 * @param object $intent Intent.
		 *
		 * @return void
		 */
		private function handle_payment_intent(
			$intent
		) {

			$booking_id = $this->get_booking_id_from_metadata( $intent );

			/*
			 * Fallback for older sessions without PI metadata: resolve only via
			 * already-stored Stripe payment intent on the booking (set after
			 * checkout.session.completed or return). Never trust request params.
			 */
			if ( ! $booking_id && ! empty( $intent->id ) ) {
				$booking_id = $this->find_booking_by_payment_intent(
					sanitize_text_field( (string) $intent->id )
				);
			}

			if ( ! $booking_id ) {
				return;
			}

			// Refund lock always wins over a replayed payment_intent.succeeded.
			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_fully_refund_locked( $booking_id )
			) {
				Zeventra_EB_Booking_Payment::maybe_restore_full_refund_state( $booking_id );
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_refund_locked( $booking_id )
			) {
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_paid( $booking_id )
			) {
				return;
			}

			$intent_status = isset( $intent->status )
				? sanitize_text_field( (string) $intent->status )
				: '';

			if ( 'succeeded' !== $intent_status ) {
				return;
			}

			$intent_id = isset( $intent->id )
				? sanitize_text_field( (string) $intent->id )
				: '';

			if ( '' === $intent_id ) {
				return;
			}

			$stored_intent = (string) get_post_meta(
				$booking_id,
				'_zozo_stripe_payment_intent',
				true
			);

			$stored_session = (string) get_post_meta(
				$booking_id,
				'_zozo_stripe_session_id',
				true
			);

			/*
			 * Require an existing Stripe Checkout association for this booking.
			 * PI success alone without a prior session bind is rejected.
			 */
			if ( '' === $stored_session ) {
				return;
			}

			if (
				'' !== $stored_intent &&
				! hash_equals( $stored_intent, $intent_id )
			) {
				return;
			}

			$stripe_amount = isset( $intent->amount_received )
				? (int) $intent->amount_received
				: ( isset( $intent->amount ) ? (int) $intent->amount : 0 );

			$stripe_currency = isset( $intent->currency )
				? (string) $intent->currency
				: '';

			if ( ! $this->amount_and_currency_match( $booking_id, $stripe_amount, $stripe_currency ) ) {
				return;
			}

			Zeventra_EB_Booking_Payment::mark_paid(
				$booking_id,
				$intent_id
			);

			update_post_meta(
				$booking_id,
				'_zozo_stripe_payment_intent',
				$intent_id
			);

			update_post_meta(
				$booking_id,
				'_zozo_stripe_payment_status',
				'succeeded'
			);

			update_post_meta(
				$booking_id,
				'_zozo_payment_gateway',
				'stripe'
			);

			do_action(
				'zozo_stripe_payment_succeeded',
				$booking_id,
				$intent
			);
		}

		/**
		 * Find booking by stored Stripe PaymentIntent ID.
		 *
		 * @param string $payment_intent_id PaymentIntent ID.
		 * @return int
		 */
		private function find_booking_by_payment_intent( $payment_intent_id ) {

			$payment_intent_id = sanitize_text_field( (string) $payment_intent_id );

			if ( '' === $payment_intent_id ) {
				return 0;
			}

			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						'relation' => 'OR',
						array(
							'key'   => '_zozo_stripe_payment_intent',
							'value' => $payment_intent_id,
						),
						array(
							'key'   => '_zozo_transaction_id',
							'value' => $payment_intent_id,
						),
					),
				)
			);

			if ( empty( $bookings ) ) {
				return 0;
			}

			return absint( $bookings[0] );
		}

		/**
		 * Refund (charge.refunded).
		 *
		 * Uses Stripe charge.amount_refunded as the cumulative total so retries
		 * are idempotent. Individual refund IDs are recorded for duplicate
		 * action protection.
		 *
		 * @param object $charge Charge.
		 *
		 * @return void
		 */
		private function handle_refund(
			$charge
		) {

			$payment_intent_id = '';

			if ( isset( $charge->payment_intent ) ) {
				if ( is_object( $charge->payment_intent ) && isset( $charge->payment_intent->id ) ) {
					$payment_intent_id = sanitize_text_field( (string) $charge->payment_intent->id );
				} else {
					$payment_intent_id = sanitize_text_field( (string) $charge->payment_intent );
				}
			}

			$charge_id = isset( $charge->id )
				? sanitize_text_field( (string) $charge->id )
				: '';

			$booking_id = 0;

			if ( '' !== $payment_intent_id ) {
				$booking_id = $this->find_booking_by_payment_intent( $payment_intent_id );
			}

			if ( ! $booking_id && '' !== $charge_id ) {
				$booking_id = $this->find_booking_by_payment_intent( $charge_id );
			}

			if ( ! $booking_id ) {
				return;
			}

			$currency = ! empty( $charge->currency )
				? strtoupper( (string) $charge->currency )
				: (string) get_post_meta( $booking_id, '_zozo_payment_currency', true );

			if ( '' === $currency ) {
				$currency = 'USD';
			}

			$total_refunded_minor = isset( $charge->amount_refunded )
				? (int) $charge->amount_refunded
				: 0;

			$total_refunded = class_exists( 'Zeventra_EB_Stripe_Gateway' )
				? Zeventra_EB_Stripe_Gateway::from_stripe_amount( $total_refunded_minor, $currency )
				: round( $total_refunded_minor / 100, 2 );

			$refund_id = '';

			if (
				isset( $charge->refunds ) &&
				isset( $charge->refunds->data ) &&
				is_array( $charge->refunds->data ) &&
				! empty( $charge->refunds->data )
			) {
				$latest = $charge->refunds->data[0];
				if ( is_object( $latest ) && ! empty( $latest->id ) ) {
					$refund_id = sanitize_text_field( (string) $latest->id );
				}
			}

			$processed_before = class_exists( 'Zeventra_EB_Booking_Payment' )
				? Zeventra_EB_Booking_Payment::get_processed_stripe_refund_ids( $booking_id )
				: array();

			$already_processed = (
				'' !== $refund_id &&
				in_array( $refund_id, $processed_before, true )
			);

			if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
				Zeventra_EB_Booking_Payment::sync_refund_state(
					$booking_id,
					array(
						'total_refunded' => $total_refunded,
						'refund_id'      => $refund_id,
					)
				);
			}

			if ( ! $already_processed ) {
				do_action(
					'zozo_stripe_refund_processed',
					$booking_id,
					$charge
				);
			}
		}

		/**
		 * Canonical Stripe webhook URL for this site.
		 *
		 * Uses the WordPress home URL (supports subdirectory installs).
		 *
		 * @return string
		 */
		public static function get_webhook_url() {

			return home_url(
				'/api/stripe/webhook/'
			);
		}
	}

	new Zeventra_EB_Stripe_Webhook();
}
