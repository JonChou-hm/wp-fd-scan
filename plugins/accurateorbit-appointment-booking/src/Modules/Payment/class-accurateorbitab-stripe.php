<?php
/**
 * Stripe card payments: settings, amounts and the Stripe API.
 *
 * Payment flow:
 * 1. The booking form asks the server for a PaymentIntent. The server works out the amount from the
 *    service price (after the accurateorbitab_booking_price filter) and ties the intent to this booking
 *    request through its metadata.
 * 2. Stripe.js confirms the card in the browser, including 3-D Secure.
 * 3. The booking request sends the intent ID. The server reads the intent from Stripe and saves the
 *    booking as paid only when the intent succeeded for this request, amount and currency, and no other
 *    order uses it. When the booking cannot be saved after a successful payment, the payment is refunded.
 *
 * Secret keys stay on the server: they are never sent to the browser or the admin screens.
 *
 * @package accurateorbitab
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Payment reuse checks need a fresh read of the orders table.
defined( 'ABSPATH' ) || exit;

/** Stripe settings and API calls. */
final class accurateorbitab_Stripe {
	/** Option holding the payment methods and the Stripe keys (not autoloaded). */
	const ACCURATEORBITAB_OPTION = 'ACCURATEORBITAB_payments';

	/** Stripe API base URL. */
	const ACCURATEORBITAB_API = 'https://api.stripe.com/v1/';

