<?php
/**
 * The Stripe.js handle, the classic-checkout script/style, and the configuration
 * both the classic and block checkouts hand to the browser.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe;

final class StripeAssets {

	public const STRIPE_JS = 'bulcom-stripe-js';
	public const CLASSIC   = 'bulcom-stripe-classic';

	/**
	 * One handle for the card stylesheet, shared by the classic checkout and the block one.
	 *
	 * They used a handle each, so a classic checkout on a shop with the blocks integration loaded
	 * fetched and parsed the same file twice.
	 */
	public const STYLE = 'bulcom-stripe';

	/** Stripe.js must be loaded from Stripe's own domain, unversioned — never bundled. */
	public static function register_stripe_js(): void {
		if ( ! wp_script_is( self::STRIPE_JS, 'registered' ) ) {
			wp_register_script( self::STRIPE_JS, 'https://js.stripe.com/v3/', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion,WordPress.WP.EnqueuedResourceParameters.NoExplicitVersion -- Stripe requires their live script, no version query.
		}
	}

	/**
	 * The configuration the checkout scripts need. Shared by classic and blocks so
	 * both behave identically.
	 *
	 * @return array<string,mixed>
	 */
	public static function data( ?\WC_Order $order = null ): array {
		$currency = $order instanceof \WC_Order ? $order->get_currency() : get_woocommerce_currency();
		if ( $order instanceof \WC_Order ) {
			$amount = StripeOrderPayment::amount_minor( (float) $order->get_total(), $currency );
		} else {
			$amount = ( function_exists( 'WC' ) && WC()->cart ) ? StripeOrderPayment::amount_minor( (float) WC()->cart->get_total( 'edit' ), $currency ) : 0;
		}
		return array(
			'publishableKey' => StripeSettings::publishable_key(),
			'testmode'       => StripeSettings::testmode(),
			'savedCards'     => StripeSettings::saved_cards() && is_user_logged_in(),
			'wallets'        => StripeSettings::payment_request(),
			'link'           => StripeSettings::link_offered(),
			'amount'         => $amount,
			'currency'       => strtolower( $currency ),
			'country'        => (string) ( wc_get_base_location()['country'] ?? 'BG' ),
			'locale'         => self::locale(),
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( StripeCheckout::NONCE ),
			'title'          => StripeSettings::get( 'title' ) ?: __( 'Card', 'bulcommerce' ),
			'i18n'           => array(
				'generic'    => __( 'The payment could not be completed. Please try again.', 'bulcommerce' ),
				'incomplete' => __( 'Please fill in your card details.', 'bulcommerce' ),
				'newCard'    => __( 'Use a new card', 'bulcommerce' ),
			),
		);
	}

	/** Stripe.js locales are like "bg", "en"; fall back to the site language's base. */
	private static function locale(): string {
		$locale = strtolower( (string) get_locale() );
		return 'auto' === $locale ? 'auto' : substr( str_replace( '_', '-', $locale ), 0, 2 );
	}

	/** The card stylesheet, under the one handle both checkouts use. */
	public static function register_style(): void {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style( self::STYLE, BULCOMMERCE_URL . 'assets/css/stripe.css', array(), BULCOMMERCE_VERSION );
		}
	}

	/** Classic (shortcode) checkout: Stripe.js + our script + style, on the pages that need them. */
	public static function enqueue_classic(): void {
		if ( ! function_exists( 'is_checkout' ) ) {
			return;
		}
		$needed = is_checkout() || is_add_payment_method_page() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) );
		if ( ! $needed || ! StripeSettings::ready() ) {
			return;
		}
		self::register_stripe_js();
		self::register_style();
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::CLASSIC, BULCOMMERCE_URL . 'assets/js/stripe-classic.js', array( self::STRIPE_JS, 'jquery' ), BULCOMMERCE_VERSION, true );

		$order = null;
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
			$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) ) ?: null;
		}
		wp_localize_script( self::CLASSIC, 'bulcomStripe', self::data( $order instanceof \WC_Order ? $order : null ) );
	}
}
