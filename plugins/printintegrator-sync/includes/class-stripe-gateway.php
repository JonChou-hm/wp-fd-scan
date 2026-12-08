<?php
/**
 * WooCommerce payment gateway powered by Stripe Checkout.
 *
 * @package PrintIntegrator
 */

defined( 'ABSPATH' ) || exit;

add_action( 'plugins_loaded', 'storecanvas_init_stripe_gateway', 12 );

/**
 * Register the Stripe gateway class.
 */
function storecanvas_init_stripe_gateway(): void {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	class StoreCanvas_Gateway_Stripe extends WC_Payment_Gateway {

		public function __construct() {
			$this->id                 = 'storecanvas_stripe';
			$this->icon               = '';
			$this->has_fields         = false;
			$this->method_title       = __( 'Stripe', 'printintegrator-sync' );
			$this->method_description = __( 'Accept real card payments securely through Stripe Checkout.', 'printintegrator-sync' );
			$this->supports           = array( 'products' );

			$this->init_form_fields();
			$this->init_settings();

			$this->enabled     = $this->get_option( 'enabled', 'no' );
			$this->title       = $this->get_option( 'title', __( 'Credit / Debit Card (Stripe)', 'printintegrator-sync' ) );
			$this->description = $this->get_option( 'description', __( 'You will be redirected to Stripe to complete your payment securely.', 'printintegrator-sync' ) );

			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
			add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'maybe_complete_order_from_return' ) );
			add_action( 'woocommerce_api_storecanvas_stripe_return', array( $this, 'handle_return' ) );
		}

		public function init_form_fields(): void {
			$webhook_url = rest_url( 'storecanvas-sync/v1/stripe-webhook' );
			$this->form_fields = array(
				'enabled' => array(
					'title'   => __( 'Enable/Disable', 'printintegrator-sync' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable Stripe payments', 'printintegrator-sync' ),
					'default' => 'no',
				),
				'title' => array(
					'title'       => __( 'Title', 'printintegrator-sync' ),
					'type'        => 'text',
					'description' => __( 'Payment method title shown at checkout.', 'printintegrator-sync' ),
					'default'     => __( 'Credit / Debit Card (Stripe)', 'printintegrator-sync' ),
					'desc_tip'    => true,
				),
				'description' => array(
					'title'       => __( 'Description', 'printintegrator-sync' ),
					'type'        => 'textarea',
					'description' => __( 'Short description shown on checkout.', 'printintegrator-sync' ),
					'default'     => __( 'Pay securely with Visa, Mastercard, Amex, and more via Stripe.', 'printintegrator-sync' ),
				),
				'testmode' => array(
					'title'       => __( 'Test mode', 'printintegrator-sync' ),
					'type'        => 'checkbox',
					'label'       => __( 'Enable Stripe test mode', 'printintegrator-sync' ),
					'default'     => 'yes',
					'description' => __( 'Use test API keys. No real charges are made.', 'printintegrator-sync' ),
				),
				'test_secret_key' => array(
					'title'       => __( 'Test secret key', 'printintegrator-sync' ),
					'type'        => 'password',
					'description' => __( 'Starts with sk_test_. From Stripe Dashboard → Developers → API keys.', 'printintegrator-sync' ),
				),
				'test_webhook_secret' => array(
					'title'       => __( 'Test webhook secret', 'printintegrator-sync' ),
					'type'        => 'password',
					'description' => sprintf(
						/* translators: %s: webhook URL */
						__( 'Optional but recommended. Webhook URL: %s', 'printintegrator-sync' ),
						$webhook_url
					),
				),
				'secret_key' => array(
					'title'       => __( 'Live secret key', 'printintegrator-sync' ),
					'type'        => 'password',
					'description' => __( 'Starts with sk_live_. Required for live payments.', 'printintegrator-sync' ),
				),
				'webhook_secret' => array(
					'title'       => __( 'Live webhook secret', 'printintegrator-sync' ),
					'type'        => 'password',
					'description' => __( 'Starts with whsec_. Used to verify Stripe webhooks.', 'printintegrator-sync' ),
				),
			);
		}

		public function is_available(): bool {
			if ( 'yes' !== $this->enabled ) {
				return false;
			}
			return (bool) $this->get_secret_key();
		}

		public function get_secret_key(): string {
			$testmode = 'yes' === $this->get_option( 'testmode', 'yes' );
			$key      = $testmode ? $this->get_option( 'test_secret_key', '' ) : $this->get_option( 'secret_key', '' );
			return trim( (string) $key );
		}

		public function get_webhook_secret(): string {
			$testmode = 'yes' === $this->get_option( 'testmode', 'yes' );
			$key      = $testmode ? $this->get_option( 'test_webhook_secret', '' ) : $this->get_option( 'webhook_secret', '' );
			return trim( (string) $key );
		}

		/**
		 * @param int $order_id Order id.
		 * @return array<string,string>
		 */
		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				wc_add_notice( __( 'Invalid order.', 'printintegrator-sync' ), 'error' );
				return array( 'result' => 'fail' );
			}

			$api     = new StoreCanvas_Stripe_API( $this->get_secret_key() );
			$amount  = (int) round( (float) $order->get_total() * 100 );
			$currency = strtolower( $order->get_currency() );
			if ( $amount <= 0 ) {
				wc_add_notice( __( 'Invalid order total for Stripe payment.', 'printintegrator-sync' ), 'error' );
				return array( 'result' => 'fail' );
			}

			$success_url = add_query_arg(
				array(
					'storecanvas_stripe_return' => '1',
					'order_id'                       => $order_id,
					'key'                            => $order->get_order_key(),
					'session_id'                     => '{CHECKOUT_SESSION_ID}',
				),
				$order->get_checkout_order_received_url()
			);

			$session = $api->create_checkout_session(
				array(
					'mode'                => 'payment',
					'success_url'         => $success_url,
					'cancel_url'          => wc_get_checkout_url(),
					'client_reference_id' => (string) $order_id,
					'customer_email'      => $order->get_billing_email(),
					'metadata'            => array(
						'order_id' => (string) $order_id,
					),
					'line_items'          => array(
						array(
							'price_data' => array(
								'currency'     => $currency,
								'unit_amount'  => $amount,
								'product_data' => array(
									'name' => sprintf(
										/* translators: %s: order number */
										__( 'Order %s', 'printintegrator-sync' ),
										$order->get_order_number()
									),
								),
							),
							'quantity'   => 1,
						),
					),
				)
			);

			if ( is_wp_error( $session ) ) {
				wc_add_notice( $session->get_error_message(), 'error' );
				return array( 'result' => 'fail' );
			}

			$order->update_meta_data( '_stripe_checkout_session_id', $session['id'] ?? '' );
			$order->update_status( 'pending', __( 'Awaiting Stripe payment.', 'printintegrator-sync' ) );
			$order->save();

			return array(
				'result'   => 'success',
				'redirect' => $session['url'] ?? wc_get_checkout_url(),
			);
		}

		/**
		 * Complete order when customer returns from Stripe with a paid session.
		 *
		 * @param int $order_id Order id.
		 */
		public function maybe_complete_order_from_return( $order_id ): void {
			if ( empty( $_GET['session_id'] ) || empty( $_GET['storecanvas_stripe_return'] ) ) {
				return;
			}

			$order = wc_get_order( $order_id );
			if ( ! $order || $order->is_paid() ) {
				return;
			}

			$session_id = sanitize_text_field( wp_unslash( $_GET['session_id'] ) );
			$this->complete_order_from_session( $order, $session_id );
		}

		/**
		 * @param WC_Order $order      Order.
		 * @param string   $session_id Stripe session id.
		 */
		public function complete_order_from_session( WC_Order $order, string $session_id ): bool {
			if ( ! $session_id || ! $this->get_secret_key() ) {
				return false;
			}

			$api     = new StoreCanvas_Stripe_API( $this->get_secret_key() );
			$session = $api->retrieve_checkout_session( $session_id );
			if ( is_wp_error( $session ) ) {
				return false;
			}

			$expected_order = (string) $order->get_id();
			$session_order  = (string) ( $session['metadata']['order_id'] ?? $session['client_reference_id'] ?? '' );
			if ( $session_order && $session_order !== $expected_order ) {
				return false;
			}

			if ( ( $session['payment_status'] ?? '' ) !== 'paid' ) {
				return false;
			}

			$transaction_id = (string) ( $session['payment_intent'] ?? $session['id'] ?? '' );
			if ( $order->is_paid() ) {
				return true;
			}

			$order->payment_complete( $transaction_id );
			$order->add_order_note(
				sprintf(
					/* translators: %s: Stripe session id */
					__( 'Stripe payment completed. Session: %s', 'printintegrator-sync' ),
					$session_id
				)
			);
			WC()->cart->empty_cart();
			return true;
		}
	}
}

add_filter(
	'woocommerce_payment_gateways',
	static function ( $gateways ) {
		$gateways[] = 'StoreCanvas_Gateway_Stripe';
		return $gateways;
	}
);
