<?php
/**
 * Local fraud risk evaluation, duplicate cooldown detection, and customer history engine.
 *
 * Uses WooCommerce CRUD and wc_get_orders() exclusively for full HPOS and Legacy compatibility.
 *
 * @package CODFraudDuplicateOrderGuardForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates checkout risk rules and calculates per-order risk scores locally.
 *
 * @since 1.0.0
 */
class CFDG_Risk_Engine {

	/**
	 * Per-request cache of customer history stats to avoid duplicate order queries.
	 *
	 * @since 1.0.0
	 * @var array<string, array<string, int>>
	 */
	private static $history_cache = array();

	/**
	 * Build a transient key for fast O(1) duplicate cooldown locks.
	 *
	 * @since 1.0.0
	 * @param string $type  Identifier type (phone|email|ip).
	 * @param string $value Normalized identifier value.
	 * @return string
	 */
	private static function get_cooldown_transient_key( $type, $value ) {
		return 'cfdg_cd_' . substr( hash( 'sha256', sanitize_key( $type ) . '|' . (string) $value ), 0, 24 );
	}

	/**
	 * Store short-lived cooldown transients when a new order is placed.
	 *
	 * Prevents race-condition double submits and scales cleanly on high-volume stores.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order Newly placed WooCommerce order.
	 * @return void
	 */
	public static function record_cooldown_fingerprint( $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$settings = CFDG_Plugin::get_settings();
		if ( empty( $settings['enable_cooldown'] ) ) {
			return;
		}

		$minutes = max( 1, absint( $settings['cooldown_minutes'] ) );
		$ttl     = $minutes * MINUTE_IN_SECONDS;
		$payload = array(
			'order_id' => absint( $order->get_id() ),
			'total'    => round( (float) $order->get_total(), 2 ),
			'time'     => time(),
		);

		$norm_phone = CFDG_Plugin::normalize_phone( (string) $order->get_billing_phone() );
		$norm_email = CFDG_Plugin::normalize_email( (string) $order->get_billing_email() );
		$norm_ip    = CFDG_Plugin::normalize_ip( (string) $order->get_customer_ip_address() );

		if ( '' !== $norm_phone ) {
			set_transient( self::get_cooldown_transient_key( 'phone', $norm_phone ), $payload, $ttl );
		}

		if ( '' !== $norm_email ) {
			set_transient( self::get_cooldown_transient_key( 'email', $norm_email ), $payload, $ttl );
		}

		if ( '' !== $norm_ip ) {
			set_transient( self::get_cooldown_transient_key( 'ip', $norm_ip ), $payload, $ttl );
		}
	}

