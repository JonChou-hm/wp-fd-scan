<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Webhook' ) ) {
	class Wpcsq_Webhook {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			// Hook into quiz completion
			add_action( 'wpcsq_quiz_completed', [ $this, 'on_quiz_completed' ], 10, 5 );

			// Hook into add-to-cart conversion
			add_action( 'wpcsq_conversion_tracked', [ $this, 'on_conversion' ], 10, 3 );

			// Hook into WooCommerce coupon usage (detect our coupons)
			add_action( 'woocommerce_coupon_increase_usage_count', [ $this, 'on_coupon_used' ], 10, 3 );

			// Async dispatch handler
			add_action( 'wpcsq_dispatch_webhook', [ $this, 'dispatch' ], 10, 3 );
		}

		/**
		 * Check if webhooks are enabled and have a valid URL.
		 */
		private function is_enabled() {
			$url = Wpcsq_Helper::get_setting( 'webhook_url', '' );

			return ! empty( $url ) && filter_var( $url, FILTER_VALIDATE_URL );
		}

		/**
		 * Get enabled webhook events.
		 */
		private function get_enabled_events() {
			$events = Wpcsq_Helper::get_setting( 'webhook_events', [] );

			return is_array( $events ) ? $events : [];
		}

		/**
		 * Check if a specific event is enabled.
		 */
		private function is_event_enabled( $event ) {
			return in_array( $event, $this->get_enabled_events(), true );
		}

		/**
		 * Fire webhook for quiz completion.
		 */
		public function on_quiz_completed( $quiz_id, $session_key, $answers, $product_ids, $email ) {
			if ( ! $this->is_enabled() || ! $this->is_event_enabled( 'quiz.completed' ) ) {
				return;
			}

			$quiz = Wpcsq_Quiz::get_quiz( $quiz_id );

			$payload = [
				'event'       => 'quiz.completed',
				'timestamp'   => current_time( 'c' ),
				'quiz'        => [
					'id'    => $quiz_id,
					'title' => $quiz ? $quiz['title'] : '',
				],
				'user'        => $this->build_user_data( $email ),
				'answers'     => $answers,
				'results'     => [
					'product_ids' => array_values( $product_ids ),
					'count'       => count( $product_ids ),
				],
				'session_key' => $session_key,
			];

			$this->schedule( 'quiz.completed', $payload );
		}

		/**
		 * Fire webhook for add-to-cart conversion.
		 */
		public function on_conversion( $quiz_id, $product_id, $session_key ) {
			if ( ! $this->is_enabled() || ! $this->is_event_enabled( 'quiz.conversion' ) ) {
				return;
			}

			$quiz    = Wpcsq_Quiz::get_quiz( $quiz_id );
			$product = wc_get_product( $product_id );

			$payload = [
				'event'       => 'quiz.conversion',
				'timestamp'   => current_time( 'c' ),
				'quiz'        => [
					'id'    => $quiz_id,
					'title' => $quiz ? $quiz['title'] : '',
				],
				'product'     => [
					'id'    => $product_id,
					'name'  => $product ? $product->get_name() : '',
					'price' => $product ? $product->get_price() : 0,
					'sku'   => $product ? $product->get_sku() : '',
				],
				'user'        => $this->build_user_data(),
				'session_key' => $session_key,
			];

			$this->schedule( 'quiz.conversion', $payload );
		}

		/**
		 * Fire webhook when a quiz-generated coupon is used.
		 */
		public function on_coupon_used( $coupon_id, $old_count, $new_count ) {
			if ( ! $this->is_enabled() || ! $this->is_event_enabled( 'quiz.coupon_used' ) ) {
				return;
			}

			// Only fire for our coupons
			$quiz_id = get_post_meta( $coupon_id, '_wpcsq_quiz_id', true );
			if ( ! $quiz_id ) {
				return;
			}

			$coupon = new WC_Coupon( $coupon_id );
			$quiz   = Wpcsq_Quiz::get_quiz( $quiz_id );

			$payload = [
				'event'     => 'quiz.coupon_used',
				'timestamp' => current_time( 'c' ),
				'quiz'      => [
					'id'    => absint( $quiz_id ),
					'title' => $quiz ? $quiz['title'] : '',
				],
				'coupon'    => [
					'id'            => $coupon_id,
					'code'          => $coupon->get_code(),
					'discount_type' => $coupon->get_discount_type(),
					'amount'        => $coupon->get_amount(),
					'usage_count'   => $new_count,
				],
				'user'      => $this->build_user_data(),
			];

			$this->schedule( 'quiz.coupon_used', $payload );
		}

		/**
		 * Build user identification data.
		 */
		private function build_user_data( $email = '' ) {
			$data = [
				'user_id'  => get_current_user_id(),
				'email'    => '',
				'is_guest' => ! is_user_logged_in(),
			];

			if ( is_user_logged_in() ) {
				$user          = wp_get_current_user();
				$data['email'] = $user->user_email;
				$data['name']  = $user->display_name;
			} elseif ( ! empty( $email ) && is_email( $email ) ) {
				$data['email'] = sanitize_email( $email );
			}

			return $data;
		}

		/**
		 * Schedule async webhook dispatch.
		 */
		private function schedule( $event, $payload ) {
			$url    = Wpcsq_Helper::get_setting( 'webhook_url', '' );
			$secret = Wpcsq_Helper::get_setting( 'webhook_secret', '' );

			// Use WP Cron for async dispatch to avoid blocking the request
			wp_schedule_single_event( time(), 'wpcsq_dispatch_webhook', [ $url, $payload, $secret ] );

			// Trigger cron immediately if possible
			spawn_cron();
		}

		/**
		 * Dispatch the webhook HTTP request.
		 */
		public function dispatch( $url, $payload, $secret = '' ) {
			$body = wp_json_encode( $payload );

			$headers = [
				'Content-Type'           => 'application/json',
				'X-WPCSQ-Event'          => $payload['event'] ?? '',
				'X-WPCSQ-Delivery'       => wp_generate_uuid4(),
				'X-WPCSQ-Plugin-Version' => WPCSQ_VERSION,
			];

			// Add HMAC signature if secret is configured
			if ( ! empty( $secret ) ) {
				$headers['X-WPCSQ-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $secret );
			}

			$response = wp_remote_post( $url, [
				'headers'   => $headers,
				'body'      => $body,
				'timeout'   => 15,
				'sslverify' => true,
			] );

			// Log errors using WooCommerce Logger if available
			if ( is_wp_error( $response ) ) {
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->error(
						sprintf(
							'Webhook failed for %s: %s',
							$payload['event'] ?? 'unknown',
							$response->get_error_message()
						),
						[ 'source' => 'wpc-shop-quiz' ]
					);
				}
			}

			$code = wp_remote_retrieve_response_code( $response );
			if ( $code && ( $code < 200 || $code >= 300 ) ) {
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->warning(
						sprintf(
							'Webhook %s returned HTTP %d',
							$payload['event'] ?? 'unknown',
							$code
						),
						[ 'source' => 'wpc-shop-quiz' ]
					);
				}
			}
		}
	}
}
