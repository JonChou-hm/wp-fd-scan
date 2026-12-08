<?php
/**
 * WooCommerce cart lifecycle tracking.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Cart;

use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Support\Logger;
use Revenuza\RevenueAutomation\Support\PhoneNumber;

defined( 'ABSPATH' ) || exit;

/**
 * Class CartTracker
 */
class CartTracker {

	/**
	 * Cart repository.
	 *
	 * @var CartRepository
	 */
	private CartRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param CartRepository|null $repository Cart repository instance.
	 */
	public function __construct( ?CartRepository $repository = null ) {
		$this->repository = $repository ?? new CartRepository();
	}

	/**
	 * Register WooCommerce cart hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'woocommerce_cart_updated', array( $this, 'track_cart_change' ) );
		add_action( 'woocommerce_add_to_cart', array( $this, 'track_cart_change' ) );
		add_action( 'woocommerce_cart_item_removed', array( $this, 'track_cart_change' ) );
		add_action( 'woocommerce_cart_item_restored', array( $this, 'track_cart_change' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'capture_checkout_contacts' ), 10, 2 );

		// Classic WooCommerce Checkout AJAX hook (Order Review update)
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'capture_classic_checkout_review' ) );

		// WooCommerce Checkout Block Store API hooks
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( $this, 'capture_store_api_customer' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'capture_store_api_customer' ), 10, 2 );

		// Frontend JS AJAX endpoints for debounced contact capture
		add_action( 'wp_ajax_revenuza_capture_guest_checkout', array( $this, 'ajax_capture_guest_checkout' ) );
		add_action( 'wp_ajax_nopriv_revenuza_capture_guest_checkout', array( $this, 'ajax_capture_guest_checkout' ) );
	}

	/**
	 * Track changes to the WooCommerce cart.
	 *
	 * @return void
	 */
	public function track_cart_change(): void {
		if ( ! Settings::is_enabled( 'revenuza_abandoned_cart_enabled' ) ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || null === WC()->cart || null === WC()->session ) {
			return;
		}

		if ( WC()->cart->is_empty() ) {
			$this->handle_empty_cart();
			return;
		}

		$customer_id = get_current_user_id() ? get_current_user_id() : null;
		$session_id  = (string) WC()->session->get_customer_id();

		if ( '' === $session_id && null === $customer_id ) {
			return;
		}

		$cart_items = $this->extract_cart_items();

		if ( empty( $cart_items ) ) {
			return;
		}

		$cart_total = floatval( WC()->cart->get_total( 'edit' ) );
		$currency   = get_woocommerce_currency();
		$cart_hash  = md5( wp_json_encode( $cart_items ) . '|' . $cart_total . '|' . $currency );

		$existing = $this->repository->find_by_session_or_customer( $session_id, $customer_id );

		$email = '';
		$phone = '';

		if ( $customer_id && function_exists( 'wc_get_customer' ) ) {
			$customer = wc_get_customer( $customer_id );
			if ( $customer ) {
				$email = $customer->get_billing_email();
				$phone = $customer->get_billing_phone();
			}
		}

		if ( empty( $email ) && ! empty( $existing['email'] ) ) {
			$email = (string) $existing['email'];
		}

		if ( empty( $phone ) && ! empty( $existing['phone'] ) ) {
			$phone = (string) $existing['phone'];
		}

		// Skip write if cart contents and contacts haven't changed.
		if ( $existing && $existing['cart_hash'] === $cart_hash && $existing['email'] === $email && $existing['phone'] === $phone ) {
			return;
		}

		$consent = isset( $existing['consent'] ) ? (string) $existing['consent'] : null;
		if ( ( null === $consent || 'no' === $consent ) && $customer_id && class_exists( '\Revenuza\RevenueAutomation\Privacy\ConsentService' ) && \Revenuza\RevenueAutomation\Privacy\ConsentService::has_customer_consent( $customer_id ) ) {
			$consent = 'yes';
		}

		$payload = array(
			'id'          => isset( $existing['id'] ) ? (int) $existing['id'] : 0,
			'session_id'  => $session_id,
			'customer_id' => $customer_id,
			'email'       => $email,
			'phone'       => $phone,
			'cart_hash'   => $cart_hash,
			'cart_data'   => $cart_items,
			'cart_total'  => $cart_total,
			'currency'    => $currency,
			'status'      => 'active',
		);

		if ( null !== $consent ) {
			$payload['consent'] = $consent;
			if ( 'yes' === $consent && empty( $existing['consented_at'] ) ) {
				$payload['consented_at'] = current_time( 'mysql' );
			}
		}

		$cart_id = $this->repository->upsert( $payload );

		$this->schedule_abandonment_check( $cart_id );

		Logger::log(
			'debug',
			'Cart tracked successfully.',
			array(
				'cart_id'     => $cart_id,
				'customer_id' => $customer_id,
				'session_id'  => $session_id,
				'items'       => count( $cart_items ),
			)
		);
	}

