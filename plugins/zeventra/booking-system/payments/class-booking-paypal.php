<?php
/**
 * PayPal Checkout Gateway (Orders API v2).
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_PayPal_Gateway' ) ) {

	/**
	 * PayPal one-time payment gateway.
	 */
	class Zeventra_EB_PayPal_Gateway extends Zeventra_EB_Booking_Gateway {

		/**
		 * Last user-safe error message.
		 *
		 * @var string
		 */
		private static $last_error = '';

		/**
		 * Last refund attempt result (no secrets).
		 *
		 * @var array{success:bool,status:string,refund_id:string,amount:float}
		 */
		private static $last_refund_result = array(
			'success'   => false,
			'status'    => '',
			'refund_id' => '',
			'amount'    => 0.0,
		);

		/**
		 * Client ID.
		 *
		 * @var string
		 */
		private $client_id = '';

		/**
		 * Client secret (server-only).
		 *
		 * @var string
		 */
		private $client_secret = '';

		/**
		 * Environment: sandbox|live.
		 *
		 * @var string
		 */
		private $environment = 'sandbox';

		/**
		 * Constructor.
		 */
		public function __construct() {

			$this->id    = 'paypal';
			$this->title = __( 'PayPal', 'zeventra' );

			$opts = get_option( 'zozo_eventcalendar', array() );

			$this->client_id = ! empty( $opts['paypal_client_id'] )
				? trim( (string) $opts['paypal_client_id'] )
				: '';

			$this->client_secret = ! empty( $opts['paypal_client_secret'] )
				? trim( (string) $opts['paypal_client_secret'] )
				: '';

			$env = ! empty( $opts['paypal_environment'] )
				? sanitize_key( (string) $opts['paypal_environment'] )
				: 'sandbox';

			$this->environment = ( 'live' === $env ) ? 'live' : 'sandbox';

			$this->enabled = (
				! empty( $opts['enable_paypal'] ) &&
				'' !== $this->client_id &&
				'' !== $this->client_secret
			);
		}

		/**
		 * Last user-safe error.
		 *
		 * @return string
		 */
		public static function get_last_error() {
			return (string) self::$last_error;
		}

		/**
		 * Last refund attempt summary (IDs/status only; no tokens).
		 *
		 * @return array{success:bool,status:string,refund_id:string,amount:float}
		 */
		public static function get_last_refund_result() {
			return self::$last_refund_result;
		}

		/**
		 * Set last error (never store secrets).
		 *
		 * @param string $message Message.
		 * @return void
		 */
		private static function set_last_error( $message ) {
			self::$last_error = sanitize_text_field( (string) $message );
		}

		/**
		 * Reset last refund result.
		 *
		 * @return void
		 */
		private static function reset_last_refund_result() {
			self::$last_refund_result = array(
				'success'   => false,
				'status'    => '',
				'refund_id' => '',
				'amount'    => 0.0,
			);
		}

		/**
		 * Resolve Captures API ID from booking meta values.
		 *
		 * Prefers `_zozo_paypal_capture_id`. Never uses the Orders API order ID.
		 * Falls back to `_zozo_transaction_id` only when it is non-empty and not
		 * equal to the stored order ID (mark_paid stores the capture there).
		 *
		 * @param string $paypal_capture_id Capture meta.
		 * @param string $transaction_id    Transaction meta.
		 * @param string $paypal_order_id   Order meta.
		 * @return string Capture ID or empty.
		 */
		public static function resolve_refund_capture_id( $paypal_capture_id, $transaction_id, $paypal_order_id ) {

			$capture = sanitize_text_field( (string) $paypal_capture_id );
			$txn     = sanitize_text_field( (string) $transaction_id );
			$order   = sanitize_text_field( (string) $paypal_order_id );

			if ( '' !== $capture ) {
				return $capture;
			}

			if ( '' !== $txn && $txn !== $order ) {
				return $txn;
			}

			return '';
		}

		/**
		 * Normalize a requested refund amount against remaining balance.
		 *
		 * @param float|null $requested Requested amount (null = remaining).
		 * @param float      $remaining Remaining refundable balance.
		 * @return float|false Amount to refund, or false if invalid.
		 */
		public static function normalize_refund_request_amount( $requested, $remaining ) {

			$remaining = round( max( 0, (float) $remaining ), 2 );

			if ( $remaining <= 0.009 ) {
				return false;
			}

			if ( null === $requested ) {
				return $remaining;
			}

			$requested = round( (float) $requested, 2 );

			if ( $requested <= 0.009 ) {
				return false;
			}

			if ( $requested > ( $remaining + 0.009 ) ) {
				return false;
			}

			return min( $requested, $remaining );
		}

		/**
		 * Interpret a PayPal Captures refund API response (no network).
		 *
		 * @param bool       $http_ok Whether HTTP status was 2xx.
		 * @param array|null $body    Decoded JSON body.
		 * @return array{completed:bool,status:string,refund_id:string,amount:float}
		 */
		public static function interpret_refund_api_result( $http_ok, $body ) {

			$result = array(
				'completed' => false,
				'status'    => '',
				'refund_id' => '',
				'amount'    => 0.0,
			);

			if ( ! $http_ok || ! is_array( $body ) ) {
				return $result;
			}

			$status = isset( $body['status'] )
				? strtoupper( sanitize_text_field( (string) $body['status'] ) )
				: '';

			$result['status'] = $status;

			if ( isset( $body['id'] ) ) {
				$result['refund_id'] = sanitize_text_field( (string) $body['id'] );
			}

			if ( isset( $body['amount']['value'] ) ) {
				$result['amount'] = round( max( 0, (float) $body['amount']['value'] ), 2 );
			}

			$result['completed'] = ( 'COMPLETED' === $status );

			return $result;
		}

		/**
		 * Build cumulative refunded total after one completed PayPal refund.
		 *
		 * @param float $previous_refunded Prior stored refund total.
		 * @param float $this_refund       Amount from this refund response.
		 * @param float $original          Original payment amount (cap).
		 * @return float
		 */
		public static function build_cumulative_refund_total( $previous_refunded, $this_refund, $original ) {

			$previous = round( max( 0, (float) $previous_refunded ), 2 );
			$this_amt = round( max( 0, (float) $this_refund ), 2 );
			$original = round( max( 0, (float) $original ), 2 );
			$total    = round( $previous + $this_amt, 2 );

			if ( $original > 0 && $total > $original ) {
				$total = $original;
			}

			return $total;
		}

		/**
		 * API base URL for the configured environment.
		 *
		 * @param string|null $environment Optional override: sandbox|live.
		 * @return string
		 */
		public static function get_api_base( $environment = null ) {

			$env = null !== $environment
				? sanitize_key( (string) $environment )
				: '';

			if ( '' === $env ) {
				$opts = get_option( 'zozo_eventcalendar', array() );
				$env  = ! empty( $opts['paypal_environment'] )
					? sanitize_key( (string) $opts['paypal_environment'] )
					: 'sandbox';
			}

			return ( 'live' === $env )
				? 'https://api-m.paypal.com'
				: 'https://api-m.sandbox.paypal.com';
		}

		/**
		 * Currencies that use zero decimal places in PayPal amounts.
		 *
		 * @return string[]
		 */
		public static function get_zero_decimal_currencies() {
			return array( 'HUF', 'JPY', 'TWD' );
		}

		/**
		 * Format amount for PayPal Orders API value string.
		 *
		 * @param float  $amount   Major units.
		 * @param string $currency ISO currency.
		 * @return string
		 */
		public static function format_amount( $amount, $currency ) {

			$amount   = (float) $amount;
			$currency = strtoupper( sanitize_text_field( (string) $currency ) );

			if ( $amount < 0 || '' === $currency ) {
				return '0';
			}

			if ( in_array( $currency, self::get_zero_decimal_currencies(), true ) ) {
				return (string) (int) round( $amount );
			}

			return number_format( $amount, 2, '.', '' );
		}

		/**
		 * Compare PayPal amount string to expected major-unit amount.
		 *
		 * @param string $paypal_value PayPal value string.
		 * @param float  $expected     Expected major units.
		 * @param string $currency     Currency.
		 * @return bool
		 */
		public static function amounts_match( $paypal_value, $expected, $currency ) {

			$formatted = self::format_amount( $expected, $currency );
			$got       = trim( (string) $paypal_value );

			if ( '' === $got || '' === $formatted ) {
				return false;
			}

			$epsilon = in_array(
				strtoupper( (string) $currency ),
				self::get_zero_decimal_currencies(),
				true
			) ? 0.5 : 0.009;

			return abs( (float) $got - (float) $formatted ) <= $epsilon;
		}

		/**
		 * Whether gateway settings are complete.
		 *
		 * @return bool
		 */
		public function is_configured() {
			return (
				'' !== $this->client_id &&
				'' !== $this->client_secret
			);
		}

		/**
		 * Public Client ID (safe for frontend SDK if ever needed).
		 *
		 * @return string
		 */
		public function get_client_id() {
			return $this->client_id;
		}

		/**
		 * Environment.
		 *
		 * @return string
		 */
		public function get_environment() {
			return $this->environment;
		}

		/**
		 * Obtain OAuth2 access token (cached).
		 *
		 * @return string|false
		 */
		public function get_access_token() {

			if ( ! $this->is_configured() ) {
				return false;
			}

			$cache_key = 'zozo_eb_pp_tok_' . md5( $this->client_id . '|' . $this->environment );
			$cached    = get_transient( $cache_key );

			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}

			$url = trailingslashit( self::get_api_base( $this->environment ) ) . 'v1/oauth2/token';

			$response = wp_remote_post(
				$url,
				array(
					'timeout' => 30,
					'headers' => array(
						'Accept'        => 'application/json',
						'Authorization' => 'Basic ' . base64_encode( $this->client_id . ':' . $this->client_secret ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PayPal Basic auth.
					),
					'body'    => array(
						'grant_type' => 'client_credentials',
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return false;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

			if ( 200 !== $code || empty( $body['access_token'] ) ) {
				return false;
			}

			$token   = sanitize_text_field( (string) $body['access_token'] );
			$expires = isset( $body['expires_in'] ) ? absint( $body['expires_in'] ) : 300;
			$expires = max( 60, min( $expires - 60, 32000 ) );

			set_transient( $cache_key, $token, $expires );

			return $token;
		}

		/**
		 * Perform authenticated PayPal API request.
		 *
		 * @param string     $method   HTTP method.
		 * @param string     $path     Path starting with /.
		 * @param array|null $body     JSON body.
		 * @param array      $headers  Extra headers.
		 * @return array{ok:bool,code:int,body:array|null,raw:string}
		 */
		public function api_request( $method, $path, $body = null, $headers = array() ) {

			$result = array(
				'ok'   => false,
				'code' => 0,
				'body' => null,
				'raw'  => '',
			);

			$token = $this->get_access_token();
			if ( ! $token ) {
				return $result;
			}

			$url = untrailingslashit( self::get_api_base( $this->environment ) ) . $path;

			$req_headers = array_merge(
				array(
					'Accept'        => 'application/json',
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $token,
				),
				$headers
			);

			$args = array(
				'method'  => strtoupper( (string) $method ),
				'timeout' => 45,
				'headers' => $req_headers,
			);

			if ( null !== $body ) {
				$args['body'] = wp_json_encode( $body );
			}

			$response = wp_remote_request( $url, $args );

			if ( is_wp_error( $response ) ) {
				return $result;
			}

			$result['code'] = (int) wp_remote_retrieve_response_code( $response );
			$result['raw']  = (string) wp_remote_retrieve_body( $response );
			$decoded        = json_decode( $result['raw'], true );
			$result['body'] = is_array( $decoded ) ? $decoded : null;
			$result['ok']   = ( $result['code'] >= 200 && $result['code'] < 300 );

			return $result;
		}

		/**
		 * Build return URL after PayPal approval.
		 *
		 * Uses booking_token (not token) because PayPal appends token=ORDER_ID.
		 *
		 * @param int    $success_page_id Success page.
		 * @param int    $booking_id      Booking.
		 * @param string $access_token    Booking access token.
		 * @return string
		 */
		private function get_return_url( $success_page_id, $booking_id, $access_token ) {

			$success_page_id = absint( $success_page_id );
			$booking_id      = absint( $booking_id );

			$success_base = $success_page_id
				? get_permalink( $success_page_id )
				: home_url( '/' );

			if ( ! $success_base || ! wp_http_validate_url( $success_base ) ) {
				$success_base = home_url( '/' );
			}

			return add_query_arg(
				array(
					'zozo_event_payment' => 'success',
					'booking_id'         => $booking_id,
					'gateway'            => 'paypal',
					'booking_token'      => $access_token,
				),
				$success_base
			);
		}

		/**
		 * Cancel / abandon return URL (payment page).
		 *
		 * @param int    $booking_id   Booking.
		 * @param string $access_token Token.
		 * @return string
		 */
		private function get_cancel_url( $booking_id, $access_token ) {

			$booking_id = absint( $booking_id );

			$payment_page_id = class_exists( 'Zeventra_EB_Booking_Pages' )
				? Zeventra_EB_Booking_Pages::get_payment_page_id()
				: 0;

			$base = $payment_page_id
				? get_permalink( $payment_page_id )
				: home_url( '/' );

			if ( ! $base ) {
				$base = home_url( '/' );
			}

			return add_query_arg(
				array(
					'booking_id'         => $booking_id,
					'token'              => $access_token,
					'zozo_payment_error' => '1',
				),
				$base
			);
		}

		/**
		 * Find success page with zozo_payment_success shortcode.
		 *
		 * @return int
		 */
		private function find_success_page_id() {

			if ( class_exists( 'Zeventra_EB_Booking_Pages' ) ) {
				return Zeventra_EB_Booking_Pages::get_success_page_id();
			}

			return 0;
		}

		/**
		 * Create PayPal order and return buyer approval URL.
		 *
		 * @param int $booking_id Booking ID.
		 * @return string|false
		 */
		public function process_payment( $booking_id ) {

			self::$last_error = '';
			$booking_id       = absint( $booking_id );

			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				self::set_last_error( __( 'Invalid booking.', 'zeventra' ) );
				return false;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_paid( $booking_id )
			) {
				self::set_last_error( __( 'This booking is already paid.', 'zeventra' ) );
				return false;
			}

			if ( ! $this->is_configured() ) {
				self::set_last_error(
					__( 'PayPal is not configured. Please contact the site administrator.', 'zeventra' )
				);
				return false;
			}

			if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
				Zeventra_EB_Booking_Payment::sync_authoritative_amount( $booking_id );
			}

			$amount = class_exists( 'Zeventra_EB_Booking_Payment' )
				? Zeventra_EB_Booking_Payment::get_amount( $booking_id )
				: (float) get_post_meta( $booking_id, '_zozo_payment_amount', true );

			if ( $amount <= 0 ) {
				self::set_last_error( __( 'Invalid payment amount for this booking.', 'zeventra' ) );
				return false;
			}

			$currency = strtoupper(
				sanitize_text_field(
					(string) get_post_meta( $booking_id, '_zozo_payment_currency', true )
				)
			);

			if ( '' === $currency ) {
				$currency = 'USD';
			}

			$event_id   = absint( get_post_meta( $booking_id, '_zozo_event_id', true ) );
			$event_name = function_exists( 'zozo_eb_get_plain_post_title' )
				? zozo_eb_get_plain_post_title( $event_id )
				: '';

			if ( empty( $event_name ) ) {
				$event_name = __( 'Event Ticket', 'zeventra' );
			}

			$access_token    = (string) get_post_meta( $booking_id, '_zozo_booking_access_token', true );
			$success_page_id = $this->find_success_page_id();
			$return_url      = $this->get_return_url( $success_page_id, $booking_id, $access_token );
			$cancel_url      = $this->get_cancel_url( $booking_id, $access_token );

			$value = self::format_amount( $amount, $currency );

			$idempotency_key = 'zozo-pp-create-' . $booking_id . '-' . md5( $value . '|' . $currency );

			$payload = array(
				'intent'         => 'CAPTURE',
				'purchase_units' => array(
					array(
						'reference_id' => 'booking_' . $booking_id,
						'custom_id'    => (string) $booking_id,
						'description'  => wp_strip_all_tags( $event_name ),
						'amount'       => array(
							'currency_code' => $currency,
							'value'         => $value,
						),
					),
				),
				'application_context' => array(
					'return_url'          => $return_url,
					'cancel_url'          => $cancel_url,
					'user_action'         => 'PAY_NOW',
					'shipping_preference' => 'NO_SHIPPING',
				),
			);

			$response = $this->api_request(
				'POST',
				'/v2/checkout/orders',
				$payload,
				array(
					'PayPal-Request-Id' => $idempotency_key,
				)
			);

			if ( ! $response['ok'] || empty( $response['body']['id'] ) ) {
				self::set_last_error(
					__( 'Unable to start PayPal checkout. Please try again.', 'zeventra' )
				);
				return false;
			}

			$order_id = sanitize_text_field( (string) $response['body']['id'] );

			update_post_meta( $booking_id, '_zozo_paypal_order_id', $order_id );
			update_post_meta( $booking_id, '_zozo_paypal_environment', $this->environment );
			update_post_meta( $booking_id, '_zozo_payment_gateway', 'paypal' );

			$approve_url = '';
			if ( ! empty( $response['body']['links'] ) && is_array( $response['body']['links'] ) ) {
				foreach ( $response['body']['links'] as $link ) {
					if (
						is_array( $link ) &&
						isset( $link['rel'], $link['href'] ) &&
						'approve' === $link['rel']
					) {
						$approve_url = esc_url_raw( (string) $link['href'] );
						break;
					}
				}
			}

			if ( '' === $approve_url ) {
				self::set_last_error(
					__( 'PayPal did not return a checkout URL. Please try again.', 'zeventra' )
				);
				return false;
			}

			return $approve_url;
		}

		/**
		 * Capture an approved PayPal order and validate amount/currency/booking.
		 *
		 * @param int    $booking_id Booking ID.
		 * @param string $order_id   PayPal order ID.
		 * @return array{success:bool,capture_id:string,error:string}
		 */
		public function capture_and_verify( $booking_id, $order_id ) {

			$result = array(
				'success'    => false,
				'capture_id' => '',
				'error'      => '',
			);

			$booking_id = absint( $booking_id );
			$order_id   = sanitize_text_field( (string) $order_id );

			if ( ! $booking_id || '' === $order_id ) {
				$result['error'] = __( 'Invalid PayPal capture request.', 'zeventra' );
				return $result;
			}

			if (
				class_exists( 'Zeventra_EB_Booking_Payment' ) &&
				Zeventra_EB_Booking_Payment::is_paid( $booking_id )
			) {
				$result['success']    = true;
				$result['capture_id'] = (string) get_post_meta( $booking_id, '_zozo_transaction_id', true );
				return $result;
			}

			$stored_order = (string) get_post_meta( $booking_id, '_zozo_paypal_order_id', true );
			if ( '' !== $stored_order && ! hash_equals( $stored_order, $order_id ) ) {
				$result['error'] = __( 'PayPal order does not match this booking.', 'zeventra' );
				return $result;
			}

			$idempotency_key = 'zozo-pp-cap-' . $booking_id . '-' . $order_id;

			$response = $this->api_request(
				'POST',
				'/v2/checkout/orders/' . rawurlencode( $order_id ) . '/capture',
				new \stdClass(),
				array(
					'PayPal-Request-Id' => $idempotency_key,
				)
			);

			/*
			 * 422 ORDER_ALREADY_CAPTURED — treat as success path via GET order.
			 */
			if ( ! $response['ok'] ) {
				$order_get = $this->api_request( 'GET', '/v2/checkout/orders/' . rawurlencode( $order_id ) );
				if ( $order_get['ok'] && is_array( $order_get['body'] ) ) {
					$response = $order_get;
				} else {
					$result['error'] = __( 'PayPal capture failed. Please try again.', 'zeventra' );
					return $result;
				}
			}

			$order = is_array( $response['body'] ) ? $response['body'] : array();

			$verified = $this->verify_order_payload( $booking_id, $order );
			if ( empty( $verified['success'] ) ) {
				$result['error'] = ! empty( $verified['error'] )
					? $verified['error']
					: __( 'PayPal payment could not be verified.', 'zeventra' );
				return $result;
			}

			$result['success']    = true;
			$result['capture_id'] = $verified['capture_id'];

			return $result;
		}

		/**
		 * Verify a PayPal order/capture payload against booking meta.
		 *
		 * @param int   $booking_id Booking.
		 * @param array $order      Decoded order.
		 * @return array{success:bool,capture_id:string,error:string}
		 */
		public function verify_order_payload( $booking_id, $order ) {

			$out = array(
				'success'    => false,
				'capture_id' => '',
				'error'      => '',
			);

			$booking_id = absint( $booking_id );
			if ( ! $booking_id || ! is_array( $order ) ) {
				$out['error'] = __( 'Invalid PayPal order data.', 'zeventra' );
				return $out;
			}

			$status = isset( $order['status'] ) ? strtoupper( (string) $order['status'] ) : '';
			// Only a completed capture may mark the booking paid (not APPROVED alone).
			if ( 'COMPLETED' !== $status ) {
				$out['error'] = __( 'PayPal payment is not completed.', 'zeventra' );
				return $out;
			}

			$units = isset( $order['purchase_units'] ) && is_array( $order['purchase_units'] )
				? $order['purchase_units']
				: array();

			if ( empty( $units[0] ) || ! is_array( $units[0] ) ) {
				$out['error'] = __( 'PayPal order is missing purchase data.', 'zeventra' );
				return $out;
			}

			$unit = $units[0];

			$custom_id = isset( $unit['custom_id'] ) ? absint( $unit['custom_id'] ) : 0;
			if ( $custom_id && (int) $custom_id !== (int) $booking_id ) {
				$out['error'] = __( 'PayPal order booking mismatch.', 'zeventra' );
				return $out;
			}

			$ref = isset( $unit['reference_id'] ) ? (string) $unit['reference_id'] : '';
			if ( '' !== $ref && 'booking_' . $booking_id !== $ref && ! $custom_id ) {
				$out['error'] = __( 'PayPal order booking mismatch.', 'zeventra' );
				return $out;
			}

			$captures = array();
			if (
				isset( $unit['payments']['captures'] ) &&
				is_array( $unit['payments']['captures'] )
			) {
				$captures = $unit['payments']['captures'];
			}

			$capture    = ! empty( $captures[0] ) && is_array( $captures[0] ) ? $captures[0] : array();
			$cap_status = isset( $capture['status'] ) ? strtoupper( (string) $capture['status'] ) : '';

			if ( empty( $capture ) || 'COMPLETED' !== $cap_status ) {
				$out['error'] = __( 'PayPal capture is not completed.', 'zeventra' );
				return $out;
			}

			$cap_amount   = isset( $capture['amount']['value'] ) ? (string) $capture['amount']['value'] : '';
			$cap_currency = isset( $capture['amount']['currency_code'] )
				? strtoupper( (string) $capture['amount']['currency_code'] )
				: '';

			$expected_currency = strtoupper(
				(string) get_post_meta( $booking_id, '_zozo_payment_currency', true )
			);
			if ( '' === $expected_currency ) {
				$expected_currency = 'USD';
			}

			if ( '' === $cap_currency || $cap_currency !== $expected_currency ) {
				$out['error'] = __( 'PayPal currency mismatch.', 'zeventra' );
				return $out;
			}

			$expected_amount = class_exists( 'Zeventra_EB_Booking_Payment' )
				? Zeventra_EB_Booking_Payment::get_amount( $booking_id )
				: (float) get_post_meta( $booking_id, '_zozo_payment_amount', true );

			if ( ! self::amounts_match( $cap_amount, $expected_amount, $expected_currency ) ) {
				$out['error'] = __( 'PayPal amount mismatch.', 'zeventra' );
				return $out;
			}

			$out['success']    = true;
			$out['capture_id'] = isset( $capture['id'] )
				? sanitize_text_field( (string) $capture['id'] )
				: sanitize_text_field( (string) ( $order['id'] ?? '' ) );

			return $out;
		}

		/**
		 * Verify payment status locally.
		 *
		 * @param int $booking_id Booking.
		 * @return bool
		 */
		public function verify_payment( $booking_id ) {

			$status = get_post_meta( $booking_id, '_zozo_payment_status', true );

			return ( 'paid' === $status );
		}

		/**
		 * Refund via PayPal Captures API when a capture ID is stored.
		 *
		 * On COMPLETED only: syncs local refund state (partial or full).
		 * PENDING / FAILED / malformed / non-2xx do not mark completed refunds.
		 *
		 * @param int        $booking_id Booking.
		 * @param float|null $amount     Optional partial amount (null = remaining).
		 * @return bool True only when PayPal status is COMPLETED and local sync ran.
		 */
		public function refund_payment( $booking_id, $amount = null ) {

			self::$last_error = '';
			self::reset_last_refund_result();
			$booking_id = absint( $booking_id );

			if ( ! $booking_id || 'zozo_booking' !== get_post_type( $booking_id ) ) {
				self::set_last_error( __( 'Invalid booking.', 'zeventra' ) );
				return false;
			}

			$payment_method = sanitize_key(
				(string) get_post_meta( $booking_id, '_zozo_payment_method', true )
			);

			if ( 'paypal' !== $payment_method ) {
				self::set_last_error(
					__( 'This booking was not paid with PayPal.', 'zeventra' )
				);
				return false;
			}

			if ( ! $this->is_configured() || ! $this->is_enabled() ) {
				self::set_last_error( __( 'PayPal is not configured.', 'zeventra' ) );
				return false;
			}

			if ( ! class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
				self::set_last_error( __( 'Payment system unavailable.', 'zeventra' ) );
				return false;
			}

			$local_status = Zeventra_EB_Booking_Payment::get_status( $booking_id );

			if ( 'refunded' === $local_status ) {
				self::set_last_error(
					__( 'Payment has already been fully refunded.', 'zeventra' )
				);
				return false;
			}

			$remaining = Zeventra_EB_Booking_Payment::get_net_paid_amount( $booking_id );
			$refund_amount = self::normalize_refund_request_amount( $amount, $remaining );

			if ( false === $refund_amount ) {
				self::set_last_error(
					__( 'No remaining refundable amount for this payment.', 'zeventra' )
				);
				return false;
			}

			$capture_id = self::resolve_refund_capture_id(
				(string) get_post_meta( $booking_id, '_zozo_paypal_capture_id', true ),
				(string) get_post_meta( $booking_id, '_zozo_transaction_id', true ),
				(string) get_post_meta( $booking_id, '_zozo_paypal_order_id', true )
			);

			if ( '' === $capture_id ) {
				self::set_last_error(
					__( 'No PayPal capture identifier is stored for this booking.', 'zeventra' )
				);
				return false;
			}

			$currency = strtoupper(
				sanitize_text_field(
					(string) get_post_meta( $booking_id, '_zozo_payment_currency', true )
				)
			);
			if ( '' === $currency ) {
				$currency = 'USD';
			}

			$formatted_amount = self::format_amount( $refund_amount, $currency );
			if ( '' === $formatted_amount || (float) $formatted_amount <= 0 ) {
				self::set_last_error(
					__( 'Invalid refund amount for this currency.', 'zeventra' )
				);
				return false;
			}

			/*
			 * Short lock reduces double-submit races. PayPal-Request-Id remains
			 * the gateway-side idempotency key for identical capture+amount.
			 */
			$lock_key = 'zozo_pp_ref_lock_' . $booking_id;
			if ( false !== get_transient( $lock_key ) ) {
				self::set_last_error(
					__( 'A PayPal refund is already in progress for this booking.', 'zeventra' )
				);
				return false;
			}
			set_transient( $lock_key, 1, 2 * MINUTE_IN_SECONDS );

			$body = array(
				'amount' => array(
					'value'         => $formatted_amount,
					'currency_code' => $currency,
				),
			);

			$request_id = 'zozo-pp-ref-' . $booking_id . '-' . md5( $capture_id . '|' . $formatted_amount . '|' . $currency );

			$response = $this->api_request(
				'POST',
				'/v2/payments/captures/' . rawurlencode( $capture_id ) . '/refund',
				$body,
				array(
					'PayPal-Request-Id' => $request_id,
				)
			);

			$parsed = self::interpret_refund_api_result(
				! empty( $response['ok'] ),
				isset( $response['body'] ) ? $response['body'] : null
			);

			self::$last_refund_result = array(
				'success'   => false,
				'status'    => $parsed['status'],
				'refund_id' => $parsed['refund_id'],
				'amount'    => $parsed['amount'] > 0 ? $parsed['amount'] : $refund_amount,
			);

			if ( ! $parsed['completed'] ) {
				delete_transient( $lock_key );

				if ( 'PENDING' === $parsed['status'] ) {
					self::set_last_error(
						__(
							'PayPal refund is pending. The booking was not marked as refunded yet.',
							'zeventra'
						)
					);
				} elseif ( 'FAILED' === $parsed['status'] ) {
					self::set_last_error(
						__(
							'PayPal refund failed. The booking was not marked as refunded.',
							'zeventra'
						)
					);
				} else {
					self::set_last_error(
						__(
							'PayPal refund request failed. The booking was not marked as refunded.',
							'zeventra'
						)
					);
				}

				return false;
			}

			/*
			 * Response amount should match the refunded slice. Prefer PayPal's
			 * reported amount; fall back to the requested amount. Cap via
			 * previous + this so webhook-reported totals are not double-added
			 * when the same refund_id is later replayed (sync_refund_state
			 * idempotency uses refund_id).
			 */
			$this_refund = $parsed['amount'] > 0.009 ? $parsed['amount'] : $refund_amount;

			if ( isset( $response['body']['amount']['currency_code'] ) ) {
				$response_currency = strtoupper(
					sanitize_text_field( (string) $response['body']['amount']['currency_code'] )
				);
				if ( '' !== $response_currency && $response_currency !== $currency ) {
					delete_transient( $lock_key );
					self::set_last_error(
						__(
							'PayPal refund currency did not match this booking. The booking was not marked as refunded.',
							'zeventra'
						)
					);
					return false;
				}
			}

			$previous = Zeventra_EB_Booking_Payment::get_refunded_amount( $booking_id );
			$original = Zeventra_EB_Booking_Payment::get_original_payment_amount( $booking_id );
			$total    = self::build_cumulative_refund_total( $previous, $this_refund, $original );

			Zeventra_EB_Booking_Payment::sync_refund_state(
				$booking_id,
				array(
					'total_refunded' => $total,
					'refund_id'      => $parsed['refund_id'],
				)
			);

			self::$last_refund_result['success'] = true;
			self::$last_refund_result['amount']  = $this_refund;

			delete_transient( $lock_key );

			return true;
		}
	}

	new Zeventra_EB_PayPal_Gateway();
}
