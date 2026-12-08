<?php
/**
 * Payment recovery service for pending/failed WooCommerce orders.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Payments;

use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Messages\MessageRepository;
use Revenuza\RevenueAutomation\Support\Logger;
use Revenuza\RevenueAutomation\Support\PhoneNumber;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class PaymentRecoveryService
 */
class PaymentRecoveryService {

	/**
	 * Message repository.
	 *
	 * @var MessageRepository
	 */
	private MessageRepository $messages;

	/**
	 * Constructor.
	 *
	 * @param MessageRepository|null $messages Message repository.
	 */
	public function __construct( ?MessageRepository $messages = null ) {
		$this->messages = $messages ?? new MessageRepository();
	}

	/**
	 * Register order status hooks for payment recovery.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'handle_order_processed' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_status_change' ), 10, 3 );
		add_action( 'woocommerce_payment_complete', array( $this, 'handle_payment_complete' ), 10, 1 );
	}

	/**
	 * Handle order processing at checkout.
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

		if ( $order->is_paid() ) {
			$this->cancel_payment_recovery( $order_id );
			return;
		}

		$first_step = $this->find_next_enabled_payment_step( 0 );
		if ( null !== $first_step && $this->is_order_eligible( $order, $first_step ) ) {
			$this->schedule_payment_recovery( $order_id, $first_step );
		}
	}

	/**
	 * Handle order status changes.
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

		if ( in_array( $new_status, array( 'processing', 'completed' ), true ) || $order->is_paid() ) {
			$this->cancel_payment_recovery( $order_id );
			return;
		}

		if ( in_array( $new_status, array( 'cancelled', 'refunded' ), true ) ) {
			$this->cancel_payment_recovery( $order_id );
			return;
		}

		if ( in_array( $new_status, array( 'pending', 'failed', 'on-hold' ), true ) ) {
			$first_step = $this->find_next_enabled_payment_step( 0 );
			if ( null !== $first_step && $this->is_order_eligible( $order, $first_step ) ) {
				$this->schedule_payment_recovery( $order_id, $first_step );
			}
		}
	}

	/**
	 * Handle payment complete hook.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function handle_payment_complete( int $order_id ): void {
		$this->cancel_payment_recovery( $order_id );
	}

	/**
	 * Verify if an order is eligible for a payment recovery step.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param int      $step  Step index (1, 2, 3...).
	 * @return bool
	 */
	public function is_order_eligible( WC_Order $order, int $step = 1 ): bool {
		if ( ! Settings::is_enabled( 'revenuza_payment_recovery_enabled' ) ) {
			return false;
		}

		if ( ! Settings::is_enabled( 'revenuza_payment_recovery_step_' . $step . '_enabled' ) ) {
			return false;
		}

		$max_steps = (int) apply_filters(
			'revenuza_payment_recovery_max_steps',
			10
		);

		if ( $step > $max_steps ) {
			return false;
		}

		if ( $order->is_paid() ) {
			return false;
		}

		$status = $order->get_status();

		if ( in_array( $status, array( 'processing', 'completed', 'cancelled', 'refunded' ), true ) ) {
			return false;
		}

		if ( ! in_array( $status, array( 'pending', 'failed', 'on-hold' ), true ) ) {
			return false;
		}

		$phone_res = PhoneNumber::from_order( $order );

		if ( ! $phone_res['valid'] ) {
			return false;
		}

		$template_id = absint( Settings::get( 'revenuza_payment_recovery_step_' . $step . '_template_id', 0 ) );

		if ( $template_id <= 0 ) {
			return false;
		}

		$message_type = 'payment_recovery_' . $step;

		if ( $this->messages->duplicate_exists( $order->get_id(), $message_type, '', (int) $order->get_customer_id() ) ) {
			return false;
		}

		if ( ! \Revenuza\RevenueAutomation\Privacy\ConsentService::has_order_consent( $order->get_id() ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Find the next enabled payment recovery step after the current step.
	 *
	 * @param int $current_step Current step index (0 for initial check, 1 after step 1).
	 * @return int|null Next enabled step index or null.
	 */
	public function find_next_enabled_payment_step( int $current_step ): ?int {
		$max_steps = (int) apply_filters(
			'revenuza_payment_recovery_max_steps',
			10
		);

		for ( $next = $current_step + 1; $next <= $max_steps; $next++ ) {
			if ( Settings::is_enabled( 'revenuza_payment_recovery_step_' . $next . '_enabled' ) ) {
				return $next;
			}
		}

		return null;
	}

	/**
	 * Schedule payment recovery step.
	 *
	 * @param int $order_id Order ID.
	 * @param int $step     Step index.
	 * @return void
	 */
	public function schedule_payment_recovery( int $order_id, int $step = 1 ): void {
		$args = array( $order_id, $step );

		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'revenuza_send_payment_recovery', $args, 'revenuza' ) ) {
			return;
		}

		$delay_minutes = absint( Settings::get( 'revenuza_payment_recovery_step_' . $step . '_delay', 30 ) );
		$delay_seconds = max( 60, $delay_minutes * MINUTE_IN_SECONDS );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $delay_seconds, 'revenuza_send_payment_recovery', $args, 'revenuza' );
		}

		Logger::log(
			'info',
			'Scheduled payment recovery action.',
			array(
				'order_id' => $order_id,
				'step'     => $step,
				'delay'    => $delay_minutes,
			)
		);
	}

	/**
	 * Cancel all pending payment recovery actions for an order using exact argument matching.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function cancel_payment_recovery( int $order_id ): void {
		if ( $order_id <= 0 ) {
			return;
		}

		for ( $step = 1; $step <= 10; $step++ ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions(
					'revenuza_send_payment_recovery',
					array( $order_id, $step ), 'revenuza' );
			}
		}
	}
}