	/**
	 * Capture contact details submitted during checkout validation.
	 *
	 * @param array<string, mixed> $data Posted checkout data.
	 * @param \WP_Error            $errors Validation errors object.
	 * @return void
	 */
	public function capture_checkout_contacts( array $data, \WP_Error $errors ): void {
		unset( $errors );

		if ( ! Settings::is_enabled( 'revenuza_abandoned_cart_enabled' ) ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return;
		}

		$email = sanitize_email( (string) ( $data['billing_email'] ?? '' ) );
		$phone = sanitize_text_field( (string) ( $data['billing_phone'] ?? '' ) );

		if ( '' === $email && '' === $phone ) {
			return;
		}

		$phone_result = PhoneNumber::validate( $phone );
		$clean_phone  = $phone_result['valid'] ? $phone_result['phone'] : $phone;

		$session_id  = (string) WC()->session->get_customer_id();
		$customer_id = get_current_user_id() ? get_current_user_id() : null;

		$existing = $this->repository->find_by_session_or_customer( $session_id, $customer_id );

		if ( ! $existing ) {
			return;
		}

		$consent = ! empty( $data['revenuza_whatsapp_consent'] ) ? 'yes' : 'no';
		$this->update_cart_contacts( $email, $clean_phone, $consent );
	}

	/**
	 * Capture contact details during Classic Checkout AJAX order review updates.
	 *
	 * @param string $post_data Serialized string of checkout form parameters.
	 * @return void
	 */
	public function capture_classic_checkout_review( $post_data = '' ): void {
		if ( ! Settings::is_enabled( 'revenuza_abandoned_cart_enabled' ) ) {
			return;
		}

		$parsed = array();

		if ( is_string( $post_data ) && ! empty( $post_data ) ) {
			wp_parse_str( $post_data, $parsed );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only extraction of guest checkout fields.
		} elseif ( ! empty( $_POST ) && is_array( $_POST ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$parsed = wp_unslash( $_POST );
		}

		$email   = sanitize_email( (string) ( $parsed['billing_email'] ?? '' ) );
		$phone   = sanitize_text_field( (string) ( $parsed['billing_phone'] ?? '' ) );
		$consent = null;

		if ( isset( $parsed['revenuza_whatsapp_consent'] ) ) {
			$consent = ( 'yes' === $parsed['revenuza_whatsapp_consent'] || '1' === $parsed['revenuza_whatsapp_consent'] ) ? 'yes' : 'no';
		} elseif ( isset( $parsed['revenuza/whatsapp_consent'] ) ) {
			$consent = ( 'yes' === $parsed['revenuza/whatsapp_consent'] || '1' === $parsed['revenuza/whatsapp_consent'] ) ? 'yes' : 'no';
		}

		if ( '' !== $email || '' !== $phone || null !== $consent ) {
			$this->update_cart_contacts( $email, $phone, $consent );
		}
	}

	/**
	 * Capture contact details during Store API customer update requests (WooCommerce Checkout Block).
	 *
	 * @param mixed $customer \WC_Customer instance or Store API customer data.
	 * @param mixed $request  \WP_REST_Request instance or array.
	 * @return void
	 */
	public function capture_store_api_customer( $customer = null, $request = null ): void {
		if ( ! Settings::is_enabled( 'revenuza_abandoned_cart_enabled' ) ) {
			return;
		}

		$email   = '';
		$phone   = '';
		$consent = null;

		if ( is_object( $customer ) ) {
			if ( method_exists( $customer, 'get_billing_email' ) ) {
				$email = (string) $customer->get_billing_email();
			}
			if ( method_exists( $customer, 'get_billing_phone' ) ) {
				$phone = (string) $customer->get_billing_phone();
			}
		}

		if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
			$billing_addr = $request->get_param( 'billing_address' );
			if ( is_array( $billing_addr ) ) {
				if ( empty( $email ) && ! empty( $billing_addr['email'] ) ) {
					$email = (string) $billing_addr['email'];
				}
				if ( empty( $phone ) && ! empty( $billing_addr['phone'] ) ) {
					$phone = (string) $billing_addr['phone'];
				}
			}
			if ( empty( $email ) && $request->get_param( 'email' ) ) {
				$email = (string) $request->get_param( 'email' );
			}

			// Extract consent from Store API parameters, extensions, or additional fields
			$raw_consent = $request->get_param( 'revenuza_whatsapp_consent' )
				?? $request->get_param( 'revenuza/whatsapp_consent' );

			if ( null === $raw_consent ) {
				$extensions = $request->get_param( 'extensions' );
				if ( is_array( $extensions ) && isset( $extensions['revenuza']['whatsapp_consent'] ) ) {
					$raw_consent = $extensions['revenuza']['whatsapp_consent'];
				}
			}

			if ( null === $raw_consent ) {
				$additional = $request->get_param( 'additional_fields' );
				if ( is_array( $additional ) && isset( $additional['revenuza/whatsapp_consent'] ) ) {
					$raw_consent = $additional['revenuza/whatsapp_consent'];
				}
			}

			if ( null !== $raw_consent ) {
				$consent = ( 'yes' === $raw_consent || '1' === $raw_consent || true === $raw_consent || 1 === $raw_consent ) ? 'yes' : 'no';
			}
		}

		$email = sanitize_email( $email );
		$phone = sanitize_text_field( $phone );

		if ( '' !== $email || '' !== $phone || null !== $consent ) {
			$this->update_cart_contacts( $email, $phone, $consent );
		}
	}

