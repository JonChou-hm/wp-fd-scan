<?php
/**
 * Secure cart recovery URL endpoint and restoration handler.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Cart;

use Revenuza\RevenueAutomation\Support\Helpers;
use Revenuza\RevenueAutomation\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Class RecoveryEndpoint
 */
class RecoveryEndpoint {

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
	 * Register rewrite rules and request handler hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle_recovery_request' ) );
	}

	/**
	 * Add rewrite rule for /revenuza-recover/{token}.
	 *
	 * @return void
	 */
	public function add_rewrite_rules(): void {
		add_rewrite_rule(
			'^revenuza-recover/([a-zA-Z0-9_\-]+)/?$',
			'index.php?revenuza_recovery_token=$matches[1]',
			'top'
		);
	}

	/**
	 * Add query vars.
	 *
	 * @param array<int, string> $vars Registered query vars.
	 * @return array<int, string>
	 */
	public function add_query_vars( array $vars ): array {
		$vars[] = 'revenuza_recovery_token';
		$vars[] = 'revenuza_action';
		$vars[] = 'token';
		$vars[] = 'wacode';
		return $vars;
	}

	/**
	 * Handle recovery link clicks and restore WooCommerce cart.
	 *
	 * @return void
	 */
	public function handle_recovery_request(): void {
		$token = get_query_var( 'revenuza_recovery_token' );

		if ( empty( $token ) && isset( $_GET['revenuza_action'] ) && 'recover' === $_GET['revenuza_action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( empty( $token ) ) {
			return;
		}

		$cart_record = $this->repository->find_by_recovery_token( (string) $token );

		if ( ! $cart_record ) {
			$this->redirect_with_notice( __( 'Cart recovery link is invalid.', 'revenuza-revenue-automation' ) );
			return;
		}

		if ( in_array( $cart_record['status'], array( 'recovered', 'expired', 'cancelled' ), true ) ) {
			$this->redirect_with_notice( __( 'This cart recovery link has expired or has already been used.', 'revenuza-revenue-automation' ) );
			return;
		}

		if ( ! empty( $cart_record['expires_at'] ) && strtotime( (string) $cart_record['expires_at'] ) < time() ) {
			$this->repository->update_status( (int) $cart_record['id'], 'expired' );
			$this->redirect_with_notice( __( 'This cart recovery link has expired.', 'revenuza-revenue-automation' ) );
			return;
		}

		if ( ! function_exists( 'WC' ) || null === WC()->cart ) {
			$this->redirect_with_notice( __( 'Unable to access cart at this time.', 'revenuza-revenue-automation' ) );
			return;
		}

		$restored_count = $this->restore_cart_items( (array) ( $cart_record['cart_data'] ?? array() ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$coupon_code = isset( $_GET['wacode'] ) ? sanitize_text_field( wp_unslash( $_GET['wacode'] ) ) : '';
		do_action( 'revenuza_recovery_url_loaded', $cart_record, $coupon_code );

		if ( $restored_count > 0 ) {
			$this->repository->update_status(
				(int) $cart_record['id'],
				'recovering',
				array(
					'recovered_at' => current_time( 'mysql' ),
				)
			);

			Logger::log(
				'info',
				'Cart restored via recovery URL token.',
				array(
					'cart_id'        => $cart_record['id'],
					'items_restored' => $restored_count,
				)
			);

			$redirect_url = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url();
		} else {
			$redirect_url = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url();
		}

		Helpers::redirect_and_exit( $redirect_url );
	}

	/**
	 * Restore valid products into WooCommerce cart.
	 *
	 * @param array<int, mixed> $items Stored cart items.
	 * @return int Number of items restored.
	 */
	public function restore_cart_items( array $items ): int {
		if ( empty( $items ) || ! function_exists( 'WC' ) || null === WC()->cart ) {
			return 0;
		}

		WC()->cart->empty_cart();
		$restored = 0;

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$product_id   = absint( $item['product_id'] ?? 0 );
			$variation_id = absint( $item['variation_id'] ?? 0 );
			$quantity     = max( 1, absint( $item['quantity'] ?? 1 ) );
			$var_data     = is_array( $item['variation_data'] ?? null ) ? $item['variation_data'] : array();

			if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
				continue;
			}

			$target_id = $variation_id > 0 ? $variation_id : $product_id;
			$product   = wc_get_product( $target_id );

			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				continue;
			}

			if ( $product->managing_stock() ) {
				$stock    = $product->get_stock_quantity();
				$quantity = null !== $stock ? min( $quantity, max( 1, $stock ) ) : $quantity;
			}

			$added = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $var_data );

			if ( $added ) {
				++$restored;
			}
		}

		return $restored;
	}

	/**
	 * Generate full secure recovery URL for a token.
	 *
	 * @param string $token Recovery token.
	 * @return string
	 */
	public static function get_recovery_url( string $token ): string {
		$token = sanitize_text_field( trim( $token ) );

		if ( '' === $token ) {
			return home_url();
		}

		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/revenuza-recover/' . $token );
		}

		return add_query_arg(
			array(
				'revenuza_action' => 'recover',
				'token'      => $token,
			),
			home_url( '/' )
		);
	}

	/**
	 * Redirect user to home page with notice.
	 *
	 * @param string $message Notice message.
	 * @return void
	 */
	private function redirect_with_notice( string $message ): void {
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $message, 'error' );
		}

		$redirect_url = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url();
		Helpers::redirect_and_exit( $redirect_url );
	}
}