	/**
	 * Check transient cooldown fingerprints before querying the database.
	 *
	 * @since 1.0.0
	 * @param string $phone            Customer billing phone.
	 * @param string $email            Customer billing email.
	 * @param string $ip               Customer IP address.
	 * @param int    $cooldown_minutes Cooldown window in minutes.
	 * @param string $cooldown_mode    strict or same_total.
	 * @param float  $cart_total       Current cart/order total.
	 * @param int    $exclude_order_id Optional order ID to exclude.
	 * @return bool
	 */
	public static function has_cooldown_transient_match( $phone, $email, $ip, $cooldown_minutes, $cooldown_mode, $cart_total, $exclude_order_id = 0 ) {
		$settings    = CFDG_Plugin::get_settings();
		$check_phone = ! empty( $settings['cooldown_check_phone'] );
		$check_email = ! empty( $settings['cooldown_check_email'] );
		$check_ip    = ! empty( $settings['cooldown_check_ip'] );

		$keys = array();
		if ( $check_phone ) {
			$norm_phone = CFDG_Plugin::normalize_phone( $phone );
			if ( '' !== $norm_phone ) {
				$keys[] = self::get_cooldown_transient_key( 'phone', $norm_phone );
			}
		}

		if ( $check_email ) {
			$norm_email = CFDG_Plugin::normalize_email( $email );
			if ( '' !== $norm_email ) {
				$keys[] = self::get_cooldown_transient_key( 'email', $norm_email );
			}
		}

		if ( $check_ip ) {
			$norm_ip = CFDG_Plugin::normalize_ip( $ip );
			if ( '' !== $norm_ip ) {
				$keys[] = self::get_cooldown_transient_key( 'ip', $norm_ip );
			}
		}

		if ( empty( $keys ) ) {
			return false;
		}

		$cutoff = time() - ( max( 1, absint( $cooldown_minutes ) ) * MINUTE_IN_SECONDS );

		foreach ( $keys as $transient_key ) {
			$data = get_transient( $transient_key );
			if ( ! is_array( $data ) || empty( $data['time'] ) ) {
				continue;
			}

			$recorded_order_id = isset( $data['order_id'] ) ? absint( $data['order_id'] ) : 0;
			if ( $exclude_order_id > 0 && $recorded_order_id === $exclude_order_id ) {
				continue;
			}

			if ( absint( $data['time'] ) < $cutoff ) {
				continue;
			}

			if ( 'same_total' === $cooldown_mode ) {
				$recorded_total = isset( $data['total'] ) ? (float) $data['total'] : 0.0;
				if ( abs( $recorded_total - (float) $cart_total ) > 0.01 ) {
					continue;
				}
			}

			return true;
		}

		return false;
	}

	/**
	 * Build common billing phone lookup variants for indexed WooCommerce order queries.
	 *
	 * Includes the store's base country calling code (e.g. +8801712345678 and 8801712345678)
	 * so local and international historical orders match directly via indexed queries.
	 *
	 * @since 1.0.0
	 * @param string $phone      Raw billing phone.
	 * @param string $norm_phone Normalized trailing digits.
	 * @return array<int, string>
	 */
	private static function get_phone_query_candidates( $phone, $norm_phone ) {
		$raw_phone   = trim( (string) $phone );
		$digits_only = preg_replace( '/\D+/', '', $raw_phone );
		$digits_only = is_string( $digits_only ) ? $digits_only : '';

		$candidates = array(
			$raw_phone,
			$digits_only,
			'' !== $digits_only ? '+' . $digits_only : '',
			$norm_phone,
			'' !== $norm_phone ? '0' . $norm_phone : '',
		);

		$calling_code = self::get_store_calling_code();
		if ( '' !== $calling_code && '' !== $norm_phone ) {
			$candidates[] = '+' . $calling_code . $norm_phone;
			$candidates[] = $calling_code . $norm_phone;
			$candidates[] = '+' . $calling_code . '0' . $norm_phone;
			$candidates[] = $calling_code . '0' . $norm_phone;
		}

		return array_values( array_unique( array_filter( $candidates ) ) );
	}

