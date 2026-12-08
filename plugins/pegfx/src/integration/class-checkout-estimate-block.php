<?php
/**
 * Loads the checkout estimate with the block cart and checkout.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * WooCommerce loads an integration's scripts only on pages that render the cart or checkout
 * block. Checkout_Estimate registers this one in checkout-only mode.
 */
final class Checkout_Estimate_Block implements IntegrationInterface {

	/**
	 * Integration name.
	 *
	 * @return string
	 */
	public function get_name() {
		return Checkout_Estimate::SCRIPT_HANDLE;
	}

	/**
	 * Enqueue the style; the script loads through get_script_handles().
	 *
	 * @return void
	 */
	public function initialize() {
		wp_enqueue_style( Checkout_Estimate::STYLE_HANDLE );
	}

	/**
	 * Frontend scripts.
	 *
	 * @return string[]
	 */
	public function get_script_handles() {
		return array( Checkout_Estimate::SCRIPT_HANDLE );
	}

	/**
	 * Editor scripts: none, the estimate depends on a shopper's cart.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Script data: none, the estimate comes with the Store API cart.
	 *
	 * @return array<string, mixed>
	 */
	public function get_script_data() {
		return array();
	}
}
