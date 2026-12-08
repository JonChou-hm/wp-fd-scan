<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpccf_Conditions' ) ) {
	class Wpccf_Conditions {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Evaluate conditions for a field.
		 *
		 * @param array $conditions Array of condition rules.
		 * @param string $logic 'and' or 'or'.
		 *
		 * @return bool Whether the field should be shown.
		 */
		public static function evaluate( $conditions, $logic = 'and' ) {
			if ( empty( $conditions ) ) {
				return true;
			}

			$results = [];

			foreach ( $conditions as $condition ) {
				$type      = $condition['type'] ?? '';
				$compare   = $condition['compare'] ?? 'equal';
				$value     = $condition['value'] ?? '';
				$value_arr = (array) ( $condition['value_arr'] ?? [] );

				$results[] = self::evaluate_single( $type, $compare, $value, $value_arr );
			}

			if ( $logic === 'or' ) {
				return in_array( true, $results, true );
			}

			// AND logic
			return ! in_array( false, $results, true );
		}

		/**
		 * Compare a numeric value using the given operator.
		 */
		protected static function compare_number( $actual, $compare, $expected ) {
			$actual   = (float) $actual;
			$expected = (float) $expected;

			switch ( $compare ) {
				case 'equal':
					return $actual === $expected;
				case 'not_equal':
					return $actual !== $expected;
				case 'greater':
					return $actual > $expected;
				case 'less':
					return $actual < $expected;
				case 'greater_equal':
					return $actual >= $expected;
				case 'less_equal':
					return $actual <= $expected;
				default:
					return false;
			}
		}

		/**
		 * Check if actual value(s) match expected value(s) using equal/not_equal.
		 */
		protected static function compare_contains( $actual_arr, $compare, $expected_arr ) {
			$intersection = array_intersect( $actual_arr, $expected_arr );
			$has_match    = ! empty( $intersection );

			return $compare === 'not_equal' ? ! $has_match : $has_match;
		}

		/**
		 * Evaluate a taxonomy condition against cart items.
		 */
		protected static function evaluate_taxonomy( $cart, $taxonomy, $compare, $value_arr ) {
			$cart_slugs = [];

			foreach ( $cart->get_cart() as $item ) {
				$terms = get_the_terms( $item['product_id'], $taxonomy );
				if ( $terms && ! is_wp_error( $terms ) ) {
					$cart_slugs = array_merge( $cart_slugs, wp_list_pluck( $terms, 'slug' ) );
				}
			}

			$cart_slugs = array_unique( $cart_slugs );

			return self::compare_contains( $cart_slugs, $compare, $value_arr );
		}

		/**
		 * Evaluate a single condition.
		 */
		protected static function evaluate_single( $type, $compare, $value, $value_arr ) {
			$cart = WC()->cart;

			if ( ! $cart ) {
				return true;
			}

			switch ( $type ) {
				// --- Cart numeric conditions ---
				case 'cart_subtotal':
					return self::compare_number( $cart->get_subtotal(), $compare, $value );

				case 'cart_total':
					return self::compare_number( $cart->get_total( 'edit' ), $compare, $value );

				case 'cart_count':
					return self::compare_number( $cart->get_cart_contents_count(), $compare, $value );

				case 'cart_weight':
					return self::compare_number( $cart->get_cart_contents_weight(), $compare, $value );

				// --- Products condition ---
				case 'products':
					$cart_product_ids = array_map( function ( $item ) {
						return (string) $item['product_id'];
					}, $cart->get_cart() );

					return self::compare_contains( $cart_product_ids, $compare, array_map( 'strval', $value_arr ) );

				// --- Shipping class (maps to product_shipping_class taxonomy) ---
				case 'shipping_class':
					return self::evaluate_taxonomy( $cart, 'product_shipping_class', $compare, $value_arr );

				// --- User conditions ---
				case 'user_role':
					$user_roles = is_user_logged_in() ? wp_get_current_user()->roles : [ 'wpccf_guest' ];

					return self::compare_contains( $user_roles, $compare, $value_arr );

				case 'user_logged_in':
					return is_user_logged_in();

				case 'user_not_logged_in':
					return ! is_user_logged_in();

				// --- Country conditions ---
				case 'billing_country':
					$country = WC()->customer ? WC()->customer->get_billing_country() : '';

					return self::compare_contains( [ $country ], $compare, $value_arr );

				case 'shipping_country':
					$country = WC()->customer ? WC()->customer->get_shipping_country() : '';

					return self::compare_contains( [ $country ], $compare, $value_arr );

				// --- Payment method ---
				case 'payment_method':
					$chosen = WC()->session ? WC()->session->get( 'chosen_payment_method' ) : '';

					return self::compare_contains( [ $chosen ], $compare, $value_arr );

				// --- Shipping method ---
				case 'shipping_method':
					$chosen = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : [];
					if ( ! is_array( $chosen ) ) {
						$chosen = [];
					}

					// Check if any chosen method starts with any of the expected methods
					$match = false;
					foreach ( $chosen as $method ) {
						foreach ( $value_arr as $expected ) {
							if ( strpos( $method, $expected ) !== false ) {
								$match = true;
								break 2;
							}
						}
					}

					return $compare === 'not_equal' ? ! $match : $match;

				// --- Time-based conditions (server-side only) ---
				case 'date_range':
					$parts = array_map( 'trim', explode( '~', $value ) );
					if ( count( $parts ) === 2 && ! empty( $parts[0] ) && ! empty( $parts[1] ) ) {
						$from = strtotime( $parts[0] );
						$to   = strtotime( $parts[1] );
						$now  = current_time( 'timestamp' );
						if ( $from !== false && $to !== false ) {
							return $now >= $from && $now <= $to + 86399;
						}
					}
					return false;

				case 'date_before':
					return ! empty( $value ) && strtotime( $value ) !== false && current_time( 'timestamp' ) < strtotime( $value );

				case 'date_after':
					return ! empty( $value ) && strtotime( $value ) !== false && current_time( 'timestamp' ) > strtotime( $value ) + 86399;

				case 'time_range':
					$parts = array_map( 'trim', explode( '~', $value ) );
					if ( count( $parts ) === 2 && ! empty( $parts[0] ) && ! empty( $parts[1] ) ) {
						$from = strtotime( $parts[0] );
						$to   = strtotime( $parts[1] );
						$now  = strtotime( current_time( 'H:i' ) );
						if ( $from !== false && $to !== false && $now !== false ) {
							if ( $from <= $to ) {
								return $now >= $from && $now <= $to;
							} else {
								// Overnight range (e.g., 22:00 ~ 06:00)
								return $now >= $from || $now <= $to;
							}
						}
					}
					return false;

				case 'time_before':
					return ! empty( $value ) && strtotime( $value ) !== false && strtotime( current_time( 'H:i' ) ) < strtotime( $value );

				case 'time_after':
					return ! empty( $value ) && strtotime( $value ) !== false && strtotime( current_time( 'H:i' ) ) > strtotime( $value );

				case 'weekly_every':
					return strtolower( current_time( 'D' ) ) === strtolower( $value );

				case 'monthly_every':
					return (int) current_time( 'j' ) === (int) $value;

				case 'month_no':
					return (int) current_time( 'n' ) === (int) $value;
			}

			// Checkout field value conditions (field:xxx)
			if ( strpos( $type, 'field:' ) === 0 ) {
				$field_key    = substr( $type, 6 ); // Remove 'field:' prefix
				$posted_value = null;

				// Try POST data first (during checkout submission)
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- Conditions are evaluated during WooCommerce checkout hooks (validation, fees, field rendering), which run only after WooCommerce verifies its own nonce. The value is sanitized and only compared against condition values; nothing is saved.
				if ( isset( $_POST[ $field_key ] ) ) {
					$raw = wp_unslash( $_POST[ $field_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below
					if ( is_array( $raw ) ) {
						$posted_value = array_map( 'sanitize_text_field', $raw );
					} else {
						$posted_value = sanitize_text_field( $raw );
					}
				}
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				// Try session data (during AJAX updates)
				elseif ( WC()->session ) {
					$session_fields = WC()->session->get( 'wpccf_posted_fields', [] );
					if ( isset( $session_fields[ $field_key ] ) ) {
						$posted_value = $session_fields[ $field_key ];
					}
				}

				if ( $posted_value === null ) {
					$posted_value = '';
				}

				// Match logic — supports array (multi-select/multi-checkbox) and wildcard
				$match = false;

				if ( is_array( $posted_value ) ) {
					// Check if any selected value matches
					foreach ( $posted_value as $pv ) {
						if ( strpos( $value, '*' ) !== false ) {
							$pattern = '/^' . str_replace( '\*', '.*', preg_quote( $value, '/' ) ) . '$/i';
							if ( preg_match( $pattern, $pv ) ) {
								$match = true;
								break;
							}
						} elseif ( $pv === $value ) {
							$match = true;
							break;
						}
					}
				} else {
					if ( strpos( $value, '*' ) !== false ) {
						$pattern = '/^' . str_replace( '\*', '.*', preg_quote( $value, '/' ) ) . '$/i';
						$match   = (bool) preg_match( $pattern, $posted_value );
					} else {
						$match = ( $posted_value === $value );
					}
				}

				return $compare === 'not_equal' ? ! $match : $match;
			}

			// Dynamic taxonomy check (product_cat, product_tag, pa_color, pa_size, etc.)
			if ( taxonomy_exists( $type ) ) {
				return self::evaluate_taxonomy( $cart, $type, $compare, $value_arr );
			}

			return true;
		}

		/**
		 * Get conditions data for frontend JS evaluation.
		 */
		public static function get_frontend_conditions( $fields, $section ) {
			$conditions_data = [];

			foreach ( $fields as $key => $field ) {
				if ( ! empty( $field['conditions'] ) ) {
					$conditions_data[ $key ] = [
						'conditions' => $field['conditions'],
						'logic'      => $field['conditions_logic'] ?? 'and',
						'action'     => $field['conditions_action'] ?? 'show',
					];
				}
			}

			return $conditions_data;
		}
	}
}
