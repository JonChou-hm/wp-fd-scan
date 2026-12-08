<?php
/**
 * COD Verification service.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\COD;

use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Support\Logger;
use Revenuza\RevenueAutomation\Support\PhoneNumber;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class CODVerificationService
 */
class CODVerificationService {

	/**
	 * COD repository.
	 *
	 * @var CODRepository
	 */
	private CODRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param CODRepository|null $repository Repository instance.
	 */
	public function __construct( ?CODRepository $repository = null ) {
		$this->repository = $repository ?? new CODRepository();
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
	 * Handle order processed at checkout.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function handle_order_processed( int $order_id ): void {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		if ( $this->is_order_eligible( $order ) ) {
			$this->process_cod_order( $order_id );
		}
	}

	/**
	 * Handle status change for existing orders.
	 *
	 * @param int    $order_id   Order ID.
	 * @param string $old_status Old status.
	 * @param string $new_status New status.
	 * @return void
	 */
	public function handle_status_change( int $order_id, string $old_status, string $new_status ): void {
		unset( $old_status );

		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		if ( in_array( $new_status, array( 'cancelled', 'refunded' ), true ) ) {
			$this->cancel_cod_verification( $order_id );
			return;
		}

		if ( $this->is_order_eligible( $order ) ) {
			$this->process_cod_order( $order_id );
		}
	}

	/**
	 * Verify if an order is eligible for COD verification.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return bool
	 */
	public function is_order_eligible( WC_Order $order ): bool {
		if ( ! Settings::is_enabled( 'revenuza_cod_verification_enabled' ) ) {
			return false;
		}

		$payment_method = sanitize_key( (string) $order->get_payment_method() );

		if ( 'cod' !== $payment_method ) {
			return false;
		}

		$status = $order->get_status();

		if ( in_array( $status, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			return false;
		}

		$phone_res = PhoneNumber::from_order( $order );

		if ( ! $phone_res['valid'] ) {
			return false;
		}

		$existing = $this->repository->find_by_order_id( $order->get_id() );

		if ( $existing && in_array( $existing['status'], array( 'confirmed', 'declined', 'cancelled', 'expired' ), true ) ) {
			return false;
		}

		if ( ! \Revenuza\RevenueAutomation\Privacy\ConsentService::has_order_consent( $order->get_id() ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Process COD order and schedule verification action.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function process_cod_order( int $order_id ): void {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$phone_res = PhoneNumber::from_order( $order );

		$this->repository->upsert(
			array(
				'order_id'    => $order_id,
				'customer_id' => $order->get_customer_id(),
				'phone'       => $phone_res['phone'],
				'status'      => 'pending',
			)
		);

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_unschedule_all_actions( 'revenuza_send_cod_verification', array( $order_id ), 'revenuza' );
			as_schedule_single_action( time() + 10, 'revenuza_send_cod_verification', array( $order_id ), 'revenuza' );
		}

		Logger::log(
			'info',
			'COD verification scheduled.',
			array(
				'order_id' => $order_id,
			)
		);
	}

	/**
	 * Cancel COD verification for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function cancel_cod_verification( int $order_id ): void {
		$existing = $this->repository->find_by_order_id( $order_id );

		if ( $existing ) {
			$this->repository->update_status( (int) $existing['id'], 'cancelled' );
		}

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'revenuza_send_cod_verification', array( $order_id ), 'revenuza' );
			as_unschedule_all_actions( 'revenuza_send_cod_reminder', array( $order_id ), 'revenuza' );
			as_unschedule_all_actions( 'revenuza_check_cod_expiration', array( $order_id ), 'revenuza' );
		}
	}
}
