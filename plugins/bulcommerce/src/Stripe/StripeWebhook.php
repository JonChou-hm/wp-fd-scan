<?php
/**
 * Receives Stripe events so an order is marked paid even if the buyer closes the
 * browser after paying. Every call is verified against the endpoint's signing
 * secret; an unsigned or stale call is refused.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

final class StripeWebhook {

	/**
	 * The entry point the boot sequence names without loading this file: the webhook is a REST route
	 * and nothing else, so nothing but a REST request needs to read it.
	 */
	public static function add_routes(): void {
		( new self() )->routes();
	}

	public static function url(): string {
		return rest_url( 'bulcom/v1/stripe/webhook' );
	}

	public function routes(): void {
		register_rest_route(
			'bulcom/v1',
			'/stripe/webhook',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true', // Stripe signs the body; we verify it in the handler.
				'callback'            => array( $this, 'receive' ),
			)
		);
	}

	public function receive( \WP_REST_Request $request ): \WP_REST_Response {
		$payload   = (string) $request->get_body();
		$signature = (string) $request->get_header( 'stripe_signature' );
		$secret    = StripeSettings::webhook_secret();
		if ( '' === $secret ) {
			return new \WP_REST_Response( array( 'error' => 'no signing secret configured' ), 400 );
		}
		if ( ! StripeClient::verify_signature( $payload, $signature, $secret ) ) {
			return new \WP_REST_Response( array( 'error' => 'invalid signature' ), 400 );
		}
		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || ! isset( $event['type'], $event['data']['object'] ) ) {
			return new \WP_REST_Response( array( 'error' => 'bad payload' ), 400 );
		}
		$object = is_array( $event['data']['object'] ) ? $event['data']['object'] : array();
		if ( ! $this->dispatch( (string) $event['type'], $object ) ) {
			// The event was signed and understood but could not be applied right now (another request was
			// settling the same order). Answering 200 would have Stripe mark it delivered and never send it
			// again, leaving a captured payment on an order that stays pending; 503 has Stripe retry.
			return new \WP_REST_Response( array( 'error' => 'could not be applied yet, please retry' ), 503 );
		}
		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * Act on one event. False when it could not be applied and is worth delivering again.
	 *
	 * @param array<string,mixed> $object
	 */
	private function dispatch( string $type, array $object ): bool {
		switch ( $type ) {
			case 'payment_intent.succeeded':
			case 'payment_intent.payment_failed':
				return StripeOrderPayment::apply_intent( $object );
			case 'charge.refunded':
				$this->note_refund( $object );
				break;
			case 'charge.dispute.created':
				$this->note_dispute( $object );
				break;
		}
		return true;
	}

	/** @param array<string,mixed> $charge */
	private function note_refund( array $charge ): void {
		$order = self::order_by_intent( (string) ( $charge['payment_intent'] ?? '' ) );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$refunded = StripeOrderPayment::amount_minor( (float) $order->get_total_refunded(), $order->get_currency() );
		$stripe   = (int) ( $charge['amount_refunded'] ?? 0 );
		$noted    = (int) $order->get_meta( '_bulcom_stripe_refund_noted' );
		// Only note refunds made at Stripe that WooCommerce does not already know about, and only once —
		// a replayed or out-of-order charge.refunded event must not add the reminder again.
		if ( $stripe > $refunded && $stripe > $noted ) {
			$order->update_meta_data( '_bulcom_stripe_refund_noted', $stripe );
			$order->add_order_note( __( 'A refund was recorded at Stripe. Refund the order in WooCommerce too if it is not already, to keep the totals in step.', 'bulcommerce' ) );
			$order->save();
		}
	}

	/** @param array<string,mixed> $dispute */
	private function note_dispute( array $dispute ): void {
		$order = self::order_by_intent( (string) ( $dispute['payment_intent'] ?? '' ) );
		if ( ! $order instanceof \WC_Order || 'yes' === $order->get_meta( '_bulcom_stripe_disputed' ) ) {
			return; // a duplicate dispute event must not re-run the status change
		}
		$order->update_meta_data( '_bulcom_stripe_disputed', 'yes' );
		$order->update_status( 'on-hold', __( 'The buyer disputed this Stripe payment (a chargeback). Respond in your Stripe Dashboard.', 'bulcommerce' ) );
	}

	/** Find the order carrying a given PaymentIntent, both on HPOS and the legacy store. */
	public static function order_by_intent( string $intent_id ): ?\WC_Order {
		// The route stays registered on a shop that has dropped WooCommerce, and a signed event from the
		// shop's Stripe account still reaches it. There are no WooCommerce orders to find, and asking for
		// them would be a fatal in a webhook rather than an answer Stripe can act on.
		if ( '' === $intent_id || ! \BulCommerce\Store::has_woo() ) {
			return null;
		}
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_query' => array(
					array(
						'key'   => StripeSettings::META_INTENT,
						'value' => $intent_id,
					),
				),
			)
		);
		$order = is_array( $orders ) ? reset( $orders ) : null;
		return $order instanceof \WC_Order ? $order : null;
	}
}