	/**
	 * AJAX endpoint for frontend debounced contact capture.
	 *
	 * @return void
	 */
	public function ajax_capture_guest_checkout(): void {
		check_ajax_referer( 'revenuza_checkout_nonce', 'nonce' );

		if ( ! Settings::is_enabled( 'revenuza_abandoned_cart_enabled' ) ) {
			wp_send_json_error( array( 'message' => 'Abandoned cart recovery is disabled.' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above.
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above.
		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above.
		$consent = isset( $_POST['consent'] ) ? sanitize_key( wp_unslash( $_POST['consent'] ) ) : null;

		if ( '' === $email && '' === $phone && null === $consent ) {
			wp_send_json_error( array( 'message' => 'Empty contact parameters.' ) );
		}

		$updated = $this->update_cart_contacts( $email, $phone, $consent );

		if ( $updated ) {
			wp_send_json_success( array( 'message' => 'Contact details updated.' ) );
		} else {
			wp_send_json_error( array( 'message' => 'No active cart found for session.' ) );
		}
	}

	/**
	 * Update guest contact details on existing abandoned cart session record.
	 *
	 * @param string      $email   Billing email.
	 * @param string      $phone   Billing phone.
	 * @param string|null $consent Customer WhatsApp consent ('yes'|'no'|null).
	 * @return bool Whether update succeeded.
	 */
	public function update_cart_contacts( string $email, string $phone, ?string $consent = null ): bool {
		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return false;
		}

		$session_id  = (string) WC()->session->get_customer_id();
		$customer_id = get_current_user_id() ? get_current_user_id() : null;

		if ( '' === $session_id && null === $customer_id ) {
			return false;
		}

		$existing = $this->repository->find_by_session_or_customer( $session_id, $customer_id );

		if ( ! $existing ) {
			return false;
		}

		$clean_email = ! empty( $email ) ? sanitize_email( $email ) : (string) ( $existing['email'] ?? '' );
		$clean_phone = (string) ( $existing['phone'] ?? '' );

		if ( ! empty( $phone ) ) {
			$phone_res = PhoneNumber::validate( $phone );
			if ( $phone_res['valid'] ) {
				$clean_phone = $phone_res['phone'];
			} elseif ( empty( $clean_phone ) ) {
				$clean_phone = sanitize_text_field( $phone );
			}
		}

		$current_consent = (string) ( $existing['consent'] ?? 'no' );
		$target_consent  = null !== $consent ? $consent : $current_consent;

		if ( $existing['email'] === $clean_email && $existing['phone'] === $clean_phone && $current_consent === $target_consent ) {
			return true;
		}

		$payload = array(
			'id'          => (int) $existing['id'],
			'session_id'  => $session_id,
			'customer_id' => $customer_id,
			'email'       => $clean_email,
			'phone'       => $clean_phone,
			'cart_hash'   => $existing['cart_hash'],
			'cart_data'   => $existing['cart_data'],
			'cart_total'  => $existing['cart_total'],
			'currency'    => $existing['currency'],
			'status'      => $existing['status'],
		);

		if ( null !== $consent ) {
			$payload['consent'] = $consent;
		}

		$this->repository->upsert( $payload );

		if ( null !== $consent && class_exists( '\Revenuza\RevenueAutomation\Privacy\ConsentService' ) ) {
			\Revenuza\RevenueAutomation\Privacy\ConsentService::record_cart_consent( (int) $existing['id'], 'yes' === $consent, 'checkout_capture' );
		}

		Logger::log(
			'info',
			'[Revenuza Abandoned Cart] Cart contact details updated.',
			array(
				'cart_id'     => $existing['id'],
				'session_id'  => $session_id,
				'customer_id' => $customer_id,
				'email_set'   => ! empty( $clean_email ),
				'phone_set'   => ! empty( $clean_phone ),
				'consent'     => $target_consent,
			)
		);

		return true;
	}

	/**
	 * Handle cart becoming empty (marks active cart as cancelled/empty).
	 *
	 * @return void
	 */
	private function handle_empty_cart(): void {
		$customer_id = get_current_user_id() ? get_current_user_id() : null;
		$session_id  = (string) WC()->session->get_customer_id();
		$existing    = $this->repository->find_by_session_or_customer( $session_id, $customer_id );

		if ( $existing && 'active' === $existing['status'] ) {
			$this->repository->update_status( (int) $existing['id'], 'cancelled' );
			$this->unschedule_abandonment_check( (int) $existing['id'] );
		}
	}

	/**
	 * Extract sanitized item array from WooCommerce cart.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function extract_cart_items(): array {
		$items = array();

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product_id   = absint( $cart_item['product_id'] ?? 0 );
			$variation_id = absint( $cart_item['variation_id'] ?? 0 );
			$quantity     = absint( $cart_item['quantity'] ?? 1 );

			if ( $product_id <= 0 || $quantity <= 0 ) {
				continue;
			}

			$variation_data = array();

			if ( ! empty( $cart_item['variation'] ) && is_array( $cart_item['variation'] ) ) {
				foreach ( $cart_item['variation'] as $key => $val ) {
					$variation_data[ sanitize_key( (string) $key ) ] = sanitize_text_field( (string) $val );
				}
			}

			$items[] = array(
				'product_id'     => $product_id,
				'variation_id'   => $variation_id,
				'quantity'       => $quantity,
				'variation_data' => $variation_data,
			);
		}

		return $items;
	}

	/**
	 * Schedule Action Scheduler job to check for abandonment.
	 *
	 * @param int $cart_id Cart ID.
	 * @return void
	 */
	private function schedule_abandonment_check( int $cart_id ): void {
		$this->unschedule_abandonment_check( $cart_id );

		$timeout_minutes = Settings::get( 'revenuza_abandonment_timeout', 30 );
		$timeout_seconds = max( 300, absint( $timeout_minutes ) * MINUTE_IN_SECONDS );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $timeout_seconds, 'revenuza_check_abandoned_cart', array( $cart_id ), 'revenuza' );
		}
	}

	/**
	 * Unschedule previous Action Scheduler check for cart.
	 *
	 * @param int $cart_id Cart ID.
	 * @return void
	 */
	private function unschedule_abandonment_check( int $cart_id ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'revenuza_check_abandoned_cart', array( $cart_id ), 'revenuza' );
		}
	}
}
