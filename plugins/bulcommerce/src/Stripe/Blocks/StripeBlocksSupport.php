<?php
/**
 * Registers the Stripe gateway with the WooCommerce block checkout: the script
 * that draws the Payment Element and the data it needs. The heavy lifting is in
 * assets/js/stripe-blocks.js; this only wires it into the blocks registry.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe\Blocks;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use BulCommerce\Stripe\StripeAssets;
use BulCommerce\Stripe\StripeSettings;

final class StripeBlocksSupport extends AbstractPaymentMethodType {

	protected $name = StripeSettings::GATEWAY_ID;

	public function initialize(): void {
		$this->settings = get_option( StripeSettings::OPTION, array() );
	}

	public function is_active(): bool {
		return StripeSettings::ready();
	}

	/** @return string[] */
	public function get_payment_method_script_handles(): array {
		StripeAssets::register_stripe_js();
		$handle = 'bulcom-stripe-blocks';
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script(
				$handle,
				BULCOMMERCE_URL . 'assets/js/stripe-blocks.js',
				array( StripeAssets::STRIPE_JS, 'wp-element', 'wp-html-entities', 'wp-i18n', 'wp-data', 'wc-blocks-registry', 'wc-settings' ),
				BULCOMMERCE_VERSION,
				true
			);
		}
		StripeAssets::register_style();
		// WooCommerce asks every page of the shop for the payment methods' handles, not only the pages
		// that have a checkout on them, and it prints the script itself where it is needed. The style
		// has nobody to do that for it, so enqueuing it here put the card stylesheet on the front page,
		// on every article and on every product. It goes out only where a card field can appear.
		if ( self::card_field_possible() ) {
			wp_enqueue_style( StripeAssets::STYLE );
		}
		return array( $handle );
	}

	/** Whether this request can show a card field at all: the cart, the checkout, paying for an order. */
	private static function card_field_possible(): bool {
		// In the admin (the block editor previewing a checkout) and anywhere the shop's own answers are
		// not available yet, say yes: a stylesheet too many is a smaller fault than a checkout without one.
		if ( is_admin() || ! function_exists( 'is_checkout' ) ) {
			return true;
		}
		return is_checkout()
			|| is_cart()
			|| is_add_payment_method_page()
			|| ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) );
	}

	/** @return array<string,mixed> */
	public function get_payment_method_data(): array {
		return array_merge(
			StripeAssets::data(),
			array(
				'name'        => StripeSettings::GATEWAY_ID,
				'description' => StripeSettings::get( 'description' ),
				'supports'    => $this->get_supported_features(),
			)
		);
	}

	/** @return string[] */
	public function get_supported_features(): array {
		return array( 'products', 'refunds' );
	}
}