	/** Currencies Stripe counts in whole units. */
	const ACCURATEORBITAB_ZERO_DECIMAL = array(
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

	/** Currencies Stripe counts in thousandths; the last digit must be 0. */
	const ACCURATEORBITAB_THREE_DECIMAL = array( 'BHD', 'JOD', 'KWD', 'OMR', 'TND' );

	/** Smallest charge Stripe accepts for common currencies, in the currency's main unit. */
	const ACCURATEORBITAB_MINIMUMS = array(
		'USD' => 0.5,
		'EUR' => 0.5,
		'GBP' => 0.3,
		'AUD' => 0.5,
		'CAD' => 0.5,
		'CHF' => 0.5,
		'NZD' => 0.5,
		'SGD' => 0.5,
		'HKD' => 4,
		'INR' => 0.5,
		'AED' => 2,
		'JPY' => 50,
		'MXN' => 10,
		'BRL' => 0.5,
		'DKK' => 2.5,
		'NOK' => 3,
		'SEK' => 3,
		'PLN' => 2,
		'CZK' => 15,
		'HUF' => 175,
		'RON' => 2,
		'BGN' => 1,
		'THB' => 10,
		'MYR' => 2,
	);

	/**
	 * Default payment settings.
	 *
	 * @return array
	 */
	public static function accurateorbitab_defaults(): array {
		return array(
			'accurateorbitab_pay_later'               => true,
			'accurateorbitab_stripe_enabled'          => false,
			'accurateorbitab_stripe_label'            => __( 'Pay with card', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_stripe_mode'             => 'test',
			'accurateorbitab_stripe_test_publishable' => '',
			'accurateorbitab_stripe_test_secret'      => '',
			'accurateorbitab_stripe_live_publishable' => '',
			'accurateorbitab_stripe_live_secret'      => '',
			// A customer who cancels in My Bookings gets back what they paid for the cancelled appointments.
			'accurateorbitab_customer_refund'         => true,
			// Pay Later bookings get an email with a secure link to pay by card before the appointment.
			'accurateorbitab_pay_later_link'          => false,
		);
	}

	/**
	 * Saved payment settings, secrets included. Server use only.
	 *
	 * @return array
	 */
	public static function accurateorbitab_settings(): array {
		$accurateorbitab_saved = get_option( self::ACCURATEORBITAB_OPTION, array() );
		return array_merge( self::accurateorbitab_defaults(), is_array( $accurateorbitab_saved ) ? $accurateorbitab_saved : array() );
	}

	/**
	 * Settings as the admin screen sees them: secret keys are replaced by a short hint.
	 *
	 * @return array
	 */
	public static function accurateorbitab_admin_view(): array {
		$accurateorbitab_settings = self::accurateorbitab_settings();
		foreach ( array( 'test', 'live' ) as $accurateorbitab_mode ) {
			$accurateorbitab_secret = (string) $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_secret' ];
			unset( $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_secret' ] );
			$accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_secret_hint' ] = '' === $accurateorbitab_secret ? '' : substr( $accurateorbitab_secret, 0, 8 ) . '…' . substr( $accurateorbitab_secret, -4 );
		}
		$accurateorbitab_settings['accurateorbitab_stripe_ready'] = self::accurateorbitab_ready();
		// A payment method added by an extension counts as a payment option, so Pay Later may be turned off.
		$accurateorbitab_settings['accurateorbitab_other_methods'] = count( self::accurateorbitab_extra_methods() );
		$accurateorbitab_settings['accurateorbitab_currency']      = self::accurateorbitab_currency();
		return $accurateorbitab_settings;
	}

	/**
	 * Validate and store payment settings. An empty secret key keeps the saved key.
	 *
	 * @param array $accurateorbitab_input Submitted settings.
	 * @return array|WP_Error Admin view, or the problem.
	 */
	public static function accurateorbitab_save( array $accurateorbitab_input ) {
		$accurateorbitab_settings = self::accurateorbitab_merge( $accurateorbitab_input );
		if ( is_wp_error( $accurateorbitab_settings ) ) {
			return $accurateorbitab_settings;
		}
		$accurateorbitab_mode = $accurateorbitab_settings['accurateorbitab_stripe_mode'];
		if ( $accurateorbitab_settings['accurateorbitab_stripe_enabled'] && ( '' === $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_publishable' ] || '' === $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_secret' ] ) ) {
			return accurateorbitab_Validation::accurateorbitab_error(
				'live' === $accurateorbitab_mode
					? __( 'Add the live publishable key and live secret key to turn on Stripe in live mode.', 'accurateorbit-appointment-booking' )
					: __( 'Add the test publishable key and test secret key to turn on Stripe in test mode.', 'accurateorbit-appointment-booking' )
			);
		}
		if ( ! $accurateorbitab_settings['accurateorbitab_pay_later'] && ! $accurateorbitab_settings['accurateorbitab_stripe_enabled'] && array() === self::accurateorbitab_extra_methods() ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Keep at least one payment option on, so customers can book.', 'accurateorbit-appointment-booking' ) );
		}
		update_option( self::ACCURATEORBITAB_OPTION, $accurateorbitab_settings, false );
		return self::accurateorbitab_admin_view();
	}

	/**
	 * Merge submitted settings over the saved ones and validate each value.
	 *
	 * @param array $accurateorbitab_input Submitted settings.
	 * @return array|WP_Error Full settings.
	 */
	public static function accurateorbitab_merge( array $accurateorbitab_input ) {
		$accurateorbitab_settings = self::accurateorbitab_settings();
		foreach ( array( 'accurateorbitab_pay_later', 'accurateorbitab_stripe_enabled', 'accurateorbitab_customer_refund', 'accurateorbitab_pay_later_link' ) as $accurateorbitab_key ) {
			if ( array_key_exists( $accurateorbitab_key, $accurateorbitab_input ) ) {
				$accurateorbitab_settings[ $accurateorbitab_key ] = (bool) $accurateorbitab_input[ $accurateorbitab_key ];
			}
		}
		if ( array_key_exists( 'accurateorbitab_stripe_label', $accurateorbitab_input ) ) {
			$accurateorbitab_label = sanitize_text_field( (string) $accurateorbitab_input['accurateorbitab_stripe_label'] );
			if ( '' === $accurateorbitab_label || strlen( $accurateorbitab_label ) > 60 ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a label of up to 60 characters.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_settings['accurateorbitab_stripe_label'] = $accurateorbitab_label;
		}
		if ( array_key_exists( 'accurateorbitab_stripe_mode', $accurateorbitab_input ) ) {
			if ( ! in_array( $accurateorbitab_input['accurateorbitab_stripe_mode'], array( 'test', 'live' ), true ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose test or live mode.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_settings['accurateorbitab_stripe_mode'] = $accurateorbitab_input['accurateorbitab_stripe_mode'];
		}
		foreach ( array( 'test', 'live' ) as $accurateorbitab_mode ) {
			foreach ( array( 'publishable', 'secret' ) as $accurateorbitab_kind ) {
				$accurateorbitab_key = 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_' . $accurateorbitab_kind;
				if ( ! array_key_exists( $accurateorbitab_key, $accurateorbitab_input ) ) {
					continue;
				}
				$accurateorbitab_value = trim( (string) $accurateorbitab_input[ $accurateorbitab_key ] );
				// A blank secret key field means "keep the saved key"; the saved key is never shown.
				if ( '' === $accurateorbitab_value && 'secret' === $accurateorbitab_kind ) {
					continue;
				}
				if ( '' !== $accurateorbitab_value && ! self::accurateorbitab_key_valid( $accurateorbitab_value, $accurateorbitab_mode, $accurateorbitab_kind ) ) {
					return accurateorbitab_Validation::accurateorbitab_error( self::accurateorbitab_key_message( $accurateorbitab_mode, $accurateorbitab_kind ) );
				}
				$accurateorbitab_settings[ $accurateorbitab_key ] = $accurateorbitab_value;
			}
		}
		return $accurateorbitab_settings;
	}

	/**
	 * Whether a key has the shape Stripe uses for this mode and kind.
	 *
	 * Secret keys may be restricted keys (rk_), which work when they allow PaymentIntents and Refunds.
	 *
	 * @param string $accurateorbitab_value Key.
	 * @param string $accurateorbitab_mode  test or live.
	 * @param string $accurateorbitab_kind  publishable or secret.
	 * @return bool
	 */
	public static function accurateorbitab_key_valid( string $accurateorbitab_value, string $accurateorbitab_mode, string $accurateorbitab_kind ): bool {
		$accurateorbitab_prefixes = 'publishable' === $accurateorbitab_kind ? 'pk' : '(sk|rk)';
		return 1 === preg_match( '/^' . $accurateorbitab_prefixes . '_' . $accurateorbitab_mode . '_[A-Za-z0-9]{10,250}$/', $accurateorbitab_value );
	}

	/**
	 * Message for a key in the wrong format.
	 *
	 * @param string $accurateorbitab_mode test or live.
	 * @param string $accurateorbitab_kind publishable or secret.
	 * @return string
	 */
	private static function accurateorbitab_key_message( string $accurateorbitab_mode, string $accurateorbitab_kind ): string {
		if ( 'publishable' === $accurateorbitab_kind ) {
			return 'live' === $accurateorbitab_mode
				? __( 'The live publishable key starts with pk_live_. Copy it from the Stripe Dashboard.', 'accurateorbit-appointment-booking' )
				: __( 'The test publishable key starts with pk_test_. Copy it from the Stripe Dashboard.', 'accurateorbit-appointment-booking' );
		}
		return 'live' === $accurateorbitab_mode
			? __( 'The live secret key starts with sk_live_ (or rk_live_ for a restricted key). Copy it from the Stripe Dashboard.', 'accurateorbit-appointment-booking' )
			: __( 'The test secret key starts with sk_test_ (or rk_test_ for a restricted key). Copy it from the Stripe Dashboard.', 'accurateorbit-appointment-booking' );
	}

	/**
	 * Whether customers can pay by card now: Stripe is on and the active mode has both keys.
	 *
	 * @return bool
	 */
	public static function accurateorbitab_ready(): bool {
		$accurateorbitab_settings = self::accurateorbitab_settings();
		$accurateorbitab_mode     = $accurateorbitab_settings['accurateorbitab_stripe_mode'];
		return ! empty( $accurateorbitab_settings['accurateorbitab_stripe_enabled'] ) && '' !== $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_publishable' ] && '' !== $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_secret' ];
	}

	/**
	 * Whether customers may choose Pay Later: it is on, or no online payment option is ready.
	 *
	 * @return bool
	 */
	public static function accurateorbitab_pay_later_allowed(): bool {
		return ! empty( self::accurateorbitab_settings()['accurateorbitab_pay_later'] ) || ( ! self::accurateorbitab_ready() && array() === self::accurateorbitab_extra_methods() );
	}

	/**
	 * Payment methods that extensions offer on the booking form, keyed by payment method ID.
	 *
	 * Each method saves the booking with its ID as the payment method and payment status Pending; the
	 * extension then takes the payment (see the accurateorbitab_public_booking_response filter).
	 *
	 * @return array<string, array{accurateorbitab_label: string, accurateorbitab_note: string}>
	 */
	public static function accurateorbitab_extra_methods(): array {
		/**
		 * Filters the extra payment methods customers can choose on the booking form.
		 *
		 * Add only methods that can take a payment right now. The built-in methods (on_arrival, manual
		 * and stripe) cannot be replaced.
		 *
		 * @param array $accurateorbitab_methods Method ID (lowercase letters, digits and underscores) =>
		 *                                       array( 'accurateorbitab_label' => string, 'accurateorbitab_note' => string ).
		 */
		$accurateorbitab_methods = apply_filters( 'accurateorbitab_payment_methods', array() );
		$accurateorbitab_clean   = array();
		foreach ( is_array( $accurateorbitab_methods ) ? $accurateorbitab_methods : array() as $accurateorbitab_id => $accurateorbitab_method ) {
			$accurateorbitab_id = sanitize_key( (string) $accurateorbitab_id );
			if ( '' === $accurateorbitab_id || strlen( $accurateorbitab_id ) > 20 || in_array( $accurateorbitab_id, array( 'on_arrival', 'manual', 'stripe' ), true ) || ! is_array( $accurateorbitab_method ) ) {
				continue;
			}
			$accurateorbitab_clean[ $accurateorbitab_id ] = array(
				'accurateorbitab_label' => sanitize_text_field( (string) ( $accurateorbitab_method['accurateorbitab_label'] ?? '' ) ),
				'accurateorbitab_note'  => sanitize_text_field( (string) ( $accurateorbitab_method['accurateorbitab_note'] ?? '' ) ),
			);
		}
		return $accurateorbitab_clean;
	}

	/**
	 * Every payment method an order may be saved with.
	 *
	 * @return string[]
	 */
	public static function accurateorbitab_gateways(): array {
		/**
		 * Filters the payment methods booking orders may be saved with, so orders an extension took
		 * payment for stay valid while that extension's method is not offered.
		 *
		 * @param string[] $accurateorbitab_gateways Extra payment method IDs.
		 */
		$accurateorbitab_extra = apply_filters( 'accurateorbitab_payment_gateways', array() );
		$accurateorbitab_extra = array_filter( array_map( 'sanitize_key', is_array( $accurateorbitab_extra ) ? $accurateorbitab_extra : array() ) );
		return array_values( array_unique( array_merge( array( 'on_arrival', 'manual', 'stripe' ), $accurateorbitab_extra, array_keys( self::accurateorbitab_extra_methods() ) ) ) );
	}

	/**
	 * Payment methods that are set only by a payment taken online, never by staff.
	 *
	 * @return string[]
	 */
	public static function accurateorbitab_online_gateways(): array {
		/**
		 * Filters the payment methods that only an online payment sets on an order. Staff cannot switch
		 * an order to one of them.
		 *
		 * @param string[] $accurateorbitab_gateways Payment method IDs.
		 */
		$accurateorbitab_online = apply_filters( 'accurateorbitab_online_payment_gateways', array( 'stripe' ) );
		return array_values( array_unique( array_merge( array( 'stripe' ), array_filter( array_map( 'sanitize_key', is_array( $accurateorbitab_online ) ? $accurateorbitab_online : array() ) ) ) ) );
	}

	/**
	 * Display names of the payment methods.
	 *
	 * @return array<string, string>
	 */
	public static function accurateorbitab_gateway_labels(): array {
		$accurateorbitab_labels = array(
			'on_arrival' => __( 'Pay on Arrival', 'accurateorbit-appointment-booking' ),
			'manual'     => __( 'Manual', 'accurateorbit-appointment-booking' ),
			'stripe'     => __( 'Card (Stripe)', 'accurateorbit-appointment-booking' ),
		);
		/**
		 * Filters the display names of the payment methods, shown in the admin and in emails.
		 *
		 * @param array<string, string> $accurateorbitab_labels Payment method ID => name.
		 */
		$accurateorbitab_filtered = apply_filters( 'accurateorbitab_payment_gateway_labels', $accurateorbitab_labels );
		foreach ( is_array( $accurateorbitab_filtered ) ? $accurateorbitab_filtered : array() as $accurateorbitab_id => $accurateorbitab_label ) {
			$accurateorbitab_id = sanitize_key( (string) $accurateorbitab_id );
			if ( '' !== $accurateorbitab_id && ! isset( $accurateorbitab_labels[ $accurateorbitab_id ] ) ) {
				$accurateorbitab_labels[ $accurateorbitab_id ] = sanitize_text_field( (string) $accurateorbitab_label );
			}
		}
		return $accurateorbitab_labels;
	}

	/**
	 * Whether customers must pay by card (Pay on arrival is off and Stripe is ready).
	 *
	 * @return bool
	 */
	public static function accurateorbitab_card_required(): bool {
		return self::accurateorbitab_ready() && empty( self::accurateorbitab_settings()['accurateorbitab_pay_later'] );
	}

	/**
	 * Payment options for the public booking form. Holds no secrets.
	 *
	 * @return array
	 */
	public static function accurateorbitab_public(): array {
		$accurateorbitab_settings = self::accurateorbitab_settings();
		$accurateorbitab_ready    = self::accurateorbitab_ready();
		$accurateorbitab_mode     = $accurateorbitab_settings['accurateorbitab_stripe_mode'];
		return array(
			'accurateorbitab_pay_later' => self::accurateorbitab_pay_later_allowed(),
			// Payment methods added by extensions, each with its ID, name and note.
			'accurateorbitab_methods'   => array_values(
				array_map(
					static function ( string $accurateorbitab_id, array $accurateorbitab_method ): array {
						return array( 'accurateorbitab_id' => $accurateorbitab_id ) + $accurateorbitab_method;
					},
					array_keys( self::accurateorbitab_extra_methods() ),
					self::accurateorbitab_extra_methods()
				)
			),
			'accurateorbitab_stripe'    => $accurateorbitab_ready
				? array(
					'accurateorbitab_label'           => $accurateorbitab_settings['accurateorbitab_stripe_label'],
					'accurateorbitab_publishable_key' => $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_publishable' ],
				)
				: null,
		);
	}

	/**
	 * Site currency, upper case.
	 *
	 * @return string
	 */
	public static function accurateorbitab_currency(): string {
		return strtoupper( (string) ( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_currency'] ?? 'USD' ) );
	}

	/**
	 * Convert a price to the smallest currency unit Stripe expects.
	 *
	 * @param string|float $accurateorbitab_amount   Price in the main unit, for example "12.50".
	 * @param string       $accurateorbitab_currency Currency code.
	 * @return int
	 */
	public static function accurateorbitab_minor( $accurateorbitab_amount, string $accurateorbitab_currency ): int {
		$accurateorbitab_currency = strtoupper( $accurateorbitab_currency );
		$accurateorbitab_value    = max( 0, (float) $accurateorbitab_amount );
		if ( in_array( $accurateorbitab_currency, self::ACCURATEORBITAB_ZERO_DECIMAL, true ) ) {
			return (int) round( $accurateorbitab_value );
		}
		if ( in_array( $accurateorbitab_currency, self::ACCURATEORBITAB_THREE_DECIMAL, true ) ) {
			// Prices have two decimals, so thousandths always end in 0 as Stripe requires.
			return (int) round( $accurateorbitab_value * 100 ) * 10;
		}
		return (int) round( $accurateorbitab_value * 100 );
	}

	/**
	 * Smallest amount Stripe accepts, in minor units, or 0 when unknown (Stripe then checks it).
	 *
	 * @param string $accurateorbitab_currency Currency code.
	 * @return int
	 */
	public static function accurateorbitab_minimum( string $accurateorbitab_currency ): int {
		$accurateorbitab_currency = strtoupper( $accurateorbitab_currency );
		return isset( self::ACCURATEORBITAB_MINIMUMS[ $accurateorbitab_currency ] ) ? self::accurateorbitab_minor( self::ACCURATEORBITAB_MINIMUMS[ $accurateorbitab_currency ], $accurateorbitab_currency ) : 0;
	}

	/**
	 * Call the Stripe API.
	 *
	 * @param string      $accurateorbitab_method      HTTP method.
	 * @param string      $accurateorbitab_path        Path under /v1/.
	 * @param array       $accurateorbitab_body        Form fields.
	 * @param string      $accurateorbitab_idempotency Idempotency key, empty for none.
	 * @param string|null $accurateorbitab_secret      Secret key, null for the active mode's key.
	 * @return array|WP_Error Decoded response.
	 */
	public static function accurateorbitab_request( string $accurateorbitab_method, string $accurateorbitab_path, array $accurateorbitab_body = array(), string $accurateorbitab_idempotency = '', ?string $accurateorbitab_secret = null ) {
		if ( null === $accurateorbitab_secret ) {
			$accurateorbitab_settings = self::accurateorbitab_settings();
			$accurateorbitab_secret   = (string) $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_settings['accurateorbitab_stripe_mode'] . '_secret' ];
		}
		if ( '' === $accurateorbitab_secret ) {
			return new WP_Error( 'accurateorbitab_stripe_keys', __( 'Card payments are not set up.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) );
		}
		$accurateorbitab_headers = array(
			'Authorization'  => 'Bearer ' . $accurateorbitab_secret,
			'Stripe-Version' => '2024-06-20',
		);
		if ( '' !== $accurateorbitab_idempotency ) {
			$accurateorbitab_headers['Idempotency-Key'] = $accurateorbitab_idempotency;
		}
		$accurateorbitab_response = wp_remote_request(
			self::ACCURATEORBITAB_API . $accurateorbitab_path,
			array(
				'method'  => $accurateorbitab_method,
				'timeout' => 30,
				'headers' => $accurateorbitab_headers,
				'body'    => 'GET' === $accurateorbitab_method ? null : $accurateorbitab_body,
			)
		);
		if ( is_wp_error( $accurateorbitab_response ) ) {
			return new WP_Error( 'accurateorbitab_stripe_unreachable', __( 'Stripe could not be reached. Please try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 502 ) );
		}
		$accurateorbitab_code = (int) wp_remote_retrieve_response_code( $accurateorbitab_response );
		$accurateorbitab_data = json_decode( (string) wp_remote_retrieve_body( $accurateorbitab_response ), true );
		if ( ! is_array( $accurateorbitab_data ) ) {
			return new WP_Error( 'accurateorbitab_stripe_response', __( 'Stripe sent an unexpected answer. Please try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 502 ) );
		}
		if ( $accurateorbitab_code < 200 || $accurateorbitab_code >= 300 ) {
			$accurateorbitab_error = is_array( $accurateorbitab_data['error'] ?? null ) ? $accurateorbitab_data['error'] : array();
			// Stripe's own message is written for people and names no secret; keep it short.
			$accurateorbitab_text = sanitize_text_field( substr( (string) ( $accurateorbitab_error['message'] ?? '' ), 0, 300 ) );
			return new WP_Error(
				401 === $accurateorbitab_code ? 'accurateorbitab_stripe_auth' : 'accurateorbitab_stripe_error',
				'' !== $accurateorbitab_text ? $accurateorbitab_text : __( 'Stripe could not complete the request.', 'accurateorbit-appointment-booking' ),
				array(
					'status'      => 401 === $accurateorbitab_code ? 400 : 402,
					'stripe_code' => sanitize_key( (string) ( $accurateorbitab_error['code'] ?? '' ) ),
				)
			);
		}
		return $accurateorbitab_data;
	}

	/**
	 * Check keys against Stripe. Typed keys are checked; a blank secret key uses the saved one.
	 *
	 * @param array $accurateorbitab_input Settings from the admin form.
	 * @return array|WP_Error Result with the account mode.
	 */
	public static function accurateorbitab_check( array $accurateorbitab_input ) {
		$accurateorbitab_settings = self::accurateorbitab_merge( $accurateorbitab_input );
		if ( is_wp_error( $accurateorbitab_settings ) ) {
			return $accurateorbitab_settings;
		}
		$accurateorbitab_mode        = $accurateorbitab_settings['accurateorbitab_stripe_mode'];
		$accurateorbitab_publishable = (string) $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_publishable' ];
		$accurateorbitab_secret      = (string) $accurateorbitab_settings[ 'accurateorbitab_stripe_' . $accurateorbitab_mode . '_secret' ];
		if ( '' === $accurateorbitab_publishable || '' === $accurateorbitab_secret ) {
			return accurateorbitab_Validation::accurateorbitab_error(
				'live' === $accurateorbitab_mode
					? __( 'Add the live publishable key and live secret key first.', 'accurateorbit-appointment-booking' )
					: __( 'Add the test publishable key and test secret key first.', 'accurateorbit-appointment-booking' )
			);
		}
		// Listing one PaymentIntent needs only the permission the booking form uses, so restricted keys pass too.
		$accurateorbitab_result = self::accurateorbitab_request( 'GET', 'payment_intents?limit=1', array(), '', $accurateorbitab_secret );
		if ( is_wp_error( $accurateorbitab_result ) ) {
			if ( 'accurateorbitab_stripe_auth' === $accurateorbitab_result->get_error_code() ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Stripe did not accept the secret key. Copy it again from the Stripe Dashboard.', 'accurateorbit-appointment-booking' ) );
			}
			return $accurateorbitab_result;
		}
		// Publishable keys work only in a browser; their format and mode were checked above.
		return array(
			'accurateorbitab_ok'      => true,
			'accurateorbitab_mode'    => $accurateorbitab_mode,
			'accurateorbitab_message' => 'live' === $accurateorbitab_mode
				? __( 'Connected to Stripe in live mode. Customers are charged for real.', 'accurateorbit-appointment-booking' )
				: __( 'Connected to Stripe in test mode. Use Stripe test cards; no real money moves.', 'accurateorbit-appointment-booking' ),
		);
	}

	/**
	 * Site marker stored on every PaymentIntent, so an intent from another site is never accepted.
	 *
	 * @return string
	 */
	public static function accurateorbitab_site(): string {
		return substr( hash_hmac( 'sha256', home_url( '/' ), wp_salt( 'auth' ) ), 0, 24 );
	}

	/**
	 * Create (or, for a retried request, reuse) the PaymentIntent for one booking request.
	 *
	 * @param array $accurateorbitab_booking Keys request (hashed request key), service_id, service_name, start and price.
	 * @return array|WP_Error Intent ID, client secret, amount and currency.
	 */
	public static function accurateorbitab_create_intent( array $accurateorbitab_booking ) {
		$accurateorbitab_currency = self::accurateorbitab_currency();
		$accurateorbitab_amount   = self::accurateorbitab_minor( $accurateorbitab_booking['price'], $accurateorbitab_currency );
		$accurateorbitab_minimum  = self::accurateorbitab_minimum( $accurateorbitab_currency );
		if ( $accurateorbitab_minimum && $accurateorbitab_amount < $accurateorbitab_minimum ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'This amount is too small to pay by card. Choose another payment option.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_mode = self::accurateorbitab_settings()['accurateorbitab_stripe_mode'];
		$accurateorbitab_body = array(
			'amount'                               => $accurateorbitab_amount,
			'currency'                             => strtolower( $accurateorbitab_currency ),
			'payment_method_types[]'               => 'card',
			'description'                          => substr( $accurateorbitab_booking['service_name'] . ' – ' . $accurateorbitab_booking['start'], 0, 200 ),
			'metadata[accurateorbitab_site]'       => self::accurateorbitab_site(),
			'metadata[accurateorbitab_request]'    => $accurateorbitab_booking['request'],
			'metadata[accurateorbitab_service_id]' => (string) (int) $accurateorbitab_booking['service_id'],
			'metadata[accurateorbitab_start]'      => $accurateorbitab_booking['start'],
		);
		// The same request, amount and mode always gets the same intent, so retries never charge twice.
		$accurateorbitab_key    = 'accurateorbitab_' . hash( 'sha256', implode( '|', array( $accurateorbitab_booking['request'], $accurateorbitab_amount, $accurateorbitab_currency, $accurateorbitab_booking['service_id'], $accurateorbitab_booking['start'], $accurateorbitab_mode ) ) );
		$accurateorbitab_intent = self::accurateorbitab_request( 'POST', 'payment_intents', $accurateorbitab_body, $accurateorbitab_key );
		if ( is_wp_error( $accurateorbitab_intent ) ) {
			return $accurateorbitab_intent;
		}
		if ( 'succeeded' === ( $accurateorbitab_intent['status'] ?? '' ) || 'canceled' === ( $accurateorbitab_intent['status'] ?? '' ) ) {
			// A paid or cancelled intent from an earlier try cannot be paid again; the form starts a new request.
			return new WP_Error( 'accurateorbitab_payment_restart', __( 'This payment was already processed. Please try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
		}
		return array(
			'accurateorbitab_intent'        => (string) $accurateorbitab_intent['id'],
			'accurateorbitab_client_secret' => (string) $accurateorbitab_intent['client_secret'],
			'accurateorbitab_amount'        => number_format( (float) $accurateorbitab_booking['price'], 2, '.', '' ),
			'accurateorbitab_currency'      => $accurateorbitab_currency,
		);
	}

	/**
	 * Read a PaymentIntent and check it paid for this booking request.
	 *
	 * @param string $accurateorbitab_id      PaymentIntent ID.
	 * @param string $accurateorbitab_request Hashed booking request key.
	 * @param int    $accurateorbitab_service Service ID.
	 * @param string $accurateorbitab_start   Local start, "Y-m-d H:i".
	 * @return array|WP_Error Verified payment: intent, amount (minor units), currency and live flag.
	 */
	public static function accurateorbitab_verify( string $accurateorbitab_id, string $accurateorbitab_request, int $accurateorbitab_service, string $accurateorbitab_start ) {
		if ( 1 !== preg_match( '/^pi_[A-Za-z0-9]{8,100}$/', $accurateorbitab_id ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'The card payment could not be found.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_intent = self::accurateorbitab_request( 'GET', 'payment_intents/' . rawurlencode( $accurateorbitab_id ) );
		if ( is_wp_error( $accurateorbitab_intent ) ) {
			return $accurateorbitab_intent;
		}
		$accurateorbitab_meta = is_array( $accurateorbitab_intent['metadata'] ?? null ) ? $accurateorbitab_intent['metadata'] : array();
		$accurateorbitab_mine = hash_equals( self::accurateorbitab_site(), (string) ( $accurateorbitab_meta['accurateorbitab_site'] ?? '' ) )
			&& hash_equals( $accurateorbitab_request, (string) ( $accurateorbitab_meta['accurateorbitab_request'] ?? '' ) )
			&& hash_equals( (string) $accurateorbitab_service, (string) ( $accurateorbitab_meta['accurateorbitab_service_id'] ?? '' ) )
			&& hash_equals( $accurateorbitab_start, (string) ( $accurateorbitab_meta['accurateorbitab_start'] ?? '' ) );
		if ( ! $accurateorbitab_mine ) {
			return new WP_Error( 'accurateorbitab_payment_mismatch', __( 'This card payment belongs to a different booking.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) );
		}
		if ( 'succeeded' !== ( $accurateorbitab_intent['status'] ?? '' ) ) {
			return new WP_Error( 'accurateorbitab_payment_incomplete', __( 'The card payment is not complete. Please try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 402 ) );
		}
		$accurateorbitab_amount = (int) ( $accurateorbitab_intent['amount'] ?? 0 );
		if ( strtoupper( (string) ( $accurateorbitab_intent['currency'] ?? '' ) ) !== self::accurateorbitab_currency() || (int) ( $accurateorbitab_intent['amount_received'] ?? 0 ) !== $accurateorbitab_amount || $accurateorbitab_amount <= 0 ) {
			return new WP_Error( 'accurateorbitab_payment_amount', __( 'The card payment does not match the price of this booking.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) );
		}
		return array(
			'accurateorbitab_intent'   => (string) $accurateorbitab_intent['id'],
			'accurateorbitab_amount'   => $accurateorbitab_amount,
			'accurateorbitab_currency' => self::accurateorbitab_currency(),
			'accurateorbitab_live'     => ! empty( $accurateorbitab_intent['livemode'] ),
		);
	}

	/**
	 * Whether an order already holds this payment.
	 *
	 * @param string $accurateorbitab_intent PaymentIntent ID.
	 * @return bool
	 */
	public static function accurateorbitab_used( string $accurateorbitab_intent ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_transaction_id = %s LIMIT 1', accurateorbitab_Database::accurateorbitab_table( 'orders' ), $accurateorbitab_intent ) );
	}

	/**
	 * Refund a whole payment. Safe to call again for the same payment.
	 *
	 * @param string $accurateorbitab_intent PaymentIntent ID.
	 * @return true|WP_Error
	 */
	public static function accurateorbitab_refund( string $accurateorbitab_intent ) {
		$accurateorbitab_result = self::accurateorbitab_request(
			'POST',
			'refunds',
			array(
				'payment_intent'                   => $accurateorbitab_intent,
				'reason'                           => 'requested_by_customer',
				'metadata[accurateorbitab_reason]' => 'booking_not_saved',
			),
			'accurateorbitab_refund_' . $accurateorbitab_intent
		);
		return is_wp_error( $accurateorbitab_result ) ? $accurateorbitab_result : true;
	}
}
