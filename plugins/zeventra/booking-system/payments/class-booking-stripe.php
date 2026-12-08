<?php
/**
 * Stripe Gateway
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Stripe_Gateway' ) ) {

	class Zeventra_EB_Stripe_Gateway extends Zeventra_EB_Booking_Gateway {

		/**
		 * Last user-safe initiation error (no credentials).
		 *
		 * @var string
		 */
		private static $last_error = '';

		/**
		 * Secret key.
		 *
		 * @var string
		 */
		private $secret_key = '';

		/**
		 * Publishable key.
		 *
		 * @var string
		 */
		private $publishable_key = '';

		/**
		 * Constructor.
		 */
		public function __construct() {

            $opts = get_option(
				'zozo_eventcalendar',
				array()
			);

			$this->secret_key = ! empty( $opts['stripe_secret_key'] )
				? trim( (string) $opts['stripe_secret_key'] )
				: '';

			$this->publishable_key = ! empty( $opts['stripe_publishable_key'] )
				? trim( (string) $opts['stripe_publishable_key'] )
				: '';

            $this->load_stripe_sdk();

        }

		/**
		 * Load SDK.
		 *
		 * @return void
		 */
		public function load_stripe_sdk() {

			$stripe_sdk =
				ZEVENTRA_PLUGIN_DIR .
				'booking-system/vendor/stripe/stripe-php-master/init.php';

			if ( file_exists( $stripe_sdk ) ) {
				require_once $stripe_sdk;
			}
		}

		/**
		 * Stripe zero-decimal currency codes.
		 *
		 * @see https://docs.stripe.com/currencies#zero-decimal
		 *
		 * @return string[]
		 */
		public static function get_zero_decimal_currencies() {

			return array(
				'BIF',
				'CLP',
				'DJF',
				'GNF',
				'JPY',
				'KMF',
				'KRW',
				'MGA',
				'PYG',
				'RWF',
				'UGX',
				'VND',
				'VUV',
				'XAF',
				'XOF',
				'XPF',
			);
		}

		/**
		 * Stripe three-decimal currency codes.
		 *
		 * Charged in thousandths; Stripe requires amounts divisible by 10.
		 *
		 * @see https://docs.stripe.com/currencies#three-decimal
		 *
		 * @return string[]
		 */
		public static function get_three_decimal_currencies() {

			return array(
				'BHD',
				'JOD',
				'KWD',
				'OMR',
				'TND',
			);
		}

		/**
		 * Whether a currency is a Stripe zero-decimal currency.
		 *
		 * @param string $currency Currency code.
		 * @return bool
		 */
		public static function is_zero_decimal_currency( $currency ) {

			$currency = strtoupper( sanitize_text_field( (string) $currency ) );

			return in_array(
				$currency,
				self::get_zero_decimal_currencies(),
				true
			);
		}

		/**
		 * Convert a major-unit booking amount to Stripe's smallest currency unit.
		 *
		 * @param float  $amount   Authoritative booking amount in major units.
		 * @param string $currency ISO currency code.
		 * @return int Smallest-unit amount for the Stripe API (0 on invalid input).
		 */
		public static function to_stripe_amount( $amount, $currency ) {

			$amount   = (float) $amount;
			$currency = strtoupper( sanitize_text_field( (string) $currency ) );

			if ( $amount <= 0 || '' === $currency ) {
				return 0;
			}

			if ( self::is_zero_decimal_currency( $currency ) ) {
				return (int) round( $amount );
			}

			if ( in_array( $currency, self::get_three_decimal_currencies(), true ) ) {
				/*
				 * Three-decimal: multiply by 1000, then round to nearest 10
				 * (Stripe requirement).
				 */
				return (int) ( round( $amount * 1000 / 10 ) * 10 );
			}

			// Default two-decimal currencies (USD, EUR, etc.).
			return (int) round( $amount * 100 );
		}

		/**
		 * Convert a Stripe smallest-unit amount back to major units.
		 *
		 * @param int    $stripe_amount Amount from Stripe API.
		 * @param string $currency      ISO currency code.
		 * @return float
		 */
		public static function from_stripe_amount( $stripe_amount, $currency ) {

			$stripe_amount = (int) $stripe_amount;
			$currency      = strtoupper( sanitize_text_field( (string) $currency ) );

			if ( self::is_zero_decimal_currency( $currency ) ) {
				return (float) $stripe_amount;
			}

			if ( in_array( $currency, self::get_three_decimal_currencies(), true ) ) {
				return round( $stripe_amount / 1000, 3 );
			}

			return round( $stripe_amount / 100, 2 );
		}

		/**
		 * Get the last user-safe Stripe initiation error.
		 *
		 * @return string
		 */
		public static function get_last_error() {

			return self::$last_error;
		}

		/**
		 * Store a user-safe initiation error (never include API secrets).
		 *
		 * @param string $message Error message.
		 * @return void
		 */
		private static function set_last_error( $message ) {

			self::$last_error = sanitize_text_field( (string) $message );
		}

		/**
		 * Resolve an absolute Stripe Checkout success URL.
		 *
		 * @param int    $success_page_id Page containing [zozo_payment_success], or 0.
		 * @param int    $booking_id      Booking ID.
		 * @param string $access_token    Booking access token.
		 * @return string
		 */
		private function get_checkout_success_url( $success_page_id, $booking_id, $access_token ) {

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
					'booking_id'   => $booking_id,
					'gateway'      => 'stripe',
					'session_id'   => '{CHECKOUT_SESSION_ID}',
					'token'        => $access_token,
				),
				$success_base
			);
		}

		/**
		 * Create checkout session.
		 *
		 * @param int $booking_id Booking ID.
		 *
		 * @return string|false
		 */
        public function process_payment( $booking_id ) {

			self::$last_error = '';

            $booking_id = absint( $booking_id );
            if ( ! $booking_id ) {
				self::set_last_error(
					__( 'Invalid booking.', 'zeventra' )
				);
                return false;
            }

            if (
                class_exists( 'Zeventra_EB_Booking_Payment' ) &&
                Zeventra_EB_Booking_Payment::is_paid( $booking_id )
            ) {
				self::set_last_error(
					__( 'This booking is already paid.', 'zeventra' )
				);
                return false;
            }

            if ( empty( $this->secret_key ) ) {
				self::set_last_error(
					__( 'Stripe is not configured. Please contact the site administrator.', 'zeventra' )
				);
                return false;
            }

            $this->load_stripe_sdk();
            if ( ! class_exists( 'Stripe\Stripe' ) ) {
				self::set_last_error(
					__( 'Stripe payment library is unavailable.', 'zeventra' )
				);
                return false;
            }

            \Stripe\Stripe::setApiKey(
                $this->secret_key
            );

            $amount = class_exists( 'Zeventra_EB_Booking_Payment' )
                ? Zeventra_EB_Booking_Payment::get_amount( $booking_id )
                : (float) get_post_meta(
                    $booking_id,
                    '_zozo_payment_amount',
                    true
                );

            if ( $amount <= 0 ) {
				self::set_last_error(
					__( 'Invalid payment amount for this booking.', 'zeventra' )
				);
                return false;
            }

            $event_id = absint(
                get_post_meta(
                    $booking_id,
                    '_zozo_event_id',
                    true
                )
            );

            $event_name = zozo_eb_get_plain_post_title( $event_id );

			$currency = get_post_meta(
				$booking_id,
				'_zozo_payment_currency',
				true
			);

			if ( empty( $currency ) ) {
				$currency = 'USD';
			}

			$currency = strtoupper( sanitize_text_field( (string) $currency ) );

			$stripe_amount = self::to_stripe_amount( $amount, $currency );

			if ( $stripe_amount <= 0 ) {
				self::set_last_error(
					__( 'Invalid payment amount for this booking.', 'zeventra' )
				);
				return false;
			}

            if ( empty( $event_name ) ) {
                $event_name = __( 'Event Ticket', 'zeventra' );
            }

			$success_page_id = class_exists( 'Zeventra_EB_Booking_Pages' )
				? Zeventra_EB_Booking_Pages::get_success_page_id()
				: 0;

			$access_token = (string) get_post_meta(
				$booking_id,
				'_zozo_booking_access_token',
				true
			);

			$checkout_success_url = $this->get_checkout_success_url(
				$success_page_id,
				$booking_id,
				$access_token
			);

            try {

                $session = \Stripe\Checkout\Session::create(
                    array(
                        'mode' => 'payment',

                        'payment_method_types' => array(
                            'card',
                        ),

                        'line_items' => array(
                            array(
								
                                'quantity' => 1,

                                'price_data' => array(
                                     'currency' => strtolower( $currency ),

                                    'unit_amount' => $stripe_amount,

                                    'product_data' => array(
                                        'name' => $event_name,
                                    ),
                                ),
                            ),
                        ),

                        'metadata' => array(
                            'booking_id' => (string) $booking_id,
                        ),

                        'payment_intent_data' => array(
                            'metadata' => array(
                                'booking_id' => (string) $booking_id,
                            ),
                        ),

                        'success_url' => $checkout_success_url,

                    )
                );

                update_post_meta(
                    $booking_id,
                    '_zozo_stripe_session_id',
                    sanitize_text_field(
                        $session->id
                    )
                );

				if ( empty( $session->url ) ) {
					self::set_last_error(
						__( 'Stripe did not return a checkout URL. Please try again.', 'zeventra' )
					);
					return false;
				}

                return esc_url_raw(
                    $session->url
                );

            } catch ( \Exception $e ) {

				$stripe_message = sanitize_text_field( $e->getMessage() );

				// Never surface credential-like strings in user-facing errors.
				if ( preg_match( '/sk_|pk_|whsec_/i', $stripe_message ) ) {
					$stripe_message = __( 'Stripe rejected the checkout request.', 'zeventra' );
				}

				self::set_last_error(
					$stripe_message
						? $stripe_message
						: __( 'Unable to start Stripe checkout. Please try again.', 'zeventra' )
				);

                return false;
            } 
        }

		/**
		 * Verify payment.
		 *
		 * @param int $booking_id Booking.
		 *
		 * @return bool
		 */
		public function verify_payment(
			$booking_id
		) {

			$status = get_post_meta(
				$booking_id,
				'_zozo_payment_status',
				true
			);

			return (
				'paid' === $status
			);
		}

		/**
		 * Resolve the Stripe payment identifier stored on a booking.
		 *
		 * @param int $booking_id Booking ID.
		 * @return string PaymentIntent (pi_…) or Charge (ch_…) ID.
		 */
		public function get_booking_stripe_payment_id( $booking_id ) {

			$booking_id = absint( $booking_id );

			$transaction_id = (string) get_post_meta(
				$booking_id,
				'_zozo_transaction_id',
				true
			);

			if ( '' !== $transaction_id ) {
				return sanitize_text_field( $transaction_id );
			}

			$intent = (string) get_post_meta(
				$booking_id,
				'_zozo_stripe_payment_intent',
				true
			);

			return sanitize_text_field( $intent );
		}

		/**
		 * Retrieve live Stripe refund totals for a booking.
		 *
		 * @param int $booking_id Booking ID.
		 * @return array{
		 *   success:bool,
		 *   original:float,
		 *   refunded:float,
		 *   remaining:float,
		 *   currency:string,
		 *   payment_id:string,
		 *   error:string
		 * }
		 */
		public function get_stripe_refund_snapshot( $booking_id ) {

			$booking_id = absint( $booking_id );
			$result     = array(
				'success'    => false,
				'original'   => 0.0,
				'refunded'   => 0.0,
				'remaining'  => 0.0,
				'currency'   => 'USD',
				'payment_id' => '',
				'error'      => '',
			);

			$payment_id = $this->get_booking_stripe_payment_id( $booking_id );

			if ( '' === $payment_id ) {
				$result['error'] = __(
					'No Stripe payment identifier is stored for this booking.',
					'zeventra'
				);
				return $result;
			}

			if ( empty( $this->secret_key ) ) {
				$result['error'] = __(
					'Stripe is not configured.',
					'zeventra'
				);
				return $result;
			}

			try {

				\Stripe\Stripe::setApiKey( $this->secret_key );

				$currency         = 'USD';
				$amount_total     = 0;
				$amount_refunded  = 0;

				if ( 0 === strpos( $payment_id, 'ch_' ) ) {

					$charge = \Stripe\Charge::retrieve( $payment_id );

					$amount_total    = isset( $charge->amount ) ? (int) $charge->amount : 0;
					$amount_refunded = isset( $charge->amount_refunded ) ? (int) $charge->amount_refunded : 0;
					$currency        = ! empty( $charge->currency )
						? strtoupper( (string) $charge->currency )
						: 'USD';

				} else {

					$intent = \Stripe\PaymentIntent::retrieve(
						$payment_id,
						array(
							'expand' => array( 'latest_charge' ),
						)
					);

					$currency = ! empty( $intent->currency )
						? strtoupper( (string) $intent->currency )
						: 'USD';

					$amount_total = isset( $intent->amount ) ? (int) $intent->amount : 0;

					$charge = null;

					if ( ! empty( $intent->latest_charge ) ) {
						if ( is_object( $intent->latest_charge ) ) {
							$charge = $intent->latest_charge;
						} elseif ( is_string( $intent->latest_charge ) ) {
							$charge = \Stripe\Charge::retrieve( $intent->latest_charge );
						}
					}

					if ( $charge ) {
						$amount_refunded = isset( $charge->amount_refunded )
							? (int) $charge->amount_refunded
							: 0;
						if ( ! empty( $charge->currency ) ) {
							$currency = strtoupper( (string) $charge->currency );
						}
						if ( isset( $charge->amount ) ) {
							$amount_total = (int) $charge->amount;
						}
					}
				}

				$original  = self::from_stripe_amount( $amount_total, $currency );
				$refunded  = self::from_stripe_amount( $amount_refunded, $currency );
				$remaining = max( 0, round( $original - $refunded, 2 ) );

				$result['success']    = true;
				$result['original']   = $original;
				$result['refunded']   = $refunded;
				$result['remaining']  = $remaining;
				$result['currency']   = $currency;
				$result['payment_id'] = $payment_id;

				return $result;

			} catch ( \Exception $e ) {

				$result['error'] = __(
					'Unable to retrieve Stripe payment refund status.',
					'zeventra'
				);
				self::set_last_error( $result['error'] );

				return $result;
			}
		}

		/**
		 * Refund.
		 *
		 * Creates a Stripe refund for the remaining refundable amount, then
		 * synchronizes local booking state. Webhook remains authoritative for
		 * subsequent Stripe-side updates.
		 *
		 * @param int   $booking_id Booking.
		 * @param float $amount Amount (null = remaining balance).
		 *
		 * @return bool
		 */
		public function refund_payment(
			$booking_id,
			$amount = null
		) {

			self::$last_error = '';
			$booking_id       = absint( $booking_id );

			$payment_id = $this->get_booking_stripe_payment_id( $booking_id );

			if ( '' === $payment_id ) {
				self::set_last_error(
					__(
						'No Stripe payment identifier is stored for this booking.',
						'zeventra'
					)
				);
				return false;
			}

			if ( empty( $this->secret_key ) ) {
				self::set_last_error(
					__( 'Stripe is not configured.', 'zeventra' )
				);
				return false;
			}

			$local_status = class_exists( 'Zeventra_EB_Booking_Payment' )
				? Zeventra_EB_Booking_Payment::get_status( $booking_id )
				: '';

			if ( 'refunded' === $local_status ) {
				self::set_last_error(
					__(
						'Payment has already been fully refunded.',
						'zeventra'
					)
				);
				return false;
			}

			$snapshot = $this->get_stripe_refund_snapshot( $booking_id );

			if ( empty( $snapshot['success'] ) ) {
				if ( ! empty( $snapshot['error'] ) ) {
					self::set_last_error( $snapshot['error'] );
				}
				return false;
			}

			if ( $snapshot['remaining'] <= 0.009 ) {

				if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
					Zeventra_EB_Booking_Payment::sync_refund_state(
						$booking_id,
						array(
							'total_refunded' => $snapshot['refunded'],
						)
					);
				}

				self::set_last_error(
					__(
						'Payment has already been fully refunded in Stripe.',
						'zeventra'
					)
				);
				return false;
			}

			$refund_amount = ( null === $amount )
				? (float) $snapshot['remaining']
				: min( (float) $amount, (float) $snapshot['remaining'] );

			if ( $refund_amount <= 0.009 ) {
				self::set_last_error(
					__(
						'No remaining refundable amount for this payment.',
						'zeventra'
					)
				);
				return false;
			}

			try {

				\Stripe\Stripe::setApiKey(
					$this->secret_key
				);

				$currency = ! empty( $snapshot['currency'] )
					? $snapshot['currency']
					: get_post_meta( $booking_id, '_zozo_payment_currency', true );

				if ( empty( $currency ) ) {
					$currency = 'USD';
				}

				$currency = strtoupper( sanitize_text_field( (string) $currency ) );

				$args = array(
					'amount' => self::to_stripe_amount(
						$refund_amount,
						$currency
					),
				);

				if ( $args['amount'] < 1 ) {
					self::set_last_error(
						__(
							'No remaining refundable amount for this payment.',
							'zeventra'
						)
					);
					return false;
				}

				if ( 0 === strpos( $payment_id, 'ch_' ) ) {
					$args['charge'] = $payment_id;
				} else {
					$args['payment_intent'] = $payment_id;
				}

				$refund = \Stripe\Refund::create(
					$args
				);

				$refund_currency = ! empty( $refund->currency )
					? strtoupper( (string) $refund->currency )
					: $currency;

				$latest_snapshot = $this->get_stripe_refund_snapshot( $booking_id );
				$total_refunded  = ! empty( $latest_snapshot['success'] )
					? (float) $latest_snapshot['refunded']
					: (
						(float) $snapshot['refunded'] + self::from_stripe_amount(
							(int) $refund->amount,
							$refund_currency
						)
					);

				if ( class_exists( 'Zeventra_EB_Booking_Payment' ) ) {
					Zeventra_EB_Booking_Payment::sync_refund_state(
						$booking_id,
						array(
							'total_refunded' => $total_refunded,
							'refund_id'      => isset( $refund->id )
								? (string) $refund->id
								: '',
						)
					);
				}

				return true;

			} catch ( \Exception $e ) {

				self::set_last_error(
					__(
						'Stripe refund failed. The booking was not marked as refunded.',
						'zeventra'
					)
				);

				return false;
			}
		}

		/**
		 * Get publishable key.
		 *
		 * @return string
		 */
		public function get_publishable_key() {

			return $this->publishable_key;
		}
	}

	new Zeventra_EB_Stripe_Gateway();
}
