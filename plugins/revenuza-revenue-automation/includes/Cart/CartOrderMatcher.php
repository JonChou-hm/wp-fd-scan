<?php
/**
 * WooCommerce order completion matching to stop cart abandonment recovery.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Cart;

use Revenuza\RevenueAutomation\Support\Logger;
use Revenuza\RevenueAutomation\Support\PhoneNumber;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class CartOrderMatcher
 */
class CartOrderMatcher {

	/**
	 * Cart repository.
	 *
	 * @var CartRepository
	 */
	private CartRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param CartRepository|null $repository Cart repository.
	 */
	public function __construct( ?CartRepository $repository = null ) {
		$this->repository = $repository ?? new CartRepository();
	}

	/**
	 * Register order hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'handle_order_processed' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_status_change' ), 10, 3 );
	}

	/**
	 * Handle order processing at checkout.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function handle_order_processed( int $order_id ): void {
		$this->match_and_cancel_recovery( $order_id );
	}

	/**
	 * Handle status change for existing orders.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $old_status Old order status.
	 * @param string $new_status New order status.
	 * @return void
	 */
	public function handle_status_change( int $order_id, string $old_status, string $new_status ): void {
		unset( $old_status );

		if ( in_array( $new_status, array( 'processing', 'completed', 'on-hold' ), true ) ) {
			$this->match_and_cancel_recovery( $order_id );
		}
	}

	/**
	 * Match order to active/abandoned cart and cancel recovery sequence.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function match_and_cancel_recovery( int $order_id ): void {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$customer_id = (int) $order->get_customer_id();
		$email       = sanitize_email( (string) $order->get_billing_email() );
		$phone_res   = PhoneNumber::from_order( $order );
		$phone       = $phone_res['valid'] ? $phone_res['phone'] : '';

		// Search for matching open cart.
		$matched_cart = null;

		if ( $customer_id > 0 ) {
			$matched_cart = $this->repository->find_by_session_or_customer( '', $customer_id );
		}

		if ( ! $matched_cart && ( '' !== $phone || '' !== $email ) ) {
			$query_args = array(
				'search'   => '' !== $phone ? $phone : $email,
				'per_page' => 1,
			);
			$found      = $this->repository->query( $query_args );
			if ( ! empty( $found[0] ) && in_array( $found[0]['status'], array( 'active', 'abandoned', 'recovering' ), true ) ) {
				$matched_cart = $found[0];
			}
		}

		if ( ! $matched_cart ) {
			return;
		}

		$cart_id = (int) $matched_cart['id'];

		$this->repository->mark_recovered( $cart_id, $order_id );
		$this->unschedule_recovery_jobs( $cart_id );

		Logger::log(
			'info',
			'Cart recovery cancelled due to successful order completion.',
			array(
				'cart_id'  => $cart_id,
				'order_id' => $order_id,
			)
		);
	}

	/**
	 * Unschedule Action Scheduler jobs for cart.
	 *
	 * @param int $cart_id Cart ID.
	 * @return void
	 */
	private function unschedule_recovery_jobs( int $cart_id ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'revenuza_check_abandoned_cart', array( $cart_id ), 'revenuza' );
		}
		( new CartJobHandler() )->cancel_pending_recovery_steps( $cart_id );
	}
}