	/**
	 * Return digits-only calling code for the store's base country (e.g. 880, 91, 1).
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function get_store_calling_code() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! isset( WC()->countries ) ) {
			return '';
		}

		if ( ! method_exists( WC()->countries, 'get_base_country' ) || ! method_exists( WC()->countries, 'get_country_calling_code' ) ) {
			return '';
		}

		$base_country = (string) WC()->countries->get_base_country();
		if ( '' === $base_country ) {
			return '';
		}

		$raw_code = WC()->countries->get_country_calling_code( $base_country );
		if ( is_array( $raw_code ) ) {
			$raw_code = reset( $raw_code );
		}

		$digits = preg_replace( '/\D+/', '', (string) $raw_code );
		return is_string( $digits ) ? $digits : '';
	}

	/**
	 * Check whether a customer's phone, email, or IP matches a newline-separated list.
	 *
	 * @since 1.0.0
	 * @param string $list_text Newline-separated list of phones, emails, or IPs.
	 * @param string $phone     Customer billing phone.
	 * @param string $email     Customer billing email.
	 * @param string $ip        Customer IP address.
	 * @return bool
	 */
	public static function matches_list( $list_text, $phone, $email, $ip ) {
		$entries = CFDG_Plugin::parse_list_lines( $list_text );
		if ( empty( $entries ) ) {
			return false;
		}

		$norm_phone = CFDG_Plugin::normalize_phone( $phone );
		$norm_email = CFDG_Plugin::normalize_email( $email );
		$norm_ip    = CFDG_Plugin::normalize_ip( $ip );

		foreach ( $entries as $entry ) {
			$lower = strtolower( $entry );

			if ( '' !== $norm_email && $lower === $norm_email ) {
				return true;
			}

			if ( '' !== $norm_ip && false !== filter_var( $entry, FILTER_VALIDATE_IP ) && $lower === $norm_ip ) {
				return true;
			}

			if ( '' !== $norm_phone && false === strpos( $entry, '@' ) && false === filter_var( $entry, FILTER_VALIDATE_IP ) ) {
				$entry_phone = CFDG_Plugin::normalize_phone( $entry );
				if ( '' !== $entry_phone && $entry_phone === $norm_phone ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Find recent orders placed within the cooldown window that match phone, email, or IP.
	 *
	 * @since 1.0.0
	 * @param string $phone            Customer billing phone.
	 * @param string $email            Customer billing email.
	 * @param string $ip               Customer IP address.
	 * @param int    $cooldown_minutes Cooldown window in minutes.
	 * @param int    $exclude_order_id Optional order ID to exclude.
	 * @return array<int, WC_Order>
	 */
	public static function find_recent_matching_orders( $phone, $email, $ip, $cooldown_minutes, $exclude_order_id = 0 ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$settings    = CFDG_Plugin::get_settings();
		$check_phone = ! empty( $settings['cooldown_check_phone'] );
		$check_email = ! empty( $settings['cooldown_check_email'] );
		$check_ip    = ! empty( $settings['cooldown_check_ip'] );

		$norm_phone = $check_phone ? CFDG_Plugin::normalize_phone( $phone ) : '';
		$norm_email = $check_email ? CFDG_Plugin::normalize_email( $email ) : '';
		$norm_ip    = $check_ip ? CFDG_Plugin::normalize_ip( $ip ) : '';

		if ( '' === $norm_phone && '' === $norm_email && '' === $norm_ip ) {
			return array();
		}

		$minutes         = max( 1, absint( $cooldown_minutes ) );
		$cutoff          = time() - ( $minutes * MINUTE_IN_SECONDS );
		$active_statuses = array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed' );
		$bare_statuses   = array( 'pending', 'processing', 'on-hold', 'completed' );
		$matches         = array();

		// 1. Targeted indexed query by billing email.
		if ( '' !== $norm_email ) {
			$email_orders = wc_get_orders(
				array(
					'type'          => 'shop_order',
					'billing_email' => $norm_email,
					'limit'         => 20,
					'status'        => $active_statuses,
					'date_created'  => '>=' . $cutoff,
					'orderby'       => 'date',
					'order'         => 'DESC',
				)
			);

			if ( is_array( $email_orders ) ) {
				foreach ( $email_orders as $order ) {
					if ( is_a( $order, 'WC_Order' ) && ( $exclude_order_id <= 0 || $order->get_id() !== $exclude_order_id ) ) {
						$matches[ $order->get_id() ] = $order;
					}
				}
			}
		}

		// 2. Targeted indexed query by customer IP address.
		if ( '' !== $norm_ip ) {
			$ip_orders = wc_get_orders(
				array(
					'type'                => 'shop_order',
					'customer_ip_address' => $norm_ip,
					'limit'               => 20,
					'status'              => $active_statuses,
					'date_created'        => '>=' . $cutoff,
					'orderby'             => 'date',
					'order'               => 'DESC',
				)
			);

			if ( is_array( $ip_orders ) ) {
				foreach ( $ip_orders as $order ) {
					if ( is_a( $order, 'WC_Order' ) && ( $exclude_order_id <= 0 || $order->get_id() !== $exclude_order_id ) ) {
						$matches[ $order->get_id() ] = $order;
					}
				}
			}
		}

		// 3. Targeted phone lookup via indexed variants + hashed normalized-phone index.
		if ( '' !== $norm_phone ) {
			foreach ( self::get_phone_query_candidates( $phone, $norm_phone ) as $candidate ) {
				$phone_orders = wc_get_orders(
					array(
						'type'          => 'shop_order',
						'billing_phone' => $candidate,
						'limit'         => 20,
						'status'        => $active_statuses,
						'date_created'  => '>=' . $cutoff,
						'orderby'       => 'date',
						'order'         => 'DESC',
					)
				);

				if ( is_array( $phone_orders ) ) {
					foreach ( $phone_orders as $order ) {
						if ( is_a( $order, 'WC_Order' ) && ( $exclude_order_id <= 0 || $order->get_id() !== $exclude_order_id ) ) {
							$matches[ $order->get_id() ] = $order;
						}
					}
				}
			}

			$indexed_ids = array_slice( CFDG_Plugin::get_indexed_order_ids_for_phone( $phone ), 0, 15 );
			foreach ( $indexed_ids as $indexed_id ) {
				if ( isset( $matches[ $indexed_id ] ) || ( $exclude_order_id > 0 && $indexed_id === $exclude_order_id ) ) {
					continue;
				}

				$order = wc_get_order( $indexed_id );
				if ( ! is_a( $order, 'WC_Order' ) || ! in_array( $order->get_status(), $bare_statuses, true ) ) {
					continue;
				}

				$date_created = $order->get_date_created();
				if ( $date_created && $date_created->getTimestamp() >= $cutoff ) {
					$matches[ $indexed_id ] = $order;
				}
			}

			// Fallback recent scan for pre-existing orders with non-standard phone formatting.
			if ( empty( $matches ) ) {
				$recent_orders = wc_get_orders(
					array(
						'type'         => 'shop_order',
						'limit'        => 40,
						'status'       => $active_statuses,
						'date_created' => '>=' . $cutoff,
						'orderby'      => 'date',
						'order'        => 'DESC',
					)
				);

				if ( is_array( $recent_orders ) ) {
					foreach ( $recent_orders as $order ) {
						if ( ! is_a( $order, 'WC_Order' ) ) {
							continue;
						}
						$order_id = $order->get_id();
						if ( $exclude_order_id > 0 && $order_id === $exclude_order_id ) {
							continue;
						}
						if ( CFDG_Plugin::normalize_phone( $order->get_billing_phone() ) === $norm_phone ) {
							$matches[ $order_id ] = $order;
						}
					}
				}
			}
		}

		return array_values( $matches );
	}

	/**
	 * Gather historical order counts for a customer using HPOS-safe wc_get_orders() queries.
	 *
	 * @since 1.0.0
	 * @param string $phone            Customer billing phone.
	 * @param string $email            Customer billing email.
	 * @param int    $exclude_order_id Optional order ID to exclude.
	 * @return array<string, int>
	 */
	public static function get_customer_history_stats( $phone, $email, $exclude_order_id = 0 ) {
		$stats = array(
			'total'      => 0,
			'completed'  => 0,
			'risk_count' => 0,
			'recent_24h' => 0,
		);

		if ( ! function_exists( 'wc_get_orders' ) ) {
			return $stats;
		}

		$settings      = CFDG_Plugin::get_settings();
		$risk_statuses = is_array( $settings['rto_statuses'] ) ? $settings['rto_statuses'] : array( 'cancelled', 'failed', 'refunded' );
		$norm_email    = CFDG_Plugin::normalize_email( $email );
		$norm_phone    = CFDG_Plugin::normalize_phone( $phone );
		$raw_phone     = trim( (string) $phone );

		$cache_key = implode(
			'|',
			array(
				$norm_phone,
				$norm_email,
				(string) absint( $exclude_order_id ),
				implode( ',', $risk_statuses ),
			)
		);

		if ( isset( self::$history_cache[ $cache_key ] ) ) {
			return self::$history_cache[ $cache_key ];
		}

		$orders_by_id = array();

		// Query by billing email (indexed in both HPOS and Legacy).
		if ( '' !== $norm_email ) {
			$email_orders = wc_get_orders(
				array(
					'type'          => 'shop_order',
					'billing_email' => $norm_email,
					'limit'         => 100,
					'orderby'       => 'date',
					'order'         => 'DESC',
				)
			);

			if ( is_array( $email_orders ) ) {
				foreach ( $email_orders as $order ) {
					if ( is_a( $order, 'WC_Order' ) ) {
						$orders_by_id[ $order->get_id() ] = $order;
					}
				}
			}
		}

		// Query by billing phone variants + hashed normalized-phone order index.
		if ( '' !== $norm_phone ) {
			$phone_candidates = self::get_phone_query_candidates( $raw_phone, $norm_phone );

			foreach ( $phone_candidates as $candidate ) {
				$phone_orders = wc_get_orders(
					array(
						'type'          => 'shop_order',
						'billing_phone' => $candidate,
						'limit'         => 100,
						'orderby'       => 'date',
						'order'         => 'DESC',
					)
				);

				if ( is_array( $phone_orders ) ) {
					foreach ( $phone_orders as $order ) {
						if ( is_a( $order, 'WC_Order' ) ) {
							$orders_by_id[ $order->get_id() ] = $order;
						}
					}
				}
			}

			// Lookup historical order IDs stored in the hashed normalized-phone index (matches older formatted numbers).
			foreach ( CFDG_Plugin::get_indexed_order_ids_for_phone( $raw_phone ) as $indexed_id ) {
				if ( isset( $orders_by_id[ $indexed_id ] ) ) {
					continue;
				}
				$indexed_order = wc_get_order( $indexed_id );
				if ( is_a( $indexed_order, 'WC_Order' ) ) {
					$orders_by_id[ $indexed_id ] = $indexed_order;
				}
			}

			// Fallback scan of the latest 50 orders for pre-existing orders with non-standard phone formatting.
			$recent_pool = wc_get_orders(
				array(
					'type'    => 'shop_order',
					'limit'   => 50,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);

			if ( is_array( $recent_pool ) ) {
				foreach ( $recent_pool as $order ) {
					if ( ! is_a( $order, 'WC_Order' ) ) {
						continue;
					}
					if ( CFDG_Plugin::normalize_phone( $order->get_billing_phone() ) === $norm_phone ) {
						$orders_by_id[ $order->get_id() ] = $order;
					}
				}
			}
		}

		$day_ago = time() - DAY_IN_SECONDS;

		foreach ( $orders_by_id as $order_id => $order ) {
			if ( $exclude_order_id > 0 && $order_id === $exclude_order_id ) {
				continue;
			}

			++$stats['total'];

			$status = $order->get_status();
			if ( 'completed' === $status ) {
				++$stats['completed'];
			}

			if ( in_array( $status, $risk_statuses, true ) ) {
				++$stats['risk_count'];
			}

			$date_created = $order->get_date_created();
			if ( $date_created && $date_created->getTimestamp() >= $day_ago ) {
				++$stats['recent_24h'];
			}
		}

		self::$history_cache[ $cache_key ] = $stats;

		return $stats;
	}

	/**
	 * Evaluate all configured checkout guard rules for a checkout request.
	 *
	 * Returns an array with keys:
	 * - allowed (bool)
	 * - rule (string)
	 * - action (string: allow|restrict_cod|block_checkout)
	 * - message (string)
	 * - reason (string)
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $context Checkout attributes.
	 * @return array<string, mixed>
	 */
	public static function evaluate_checkout( $context ) {
		$settings = CFDG_Plugin::get_settings();

		$phone            = isset( $context['phone'] ) ? (string) $context['phone'] : '';
		$email            = isset( $context['email'] ) ? (string) $context['email'] : '';
		$ip               = isset( $context['ip'] ) ? (string) $context['ip'] : CFDG_Plugin::get_client_ip();
		$payment_method   = isset( $context['payment_method'] ) ? sanitize_key( (string) $context['payment_method'] ) : '';
		$cart_total       = isset( $context['cart_total'] ) ? (float) $context['cart_total'] : 0.0;
		$exclude_order_id = isset( $context['exclude_order_id'] ) ? absint( $context['exclude_order_id'] ) : 0;
		$skip_cooldown    = ! empty( $context['skip_cooldown'] );
		$is_cod           = ( 'cod' === $payment_method );

		$allow_result = array(
			'allowed' => true,
			'rule'    => 'none',
			'action'  => 'allow',
			'message' => '',
			'reason'  => '',
		);

		// 1. VIP Allowlist always bypasses all restrictions.
		if ( self::matches_list( (string) $settings['allowlist_entries'], $phone, $email, $ip ) ) {
			return $allow_result;
		}

		// 2. Manual Blocklist.
		if ( self::matches_list( (string) $settings['blocklist_entries'], $phone, $email, $ip ) ) {
			$block_action = 'block_checkout' === $settings['blocklist_action'] ? 'block_checkout' : 'restrict_cod';

			if ( 'block_checkout' === $block_action || $is_cod ) {
				$block_message = 'block_checkout' === $block_action
					? (string) $settings['blocklist_block_message']
					: (string) $settings['blocklist_message'];

				return array(
					'allowed' => false,
					'rule'    => 'blocklist',
					'action'  => $block_action,
					'message' => $block_message,
					'reason'  => __( 'Matched manual blocklist', 'codnoxa-cod-order-guard-for-woocommerce' ),
				);
			}
		}

		// 3. Duplicate Order Cooldown Guard (skipped during COD-availability display checks).
		if ( ! $skip_cooldown && ! empty( $settings['enable_cooldown'] ) ) {
			$cooldown_minutes = max( 1, absint( $settings['cooldown_minutes'] ) );
			$cooldown_mode    = 'same_total' === $settings['cooldown_mode'] ? 'same_total' : 'strict';
			$cooldown_hit     = self::has_cooldown_transient_match(
				$phone,
				$email,
				$ip,
				$cooldown_minutes,
				$cooldown_mode,
				$cart_total,
				$exclude_order_id
			);

			if ( ! $cooldown_hit ) {
				$recent_matches = self::find_recent_matching_orders( $phone, $email, $ip, $cooldown_minutes, $exclude_order_id );

				foreach ( $recent_matches as $recent_order ) {
					if ( 'same_total' === $cooldown_mode ) {
						$order_total = (float) $recent_order->get_total();
						if ( abs( $order_total - $cart_total ) > 0.01 ) {
							continue;
						}
					}

					$cooldown_hit = true;
					break;
				}
			}

			if ( $cooldown_hit ) {
				return array(
					'allowed' => false,
					'rule'    => 'cooldown',
					'action'  => 'block_checkout',
					'message' => (string) $settings['cooldown_message'],
					'reason'  => sprintf(
						/* translators: %d: cooldown window in minutes */
						__( 'Duplicate order attempted within %d-minute cooldown', 'codnoxa-cod-order-guard-for-woocommerce' ),
						$cooldown_minutes
					),
				);
			}
		}

		// 4. COD Order Amount Limits.
		if ( $is_cod && ! empty( $settings['enable_cod_limits'] ) ) {
			$max_amount = (float) $settings['cod_max_amount'];
			$min_amount = (float) $settings['cod_min_amount'];

			if ( $max_amount > 0 && $cart_total > $max_amount ) {
				return array(
					'allowed' => false,
					'rule'    => 'cod_max_amount',
					'action'  => 'restrict_cod',
					'message' => (string) $settings['cod_limit_message'],
					'reason'  => __( 'Cart total exceeds maximum COD limit', 'codnoxa-cod-order-guard-for-woocommerce' ),
				);
			}

			if ( $min_amount > 0 && $cart_total < $min_amount ) {
				return array(
					'allowed' => false,
					'rule'    => 'cod_min_amount',
					'action'  => 'restrict_cod',
					'message' => (string) $settings['cod_limit_message'],
					'reason'  => __( 'Cart total is below minimum COD limit', 'codnoxa-cod-order-guard-for-woocommerce' ),
				);
			}
		}

		// 5. Smart RTO / Repeat-Cancelled Customer Guard.
		if ( ! empty( $settings['enable_rto_guard'] ) ) {
			$rto_threshold   = max( 1, absint( $settings['rto_threshold'] ) );
			$trust_completed = absint( $settings['rto_trust_completed'] );
			$rto_action      = 'block_checkout' === $settings['rto_action'] ? 'block_checkout' : 'restrict_cod';

			if ( 'block_checkout' === $rto_action || $is_cod ) {
				$history = self::get_customer_history_stats( $phone, $email, $exclude_order_id );

				$is_trusted_loyal = ( $trust_completed > 0 && $history['completed'] >= $trust_completed );

				if ( ! $is_trusted_loyal && $history['risk_count'] >= $rto_threshold ) {
					$message = 'block_checkout' === $rto_action
						? (string) $settings['rto_block_message']
						: (string) $settings['rto_cod_message'];

					return array(
						'allowed' => false,
						'rule'    => 'rto_history',
						'action'  => $rto_action,
						'message' => $message,
						'reason'  => sprintf(
							/* translators: %d: number of previous uncompleted orders */
							__( 'Customer has %d prior cancelled/failed/refunded orders', 'codnoxa-cod-order-guard-for-woocommerce' ),
							absint( $history['risk_count'] )
						),
					);
				}
			}
		}

		return $allow_result;
	}

	/**
	 * Determine whether COD should be hidden on checkout for the current customer/cart.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $context Checkout attributes.
	 * @return array<string, mixed> Evaluation array (restricted bool + message).
	 */
	public static function evaluate_cod_availability( $context ) {
		$context['payment_method'] = 'cod';
		$context['skip_cooldown']  = true;
		$result                    = self::evaluate_checkout( $context );

		if ( ! $result['allowed'] && 'restrict_cod' === $result['action'] ) {
			return array(
				'restricted' => true,
				'rule'       => $result['rule'],
				'message'    => $result['message'],
			);
		}

		return array(
			'restricted' => false,
			'rule'       => 'none',
			'message'    => '',
		);
	}

	/**
	 * Calculate and persist the fraud risk score, level, and breakdown for a WooCommerce order.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order WooCommerce order object.
	 * @return array<string, mixed>
	 */
	public static function score_and_save_order( $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return array(
				'score'   => 0,
				'level'   => 'low',
				'reasons' => array(),
			);
		}

		$settings = CFDG_Plugin::get_settings();
		$phone    = $order->get_billing_phone();
		$email    = $order->get_billing_email();
		$ip       = $order->get_customer_ip_address();
		$is_cod   = ( 'cod' === $order->get_payment_method() );
		$total    = (float) $order->get_total();

		$score   = 0;
		$reasons = array();

		// VIP Allowlist override.
		if ( self::matches_list( (string) $settings['allowlist_entries'], $phone, $email, $ip ) ) {
			$reasons[] = __( 'Matched VIP Allowlist (trusted customer).', 'codnoxa-cod-order-guard-for-woocommerce' );
			$result    = array(
				'score'   => 0,
				'level'   => 'low',
				'reasons' => $reasons,
			);
			self::persist_order_risk_meta( $order, $result );
			return $result;
		}

		// Manual Blocklist check.
		if ( self::matches_list( (string) $settings['blocklist_entries'], $phone, $email, $ip ) ) {
			$score    += 60;
			$reasons[] = __( 'Customer phone, email, or IP is on the Manual Blocklist (+60).', 'codnoxa-cod-order-guard-for-woocommerce' );
		}

		// Historical order behavior.
		$history = self::get_customer_history_stats( $phone, $email, $order->get_id() );

		if ( $history['risk_count'] > 0 ) {
			$risk_points = min( 60, $history['risk_count'] * 25 );
			$score      += $risk_points;
			$reasons[]   = sprintf(
				/* translators: 1: number of uncompleted orders, 2: risk points added */
				__( '%1$d prior cancelled/failed/refunded order(s) found (+%2$d).', 'codnoxa-cod-order-guard-for-woocommerce' ),
				absint( $history['risk_count'] ),
				absint( $risk_points )
			);
		}

		if ( $is_cod && 0 === $history['total'] ) {
			$score    += 20;
			$reasons[] = __( 'First-time Cash on Delivery customer (+20).', 'codnoxa-cod-order-guard-for-woocommerce' );
		}

		$high_value = (float) $settings['high_value_threshold'];
		if ( $is_cod && $high_value > 0 && $total >= $high_value ) {
			$score    += 25;
			$reasons[] = __( 'High-value Cash on Delivery order (+25).', 'codnoxa-cod-order-guard-for-woocommerce' );
		}

		if ( $history['recent_24h'] > 0 ) {
			$score    += 20;
			$reasons[] = sprintf(
				/* translators: %d: count of other orders in the last 24 hours */
				__( '%d other order(s) from the same customer in the last 24 hours (+20).', 'codnoxa-cod-order-guard-for-woocommerce' ),
				absint( $history['recent_24h'] )
			);
		}

		if ( $history['completed'] >= 2 ) {
			$score    -= 25;
			$reasons[] = sprintf(
				/* translators: %d: count of completed orders */
				__( 'Returning customer with %d completed orders (-25).', 'codnoxa-cod-order-guard-for-woocommerce' ),
				absint( $history['completed'] )
			);
		}

		$score = max( 0, min( 100, (int) $score ) );

		if ( $score >= 70 ) {
			$level = 'high';
		} elseif ( $score >= 35 ) {
			$level = 'medium';
		} else {
			$level = 'low';
		}

		if ( empty( $reasons ) ) {
			$reasons[] = __( 'No risk signals detected.', 'codnoxa-cod-order-guard-for-woocommerce' );
		}

		$result = array(
			'score'   => $score,
			'level'   => $level,
			'reasons' => $reasons,
		);

		self::persist_order_risk_meta( $order, $result );

		return $result;
	}

	/**
	 * Persist risk score metadata onto the order via WooCommerce CRUD (HPOS + Legacy safe).
	 *
	 * @since 1.0.0
	 * @param WC_Order             $order  WooCommerce order object.
	 * @param array<string, mixed> $result Risk evaluation result.
	 * @return void
	 */
	private static function persist_order_risk_meta( $order, $result ) {
		$order->update_meta_data( '_cfdg_risk_score', absint( $result['score'] ) );
		$order->update_meta_data( '_cfdg_risk_level', sanitize_key( (string) $result['level'] ) );
		$order->update_meta_data( '_cfdg_risk_reasons', array_map( 'sanitize_text_field', (array) $result['reasons'] ) );
		$order->update_meta_data( '_cfdg_risk_scored', 'yes' );
		$order->save();
	}

	/**
	 * Return display labels for risk levels.
	 *
	 * @since 1.0.0
	 * @param string $level Risk level key: low, medium, high.
	 * @return string
	 */
	public static function get_risk_level_label( $level ) {
		$labels = array(
			'low'    => __( 'Low Risk', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'medium' => __( 'Medium Risk', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'high'   => __( 'High Risk', 'codnoxa-cod-order-guard-for-woocommerce' ),
		);

		$key = sanitize_key( (string) $level );
		return isset( $labels[ $key ] ) ? $labels[ $key ] : __( 'Not Scored', 'codnoxa-cod-order-guard-for-woocommerce' );
	}
}
