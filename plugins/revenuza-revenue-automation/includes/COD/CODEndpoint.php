<?php
/**
 * Secure COD response endpoint and customer action handler.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\COD;

use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Support\Helpers;
use Revenuza\RevenueAutomation\Support\Logger;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class CODEndpoint
 */
class CODEndpoint {

	/**
	 * COD repository.
	 *
	 * @var CODRepository
	 */
	private CODRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param CODRepository|null $repository Repository.
	 */
	public function __construct( ?CODRepository $repository = null ) {
		$this->repository = $repository ?? new CODRepository();
	}

	/**
	 * Register rewrite rules, query vars, and template redirect hook.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle_response_request' ) );
	}

	/**
	 * Add rewrite rule for /revenuza-cod/{token}/{action}.
	 *
	 * @return void
	 */
	public function add_rewrite_rules(): void {
		add_rewrite_rule(
			'^revenuza-cod/([a-zA-Z0-9_\-]+)/(confirm|decline)/?$',
			'index.php?revenuza_cod_token=$matches[1]&revenuza_cod_action=$matches[2]',
			'top'
		);
	}

	/**
	 * Add query vars.
	 *
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public function add_query_vars( array $vars ): array {
		$vars[] = 'revenuza_cod_token';
		$vars[] = 'revenuza_cod_action';
		return $vars;
	}

	/**
	 * Handle customer COD confirmation or decline request.
	 *
	 * @return void
	 */
	public function handle_response_request(): void {
		$token  = get_query_var( 'revenuza_cod_token' );
		$action = get_query_var( 'revenuza_cod_action' );

		if ( empty( $token ) && isset( $_GET['revenuza_action'] ) && 'cod_verify' === $_GET['revenuza_action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token  = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$action = sanitize_key( wp_unslash( $_GET['action'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( empty( $token ) ) {
			return;
		}

		$cod_record = $this->repository->find_by_token( (string) $token );

		if ( ! $cod_record ) {
			$this->redirect_with_notice( __( 'COD verification link is invalid.', 'revenuza-revenue-automation' ), 'error' );
			return;
		}

		if ( in_array( $cod_record['status'], array( 'confirmed', 'declined', 'cancelled' ), true ) ) {
			$this->redirect_with_notice( __( 'This COD verification link has already been used.', 'revenuza-revenue-automation' ), 'notice' );
			return;
		}

		if ( ! empty( $cod_record['expires_at'] ) && strtotime( (string) $cod_record['expires_at'] ) < time() ) {
			$this->repository->update_status( (int) $cod_record['id'], 'expired' );
			$this->redirect_with_notice( __( 'This COD verification link has expired.', 'revenuza-revenue-automation' ), 'error' );
			return;
		}

		$order_id = absint( $cod_record['order_id'] );
		$order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;

		$new_status   = 'confirm' === $action ? 'confirmed' : 'declined';
		$responded_at = current_time( 'mysql' );

		$this->repository->update_status(
			(int) $cod_record['id'],
			$new_status,
			array(
				'verification_action' => $action,
				'responded_at'        => $responded_at,
			)
		);

		$this->unschedule_cod_actions( $order_id );

		Logger::log(
			'info',
			'COD verification response received.',
			array(
				'order_id' => $order_id,
				'action'   => $action,
				'token'    => $token,
			)
		);

		// Execute configured order status action if set.
		if ( $order instanceof WC_Order ) {
			if ( 'confirmed' === $new_status ) {
				$configured_action = Settings::get( 'revenuza_cod_on_confirm_action', 'no_change' );
				if ( 'processing' === $configured_action && 'pending' === $order->get_status() ) {
					$order->update_status( 'processing', __( 'COD order confirmed via WhatsApp.', 'revenuza-revenue-automation' ) );
				}
				$notice_msg  = __( 'Thank you! Your COD order has been confirmed.', 'revenuza-revenue-automation' );
				$notice_type = 'success';
			} else {
				$configured_action = Settings::get( 'revenuza_cod_on_decline_action', 'no_change' );
				if ( 'cancelled' === $configured_action && ! in_array( $order->get_status(), array( 'completed', 'refunded' ), true ) ) {
					$order->update_status( 'cancelled', __( 'COD order declined by customer via WhatsApp.', 'revenuza-revenue-automation' ) );
				}
				$notice_msg  = __( 'Your COD order cancellation request has been received.', 'revenuza-revenue-automation' );
				$notice_type = 'notice';
			}

			$redirect_url = $order->get_view_order_url();
		} else {
			$notice_msg   = __( 'Response received.', 'revenuza-revenue-automation' );
			$notice_type  = 'success';
			$redirect_url = home_url();
		}

		$this->redirect_with_notice( $notice_msg, $notice_type, $redirect_url );
	}

	/**
	 * Generate full verification link for token and action.
	 *
	 * @param string $token  Verification token.
	 * @param string $action Action ('confirm' or 'decline').
	 * @return string
	 */
	public static function get_verification_url( string $token, string $action = 'confirm' ): string {
		$token  = sanitize_text_field( trim( $token ) );
		$action = sanitize_key( $action );

		if ( '' === $token ) {
			return home_url();
		}

		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/revenuza-cod/' . $token . '/' . $action );
		}

		return add_query_arg(
			array(
				'revenuza_action' => 'cod_verify',
				'token'      => $token,
				'action'     => $action,
			),
			home_url( '/' )
		);
	}

	/**
	 * Unschedule Action Scheduler tasks for COD verification.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	private function unschedule_cod_actions( int $order_id ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'revenuza_send_cod_verification', array( $order_id ), 'revenuza' );
			as_unschedule_all_actions( 'revenuza_send_cod_reminder', array( $order_id ), 'revenuza' );
			as_unschedule_all_actions( 'revenuza_check_cod_expiration', array( $order_id ), 'revenuza' );
		}
	}

	/**
	 * Redirect user with notice.
	 *
	 * @param string $message Notice message.
	 * @param string $type    Notice type ('success', 'error', 'notice').
	 * @param string $url     Redirect URL.
	 * @return void
	 */
	private function redirect_with_notice( string $message, string $type = 'success', string $url = '' ): void {
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $message, $type );
		}

		$redirect_url = ! empty( $url ) ? $url : ( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url() );
		Helpers::redirect_and_exit( $redirect_url );
	}
}
