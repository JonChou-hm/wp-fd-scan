<?php
/**
 * Wires the Stripe payment gateway into WooCommerce: the gateway itself, the
 * block-checkout payment method, the checkout preparation endpoint, the webhook,
 * saved-card cleanup, and the classic-checkout scripts.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

use BulCommerce\Stripe\Blocks\StripeBlocksSupport;

final class StripeModule {

	public function register(): void {
		add_filter( 'woocommerce_payment_gateways', array( $this, 'add_gateway' ) );
		// Both by name rather than built here: naming a class in a hook does not read its file, so the
		// card checkout (an admin-ajax answer) and the webhook (a REST route) are read when one of those
		// requests arrives. Between them that is 40 KB of PHP off every page of the shop.
		foreach ( array( 'bulcom_stripe_prepare' => 'on_prepare', 'bulcom_stripe_amount' => 'on_amount' ) as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( StripeCheckout::class, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( StripeCheckout::class, $method ) );
		}
		add_action( 'rest_api_init', array( StripeWebhook::class, 'add_routes' ) );

		add_action( 'woocommerce_blocks_payment_method_type_registration', array( $this, 'register_block_support' ) );
		add_action( 'woocommerce_payment_token_deleted', array( StripeGateway::class, 'on_token_deleted' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( StripeAssets::class, 'enqueue_classic' ) );

		// The order screen's "Card payment (Stripe)" box: the transaction, linked to the Stripe Dashboard.
		if ( is_admin() ) {
			( new Admin\StripeOrderPanel() )->register();
		}

		// Belt and braces: on the thank-you page, read the intent back so a "processing"
		// payment that has since settled shows as paid without waiting for the webhook.
		add_action( 'woocommerce_thankyou_' . StripeSettings::GATEWAY_ID, array( $this, 'finalize_on_thankyou' ) );
	}

	/** @param array<int,string> $gateways */
	public function add_gateway( $gateways ): array {
		$gateways   = is_array( $gateways ) ? $gateways : array();
		$gateways[] = StripeGateway::class;
		return $gateways;
	}

	/** @param \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $registry */
	public function register_block_support( $registry ): void {
		if ( class_exists( \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class ) ) {
			$registry->register( new StripeBlocksSupport() );
		}
	}

	/** @param int $order_id */
	public function finalize_on_thankyou( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order || 'yes' === $order->get_meta( StripeSettings::META_PAID ) ) {
			return;
		}
		$intent = (string) $order->get_meta( StripeSettings::META_INTENT );
		if ( '' === $intent ) {
			return;
		}
		try {
			StripeOrderPayment::finalize( $intent, StripeCheckout::client(), $order );
		} catch ( StripeError $e ) {
			StripeCheckout::log( $e );
		}
	}
}
