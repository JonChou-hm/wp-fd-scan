<?php
/**
 * The WooCommerce payment gateway for Stripe card payments (and the wallets and
 * local methods the Payment Element offers). The browser prepares and confirms
 * the payment; this class settles it onto the order, refunds it, and holds the
 * settings form.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

final class StripeGateway extends \WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = StripeSettings::GATEWAY_ID;
		$this->method_title       = __( 'BulCommerce - Card payments (Stripe, beta)', 'bulcommerce' );
		$this->method_description = sprintf(
			/* translators: %s: link to the BulCommerce add-on page */
			__( 'Take card payments, Apple Pay, Google Pay and local methods through Stripe. Set it up in %s - the settings there and here are the same.', 'bulcommerce' ),
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . \BulCommerce\Stripe\Admin\StripeSettingsPage::SLUG ) ) . '">' . esc_html__( 'BulCommerce → Add-ons → Card payments', 'bulcommerce' ) . '</a>'
		);
		$this->has_fields         = true;
		$this->supports           = array( 'products', 'refunds', 'tokenization' );
		$this->icon               = apply_filters( 'bulcommerce_stripe_icon', BULCOMMERCE_URL . 'assets/logos/cards.svg' );

		$this->init_form_fields();
		$this->init_settings();
		$this->title       = $this->get_option( 'title' ) ?: __( 'Card', 'bulcommerce' );
		$this->description = $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init_form_fields(): void {
		$webhook = StripeWebhook::url();
		$this->form_fields = array(
			'enabled'              => array(
				'title'   => __( 'Enable', 'bulcommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Stripe card payments', 'bulcommerce' ),
				'default' => 'no',
			),
			'title'                => array(
				'title'       => __( 'Title', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'What the buyer sees as the payment method name.', 'bulcommerce' ),
				'default'     => __( 'Credit or debit card', 'bulcommerce' ),
				'desc_tip'    => true,
			),
			'description'          => array(
				'title'   => __( 'Description', 'bulcommerce' ),
				'type'    => 'textarea',
				'default' => __( 'Pay securely by card. You may be asked by your bank to confirm the payment.', 'bulcommerce' ),
			),
			'testmode'             => array(
				'title'       => __( 'Test mode', 'bulcommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Use Stripe test keys (no real charges)', 'bulcommerce' ),
				'description' => __( 'Turn off to take real payments with your live keys.', 'bulcommerce' ),
				'default'     => 'yes',
			),
			'test_keys'            => array( 'title' => __( 'Test keys', 'bulcommerce' ), 'type' => 'title' ),
			'test_publishable_key' => array(
				'title'   => __( 'Test publishable key', 'bulcommerce' ),
				'type'    => 'text',
				'default' => '',
				'placeholder' => 'pk_test_…',
			),
			'test_secret_key'      => array(
				'title'   => __( 'Test secret key', 'bulcommerce' ),
				'type'    => 'password',
				'default' => '',
				'placeholder' => 'sk_test_…',
			),
			'test_webhook_secret'  => array(
				'title'   => __( 'Test webhook signing secret', 'bulcommerce' ),
				'type'    => 'password',
				'default' => '',
				'placeholder' => 'whsec_…',
			),
			'live_keys'            => array( 'title' => __( 'Live keys', 'bulcommerce' ), 'type' => 'title' ),
			'publishable_key'      => array(
				'title'   => __( 'Live publishable key', 'bulcommerce' ),
				'type'    => 'text',
				'default' => '',
				'placeholder' => 'pk_live_…',
			),
			'secret_key'           => array(
				'title'   => __( 'Live secret key', 'bulcommerce' ),
				'type'    => 'password',
				'default' => '',
				'placeholder' => 'sk_live_…',
			),
			'webhook_secret'       => array(
				'title'   => __( 'Live webhook signing secret', 'bulcommerce' ),
				'type'    => 'password',
				'default' => '',
				'placeholder' => 'whsec_…',
			),
			'webhook_info'         => array(
				'title'       => __( 'Webhook URL', 'bulcommerce' ),
				'type'        => 'title',
				/* translators: %s: the webhook URL to paste into Stripe */
				'description' => sprintf( __( 'In your Stripe Dashboard, add a webhook endpoint pointing to:<br><code>%s</code><br>Subscribe it to <code>payment_intent.succeeded</code>, <code>payment_intent.payment_failed</code>, <code>charge.refunded</code> and <code>charge.dispute.created</code>, then paste its signing secret above.', 'bulcommerce' ), esc_url( $webhook ) ),
			),
			'options'              => array( 'title' => __( 'Options', 'bulcommerce' ), 'type' => 'title' ),
			'saved_cards'          => array(
				'title'       => __( 'Saved cards', 'bulcommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Let logged-in customers save a card for faster checkout', 'bulcommerce' ),
				'description' => __( 'Cards are stored at Stripe, never on your site.', 'bulcommerce' ),
				'default'     => 'yes',
			),
			'payment_request'      => array(
				'title'   => __( 'Wallets and local methods', 'bulcommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Offer Apple Pay, Google Pay and eligible local methods', 'bulcommerce' ),
				'default' => 'yes',
			),
			'statement_descriptor' => array(
				'title'       => __( 'Statement descriptor', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'What appears on the buyer\'s card statement (up to 22 characters). Leave empty for your Stripe default.', 'bulcommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
		);
	}

	/** Available only when configured for the current mode. */
	public function is_available(): bool {
		if ( 'yes' !== $this->get_option( 'enabled' ) ) {
			return false;
		}
		if ( '' === StripeSettings::secret_key() || '' === StripeSettings::publishable_key() ) {
			return false;
		}
		// An unactivated paid copy refuses at "Place order"; better not to offer the option at all.
		if ( ! \BulCommerce\Edition::entitled() ) {
			return false;
		}
		// The pay-for-order page has no cart: the browser prepares the intent from the cart total, so a
		// payment started there could never be matched and the order would only be marked failed.
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
			return false;
		}
		return parent::is_available();
	}

	public function payment_fields(): void {
		$description = trim( (string) $this->get_description() );
		if ( StripeSettings::testmode() ) {
			$description = trim( $description . ' ' . __( 'TEST MODE. Use Stripe test cards, no real charge.', 'bulcommerce' ) );
		}
		if ( '' !== $description ) {
			echo wp_kses_post( wpautop( wptexturize( $description ) ) );
		}
		// No is_checkout() gate: payment_fields() only ever renders inside the checkout/order-pay
		// payment box, and that box is re-rendered during the update_order_review wc-ajax refresh,
		// where is_checkout() is false — gating on it drops the saved-card selector after any address
		// or shipping change.
		$tokens = $this->supports( 'tokenization' ) && is_user_logged_in() && StripeSettings::saved_cards();
		echo '<div class="bulcom-stripe-fields">';
		if ( StripeSettings::payment_request() ) {
			// The wallet buttons (Apple Pay / Google Pay) mount here; the script hides it unless a wallet
			// is actually available on the buyer's device, so an unsupported browser shows nothing.
			echo '<div id="bulcom-stripe-express" class="bulcom-stripe-express"></div>';
		}
		if ( $tokens ) {
			$this->tokenization_script();
			$this->saved_payment_methods();
		}
		echo '<div id="bulcom-stripe-element" class="bulcom-stripe-element"></div>';
		echo '<div id="bulcom-stripe-errors" class="bulcom-stripe-errors" role="alert" aria-live="polite"></div>';
		echo '<input type="hidden" id="bulcom-stripe-intent" name="bulcom_stripe_intent" value="" />';
		if ( $tokens ) {
			$this->save_payment_method_checkbox();
		}
		echo '</div>';
	}

	/** Settle the prepared, confirmed intent onto the order. */
	public function process_payment( $order_id ): array {
		$order  = wc_get_order( $order_id );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checkout (classic and Store API) verified its own nonce before this runs.
		$intent = isset( $_POST['bulcom_stripe_intent'] ) ? sanitize_text_field( wp_unslash( $_POST['bulcom_stripe_intent'] ) ) : '';
		$token  = isset( $_POST[ 'wc-' . $this->id . '-payment-token' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'wc-' . $this->id . '-payment-token' ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$token_id = ( '' !== $token && 'new' !== $token ) ? absint( $token ) : 0;
		if ( ! $order instanceof \WC_Order ) {
			return array( 'result' => 'failure' );
		}
		if ( ! \BulCommerce\Edition::entitled() ) {
			// An unactivated paid copy does not take card payments; fail as a generic unavailability.
			$message = __( 'Card payments are not available right now.', 'bulcommerce' );
			if ( self::is_store_api_request() ) {
				throw new \Exception( esc_html( $message ) );
			}
			wc_add_notice( $message, 'error' );
			return array( 'result' => 'failure' );
		}
		try {
			return StripeCheckout::complete_order( $order, $intent, $token_id );
		} catch ( StripeError $e ) {
			StripeCheckout::log( $e );
			$order->update_status( 'failed', $e->getMessage() );
			if ( self::is_store_api_request() ) {
				// The block checkout (Store API) turns a thrown error into its own message and does not
				// clear frontend notices, so a wc_add_notice here would linger in the session and reappear
				// on the next page the shopper opens (home, shop). Throw instead — the block shows the message.
				throw new \Exception( esc_html( $e->buyer_message() ) );
			}
			wc_add_notice( $e->buyer_message(), 'error' );
			return array( 'result' => 'failure' );
		}
	}

	/** Whether this request is a WooCommerce Store API (block checkout) call rather than the classic checkout. */
	private static function is_store_api_request(): bool {
		if ( function_exists( 'WC' ) && is_callable( array( WC(), 'is_store_api_request' ) ) ) {
			return (bool) WC()->is_store_api_request();
		}
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/** @param string $order_id @param float|null $amount @param string $reason @return bool|\WP_Error */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_Error( 'bulcom_stripe_refund', __( 'Order not found.', 'bulcommerce' ) );
		}
		return StripeOrderPayment::refund( $order, null !== $amount ? (float) $amount : null, (string) $reason, StripeCheckout::client() );
	}

	/** Detach a saved card from Stripe when the customer deletes it in My Account. */
	public static function on_token_deleted( int $token_id, \WC_Payment_Token $token ): void {
		if ( StripeSettings::GATEWAY_ID !== $token->get_gateway_id() ) {
			return;
		}
		try {
			StripeCheckout::client()->detach_payment_method( (string) $token->get_token() );
		} catch ( StripeError $e ) {
			StripeCheckout::log( $e );
		}
	}
}
