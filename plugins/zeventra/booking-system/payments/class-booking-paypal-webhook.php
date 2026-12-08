<?php
/**
 * PayPal Webhook Handler
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_PayPal_Webhook' ) ) {

	/**
	 * Verifies and processes PayPal webhooks.
	 */
	class Zeventra_EB_PayPal_Webhook {

		/**
		 * Rewrite rule version.
		 *
		 * @var string
		 */
		const REWRITE_VERSION = 'api-paypal-webhook-1';

		/**
		 * Webhook ID from PayPal dashboard.
		 *
		 * @var string
		 */
		private $webhook_id = '';

		/**
		 * Constructor.
		 */
		public function __construct() {

			$opts = get_option( 'zozo_eventcalendar', array() );

			$this->webhook_id = ! empty( $opts['paypal_webhook_id'] )
				? trim( (string) $opts['paypal_webhook_id'] )
				: '';

			add_action( 'init', array( $this, 'register_endpoint' ) );
			add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 20 );
			add_action( 'template_redirect', array( $this, 'maybe_process_webhook' ) );
		}

		/**
		 * Canonical webhook URL.
		 *
		 * @return string
		 */
		public static function get_webhook_url() {
			return home_url( '/api/paypal/webhook/' );
		}

		/**
		 * Register rewrite.
		 *
		 * @return void
		 */
		public function register_endpoint() {

			add_rewrite_rule(
				'^api/paypal/webhook/?$',
				'index.php?zozo_paypal_webhook=1',
				'top'
			);

			add_rewrite_tag( '%zozo_paypal_webhook%', '([^&]+)' );
		}

		/**
		 * Flush rewrite once after endpoint changes.
		 *
		 * @return void
		 */
		public function maybe_flush_rewrite_rules() {

			$stored = (string) get_option( 'zozo_eb_paypal_webhook_rewrite_version', '' );

			if ( self::REWRITE_VERSION === $stored ) {
				return;
			}

			$this->register_endpoint();
			flush_rewrite_rules( false );

			update_option(
				'zozo_eb_paypal_webhook_rewrite_version',
				self::REWRITE_VERSION,
				false
			);
		}

		/**
		 * Process webhook request.
		 *
		 * @return void
		 */
		public function maybe_process_webhook() {

			if ( ! get_query_var( 'zozo_paypal_webhook' ) ) {
				return;
			}

			$this->handle_webhook();
			exit;
		}

		/**
		 * Handle webhook body.
		 *
		 * @return void
		 */
		private function handle_webhook() {

			if ( empty( $this->webhook_id ) ) {
				status_header( 500 );
				wp_die( esc_html__( 'PayPal webhook ID is not configured.', 'zeventra' ) );
			}

			$payload = file_get_contents( 'php://input' );

			if ( false === $payload || '' === trim( (string) $payload ) ) {
				status_header( 400 );
				wp_die( esc_html__( 'Empty webhook payload.', 'zeventra' ) );
			}

			$headers = array(
				'transmission_id'   => isset( $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] )
					? sanitize_text_field( wp_unslash( $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ) )
					: '',
				'transmission_time' => isset( $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] )
					? sanitize_text_field( wp_unslash( $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] ) )
					: '',
				'cert_url'          => isset( $_SERVER['HTTP_PAYPAL_CERT_URL'] )
					? esc_url_raw( wp_unslash( $_SERVER['HTTP_PAYPAL_CERT_URL'] ) )
					: '',
				'auth_algo'         => isset( $_SERVER['HTTP_PAYPAL_AUTH_ALGO'] )
					? sanitize_text_field( wp_unslash( $_SERVER['HTTP_PAYPAL_AUTH_ALGO'] ) )
					: '',
				'transmission_sig'  => isset( $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] )
					? sanitize_text_field( wp_unslash( $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ) )
					: '',
			);

			foreach ( $headers as $value ) {
				if ( '' === $value ) {
					status_header( 400 );
					wp_die( esc_html__( 'Missing PayPal webhook signature headers.', 'zeventra' ) );
				}
			}

			if ( ! $this->verify_signature( $headers, $payload ) ) {
				status_header( 400 );
				wp_die( esc_html__( 'Invalid PayPal webhook signature.', 'zeventra' ) );
			}

			$event = json_decode( $payload, true );

			if ( ! is_array( $event ) || empty( $event['event_type'] ) || empty( $event['id'] ) ) {
				status_header( 400 );
				wp_die( esc_html__( 'Invalid PayPal webhook payload.', 'zeventra' ) );
			}

			$event_id = sanitize_text_field( (string) $event['id'] );

			if ( $this->is_event_processed( $event_id ) ) {
				status_header( 200 );
				echo 'OK';
				exit;
			}

			$event_type = sanitize_text_field( (string) $event['event_type'] );

			switch ( $event_type ) {

				case 'CHECKOUT.ORDER.APPROVED':
				case 'PAYMENT.CAPTURE.COMPLETED':
					$this->handle_capture_completed( $event );
					break;

				case 'PAYMENT.CAPTURE.DENIED':
				case 'PAYMENT.CAPTURE.DECLINED':
					$this->handle_capture_denied( $event );
					break;

				case 'PAYMENT.CAPTURE.REFUNDED':
					$this->handle_capture_refunded( $event );
					break;

				default:
					// Unsupported — acknowledge to stop retries.
					break;
			}

			$this->mark_event_processed( $event_id );

			status_header( 200 );
			echo 'OK';
			exit;
		}

		/**
		 * Verify webhook signature with PayPal API.
		 *
		 * @param array  $headers Normalized headers.
		 * @param string $payload Raw body.
		 * @return bool
		 */
		private function verify_signature( $headers, $payload ) {

			if ( ! class_exists( 'Zeventra_EB_PayPal_Gateway' ) ) {
				return false;
			}

			$gateway = new Zeventra_EB_PayPal_Gateway();

			$webhook_event = json_decode( $payload, true );
			if ( ! is_array( $webhook_event ) ) {
				return false;
			}

			$body = array(
				'transmission_id'   => $headers['transmission_id'],
				'transmission_time' => $headers['transmission_time'],
				'cert_url'          => $headers['cert_url'],
				'auth_algo'         => $headers['auth_algo'],
				'transmission_sig'  => $headers['transmission_sig'],
				'webhook_id'        => $this->webhook_id,
				'webhook_event'     => $webhook_event,
			);

			$response = $gateway->api_request(
				'POST',
				'/v1/notifications/verify-webhook-signature',
				$body
			);

			if ( ! $response['ok'] || empty( $response['body']['verification_status'] ) ) {
				return false;
			}

			return ( 'SUCCESS' === strtoupper( (string) $response['body']['verification_status'] ) );
		}

		/**
		 * Whether event ID was already handled.
		 *
		 * @param string $event_id Event ID.
		 * @return bool
		 */
		private function is_event_processed( $event_id ) {

			$event_id = sanitize_text_field( (string) $event_id );
			if ( '' === $event_id ) {
				return false;
			}

			$processed = get_option( 'zozo_eb_paypal_webhook_events', array() );
			if ( ! is_array( $processed ) ) {
				$processed = array();
			}

			return isset( $processed[ $event_id ] );
		}

		/**
		 * Mark event processed (keep last 200 IDs).
		 *
		 * @param string $event_id Event ID.
		 * @return void
		 */
		private function mark_event_processed( $event_id ) {

			$event_id = sanitize_text_field( (string) $event_id );
			if ( '' === $event_id ) {
				return;
			}

			$processed = get_option( 'zozo_eb_paypal_webhook_events', array() );
			if ( ! is_array( $processed ) ) {
				$processed = array();
			}

			$processed[ $event_id ] = time();

			if ( count( $processed ) > 200 ) {
				asort( $processed );
				$processed = array_slice( $processed, -200, null, true );
			}

			update_option( 'zozo_eb_paypal_webhook_events', $processed, false );
		}

		/**
		 * Resolve booking from capture/order resource.
		 *
		 * @param array $resource Resource.
		 * @return int
		 */
		private function resolve_booking_id( $resource ) {

			if ( ! is_array( $resource ) ) {
				return 0;
			}

			if ( ! empty( $resource['custom_id'] ) ) {
				$booking_id = absint( $resource['custom_id'] );
				if ( $booking_id && 'zozo_booking' === get_post_type( $booking_id ) ) {
					return $booking_id;
				}
			}

			$order_id = '';
			if ( ! empty( $resource['id'] ) && 0 === strpos( (string) $resource['id'], 'ORDER' ) ) {
				$order_id = sanitize_text_field( (string) $resource['id'] );
			}

			if ( '' === $order_id && ! empty( $resource['supplementary_data']['related_ids']['order_id'] ) ) {
				$order_id = sanitize_text_field(
					(string) $resource['supplementary_data']['related_ids']['order_id']
				);
			}

			// Capture resources often use CAPTURE- ids; look up by stored order/capture.
			$capture_id = isset( $resource['id'] )
				? sanitize_text_field( (string) $resource['id'] )
				: '';

			if ( '' !== $order_id ) {
				$found = get_posts(
					array(
						'post_type'      => 'zozo_booking',
						'post_status'    => 'any',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'meta_key'       => '_zozo_paypal_order_id',
						'meta_value'     => $order_id,
					)
				);
				if ( ! empty( $found[0] ) ) {
					return absint( $found[0] );
				}
			}

			if ( '' !== $capture_id ) {
				$found = get_posts(
					array(
						'post_type'      => 'zozo_booking',
						'post_status'    => 'any',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'meta_query'     => array(
							'relation' => 'OR',
							array(
								'key'   => '_zozo_paypal_capture_id',
								'value' => $capture_id,
							),
							array(
								'key'   => '_zozo_transaction_id',
								'value' => $capture_id,
							),
						),
					)
				);
				if ( ! empty( $found[0] ) ) {
					return absint( $found[0] );
				}
			}

			return 0;
		}

		/**
		 * Handle completed capture / approved order.
		 *
		 * @param array $event Event.
		 * @return void
		 */
		private function handle_capture_completed( $event ) {

			$resource = isset( $event['resource'] ) && is_array( $event['resource'] )
				? $event['resource']
				: array();

			$booking_id = $this->resolve_booking_id( $resource );

			if ( ! $booking_id ) {
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_fully_refund_locked( $booking_id )
			) {
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_paid( $booking_id )
			) {
				return;
			}

			if ( ! class_exists( 'Zeventra_EB_PayPal_Gateway' ) ) {
				return;
			}

			$gateway  = new Zeventra_EB_PayPal_Gateway();
			$order_id = (string) get_post_meta( $booking_id, '_zozo_paypal_order_id', true );

			/*
			 * Prefer capturing/verifying via Orders API when we have an order id.
			 * For CAPTURE.COMPLETED the resource may already be the capture.
			 */
			if ( '' !== $order_id ) {
				$capture = $gateway->capture_and_verify( $booking_id, $order_id );
				if ( ! empty( $capture['success'] ) && ! empty( $capture['capture_id'] ) ) {
					update_post_meta( $booking_id, '_zozo_paypal_capture_id', $capture['capture_id'] );
					Zeventra_EB_Booking_Payment::mark_paid( $booking_id, $capture['capture_id'] );
					update_post_meta( $booking_id, '_zozo_payment_gateway', 'paypal' );
				}
				return;
			}

			// Fallback: verify capture resource fields directly.
			$status = isset( $resource['status'] ) ? strtoupper( (string) $resource['status'] ) : '';
			if ( 'COMPLETED' !== $status ) {
				return;
			}

			$cap_amount   = isset( $resource['amount']['value'] ) ? (string) $resource['amount']['value'] : '';
			$cap_currency = isset( $resource['amount']['currency_code'] )
				? strtoupper( (string) $resource['amount']['currency_code'] )
				: '';

			$expected_currency = strtoupper(
				(string) get_post_meta( $booking_id, '_zozo_payment_currency', true )
			);
			if ( '' === $expected_currency ) {
				$expected_currency = 'USD';
			}

			$expected_amount = Zeventra_EB_Booking_Payment::get_amount( $booking_id );

			if (
				$cap_currency !== $expected_currency ||
				! Zeventra_EB_PayPal_Gateway::amounts_match( $cap_amount, $expected_amount, $expected_currency )
			) {
				return;
			}

			$capture_id = isset( $resource['id'] )
				? sanitize_text_field( (string) $resource['id'] )
				: '';

			if ( '' === $capture_id ) {
				return;
			}

			update_post_meta( $booking_id, '_zozo_paypal_capture_id', $capture_id );
			Zeventra_EB_Booking_Payment::mark_paid( $booking_id, $capture_id );
			update_post_meta( $booking_id, '_zozo_payment_gateway', 'paypal' );
		}

		/**
		 * Denied / declined capture — leave booking unpaid.
		 *
		 * @param array $event Event.
		 * @return void
		 */
		private function handle_capture_denied( $event ) {

			$resource   = isset( $event['resource'] ) && is_array( $event['resource'] )
				? $event['resource']
				: array();
			$booking_id = $this->resolve_booking_id( $resource );

			if ( ! $booking_id ) {
				return;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_paid( $booking_id )
			) {
				return;
			}

			update_post_meta( $booking_id, '_zozo_payment_status', 'failed' );
		}

		/**
		 * Refund webhook → existing sync_refund_state.
		 *
		 * @param array $event Event.
		 * @return void
		 */
		private function handle_capture_refunded( $event ) {

			$resource = isset( $event['resource'] ) && is_array( $event['resource'] )
				? $event['resource']
				: array();

			$booking_id = $this->resolve_booking_id( $resource );

			if ( ! $booking_id && ! empty( $resource['id'] ) ) {
				// Refund resource: find via links or custom_id on nested.
				$booking_id = $this->resolve_booking_id( $resource );
			}

			if ( ! $booking_id || ! class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
				return;
			}

			$refund_amount = 0.0;
			if ( isset( $resource['amount']['value'] ) ) {
				$refund_amount = (float) $resource['amount']['value'];
			}

			$previous = (float) get_post_meta( $booking_id, '_zozo_refund_amount', true );
			$total    = round( $previous + max( 0, $refund_amount ), 2 );

			// Prefer seller_payable_breakdown gross if present as cumulative.
			if ( isset( $resource['seller_payable_breakdown']['total_refunded_amount']['value'] ) ) {
				$total = (float) $resource['seller_payable_breakdown']['total_refunded_amount']['value'];
			}

			$refund_id = isset( $resource['id'] )
				? sanitize_text_field( (string) $resource['id'] )
				: '';

			Zeventra_EB_Booking_Payment::sync_refund_state(
				$booking_id,
				array(
					'total_refunded' => $total,
					'refund_id'      => $refund_id,
				)
			);
		}
	}

	new Zeventra_EB_PayPal_Webhook();
}
