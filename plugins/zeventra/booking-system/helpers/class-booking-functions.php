<?php
/**
 * Booking Helper Functions
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Functions' ) ) {

	class Zeventra_EB_Booking_Functions {

		/**
		 * Request-level booking count cache.
		 *
		 * @var array<int, int>
		 */
		private static $booking_count_cache = array();

		/**
		 * Event IDs for which this request holds a MySQL capacity advisory lock.
		 *
		 * @var array<int, string>
		 */
		private static $capacity_locks = array();

		/**
		 * Get event capacity.
		 *
		 * @param int $event_id Event ID.
		 * @return int
		 */
		public static function get_capacity( $event_id ) {

			return absint(
				get_post_meta(
					$event_id,
					'_zozo_event_capacity',
					true
				)
			);
		}

		/**
		 * Get total booked tickets.
		 *
		 * Counts confirmed seats and pending-payment holds so concurrent
		 * paid checkouts cannot oversell capacity.
		 *
		 * Uses a direct SQL sum (not cached WP_Query) so capacity checks under
		 * the advisory lock see committed booking rows from other requests.
		 *
		 * @param int $event_id Event ID.
		 * @return int
		 */
		public static function get_booking_count( $event_id ) {

			global $wpdb;

			$event_id = absint( $event_id );

			if ( ! $event_id ) {
				return 0;
			}

			if ( isset( self::$booking_count_cache[ $event_id ] ) ) {
				return self::$booking_count_cache[ $event_id ];
			}

			// Fixed status list (not user input): matches prior get_posts() filter.
			$total = absint(
				$wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-cached SUM of booking qty; WP_Query cannot express this aggregate.
					$wpdb->prepare(
						"SELECT COALESCE( SUM( CAST( qty.meta_value AS UNSIGNED ) ), 0 )
						FROM {$wpdb->posts} AS booking
						INNER JOIN {$wpdb->postmeta} AS event_meta
							ON event_meta.post_id = booking.ID
							AND event_meta.meta_key = '_zozo_event_id'
						INNER JOIN {$wpdb->postmeta} AS qty
							ON qty.post_id = booking.ID
							AND qty.meta_key = '_zozo_ticket_qty'
						WHERE booking.post_type = 'zozo_booking'
							AND booking.post_status IN ( 'confirmed', 'pending_payment', 'pending', 'checked_in' )
							AND event_meta.meta_value = %s",
						(string) $event_id
					)
				)
			);

			self::$booking_count_cache[ $event_id ] = $total;

			return $total;
		}

		/**
		 * Clear request-level booking count cache.
		 *
		 * @param int $event_id Optional event ID.
		 * @return void
		 */
		public static function clear_booking_count_cache( $event_id = 0 ) {
			$event_id = absint( $event_id );
			if ( $event_id ) {
				unset( self::$booking_count_cache[ $event_id ] );
				return;
			}
			self::$booking_count_cache = array();
		}

		/**
		 * Whether the event can reserve the requested ticket quantity.
		 *
		 * Unlimited when capacity is 0/empty. Uses the same booking statuses
		 * as get_booking_count() / get_available_seats().
		 *
		 * @param int $event_id Event ID.
		 * @param int $quantity Requested tickets.
		 * @return bool
		 */
		public static function has_available_capacity( $event_id, $quantity ) {

			$event_id = absint( $event_id );
			$quantity = absint( $quantity );

			if ( ! $event_id || $quantity <= 0 ) {
				return false;
			}

			$capacity = self::get_capacity( $event_id );

			if ( $capacity <= 0 ) {
				return true;
			}

			return self::get_available_seats( $event_id ) >= $quantity;
		}

		/**
		 * Acquire a DB advisory lock for event capacity mutations.
		 *
		 * Unlimited-capacity events skip locking and return true.
		 *
		 * @param int $event_id Event ID.
		 * @param int $timeout  Seconds to wait for the lock.
		 * @return bool True when safe to proceed; false on lock failure/timeout.
		 */
		public static function acquire_capacity_lock( $event_id, $timeout = 15 ) {

			global $wpdb;

			$event_id = absint( $event_id );
			$timeout  = absint( $timeout );

			if ( ! $event_id ) {
				return false;
			}

			if ( self::get_capacity( $event_id ) <= 0 ) {
				return true;
			}

			if ( isset( self::$capacity_locks[ $event_id ] ) ) {
				return true;
			}

			$lock_name = 'zozo_eb_cap_' . $event_id;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL GET_LOCK has no WP caching equivalent.
			$result = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT GET_LOCK(%s, %d)',
					$lock_name,
					$timeout
				)
			);

			if ( '1' !== (string) $result ) {
				return false;
			}

			self::$capacity_locks[ $event_id ] = $lock_name;

			return true;
		}

		/**
		 * Release a previously acquired capacity advisory lock.
		 *
		 * @param int $event_id Event ID.
		 * @return void
		 */
		public static function release_capacity_lock( $event_id ) {

			global $wpdb;

			$event_id = absint( $event_id );

			if ( ! $event_id || ! isset( self::$capacity_locks[ $event_id ] ) ) {
				return;
			}

			$lock_name = self::$capacity_locks[ $event_id ];
			unset( self::$capacity_locks[ $event_id ] );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL RELEASE_LOCK has no WP caching equivalent.
			$wpdb->get_var(
				$wpdb->prepare(
					'SELECT RELEASE_LOCK(%s)',
					$lock_name
				)
			);
		}

		/**
		 * Get available seats.
		 *
		 * Capacity 0 / empty means unlimited inventory.
		 *
		 * @param int $event_id Event ID.
		 * @return int
		 */
		public static function get_available_seats( $event_id ) {

			$capacity = self::get_capacity( $event_id );

			if ( $capacity <= 0 ) {
				return PHP_INT_MAX;
			}

			$booked = self::get_booking_count(
				$event_id
			);

			return max(
				0,
				$capacity - $booked
			);
		}

		/**
		 * Check sold out.
		 *
		 * @param int $event_id Event ID.
		 * @return bool
		 */
		public static function is_event_sold_out( $event_id ) {

			$capacity = self::get_capacity( $event_id );

			// No capacity configured = unlimited.
			if ( $capacity <= 0 ) {
				return false;
			}

			return self::get_available_seats(
				$event_id
			) <= 0;
		}

		/**
		 * Check booking enabled.
		 *
		 * @param int $event_id Event ID.
		 * @return bool
		 */
		public static function is_booking_enabled( $event_id ) {

			$event_id = absint( $event_id );
			if ( ! $event_id ) {
				return false;
			}

			// Canonical booking metabox key.
			$enabled = get_post_meta(
				$event_id,
				'_zozo_enable_booking',
				true
			);

			if ( '1' === (string) $enabled ) {
				return true;
			}

			return false;
		}

		/**
		 * Get event booking method (native_booking|external_link).
		 *
		 * Missing, empty, or invalid values default to native_booking so
		 * existing events keep the built-in booking form.
		 *
		 * @param int $event_id Event ID.
		 * @return string
		 */
		public static function get_booking_method( $event_id ) {

			$event_id = absint( $event_id );

			if ( ! $event_id ) {
				return 'native_booking';
			}

			$method = get_post_meta(
				$event_id,
				'_zozo_booking_method',
				true
			);

			if ( ! in_array( (string) $method, array( 'native_booking', 'external_link' ), true ) ) {
				return 'native_booking';
			}

			return (string) $method;
		}

		/**
		 * Get sanitized external booking URL for an event.
		 *
		 * @param int $event_id Event ID.
		 * @return string Empty string when unset or invalid.
		 */
		public static function get_external_booking_link( $event_id ) {

			$event_id = absint( $event_id );

			if ( ! $event_id ) {
				return '';
			}

			$url = get_post_meta(
				$event_id,
				'_zozo_external_booking_link',
				true
			);

			$url = esc_url_raw( (string) $url );

			return $url ? $url : '';
		}

		/**
		 * Whether Book Now should redirect to an external URL.
		 *
		 * Requires booking method external_link and a non-empty valid URL.
		 *
		 * @param int $event_id Event ID.
		 * @return bool
		 */
		public static function uses_external_booking( $event_id ) {

			return (
				'external_link' === self::get_booking_method( $event_id ) &&
				'' !== self::get_external_booking_link( $event_id )
			);
		}

		/**
		 * Build open/close markup for a Book Now control.
		 *
		 * Native booking keeps a button with data-event (modal flow).
		 * External booking renders an anchor to the saved URL.
		 * External method with no valid URL fails safely (nothing rendered).
		 *
		 * @param int   $event_id Event ID.
		 * @param array $args {
		 *     Optional. Extra element options.
		 *
		 *     @type string $class Extra CSS classes.
		 *     @type string $id    Optional element id attribute.
		 * }
		 * @return array{
		 *   should_render: bool,
		 *   open: string,
		 *   close: string,
		 *   is_external: bool
		 * }
		 */
		public static function get_book_now_element( $event_id, $args = array() ) {

			$event_id = absint( $event_id );
			$args     = wp_parse_args(
				$args,
				array(
					'class' => 'zozo-book-now-btn',
					'id'    => '',
				)
			);

			$empty = array(
				'should_render' => false,
				'open'          => '',
				'close'         => '',
				'is_external'   => false,
			);

			if ( ! $event_id || ! self::is_booking_enabled( $event_id ) ) {
				return $empty;
			}

			$method      = self::get_booking_method( $event_id );
			$is_external = ( 'external_link' === $method );
			$url         = self::get_external_booking_link( $event_id );

			if ( $is_external && '' === $url ) {
				$empty['is_external'] = true;
				return $empty;
			}

			// Native Book Now opens the modal — require the same availability gate as the booking form.
			if ( ! $is_external && ! self::can_book_event( $event_id ) ) {
				return $empty;
			}

			$class   = trim( (string) $args['class'] );
			$id_attr = ! empty( $args['id'] )
				? ' id="' . esc_attr( $args['id'] ) . '"'
				: '';

			if ( $is_external ) {

				$class = trim( $class . ' zozo-book-now-external' );

				return array(
					'should_render' => true,
					'open'          => sprintf(
						'<a href="%1$s" class="%2$s"%3$s target="_blank" rel="noopener noreferrer" data-booking-method="external_link" data-event="%4$s">',
						esc_url( $url ),
						esc_attr( $class ),
						$id_attr,
						esc_attr( (string) $event_id )
					),
					'close'         => '</a>',
					'is_external'   => true,
				);
			}

			return array(
				'should_render' => true,
				'open'          => sprintf(
					'<button type="button" class="%1$s"%2$s data-booking-method="native_booking" data-event="%3$s">',
					esc_attr( $class ),
					$id_attr,
					esc_attr( (string) $event_id )
				),
				'close'         => '</button>',
				'is_external'   => false,
			);
		}

		/**
		 * Check booking status.
		 *
		 * @param int $event_id Event ID.
		 * @return bool
		 */
		public static function is_booking_open( $event_id ) {

			$status = get_post_meta(
				$event_id,
				'_zozo_booking_status',
				true
			);

			return 'open' === $status;
		}

		/**
		 * Canonical booking-period state.
		 *
		 * Evaluates both Booking Open Date (`_zozo_booking_start`) and
		 * Booking Close Date (`_zozo_booking_end`) in WordPress site-local time.
		 *
		 * States:
		 * - `not_started` — current time is before the open date
		 * - `open`        — within the window (or no restrictive dates set)
		 * - `ended`       — current time is after the close date
		 *
		 * Missing dates preserve existing behavior: an empty open and/or close
		 * date does not restrict on that side. Empty both → `open`.
		 *
		 * @param int $event_id Event ID.
		 * @return string One of: not_started|open|ended.
		 */
		public static function get_booking_window_state( $event_id ) {

			$start = get_post_meta(
				$event_id,
				'_zozo_booking_start',
				true
			);

			$end = get_post_meta(
				$event_id,
				'_zozo_booking_end',
				true
			);

			$current = (int) current_time( 'timestamp' );

			if ( ! empty( $start ) ) {
				$start_ts = self::parse_booking_datetime( $start );
				if ( $start_ts && $start_ts > $current ) {
					return 'not_started';
				}
			}

			if ( ! empty( $end ) ) {
				$end_ts = self::parse_booking_datetime( $end );
				if ( $end_ts && $end_ts < $current ) {
					return 'ended';
				}
			}

			return 'open';
		}

		/**
		 * Check booking date window.
		 *
		 * Supports HTML5 datetime-local values (Y-m-d\TH:i).
		 *
		 * @param int $event_id Event ID.
		 * @return bool True only when the booking period state is `open`.
		 */
		public static function is_booking_window_open( $event_id ) {
			return 'open' === self::get_booking_window_state( $event_id );
		}

		/**
		 * User-facing message for a non-open booking window state.
		 *
		 * @param string $state Booking window state from get_booking_window_state().
		 * @return string Empty when state is open / unknown.
		 */
		public static function get_booking_window_message( $state ) {
			if ( 'not_started' === $state ) {
				return __( 'Booking has not started yet.', 'zeventra' );
			}

			if ( 'ended' === $state ) {
				return __( 'Booking period has ended.', 'zeventra' );
			}

			return '';
		}

		/**
		 * Parse booking window datetime meta into a Unix timestamp.
		 *
		 * Values are interpreted in the WordPress site timezone.
		 *
		 * @param string $value Raw meta value.
		 * @return int|false
		 */
		public static function parse_booking_datetime( $value ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return false;
			}

			$timezone = wp_timezone();

			$formats = array(
				'Y-m-d\TH:i',
				'Y-m-d\TH:i:s',
			);

			foreach ( $formats as $format ) {
				$dt = DateTimeImmutable::createFromFormat( $format, $value, $timezone );
				if ( $dt instanceof DateTimeImmutable ) {
					$errors = DateTimeImmutable::getLastErrors();
					if ( empty( $errors['warning_count'] ) && empty( $errors['error_count'] ) ) {
						return $dt->getTimestamp();
					}
				}
			}

			return false;
		}

		/**
		 * Check if event accepts bookings.
		 *
		 * @param int $event_id Event ID.
		 * @return bool
		 */
		public static function can_book_event( $event_id ) {

			if (
				! self::is_booking_enabled(
					$event_id
				)
			) {
				return false;
			}

			if (
				! self::is_booking_open(
					$event_id
				)
			) {
				return false;
			}

			if (
				! self::is_booking_window_open(
					$event_id
				)
			) {
				return false;
			}

			if (
				function_exists( 'zozo_eb_is_booking_available_by_occurrence' ) &&
				! zozo_eb_is_booking_available_by_occurrence( $event_id )
			) {
				return false;
			}

			if (
				self::is_event_sold_out(
					$event_id
				)
			) {
				return false;
			}

			return true;
		}

		/**
		 * Get booking statistics.
		 *
		 * @param int $event_id Event ID.
		 * @return array
		 */
		public static function get_event_stats( $event_id ) {

			return array(
				'capacity'    => self::get_capacity(
					$event_id
				),
				'booked'      => self::get_booking_count(
					$event_id
				),
				'available'   => self::get_available_seats(
					$event_id
				),
				'sold_out'    => self::is_event_sold_out(
					$event_id
				),
				'can_book'    => self::can_book_event(
					$event_id
				),
			);
		}

		/**
		 * Get currency symbol.
		 *
		 * @param string $currency Currency code.
		 * @return string
		 */
		public static function get_currency_symbol(
			$currency
		) {

			$symbols = array(
				'USD' => '$',
				'EUR' => '€',
				'GBP' => '£',
				'INR' => '₹',
				'AUD' => 'A$',
				'CAD' => 'C$',
			);

			return isset(
				$symbols[ $currency ]
			)
				? $symbols[ $currency ]
				: '$';
		}

		/**
		 * Format price.
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		public static function format_price(
			$amount
		) {

			$zozo_global_opts = get_option(
				'zozo_eventcalendar',
				array()
			);

			$currency = ! empty(
				$zozo_global_opts['dashboard_currency']
			)
				? $zozo_global_opts['dashboard_currency']
				: 'USD';

			$position = ! empty(
				$zozo_global_opts['currency_position']
			)
				? $zozo_global_opts['currency_position']
				: 'left';

			$symbol = self::get_currency_symbol(
				$currency
			);

			$amount = number_format_i18n(
				(float) $amount,
				2
			);

			switch ( $position ) {

				case 'right':
					return $amount . $symbol;

				case 'left_space':
					return $symbol . ' ' . $amount;

				case 'right_space':
					return $amount . ' ' . $symbol;

				default:
					return $symbol . $amount;
			}
		}

				/**
		 * Convert amount between currencies.
		 *
		 * @param float  $amount Amount.
		 * @param string $from_currency Source currency.
		 * @param string $to_currency Target currency.
		 * @return float
		 */
		public static function convert_amount(
			$amount,
			$from_currency,
			$to_currency
		) {

			$amount = (float) $amount;

			if (
				empty( $from_currency ) ||
				empty( $to_currency ) ||
				$from_currency === $to_currency
			) {
				return $amount;
			}

			$opts = get_option(
				'zozo_eventcalendar',
				array()
			);

			$rates = array(
				'USD' => 1,
				'INR' => (float) ( $opts['usd_to_inr'] ?? 85 ),
				'EUR' => (float) ( $opts['usd_to_eur'] ?? 0.92 ),
				'GBP' => (float) ( $opts['usd_to_gbp'] ?? 0.79 ),
				'AUD' => (float) ( $opts['usd_to_aud'] ?? 1.52 ),
				'CAD' => (float) ( $opts['usd_to_cad'] ?? 1.36 ),
			);

			if (
				empty( $rates[ $from_currency ] ) ||
				empty( $rates[ $to_currency ] )
			) {
				return $amount;
			}

			$usd_amount = (
				'USD' === $from_currency
			)
				? $amount
				: $amount / $rates[ $from_currency ];

			$converted_amount = (
				'USD' === $to_currency
			)
				? $usd_amount
				: $usd_amount * $rates[ $to_currency ];

			return round(
				$converted_amount,
				2
			);
		}
		/**
		 * Count checked-in tickets for an event.
		 *
		 * @param int $event_id Event ID.
		 * @return int
		 */
		public static function get_checkedin_count( $event_id ) {

			$event_id = absint( $event_id );

			$bookings = get_posts(
				array(
					'post_type'      => 'zozo_booking',
					'post_status'    => array( 'checked_in' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_zozo_event_id',
							'value' => $event_id,
						),
					),
				)
			);

			$total = 0;
			foreach ( $bookings as $booking_id ) {
				$total += absint( get_post_meta( $booking_id, '_zozo_ticket_qty', true ) );
			}

			// Also count attendees marked checked-in under confirmed bookings.
			$attendees = get_posts(
				array(
					'post_type'      => 'zozo_attendee',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'relation' => 'AND',
						array(
							'key'   => '_zozo_event_id',
							'value' => $event_id,
						),
						array(
							'key'   => '_zozo_checkin_status',
							'value' => 'checked_in',
						),
					),
				)
			);

			return absint( max( $total, count( $attendees ) ) );
		}

		/**
		 * Generate booking reference.
		 *
		 * Example:
		 * ZEB-20260606-1001
		 *
		 * @param int $booking_id Booking ID.
		 * @return string
		 */
		public static function generate_reference(
			$booking_id
		) {

			return sprintf(
				'ZEB-%s-%d',
				gmdate( 'Ymd' ),
				absint( $booking_id )
			);
		}

		/**
		 * Whether a specific payment gateway is enabled and configured.
		 *
		 * Credentials match what each gateway's process_payment() requires.
		 * Manual payment needs only the enable toggle (no API keys).
		 *
		 * @param string $gateway Gateway id: stripe|manual|paypal.
		 * @return bool
		 */
		public static function is_payment_gateway_available( $gateway ) {

			$gateway = sanitize_key( (string) $gateway );

			$opts = get_option(
				'zozo_eventcalendar',
				array()
			);

			if ( ! is_array( $opts ) ) {
				return false;
			}

			switch ( $gateway ) {

				case 'stripe':
					return (
						! empty( $opts['enable_stripe'] ) &&
						! empty( $opts['stripe_secret_key'] ) &&
						! empty( $opts['stripe_publishable_key'] )
					);

				case 'manual':
					return ! empty( $opts['enable_manual_payment'] );

				case 'paypal':
					return (
						! empty( $opts['enable_paypal'] ) &&
						! empty( $opts['paypal_client_id'] ) &&
						! empty( $opts['paypal_client_secret'] )
					);

				default:
					return false;
			}
		}

		/**
		 * Whether any booking payment gateway is actually available.
		 *
		 * Enabled toggle alone is not enough — required gateway credentials
		 * must also be present (except Manual Payment).
		 *
		 * @return bool
		 */
		public static function has_available_payment_method() {

			return (
				self::is_payment_gateway_available( 'stripe' ) ||
				self::is_payment_gateway_available( 'manual' ) ||
				self::is_payment_gateway_available( 'paypal' )
			);
		}

		/**
		 * Canonical event ticket price (major units).
		 *
		 * Empty / missing meta is treated as 0 (free booking when booking is enabled).
		 *
		 * @param int $event_id Event ID.
		 * @return float
		 */
		public static function get_event_ticket_price( $event_id ) {

			$event_id = absint( $event_id );

			if ( ! $event_id ) {
				return 0.0;
			}

			$raw = get_post_meta(
				$event_id,
				'_zozo_ticket_price',
				true
			);

			if ( '' === $raw || false === $raw || null === $raw ) {
				return 0.0;
			}

			return max( 0.0, (float) $raw );
		}

		/**
		 * Whether an event requires payment when booking is enabled.
		 *
		 * Source of truth: Ticket Price (> 0 = paid). Booking Type meta is not used.
		 * Booking disabled ⇒ false (booking system inactive — not a free booking).
		 *
		 * @param int $event_id Event ID.
		 * @return bool
		 */
		public static function event_requires_payment( $event_id ) {

			$event_id = absint( $event_id );

			if ( ! $event_id || ! self::is_booking_enabled( $event_id ) ) {
				return false;
			}

			return self::get_event_ticket_price( $event_id ) > 0;
		}

		/**
		 * Whether a booking total requires online/manual payment.
		 *
		 * Source of truth: payable total after discounts (from Ticket Price × qty).
		 * Zero / empty totals never require a gateway. Booking Type is ignored.
		 *
		 * @param string $booking_type Unused; kept for backward-compatible call sites.
		 * @param float  $total_amount Payable total after discounts.
		 * @return bool
		 */
		public static function is_payment_required( $booking_type, $total_amount ) {

			unset( $booking_type );

			return (float) $total_amount > 0;
		}

		/**
		 * Classify a ticket price as free or paid.
		 *
		 * @param float $ticket_price Ticket price.
		 * @return string
		 */
		public static function derive_booking_type_from_price( $ticket_price ) {

			return ( (float) $ticket_price > 0 ) ? 'paid' : 'free';
		}

		/**
		 * Calculate authoritative booking totals from event meta.
		 *
		 * Never trusts client-provided price, total, discount, or currency.
		 * Coupon codes are re-validated server-side against the computed subtotal.
		 *
		 * @param int    $event_id     Event ID.
		 * @param int    $quantity     Ticket quantity.
		 * @param string $coupon_code  Optional coupon code.
		 * @return array{
		 *   ticket_price: float,
		 *   quantity: int,
		 *   original_amount: float,
		 *   discount_amount: float,
		 *   total_amount: float,
		 *   currency: string,
		 *   coupon_id: int,
		 *   coupon_code: string,
		 *   coupon_error: string
		 * }
		 */
		public static function calculate_booking_totals( $event_id, $quantity, $coupon_code = '' ) {

			$event_id    = absint( $event_id );
			$quantity    = absint( $quantity );
			$coupon_code = sanitize_text_field( (string) $coupon_code );

			$ticket_price = (float) get_post_meta(
				$event_id,
				'_zozo_ticket_price',
				true
			);

			$currency = get_post_meta(
				$event_id,
				'_zozo_currency',
				true
			);

			if ( empty( $currency ) ) {
				$currency = 'USD';
			}

			$original_amount = round( $ticket_price * $quantity, 2 );
			$discount_amount = 0.0;
			$total_amount    = $original_amount;
			$coupon_id       = 0;
			$coupon_error    = '';

			if ( '' !== $coupon_code && class_exists( 'Zeventra_EB_Booking_Coupon' ) ) {

				$result = Zeventra_EB_Booking_Coupon::validate_coupon(
					$coupon_code,
					$event_id,
					$original_amount
				);

				if ( ! empty( $result['success'] ) ) {
					$coupon_id       = absint( $result['coupon_id'] );
					$discount_amount = round( (float) $result['discount'], 2 );
					$total_amount    = round( (float) $result['new_total'], 2 );
					$coupon_code     = isset( $result['coupon_code'] )
						? (string) $result['coupon_code']
						: $coupon_code;
				} else {
					$coupon_error = isset( $result['message'] )
						? (string) $result['message']
						: __( 'Invalid coupon code.', 'zeventra' );
					$coupon_code  = '';
				}
			}

			return array(
				'ticket_price'     => $ticket_price,
				'quantity'         => $quantity,
				'original_amount'  => $original_amount,
				'discount_amount'  => $discount_amount,
				'total_amount'     => max( 0, $total_amount ),
				'currency'         => sanitize_text_field( (string) $currency ),
				'coupon_id'        => $coupon_id,
				'coupon_code'      => $coupon_code,
				'coupon_error'     => $coupon_error,
			);
		}

		/**
		 * Maximum tickets a single booking may request.
		 *
		 * Uses available remaining seats (not raw capacity) and
		 * `_zozo_max_tickets` when configured. Empty/0 max tickets =
		 * unlimited per booking (capped only by available seats).
		 * Unlimited event capacity with no max-tickets setting falls
		 * back to 10 for UI/practical limits.
		 *
		 * @param int $event_id Event ID.
		 * @return int 0 when sold out / none available.
		 */
		public static function get_max_bookable_quantity( $event_id ) {

			$event_id = absint( $event_id );

			if ( ! $event_id ) {
				return 0;
			}

			$available = self::get_available_seats( $event_id );

			if ( $available <= 0 ) {
				return 0;
			}

			$max_tickets = get_post_meta(
				$event_id,
				'_zozo_max_tickets',
				true
			);

			$unlimited_per_booking = (
				'' === $max_tickets ||
				null === $max_tickets ||
				0 === absint( $max_tickets )
			);

			if ( $unlimited_per_booking ) {
				if ( PHP_INT_MAX === $available ) {
					return 10;
				}

				return (int) $available;
			}

			$max_tickets = absint( $max_tickets );

			if ( PHP_INT_MAX === $available ) {
				return $max_tickets;
			}

			return (int) min( $max_tickets, $available );
		}

		/**
		 * Sanitize an international phone number string.
		 *
		 * Preserves a leading +, digits, and common separators.
		 * Does not perform country-specific validation.
		 *
		 * @param string $phone Raw phone value.
		 * @return string
		 */
		public static function sanitize_phone( $phone ) {

			$phone = sanitize_text_field( (string) $phone );
			$phone = preg_replace( '/[^\d+\s\-()]/', '', $phone );
			$phone = preg_replace( '/\s+/', ' ', trim( (string) $phone ) );

			if ( false !== strpos( $phone, '+' ) ) {
				$phone = '+' . ltrim( str_replace( '+', '', $phone ) );
			}

			return $phone;
		}

		/**
		 * Lightweight phone format check (not country-specific).
		 *
		 * @param string $phone Sanitized phone value.
		 * @return bool
		 */
		public static function is_valid_phone( $phone ) {

			$phone = trim( (string) $phone );

			if ( '' === $phone ) {
				return false;
			}

			if ( ! preg_match( '/^\+?[\d\s\-()]+$/', $phone ) ) {
				return false;
			}

			$digits = preg_replace( '/\D/', '', $phone );
			$len    = strlen( (string) $digits );

			return ( $len >= 6 && $len <= 15 );
		}
	}

	/**
	 * Helper wrappers.
	 */

	function zozo_get_booking_count( $event_id ) {

		return Zeventra_EB_Booking_Functions::get_booking_count(
			$event_id
		);
	}

	function zozo_get_available_seats(
		$event_id
	) {

		return Zeventra_EB_Booking_Functions::get_available_seats(
			$event_id
		);
	}

	function zozo_can_book_event(
		$event_id
	) {

		return Zeventra_EB_Booking_Functions::can_book_event(
			$event_id
		);
	}

	function zozo_is_event_sold_out(
		$event_id
	) {

		return Zeventra_EB_Booking_Functions::is_event_sold_out(
			$event_id
		);
	}

	function zozo_get_checkedin_count(
		$event_id
	) {

		return Zeventra_EB_Booking_Functions::get_checkedin_count(
			$event_id
		);
	}
}